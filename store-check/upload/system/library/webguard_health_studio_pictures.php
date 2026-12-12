<?php
/**
 * Health Studio: the picture folder, where pictures are used, and lighter copies of what shoppers load.
 * An original picture is never changed, moved or deleted.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Health_Studio_Pictures {
	const HEAVY = 512000;
	const HUGE = 1048576;
	const SHOWN_HEAVY = 307200;
	const MAX_FILES = 300000;
	const WIDE = 4000;
	const COPIES = 'cache/webguard-health/';
	const IMAGES = 'jpe?g|jfif|png|gif|webp|avif|svg|bmp|ico';

	private $registry;
	private $h;
	private $there = [];
	private $hosts;
	private $home;

	public function __construct($registry, $health) {
		$this->registry = $registry;
		$this->h = $health;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	private function t($name) {
		return '`' . DB_PREFIX . $name . '`';
	}

	private function rows($sql) {
		return $this->db->query($sql)->rows;
	}

	// A picture as the store names it, decoded.
	public static function path($value) {
		return trim(Webguard_Health_Studio::text($value));
	}

	// A picture path must stay inside the image folder.
	public static function inside($path) {
		return $path !== '' &&
			strpos($path, '..') === false &&
			strpos($path, "\0") === false &&
			$path[0] !== '/' &&
			$path[0] !== '\\' &&
			strpos($path, ':') === false;
	}

	public function isThere($path) {
		if (!isset($this->there[$path])) {
			if (count($this->there) > 20000) {
				$this->there = [];
			}

			$this->there[$path] = self::inside($path) && is_file(DIR_IMAGE . $path);
		}

		return $this->there[$path];
	}

	// Whether something lies in a folder that cannot be read, so that nobody can say it is not there.
	public function shut($path) {
		$path = self::path($path);

		foreach (['', 'catalog'] as $folder) {
			if (is_dir(DIR_IMAGE . $folder) && !is_readable(DIR_IMAGE . $folder)) {
				return true;
			}
		}

		if (!is_dir(DIR_IMAGE)) {
			return true;
		}

		for (
			$up = self::inside($path) ? dirname($path) : '.';
			$up !== '.' && $up !== '/' && $up !== '\\' && $up !== '';
			$up = dirname($up)
		) {
			if (is_dir(DIR_IMAGE . $up) && !is_readable(DIR_IMAGE . $up)) {
				return true;
			}
		}

		return false;
	}

	// A small picture for a list of the admin, made the way OpenCart makes them. Not of one that would take all the memory.
	public function thumb($path) {
		if ($path === '' || !$this->isThere($path) || !$this->fits($path, 16000000)) {
			return '';
		}

		$this->load->model('tool/image');
		$url = Webguard_Health_Studio::quiet(function () use ($path) {
			return $this->model_tool_image->resize($path, 100, 100);
		});

		return is_string($url) ? $url : '';
	}

	// Whether a picture can be opened here: a kind GD reads, not too many pixels, and room for them.
	private function fits($path, $pixels) {
		$info = Webguard_Health_Studio::quiet(function () use ($path) {
			return getimagesize(DIR_IMAGE . $path);
		});

		if (!is_array($info) || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, 18], true)) {
			return false;
		}

		$limit = self::memory();

		return $info[0] * $info[1] <= $pixels &&
			(!$limit || $info[0] * $info[1] * 5 + memory_get_usage() < $limit - 16777216);
	}

	private static function low($path) {
		return md5(mb_strtolower($path, 'UTF-8'));
	}

	// ---- the parts of a run ----

	public function part($part, &$work, $until) {
		$name = 'part' . ucfirst($part);

		return $this->$name($work, $until);
	}

	private function put($run, $rows) {
		foreach (array_chunk($rows, 200) as $some) {
			$values = [];

			foreach ($some as $r) {
				$values[] =
					'(' .
					(int) $run .
					", '" .
					self::low($r[0]) .
					"', '" .
					md5($r[0]) .
					"', '" .
					$r[1] .
					"', " .
					(int) $r[2] .
					', ' .
					$this->h->quote($r[0]) .
					', ' .
					$this->h->quote($r[3]) .
					', ' .
					($r[4] ? 1 : 0) .
					', ' .
					(empty($r[5]) ? 0 : 1) .
					')';
			}

			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->h->table('use') .
					' (run_id, mark, exact, kind, id, path, name, off, full) VALUES ' .
					implode(',', $values)
			);
		}
	}

	// Where the store's own forms name a picture.
	private function partUses(&$work, $until) {
		$lang = $this->h->shownLanguage();
		$p = DB_PREFIX;
		$sources = [
			'product' => "SELECT p.product_id AS id, p.product_id AS at, d.name, p.image, p.status = 0 AS off FROM `{$p}product` p LEFT JOIN `{$p}product_description` d ON (d.product_id = p.product_id AND d.language_id = {$lang}) WHERE p.product_id > {at} AND p.image <> '' ORDER BY p.product_id LIMIT 1000",
			'product_extra' => "SELECT i.product_id AS id, i.product_image_id AS at, d.name, i.image, p.status = 0 AS off FROM `{$p}product_image` i JOIN `{$p}product` p ON (p.product_id = i.product_id) LEFT JOIN `{$p}product_description` d ON (d.product_id = p.product_id AND d.language_id = {$lang}) WHERE i.product_image_id > {at} AND i.image <> '' ORDER BY i.product_image_id LIMIT 1000",
			'category' => "SELECT c.category_id AS id, c.category_id AS at, d.name, c.image, c.status = 0 AS off FROM `{$p}category` c LEFT JOIN `{$p}category_description` d ON (d.category_id = c.category_id AND d.language_id = {$lang}) WHERE c.category_id > {at} AND c.image <> '' ORDER BY c.category_id LIMIT 1000",
			'manufacturer' => "SELECT m.manufacturer_id AS id, m.manufacturer_id AS at, m.name, m.image, 0 AS off FROM `{$p}manufacturer` m WHERE m.manufacturer_id > {at} AND m.image <> '' ORDER BY m.manufacturer_id LIMIT 1000",
			'banner' => "SELECT b.banner_id AS id, i.banner_image_id AS at, CONCAT(b.name, ', ', i.title) AS name, i.image, (b.status = 0 OR l.language_id IS NULL) AS off FROM `{$p}banner_image` i JOIN `{$p}banner` b ON (b.banner_id = i.banner_id) LEFT JOIN `{$p}language` l ON (l.language_id = i.language_id AND l.status = 1) WHERE i.banner_image_id > {at} AND i.image <> '' ORDER BY i.banner_image_id LIMIT 1000",
			'option' => "SELECT v.option_id AS id, v.option_value_id AS at, d.name, v.image, 0 AS off FROM `{$p}option_value` v LEFT JOIN `{$p}option_value_description` d ON (d.option_value_id = v.option_value_id AND d.language_id = {$lang}) WHERE v.option_value_id > {at} AND v.image <> '' ORDER BY v.option_value_id LIMIT 1000",
			'setting' => "SELECT s.store_id AS id, s.setting_id AS at, s.`key` AS name, s.value AS image, 0 AS off FROM `{$p}setting` s WHERE s.setting_id > {at} AND s.`key` IN ('config_logo', 'config_icon', 'config_image') AND s.value <> '' ORDER BY s.setting_id LIMIT 1000"
		];
		$kinds = array_keys($sources);
		$i = isset($work['more']['i']) ? (int) $work['more']['i'] : 0;

		while (isset($kinds[$i])) {
			$rows = $this->rows(str_replace('{at}', (int) $work['after'], $sources[$kinds[$i]]));
			$uses = [];

			foreach ($rows as $row) {
				$path = self::path($row['image']);

				if ($path !== '') {
					$uses[] = [
						$path,
						$kinds[$i],
						$row['id'],
						Webguard_Health_Studio::text($row['name']),
						(int) $row['off'],
						0
					];
				}

				$work['after'] = (int) $row['at'];
			}

			$this->put($work['run'], $uses);

			if (count($rows) < 1000) {
				$i++;
				$work['after'] = 0;
			}

			$work['more']['i'] = $i;

			if (microtime(true) > $until && isset($kinds[$i])) {
				return false;
			}
		}

		return true;
	}

	private function hosts() {
		if ($this->hosts === null) {
			$this->hosts = [];
			$urls = [
				defined('HTTP_CATALOG') ? HTTP_CATALOG : HTTP_SERVER,
				defined('HTTPS_CATALOG') ? HTTPS_CATALOG : HTTPS_SERVER
			];

			foreach ($this->rows('SELECT url, `ssl` FROM ' . $this->t('store')) as $row) {
				$urls[] = $row['url'];
				$urls[] = $row['ssl'];
			}

			foreach ($urls as $url) {
				$host = self::host($url);

				if ($host !== '') {
					$this->hosts[$host][self::folder($url)] = true;
				}
			}

			$this->home = self::folder($urls[0]);
		}

		return $this->hosts;
	}

	// The folder of an address, / where there is none.
	private static function folder($url) {
		return rtrim((string) parse_url((string) $url, PHP_URL_PATH), '/') . '/';
	}

	// Whether an address in a text leads to the picture folder of this store. In a shop in a folder, or beside
	// another website, the same words can lead elsewhere.
	private function ours($host, $slash, $folder) {
		$hosts = $this->hosts();

		if ($host !== '') {
			$host = self::host($host);

			return isset($hosts[$host]['/' . ltrim($folder, '/')]);
		}

		return $slash !== '' ? '/' . $folder === $this->home : $folder === '' || $folder === './';
	}

	// Pictures a text names. Each: path, whether the text shows the file itself.
	public function inText($text) {
		$text = str_replace(['\\/', '\\"', '\\u0026'], ['/', '"', '&'], Webguard_Health_Studio::text($text));
		$text = preg_replace_callback(
			'/\\\\u([0-9a-fA-F]{4})/',
			function ($m) {
				return html_entity_decode('&#x' . $m[1] . ';', ENT_QUOTES, 'UTF-8');
			},
			$text
		);
		$text = html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8');
		$out = [];

		if (preg_match_all('~\bsrc\s*=\s*(?:"([^"<>]+)"|\'([^\'<>]+)\'|([^"\'\s<>]+))~i', $text, $m, PREG_SET_ORDER)) {
			foreach ($m as $one) {
				$url = trim(end($one));

				if (
					preg_match(
						'~^(?:(?:https?:)?//([^/\s]+))?(/?)((?:[^?#\s"]*?/)?)image/(catalog/[^?#]+\.(?:' .
							self::IMAGES .
							'))(?:[?#]|$)~i',
						$url,
						$found
					) &&
					$this->ours($found[1], $found[2], $found[3])
				) {
					$path = trim($found[4]);
					$decoded = rawurldecode($path);
					$path = !$this->isThere($path) && mb_check_encoding($decoded, 'UTF-8') ? $decoded : $path;
					$out[$path] = true;
				}
			}
		}

		// Any mention at all counts as used, also one that only looks like it.
		foreach (
			[$text, strpos($text, '%') !== false ? Webguard_Health_Studio::utf8(rawurldecode($text)) : '']
			as $one
		) {
			if (
				$one !== '' &&
				preg_match_all(
					'~(?=(catalog/[^"<>\r\n\\\\]{1,240}?\.(?:' . self::IMAGES . ')(?:\.(?:' . self::IMAGES . '))*))~iu',
					$one,
					$m
				)
			) {
				foreach ($m[1] as $path) {
					$out += [$path => false];
				}
			}
		}

		return $out;
	}

	// Every text column of every table that could name a picture.
	private function partTexts(&$work, $until) {
		if (!isset($work['more']['tables'])) {
			$work['more'] = ['tables' => $this->textTables(), 'i' => 0];
		}

		$on = $this->h->languages();

		while (isset($work['more']['tables'][$work['more']['i']])) {
			[$table, $columns, $keys, $lang, $number] = $work['more']['tables'][$work['more']['i']];
			$where = [];
			$take = [];
			$to = 0;
			$name = '`' . DB_PREFIX . $table . '`';

			if ($number) {
				$edge = $this->rows(
					'SELECT MAX(k) AS k FROM (SELECT `' .
						$keys[0] .
						'` AS k FROM ' .
						$name .
						' WHERE `' .
						$keys[0] .
						'` > ' .
						(int) $work['after'] .
						' ORDER BY `' .
						$keys[0] .
						'` LIMIT 300) x'
				);
				$to = $edge && $edge[0]['k'] !== null ? (int) $edge[0]['k'] : 0;
			}

			foreach ($columns as $c) {
				$where[] = '`' . $c . "` LIKE '%catalog%'";
				$take[] = '`' . $c . '`';
			}

			foreach ($keys as $c) {
				$take[] = '`' . $c . '`';
			}

			$rows =
				$number && !$to
					? []
					: $this->rows(
						'SELECT ' .
							implode(', ', array_unique($take)) .
							' FROM ' .
							$name .
							' WHERE (' .
							implode(' OR ', $where) .
							')' .
							($number
								? ' AND `' .
									$keys[0] .
									'` > ' .
									(int) $work['after'] .
									' AND `' .
									$keys[0] .
									'` <= ' .
									$to
								: ($keys ? ' ORDER BY `' . implode('`, `', $keys) . '`' : '') .
									' LIMIT ' .
									(int) $work['after'] .
									', 200')
					);
			$kinds = [
				'product_description' => 'product_text',
				'category_description' => 'category_text',
				'information_description' => 'info_text',
				'module' => 'module'
			];
			$kind = isset($kinds[$table]) ? $kinds[$table] : 'other';
			$known = $kind !== 'other' ? $this->known($table, $rows, $keys) : [];
			$uses = [];

			foreach ($rows as $row) {
				$id = $kind !== 'other' ? (int) $row[$keys[0]] : 0;
				$off = $lang && !isset($on[(int) $row['language_id']]) ? 1 : 0;

				if ($kind !== 'other' && $kind !== 'module') {
					$off = $off || empty($known[$id][1]) ? 1 : 0;
				}

				foreach ($columns as $c) {
					foreach ($this->inText($row[$c]) as $path => $full) {
						$uses[] = [
							(string) $path,
							$kind,
							$id,
							$kind === 'other' ? $table : (isset($known[$id]) ? $known[$id][0] : ''),
							$off,
							$full
						];
					}
				}
			}

			// A file shown somewhere stays marked so, whatever else names it.
			usort($uses, function ($a, $b) {
				return $a[4] - $b[4] ? $a[4] - $b[4] : (int) $b[5] - (int) $a[5];
			});
			$this->put($work['run'], $uses);
			$work['after'] = $number ? $to : $work['after'] + count($rows);

			if ($number ? !$to : count($rows) < 200) {
				$work['more']['i']++;
				$work['after'] = 0;
			}

			if (microtime(true) > $until && isset($work['more']['tables'][$work['more']['i']])) {
				return false;
			}
		}

		return true;
	}

	private function known($table, $rows, $keys) {
		$ids = [];

		foreach ($rows as $row) {
			$ids[(int) $row[$keys[0]]] = true;
		}

		if (!$ids) {
			return [];
		}

		$in = implode(',', array_keys($ids));
		$lang = $this->h->shownLanguage();
		$p = DB_PREFIX;
		$sql = [
			'product_description' => "SELECT t.product_id AS id, d.name, t.status FROM `{$p}product` t LEFT JOIN `{$p}product_description` d ON (d.product_id = t.product_id AND d.language_id = {$lang}) WHERE t.product_id IN ({$in})",
			'category_description' => "SELECT t.category_id AS id, d.name, t.status FROM `{$p}category` t LEFT JOIN `{$p}category_description` d ON (d.category_id = t.category_id AND d.language_id = {$lang}) WHERE t.category_id IN ({$in})",
			'information_description' => "SELECT t.information_id AS id, d.title AS name, t.status FROM `{$p}information` t LEFT JOIN `{$p}information_description` d ON (d.information_id = t.information_id AND d.language_id = {$lang}) WHERE t.information_id IN ({$in})",
			'module' => "SELECT module_id AS id, name, 1 AS status FROM `{$p}module` WHERE module_id IN ({$in})"
		];
		$out = [];

		foreach ($this->rows($sql[$table]) as $row) {
			$out[(int) $row['id']] = [Webguard_Health_Studio::text($row['name']), (int) $row['status']];
		}

		return $out;
	}

	private function textTables() {
		$out = [];
		$like = addcslashes(DB_PREFIX, '_%');

		foreach ($this->rows("SHOW TABLES LIKE '" . $this->db->escape($like) . "%'") as $row) {
			$table = substr(current($row), strlen(DB_PREFIX));

			// Visits, customers and orders name no files of the picture folder, and these grow without end.
			if (
				!preg_match('/^[a-z0-9_]+$/iD', $table) ||
				preg_match(
					'/^(session|cart|order(_.*)?|customer(_(?!group).*)?|address|api(_.*)?|statistics|zone(_.*)?|country|geo_zone|seo_url|return(_.*)?|extension(_.*)?|event|user_group|webguard_.*)$/i',
					$table
				)
			) {
				continue;
			}

			$columns = [];
			$keys = [];
			$lang = false;
			$number = false;

			foreach ($this->rows('SHOW COLUMNS FROM `' . DB_PREFIX . $table . '`') as $c) {
				$name = isset($c['Field']) ? $c['Field'] : '';

				if (!preg_match('/^[a-z0-9_]+$/iD', $name)) {
					continue;
				}

				if ($c['Key'] === 'PRI') {
					$number = $keys ? $number : (bool) preg_match('/^(big|medium|small)?int/i', $c['Type']);
					$keys[] = $name;
				}

				$lang = $lang || $name === 'language_id';

				if (
					preg_match('/text|json|^varchar\((\d+)\)/i', $c['Type'], $m) &&
					(!isset($m[1]) || (int) $m[1] >= 32)
				) {
					$columns[] = $name;
				}
			}

			// These name pictures in their own column, which was read already.
			if (
				in_array(
					$table,
					['product', 'product_image', 'category', 'manufacturer', 'banner_image', 'option_value'],
					true
				)
			) {
				continue;
			}

			if ($columns) {
				$lang = $lang && in_array('language_id', $keys, true);
				$out[] = [$table, $columns, $keys, $lang, $number];
			}
		}

		return $out;
	}

	// Files of the theme and of scripts.
	private function partTheme(&$work, $until) {
		$base = rtrim(str_replace('\\', '/', $this->h->catalogFolder()), '/');

		if (!isset($work['more']['folders'])) {
			$work['more'] = ['folders' => ['view'], 'n' => 0];
		}

		while ($work['more']['folders'] && $work['more']['n'] < 20000) {
			$folder = array_pop($work['more']['folders']);
			$full = $base . '/' . $folder;
			$names = is_dir($full) && !is_link($full) && is_readable($full) ? scandir($full) : [];
			$uses = [];

			if (is_dir($full) && !is_link($full) && !is_readable($full)) {
				$work['failed']['pic_unused'] = 1;
			}

			foreach (is_array($names) ? $names : [] as $name) {
				if ($name === '.' || $name === '..') {
					continue;
				}

				if (is_dir($full . '/' . $name)) {
					$work['more']['folders'][] = $folder . '/' . $name;
				} elseif (preg_match('/\.(twig|tpl|css|js|php|html|json)$/i', $name)) {
					$work['more']['n']++;
					$text = Webguard_Health_Studio_Checks::fileText($full . '/' . $name, 0, 524288);

					if ($text === null) {
						$work['failed']['pic_unused'] = 1;

						continue;
					}

					if (strpos($text, 'catalog') !== false) {
						foreach ($this->inText($text) as $path => $shown) {
							$uses[] = [(string) $path, 'theme', 0, $folder . '/' . $name, 0, 0];
						}
					}
				}
			}

			$this->put($work['run'], $uses);

			if (microtime(true) > $until && $work['more']['folders']) {
				return false;
			}
		}

		if ($work['more']['folders']) {
			$work['failed']['pic_unused'] = 1;
		}

		return true;
	}

	// A program a server may run, or a file that changes how the server treats the folder.
	public static function isProgram($name) {
		$name = strtolower((string) $name);

		if ($name === '.user.ini' || $name === 'php.ini' || strpos($name, '.ht') === 0) {
			return true;
		}

		return (bool) preg_match(
			'/\.(php\d?|phtml|pht|phps|phar|cgi|pl|py|rb|sh|bash|asp|aspx|ashx|jsp|jspx|exe|dll|bat|cmd)$/',
			$name
		) || (bool) preg_match('/\.(php\d?|phtml|phar)\./', $name);
	}

	private function partFiles(&$work, $until) {
		$base = rtrim(str_replace('\\', '/', DIR_IMAGE), '/');

		if (!isset($work['more']['folders'])) {
			$work['more'] = ['folders' => ['cache', 'catalog'], 'n' => 0, 'skip' => 0];
			$work['facts'] = [
				'pictures' => 0,
				'bytes' => 0,
				'heavy' => 0,
				'huge' => 0,
				'cache' => 0,
				'cacheBytes' => 0,
				'partial' => 0,
				'unread' => 0
			];
		}

		$more = &$work['more'];
		$facts = &$work['facts'];

		while ($more['folders']) {
			$folder = $more['folders'][count($more['folders']) - 1];
			$names =
				is_dir($base . '/' . $folder) && !is_link($base . '/' . $folder) && is_readable($base . '/' . $folder)
					? scandir($base . '/' . $folder)
					: [];
			$names = is_array($names) ? array_values(array_diff($names, ['.', '..'])) : [];

			// A folder that cannot be read may hold anything. What was not found is then not called so.
			if (
				is_dir($base . '/' . $folder) &&
				!is_link($base . '/' . $folder) &&
				!is_readable($base . '/' . $folder)
			) {
				$facts['unread'] = 1;
			}

			$inCache = $folder === 'cache' || strpos($folder, 'cache/') === 0;
			$rows = [];
			$below = isset($more['below']) ? $more['below'] : [];

			for ($i = $more['skip']; $i < count($names); $i++) {
				$path = $folder . '/' . $names[$i];
				$full = $base . '/' . $path;

				if (is_link($full)) {
					continue;
				}

				if (is_dir($full)) {
					// Our own copies are told apart.
					if (strpos($path . '/', self::COPIES) !== 0) {
						$below[] = $path;
					}

					continue;
				}

				if (++$more['n'] > self::MAX_FILES) {
					$facts['partial'] = 1;
					$this->file($work['run'], $rows);
					$more['folders'] = [];

					return true;
				}

				$row = $this->look($path, $full, $names[$i], $inCache, $facts);

				if ($row) {
					$rows[] = $row;
				}

				if (count($rows) >= 500) {
					$this->file($work['run'], $rows);
					$rows = [];
				}

				if ($i % 20 === 0 && microtime(true) > $until) {
					$i++;

					break;
				}
			}

			$this->file($work['run'], $rows);

			if ($i < count($names)) {
				$more['skip'] = $i;
				$more['below'] = $below;

				return false;
			}

			array_pop($more['folders']);
			$more['folders'] = array_merge($more['folders'], $below);
			$more['skip'] = 0;
			$more['below'] = [];

			if (microtime(true) > $until && $more['folders']) {
				return false;
			}
		}

		return true;
	}

	private function look($path, $full, $name, $inCache, &$facts) {
		$bytes = (int) Webguard_Health_Studio::quiet(function () use ($full) {
			return filesize($full);
		});
		$picture = preg_match('/\.(' . self::IMAGES . ')$/i', $name);

		if ($inCache) {
			$facts['cache'] += $picture ? 1 : 0;
			$facts['cacheBytes'] += $picture ? $bytes : 0;

			// OpenCart's own folder of copies is only counted, except for a program in it.
			return self::isProgram($name) ? [$path, $bytes, 0, 0, 'code', 0] : null;
		}

		// Pictures too, of kinds a page rarely shows.
		if (!$picture && preg_match('/\.(heic|heif|tiff?|jxl|jp2|svgz|apng)$/i', $name)) {
			return null;
		}

		if (!$picture) {
			return self::isProgram($name)
				? [$path, $bytes, 0, 0, 'code', 0]
				: ($name === 'index.html' && !$bytes
					? null
					: [$path, $bytes, 0, 0, 'other', 0]);
		}

		$facts['pictures']++;
		$facts['bytes'] += $bytes;
		$facts['heavy'] += $bytes >= self::HEAVY ? 1 : 0;
		$facts['huge'] += $bytes >= self::HUGE ? 1 : 0;
		$kind = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
		$kind = in_array($kind, ['jpeg', 'jfif'], true) ? 'jpg' : $kind;
		$w = $h = 0;

		if (in_array($kind, ['jpg', 'png', 'gif', 'webp'], true)) {
			$info = $bytes
				? Webguard_Health_Studio::quiet(function () use ($full) {
					return getimagesize($full);
				})
				: false;

			if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
				[$w, $h] = $info;
				$types = [
					'image/jpeg' => 'jpg',
					'image/png' => 'png',
					'image/gif' => 'gif',
					'image/webp' => 'webp',
					'image/avif' => 'avif',
					'image/bmp' => 'bmp',
					'image/x-ms-bmp' => 'bmp',
					'image/svg+xml' => 'svg'
				];
				$kind = isset($info['mime'], $types[$info['mime']]) ? $types[$info['mime']] : 'else';
			} else {
				$kind = self::sniff($full, $bytes);
			}
		}

		return [
			$path,
			$bytes,
			(int) $w,
			(int) $h,
			$kind,
			(int) Webguard_Health_Studio::quiet(function () use ($full) {
				return filemtime($full);
			})
		];
	}

	// Content PHP cannot measure may still be a picture.
	private static function sniff($full, $bytes) {
		$head = $bytes
			? (string) Webguard_Health_Studio::quiet(function () use ($full) {
				return file_get_contents($full, false, null, 0, 512);
			})
			: '';

		if (substr($head, 4, 8) === 'ftypavif') {
			return 'avif';
		}

		if (stripos($head, '<svg') !== false) {
			return 'svg';
		}

		return $head === '' && $bytes ? 'blind' : 'bad';
	}

	private function file($run, $rows) {
		foreach (array_chunk($rows, 200) as $some) {
			$values = [];

			foreach ($some as $r) {
				$exact = mb_check_encoding($r[0], 'UTF-8') && mb_strlen($r[0], 'UTF-8') <= 255;
				$values[] =
					'(' .
					(int) $run .
					", '" .
					md5($r[0]) .
					"', '" .
					($exact ? self::low($r[0]) : md5($r[0])) .
					"', " .
					$this->h->quote($r[0]) .
					', ' .
					($exact ? 1 : 0) .
					', ' .
					(int) $r[1] .
					', ' .
					(int) $r[2] .
					', ' .
					(int) $r[3] .
					", '" .
					$r[4] .
					"', '', " .
					(int) $r[5] .
					')';
			}

			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->h->table('file') .
					' (run_id, mark, low, path, exact, bytes, w, h, kind, hash, made) VALUES ' .
					implode(',', $values)
			);
		}
	}

	// The same file twice. Only files of the same weight and size are read in full.
	private function partSame(&$work, $until) {
		$file = $this->h->table('file');
		$run = (int) $work['run'];

		do {
			$rows = $this->rows(
				'SELECT f.mark, f.path FROM ' .
					$file .
					' f JOIN (SELECT bytes, w, h FROM ' .
					$file .
					' WHERE run_id = ' .
					$run .
					" AND exact = 1 AND kind NOT IN ('other', 'code') AND bytes BETWEEN 1 AND 31457280 GROUP BY bytes, w, h HAVING COUNT(*) > 1) s ON (s.bytes = f.bytes AND s.w = f.w AND s.h = f.h) WHERE f.run_id = " .
					$run .
					" AND f.exact = 1 AND f.hash = '' AND f.kind NOT IN ('other', 'code') LIMIT 100"
			);

			foreach ($rows as $row) {
				$hash = Webguard_Health_Studio::quiet(function () use ($row) {
					return md5_file(DIR_IMAGE . $row['path']);
				});
				$this->db->query(
					'UPDATE ' .
						$file .
						" SET hash = '" .
						(is_string($hash) ? $hash : '-') .
						"' WHERE run_id = " .
						$run .
						" AND mark = '" .
						$row['mark'] .
						"'"
				);
			}

			if ($rows && microtime(true) > $until) {
				return false;
			}
		} while ($rows);

		$first = [];

		foreach (
			$this->rows(
				'SELECT f.path, f.hash, f.bytes FROM ' .
					$file .
					' f JOIN (SELECT hash FROM ' .
					$file .
					' WHERE run_id = ' .
					$run .
					" AND hash NOT IN ('', '-') GROUP BY hash HAVING COUNT(*) > 1) s ON (s.hash = f.hash) WHERE f.run_id = " .
					$run .
					' ORDER BY f.hash, f.path LIMIT 50000'
			)
			as $row
		) {
			if (!isset($first[$row['hash']])) {
				$first[$row['hash']] = $row['path'];
			} else {
				$this->h->found(
					'pic_same',
					'file',
					0,
					$row['path'],
					$row['path'],
					self::size($row['bytes']) . ', the same as ' . $first[$row['hash']]
				);
			}
		}

		return true;
	}

	public static function size($bytes) {
		return $bytes >= 1048576
			? number_format($bytes / 1048576, 1) . ' MB'
			: ($bytes >= 1024
				? number_format($bytes / 1024, 0) . ' KB'
				: (int) $bytes . ' bytes');
	}

	private function partPictures(&$work, $until) {
		$steps = ['missing', 'strange', 'weight', 'kinds', 'shown', 'small', 'memory', 'unused'];
		$i = isset($work['more']['i']) ? (int) $work['more']['i'] : 0;

		while (isset($steps[$i])) {
			$name = 'find' . ucfirst($steps[$i]);
			$ready = $this->$name((int) $work['run'], $work);
			$this->h->flush((int) $work['run']);

			if ($ready) {
				$i++;
				$work['after'] = 0;
			}

			$work['more']['i'] = $i;

			if (microtime(true) > $until && isset($steps[$i])) {
				return false;
			}
		}

		return true;
	}

	private static function kind($use) {
		$map = [
			'product' => 'product',
			'product_extra' => 'product',
			'product_text' => 'product',
			'category' => 'category',
			'category_text' => 'category',
			'info_text' => 'information',
			'manufacturer' => 'manufacturer',
			'banner' => 'banner',
			'option' => 'option',
			'module' => 'module',
			'setting' => 'setting'
		];

		return isset($map[$use]) ? $map[$use] : 'file';
	}

	private static function place($use) {
		$map = [
			'product' => 'Main picture',
			'product_extra' => 'Extra picture',
			'product_text' => 'In the description',
			'category' => 'Picture of the category',
			'category_text' => 'In the description',
			'info_text' => 'In the text',
			'manufacturer' => 'Picture of the brand',
			'banner' => 'Banner',
			'option' => 'Option value',
			'module' => 'Module',
			'setting' => 'Store setting'
		];

		return isset($map[$use]) ? $map[$use] : '';
	}

	private static function label($row) {
		$words = ['config_logo' => 'Store logo', 'config_icon' => 'Store icon', 'config_image' => 'Store picture'];

		return $row['kind'] === 'setting' && isset($words[$row['name']])
			? $words[$row['name']]
			: ($row['name'] !== ''
				? $row['name']
				: ucfirst(self::kind($row['kind'])) . ' ' . (int) $row['id']);
	}

	// Named somewhere, but not on the server. The main picture of a product has a check of its own.
	private function findMissing($run, &$work) {
		$rows = $this->rows(
			'SELECT u.kind, u.id, u.path, u.name, u.off, u.full FROM ' .
				$this->h->table('use') .
				' u LEFT JOIN ' .
				$this->h->table('file') .
				' f ON (f.run_id = ' .
				$run .
				' AND f.mark = u.exact) WHERE u.run_id = ' .
				$run .
				" AND f.mark IS NULL AND (u.kind IN ('product_extra', 'category', 'manufacturer', 'banner', 'option', 'setting') OR (u.full = 1 AND u.kind IN ('product_text', 'category_text', 'info_text', 'module'))) ORDER BY u.mark, u.kind, u.id LIMIT " .
				(int) $work['after'] .
				', 2000'
		);

		foreach ($rows as $row) {
			if (!$this->isThere($row['path']) && $this->shut($row['path'])) {
				$work['failed'][$row['full'] ? 'pic_text' : 'pic_missing'] = 1;
			} elseif (!$this->isThere($row['path'])) {
				$this->h->found(
					$row['full'] ? 'pic_text' : 'pic_missing',
					self::kind($row['kind']),
					$row['id'],
					$row['path'],
					self::label($row),
					self::place($row['kind']) . ', ' . $row['path'],
					(int) $row['off']
				);
			}
		}

		$work['after'] += count($rows);

		return count($rows) < 2000;
	}

	private function findStrange($run, &$work) {
		foreach (
			$this->rows(
				'SELECT path, bytes, kind FROM ' .
					$this->h->table('file') .
					' WHERE run_id = ' .
					$run .
					" AND kind IN ('code', 'other') ORDER BY path LIMIT 20000"
			)
			as $row
		) {
			$this->h->found(
				$row['kind'] === 'code' ? 'pic_programs' : 'pic_other',
				'file',
				0,
				$row['path'],
				$row['path'],
				self::size($row['bytes'])
			);
		}

		return true;
	}

	private function findWeight($run, &$work) {
		foreach (
			$this->rows(
				'SELECT path, bytes, w, h FROM ' .
					$this->h->table('file') .
					' WHERE run_id = ' .
					$run .
					" AND kind NOT IN ('code', 'other') AND (bytes >= " .
					self::HEAVY .
					' OR w > ' .
					self::WIDE .
					' OR h > ' .
					self::WIDE .
					') ORDER BY bytes DESC LIMIT 20000'
			)
			as $row
		) {
			$note =
				self::size($row['bytes']) . ((int) $row['w'] ? ', ' . (int) $row['w'] . ' x ' . (int) $row['h'] : '');

			if ((int) $row['bytes'] >= self::HEAVY) {
				$this->h->found(
					(int) $row['bytes'] >= self::HUGE ? 'pic_huge' : 'pic_heavy',
					'file',
					0,
					$row['path'],
					$row['path'],
					$note
				);
			}

			if (max((int) $row['w'], (int) $row['h']) > self::WIDE) {
				$this->h->found('pic_wide', 'file', 0, $row['path'], $row['path'], $note);
			}
		}

		return true;
	}

	// What the file says it is, and what it is.
	private function findKinds($run, &$work) {
		$rows = $this->rows(
			'SELECT f.path, f.kind, f.low, f.bytes, f.mark FROM ' .
				$this->h->table('file') .
				' f WHERE f.run_id = ' .
				$run .
				" AND f.kind NOT IN ('code', 'other', 'blind') AND ((f.path REGEXP '[.](jpg|jpeg|jfif)$' AND f.kind <> 'jpg') OR (f.path LIKE '%.png' AND f.kind <> 'png') OR (f.path LIKE '%.gif' AND f.kind <> 'gif') OR (f.path LIKE '%.webp' AND f.kind <> 'webp')) ORDER BY f.mark LIMIT " .
				(int) $work['after'] .
				', 2000'
		);
		$uses = $this->usesOf(array_column($rows, 'low'), $run);

		foreach ($rows as $row) {
			$used = isset($uses[$row['low']]);

			if ($row['kind'] === 'bad') {
				// A spoiled file nobody uses harms nobody. It is listed as unused.
				if ($used) {
					$this->h->found(
						'pic_broken',
						'file',
						0,
						$row['path'],
						$row['path'],
						(int) $row['bytes'] ? self::size($row['bytes']) : 'The file is empty'
					);
				}
			} else {
				$this->h->found(
					'pic_type',
					'file',
					0,
					$row['path'],
					$row['path'],
					'It is ' . ($row['kind'] === 'else' ? 'another kind' : strtoupper($row['kind']))
				);
			}
		}

		$work['after'] += count($rows);

		return count($rows) < 2000;
	}

	// Heavy files a page loads as they are, with no smaller copy in between.
	private function findShown($run, &$work) {
		foreach (
			$this->rows(
				'SELECT u.kind, u.id, u.path, u.name, u.off, f.bytes FROM ' .
					$this->h->table('use') .
					' u JOIN ' .
					$this->h->table('file') .
					' f ON (f.run_id = ' .
					$run .
					' AND f.mark = u.exact) WHERE u.run_id = ' .
					$run .
					' AND f.bytes >= ' .
					self::SHOWN_HEAVY .
					" AND f.kind NOT IN ('code', 'other') AND ((u.full = 1 AND u.kind IN ('product_text', 'category_text', 'info_text', 'module')) OR (u.kind = 'setting' AND u.name IN ('config_logo', 'config_icon'))) LIMIT 20000"
			)
			as $row
		) {
			$this->h->found(
				'pic_sells',
				self::kind($row['kind']),
				$row['id'],
				$row['path'],
				self::label($row),
				self::size($row['bytes']) . ', ' . $row['path'],
				(int) $row['off']
			);
		}

		return true;
	}

	// The sizes the theme asks for, by what the picture is used for.
	public function sizes() {
		$theme = 'theme_' . preg_replace('/[^a-z0-9_]/i', '', (string) $this->h->s('config_theme')) . '_image_';
		$out = [];

		foreach (['thumb', 'popup', 'product', 'additional', 'related', 'category', 'cart'] as $name) {
			$w = (int) $this->h->s($theme . $name . '_width');
			$h = (int) $this->h->s($theme . $name . '_height');

			if ($w > 0 && $h > 0 && $w <= 5000 && $h <= 5000) {
				$out[$name] = [$w, $h];
			}
		}

		return $out;
	}

	// The largest size a picture is shown in, or null when it is not known.
	public function shownSize($kinds) {
		$sizes = $this->sizes();
		$of = [
			'product' => ['popup', 'thumb', 'product'],
			'product_extra' => ['popup', 'additional'],
			'category' => ['category']
		];
		$best = null;

		foreach ($kinds as $kind) {
			foreach (isset($of[$kind]) ? $of[$kind] : [] as $name) {
				if (
					isset($sizes[$name]) &&
					($best === null || $sizes[$name][0] * $sizes[$name][1] > $best[0] * $best[1])
				) {
					$best = $sizes[$name];
				}
			}
		}

		return $best;
	}

	// OpenCart blows a picture up when both sides are smaller than the place. A little is not seen.
	private function findSmall($run, &$work) {
		$sizes = $this->sizes();

		// A theme that keeps its sizes elsewhere was not read.
		if (!isset($sizes['thumb'])) {
			$work['failed']['pic_small'] = 1;

			return true;
		}

		[$w, $h] = $sizes['thumb'];

		foreach (
			$this->rows(
				'SELECT u.id, u.path, u.name, u.off, f.w, f.h FROM ' .
					$this->h->table('use') .
					' u JOIN ' .
					$this->h->table('file') .
					' f ON (f.run_id = ' .
					$run .
					' AND f.mark = u.exact) WHERE u.run_id = ' .
					$run .
					" AND u.kind = 'product' AND f.w > 0 AND f.w * 1.25 <= " .
					$w .
					' AND f.h * 1.25 <= ' .
					$h .
					' LIMIT 20000'
			)
			as $row
		) {
			$this->h->found(
				'pic_small',
				'product',
				$row['id'],
				$row['path'],
				$row['name'] !== '' ? $row['name'] : 'Product ' . (int) $row['id'],
				(int) $row['w'] . ' x ' . (int) $row['h'] . ' in the file, set to ' . $w . ' x ' . $h,
				(int) $row['off']
			);
		}

		return true;
	}

	public static function memory() {
		$limit = trim((string) ini_get('memory_limit'));
		$n = (float) $limit;
		$unit = strtolower(substr($limit, -1));

		return $n <= 0 ? 0 : $n * ($unit === 'g' ? 1073741824 : ($unit === 'm' ? 1048576 : ($unit === 'k' ? 1024 : 1)));
	}

	// Too large for this server to make a smaller copy of. Only where GD counts against PHP's limit.
	private function findMemory($run, &$work) {
		$limit = self::memory();
		$gd = function_exists('gd_info') ? gd_info() : [];

		if (!$limit || !isset($gd['GD Version']) || stripos($gd['GD Version'], 'bundled') === false) {
			$work['failed']['pic_memory'] = 1;

			return true;
		}

		$sizes = $this->sizes();

		foreach (
			$this->rows(
				'SELECT u.kind, u.id, u.path, u.name, u.off, f.w, f.h, f.made FROM ' .
					$this->h->table('use') .
					' u JOIN ' .
					$this->h->table('file') .
					' f ON (f.run_id = ' .
					$run .
					' AND f.mark = u.exact) WHERE u.run_id = ' .
					$run .
					" AND u.kind IN ('product', 'product_extra', 'category') AND f.kind IN ('jpg', 'png', 'gif', 'webp') AND CAST(f.w AS UNSIGNED) * f.h > " .
					max(1, (int) (($limit - 12582912) / 4)) .
					' LIMIT 5000'
			)
			as $row
		) {
			$made = !self::heavyToOpen(DIR_IMAGE . $row['path'], (float) $row['w'] * (float) $row['h'], $limit);

			foreach ($sizes as $size) {
				$dot = strrpos($row['path'], '.');
				$made =
					$made ||
					is_file(
						DIR_IMAGE .
							'cache/' .
							substr($row['path'], 0, $dot) .
							'-' .
							$size[0] .
							'x' .
							$size[1] .
							substr($row['path'], $dot)
					);
			}

			if (!$made) {
				$this->h->found(
					'pic_memory',
					self::kind($row['kind']),
					$row['id'],
					$row['path'],
					self::label($row),
					(int) $row['w'] . ' x ' . (int) $row['h'] . ', ' . $row['path'],
					(int) $row['off']
				);
			}
		}

		return true;
	}

	// GD keeps a picture with a palette in one byte for each point, any other in four.
	private static function heavyToOpen($full, $points, $limit) {
		$head = (string) Webguard_Health_Studio_Checks::fileText($full, 0, 32);
		$each =
			substr($head, 0, 3) === 'GIF' ||
			(substr($head, 1, 3) === 'PNG' &&
				isset($head[25]) &&
				in_array(ord($head[25]), [0, 3], true) &&
				ord($head[24]) <= 8)
				? 1
				: 4;

		return $points * $each > $limit - 12582912;
	}

	// In no table and no theme file. Not told when something could not be read.
	private function findUnused($run, &$work) {
		if (!empty($work['facts']['partial']) || isset($work['failed']['pic_unused'])) {
			$work['failed']['pic_unused'] = 1;

			return true;
		}

		$rows = $this->rows(
			'SELECT f.path, f.bytes FROM ' .
				$this->h->table('file') .
				' f LEFT JOIN ' .
				$this->h->table('use') .
				' u ON (u.run_id = ' .
				$run .
				' AND u.mark = f.low) WHERE f.run_id = ' .
				$run .
				" AND u.mark IS NULL AND f.exact = 1 AND f.kind NOT IN ('code', 'other') ORDER BY f.mark LIMIT " .
				(int) $work['after'] .
				', 2000'
		);

		foreach ($rows as $row) {
			$this->h->found('pic_unused', 'file', 0, $row['path'], $row['path'], self::size($row['bytes']));
		}

		$work['after'] += count($rows);

		return count($rows) < 2000;
	}

	// One thing again. fixed, still or unsure.
	public function still($row) {
		$code = $row['code'];
		$path = $row['ref'];
		$this->there = [];

		if (in_array($code, ['pic_missing', 'pic_text', 'pic_sells'], true)) {
			if ($code !== 'pic_sells' && $this->isThere($path)) {
				return 'fixed';
			}

			if ($code === 'pic_sells' && (!$this->isThere($path) || filesize(DIR_IMAGE . $path) < self::SHOWN_HEAVY)) {
				return 'fixed';
			}

			return $this->named($row) ? 'still' : 'fixed';
		}

		if (!$this->isThere($path)) {
			return in_array($code, ['pic_broken', 'pic_small', 'pic_memory'], true) ? 'unsure' : 'fixed';
		}

		if ($code === 'pic_unused') {
			return 'unsure';
		}

		if ($code === 'pic_same') {
			$at = strpos($row['note'], ', the same as ');
			$other = $at !== false ? substr($row['note'], $at + 14) : '';

			return $this->isThere($other) &&
				filesize(DIR_IMAGE . $other) === filesize(DIR_IMAGE . $path) &&
				md5_file(DIR_IMAGE . $other) === md5_file(DIR_IMAGE . $path)
				? 'still'
				: 'fixed';
		}

		if ($code === 'pic_programs' || $code === 'pic_other') {
			return 'still';
		}

		$facts = ['pictures' => 0, 'bytes' => 0, 'heavy' => 0, 'huge' => 0, 'cache' => 0, 'cacheBytes' => 0];
		$file = $this->look($path, DIR_IMAGE . $path, basename($path), false, $facts);
		$end = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
		$end = in_array($end, ['jpeg', 'jfif'], true) ? 'jpg' : $end;
		$sizes = $this->sizes();

		switch ($code) {
			case 'pic_huge':
				return $file[1] >= self::HUGE ? 'still' : 'fixed';
			case 'pic_heavy':
				return $file[1] >= self::HEAVY && $file[1] < self::HUGE ? 'still' : 'fixed';
			case 'pic_wide':
				return max($file[2], $file[3]) > self::WIDE ? 'still' : 'fixed';
			case 'pic_broken':
				return $file[4] === 'bad' ? 'still' : 'fixed';
			case 'pic_type':
				return $file[4] !== $end ? 'still' : 'fixed';
			case 'pic_small':
				return $this->named($row) &&
					isset($sizes['thumb']) &&
					$file[2] * 1.25 <= $sizes['thumb'][0] &&
					$file[3] * 1.25 <= $sizes['thumb'][1]
					? 'still'
					: 'fixed';
		}

		return 'unsure';
	}

	// Whether the store still names this picture in that place.
	private function named($row) {
		$id = (int) $row['id'];
		$p = DB_PREFIX;
		$text = $row['code'] === 'pic_text' || ($row['code'] === 'pic_sells' && $row['kind'] !== 'setting');
		$sql = $text
			? [
				'product' => "SELECT description AS v FROM `{$p}product_description` WHERE product_id = {$id}",
				'category' => "SELECT description AS v FROM `{$p}category_description` WHERE category_id = {$id}",
				'information' => "SELECT description AS v FROM `{$p}information_description` WHERE information_id = {$id}",
				'module' => "SELECT setting AS v FROM `{$p}module` WHERE module_id = {$id}"
			]
			: [
				'product' => "SELECT image AS v FROM `{$p}product` WHERE product_id = {$id} UNION ALL SELECT image AS v FROM `{$p}product_image` WHERE product_id = {$id}",
				'category' => "SELECT image AS v FROM `{$p}category` WHERE category_id = {$id}",
				'manufacturer' => "SELECT image AS v FROM `{$p}manufacturer` WHERE manufacturer_id = {$id}",
				'banner' => "SELECT image AS v FROM `{$p}banner_image` WHERE banner_id = {$id}",
				'option' => "SELECT image AS v FROM `{$p}option_value` WHERE option_id = {$id}",
				'setting' => "SELECT value AS v FROM `{$p}setting` WHERE store_id = {$id} AND `key` IN ('config_logo', 'config_icon', 'config_image')"
			];

		foreach (isset($sql[$row['kind']]) ? $this->rows($sql[$row['kind']]) : [] as $one) {
			if ($text ? !empty($this->inText($one['v'])[$row['ref']]) : self::path($one['v']) === $row['ref']) {
				return true;
			}
		}

		return false;
	}

	private function usesOf($marks, $run) {
		$out = [];

		foreach (array_chunk(array_unique($marks), 500) as $some) {
			foreach (
				$some
					? $this->rows(
						'SELECT mark, kind, COUNT(*) AS n, MIN(off) AS off, MIN(id) AS id FROM ' .
							$this->h->table('use') .
							' WHERE run_id = ' .
							(int) $run .
							" AND mark IN ('" .
							implode("','", $some) .
							"') GROUP BY mark, kind"
					)
					: []
				as $row
			) {
				$out[$row['mark']][$row['kind']] = [(int) $row['n'], (int) $row['off'], (int) $row['id']];
			}
		}

		return $out;
	}

	// ---- the tab Pictures ----

	public function listing($sort, $find, $page) {
		$run = $this->h->current();
		$where = 'run_id = ' . $run . " AND kind NOT IN ('code', 'other')";

		if ($find !== '') {
			$where .= " AND path LIKE '%" . $this->db->escape(addcslashes($find, '\\%_')) . "%'";
		}

		$order = $sort === 'size' ? 'CAST(w AS UNSIGNED) * h DESC' : ($sort === 'name' ? 'path' : 'bytes DESC');
		$rows = $this->rows(
			'SELECT path, low, exact, bytes, w, h, kind FROM ' .
				$this->h->table('file') .
				' WHERE ' .
				$where .
				' ORDER BY ' .
				$order .
				', mark LIMIT ' .
				max(0, (int) $page) * 20 .
				', 20'
		);
		$uses = $this->usesOf(array_column($rows, 'low'), $run);

		foreach ($rows as &$row) {
			$kinds = isset($uses[$row['low']]) ? $uses[$row['low']] : [];
			$row['uses'] = [];

			foreach ($kinds as $kind => $n) {
				$row['uses'][$kind] = $n[0];
			}

			$row['shown'] = $this->shownSize(array_keys($kinds));
			unset($row['low']);
		}

		unset($row);
		$facts = json_decode($this->h->state('facts'), true);

		$row = $run ? $this->h->run($run) : [];

		return [
			'rows' => $rows,
			'at' => $row ? $row['finished'] : '',
			'count' => (int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' . $this->h->table('file') . ' WHERE ' . $where
			)->row['n'],
			'facts' => is_array($facts) ? $facts : []
		];
	}

	// ---- lighter copies ----

	public static function canCopy() {
		return function_exists('imagecreatetruecolor') && function_exists('imagejpeg') && function_exists('imagewebp');
	}

	// What shoppers load of a picture, by what it is used for.
	private function copySizes($kinds) {
		$sizes = $this->sizes();
		$of = [
			'product' => ['popup', 'thumb', 'product', 'related'],
			'product_extra' => ['popup', 'additional'],
			'category' => ['category']
		];
		$out = [];

		foreach ($kinds as $kind) {
			foreach (isset($of[$kind]) ? $of[$kind] : [] as $name) {
				if (isset($sizes[$name])) {
					$out[$sizes[$name][0] . 'x' . $sizes[$name][1]] = $sizes[$name];
				}
			}
		}

		return array_values($out);
	}

	private function cached($path, $w, $h) {
		return 'cache/' .
			utf8_substr($path, 0, utf8_strrpos($path, '.')) .
			'-' .
			(int) $w .
			'x' .
			(int) $h .
			'.' .
			pathinfo($path, PATHINFO_EXTENSION);
	}

	// The copy OpenCart itself would hand out. It is made the way OpenCart makes it.
	private function ownCopy($path, $w, $h) {
		$file = DIR_IMAGE . $this->cached($path, $w, $h);

		if (!$this->fits($path, 100000000) && !(is_file($file) && filemtime($file) >= filemtime(DIR_IMAGE . $path))) {
			return '';
		}

		$this->load->model('tool/image');
		$this->model_tool_image->resize($path, $w, $h);
		$file = DIR_IMAGE . $this->cached($path, $w, $h);

		return is_file($file) && filesize($file) ? $file : '';
	}

	// A new picture of the same size and place, as bytes. kind => bytes
	private function encode($path, $w, $h) {
		$info = getimagesize(DIR_IMAGE . $path);
		$limit = self::memory();

		if (
			!is_array($info) ||
			!in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) ||
			($limit && $info[0] * $info[1] * 5 + $w * $h * 5 + memory_get_usage() > $limit - 8388608)
		) {
			return [];
		}

		$old =
			$info[2] === IMAGETYPE_JPEG
				? imagecreatefromjpeg(DIR_IMAGE . $path)
				: imagecreatefrompng(DIR_IMAGE . $path);

		if (!$old) {
			return [];
		}

		$scale = min($w / $info[0], $h / $info[1]);
		$nw = max(1, (int) ($info[0] * $scale));
		$nh = max(1, (int) ($info[1] * $scale));
		$new = imagecreatetruecolor($w, $h);
		$clear = $info[2] === IMAGETYPE_PNG;

		if ($clear) {
			imagealphablending($new, false);
			imagesavealpha($new, true);
			imagefilledrectangle($new, 0, 0, $w, $h, imagecolorallocatealpha($new, 255, 255, 255, 127));
		} else {
			imagefilledrectangle($new, 0, 0, $w, $h, imagecolorallocate($new, 255, 255, 255));
		}

		imagecopyresampled(
			$new,
			$old,
			(int) (($w - $nw) / 2),
			(int) (($h - $nh) / 2),
			0,
			0,
			$nw,
			$nh,
			$info[0],
			$info[1]
		);
		$out = [];
		ob_start();
		imagewebp($new, null, 80);
		$out['webp'] = (string) ob_get_clean();

		// A lighter JPEG serves the browsers that do not say they take WebP.
		if (!$clear) {
			imageinterlace($new, 1);
			ob_start();
			imagejpeg($new, null, 78);
			$out['jpg'] = (string) ob_get_clean();
		}

		return $out;
	}

	// Pictures copies can be made of, in a fixed order.
	private function candidates($after, $limit) {
		$run = $this->h->current();

		return $this->rows(
			'SELECT f.mark, f.low, f.path, f.bytes, f.w, f.h, GROUP_CONCAT(DISTINCT u.kind) AS kinds, MAX(u.name) AS name FROM ' .
				$this->h->table('file') .
				' f JOIN ' .
				$this->h->table('use') .
				' u ON (u.run_id = ' .
				$run .
				" AND u.mark = f.low AND u.kind IN ('product', 'product_extra', 'category') AND u.off = 0) WHERE f.run_id = " .
				$run .
				" AND f.exact = 1 AND f.kind IN ('jpg', 'png') AND (f.path LIKE '%.jpg' OR f.path LIKE '%.jpeg' OR f.path LIKE '%.png') AND f.mark > '" .
				$this->db->escape($after) .
				"' GROUP BY f.mark, f.low, f.path, f.bytes, f.w, f.h ORDER BY f.mark LIMIT " .
				(int) $limit
		);
	}

	public function lighter() {
		$run = $this->h->current();
		$sum = $this->db->query(
			"SELECT COUNT(*) AS n, COUNT(DISTINCT mark) AS pictures, COALESCE(SUM(IF(kind = 'webp', was, 0)), 0) AS was, COALESCE(SUM(IF(kind = 'webp', is_, 0)), 0) AS is_ FROM " .
				$this->h->table('copy')
		)->row;
		$all = $run
			? (int) $this->db->query(
				'SELECT COUNT(DISTINCT f.mark) AS n FROM ' .
					$this->h->table('file') .
					' f JOIN ' .
					$this->h->table('use') .
					' u ON (u.run_id = ' .
					$run .
					" AND u.mark = f.low AND u.kind IN ('product', 'product_extra', 'category') AND u.off = 0) WHERE f.run_id = " .
					$run .
					" AND f.exact = 1 AND f.kind IN ('jpg', 'png')"
			)->row['n']
			: 0;

		return [
			'can' => self::canCopy(),
			'on' => (bool) $this->h->setting('lighter'),
			'copies' => (int) $sum['n'],
			'pictures' => (int) $sum['pictures'],
			'was' => (int) $sum['was'],
			'is' => (int) $sum['is_'],
			'all' => $all
		];
	}

	// Before and after of one picture. Nothing is kept.
	public function preview($number) {
		if (!self::canCopy()) {
			return null;
		}

		$run = $this->h->current();
		$row = $this->db->query(
			'SELECT DISTINCT f.path, f.bytes, f.w, f.h, f.mark FROM ' .
				$this->h->table('file') .
				' f JOIN ' .
				$this->h->table('use') .
				' u ON (u.run_id = ' .
				$run .
				" AND u.mark = f.low AND u.kind = 'product' AND u.off = 0) WHERE f.run_id = " .
				$run .
				" AND f.exact = 1 AND f.kind IN ('jpg', 'png') AND (f.path LIKE '%.jpg' OR f.path LIKE '%.jpeg' OR f.path LIKE '%.png') ORDER BY f.bytes DESC, f.mark LIMIT " .
				max(0, (int) $number) .
				', 1'
		)->row;
		$sizes = $this->sizes();

		if (!$row || !isset($sizes['popup']) || !$this->isThere($row['path'])) {
			return null;
		}

		[$w, $h] = $sizes['popup'];

		return Webguard_Health_Studio::quiet(function () use ($row, $w, $h) {
			$own = $this->ownCopy($row['path'], $w, $h);
			$new = $own !== '' ? $this->encode($row['path'], $w, $h) : [];

			if (!$new) {
				return ['path' => $row['path']];
			}

			$type = strtolower(pathinfo($own, PATHINFO_EXTENSION)) === 'png' ? 'png' : 'jpeg';

			return [
				'path' => $row['path'],
				'w' => $w,
				'h' => $h,
				'before' => [
					filesize($own),
					'data:image/' . $type . ';base64,' . base64_encode((string) file_get_contents($own))
				],
				'after' => [strlen($new['webp']), 'data:image/webp;base64,' . base64_encode($new['webp'])]
			];
		});
	}

	// Makes copies for some seconds. A copy that saves less than a tenth is not kept.
	public function makeLighter($after, $seconds) {
		$until = microtime(true) + $seconds;
		$done = 0;

		while (($rows = $this->candidates($after, 20)) && microtime(true) < $until) {
			foreach ($rows as $row) {
				foreach ($this->copySizes(explode(',', $row['kinds'])) as $size) {
					Webguard_Health_Studio::quiet(function () use ($row, $size) {
						$this->keep($row, $size[0], $size[1]);
					});
				}

				$after = $row['mark'];
				$done++;

				if (microtime(true) > $until) {
					break;
				}
			}
		}

		return ['after' => $after, 'done' => $done, 'last' => !$this->candidates($after, 1)];
	}

	private function keep($row, $w, $h) {
		$own = $this->isThere($row['path']) ? $this->ownCopy($row['path'], $w, $h) : '';

		if ($own === '') {
			return;
		}

		$stem = self::COPIES . $row['path'] . '-' . $w . 'x' . $h;
		$was = filesize($own);
		$made = filemtime(DIR_IMAGE . $row['path']);

		if (is_file(DIR_IMAGE . $stem . '.webp') && filemtime(DIR_IMAGE . $stem . '.webp') >= $made) {
			return;
		}

		foreach ($this->encode($row['path'], $w, $h) as $kind => $bytes) {
			$file = $stem . '.' . $kind;

			if (strlen($bytes) < 100 || strlen($bytes) > $was * 0.9 || strlen($file) > 480) {
				continue;
			}

			if (!is_dir(dirname(DIR_IMAGE . $file))) {
				mkdir(dirname(DIR_IMAGE . $file), 0777, true);
			}

			// Written whole under another name first, so that no half file is ever handed out.
			$half = DIR_IMAGE . $file . '.' . bin2hex(random_bytes(4));

			if (file_put_contents($half, $bytes) !== strlen($bytes) || !rename($half, DIR_IMAGE . $file)) {
				if (is_file($half)) {
					unlink($half);
				}

				continue;
			}

			$this->db->query(
				'REPLACE INTO ' .
					$this->h->table('copy') .
					" SET file = '" .
					md5($file) .
					"', mark = '" .
					$row['mark'] .
					"', path = '" .
					$this->db->escape($file) .
					"', kind = '" .
					$kind .
					"', was = " .
					(int) $was .
					', is_ = ' .
					strlen($bytes) .
					", made = '" .
					date('Y-m-d H:i:s') .
					"'"
			);
		}
	}

	// Removes our copies, and only ours.
	public function removeLighter($seconds) {
		$until = microtime(true) + $seconds;
		$n = 0;

		do {
			$rows = $this->rows('SELECT file, path FROM ' . $this->h->table('copy') . ' LIMIT 200');

			foreach ($rows as $row) {
				if (strpos($row['path'], self::COPIES) === 0 && strpos($row['path'], '..') === false) {
					Webguard_Health_Studio::quiet(function () use ($row) {
						if (is_file(DIR_IMAGE . $row['path'])) {
							unlink(DIR_IMAGE . $row['path']);
						}

						// Folders that are empty now. rmdir leaves a folder with anything in it.
						for (
							$folder = dirname($row['path']);
							strpos($folder . '/', self::COPIES) === 0 &&
							count((array) scandir(DIR_IMAGE . $folder)) <= 2;
							$folder = dirname($folder)
						) {
							rmdir(DIR_IMAGE . $folder);
						}

						return true;
					});
				}

				$this->db->query(
					'DELETE FROM ' . $this->h->table('copy') . " WHERE file = '" . $this->db->escape($row['file']) . "'"
				);
				$n++;
			}
		} while ($rows && microtime(true) < $until);

		return [
			'removed' => $n,
			'left' => (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->h->table('copy'))->row['n']
		];
	}

	// In the storefront: the address of the lighter copy, when there is one that fits. Null leaves the page as it is.
	public static function swap($args, $output, $accept) {
		if (
			!is_string($output) ||
			!isset($args[0], $args[1], $args[2]) ||
			!is_string($args[0]) ||
			($at = strpos($output, '/image/cache/')) === false
		) {
			return null;
		}

		$stem = self::COPIES . $args[0] . '-' . (int) $args[1] . 'x' . (int) $args[2];

		foreach (strpos($accept, 'image/webp') !== false ? ['.webp', '.jpg'] : ['.jpg'] as $end) {
			$file = DIR_IMAGE . $stem . $end;

			if (
				is_file($file) &&
				is_file(DIR_IMAGE . $args[0]) &&
				filemtime($file) >= filemtime(DIR_IMAGE . $args[0])
			) {
				return substr($output, 0, $at) .
					'/image/' .
					implode('/', array_map('rawurlencode', explode('/', $stem . $end)));
			}
		}

		return null;
	}

	// A host name in the plain form, with letters like ü written as xn--.
	private static function host($url) {
		// Only A to Z: before PHP 8 strtolower may change the bytes of letters like ü.
		$url = strtr(trim((string) $url), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');

		if (strpos($url, '//') === false) {
			$url = '//' . $url;
		}

		// Not parse_url: before PHP 8 it changes letters like ü into _.
		$host = preg_match('~^(?:[a-z][a-z0-9+.-]*:)?//(?:[^@/?#]*@)?(\[[^\]]*\]|[^/?#:]*)~', $url, $m)
			? rtrim($m[1], '.')
			: '';

		// A name with letters like ü is compared in the form the key holds: xn--mller-kva.de.
		if (preg_match('/[^\x00-\x7F]/', $host)) {
			$host = function_exists('mb_strtolower') ? mb_strtolower($host, 'UTF-8') : $host;
			$labels = [];

			foreach (explode('.', $host) as $label) {
				$labels[] = preg_match('/[^\x00-\x7F]/', $label) ? self::puny($label) : $label;
			}

			$host = implode('.', $labels);
		}

		return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
	}

	// RFC 3492. '' when the label is not valid UTF-8.
	private static function puny($label) {
		$points = preg_split('//u', $label, -1, PREG_SPLIT_NO_EMPTY);

		if ($points === false) {
			return '';
		}

		$codes = [];

		foreach ($points as $char) {
			$codes[] = function_exists('mb_ord') ? mb_ord($char, 'UTF-8') : self::ord($char);
		}

		return 'xn--' . self::punycode($codes);
	}

	private static function punycode($codes) {
		$out = '';

		foreach ($codes as $c) {
			if ($c < 128) {
				$out .= chr($c);
			}
		}

		$basic = strlen($out);
		$done = $basic;

		if ($basic) {
			$out .= '-';
		}

		$n = 128;
		$delta = 0;
		$bias = 72;
		$all = count($codes);

		while ($done < $all) {
			$m = PHP_INT_MAX;

			foreach ($codes as $c) {
				if ($c >= $n && $c < $m) {
					$m = $c;
				}
			}

			$delta += ($m - $n) * ($done + 1);
			$n = $m;

			foreach ($codes as $c) {
				if ($c < $n) {
					$delta++;
				}

				if ($c === $n) {
					$out .= self::number($delta, $bias);
					$bias = self::adapt($delta, $done + 1, $done === $basic);
					$delta = 0;
					$done++;
				}
			}

			$delta++;
			$n++;
		}

		return $out;
	}

	// One number in the variable-length form of RFC 3492.
	private static function number($q, $bias) {
		$out = '';

		for ($k = 36; ; $k += 36) {
			$t = $k <= $bias ? 1 : ($k >= $bias + 26 ? 26 : $k - $bias);

			if ($q < $t) {
				break;
			}

			$out .= self::digit($t + (($q - $t) % (36 - $t)));
			$q = intdiv($q - $t, 36 - $t);
		}

		return $out . self::digit($q);
	}

	private static function digit($d) {
		return chr($d < 26 ? $d + 97 : $d + 22);
	}

	private static function adapt($delta, $points, $first) {
		$delta = $first ? intdiv($delta, 700) : intdiv($delta, 2);
		$delta += intdiv($delta, $points);
		$k = 0;

		while ($delta > 455) {
			$delta = intdiv($delta, 35);
			$k += 36;
		}

		return $k + intdiv(36 * $delta, $delta + 38);
	}

	private static function ord($char) {
		$b = array_values(unpack('C*', $char));
		$n = count($b);

		return $n === 1
			? $b[0]
			: ($n === 2
				? (($b[0] & 0x1f) << 6) | ($b[1] & 0x3f)
				: ($n === 3
					? (($b[0] & 0x0f) << 12) | (($b[1] & 0x3f) << 6) | ($b[2] & 0x3f)
					: (($b[0] & 0x07) << 18) | (($b[1] & 0x3f) << 12) | (($b[2] & 0x3f) << 6) | ($b[3] & 0x3f)));
	}
}
