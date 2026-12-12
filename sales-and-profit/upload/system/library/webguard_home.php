<?php
/**
 * WebGuard Home: puts together what the store and the installed WebGuard tools know. Reads only.
 * A tool that is broken, half there or of another version is named and never stops the page.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Home {
	const ROWS = 200;
	const NEWEST = 3000;
	const SETS = 500;
	// A check this many days old is not called fine any more.
	const OLD = 8;

	private $registry;
	private $words;
	private $money;
	private $tables;
	private $columns = [];
	private $codes;
	private $languages = [];
	private $events;
	private $missed = [];
	private $failed = 0;
	private $quick = false;
	private $left = [];
	private $basis = [];
	private $unread = [];
	private $later = [];
	private $old = [];
	private $seoNow;
	private $healthNow;

	// What a tool needs to be read at all.
	private static $core = [
		'mail' => 'webguard_mail_send',
		'seo' => 'webguard_seo_page',
		'watch' => 'webguard_watch_hour',
		'health' => 'webguard_health_run',
		'products' => 'webguard_products_change'
	];

	// Similar needs stand as one row: the tool they come from, unless the need says otherwise.
	private static $groups = ['mail' => 'email', 'seo' => 'search', 'watch' => 'technical'];
	// What Monitor finds and buyers meet themselves.
	private static $met = ['orders', 'broken', 'slow', 'lost'];

	public function __construct($registry, $words = null, $money = null) {
		$this->registry = $registry;
		$this->words = $words;
		$this->money = $money;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// ---- small helpers ----

	private function may($route) {
		return $this->user->hasPermission('access', $route);
	}

	private function t($table) {
		return '`' . DB_PREFIX . $table . '`';
	}

	private function has($table) {
		if ($this->tables === null) {
			$this->tables = [];

			foreach (
				$this->db->query(
					"SHOW TABLES LIKE '" . $this->db->escape(addcslashes(DB_PREFIX, '\\_%')) . "webguard\\_%'"
				)->rows
				as $row
			) {
				$this->tables[substr(reset($row), strlen(DB_PREFIX))] = true;
			}
		}

		return isset($this->tables[$table]);
	}

	private function column($table, $column) {
		if (!isset($this->columns[$table])) {
			$this->columns[$table] = [];

			foreach (
				$this->has($table) ? $this->db->query('SHOW COLUMNS FROM ' . $this->t($table))->rows : []
				as $row
			) {
				$this->columns[$table][$row['Field']] = true;
			}
		}

		return isset($this->columns[$table][$column]);
	}

	private function one($sql) {
		return $this->db->query($sql)->row;
	}

	private function n($sql) {
		$row = $this->db->query($sql)->row;

		return $row ? (int) reset($row) : 0;
	}

	private static function before($seconds) {
		return date('Y-m-d H:i:s', time() - $seconds);
	}

	private static function text($value, $length = 160) {
		$value = trim((string) preg_replace('/\s+/u', ' ', Webguard_Report_Studio::clean($value)));

		return mb_strlen($value, 'UTF-8') > $length ? mb_substr($value, 0, $length - 1, 'UTF-8') . '…' : $value;
	}

	// A text of the language file. "one|many" goes by the first number.
	public function say($key, $values = []) {
		$text = (string) $this->words->get($key);

		if (strpos($text, '|') !== false) {
			$forms = explode('|', $text);
			$text = isset($values[0]) && (int) $values[0] === 1 ? $forms[0] : $forms[1];
		}

		foreach ($values as $i => $value) {
			$text = str_replace('{' . $i . '}', is_int($value) ? number_format($value) : $value, $text);
		}

		return $text;
	}

	private function cash($value) {
		return call_user_func($this->money, $value);
	}

	private static function stamp($time) {
		$time = is_int($time) ? $time : (int) strtotime((string) $time);

		return date('Y-m-d', $time) === date('Y-m-d')
			? date('H:i', $time)
			: date(date('Y', $time) === date('Y') ? 'M j, H:i' : 'M j, Y', $time);
	}

	// The texts of another tool, for what it found.
	private function theirs($code, $key) {
		if (!isset($this->languages[$code])) {
			$this->languages[$code] = new Language('en-gb');
			$this->languages[$code]->load('extension/module/' . $code);
		}

		$text = (string) $this->languages[$code]->get($key);

		return $text === $key ? '' : $text;
	}

	private static function listed($names, $all) {
		$names = array_filter($names, 'strlen');

		return implode(', ', $names) .
			($all > count($names) && $names ? ' +' . number_format($all - count($names)) : '');
	}

	// Does one part. Whatever goes wrong in it stays in it.
	private function part($tool, $work, $else) {
		set_error_handler(function () {
			return true;
		});

		try {
			$out = $work();
		} catch (\Throwable $problem) {
			$this->missed[$tool] = true;
			$out = $else;
		}

		restore_error_handler();

		return $out;
	}

	// ---- tools ----

	public static function six() {
		return [
			'reports' => 'Sales & Profit',
			'mail' => 'Email',
			'seo' => 'SEO',
			'watch' => 'Monitor',
			'health' => 'Store Check',
			'products' => 'Products'
		];
	}

	public static function code($tool) {
		return 'webguard_' . ($tool === 'reports' ? 'report' : $tool) . '_studio';
	}

	// The tools of before: name, and the one that took their place.
	public static function older() {
		return [
			'webguard_mail_check' => ['Mail Check', 'mail'],
			'webguard_seo_gaps' => ['SEO Gaps', 'seo'],
			'webguard_log_studio' => ['Log Studio', 'watch'],
			'webguard_store_guard' => ['Store Guard', 'watch'],
			'webguard_error_log_summary' => ['Error Log Summary', 'watch'],
			'webguard_store_checkup' => ['Store Check-up', 'health'],
			'webguard_catalog_check' => ['Catalog Check', 'health'],
			'webguard_image_check' => ['Image Check', 'health']
		];
	}

	private function installed($code) {
		if ($this->codes === null) {
			$this->codes = [];

			foreach (
				$this->db->query(
					'SELECT code FROM ' . $this->t('extension') . " WHERE type = 'module' AND code LIKE 'webguard\\_%'"
				)->rows
				as $row
			) {
				$this->codes[$row['code']] = true;
			}
		}

		return isset($this->codes[$code]);
	}

	public function open($tool) {
		return $this->installed(self::code($tool)) && $this->may('extension/module/' . self::code($tool));
	}

	public function tools() {
		$out = [];

		foreach (self::six() as $tool => $name) {
			$out[$tool] = [
				'tool' => $tool,
				'code' => self::code($tool),
				'name' => $name,
				'installed' => $this->installed(self::code($tool)),
				'may' => $this->open($tool)
			];
		}

		return $out;
	}

	// Older tools that are in the store and whose work nothing else does yet.
	public function kept() {
		$out = [];

		foreach (self::older() as $code => $about) {
			if (
				$this->installed($code) &&
				$this->may('extension/module/' . $code) &&
				(!$this->open($about[1]) || $this->works($code))
			) {
				$out[$code] = $about[0];
			}
		}

		return $out;
	}

	// Log Studio and Store Guard do their work until Watch has taken it over.
	private function works($code) {
		if ($code !== 'webguard_log_studio' && $code !== 'webguard_store_guard') {
			return false;
		}

		if ($this->events === null) {
			$this->events = [];

			foreach (
				$this->db->query(
					'SELECT code FROM ' .
						$this->t('event') .
						" WHERE status = 1 AND (code LIKE 'webguard\\_log\\_studio\\_%' OR code LIKE 'webguard\\_store\\_guard\\_%')"
				)->rows
				as $row
			) {
				foreach (
					[
						'webguard_log_studio' => '/_(lost|script)$/',
						'webguard_store_guard' => '/_(admin|catalog|login)$/'
					]
					as $tool => $of
				) {
					if (strpos($row['code'], $tool) === 0 && preg_match($of, $row['code'])) {
						$this->events[$tool] = true;
					}
				}
			}
		}

		return isset($this->events[$code]);
	}

	// Screens for the search: tool, place in it, name, other words. A word with a star is a tool that stands here now.
	public function places($words) {
		$out = [];

		foreach ($words as $key => $value) {
			if (
				preg_match('/^home_s_(reports|mail|seo|watch|health|products)_(\w+)$/D', $key, $m) &&
				$this->open($m[1])
			) {
				$parts = explode('|', $value);
				$out[] = [
					'tool' => $m[1],
					'hash' => $m[2],
					'name' => $parts[0],
					'words' => isset($parts[1]) ? explode(',', $parts[1]) : []
				];
			}
		}

		return $out;
	}

	// ---- sales ----

	// Whether the newest orders are the ones the figures were worked out from. Quick, and right for what is shown here
	// in nearly every store. The whole comparison follows, and corrects what an old order changed.
	public function newest($facts) {
		$sig = Closure::bind(
			function ($a) {
				return self::sig($a);
			},
			null,
			'Webguard_Report_Facts'
		);
		$from = $this->last() - self::NEWEST;
		$a = $this->one(
			'SELECT COUNT(*) AS n, COALESCE(BIT_XOR(' .
				$sig('o') .
				'), 0) AS x FROM ' .
				$this->t('order') .
				' o WHERE o.order_id > ' .
				$from .
				' AND o.order_status_id > 0'
		);
		$b = $this->one(
			'SELECT COUNT(*) AS n, COALESCE(BIT_XOR(sig), 0) AS x, COALESCE(MAX(stale), 0) AS s FROM ' .
				$facts->t('order') .
				' WHERE order_id > ' .
				$from
		);

		return !(int) $b['s'] &&
			!$facts->stale() &&
			(string) $a['n'] === (string) $b['n'] &&
			(string) $a['x'] === (string) $b['x'];
	}

	private function last() {
		return $this->n('SELECT COALESCE(MAX(order_id), 0) AS m FROM ' . $this->t('order'));
	}

	private function figures($studio, $mayCost, $from, $to) {
		$is = $studio->sums($from, $to);
		$out = [
			'from' => $from,
			'to' => $to,
			'net' => $is['net'],
			'orders' => $is['orders'],
			'refunded' => $is['refunded'],
			'profit' => null,
			'maybe' => $studio->maybe($is, $from, $to, ['net'])
		];

		if ($mayCost && $is['orders']) {
			$out['profit'] = [
				'value' => $is['exact'] || $is['knet'] > 0 ? $is['profit'] : null,
				'exact' => $is['exact'],
				'known' => $is['known'],
				'nofee' => !empty($is['nofee']),
				'maybe' => $studio->maybe($is, $from, $to, ['net', 'profit'])
			];
		}

		return $out;
	}

	private function hours($facts, $day) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT HOUR(o.at) AS h, SUM(o.net) AS t FROM ' .
					$facts->t('order') .
					' o WHERE o.status IN (' .
					$facts->statuses(['sale', 'part']) .
					") AND o.day = '" .
					$day .
					"' GROUP BY HOUR(o.at)"
			)->rows
			as $row
		) {
			$out[(int) $row['h']] = (float) $row['t'];
		}

		return $out;
	}

	private static function days($series) {
		$out = [];

		foreach ($series['points'] as $point) {
			$out[$point['day']] = $point['value'];
		}

		return $out;
	}

	// Today, seven days and this month: the figures of Reports, next to the same stretch of time before.
	public function sales($studio, $mayCost) {
		$facts = $studio->facts();
		$today = date('Y-m-d');
		$day = function ($n, $from = null) use ($today) {
			return date('Y-m-d', strtotime(($from === null ? $today : $from) . ' ' . $n . ' days'));
		};
		$first = date('Y-m-01');
		$lastFirst = date('Y-m-01', strtotime($first . ' -1 day'));
		$lastEnd = date('Y-m-t', strtotime($lastFirst));
		// Like Reports: the same part of the month before, and the whole of it on the last day.
		$lastTo = date('j') === date('t') ? $lastEnd : min($lastEnd, substr($lastFirst, 0, 8) . date('d'));
		$out = [
			'today' => $this->figures($studio, $mayCost, $today, $today),
			'week' => $this->figures($studio, $mayCost, $day(-6), $today),
			'month' => $this->figures($studio, $mayCost, $first, $today)
		];

		$row = $this->one(
			'SELECT COUNT(*) AS n, COALESCE(SUM(o.net), 0) AS t FROM ' .
				$facts->t('order') .
				' o WHERE o.status IN (' .
				$facts->statuses(['sale', 'part']) .
				") AND o.day = '" .
				$day(-1) .
				"' AND o.at <= '" .
				$day(-1) .
				date(' H:i:s') .
				"'"
		);
		$out['today']['was'] = ['net' => (float) $row['t'], 'orders' => (int) $row['n']];

		foreach (['week' => [$day(-13), $day(-7)], 'month' => [$lastFirst, $lastTo]] as $key => $d) {
			$was = $studio->sums($d[0], $d[1]);
			$out[$key]['was'] = ['net' => $was['net'], 'orders' => $was['orders'], 'from' => $d[0], 'to' => $d[1]];
		}

		// Two lines that grow.
		$line = [];
		$a = $b = 0.0;
		$now = $this->hours($facts, $today);
		$was = $this->hours($facts, $day(-1));
		$until = max((int) date('G'), $now ? max(array_keys($now)) : 0);

		for ($h = 0; $h < 24; $h++) {
			$a += isset($now[$h]) ? $now[$h] : 0;
			$b += isset($was[$h]) ? $was[$h] : 0;
			$line[] = [
				'at' => $h,
				'label' => sprintf('%02d:00', $h),
				'now' => $h <= $until ? round($a, 4) : null,
				'before' => round($b, 4)
			];
		}

		$out['today']['line'] = $line;
		$all = self::days($studio->series(min($lastFirst, $day(-13)), $today));
		$line = [];
		$a = $b = 0.0;

		for ($i = 0; $i < 7; $i++) {
			$x = $day($i - 6);
			$a += isset($all[$x]) ? $all[$x] : 0;
			$y = $day($i - 13);
			$b += isset($all[$y]) ? $all[$y] : 0;
			$line[] = [
				'at' => $i,
				'label' => date('D', strtotime($x)),
				'day' => $x,
				'now' => round($a, 4),
				'before' => round($b, 4)
			];
		}

		$out['week']['line'] = $line;
		$line = [];
		$a = $b = 0.0;
		$n = max((int) date('t'), (int) substr($lastEnd, 8));

		for ($i = 1; $i <= $n; $i++) {
			$x = substr($first, 0, 8) . sprintf('%02d', $i);
			$y = substr($lastFirst, 0, 8) . sprintf('%02d', $i);
			$a += isset($all[$x]) ? $all[$x] : 0;
			$b += isset($all[$y]) ? $all[$y] : 0;
			$line[] = [
				'at' => $i,
				'label' => (string) $i,
				'day' => $x,
				'now' => $i <= (int) date('j') ? round($a, 4) : null,
				'before' => round($b, 4)
			];
		}

		$out['month']['line'] = $line;
		$out['names'] = [
			'month' => date('F'),
			'last' => date('F', strtotime($lastFirst)),
			'whole' => $lastTo === $lastEnd
		];

		return $out;
	}

	// ---- what needs a person ----

	// Each: id, tool, kind (bad, warn or could), rank, topic, n, text, detail, route, query, hash, days, button.
	private function need($tool, $id, $kind, $rank, $values, $go, $more = []) {
		return $more + [
			'tool' => $tool,
			'id' => $id,
			'kind' => $kind,
			'rank' => $rank,
			'topic' => '',
			'n' => isset($values[0]) && is_numeric($values[0]) ? (float) $values[0] : 1,
			'text' => isset($more['text']) ? $more['text'] : $this->say('home_n_' . $id, $values),
			'group' => isset(self::$groups[$tool]) ? self::$groups[$tool] : '',
			'detail' => '',
			'days' => isset($go['days']) ? $go['days'] : 0,
			'route' => isset($go['route']) ? $go['route'] : 'extension/module/' . self::code($tool),
			'query' => isset($go['query']) ? $go['query'] : '',
			'hash' => isset($go['hash']) ? $go['hash'] : '',
			'button' => $this->say('home_b_' . (isset($go['name']) ? $go['name'] : $tool))
		];
	}

	// A sentence of another tool with its numbers. Empty when something in it would stay open.
	private function told($code, $key, $values) {
		$text = $this->theirs($code, $key);

		if (strpos($text, '|') !== false) {
			$forms = explode('|', $text);
			$text = isset($values['n']) && (int) $values['n'] === 1 ? $forms[0] : $forms[1];
		}

		foreach ($values as $name => $value) {
			$text = str_replace('{' . $name . '}', is_int($value) ? number_format($value) : (string) $value, $text);
		}

		return preg_match('/\{\w+\}/', $text) ? '' : self::text($text, 300);
	}

	// About the store in words: what names a file is told where the thing is opened.
	private function plain($text, $id = '') {
		$file = '~[\w.\-]+/[\w./\-]+|\b[\w\-]+\.(?:php|js|twig|tpl|css|log)\b~u';

		if (!preg_match($file, $text)) {
			return $text;
		}

		if ($id !== '') {
			$own = (string) $this->words->get('home_n_' . $id);

			return $own === 'home_n_' . $id ? $text : $own;
		}

		$left = [];

		foreach (preg_split('/(?<=[.…])\s+/u', $text) as $part) {
			if (!preg_match($file, $part)) {
				$left[] = $part;
			}
		}

		return implode(' ', $left);
	}

	private static function sentences($parts) {
		return implode(
			' ',
			array_map(function ($part) {
				return preg_match('/[.…?]$/u', $part) ? $part : $part . '.';
			}, array_filter($parts, 'strlen'))
		);
	}

	// Everything the store and the tools have read, in a fixed order, the same setting never twice.
	// $quick leaves out what reads every order of a large store. It is asked for right after.
	public function look($studio, $mayCost, $quick = false) {
		$all = [];
		$this->quick = $quick && $this->last() > self::NEWEST * 2;
		$checked = [];
		$none = [];
		$stock = $mayCost && $this->has('webguard_report_line');
		$parts = [
			'orders' => [$this->may('sale/order'), 'ordersNeeds'],
			'stock' => [$stock, 'stockNeeds'],
			'reviews' => [$this->may('catalog/review'), 'reviewNeeds'],
			'returns' => [$this->may('sale/return'), 'returnNeeds'],
			'reports' => [$this->open('reports'), 'reportNeeds'],
			'mail' => [$this->open('mail'), 'mailNeeds'],
			'seo' => [$this->open('seo'), 'seoNeeds'],
			'watch' => [$this->open('watch'), 'watchNeeds'],
			'health' => [$this->open('health'), 'healthNeeds'],
			'products' => [$this->open('products') && $this->may('catalog/product'), 'productNeeds']
		];

		$unread = false;

		// Figures of orders that were not read yet are not said.
		if ($stock || ($this->open('reports') && $this->may('sale/order'))) {
			try {
				$unread = !$this->newest($studio->facts()) && ($quick || $studio->facts()->fresh());
			} catch (\Throwable $problem) {
				$unread = false;
			}
		}

		foreach ($parts as $name => $part) {
			if (!$part[0]) {
				continue;
			}

			if (($this->quick && $name === 'watch') || ($unread && ($name === 'stock' || $name === 'reports'))) {
				$this->left[] = $name;

				continue;
			}

			$found = $this->part(
				$name,
				function () use ($name, $part, $studio) {
					if (isset(self::$core[$name]) && !$this->has(self::$core[$name])) {
						throw new Exception('tables');
					}

					return $this->{$part[1]}($studio);
				},
				null
			);

			if ($found === null) {
				// Named as a part that could not be checked, or as one that was never begun.
				if (!isset($this->missed[$name])) {
					$none[] = $name;
				}

				continue;
			}

			$checked[] = $name;
			$all = array_merge($all, $found);
		}

		$areas = $this->areas($studio, $mayCost, $all, $none);

		return [
			'at' => date('H:i'),
			'needs' => self::once($all),
			'checked' => $checked,
			'missed' => array_keys($this->missed),
			'failed' => $this->failed,
			'none' => $none,
			'left' => $this->left,
			'areas' => $areas,
			'start' => $this->part(
				'start',
				function () use ($mayCost) {
					return $this->start($mayCost);
				},
				[]
			)
		];
	}

	// Two tools that read the same setting: the one that comes first in the order says it and names the other.
	private static function once($all) {
		$kinds = ['bad' => 0, 'warn' => 1, 'could' => 2];
		usort($all, function ($a, $b) use ($kinds) {
			return $a['kind'] !== $b['kind']
				? $kinds[$a['kind']] - $kinds[$b['kind']]
				: ($a['rank'] !== $b['rank']
					? $b['rank'] - $a['rank']
					: strcmp($a['id'], $b['id']));
		});
		$out = [];
		$by = [];

		foreach ($all as $one) {
			$topic = $one['topic'];

			if ($topic !== '' && isset($by[$topic])) {
				$i = $by[$topic];

				if ($one['tool'] !== $out[$i]['tool'] && !in_array($one['tool'], $out[$i]['also'], true)) {
					$out[$i]['also'][] = $one['tool'];
				}

				continue;
			}

			if ($topic !== '') {
				$by[$topic] = count($out);
			}

			$out[] = $one + ['also' => []];
		}

		return $out;
	}

	private function ordersNeeds() {
		$status = (int) $this->config->get('config_order_status_id');

		if (!$status) {
			return [];
		}

		$last = $this->last();
		$old = self::before(86400);
		$r = $this->one(
			"SELECT COALESCE(SUM(o.date_added < '" .
				$old .
				"'), 0) AS n, COALESCE(SUM(IF(o.date_added < '" .
				$old .
				"', o.total, 0)), 0) AS t, MIN(o.date_added) AS old FROM " .
				$this->t('order') .
				' o WHERE o.order_id > ' .
				($last - self::NEWEST) .
				' AND o.order_status_id = ' .
				$status
		);

		if (!(int) $r['n']) {
			return [];
		}

		$name = $this->one(
			'SELECT name FROM ' .
				$this->t('order_status') .
				' WHERE order_status_id = ' .
				$status .
				' AND language_id = ' .
				(int) $this->config->get('config_language_id')
		);
		$name = $name ? self::text($name['name'], 40) : '#' . $status;
		$part =
			$last > self::NEWEST &&
			$this->n('SELECT MIN(order_id) AS m FROM ' . $this->t('order')) <= $last - self::NEWEST;
		$detail = [
			$this->say('home_d_oldest', [self::stamp($r['old'])]),
			$this->say('home_d_worth', [$this->cash((float) $r['t'])]),
			$part ? $this->say('home_d_newest', [self::NEWEST]) : ''
		];

		return [
			$this->need(
				'store',
				'orders',
				time() - strtotime($r['old']) >= 3 * 86400 ? 'bad' : 'warn',
				885,
				[(int) $r['n'], $name],
				['name' => 'orders', 'route' => 'sale/order', 'query' => '&filter_order_status_id=' . $status],
				['detail' => self::sentences($detail)]
			)
		];
	}

	// Stock now beside the pieces sold in 30 days: the same two numbers as in Reports.
	private function stockNeeds($studio) {
		$out = [];
		$gone = $low = [];

		foreach ($studio->stock(30, 100000) as $row) {
			if ($row['stock'] <= 0) {
				$gone[] = $row;
			} elseif ($row['stock'] < $row['items']) {
				$low[] = $row;
			}
		}

		foreach (['sold_out' => [$gone, 'bad', 880], 'low' => [$low, 'warn', 700]] as $id => $of) {
			if ($of[0]) {
				usort($of[0], function ($a, $b) {
					return $b['items'] !== $a['items'] ? $b['items'] - $a['items'] : $a['pid'] - $b['pid'];
				});
				$names = self::listed(
					array_map(function ($row) {
						return self::text($row['name'], 50);
					}, array_slice($of[0], 0, 2)),
					count($of[0])
				);
				$out[] = $this->need(
					'reports',
					$id,
					$of[1],
					$of[2],
					[count($of[0])],
					['name' => 'stock', 'hash' => $id === 'sold_out' ? 'stock/out' : 'stock/soon'],
					[
						'detail' => self::sentences([
							$names,
							$this->say('home_d_sold30', [array_sum(array_column($of[0], 'items'))])
						])
					]
				);
			}
		}

		return $out;
	}

	private function reviewNeeds() {
		$n = $this->n('SELECT COUNT(*) AS n FROM ' . $this->t('review') . ' WHERE status = 0');

		return $n
			? [
				$this->need(
					'store',
					'reviews',
					'warn',
					300,
					[$n],
					['name' => 'reviews', 'route' => 'catalog/review', 'query' => '&filter_status=0']
				)
			]
			: [];
	}

	private function returnNeeds() {
		$status = (int) $this->config->get('config_return_status_id');
		$n = $this->n('SELECT COUNT(*) AS n FROM ' . $this->t('return') . ' WHERE return_status_id = ' . $status);
		$name = $n
			? $this->one(
				'SELECT name FROM ' .
					$this->t('return_status') .
					' WHERE return_status_id = ' .
					$status .
					' AND language_id = ' .
					(int) $this->config->get('config_language_id')
			)
			: null;

		return $n
			? [
				$this->need(
					'store',
					'returns',
					'warn',
					400,
					[$n, $name ? self::text($name['name'], 40) : '#' . $status],
					['name' => 'returns', 'route' => 'sale/return', 'query' => '&filter_return_status_id=' . $status]
				)
			]
			: [];
	}

	private function reportNeeds() {
		$out = [];

		foreach (
			['report_failed' => ['webguard_report', 'reports'], 'digest_failed' => ['webguard_report_digest', 'emails']]
			as $id => $of
		) {
			if (!$this->has($of[0])) {
				continue;
			}

			$rows = $this->db->query('SELECT name FROM ' . $this->t($of[0]) . " WHERE problem <> '' LIMIT 1000")->rows;

			if ($rows) {
				$out[] = $this->need(
					'reports',
					$id,
					'bad',
					500,
					[count($rows)],
					['hash' => $of[1]],
					[
						'detail' => self::sentences([
							self::listed(
								array_map(function ($row) {
									return self::text($row['name'], 50);
								}, array_slice($rows, 0, 2)),
								count($rows)
							)
						])
					]
				);
			}
		}

		return $out;
	}

	// What Mail itself lists, in its own words.
	private function mailNeeds() {
		$report = new Webguard_Mail_Studio_Report($this->registry);
		$flows = new Webguard_Mail_Studio_Flows($this->registry);
		$delivery = new Webguard_Mail_Studio_Delivery($this->registry);
		$code = 'webguard_mail_studio';
		$out = [];

		// Why nothing may go out, as Mail has noted it. Home only reads it.
		$guard = new Webguard_Mail_Studio_Guard($this->registry);
		$hold = $guard->hold();

		$rank = [
			'server' => 890,
			'hold' => 892,
			'nobody' => 660,
			'many' => 650,
			'grew' => 648,
			'delivery' => 645,
			'key' => 420,
			'unsure' => 410
		];
		$listed = [
			'problems' => $report->problems($flows, $delivery, $hold),
			'could' => $report->could($flows, $delivery)
		];

		foreach ($listed as $of => $list) {
			foreach ($list as $one) {
				$id = (string) $one['id'];
				$kind = $of === 'could' ? 'could' : (isset($one['level']) && $one['level'] === 'bad' ? 'bad' : 'warn');
				$n = isset($one['n']) ? (int) $one['n'] : 1;
				$text = $this->told($code, 'js_x_' . $id, ['n' => $n]);
				$more = [];

				if ($id === 'hold') {
					[$text, $more] = $this->mailHold($hold, $report->waits());
				} elseif ($of === 'could' && $id === 'delivery') {
					$text = self::text(
						$this->theirs($code, 'js_d_' . (isset($one['finding']) ? $one['finding'] : '') . '_title')
					);
				} elseif ($id === 'server') {
					$answer = $this->theirs($code, 'js_a_' . (isset($one['answer']) ? $one['answer'] : ''));
					$more = [$answer === '' ? $this->theirs($code, 'js_a_other') : $answer];
				} elseif ($id === 'delivery') {
					$more = [
						$this->theirs($code, 'js_d_' . (isset($one['finding']) ? $one['finding'] : '') . '_title'),
						$n > 1 ? $this->say('home_d_andmore', [$n - 1]) : ''
					];
				} elseif ($id !== 'unsure' && $id !== 'others') {
					$more = [
						$this->told($code, 'js_x_' . $id . '_text', [
							'n' => $n,
							'text' => isset($one['text']) ? self::text($one['text'], 80) : '',
							'time' => !empty($one['at'])
								? self::stamp((int) $one['at'])
								: $this->theirs($code, 'js_never')
						])
					];
				}

				$tab =
					isset($one['tab']) && preg_match('/^[a-z]+$/D', (string) $one['tab']) && $one['tab'] !== 'unsure'
						? $one['tab']
						: 'now';
				$out[] = $this->need(
					'mail',
					'mail_' .
						$id .
						($of === 'could' && $id === 'delivery'
							? '_' . (isset($one['finding']) ? $one['finding'] : '')
							: ''),
					$kind,
					isset($rank[$id]) ? $rank[$id] : 400,
					[$n],
					[
						'hash' =>
							$id === 'others'
								? 'automatic/cart'
								: ($of === 'could' && $id === 'delivery'
									? 'delivery'
									: $tab)
					],
					[
						'text' => $text === '' ? $this->say('home_n_mail_other') : $text,
						'detail' => self::sentences($more)
					]
				);
			}
		}

		$counts = $report->counts(7);

		if ($counts['failed']) {
			$at = $this->one(
				'SELECT MAX(`at`) AS t FROM ' .
					$this->t('webguard_mail_send') .
					" WHERE test = 0 AND status = 'failed' AND `at` > " .
					(time() - 7 * 86400)
			);
			$out[] = $this->need(
				'mail',
				'mail_failed',
				'warn',
				640,
				[(int) $counts['failed']],
				['hash' => 'now', 'days' => 7],
				[
					'detail' => self::sentences([
						$this->say('home_d_of', [
							(int) $counts['failed'] + (int) $counts['sent'] + (int) $counts['unsure']
						]),
						$at && $at['t'] ? $this->say('home_d_last', [self::stamp((int) $at['t'])]) : ''
					])
				]
			);
		}

		$this->basis['mail'] = [$this->say('home_r_sending'), $this->say('home_r_delivery')];

		return $out;
	}

	// Why nothing goes out, in the sentences of Mail.
	private function mailHold($hold, $waits) {
		$code = 'webguard_mail_studio';
		$why = preg_replace('/\W/', '', (string) $hold['why']);
		$more = [];

		if ($why === 'place') {
			$now = isset($hold['now']) && is_array($hold['now']) ? $hold['now'] : [];
			$was = isset($hold['was']) && is_array($hold['was']) ? $hold['was'] : [];

			foreach (['address', 'database', 'server'] as $key) {
				if (isset($now[$key], $was[$key]) && $now[$key] !== $was[$key]) {
					$more[] = $this->told($code, 'js_h_changed_' . $key, [
						'was' => self::text($was[$key], 60),
						'now' => self::text($now[$key], 60)
					]);
				}
			}

			$more = $more ? $more : [$this->theirs($code, 'js_h_place_text')];
		} elseif ($why !== 'copy') {
			$more[] = $this->told($code, 'js_h_' . $why . '_text', [
				'time' => !empty($hold['last']) ? self::stamp((int) $hold['last']) : $this->theirs($code, 'js_never')
			]);
		}

		if ($why !== 'copy') {
			$more[] = $waits
				? $this->told($code, 'js_h_waits', ['n' => (int) $waits])
				: $this->theirs($code, 'js_h_waits_none');
		}

		$more[] = $this->say('home_d_noticed', [self::stamp((int) $hold['at'])]);

		return [self::text($this->theirs($code, 'js_h_' . $why)), $more];
	}

	// The kinds of page this person may see.
	private function seoTypes() {
		$out = ['home'];

		foreach (
			[
				'product' => 'catalog/product',
				'category' => 'catalog/category',
				'information' => 'catalog/information',
				'manufacturer' => 'catalog/manufacturer',
				'other' => 'design/seo_url',
				'store' => 'setting/setting'
			]
			as $type => $route
		) {
			if ($this->may($route)) {
				$out[] = $type;
			}
		}

		return $out;
	}

	private function seoState($name) {
		if (!$this->has('webguard_seo_state')) {
			return '';
		}

		$row = $this->one(
			'SELECT value FROM ' . $this->t('webguard_seo_state') . " WHERE name = '" . $this->db->escape($name) . "'"
		);

		return $row ? (string) $row['value'] : '';
	}

	// What SEO found at its last check, as it tells it itself.
	private function seo() {
		if ($this->seoNow !== null) {
			return $this->seoNow;
		}

		$seo = new Webguard_Seo_Studio($this->registry);
		$this->seoNow = $seo->brief($this->seoTypes());

		return $this->seoNow;
	}

	private function seoNeeds() {
		$seo = $this->seo();

		if ($seo['state'] === 'none') {
			return null;
		}

		$out = [];
		$rank = ['s_blocked' => 940, 'l_status' => 860, 'l_robots' => 855];

		foreach ($seo['findings'] as $i => $one) {
			$code = (string) $one['code'];

			if ((int) $one['level'] !== 1 || !preg_match('/^\w+$/D', $code)) {
				continue;
			}

			$words = explode('|', $this->theirs('webguard_seo_studio', 'js_c_' . $code));
			$text = self::text($words[0]);
			$out[] = $this->need(
				'seo',
				'seo_' . $code,
				isset($rank[$code]) ? 'bad' : 'warn',
				isset($rank[$code]) ? $rank[$code] : max(310, 345 - $i),
				[(int) $one['n']],
				['hash' => 'findings/' . $code],
				[
					'text' => $text === '' ? $this->say('home_n_seo_other') : $text,
					'topic' => $code === 's_blocked' ? 'blocked' : '',
					'detail' => self::sentences([
						$this->say('home_d_places', [(int) $one['n']]),
						$this->checkedAgo($seo['looked'])
					])
				]
			);
		}

		$this->old['seo'] = self::ago($seo['looked']) >= self::OLD;

		return $out;
	}

	// Whole days since a time.
	private static function ago($time) {
		return (int) max(
			0,
			round(
				(strtotime(date('Y-m-d 12:00:00')) -
					strtotime(date('Y-m-d 12:00:00', is_int($time) ? $time : (int) strtotime((string) $time)))) /
					86400
			)
		);
	}

	// The time of a check, and how long ago when that is a day or more.
	private function checkedAgo($time) {
		$days = self::ago($time);

		return $days ? $this->say('home_d_days', [$days]) : '';
	}

	private function checkedAt($time) {
		$days = self::ago($time);

		return $this->say('home_d_looked', [self::stamp($time)]) .
			($days ? ', ' . $this->say('home_d_ago', [$days]) : '');
	}

	private function watchMay() {
		return [
			'errors' => $this->may('tool/log'),
			'people' => $this->may('user/user'),
			'orders' => $this->may('sale/order')
		];
	}

	// What Watch itself lists, in its own words and with its own numbers.
	private function watchNeeds() {
		$watch = new Webguard_Watch_Studio($this->registry);
		$code = 'webguard_watch_studio';
		$out = [];
		$now = $watch->now($this->watchMay());
		$rank = [
			'orders' => 980,
			'broken' => 970,
			'sign_picture' => 968,
			'sign_admins' => 966,
			'sign_files' => 964,
			'sign_session' => 962,
			'sign_signin' => 960,
			'sign_database' => 958,
			'sign_requests' => 620,
			'sign_settings' => 615,
			'fatal' => 930,
			'disk' => 920,
			'errors' => 900,
			'slow' => 870,
			'lost' => 830,
			'flood' => 630,
			'display' => 600,
			'unread' => 440,
			'nolog' => 430,
			'mail' => 480,
			'open' => 350,
			'proxy' => 250
		];

		if (!$now['on']) {
			$out[] = $this->need('watch', 'watch_off', 'warn', 610, [], ['hash' => 'watching']);
		} elseif ($now['fresh'] && !$now['items']) {
			return null;
		}

		foreach ($now['items'] as $item) {
			$id = (string) $item['id'];
			$sign = strpos($id, 'sign_') === 0;
			$numbers = is_array($item['numbers']) ? array_values($item['numbers']) : [];
			$values = [];
			$detail = [];

			foreach ($numbers as $i => $value) {
				$values[$i] = is_int($value)
					? $value
					: (($id === 'fatal' || $id === 'proxy') && $i
						? self::stamp($value)
						: self::text($value));
			}

			$text = self::text($this->theirs($code, 'js_i_' . $id));

			if ($sign) {
				// What it was, with its files and names, is told in Monitor.
				$detail[] = $numbers && (int) $numbers[0] > 1 ? $this->say('home_d_entries', [(int) $numbers[0]]) : '';
				$detail[] = !empty($item['when']) ? $this->say('home_d_last', [self::stamp($item['when'])]) : '';
			} else {
				$one =
					$numbers && (int) $numbers[0] === 1 && $this->theirs($code, 'js_s_' . $id . '_1') !== ''
						? '_1'
						: '';
				$detail[] = $this->plain($this->told($code, 'js_s_' . $id . $one, $values));
			}

			$tab = isset($item['tab']) && preg_match('/^[a-z]+$/D', (string) $item['tab']) ? $item['tab'] : 'now';
			$go = ['hash' => $tab, 'days' => $id === 'open' ? 7 : 1];

			if ($tab === 'orders') {
				$go = $this->may('sale/order') ? ['name' => 'orders', 'route' => 'sale/order'] : ['hash' => 'now'];
			} elseif ($tab === 'setting') {
				$go = $this->may('setting/setting')
					? ['name' => 'settings', 'route' => 'setting/setting']
					: ['hash' => 'now'];
			} elseif ($id === 'proxy') {
				$go = ['hash' => 'watching'];
			}

			$level = isset($item['level']) ? $item['level'] : 'bad';
			$out[] = $this->need(
				'watch',
				'watch_' . $id,
				$level === 'could' ? 'could' : ($level === 'warn' ? 'warn' : 'bad'),
				isset($rank[$id]) ? $rank[$id] : 500,
				$numbers,
				$go,
				[
					'text' => $text === '' ? $this->say('home_n_watch_other') : $this->plain($text, $id),
					'group' => in_array($id, self::$met, true) ? '' : 'technical',
					'topic' => $id === 'display' ? 'display' : '',
					'detail' => self::sentences($detail)
				]
			);
		}

		// What was read, and what was not, by the names Watch gives it.
		$checks = isset($now['checks']) && is_array($now['checks']) ? $now['checks'] : [];
		$few = isset($checks['could']) && in_array('orders', (array) $checks['could'], true);

		foreach (['done' => 'basis', 'could' => 'unread', 'later' => 'later'] as $from => $to) {
			$this->{$to}['watch'] = [];

			foreach (isset($checks[$from]) ? (array) $checks[$from] : [] as $id) {
				$name =
					$id === 'files' && !empty($checks['files'])
						? $this->told($code, 'js_ck_files_at', ['date' => self::stamp($checks['files'])])
						: $this->theirs(
							$code,
							'js_ck_' .
								($id === 'orders' && $few ? 'orders_few' : preg_replace('/\W/', '', (string) $id))
						);

				if ($name !== '') {
					$this->{$to}['watch'][] = $name;
				}
			}
		}

		return $out;
	}

	// 3.5 and not 3.47, but 0.04 and not 0.0.
	private static function seconds($value) {
		return number_format($value, $value >= 0.1 || !$value ? 1 : 2);
	}

	private function health() {
		if ($this->healthNow === null) {
			$health = new Webguard_Health_Studio($this->registry);
			$all = Webguard_Health_Studio::all();
			$user = $this->user;
			$this->healthNow = $health->overview(function ($code) use ($all, $user) {
				return isset($all[$code]) && $user->hasPermission('access', $all[$code][4]);
			});
		}

		return $this->healthNow;
	}

	// The first check by the rules of now. What older ones counted is not set beside it.
	private function healthRules() {
		$health = new Webguard_Health_Studio($this->registry);

		return method_exists($health, 'rulesRun') ? (int) $health->rulesRun() : 0;
	}

	// What Health lists first, as it was at the last check.
	private function healthNeeds() {
		$a = $this->health();

		if (!$a['run']) {
			return null;
		}

		$code = 'webguard_health_studio';
		$all = Webguard_Health_Studio::all();
		$unsure = Webguard_Health_Studio::unsure();
		$topic = ['error_display' => 'display', 'robots_block' => 'blocked'];
		$out = [];

		// What could be is in no group of Health. Its card says how many there are.
		foreach ($a['findings'] as $one) {
			$check = $all[$one['code']];

			if ($check[1] !== 1 || in_array($one['code'], $unsure, true)) {
				continue;
			}

			$words = explode('|', $this->theirs($code, 'js_c_' . $one['code']));
			$text = self::text($words[0]);
			$names = isset($one['names']) ? $one['names'] : (!empty($one['only']) ? [$one['only']['name']] : []);
			$names = array_map(function ($name) {
				return self::text($name, 50);
			}, $names);
			$detail = [];

			if ($check[0] !== 'shop') {
				$detail[] =
					$this->say(
						$check[0] === 'category'
							? 'home_d_categories'
							: ($check[0] === 'picture'
								? 'home_d_pictures'
								: 'home_d_products'),
						[(int) $one['n']]
					) . ($names ? ', ' . self::listed($names, (int) $one['n']) : '');
			}

			$detail[] = $this->checkedAgo(!empty($one['checked']) ? $one['checked'] : $a['run']['finished']);
			$out[] = $this->need(
				'health',
				'health_' . $one['code'],
				'bad',
				($check[0] === 'shop' ? 850 : 750) + (int) $check[2],
				[(int) $one['n']],
				['hash' => 'findings/' . $one['code']],
				[
					'text' => $text === '' ? $this->say('home_n_health_other') : $this->plain($text, $one['code']),
					'group' =>
						Webguard_Health_Studio::effect($one['code']) === 'risk'
							? 'technical'
							: ($check[0] === 'shop'
								? 'settings'
								: 'products'),
					'topic' => isset($topic[$one['code']]) ? $topic[$one['code']] : '',
					'detail' => self::sentences($detail)
				]
			);
		}

		$this->failed = count($a['failed']);
		$this->old['health'] = self::ago($a['run']['finished']) >= self::OLD;

		return $out;
	}

	private function productNeeds() {
		$out = [];
		$change = $this->t('webguard_products_change');
		$rows = $this->db->query(
			'SELECT title FROM ' .
				$change .
				" WHERE kind <> 'plan' AND (state = 'stopped' OR (state = 'running' AND made < " .
				(time() - 3600) .
				')) ORDER BY batch_id DESC LIMIT 1000'
		)->rows;

		if ($rows) {
			$out[] = $this->need(
				'products',
				'half',
				'warn',
				520,
				[count($rows)],
				['hash' => 'history'],
				['detail' => self::sentences([self::listed([self::text($rows[0]['title'], 100)], count($rows))])]
			);
		}

		if ($this->has('webguard_products_plan')) {
			foreach (
				[
					'plan_stuck' => "state = 'waits' AND note <> '' AND start_at < " . time(),
					'plan_missed' => "state = 'missed' AND end_at > " . (time() - 14 * 86400)
				]
				as $id => $where
			) {
				$rows = $this->db->query(
					'SELECT name FROM ' .
						$this->t('webguard_products_plan') .
						' WHERE ' .
						$where .
						' ORDER BY plan_id DESC LIMIT 1000'
				)->rows;

				if ($rows) {
					$out[] = $this->need(
						'products',
						$id,
						$id === 'plan_stuck' ? 'bad' : 'warn',
						740,
						[count($rows)],
						['hash' => 'plan'],
						[
							'detail' => self::sentences([
								self::listed(
									array_map(function ($row) {
										return self::text($row['name'], 60);
									}, array_slice($rows, 0, 2)),
									count($rows)
								)
							])
						]
					);
				}
			}
		}

		return $out;
	}

	// ---- the six ----

	private function areas($studio, $mayCost, $needs, $none) {
		$out = [];

		foreach (self::six() as $tool => $name) {
			$one = [
				'tool' => $tool,
				'name' => $name,
				'state' => 'fine',
				'figure' => '',
				'text' => '',
				'more' => '',
				'basis' => [],
				'unread' => [],
				'later' => [],
				'when' => date('H:i'),
				'maybe' => [],
				'could' => 0,
				'old' => '',
				'spark' => [],
				'sparkText' => '',
				'hash' => '',
				'days' => 0,
				'button' => ''
			];

			if (!$this->open($tool)) {
				$out[$tool] = ['state' => $this->installed(self::code($tool)) ? 'closed' : 'away'] + $one;

				continue;
			}

			if (!isset($this->missed[$tool]) && !($tool === 'reports' && in_array('reports', $this->left, true))) {
				$figure = $this->part(
					$tool,
					function () use ($tool, $studio, $mayCost) {
						return $this->{'of' . ucfirst($tool)}($studio, $mayCost);
					},
					null
				);
				$one = ($figure === null ? [] : $figure) + $one;
			}

			foreach (['basis', 'unread', 'later'] as $part) {
				if (isset($this->{$part}[$tool])) {
					$one[$part] = array_values(array_merge($this->{$part}[$tool], $one[$part]));
				}
			}

			if (isset($this->missed[$tool])) {
				$one['state'] = 'missed';
			} elseif ($one['state'] !== 'closed') {
				$one['state'] = in_array($tool, $none, true)
					? 'none'
					: (in_array($tool, $this->left, true)
						? 'wait'
						: $one['state']);

				// Fine is only what was read, whole and not long ago.
				if (
					$one['state'] === 'fine' &&
					(($tool === 'reports' && isset($this->missed['stock'])) || ($tool === 'health' && $this->failed))
				) {
					$one['state'] = 'unsure';
				} elseif ($one['state'] === 'fine' && !empty($this->old[$tool])) {
					$one['state'] = 'old';
				}

				foreach ($needs as $need) {
					if ($need['tool'] === $tool && $need['kind'] === 'could') {
						$one['could']++;
					} elseif ($need['tool'] === $tool) {
						$one['state'] = $need['kind'] === 'bad' || $one['state'] === 'need' ? 'need' : 'look';
					}
				}
			}

			if ($one['state'] === 'none' || $one['state'] === 'missed') {
				$one['button'] = $this->say(($one['state'] === 'none' ? 'home_go_' : 'home_b_') . $tool);
			}

			$out[$tool] = $one;
		}

		return array_values($out);
	}

	private function ofReports($studio, $mayCost) {
		if (!$this->may('sale/order')) {
			return ['state' => 'closed', 'text' => $this->say('home_no_sales')];
		}

		$stock = isset($this->missed['stock']) ? 'unread' : 'basis';
		$out = [
			'text' => $this->say('home_f_reports'),
			'hash' => 'overview',
			'days' => 30,
			'basis' => [],
			'unread' => []
		];

		if ($mayCost && $this->has('webguard_report_line')) {
			$out[$stock][] = $this->say('home_c_stock');
		}

		$out['basis'][] = $this->say('home_r_reports');
		$from = date('Y-m-d', strtotime('-29 days'));
		$is = $studio->sums($from, date('Y-m-d'));

		if (!$is['orders'] && !$is['refunded']) {
			return ['figure' => $this->cash(0), 'more' => $this->say('home_g_reports_none')] + $out;
		}

		$days = array_values(self::days($studio->series($from, date('Y-m-d'))));
		$more = !$mayCost
			? $this->say('home_orders', [$is['orders']])
			: ($is['exact']
				? $this->say('home_g_reports_all')
				: ($is['knet'] > 0
					? $this->say('home_g_reports_part', [number_format($is['known'], 1) . '%'])
					: $this->say('home_g_reports_no')));

		return [
			'figure' => $this->cash($is['net']),
			'maybe' => array_keys($studio->maybe($is, $from, date('Y-m-d'), ['net'])),
			'more' => $more,
			'spark' => array_map(function ($x) {
				return max(0, round($x, 2));
			}, $days),
			'sparkText' => $this->say('home_spark_reports')
		] + $out;
	}

	private function ofMail() {
		$people = $this->one(
			"SELECT COALESCE(SUM(status = 'active'), 0) AS n, COALESCE(SUM(status = 'active' AND confirmed >= '" .
				self::before(30 * 86400) .
				"'), 0) AS fresh FROM " .
				$this->t('webguard_mail_subscriber')
		);
		$report = new Webguard_Mail_Studio_Report($this->registry);
		$counts = $report->counts(30);
		$sum = (int) $counts['sent'];

		if (!$sum && !(int) $people['n']) {
			return ['state' => 'none', 'text' => $this->say('home_x_mail_none')];
		}

		if (!$sum) {
			return [
				'figure' => number_format((int) $people['n']),
				'text' => $this->say('home_f_people', [(int) $people['n']]),
				'more' => (int) $people['fresh'] ? $this->say('home_g_people', [(int) $people['fresh']]) : '',
				'hash' => 'now',
				'days' => 30
			];
		}

		return [
			'figure' => number_format($sum),
			'text' => $this->say('home_f_mail', [$sum]),
			'more' => $this->say('home_g_mail', [(int) $people['n']]),
			'basis' => [$this->say('home_g_taken')],
			'spark' => array_map(function ($day) {
				return (int) $day['value'];
			}, $report->days(30)),
			'sparkText' => $this->say('home_spark_mail'),
			'hash' => 'now',
			'days' => 30
		];
	}

	private function ofSeo() {
		$seo = $this->seo();

		if ($seo['state'] === 'none') {
			return [
				'state' => 'none',
				'text' => $this->say($seo['looked'] === '' ? 'home_x_seo_none' : 'home_x_seo_empty')
			];
		}

		$n = count($seo['findings']);
		$more = array_filter([
			$n ? $this->say('home_g_findings', [$n]) : '',
			(int) $seo['fresh'] ? $this->say('home_g_new', [(int) $seo['fresh']]) : ''
		]);
		$out = [
			'state' => in_array($seo['state'], ['fine', 'unsure'], true) ? $seo['state'] : 'look',
			'figure' => number_format((int) $seo['pages']),
			'text' => $this->say('home_f_seo', [(int) $seo['of']]),
			'more' => ucfirst(implode(', ', $more)),
			'old' => $this->checkedAgo($seo['looked']),
			'when' => '',
			'since' => $this->checkedAt($seo['looked']),
			'basis' => [$this->say('home_r_seo')],
			'later' => [],
			'hash' => 'findings'
		];

		// What was not opened is not called fine.
		if ((int) $seo['opened']) {
			$out['basis'][] = $this->say('home_r_opened', [(int) $seo['opened']]);
		} else {
			$out['later'][] = $this->say('home_r_open');
		}

		if ($seo['state'] === 'unsure') {
			$out['unread'] = [$this->say('home_r_part')];
		}

		return $out;
	}

	private function ofWatch() {
		$hours = [];

		for ($i = 23; $i >= 0; $i--) {
			$hours[date('Y-m-d H:00:00', time() - $i * 3600)] = 0;
		}

		$sum = $ms = 0;

		foreach (
			$this->db->query(
				'SELECT hour, SUM(n) AS n, SUM(ms) AS ms FROM ' .
					$this->t('webguard_watch_hour') .
					" WHERE kind = 'person' AND hour >= '" .
					key($hours) .
					"' GROUP BY hour"
			)->rows
			as $row
		) {
			if (isset($hours[$row['hour']])) {
				$hours[$row['hour']] = (int) $row['n'];
				$sum += (int) $row['n'];
				$ms += (int) $row['ms'];
			}
		}

		if (!$sum && !$this->n('SELECT COUNT(*) AS n FROM ' . $this->t('webguard_watch_hour'))) {
			return ['state' => 'none', 'text' => $this->say('home_x_watch_none')];
		}

		return [
			'figure' => number_format($sum),
			'text' => $this->say('home_f_watch', [$sum]),
			'more' => $sum ? $this->say('home_g_watch', [self::seconds($ms / $sum / 1000)]) : '',
			'basis' => [$this->say('home_g_says')],
			'spark' => $sum ? array_values($hours) : [],
			'sparkText' => $this->say('home_spark_watch'),
			'hash' => 'visitors',
			'days' => 1
		];
	}

	private function ofHealth() {
		$a = $this->health();

		if (!$a['run']) {
			return [
				'state' => 'none',
				'text' => $this->say(!empty($a['older']) ? 'home_x_health_older' : 'home_x_health_none')
			];
		}

		$unsure = Webguard_Health_Studio::unsure();
		$of = [];
		$all = 0;

		foreach ($a['findings'] as $one) {
			if (!in_array($one['code'], $unsure, true)) {
				$effect = Webguard_Health_Studio::effect($one['code']);
				$of[$effect] = (isset($of[$effect]) ? $of[$effect] : 0) + 1;
				$all++;
			}
		}

		$more = [];

		// Under the words Health has for it.
		foreach (['stop', 'risk', 'cost', 'look'] as $effect) {
			$name = self::text($this->theirs('webguard_health_studio', 'js_e_' . $effect));

			if (isset($of[$effect]) && $name !== '') {
				$more[] = $this->say('home_g_under', [$of[$effect], mb_strtolower($name, 'UTF-8')]);
			}
		}

		$past = [];

		foreach (
			$this->db->query(
				'SELECT stops + costs + looks AS n FROM ' .
					$this->t('webguard_health_run') .
					' WHERE finished IS NOT NULL AND run_id >= ' .
					$this->healthRules() .
					' ORDER BY run_id DESC LIMIT 12'
			)->rows
			as $row
		) {
			array_unshift($past, (int) $row['n']);
		}

		$name = self::text($this->theirs('webguard_health_studio', 'js_e_stop'));
		$made =
			count($a['fine']) +
			count($a['findings']) +
			count($a['hidden']) +
			(isset($a['could']) ? count($a['could']) : 0);

		return [
			'state' => $all ? 'look' : 'fine',
			'figure' => number_format($all),
			'text' => $this->say('home_f_health', [$all]),
			'more' => implode(', ', $more),
			'old' => $this->checkedAgo($a['run']['finished']),
			'when' => '',
			'since' => $this->checkedAt($a['run']['finished']),
			'basis' => [
				$this->say('home_r_health', [$made]),
				$this->say('home_d_products', [(int) $a['run']['products']]),
				$this->say('home_d_pictures', [(int) $a['run']['pictures']])
			],
			'could' => isset($a['could']) ? count($a['could']) : 0,
			'unread' => $a['failed'] ? [$this->say('home_r_failed', [count($a['failed'])])] : [],
			'spark' => count($past) > 2 ? $past : [],
			'sparkText' => $this->say('home_spark_health'),
			'hash' => 'findings'
		];
	}

	// What became of the values in some sets of changes, as the history of Products counts it.
	private function sets($ids) {
		$out = [];

		foreach (array_chunk($ids, 500) as $some) {
			foreach (
				$this->db->query(
					'SELECT batch_id, SUM(state = 1) AS saved, SUM(state = 3) AS undone, SUM(state IN (0, 4)) AS waits, COUNT(DISTINCT IF(state = 1, product_id, NULL)) AS products FROM ' .
						$this->t('webguard_products_item') .
						' WHERE batch_id IN (' .
						implode(',', array_map('intval', $some)) .
						') GROUP BY batch_id'
				)->rows
				as $row
			) {
				$out[(int) $row['batch_id']] = [
					'saved' => (int) $row['saved'],
					'undone' => (int) $row['undone'],
					'waits' => (int) $row['waits'],
					'products' => (int) $row['products']
				];
			}
		}

		return $out;
	}

	private function ofProducts() {
		if (!$this->may('catalog/product')) {
			return ['state' => 'closed'];
		}

		$from = strtotime(date('Y-m-d') . ' -29 days');
		$days = array_fill(0, 30, 0);
		$made = [];

		foreach (
			$this->db->query(
				'SELECT batch_id, made FROM ' .
					$this->t('webguard_products_change') .
					" WHERE state IN ('done', 'running', 'stopped') AND made >= " .
					$from .
					' ORDER BY batch_id DESC LIMIT ' .
					(self::SETS + 1)
			)->rows
			as $row
		) {
			$made[(int) $row['batch_id']] = (int) $row['made'];
		}

		$part = count($made) > self::SETS;
		$made = array_slice($made, 0, self::SETS, true);
		$n = 0;

		foreach ($made ? $this->sets(array_keys($made)) : [] as $id => $set) {
			$i = (int) floor(($made[$id] - $from + 3600) / 86400);
			$days[max(0, min(29, $i))] += $set['saved'];
			$n += $set['saved'] ? 1 : 0;
		}

		$next = $this->has('webguard_products_plan')
			? $this->one(
				'SELECT name, start_at FROM ' .
					$this->t('webguard_products_plan') .
					" WHERE state = 'waits' AND start_at > " .
					time() .
					' ORDER BY start_at LIMIT 1'
			)
			: null;
		$more = $next
			? $this->say('home_g_plan', [self::stamp((int) $next['start_at']), self::text($next['name'], 40)])
			: '';
		$sum = array_sum($days);
		$basis = [$this->say('home_r_half'), $this->say('home_r_plans')];

		if ($sum) {
			return [
				'figure' => number_format($sum),
				'text' => $this->say('home_f_products', [$sum]),
				'more' =>
					$more !== ''
						? $more
						: $this->say($part ? 'home_g_sets_part' : 'home_g_sets', [$part ? self::SETS : $n]),
				'basis' => array_merge(
					$basis,
					$more !== ''
						? [$this->say($part ? 'home_g_sets_part' : 'home_g_sets', [$part ? self::SETS : $n])]
						: []
				),
				'spark' => $days,
				'sparkText' => $this->say('home_spark_products'),
				'hash' => 'history'
			];
		}

		// In a large store counted at most every ten minutes, as the table is slow to go through.
		$large = $this->last() > self::NEWEST * 2;
		$kept = $large ? $this->cache->get('webguard_home.products') : null;
		$at = '';

		if (is_array($kept) && isset($kept['at'], $kept['n']) && $kept['at'] > time() - 600) {
			$count = (int) $kept['n'];
			$at = $this->say('home_g_counted', [date('H:i', (int) $kept['at'])]);
		} elseif ($this->quick) {
			$this->left[] = 'products';

			return ['text' => $this->say('home_f_sale', [2])];
		} else {
			$count = $this->n('SELECT COUNT(*) AS n FROM ' . $this->t('product'));

			if ($large) {
				$this->cache->set('webguard_home.products', ['at' => time(), 'n' => $count]);
			}
		}

		return [
			'figure' => number_format($count),
			'text' => $this->say('home_f_sale', [$count]),
			'more' => implode('. ', array_filter([$at, $more === '' ? $this->say('home_g_products_none') : $more])),
			'basis' => $basis,
			'hash' => 'edit'
		];
	}

	// ---- the first minutes ----

	// At most four steps, each ticked by what is really there.
	private function start($mayCost) {
		$out = [];

		if ($this->open('health') && $this->has('webguard_health_run')) {
			$out[] = [
				'id' => 'health',
				'done' => (bool) $this->health()['run'],
				'route' => 'extension/module/webguard_health_studio',
				'hash' => 'findings'
			];
		}

		if ($this->open('seo') && $this->has('webguard_seo_page')) {
			$out[] = [
				'id' => 'seo',
				'done' => $this->seoState('looked') !== '',
				'route' => 'extension/module/webguard_seo_studio',
				'hash' => 'findings'
			];
		}

		if ($mayCost && $this->has('webguard_report_cost')) {
			$out[] = [
				'id' => 'costs',
				'done' => (bool) $this->one('SELECT product_id FROM ' . $this->t('webguard_report_cost') . ' LIMIT 1'),
				'route' => 'extension/module/webguard_report_studio',
				'hash' => 'costs'
			];
		}

		if ($this->open('watch')) {
			$out[] = [
				'id' => 'alerts',
				'done' => trim((string) $this->config->get('module_webguard_watch_studio_email')) !== '',
				'route' => 'extension/module/webguard_watch_studio',
				'hash' => 'alerts'
			];
		}

		foreach ($out as $step) {
			if (!$step['done']) {
				return $out;
			}
		}

		return [];
	}

	// ---- what changed and what happened ----

	// The sales of some days, and beside them what the tools know of the same days. Nothing is said about causes.
	public function story($studio, $days) {
		$days = $days === 7 ? 7 : 30;
		$from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
		$events = [];
		$out = ['from' => $from, 'to' => date('Y-m-d'), 'days' => [], 'sales' => null];

		if ($this->may('sale/order')) {
			$out['sales'] = $this->part(
				'sales',
				function () use ($studio, $from) {
					$line = [];

					foreach ($studio->series($from, date('Y-m-d'))['points'] as $point) {
						$line[] = [
							'day' => $point['day'],
							'value' => $point['value'],
							'text' => $this->cash($point['value']),
							'orders' => $point['orders']
						];
					}

					return $line;
				},
				null
			);
		}

		for ($i = 0; $i < $days; $i++) {
			$out['days'][] = date('Y-m-d', strtotime($from . ' +' . $i . ' days'));
		}

		foreach (
			[
				'products' => $this->open('products') && $this->may('catalog/product'),
				'watch' => $this->open('watch'),
				'mail' => $this->open('mail'),
				'seo' => $this->open('seo'),
				'health' => $this->open('health'),
				'reports' => $this->open('reports')
			]
			as $tool => $may
		) {
			if (!$may) {
				continue;
			}

			$events = array_merge(
				$events,
				$this->part(
					$tool,
					function () use ($tool, $from, $days) {
						if (isset(self::$core[$tool]) && !$this->has(self::$core[$tool])) {
							throw new Exception('tables');
						}

						return array_slice($this->{'story' . ucfirst($tool)}($from, $days), 0, self::ROWS);
					},
					[]
				)
			);
		}

		// Two that are said alike on one day are one line.
		$one = [];

		foreach ($events as $event) {
			if (strcmp(substr($event['t'], 0, 10), $from) >= 0 && strcmp(substr($event['t'], 0, 10), $out['to']) <= 0) {
				$key = substr($event['t'], 0, 10) . $event['tool'] . $event['text'];

				if (isset($one[$key])) {
					$one[$key]['times']++;
					$one[$key]['t'] = max($one[$key]['t'], $event['t']);
					$one[$key]['bad'] = $one[$key]['bad'] || $event['bad'];
				} else {
					$one[$key] = $event + ['times' => 1];
				}
			}
		}

		$events = array_values($one);
		usort($events, function ($a, $b) {
			return strcmp($b['t'], $a['t']);
		});
		$out['events'] = $events;
		$out['missed'] = array_keys($this->missed);

		return $out;
	}

	// $clock: whether the time of the day is known. What is counted by the day has none.
	private static function event($tool, $t, $text, $hash, $bad = false, $clock = true) {
		return ['tool' => $tool, 't' => $t, 'text' => $text, 'hash' => $hash, 'bad' => $bad, 'clock' => $clock];
	}

	private function storyProducts($from) {
		$out = $rows = [];

		foreach (
			$this->db->query(
				'SELECT batch_id, title, made FROM ' .
					$this->t('webguard_products_change') .
					" WHERE state IN ('done', 'running', 'stopped') AND made >= " .
					(int) strtotime($from) .
					' ORDER BY batch_id DESC LIMIT ' .
					self::ROWS
			)->rows
			as $row
		) {
			$rows[(int) $row['batch_id']] = $row;
		}

		$sets = $rows ? $this->sets(array_keys($rows)) : [];

		foreach ($rows as $id => $row) {
			if (!isset($sets[$id]) || !($sets[$id]['saved'] + $sets[$id]['undone'] + $sets[$id]['waits'])) {
				continue;
			}

			$set = $sets[$id];
			$title = self::text($row['title'], 120);
			$parts = [$title === '' ? $this->say('home_l_products') : $title];

			if ($set['saved']) {
				$parts[] =
					$this->say('home_l_values', [$set['saved']]) .
					($set['products'] > 1 ? ' ' . $this->say('home_l_inproducts', [$set['products']]) : '');
			}

			if ($set['undone']) {
				$parts[] = $this->say('home_l_undone', [$set['undone']]);
			}

			if ($set['waits']) {
				$parts[] = $this->say('home_l_waits', [$set['waits']]);
			}

			$out[] = self::event('products', date('Y-m-d H:i:s', (int) $row['made']), implode(', ', $parts), 'history');
		}

		return $out;
	}

	private function storyWatch($from, $days) {
		$watch = new Webguard_Watch_Studio($this->registry);
		$may = $this->watchMay();
		$out = [];
		$slow = $files = $last = [];

		// Whether something is still so is said above. Here stands when it was noticed last.
		foreach (
			$this->db->query(
				'SELECT seen, last FROM ' .
					$this->t('webguard_watch_alert') .
					" WHERE ended IS NULL AND seen >= '" .
					$from .
					"' LIMIT 400"
			)->rows
			as $row
		) {
			$last[$row['seen']] = $row['last'];
		}

		foreach ($watch->line($days, $may)['items'] as $item) {
			$day = substr($item['t'], 0, 10);
			$text = rtrim($this->plain(self::text($item['text'], 220)), '.');

			// One line a day for what comes by the hour or file by file. Errors and what administrators asked for are
			// counted below. Who signed in is for Watch itself.
			if ($item['lane'] === 'slow') {
				$slow[$day][] = $text;
			} elseif ($item['lane'] === 'files') {
				$files[$day . ($item['bad'] ? ' bad' : '')][] = [$item['t'], $item['bad']];
			} elseif ($item['lane'] === 'alerts' && $text !== '' && count($out) < self::ROWS) {
				$said = preg_match('/ (Still noticed|Not noticed any more)/', $text)
					? $this->say('home_l_noted', [$text])
					: $text;
				$out[] = self::event(
					'watch',
					$item['t'],
					rtrim(
						preg_replace(
							'/ Still noticed$/D',
							isset($last[$item['t']])
								? ' ' . $this->say('home_d_last', [self::stamp($last[$item['t']])])
								: '',
							$said
						),
						'.'
					),
					'now',
					$item['bad']
				);
			}
		}

		foreach ($slow as $day => $list) {
			$out[] = self::event(
				'watch',
				$day . ' 00:00:00',
				count($list) === 1 ? $list[0] : $this->say('home_l_slow', [count($list)]),
				'visitors',
				true,
				false
			);
		}

		foreach ($files as $list) {
			$out[] = self::event(
				'watch',
				$list[0][0],
				$this->say('home_l_files', [count($list)]),
				'security',
				$list[0][1],
				count($list) === 1
			);
		}

		return array_merge(
			$out,
			$may['errors'] ? $this->storyErrors($from) : [],
			$may['people'] ? $this->storyAsked($from) : []
		);
	}

	// The error log by the day, with the hours that stand in it.
	private function storyErrors($from) {
		$out = [];

		foreach (
			$this->db->query(
				"SELECT DATE(h.hour) AS d, SUM(h.n) AS n, SUM(IF(f.level = 'fatal', h.n, 0)) AS fatal, MIN(h.hour) AS a, MAX(h.hour) AS b FROM " .
					$this->t('webguard_watch_fault_hour') .
					' h INNER JOIN ' .
					$this->t('webguard_watch_fault') .
					" f ON (f.mark = h.mark) WHERE h.hour >= '" .
					$from .
					"' GROUP BY DATE(h.hour)"
			)->rows
			as $row
		) {
			$text =
				$this->say('home_l_errors', [(int) $row['n']]) .
				((int) $row['fatal'] ? ', ' . $this->say('home_l_fatal', [(int) $row['fatal']]) : '') .
				', ' .
				$this->say('home_l_hours', [substr($row['a'], 11, 5), substr($row['b'], 11, 3) . '59']);
			$out[] = self::event('watch', $row['b'], $text, 'errors', (int) $row['fatal'] > 0, false);
		}

		return $out;
	}

	// What administrators asked for, such as installing: one line a day. What it was is told in Monitor.
	private function storyAsked($from) {
		$out = $days = [];

		foreach (
			$this->db->query(
				'SELECT DATE(last_seen) AS d, kind, name, SUM(hits) AS n, COUNT(DISTINCT user_name) AS users, MIN(user_name) AS user, MAX(last_seen) AS t, MAX(event_id) AS id FROM ' .
					$this->t('webguard_watch_event') .
					" WHERE kind IN ('action', 'group_modules') AND last_seen >= '" .
					$from .
					"' GROUP BY DATE(last_seen), kind, name ORDER BY d DESC, n DESC LIMIT 1000"
			)->rows
			as $row
		) {
			$days[$row['d']][] = $row;
		}

		foreach (array_slice($days, 0, self::ROWS, true) as $day => $rows) {
			$users = [];
			$sum = 0;
			$t = '';
			$newest = null;

			foreach ($rows as $row) {
				if ($row['kind'] !== 'action') {
					continue;
				}

				$sum += (int) $row['n'];
				$users[(int) $row['users'] > 1 ? '*' : (string) $row['user']] = true;
				$t = max($t, $row['t']);
				$newest = $row;
			}

			if ($sum === 1) {
				$one = $this->one(
					'SELECT * FROM ' . $this->t('webguard_watch_event') . ' WHERE event_id = ' . (int) $newest['id']
				);
				$out[] = self::event(
					'watch',
					$t,
					rtrim(self::text(Webguard_Watch_Studio_Guard::describe($one), 220), '.'),
					'security'
				);
			} elseif ($sum) {
				$who =
					count($users) === 1 && !isset($users['*']) && key($users) !== ''
						? '"' . self::text(key($users), 40) . '"'
						: $this->say('home_l_admins');
				$out[] = self::event('watch', $t, $this->say('home_l_asked', [$sum, $who]), 'security', false, false);
			} else {
				$one = $this->one(
					'SELECT * FROM ' . $this->t('webguard_watch_event') . ' WHERE event_id = ' . (int) $rows[0]['id']
				);
				$out[] = self::event(
					'watch',
					$rows[0]['t'],
					rtrim(self::text(Webguard_Watch_Studio_Guard::describe($one), 220), '.'),
					'security',
					false,
					false
				);
			}
		}

		return $out;
	}

	private function storyMail($from) {
		$out = $days = [];

		foreach (
			$this->db->query(
				'SELECT c.campaign_id, c.name, c.started FROM ' .
					$this->t('webguard_mail_campaign') .
					" c WHERE c.started >= '" .
					$from .
					"' ORDER BY c.started DESC LIMIT 50"
			)->rows
			as $row
		) {
			$n = $this->n(
				'SELECT COUNT(*) AS n FROM ' .
					$this->t('webguard_mail_send') .
					' s WHERE s.campaign_id = ' .
					(int) $row['campaign_id'] .
					" AND s.status = 'sent' AND s.flow_id = 0 AND s.test = 0"
			);
			$out[] = self::event(
				'mail',
				$row['started'],
				$this->say('home_l_mail', [$n, self::text($row['name'], 80)]),
				'emails'
			);
		}

		foreach (
			$this->db->query(
				'SELECT `at` DIV 3600 AS h, COUNT(*) AS n FROM ' .
					$this->t('webguard_mail_send') .
					" WHERE test = 0 AND flow_id > 0 AND status = 'sent' AND `at` >= " .
					(int) strtotime($from) .
					' GROUP BY 1'
			)->rows
			as $row
		) {
			$day = date('Y-m-d', (int) $row['h'] * 3600 + 1800);
			$days[$day] = (isset($days[$day]) ? $days[$day] : 0) + (int) $row['n'];
		}

		foreach ($days as $day => $n) {
			$out[] = self::event(
				'mail',
				$day . ' 00:00:00',
				$this->say('home_l_flow', [$n]),
				'automatic',
				false,
				false
			);
		}

		return $out;
	}

	private function storySeo($from) {
		$out = [];

		foreach (
			$this->has('webguard_seo_change')
				? $this->db->query(
					'SELECT MAX(made) AS at, COUNT(*) AS n FROM ' .
						$this->t('webguard_seo_change') .
						" WHERE undone = 0 AND made >= '" .
						$from .
						"' GROUP BY batch ORDER BY MAX(change_id) DESC LIMIT " .
						self::ROWS
				)->rows
				: []
			as $row
		) {
			$out[] = self::event('seo', $row['at'], $this->say('home_l_seo', [(int) $row['n']]), 'texts');
		}

		if ($this->has('webguard_seo_run')) {
			$first = $this->n('SELECT COALESCE(MIN(run_id), 0) AS m FROM ' . $this->t('webguard_seo_run'));

			foreach (
				$this->db->query(
					'SELECT run_id, finished, fresh, gone FROM ' .
						$this->t('webguard_seo_run') .
						" WHERE finished >= '" .
						$from .
						"' ORDER BY run_id DESC LIMIT 60"
				)->rows
				as $row
			) {
				$out[] = self::event(
					'seo',
					$row['finished'],
					(int) $row['fresh'] || (int) $row['gone']
						? $this->say('home_l_seo_run', [
							number_format((int) $row['fresh']),
							number_format((int) $row['gone'])
						])
						: $this->say((int) $row['run_id'] === $first ? 'home_l_seo_first' : 'home_l_seo_same'),
					'findings'
				);
			}
		}

		return $out;
	}

	private function storyHealth($from) {
		$out = [];
		$first = max(
			$this->healthRules(),
			$this->n(
				'SELECT COALESCE(MIN(run_id), 0) AS m FROM ' .
					$this->t('webguard_health_run') .
					' WHERE finished IS NOT NULL'
			)
		);

		foreach (
			$this->db->query(
				'SELECT run_id, finished, fresh, gone FROM ' .
					$this->t('webguard_health_run') .
					" WHERE finished >= '" .
					$from .
					"' ORDER BY run_id DESC LIMIT 60"
			)->rows
			as $row
		) {
			$out[] = self::event(
				'health',
				$row['finished'],
				(int) $row['run_id'] > $first && ((int) $row['fresh'] || (int) $row['gone'])
					? $this->say('home_l_health', [
						number_format((int) $row['fresh']),
						number_format((int) $row['gone'])
					])
					: $this->say((int) $row['run_id'] <= $first ? 'home_l_health_first' : 'home_l_health_same'),
				'since'
			);
		}

		if ($this->has('webguard_health_change') && $this->may('catalog/product')) {
			foreach (
				$this->db->query(
					'SELECT MAX(made) AS at, COUNT(DISTINCT product_id) AS n FROM ' .
						$this->t('webguard_health_change') .
						" WHERE undone = 0 AND made >= '" .
						$from .
						"' GROUP BY batch ORDER BY MAX(change_id) DESC LIMIT 60"
				)->rows
				as $row
			) {
				$out[] = self::event('health', $row['at'], $this->say('home_l_health_fix', [(int) $row['n']]), 'fix');
			}
		}

		return $out;
	}

	private function storyReports($from) {
		$out = [];

		if ($this->has('webguard_report_sent')) {
			foreach (
				$this->db->query(
					'SELECT at, name, problem FROM ' .
						$this->t('webguard_report_sent') .
						" WHERE at >= '" .
						$from .
						"' ORDER BY sent_id DESC LIMIT 100"
				)->rows
				as $row
			) {
				$out[] = self::event(
					'reports',
					$row['at'],
					$this->say($row['problem'] === '' ? 'home_l_report' : 'home_l_report_failed', [
						self::text($row['name'], 80)
					]),
					'emails',
					$row['problem'] !== ''
				);
			}
		}

		if ($this->has('webguard_report_change') && $this->may('sale/order') && $this->may('catalog/product')) {
			foreach (
				$this->db->query(
					'SELECT at, n FROM ' .
						$this->t('webguard_report_change') .
						" WHERE at >= '" .
						$from .
						"' ORDER BY change_id DESC LIMIT 100"
				)->rows
				as $row
			) {
				$out[] = self::event('reports', $row['at'], $this->say('home_l_costs', [(int) $row['n']]), 'costs');
			}
		}

		return $out;
	}
}
