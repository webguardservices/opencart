<?php
/**
 * Watch Studio: reads the store's logs and groups them, keeps the numbers of the error log by the hour, and packs old
 * logs away.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Watch_Studio_Errors {
	const READ = 3145728; // the newest 3 MB of any other log
	const PORTION = 1048576; // the error log is taken in by the megabyte
	const FIRST = 67108864; // and the first time no more than its newest 64 MB
	const KINDS = 5000;

	private $registry;
	private $core;
	private $cache = [];

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Watch_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// ---- which logs there are ----

	// The logs of the store, and the PHP log of the server when the store may read it. Name => path.
	public function logs() {
		$out = [];

		foreach ((array) glob(DIR_LOGS . '*.log') as $path) {
			if (is_file($path) && !is_link($path)) {
				$out[basename($path)] = $path;
			}
		}

		ksort($out);
		$php = (string) ini_get('error_log');

		if (
			$php !== '' &&
			$php !== 'syslog' &&
			@is_file($php) &&
			@is_readable($php) &&
			!in_array(realpath($php), array_map('realpath', $out), true)
		) {
			$out['PHP: ' . basename($php)] = $php;
		}

		return $out;
	}

	public function files() {
		$out = [];
		clearstatcache();

		foreach ($this->logs() as $name => $path) {
			$out[] = [
				'name' => $name,
				'size' => (int) filesize($path),
				'time' => date('Y-m-d H:i', filemtime($path)),
				'own' => strpos($name, 'PHP: ') !== 0
			];
		}

		return $out;
	}

	// The log OpenCart writes into.
	public function main() {
		$name = basename(str_replace('\\', '/', (string) $this->config->get('config_error_filename')));

		return $name === '' || $name === '.' || $name === '..' ? 'error.log' : $name;
	}

	// ---- what an entry says ----

	public static function kind($text) {
		$map = [
			'database' =>
				'/SQLSTATE|mysqli?|\bSQL\b|Unknown column|Duplicate entry|Error No: ?\d{4}|Table .* doesn.t exist|Deadlock/i',
			'mail' => '/SMTP|\bmail\b|E-Mail|MAIL FROM|RCPT TO/i',
			'payment' => '/paypal|stripe|payment|authorize\.net|klarna|checkout/i',
			'memory' => '/Allowed memory size|Maximum execution time|max_allowed_packet|No space left/i',
			'file' =>
				'/failed to open stream|No such file|Permission denied|file_get_contents|fopen|include|Could not load/i',
			'network' => '/curl|timed out|Connection refused|Could not resolve|SSL/i'
		];

		foreach ($map as $kind => $pattern) {
			if (preg_match($pattern, $text)) {
				return $kind;
			}
		}

		return 'code';
	}

	public static function level($text) {
		if (preg_match('/\bFatal|Uncaught|Parse error|Allowed memory|Error No:|SQLSTATE/i', $text)) {
			return 'fatal';
		}

		return preg_match('/\bWarning/i', $text)
			? 'warning'
			: (preg_match('/\b(Notice|Deprecated|Strict)/i', $text)
				? 'notice'
				: 'other');
	}

	// The same trouble with other numbers, values and addresses is one trouble.
	public static function shape($text) {
		$text = preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/', '@', $text);
		$text = preg_replace("/'[^']{0,200}'|\"[^\"]{0,200}\"/", "'…'", $text);

		return preg_replace('/\b(0x)?[0-9a-f]{8,}\b|\d+/i', '#', preg_replace('/ on line \d+/', '', $text));
	}

	// Values that should not stand on a screen: addresses, long keys, passwords in a link.
	public static function hide($text) {
		$text = preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/', '[email]', $text);
		$text = preg_replace('/(?<![\w.])\d(?:[ -]?\d){12,18}(?![\w.])/', '[long number]', $text);
		$text = preg_replace(
			'/((?:pass(?:word|wd)?|token|secret|key|pwd|auth|sessid)\w*["\']?\s*[=:>]+\s*["\']?)[^\s"\'&,;)]+/i',
			'$1[hidden]',
			$text
		);

		return preg_replace('/\b[A-Za-z0-9_-]{32,}\b/', '[long value]', $text);
	}

	// The file and line PHP names, from the folder of the store.
	public static function place($line, $root) {
		if (
			!preg_match('/ in (\S.*?) on line (\d+)\s*$/', $line, $m) &&
			!preg_match('/ in (\S.*?\.php):(\d+)/', $line, $m)
		) {
			return ['', 0];
		}

		$file = str_replace('\\', '/', $m[1]);

		if ($root !== '' && stripos($file, $root . '/') === 0) {
			$file = substr($file, strlen($root) + 1);
		}

		return [mb_substr($file, 0, 190, 'UTF-8'), min(9999999, (int) $m[2])];
	}

	private function root() {
		return rtrim(str_replace('\\', '/', dirname(rtrim(str_replace('\\', '/', DIR_SYSTEM), '/'))), '/');
	}

	// What one entry is. The same first line is looked at once.
	private function about($entry) {
		$first = strtok($entry, "\n");
		// Long lines are cut, so that a line made on purpose cannot keep the server busy.
		$first = $first === false ? '' : substr($first, 0, 2000);

		if (!isset($this->cache[$first])) {
			if (count($this->cache) > 4000) {
				$this->cache = [];
			}

			$text = Webguard_Watch_Studio::text($first);
			$plain = html_entity_decode(str_replace(['<br />', '<br>'], ' ', $text), ENT_QUOTES, 'UTF-8');
			$level = self::level($text);
			[$file, $line] = self::place($plain, $this->root());
			$this->cache[$first] = [
				'mark' => md5($level . self::shape($text)),
				'level' => $level,
				'kind' => self::kind($text),
				'file' => $file,
				'line' => $line
			];
		}

		return $this->cache[$first];
	}

	// Goes through entries. An entry is one dated line and the undated ones behind it.
	private function entries($f, $until, $each) {
		$entry = null;
		$time = '';
		$now = date('Y-m-d H:i:s', time() + 86400);

		while (ftell($f) < $until && ($line = fgets($f, 65536)) !== false) {
			$line = rtrim($line, "\r\n");
			$at = '';

			if (
				isset($line[0]) &&
				$line[0] >= '1' &&
				$line[0] <= '2' &&
				preg_match('/^(\d{4})-(\d\d)-(\d\d) (\d{1,2}):([0-5]\d):([0-5]\d) - /', $line, $m) &&
				checkdate((int) $m[2], (int) $m[3], (int) $m[1]) &&
				(int) $m[4] < 24
			) {
				$at = $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . sprintf('%02d', $m[4]) . ':' . $m[5] . ':' . $m[6];
				$at = $at > $now || $at < '2000' ? '2000-01-01 00:00:00' : $at;
			} elseif (
				isset($line[0]) &&
				$line[0] === '[' &&
				preg_match('/^\[(\d\d-\w{3}-\d{4} \d\d:\d\d:\d\d)[^\]]*\] /', $line, $m) &&
				strtotime($m[1])
			) {
				$at = date('Y-m-d H:i:s', strtotime($m[1]));
				$at = $at > $now ? '2000-01-01 00:00:00' : $at;
			}

			if ($at !== '') {
				if ($entry !== null) {
					$each($time, $entry);
				}

				$time = $at;
				$entry = substr($line, strlen($m[0]));
			} elseif ($entry !== null && strlen($entry) < 4000 && $line !== '') {
				$entry .= "\n" . $line;
			}
		}

		if ($entry !== null) {
			$each($time, $entry);
		}
	}

	// ---- the error log, taken in hour by hour ----

	// Takes in what is new in the error log, for at most so many seconds. Returns how much is left.
	public function collect($seconds) {
		$end = microtime(true) + $seconds;
		$name = $this->main();
		$path = DIR_LOGS . $name;

		// One request at a time. One that died leaves its mark behind, so an old mark does not count.
		if (!$this->core->due('collect_lock', 60)) {
			return ['left' => 0, 'busy' => true];
		}

		$left = 0;

		try {
			do {
				$left = $this->portion($name, $path);
			} while ($left > 0 && microtime(true) < $end);
		} catch (\Throwable $problem) {
			$this->core->keep('collect_lock', '0');

			throw $problem;
		}

		$this->core->keep('collect_lock', '0');

		return ['left' => $left, 'busy' => false];
	}

	private function portion($name, $path) {
		clearstatcache();

		if (!is_file($path) || is_link($path) || !($f = @fopen($path, 'rb'))) {
			return 0;
		}

		$size = (int) fstat($f)['size'];
		$at = $this->core->data('log', []);

		// Another log, or one that was emptied and begun again.
		if (
			!isset($at['name'], $at['pos'], $at['head'], $at['len']) ||
			$at['name'] !== $name ||
			$size < (int) $at['pos'] ||
			md5((string) ($at['len'] ? fread($f, (int) $at['len']) : '')) !== $at['head']
		) {
			$at = ['name' => $name, 'pos' => 0, 'part' => 0];
		}

		$from = (int) $at['pos'];
		$part = !empty($at['part']) ? 1 : 0;

		if ($from === 0 && $size > self::FIRST) {
			$from = $size - self::FIRST;
			$part = 1;
		}

		if ($size <= $from) {
			fclose($f);

			if ($from !== (int) $at['pos'] || !isset($at['head'])) {
				$this->core->keep('log', ['name' => $name, 'pos' => 0, 'head' => md5(''), 'len' => 0, 'part' => 0]);
			}

			return 0;
		}

		fseek($f, $from);

		if ($part && (int) $at['pos'] === 0) {
			fgets($f);
		}

		// Up to the end of a line, so that no line is cut in two.
		$stop = min($size, $from + self::PORTION);
		fseek($f, $stop);

		if ($stop < $size) {
			$stop += strlen((string) fgets($f, 4194304));
			$stop = min($stop, $size);
		} else {
			fseek($f, max($from, $stop - 65536));
			$tail = (string) fread($f, $stop - max($from, $stop - 65536));
			$cut = strrpos($tail, "\n");

			if ($cut !== false) {
				$stop = $stop - strlen($tail) + $cut + 1;
			} elseif ($stop - $from < 65536) {
				fclose($f);

				return 0; // a line that is still being written
			}
		}

		fseek($f, $from);

		if ($part && (int) $at['pos'] === 0) {
			fgets($f);
		}

		$groups = [];
		$hours = [];
		$this->entries($f, $stop, function ($time, $entry) use (&$groups, &$hours) {
			$about = $this->about($entry);
			$id = $about['mark'];

			if (!isset($groups[$id])) {
				$groups[$id] = $about + [
					'text' => mb_substr(
						self::hide(Webguard_Watch_Studio::text(substr($entry, 0, 3000))),
						0,
						1500,
						'UTF-8'
					),
					'n' => 0,
					'first' => $time,
					'last' => $time
				];
			}

			$groups[$id]['n']++;
			$groups[$id]['first'] = min($groups[$id]['first'], $time);

			if ($time >= $groups[$id]['last']) {
				$groups[$id]['last'] = $time;
				$groups[$id]['line'] = $about['line'];
			}

			$key = substr($time, 0, 13) . ':00:00|' . $id;
			$hours[$key] = isset($hours[$key]) ? $hours[$key] + 1 : 1;
		});

		$len = min(256, $stop);
		fseek($f, 0);
		$head = md5((string) fread($f, $len));
		fclose($f);

		// All of it or nothing: a portion is never counted twice.
		$this->db->query('START TRANSACTION');

		try {
			$this->flush($groups, $hours);
			$this->core->keep('log', [
				'name' => $name,
				'pos' => $stop,
				'head' => $head,
				'len' => $len,
				'part' => $part
			]);
			$this->db->query('COMMIT');
		} catch (\Throwable $problem) {
			$this->db->query('ROLLBACK');

			throw $problem;
		}

		return $size - $stop;
	}

	private function flush($groups, $hours) {
		if (!$groups) {
			return;
		}

		$count = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->core->table('fault'))->row['n'];

		// Nearly full: what was met once or twice and not again for a week makes room.
		if ($count > self::KINDS - 500) {
			$this->db->query(
				'DELETE FROM ' .
					$this->core->table('fault') .
					" WHERE n < 3 AND last < '" .
					date('Y-m-d H:i:s', time() - 7 * 86400) .
					"' ORDER BY last LIMIT 1000"
			);
			$count -= $this->db->countAffected();
		}

		$room = self::KINDS - $count;
		$as = [];

		// Beyond so many kinds everything new is one kind, so that a log of nonsense cannot fill the table.
		if (count($groups) > $room) {
			$have = [];

			foreach (array_chunk(array_keys($groups), 300) as $chunk) {
				foreach (
					$this->db->query(
						'SELECT mark FROM ' .
							$this->core->table('fault') .
							" WHERE mark IN ('" .
							implode("','", $chunk) .
							"')"
					)->rows
					as $row
				) {
					$have[$row['mark']] = true;
				}
			}

			$rest = md5('rest');

			foreach ($groups as $id => $g) {
				if (isset($have[$id]) || $id === $rest) {
					continue;
				}

				if ($room-- > 1) {
					continue;
				}

				$as[$id] = $rest;

				if (!isset($groups[$rest])) {
					$groups[$rest] = [
						'mark' => $rest,
						'level' => 'other',
						'kind' => 'code',
						'file' => '',
						'line' => 0,
						'text' => 'Other entries',
						'n' => 0,
						'first' => $g['first'],
						'last' => $g['last']
					];
				}

				$groups[$rest]['n'] += $g['n'];
				$groups[$rest]['first'] = min($groups[$rest]['first'], $g['first']);
				$groups[$rest]['last'] = max($groups[$rest]['last'], $g['last']);
				unset($groups[$id]);
			}
		}

		foreach (array_chunk($groups, 100) as $chunk) {
			$rows = [];

			foreach ($chunk as $g) {
				$rows[] =
					"('" .
					$g['mark'] .
					"', '" .
					$g['level'] .
					"', '" .
					$g['kind'] .
					"', '" .
					$this->db->escape($g['text']) .
					"', '" .
					$this->db->escape($g['file']) .
					"', " .
					(int) $g['line'] .
					', ' .
					(int) $g['n'] .
					", '" .
					$g['first'] .
					"', '" .
					$g['last'] .
					"')";
			}

			$this->db->query(
				'INSERT INTO ' .
					$this->core->table('fault') .
					' (mark, level, kind, text, file, line, n, first, last) VALUES ' .
					implode(', ', $rows) .
					' ON DUPLICATE KEY UPDATE n = n + VALUES(n), first = LEAST(first, VALUES(first)), line = IF(VALUES(last) >= last, VALUES(line), line), last = GREATEST(last, VALUES(last))'
			);
		}

		$counts = [];

		foreach ($hours as $key => $n) {
			[$hour, $id] = explode('|', $key);
			$key = $hour . '|' . (isset($as[$id]) ? $as[$id] : $id);
			$counts[$key] = (isset($counts[$key]) ? $counts[$key] : 0) + $n;
		}

		$old = date('Y-m-d H:i:s', time() - 92 * 86400);
		$rows = [];

		foreach ($counts as $key => $n) {
			[$hour, $id] = explode('|', $key);

			if ($hour >= $old) {
				$rows[] = "('" . $hour . "', '" . $id . "', " . (int) $n . ')';
			}
		}

		foreach (array_chunk($rows, 500) as $chunk) {
			$this->db->query(
				'INSERT INTO ' .
					$this->core->table('fault_hour') .
					' (hour, mark, n) VALUES ' .
					implode(', ', $chunk) .
					' ON DUPLICATE KEY UPDATE n = n + VALUES(n)'
			);
		}
	}

	// When this user looked at the errors before. The same visit goes on for half an hour.
	public function visit($user_id) {
		$key = 'visit_' . (int) $user_id;
		$kept = $this->core->data($key, []);
		$now = time();

		if (!isset($kept['now']) || $now - (int) $kept['now'] > 1800) {
			$kept = ['before' => isset($kept['now']) ? (int) $kept['now'] : 0, 'now' => $now];
			$this->core->keep($key, $kept);
		}

		return (int) $kept['before'];
	}

	// The error log of the store, in groups, for the last so many days.
	public function summary($days, $before) {
		$hourly = $days === 1;
		$from = $hourly
			? date('Y-m-d H:00:00', time() - 23 * 3600)
			: date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
		$was = $hourly
			? date('Y-m-d H:00:00', time() - 47 * 3600)
			: date('Y-m-d 00:00:00', strtotime('-' . ($days * 2 - 1) . ' days'));
		$slot = $hourly ? 13 : 10;
		$slots = [];

		for ($i = 0; $i < ($hourly ? 24 : $days); $i++) {
			$slots[] = $hourly
				? substr(date('Y-m-d H:00:00', strtotime($from) + $i * 3600), 0, 13)
				: date('Y-m-d', strtotime(substr($from, 0, 10) . ' +' . $i . ' days'));
		}

		$index = array_flip($slots);
		$points = array_fill(0, count($slots), 0);

		foreach (
			$this->db->query(
				'SELECT hour, SUM(n) AS n FROM ' .
					$this->core->table('fault_hour') .
					" WHERE hour >= '" .
					$from .
					"' GROUP BY hour"
			)->rows
			as $row
		) {
			$key = substr($row['hour'], 0, $slot);

			if (isset($index[$key])) {
				$points[$index[$key]] += (int) $row['n'];
			}
		}

		$seen = $before ? date('Y-m-d H:i:s', $before) : '';
		$join =
			$this->core->table('fault_hour') .
			' h INNER JOIN ' .
			$this->core->table('fault') .
			" f ON (f.mark = h.mark) WHERE h.hour >= '" .
			$from .
			"'";
		$sum = $this->db->query(
			"SELECT COALESCE(SUM(h.n), 0) AS n, COUNT(DISTINCT h.mark) AS kinds, COALESCE(SUM(IF(f.level = 'fatal', h.n, 0)), 0) AS fatal FROM " .
				$join
		)->row;
		$sum['fresh'] =
			$seen === ''
				? 0
				: (int) $this->db->query(
					'SELECT COUNT(*) AS n FROM ' . $this->core->table('fault') . " WHERE first > '" . $seen . "'"
				)->row['n'];
		$sum['was'] = (int) $this->db->query(
			'SELECT COALESCE(SUM(n), 0) AS n FROM ' .
				$this->core->table('fault_hour') .
				" WHERE hour >= '" .
				$was .
				"' AND hour < '" .
				$from .
				"'"
		)->row['n'];
		$groups = [];

		foreach (
			$this->db->query(
				'SELECT f.mark, f.level, f.kind, f.text, f.file, f.line, f.first, f.last, f.n AS total, SUM(h.n) AS n FROM ' .
					$join .
					" GROUP BY f.mark, f.level, f.kind, f.text, f.file, f.line, f.first, f.last, f.n ORDER BY FIELD(f.level, 'fatal', 'warning', 'notice', 'other'), SUM(h.n) DESC LIMIT 300"
			)->rows
			as $row
		) {
			$groups[$row['mark']] = [
				'mark' => $row['mark'],
				'level' => $row['level'],
				'kind' => $row['kind'],
				'text' => $row['text'],
				'file' => $row['file'],
				'line' => (int) $row['line'],
				'first' => $row['first'],
				'last' => $row['last'],
				'n' => (int) $row['n'],
				'total' => (int) $row['total'],
				'fresh' => $seen !== '' && $row['first'] > $seen,
				'trend' => array_fill(0, count($slots), 0)
			];
		}

		foreach (array_chunk(array_keys($groups), 100) as $chunk) {
			foreach (
				$this->db->query(
					'SELECT mark, LEFT(hour, ' .
						$slot .
						') AS t, SUM(n) AS n FROM ' .
						$this->core->table('fault_hour') .
						" WHERE hour >= '" .
						$from .
						"' AND mark IN ('" .
						implode("','", $chunk) .
						"') GROUP BY mark, LEFT(hour, " .
						$slot .
						')'
				)->rows
				as $row
			) {
				if (isset($index[$row['t']])) {
					$groups[$row['mark']]['trend'][$index[$row['t']]] += (int) $row['n'];
				}
			}
		}

		$owners = $this->owners(array_column($groups, 'file'));

		foreach ($groups as $mark => $g) {
			$groups[$mark]['owner'] = isset($owners[$g['file']]) ? $owners[$g['file']] : ['', ''];
		}

		$log = $this->core->data('log', []);

		return [
			'slots' => $slots,
			'points' => $points,
			'groups' => array_values($groups),
			'sum' => array_map('intval', $sum),
			'part' => !empty($log['part']),
			'before' => $seen
		];
	}

	// Which extension, theme or modification a file belongs to. File => (what it is, its name).
	public function owners($files) {
		$out = [];
		$clean = [];

		foreach (array_unique(array_filter($files)) as $file) {
			$plain = preg_replace('~^.*?(?:system/storage/|storage[^/]*/|^)modification/~', '', $file);
			$clean[$file] = $plain;
			$out[$file] = ['', ''];

			if (preg_match('~extension/([a-z_]+)/([a-z0-9_]+)(?:\.|/)~i', $plain, $m)) {
				$out[$file] = ['extension', $m[2]];
			} elseif (preg_match('~view/theme/([A-Za-z0-9_-]+)/~', $plain, $m)) {
				$out[$file] = ['theme', $m[1]];
			}

			if ($plain !== $file) {
				$out[$file] = ['modification', ''];
			}
		}

		// The Installer keeps which package brought which file.
		foreach (array_chunk(array_values(array_unique($clean)), 100) as $chunk) {
			$names = [];

			foreach ($chunk as $plain) {
				$names[] = "'" . $this->db->escape($plain) . "'";
			}

			$package = [];

			foreach (
				$this->db->query(
					'SELECT p.path, i.filename FROM `' .
						DB_PREFIX .
						'extension_path` p INNER JOIN `' .
						DB_PREFIX .
						'extension_install` i ON (i.extension_install_id = p.extension_install_id) WHERE p.path IN (' .
						implode(',', $names) .
						') ORDER BY p.extension_path_id'
				)->rows
				as $row
			) {
				$package[$row['path']] = $row['filename'];
			}

			foreach ($clean as $file => $plain) {
				if (isset($package[$plain])) {
					$out[$file] = [
						'package',
						Webguard_Watch_Studio::text(html_entity_decode($package[$plain], ENT_QUOTES, 'UTF-8'))
					];
				}
			}
		}

		// Which modification changes the file. At most ten files are asked about.
		$asked = 0;

		foreach ($out as $file => $owner) {
			if ($owner[0] === 'modification' && $asked++ < 10) {
				$list = [];

				foreach (
					$this->db->query(
						'SELECT name FROM `' .
							DB_PREFIX .
							"modification` WHERE status = 1 AND xml LIKE '%" .
							$this->db->escape(addcslashes($clean[$file], '\\%_')) .
							"%' ORDER BY name LIMIT 3"
					)->rows
					as $row
				) {
					$list[] = Webguard_Watch_Studio::text(html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'));
				}

				$out[$file] = ['modification', implode(', ', $list)];
			}
		}

		return $out;
	}

	// ---- any other log, read as it stands ----

	public function read($name) {
		$logs = $this->logs();

		if (!isset($logs[$name]) || !($f = @fopen($logs[$name], 'rb'))) {
			return null;
		}

		$size = (int) fstat($f)['size'];

		if ($size > self::READ) {
			fseek($f, $size - self::READ);
			fgets($f);
		}

		$groups = [];
		$days = [];
		$this->entries($f, $size, function ($time, $entry) use (&$groups, &$days) {
			$about = $this->about($entry);
			$id = $about['mark'];

			if (!isset($groups[$id])) {
				if (count($groups) >= 2000) {
					return;
				}

				$groups[$id] = $about + [
					'text' => mb_substr(
						self::hide(Webguard_Watch_Studio::text(substr($entry, 0, 3000))),
						0,
						1500,
						'UTF-8'
					),
					'n' => 0,
					'first' => $time,
					'last' => $time,
					'fresh' => false,
					'trend' => []
				];
			}

			$groups[$id]['n']++;
			$groups[$id]['last'] = max($groups[$id]['last'], $time);
			$groups[$id]['first'] = min($groups[$id]['first'], $time);
			$day = substr($time, 0, 10);
			$days[$day] = isset($days[$day]) ? $days[$day] + 1 : 1;
		});
		fclose($f);
		ksort($days);
		$owners = $this->owners(array_column($groups, 'file'));

		foreach ($groups as $id => $g) {
			$groups[$id]['total'] = $g['n'];
			$groups[$id]['owner'] = isset($owners[$g['file']]) ? $owners[$g['file']] : ['', ''];
		}

		usort($groups, function ($a, $b) {
			$order = ['fatal' => 0, 'warning' => 1, 'notice' => 2, 'other' => 3];

			return $order[$a['level']] !== $order[$b['level']]
				? $order[$a['level']] - $order[$b['level']]
				: $b['n'] - $a['n'];
		});

		return [
			'groups' => array_slice($groups, 0, 300),
			'kinds' => count($groups),
			'days' => $days,
			'part' => $size > self::READ,
			'size' => $size
		];
	}

	// ---- packing away ----

	public function folder() {
		return DIR_LOGS . 'webguard-archive/';
	}

	public function packed() {
		$out = [];

		foreach ((array) glob($this->folder() . '*.log.gz') as $path) {
			$out[] = [
				'name' => basename($path),
				'size' => (int) filesize($path),
				'time' => date('Y-m-d H:i', filemtime($path))
			];
		}

		usort($out, function ($a, $b) {
			return strcmp($b['time'] . $b['name'], $a['time'] . $a['name']);
		});

		return $out;
	}

	public function packedPath($name) {
		$path = preg_match('/^[A-Za-z0-9._-]+\.log\.gz$/D', $name) ? $this->folder() . $name : '';

		return $path !== '' && is_file($path) && !is_link($path) ? $path : '';
	}

	// Packs one log of the store and empties it. The log is emptied only after the packed copy was read back whole.
	public function pack($name) {
		$logs = $this->logs();

		if (!isset($logs[$name]) || strpos($name, 'PHP: ') === 0 || !function_exists('gzopen')) {
			return 'error_pack';
		}

		// What is in the error log is counted before it is emptied.
		if ($name === $this->main()) {
			$this->collect(20);
		}

		$path = $logs[$name];
		$folder = $this->folder();

		if (!is_dir($folder) && !@mkdir($folder, 0700)) {
			return 'error_pack';
		}

		// Nobody reads them from outside, also where the folder lies in the open part of the server.
		foreach (['.htaccess' => "Require all denied\nDeny from all\n", 'index.html' => ''] as $file => $text) {
			if (!is_file($folder . $file)) {
				@file_put_contents($folder . $file, $text);
			}
		}

		$f = @fopen($path, 'r+b');

		if (!$f) {
			return 'error_pack';
		}

		if (!flock($f, LOCK_EX | LOCK_NB)) {
			fclose($f);

			return 'error_busy';
		}

		$size = fstat($f)['size'];
		$target =
			$folder .
			preg_replace('/[^A-Za-z0-9_-]+/', '-', substr($name, 0, -4)) .
			'-' .
			date('Y-m-d-His') .
			'-' .
			bin2hex(random_bytes(3)) .
			'.log.gz';
		$ok = $size > 0 && ($gz = gzopen($target, 'wb6'));

		if ($ok) {
			$hash = hash_init('sha256');
			$left = $size;

			while ($left > 0 && ($part = fread($f, min(262144, $left))) !== false && $part !== '') {
				hash_update($hash, $part);
				$ok = $ok && gzwrite($gz, $part) === strlen($part);
				$left -= strlen($part);
			}

			$ok = gzclose($gz) && $ok && $left === 0;

			if ($ok) {
				$again = hash_init('sha256');
				$gz = gzopen($target, 'rb');

				while ($gz && !gzeof($gz)) {
					hash_update($again, (string) gzread($gz, 262144));
				}

				if ($gz) {
					gzclose($gz);
				}

				$ok = hash_equals(hash_final($hash), hash_final($again));
			}
		}

		if ($ok) {
			// What was written meanwhile stays in the log.
			clearstatcache();
			fseek($f, $size);
			$tail = stream_get_contents($f);
			ftruncate($f, 0);
			rewind($f);

			if ($tail !== false && $tail !== '') {
				fwrite($f, $tail);
			}

			fflush($f);
			@chmod($target, 0600);

			if ($name === $this->main()) {
				$this->core->keep('log', ['name' => $name, 'pos' => 0, 'head' => md5(''), 'len' => 0, 'part' => 0]);
			}
		} elseif (is_file($target)) {
			unlink($target);
		}

		flock($f, LOCK_UN);
		fclose($f);

		return $ok ? '' : 'error_pack';
	}

	// Called by the hosting account: packs what has grown too big, and removes packed logs that are too old.
	public function tidy() {
		$out = ['packed' => 0, 'removed' => 0];

		if (!$this->core->setting('tidy')) {
			return $out;
		}

		$limit = max(1, (int) $this->core->setting('size', 10)) * 1048576;

		foreach ($this->logs() as $name => $path) {
			if (strpos($name, 'PHP: ') !== 0 && filesize($path) >= $limit && $this->pack($name) === '') {
				$out['packed']++;
			}
		}

		$keep = max(7, (int) $this->core->setting('keeplogs', 180)) * 86400;

		foreach ($this->packed() as $file) {
			$path = $this->packedPath($file['name']);

			if ($path !== '' && filemtime($path) < time() - $keep && unlink($path)) {
				$out['removed']++;
			}
		}

		return $out;
	}
}
