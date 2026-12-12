<?php
/**
 * Watch Studio: what all parts of it share. It counts the requests to the storefront, says what is out of the
 * ordinary, and writes the emails.
 * Of a visitor it keeps counts only: no address, no search words and no part of a link after the page name.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Watch_Studio {
	const VERSION = '1.1.0';
	const CODE = 'module_webguard_watch_studio';
	const ROUTE = 'extension/module/webguard_watch_studio';
	const SLOW = 2000;
	const CHECK_EVERY = 600;
	const MAIL_EVERY = 600;
	const TWICE = 240; // a thing counts when it was seen twice, at least so many seconds apart
	const OVER = 1800; // and it is over when it was not seen for so long
	const AGAIN = 86400; // coming back within this time it is the same problem

	private static $active = null;

	private $registry;
	private $orders = 0;
	private $disk = false;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public function table($name) {
		return '`' . DB_PREFIX . 'webguard_watch_' . $name . '`';
	}

	public function setting($key, $default = '') {
		$value = $this->config->get(self::CODE . '_' . $key);

		return $value === null ? $default : $value;
	}

	// A part is on unless the owner switched it off.
	public function part($key, $default = true) {
		$value = $this->config->get(self::CODE . '_' . $key);

		return $value === null ? $default : (bool) $value;
	}

	// One row at a time: the settings are never away, not even for a moment.
	public function put($key, $value) {
		$name = self::CODE . '_' . $key;
		$where = "store_id = 0 AND `code` = '" . self::CODE . "' AND `key` = '" . $this->db->escape($name) . "'";

		if (
			$this->db->query('SELECT setting_id FROM `' . DB_PREFIX . 'setting` WHERE ' . $where . ' LIMIT 1')->num_rows
		) {
			$this->db->query(
				'UPDATE `' . DB_PREFIX . "setting` SET `value` = '" . $this->db->escape($value) . "' WHERE " . $where
			);
		} else {
			$this->db->query(
				'INSERT INTO `' .
					DB_PREFIX .
					"setting` SET store_id = 0, `code` = '" .
					self::CODE .
					"', `key` = '" .
					$this->db->escape($name) .
					"', `value` = '" .
					$this->db->escape($value) .
					"', serialized = 0"
			);
		}

		$this->config->set($name, $value);
	}

	public function base() {
		return defined('HTTPS_CATALOG') ? HTTPS_CATALOG : HTTPS_SERVER;
	}

	public function store() {
		$name = preg_replace(
			'/[\x00-\x1F\x7F]/',
			' ',
			self::text(html_entity_decode((string) $this->config->get('config_name'), ENT_QUOTES, 'UTF-8'))
		);

		return trim($name) !== '' ? trim($name) : 'Your store';
	}

	// Text that can be shown and kept, also when it came as something else than UTF-8.
	public static function text($value) {
		$value = (string) $value;
		$value = mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');

		return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
	}

	// Does something that must never print a message into a page or the log of the store, whatever goes wrong in it.
	public static function quietly($do) {
		set_error_handler(function () {
			return true;
		});

		try {
			return $do();
		} finally {
			restore_error_handler();
		}
	}

	// ---- what it remembers ----

	public function state($name) {
		$row = $this->db->query(
			'SELECT value FROM ' . $this->table('state') . " WHERE name = '" . $this->db->escape($name) . "'"
		)->row;

		return $row ? $row['value'] : '';
	}

	public function data($name, $default = null) {
		$text = $this->state($name);
		$value = $text === '' ? null : json_decode($text, true);

		return $value === null ? $default : $value;
	}

	public function keep($name, $value) {
		$this->db->query(
			'REPLACE INTO ' .
				$this->table('state') .
				" SET name = '" .
				$this->db->escape($name) .
				"', value = '" .
				$this->db->escape(is_string($value) ? $value : json_encode($value)) .
				"'"
		);
	}

	// True for one request in this many seconds: the one whose update finds the old time still there.
	public function due($name, $seconds) {
		$this->db->query(
			'INSERT IGNORE INTO ' .
				$this->table('state') .
				" SET name = '" .
				$this->db->escape($name) .
				"', value = '0'"
		);
		$this->db->query(
			'UPDATE ' .
				$this->table('state') .
				" SET value = '" .
				time() .
				"' WHERE name = '" .
				$this->db->escape($name) .
				"' AND CAST(value AS UNSIGNED) <= " .
				(int) (time() - $seconds)
		);

		return $this->db->countAffected() === 1;
	}

	// The tools this one takes the place of, while they are switched on. Then it leaves that work to them.
	public function active($tool) {
		if (self::$active === null) {
			self::$active = [];

			foreach (
				$this->db->query(
					'SELECT `code` FROM `' .
						DB_PREFIX .
						"event` WHERE status = 1 AND (`code` LIKE 'webguard\\_log\\_studio\\_%' OR `code` LIKE 'webguard\\_store\\_guard\\_%')"
				)->rows
				as $row
			) {
				if ($row['code'] === 'webguard_log_studio_lost' || $row['code'] === 'webguard_log_studio_script') {
					self::$active['log'] = true;
				} elseif (
					$row['code'] === 'webguard_store_guard_admin' ||
					$row['code'] === 'webguard_store_guard_catalog' ||
					$row['code'] === 'webguard_store_guard_login'
				) {
					self::$active['guard'] = true;
				}
			}
		}

		return isset(self::$active[$tool]);
	}

	public function forgetActive() {
		self::$active = null;
	}

	// ---- who is asking ----

	// What the visitor's program says it is. Anyone can write anything there, so this is never proof.
	public static function who($agent) {
		$agent = (string) $agent;

		if (trim($agent) === '') {
			return ['tool', 'No name given'];
		}

		foreach (Webguard_Watch_Studio_Bots::known() as $kind => $names) {
			foreach ($names as $name) {
				if (stripos($agent, $name) !== false) {
					return [$kind, rtrim($name, '/')];
				}
			}
		}

		// The name a bot gives itself, when it looks like one.
		if (
			preg_match(
				'~(?<![A-Za-z0-9_-])([A-Za-z][A-Za-z0-9_-]{1,26}(?:bot|crawler|spider))(?![A-Za-z0-9_-])~i',
				substr($agent, 0, 400),
				$m
			)
		) {
			return ['bot', $m[1]];
		}

		if (preg_match('/bot|crawl|spider|slurp|monitor|scan/i', $agent)) {
			return ['bot', 'Other bot'];
		}

		return ['person', ''];
	}

	// What kind of page it was. Filter, sort, search and cart addresses are made anew each time, so they cost the most.
	public static function area($page, $get, $code) {
		if ($code === 404) {
			return 'lost';
		}

		$has = function ($key) use ($get) {
			return isset($get[$key]) && $get[$key] !== '';
		};

		if ($page === 'product/search') {
			return 'search';
		}

		if (
			$page === 'product/category' ||
			$page === 'product/special' ||
			strpos($page, 'product/manufacturer') === 0
		) {
			if ($has('filter')) {
				return 'filter';
			}

			return $has('sort') || $has('order') || $has('limit') ? 'sort' : 'category';
		}

		$map = [
			'common/home' => 'home',
			'product/product' => 'product',
			'common/cart' => 'cart',
			'checkout/' => 'cart',
			'account/' => 'account',
			'affiliate/' => 'account',
			'product/compare' => 'account',
			'information/' => 'info',
			'extension/feed' => 'feed',
			'api/' => 'api'
		];

		foreach ($map as $start => $area) {
			if (strpos($page, $start) === 0) {
				return $area;
			}
		}

		return 'other';
	}

	// ---- counting ----

	// Called once for a request of the storefront. The numbers are written after the answer is made.
	public function begin() {
		if (PHP_SAPI === 'cli' || !$this->setting('status') || !$this->part('count')) {
			return;
		}

		$start = isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true);
		$route =
			isset($this->request->get['route']) && is_string($this->request->get['route'])
				? $this->request->get['route']
				: '';
		// With search-friendly addresses OpenCart finds the page later, so it is read again at the end.
		$registry = $this->registry;
		$agent =
			isset($this->request->server['HTTP_USER_AGENT']) && is_string($this->request->server['HTTP_USER_AGENT'])
				? html_entity_decode($this->request->server['HTTP_USER_AGENT'], ENT_QUOTES, 'UTF-8')
				: '';

		register_shutdown_function(function () use ($start, $route, $agent, $registry) {
			$last = error_get_last();
			$fatal =
				$last && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
			$code = (int) http_response_code();

			// No message of a failed count may reach a page or the log of the store.
			set_error_handler(function () {
				return true;
			});

			try {
				$request = $registry->get('request');
				$page =
					isset($request->get['route']) && is_string($request->get['route'])
						? $request->get['route']
						: $route;
				$watch = new Webguard_Watch_Studio($registry);
				$watch->note(
					$page,
					$agent,
					(int) round((microtime(true) - $start) * 1000),
					$fatal ? 500 : ($code ? $code : 200),
					$request->get
				);
			} catch (\Throwable $problem) {
				// Counting must never get in the way of the store.
			}

			restore_error_handler();
		});
	}

	public function note($page, $agent, $ms, $code, $get = []) {
		[$kind, $name] = self::who($agent);
		$page = preg_match('~^[a-z0-9_]+(/[a-z0-9_]+){1,5}$~iD', $page)
			? strtolower(substr($page, 0, 64))
			: 'common/home';

		if ($code === 404) {
			$page = 'error/not_found';
		}

		$area = self::area($page, $get, $code);
		$ms = max(0, min(600000, $ms));
		$day = date('Y-m-d');
		$hour = date('Y-m-d H:00:00');
		$slow = $ms >= self::SLOW ? 1 : 0;
		$lost = $code === 404 ? 1 : 0;
		$broken = $code >= 500 ? 1 : 0;

		// Someone who gives a new name with every request cannot fill the table.
		if (
			$kind === 'bot' &&
			$name !== 'Other bot' &&
			!$this->db->query(
				'SELECT n FROM ' .
					$this->table('bot') .
					" WHERE day = '" .
					$day .
					"' AND name = '" .
					$this->db->escape($name) .
					"'"
			)->num_rows &&
			(int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('bot') . " WHERE day = '" . $day . "'")
				->row['n'] >= 150
		) {
			$name = 'Other bot';
		}

		// Neither can someone who invents pages while the store answers all of them alike, as in maintenance.
		if (
			$page !== 'common/home' &&
			!$this->db->query(
				'SELECT n FROM ' .
					$this->table('page') .
					" WHERE day = '" .
					$day .
					"' AND page = '" .
					$this->db->escape($page) .
					"'"
			)->num_rows &&
			(int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('page') . " WHERE day = '" . $day . "'")
				->row['n'] >= 300
		) {
			$page = 'other';
		}

		$this->db->query(
			'INSERT INTO ' .
				$this->table('hour') .
				" SET hour = '" .
				$hour .
				"', kind = '" .
				$kind .
				"', n = 1, ms = " .
				$ms .
				', slow = ' .
				$slow .
				', lost = ' .
				$lost .
				', broken = ' .
				$broken .
				' ON DUPLICATE KEY UPDATE n = n + 1, ms = ms + VALUES(ms), slow = slow + VALUES(slow), lost = lost + VALUES(lost), broken = broken + VALUES(broken)'
		);
		$this->db->query(
			'INSERT INTO ' .
				$this->table('page') .
				" SET day = '" .
				$day .
				"', page = '" .
				$this->db->escape($page) .
				"', n = 1, ms = " .
				$ms .
				', top = ' .
				$ms .
				', broken = ' .
				$broken .
				' ON DUPLICATE KEY UPDATE n = n + 1, ms = ms + VALUES(ms), top = GREATEST(top, VALUES(top)), broken = broken + VALUES(broken)'
		);
		$this->db->query(
			'INSERT INTO ' .
				$this->table('use') .
				" SET day = '" .
				$day .
				"', name = '" .
				$this->db->escape($name) .
				"', area = '" .
				$area .
				"', kind = '" .
				$kind .
				"', n = 1, ms = " .
				$ms .
				' ON DUPLICATE KEY UPDATE n = n + 1, ms = ms + VALUES(ms)'
		);

		if ($name !== '') {
			$this->db->query(
				'INSERT INTO ' .
					$this->table('bot') .
					" SET day = '" .
					$day .
					"', name = '" .
					$this->db->escape($name) .
					"', kind = '" .
					$kind .
					"', n = 1, ms = " .
					$ms .
					', lost = ' .
					$lost .
					' ON DUPLICATE KEY UPDATE n = n + 1, ms = ms + VALUES(ms), lost = lost + VALUES(lost)'
			);
		}
	}

	// ---- visitors ----

	public function visitors($days) {
		// 24 hours are the last 24, as on the first page. What is kept by the day begins with the day they began in.
		$start =
			$days === 1
				? date('Y-m-d H:00:00', time() - 23 * 3600)
				: date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
		$old =
			$days === 1
				? date('Y-m-d H:00:00', time() - 47 * 3600)
				: date('Y-m-d 00:00:00', strtotime('-' . ($days * 2 - 1) . ' days'));
		$from = substr($start, 0, 10);
		$tomorrow = date('Y-m-d 00:00:00', strtotime('+1 day'));
		$group = "IF(kind = 'tool', 'bot', kind)";
		$sum = function ($a, $b) use ($group) {
			$out = [];

			foreach (['person', 'search', 'ai', 'bot'] as $kind) {
				$out[$kind] = ['n' => 0, 'ms' => 0];
			}

			foreach (
				$this->db->query(
					'SELECT ' .
						$group .
						' AS g, SUM(n) AS n, SUM(ms) AS ms FROM ' .
						$this->table('hour') .
						" WHERE hour >= '" .
						$a .
						"' AND hour < '" .
						$b .
						"' GROUP BY g"
				)->rows
				as $row
			) {
				$out[$row['g']] = ['n' => (int) $row['n'], 'ms' => (int) $row['ms']];
			}

			return $out;
		};
		$points = [];
		$found = [];
		$step = $days === 1 ? 'hour' : 'DATE(hour)';

		foreach (
			$this->db->query(
				'SELECT ' .
					$step .
					' AS t, ' .
					$group .
					' AS g, SUM(n) AS n FROM ' .
					$this->table('hour') .
					" WHERE hour >= '" .
					$start .
					"' GROUP BY t, g"
			)->rows
			as $row
		) {
			$found[substr($row['t'], 0, $days === 1 ? 13 : 10)][$row['g']] = (int) $row['n'];
		}

		for ($i = 0; $i < ($days === 1 ? 24 : $days); $i++) {
			$t =
				$days === 1
					? date('Y-m-d H', strtotime($start) + $i * 3600)
					: date('Y-m-d', strtotime($from . ' +' . $i . ' days'));
			$point = ['t' => $days === 1 ? $t . ':00' : $t];

			foreach (['person', 'search', 'ai', 'bot'] as $kind) {
				$point[$kind] = isset($found[$t][$kind]) ? $found[$t][$kind] : 0;
			}

			$points[] = $point;
		}

		// The page kind that takes a bot most of the server's time.
		$top = [];
		$areas = [];

		foreach (
			$this->db->query(
				'SELECT name, area, SUM(n) AS n, SUM(ms) AS ms FROM ' .
					$this->table('use') .
					" WHERE day >= '" .
					$from .
					"' GROUP BY name, area ORDER BY ms DESC LIMIT 5000"
			)->rows
			as $row
		) {
			$who = $row['name'] === '' ? 'person' : 'bot';

			if (!isset($areas[$row['area']])) {
				$areas[$row['area']] = [
					'area' => $row['area'],
					'person' => 0,
					'personms' => 0,
					'bot' => 0,
					'botms' => 0
				];
			}

			$areas[$row['area']][$who] += (int) $row['n'];
			$areas[$row['area']][$who . 'ms'] += (int) $row['ms'];

			if ($row['name'] !== '' && (!isset($top[$row['name']]) || count($top[$row['name']]) < 14)) {
				$top[$row['name']][] = ['area' => $row['area'], 'n' => (int) $row['n'], 'ms' => (int) $row['ms']];
			}
		}

		// Since robots.txt was written: whether the ones that were asked to stay away still come.
		$robots = $this->data('robots', []);
		$since = [];

		if (!empty($robots['at']) && !empty($robots['after'])) {
			foreach (
				$this->db->query(
					'SELECT name, SUM(n) AS n FROM ' .
						$this->table('bot') .
						" WHERE day > '" .
						$this->db->escape(substr($robots['at'], 0, 10)) .
						"' GROUP BY name"
				)->rows
				as $row
			) {
				$since[$row['name']] = (int) $row['n'];
			}
		}

		$bots = [];

		foreach (
			$this->db->query(
				'SELECT name, MIN(kind) AS kind, SUM(n) AS n, SUM(ms) AS ms, SUM(lost) AS lost FROM ' .
					$this->table('bot') .
					" WHERE day >= '" .
					$from .
					"' GROUP BY name ORDER BY SUM(ms) DESC, name LIMIT 200"
			)->rows
			as $row
		) {
			$bots[] = [
				'name' => $row['name'],
				'kind' => $row['kind'] === 'tool' ? 'bot' : $row['kind'],
				'n' => (int) $row['n'],
				'ms' => (int) $row['ms'],
				'lost' => (int) $row['lost'],
				'since' => isset($since[$row['name']]) ? $since[$row['name']] : 0,
				'areas' => isset($top[$row['name']]) ? $top[$row['name']] : []
			];
		}

		usort($areas, function ($a, $b) {
			return $b['personms'] + $b['botms'] - $a['personms'] - $a['botms'];
		});

		return [
			'now' => $sum($start, $tomorrow),
			'was' => $sum($old, $start),
			'since' => $days === 1 ? $from : '',
			'points' => $points,
			'asked' => empty($robots['after']) ? '' : (string) $robots['at'],
			'bots' => $bots,
			'areas' => array_values($areas),
			'pages' => $this->db->query(
				'SELECT page, SUM(n) AS n, ROUND(SUM(ms) / SUM(n)) AS ms, MAX(top) AS top, SUM(broken) AS broken FROM ' .
					$this->table('page') .
					" WHERE day >= '" .
					$from .
					"' GROUP BY page ORDER BY SUM(ms) DESC LIMIT 100"
			)->rows
		];
	}

	// How much is kept: table, about how many rows, how large.
	public function sizes() {
		$out = [];

		foreach (
			$this->db->query(
				"SHOW TABLE STATUS LIKE '" .
					$this->db->escape(str_replace('_', '\\_', DB_PREFIX . 'webguard_watch_')) .
					"%'"
			)->rows
			as $row
		) {
			$out[substr($row['Name'], strlen(DB_PREFIX . 'webguard_watch_'))] = [
				(int) $row['Rows'],
				(int) $row['Data_length'] + (int) $row['Index_length']
			];
		}

		return $out;
	}

	// Under which words it is looked for, also by the names its tools had before.
	public static function words() {
		return [
			'Monitor',
			'WebGuard Monitor',
			'Watch',
			'Watch Studio',
			'Log Studio',
			'Store Guard',
			'Error Log Summary',
			'errors',
			'error log',
			'logs',
			'redirects',
			'404',
			'lost pages',
			'bots',
			'robots.txt',
			'visitors',
			'slow',
			'alerts',
			'security',
			'sign-ins',
			'files'
		];
	}

	// ---- what is out of the ordinary ----

	// Everything an email can be about, in the order of the page. Second: which of the two lists it stands in. Third: how it begins.
	public static function topics() {
		return [
			'broken' => ['store', 'now'],
			'orders' => ['store', 'now'],
			'disk' => ['store', 'now'],
			'slow' => ['store', 'digest'],
			'fatal' => ['store', 'digest'],
			'errors' => ['store', 'digest'],
			'lost' => ['store', 'digest'],
			'flood' => ['store', 'digest'],
			'session' => ['guard', 'now'],
			'signin' => ['guard', 'now'],
			'admins' => ['guard', 'now'],
			'picture' => ['guard', 'now'],
			'files' => ['guard', 'now'],
			'database' => ['guard', 'now'],
			'code' => ['guard', 'digest'],
			'requests' => ['guard', 'digest'],
			'settings' => ['guard', 'digest']
		];
	}

	// How bad each of them is: urgent, important or minor. The same word on the page and in the choice of emails.
	public static function grades() {
		return [
			'broken' => 'urgent',
			'orders' => 'urgent',
			'disk' => 'urgent',
			'slow' => 'important',
			'fatal' => 'important',
			'errors' => 'important',
			'lost' => 'important',
			'flood' => 'important',
			'session' => 'urgent',
			'signin' => 'urgent',
			'admins' => 'urgent',
			'picture' => 'urgent',
			'files' => 'urgent',
			'database' => 'urgent',
			'code' => 'minor',
			'requests' => 'important',
			'settings' => 'minor',
			'sign_settings' => 'urgent',
			'display' => 'important',
			'mail' => 'important',
			'unread' => 'important',
			'open' => 'minor',
			'nolog' => 'minor'
		];
	}

	public static function grade($id) {
		$grades = self::grades();
		$key = isset($grades[$id]) ? $id : preg_replace('/^sign_/', '', $id);

		return isset($grades[$key]) ? $grades[$key] : 'minor';
	}

	// What an email calls it.
	public static function label($topic) {
		$labels = [
			'broken' => 'pages that end in an error',
			'slow' => 'slow pages',
			'lost' => 'pages that are not there',
			'orders' => 'orders that do not come',
			'flood' => 'ten times the requests by bots',
			'disk' => 'little free space',
			'errors' => 'five times the errors',
			'fatal' => 'fatal and database errors'
		];

		return isset($labels[$topic]) ? $labels[$topic] : $topic;
	}

	public static function alerts() {
		return ['broken', 'slow', 'lost', 'orders', 'flood', 'disk', 'errors', 'fatal'];
	}

	// Which topic a sign belongs to. A watcher that was switched off has none: its email always goes out.
	public static function topic($kind) {
		$map = [
			'session_moved' => 'session',
			'new_address' => 'session',
			'proxy_seen' => 'session',
			'login_burst' => 'signin',
			'picture_program' => 'picture',
			'action' => 'code',
			'number_burst' => 'requests',
			'db_burst' => 'database',
			'guard_changed' => 'settings',
			'files_new' => 'files',
			'files_changed' => 'files',
			'files_gone' => 'files'
		];

		if (isset($map[$kind])) {
			return $map[$kind];
		}

		return strpos($kind, 'user_') === 0 || strpos($kind, 'group_') === 0 ? 'admins' : '';
	}

	public function modes() {
		$kept = json_decode((string) $this->setting('modes'), true);
		$out = [];

		foreach (self::topics() as $topic => $about) {
			$out[$topic] =
				isset($kept[$topic]) && in_array($kept[$topic], ['now', 'digest', 'page'], true)
					? $kept[$topic]
					: $about[1];
		}

		return $out;
	}

	// What is out of the ordinary right now. Each entry: id and the numbers that make the sentence.
	public function look() {
		$out = [];
		$now = date('Y-m-d H:00:00', time() - 3600);
		$r = array_map(
			'intval',
			$this->db->query(
				"SELECT COALESCE(SUM(n), 0) AS n, COALESCE(SUM(ms), 0) AS ms, COALESCE(SUM(lost), 0) AS lost, COALESCE(SUM(broken), 0) AS broken, COALESCE(SUM(IF(kind = 'person', 0, n)), 0) AS bots, COALESCE(SUM(IF(kind = 'person', broken, 0)), 0) AS hit, COALESCE(SUM(IF(kind = 'person', n, 0)), 0) AS people FROM " .
					$this->table('hour') .
					" WHERE hour >= '" .
					$now .
					"'"
			)->row
		);

		if ($r['broken'] >= 3) {
			$out[] = ['broken', [$r['broken'], $r['hit']]];
		}

		if ($r['n'] >= 20 && $r['ms'] / $r['n'] >= self::SLOW) {
			$out[] = ['slow', [round($r['ms'] / $r['n'] / 1000, 1), $r['people']]];
		}

		if ($r['lost'] >= 30 && $r['lost'] * 3 >= $r['n']) {
			$out[] = ['lost', [$r['lost'], $r['n']]];
		}

		// Bots: ten times the usual of two hours, over the last week.
		$week = (int) $this->db->query(
			'SELECT COALESCE(SUM(n), 0) AS n FROM ' .
				$this->table('hour') .
				" WHERE kind <> 'person' AND hour >= '" .
				date('Y-m-d H:00:00', time() - 8 * 86400) .
				"' AND hour < '" .
				date('Y-m-d H:00:00', time() - 86400) .
				"'"
		)->row['n'];

		// A comparison only where that week was watched.
		if ($this->week() && $r['bots'] >= 300 && $r['bots'] > ($week / 84) * 10) {
			$out[] = ['flood', [$r['bots'], (int) round($week / 84)]];
		}

		// Orders: the store is used to several a day, and then nothing for far longer than usual.
		$o = $this->db->query(
			'SELECT COUNT(*) AS n, MAX(date_added) AS last FROM `' .
				DB_PREFIX .
				"order` WHERE order_status_id > 0 AND date_added >= '" .
				date('Y-m-d H:i:s', time() - 28 * 86400) .
				"'"
		)->row;

		$this->orders = (int) $o['n'];

		if ((int) $o['n'] >= 56) {
			$usual = (28 * 24) / (int) $o['n'];
			$hours = (time() - strtotime($o['last'])) / 3600;

			if ($hours >= 24 && $hours >= $usual * 8) {
				$out[] = ['orders', [(int) $hours, round($usual, 1)]];
			}
		}

		$free = function_exists('disk_free_space') ? @disk_free_space(DIR_IMAGE) : false;
		$all = function_exists('disk_total_space') ? @disk_total_space(DIR_IMAGE) : false;

		$this->disk = $free !== false && $all;

		if ($free !== false && $all && $free / $all < 0.05) {
			$out[] = ['disk', [(int) round(($free / $all) * 100)]];
		}

		return $out;
	}

	private function week() {
		return (int) $this->setting('since') > 0 && (int) $this->setting('since') <= time() - 8 * 86400;
	}

	// The same for the error log.
	public function lookErrors() {
		$out = [];
		$now = date('Y-m-d H:00:00', time() - 3600);
		$fresh = (int) $this->db->query(
			'SELECT COALESCE(SUM(n), 0) AS n FROM ' . $this->table('fault_hour') . " WHERE hour >= '" . $now . "'"
		)->row['n'];
		$week = (int) $this->db->query(
			'SELECT COALESCE(SUM(n), 0) AS n FROM ' .
				$this->table('fault_hour') .
				" WHERE hour >= '" .
				date('Y-m-d H:00:00', time() - 8 * 86400) .
				"' AND hour < '" .
				date('Y-m-d H:00:00', time() - 86400) .
				"'"
		)->row['n'];

		if ($this->week() && $fresh >= 20 && $fresh > ($week / 84) * 5) {
			$out[] = ['errors', [$fresh, (int) round($week / 84)]];
		}

		$fatal = (int) $this->db->query(
			'SELECT COALESCE(SUM(h.n), 0) AS n FROM ' .
				$this->table('fault_hour') .
				' h INNER JOIN ' .
				$this->table('fault') .
				" f ON (f.mark = h.mark) WHERE h.hour >= '" .
				date('Y-m-d H:00:00', time() - 23 * 3600) .
				"' AND f.level = 'fatal'"
		)->row['n'];

		if ($fatal) {
			$out[] = ['fatal', [$fatal]];
		}

		return $out;
	}

	// The errors that stopped a page in the last 24 hours: when the first and the last happened, as the log says it, and
	// the newest of them. "exact" is the time of its first entry, when that lies in these hours.
	public function fatals() {
		$from = date('Y-m-d H:00:00', time() - 23 * 3600);
		$rows = $this->db->query(
			'SELECT f.first, f.last, LEFT(f.text, 400) AS text, f.file, MIN(h.hour) AS hour FROM ' .
				$this->table('fault_hour') .
				' h INNER JOIN ' .
				$this->table('fault') .
				" f ON (f.mark = h.mark) WHERE h.hour >= '" .
				$from .
				"' AND f.level = 'fatal' GROUP BY f.mark, f.first, f.last, f.text, f.file ORDER BY f.last DESC LIMIT 200"
		)->rows;

		if (!$rows) {
			return null;
		}

		$out = [
			'first' => '',
			'last' => $rows[0]['last'],
			'text' => self::firstLine($rows[0]['text'], $rows[0]['file']),
			'exact' => $rows[0]['first'] >= $from ? $rows[0]['first'] : ''
		];

		foreach ($rows as $row) {
			$first = $row['first'] >= $from ? $row['first'] : $row['hour'];
			$out['first'] = $out['first'] === '' ? $first : min($out['first'], $first);
		}

		return $out;
	}

	public static function firstLine($text, $file) {
		$line = preg_replace('/<br ?\/?>/i', ' ', (string) strtok((string) $text, "\n"));
		$line = preg_replace('/^PHP [A-Za-z ]+:\s+/', '', $line);
		$line = preg_replace('/ in \S.{0,300}? on line \d+\s*$/', '', $line);
		$line = mb_strlen($line, 'UTF-8') > 140 ? mb_substr($line, 0, 140, 'UTF-8') . '…' : $line;

		return $file !== '' && strpos($line, basename($file)) === false ? $line . ', ' . $file : $line;
	}

	// The hour in which pages that end in an error, or slow pages, began, when the hour before it was counted and well. Else ''.
	private function began($kind) {
		$bad = $kind === 'broken' ? 'SUM(broken) > 0' : 'SUM(n) >= 20 AND SUM(ms) >= SUM(n) * ' . self::SLOW;
		$begin = '';

		foreach (
			$this->db->query(
				'SELECT hour, SUM(n) AS n, (' .
					$bad .
					') AS bad FROM ' .
					$this->table('hour') .
					" WHERE hour >= '" .
					date('Y-m-d H:00:00', time() - 48 * 3600) .
					"' GROUP BY hour ORDER BY hour DESC"
			)->rows
			as $row
		) {
			if ((int) $row['bad']) {
				if ($begin !== '' && strtotime($begin) - strtotime($row['hour']) !== 3600) {
					return '';
				}

				$begin = $row['hour'];
			} elseif ($begin !== '') {
				return (int) $row['n'] > 0 && strtotime($begin) - strtotime($row['hour']) === 3600 ? $begin : '';
			}
		}

		return '';
	}

	public static function sentence($kind, $numbers) {
		$one = isset($numbers[0]) && (string) $numbers[0] === '1';
		$texts = [
			'broken' => $one
				? '%s page ended in an error in the last two hours.'
				: '%s pages ended in an error in the last two hours.',
			'slow' => 'Pages take %s seconds on average.',
			'lost' => '%s of %s requests asked for pages that are not there.',
			'orders' => 'No order for %s hours. In 28 days one came every %s hours on average.',
			'flood' => '%s requests by bots in the last two hours. In the week before, two hours had %s on average.',
			'disk' => '%s%% of the disk is free, as the server says.',
			'errors' => '%s errors in the last two hours. In the week before, two hours had %s on average.',
			'fatal' => $one
				? '%s fatal or database error in the log in the last 24 hours.'
				: '%s fatal or database errors in the log in the last 24 hours.'
		];

		$out = isset($texts[$kind]) ? @vsprintf($texts[$kind], array_pad(array_map('strval', $numbers), 3, '')) : $kind;

		if (isset($numbers[1]) && ($kind === 'broken' || $kind === 'slow')) {
			$out .=
				$kind === 'broken'
					? ' Of these by visitors: ' . $numbers[1] . '.'
					: ' Page views by visitors in that time: ' . $numbers[1] . '.';
		}

		return $out;
	}

	// Looks, and keeps what it saw: one line for one problem, from when it was seen the second time until it is over.
	public function check() {
		$old = date('Y-m-d', time() - 400 * 86400);
		$this->db->query('DELETE FROM ' . $this->table('hour') . " WHERE hour < '" . $old . " 00:00:00'");
		$this->db->query('DELETE FROM ' . $this->table('page') . " WHERE day < '" . $old . "'");
		$this->db->query('DELETE FROM ' . $this->table('bot') . " WHERE day < '" . $old . "'");
		$this->db->query('DELETE FROM ' . $this->table('use') . " WHERE day < '" . $old . "'");
		$this->db->query('DELETE FROM ' . $this->table('alert') . " WHERE seen < '" . $old . " 00:00:00'");
		$this->db->query(
			'DELETE FROM ' .
				$this->table('fault_hour') .
				" WHERE hour < '" .
				date('Y-m-d H:i:s', time() - 92 * 86400) .
				"'"
		);
		$this->db->query(
			'DELETE FROM ' . $this->table('fault') . " WHERE last < '" . date('Y-m-d H:i:s', time() - 400 * 86400) . "'"
		);
		$this->db->query(
			'DELETE FROM ' . $this->table('lost') . " WHERE last < '" . date('Y-m-d H:i:s', time() - 400 * 86400) . "'"
		);
		$this->db->query(
			'DELETE FROM ' .
				$this->table('browser') .
				" WHERE last < '" .
				date('Y-m-d H:i:s', time() - 180 * 86400) .
				"'"
		);
		$new = 0;

		// One look at a time. A look that died leaves its mark behind, so an old mark does not count.
		if (!$this->due('look_lock', 60)) {
			return 0;
		}

		$now = time();
		$time = date('Y-m-d H:i:s', $now);
		$once = $this->data('once', []);
		$keep = [];
		$found = [];

		foreach (array_merge($this->look(), $this->lookErrors()) as $one) {
			$found[$one[0]] = $one[1];
		}

		// An error happened when the log says so, not when it was read.
		$fatals = isset($found['fatal']) ? $this->fatals() : null;
		$open = [];

		foreach (
			$this->db->query('SELECT * FROM ' . $this->table('alert') . ' WHERE ended IS NULL ORDER BY alert_id')->rows
			as $row
		) {
			$open[$row['kind']] = $row;
		}

		foreach ($found as $kind => $numbers) {
			$text = $this->db->escape(json_encode($numbers));
			$last = $kind === 'fatal' && $fatals ? $fatals['last'] : $time;

			if (isset($open[$kind])) {
				$this->db->query(
					'UPDATE ' .
						$this->table('alert') .
						" SET last = '" .
						$this->db->escape($last) .
						"', hits = hits + 1, numbers = '" .
						$text .
						"' WHERE alert_id = " .
						(int) $open[$kind]['alert_id']
				);

				continue;
			}

			$first = isset($once[$kind]) && $now - (int) $once[$kind] <= 3 * 3600 ? (int) $once[$kind] : $now;

			if ($now - $first < self::TWICE) {
				$keep[$kind] = $first;

				continue;
			}

			// The same thing within a day is the same problem, and it is not written about again.
			$again = $this->db->query(
				'SELECT alert_id FROM ' .
					$this->table('alert') .
					" WHERE kind = '" .
					$this->db->escape($kind) .
					"' AND ended > '" .
					date('Y-m-d H:i:s', $now - self::AGAIN) .
					"' ORDER BY alert_id DESC LIMIT 1"
			)->row;

			if ($again) {
				$this->db->query(
					'UPDATE ' .
						$this->table('alert') .
						" SET ended = NULL, last = '" .
						$this->db->escape($last) .
						"', hits = hits + 1, back = back + 1, numbers = '" .
						$text .
						"' WHERE alert_id = " .
						(int) $again['alert_id']
				);
			} else {
				$this->db->query(
					'INSERT INTO ' .
						$this->table('alert') .
						" SET kind = '" .
						$this->db->escape($kind) .
						"', day = '" .
						date('Y-m-d') .
						"', numbers = '" .
						$text .
						"', seen = '" .
						($kind === 'fatal' && $fatals
							? $this->db->escape($fatals['first'])
							: date('Y-m-d H:i:s', $first)) .
						"', last = '" .
						$this->db->escape($last) .
						"', hits = 2, back = 0, mailed = 0, overmailed = 0"
				);
				$new++;
			}
		}

		foreach ($open as $kind => $row) {
			if (!isset($found[$kind]) && strtotime($row['last']) < $now - self::OVER) {
				$this->db->query(
					'UPDATE ' .
						$this->table('alert') .
						" SET ended = '" .
						$time .
						"' WHERE alert_id = " .
						(int) $row['alert_id']
				);
			}
		}

		$this->unmute($found);
		$this->keep('once', $keep ? $keep : new stdClass());
		$this->keep('checked', $time);
		$this->keep('look_lock', '0');

		return $new;
	}

	// ---- muting ----

	// Topic => until when (0 for always), and the number it may grow to (0 where that does not count).
	public function mutes() {
		$out = [];

		foreach ($this->data('mutes', []) as $topic => $mute) {
			if (isset($mute['until'], $mute['level']) && (!(int) $mute['until'] || (int) $mute['until'] > time())) {
				$out[(string) $topic] = [
					'until' => (int) $mute['until'],
					'level' => (float) $mute['level'],
					'number' => isset($mute['number']) ? (float) $mute['number'] : 0
				];
			}
		}

		return $out;
	}

	public static function mutable($topic) {
		return in_array($topic, array_merge(self::alerts(), ['open', 'display', 'nolog', 'proxy', 'mail']), true);
	}

	// $how: grow (until it is twice as much), week, always, or off.
	public function mute($topic, $how, $number) {
		$mutes = $this->mutes();
		unset($mutes[$topic]);

		if ($how !== 'off') {
			$mutes[$topic] = [
				'until' => $how === 'week' ? time() + 7 * 86400 : 0,
				'level' => $how === 'grow' ? max(1, (float) $number) : 0,
				'number' => (float) $number
			];
		}

		$this->keep('mutes', $mutes ? $mutes : new stdClass());
	}

	// What was muted until it grows, and has.
	private function unmute($found) {
		$mutes = $this->mutes();
		$changed = false;

		foreach ($mutes as $topic => $mute) {
			if (
				$mute['level'] > 0 &&
				isset($found[$topic][0]) &&
				self::grown($topic, (float) $found[$topic][0], $mute['level'])
			) {
				unset($mutes[$topic]);
				$changed = true;
				$this->db->query(
					'UPDATE ' .
						$this->table('alert') .
						" SET mailed = 0 WHERE kind = '" .
						$this->db->escape($topic) .
						"' AND ended IS NULL"
				);
			}
		}

		if ($changed) {
			$this->keep('mutes', $mutes ? $mutes : new stdClass());
		}
	}

	// Less free space is more trouble, everything else grows upwards.
	public static function grown($topic, $number, $level) {
		return $topic === 'disk' ? $number <= $level / 2 : $number >= $level * 2;
	}

	// Planned work: no emails about the store and its files until then.
	public function quiet() {
		$until = (int) $this->state('quiet');

		return $until > time() ? $until : 0;
	}

	// What an address in an email is signed with, so that it can mute this and nothing else.
	public function sign($topic, $day) {
		return substr(hash_hmac('sha256', 'mute|' . $topic . '|' . $day, (string) $this->setting('cron')), 0, 32);
	}

	private function muteAddress($topic) {
		$day = date('Ymd', time() + 30 * 86400);

		return $this->base() .
			'index.php?route=' .
			self::ROUTE .
			'/mute&topic=' .
			$topic .
			'&day=' .
			$day .
			'&sign=' .
			$this->sign($topic, $day);
	}

	// The work that does not have to wait for anybody: called after a page was made, and by the hosting account.
	public function work($seconds) {
		$errors = new Webguard_Watch_Studio_Errors($this->registry);

		if ($this->due('collect_at', 60)) {
			$errors->collect($seconds);
		}

		if ($this->due('check_at', self::CHECK_EVERY)) {
			$this->check();
		}

		$this->digest();
	}

	// ---- emails ----

	public function to() {
		$to = trim((string) $this->setting('email'));

		return $to !== '' ? $to : trim((string) $this->config->get('config_email'));
	}

	public function cap() {
		return max(1, min(20, (int) $this->setting('cap', 5)));
	}

	public function sentToday() {
		$sent = $this->data('mails', []);

		return isset($sent['day'], $sent['n']) && $sent['day'] === date('Y-m-d') ? (int) $sent['n'] : 0;
	}

	// Counted before it is sent: the limit of a day holds also when sending fails or is cut off.
	private function count() {
		$this->keep('mails', ['day' => date('Y-m-d'), 'n' => $this->sentToday() + 1]);
	}

	private function noteSent($problem) {
		$mail = $this->data('mail', []);

		if ($problem === '') {
			$this->keep('mail', ['at' => time(), 'error' => '', 'failures' => 0]);
		} else {
			$this->keep('mail', [
				'at' => isset($mail['at']) ? (int) $mail['at'] : 0,
				'error' => $problem,
				'failures' => (isset($mail['failures']) ? (int) $mail['failures'] : 0) + 1,
				'failed_at' => time()
			]);
		}

		// Read by version 0.1.
		$this->keep('problem', $problem);
	}

	// How long the same kind of sign is one problem, in seconds. Files are not held: another file is another problem. It is written about again when it is five times as much.
	private static $hold = ['login_burst' => 86400, 'number_burst' => 86400, 'db_burst' => 86400];

	// Writes about what may be written about at once. One email for one problem, at most one in ten minutes, and no more
	// than the owner allows in a day. Everything is marked as told before the email leaves, so that nothing that goes
	// wrong afterwards can send it twice.
	public function tell() {
		$now = time();

		if ($now < (int) $this->state('mail_wait') || $this->sentToday() >= $this->cap()) {
			return false;
		}

		$modes = $this->modes();
		$mutes = $this->mutes();
		$quiet = $this->quiet();
		$held = $this->data('held', []);
		$lines = [];
		$ids = [];
		$past = [];
		$over = [];
		$alerts = [];
		$stop = [];

		// The last email of a day is kept for what only someone inside can cause. So nobody can use the emails up from outside before that.
		$urgent = $this->cap() > 1 && $this->sentToday() >= $this->cap() - 1;
		$not = ["'proxy_seen'"];

		// What does not write at once must not stand in the way of what does.
		foreach (Webguard_Watch_Studio_Guard::groups() as $kinds) {
			foreach ($kinds as $kind) {
				$topic = self::topic($kind);

				if (
					$topic !== '' &&
					($modes[$topic] !== 'now' || ($urgent && !in_array($topic, self::$urgent, true)))
				) {
					$not[] = "'" . $kind . "'";
				}
			}
		}

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->table('event') .
					' WHERE alert = 1 AND told = 0 AND seen = 0 AND kind NOT IN (' .
					implode(',', $not) .
					") AND last_seen > '" .
					date('Y-m-d H:i:s', $now - 3 * 86400) .
					"' ORDER BY event_id LIMIT 200"
			)->rows
			as $row
		) {
			$topic = self::topic($row['kind']);
			$kind = $row['kind'];

			if (count($ids) >= 40 || ($topic !== '' && $modes[$topic] !== 'now')) {
				continue;
			}

			$detail = json_decode($row['detail'], true);
			// Until it is chosen how visitors reach the store, other addresses write once a day.
			$unsure = !empty($detail['unsure']);
			$known = $unsure && isset($held[$kind]['at']) && (int) $held[$kind]['at'] > $now - 86400;
			$known =
				$known ||
				(isset(self::$hold[$kind], $held[$kind]['at']) &&
					(int) $held[$kind]['at'] > $now - self::$hold[$kind] &&
					(int) $row['hits'] < 5 * max(1, (int) $held[$kind]['hits']));

			if ($known || ($quiet && in_array($topic, ['files', 'code', 'settings', 'database'], true))) {
				$past[] = (int) $row['event_id'];

				continue;
			}

			if ($unsure || isset(self::$hold[$kind])) {
				$held[$kind] = ['at' => $now, 'hits' => (int) $row['hits']];
			}

			$ids[] = (int) $row['event_id'];
			$lines[] = substr($row['last_seen'], 0, 16) . '  ' . Webguard_Watch_Studio_Guard::describe($row);
		}

		if (!$quiet && !$urgent) {
			foreach (
				$this->db->query(
					'SELECT * FROM ' .
						$this->table('alert') .
						" WHERE (ended IS NULL AND mailed = 0) OR (ended > '" .
						date('Y-m-d H:i:s', $now - 86400) .
						"' AND mailed = 1 AND overmailed = 0) ORDER BY alert_id LIMIT 20"
				)->rows
				as $row
			) {
				if (!isset($modes[$row['kind']]) || $modes[$row['kind']] !== 'now' || isset($mutes[$row['kind']])) {
					continue;
				}

				$about = self::sentence($row['kind'], (array) json_decode($row['numbers'], true));

				if ($row['ended'] === null) {
					$fatals = $row['kind'] === 'fatal' ? $this->fatals() : null;
					$about .= $fatals ? ' The newest: ' . $fatals['text'] : '';
					$alerts[] = (int) $row['alert_id'];
					$lines[] =
						($row['kind'] === 'fatal' ? 'First ' : 'Noticed ') .
						substr($row['seen'], 0, 16) .
						'  ' .
						$about;
					$stop[$row['kind']] = $this->muteAddress($row['kind']);
				} else {
					$over[] = (int) $row['alert_id'];
					$lines[] =
						'Not noticed any more. Last ' .
						substr($row['last'], 0, 16) .
						', first ' .
						substr($row['seen'], 0, 16) .
						'. ' .
						$about;
				}
			}
		}

		if ($past) {
			$this->db->query(
				'UPDATE ' . $this->table('event') . ' SET told = 2 WHERE event_id IN (' . implode(',', $past) . ')'
			);
		}

		if (!$lines) {
			return false;
		}

		// One request writes the email: the one whose update moves the waiting time on.
		$this->db->query('INSERT IGNORE INTO ' . $this->table('state') . " SET name = 'mail_wait', value = '0'");
		$this->db->query(
			'UPDATE ' .
				$this->table('state') .
				" SET value = '" .
				($now + self::MAIL_EVERY) .
				"' WHERE name = 'mail_wait' AND CAST(value AS UNSIGNED) <= " .
				$now
		);

		if ($this->db->countAffected() !== 1) {
			return false;
		}

		$this->count();
		$this->keep('held', $held ? $held : new stdClass());
		$this->told($ids, $alerts, $over, 1);
		$count = count($lines);
		$only =
			$count === 1
				? ($over
					? 'no longer noticed'
					: 'something needs you')
				: ($over && count($over) === $count
					? $count . ' things are no longer noticed'
					: $count . ' things');
		$text = array_merge([$this->store() . ', ' . $this->base(), ''], $lines, [
			'',
			'Monitor did nothing about it. The list is in your admin under WebGuard, Monitor.'
		]);

		foreach ($stop as $kind => $address) {
			$text[] = 'No emails about ' . self::label($kind) . ' for 7 days: ' . $address;
		}

		$text[] = 'What may write to you is chosen under Monitor, Settings.';

		if ($this->sentToday() >= $this->cap()) {
			$text[] =
				'This is the last email today, because ' .
				$this->cap() .
				' a day are allowed. Everything else is on the page.';
		} elseif ($this->cap() > 1 && $this->sentToday() >= $this->cap() - 1) {
			$text[] =
				'One more email may come today, and it is kept for sign-ins, administrators and files. Everything else is on the page.';
		}

		$problem = $this->send($this->store() . ': ' . $only, $text);
		$mail = $this->data('mail', []);
		$this->noteSent($problem);

		if ($problem !== '') {
			// It did not go out, so it is tried again, later each time. The limit of the day counts these too.
			$this->told($ids, $alerts, $over, 0);
			$this->keep(
				'mail_wait',
				(string) (time() +
					((isset($mail['failures']) ? (int) $mail['failures'] : 0) >= 2 ? 21600 : self::MAIL_EVERY))
			);

			return false;
		}

		$this->keep('mail_wait', (string) (time() + self::MAIL_EVERY));

		return true;
	}

	private function told($ids, $alerts, $over, $value) {
		if ($ids) {
			$this->db->query(
				'UPDATE ' .
					$this->table('event') .
					' SET told = ' .
					(int) $value .
					' WHERE event_id IN (' .
					implode(',', $ids) .
					')'
			);
		}

		if ($alerts) {
			$this->db->query(
				'UPDATE ' .
					$this->table('alert') .
					' SET mailed = ' .
					(int) $value .
					' WHERE alert_id IN (' .
					implode(',', $alerts) .
					')'
			);
		}

		if ($over) {
			$this->db->query(
				'UPDATE ' .
					$this->table('alert') .
					' SET overmailed = ' .
					(int) $value .
					' WHERE alert_id IN (' .
					implode(',', $over) .
					')'
			);
		}
	}

	private static $urgent = ['session', 'admins', 'picture', 'files'];

	// When the digest was last due, seen from now.
	public function digestTime($now) {
		$hour = max(0, min(23, (int) $this->setting('hour', 7)));
		$time = strtotime(date('Y-m-d', $now) . ' ' . sprintf('%02d', $hour) . ':00:00');

		if ($time > $now) {
			$time = strtotime('-1 day', $time);
		}

		if ($this->setting('digest') === 'weekly') {
			$day = max(1, min(7, (int) $this->setting('weekday', 1)));

			while ((int) date('N', $time) !== $day) {
				$time = strtotime('-1 day', $time);
			}
		}

		return $time;
	}

	public function digest() {
		$how = (string) $this->setting('digest');

		if ($how !== 'daily' && $how !== 'weekly') {
			return false;
		}

		$time = $this->digestTime(time());
		$last = (int) $this->state('digest');

		if ($last >= $time || time() < (int) $this->state('digest_wait')) {
			return false;
		}

		// One request sends it.
		$this->db->query('INSERT IGNORE INTO ' . $this->table('state') . " SET name = 'digest', value = '0'");
		$this->db->query(
			'UPDATE ' .
				$this->table('state') .
				" SET value = '" .
				$time .
				"' WHERE name = 'digest' AND CAST(value AS UNSIGNED) = " .
				$last
		);

		if ($this->db->countAffected() !== 1) {
			return false;
		}

		// Three tries for one digest, and then it waits for the next.
		$tries = $this->data('digest_tries', []);
		$tried = isset($tries['for'], $tries['n']) && (int) $tries['for'] === $time ? (int) $tries['n'] : 0;
		$this->keep('digest_tries', ['for' => $time, 'n' => $tried + 1]);
		$problem = $this->send(
			$this->store() . ': ' . ($how === 'daily' ? 'the last day' : 'the last week'),
			$this->digestLines($how === 'daily' ? 1 : 7)
		);
		$this->noteSent($problem);

		if ($problem !== '') {
			$this->keep('digest', (string) ($tried < 2 ? $last : $time));
			$this->keep('digest_wait', (string) (time() + 3600));

			return false;
		}

		return true;
	}

	public function digestLines($days) {
		$from = date('Y-m-d H:i:s', time() - $days * 86400);
		$modes = $this->modes();
		$r = array_map(
			'intval',
			$this->db->query(
				"SELECT COALESCE(SUM(n), 0) AS n, COALESCE(SUM(IF(kind = 'person', n, 0)), 0) AS people, COALESCE(SUM(ms), 0) AS ms, COALESCE(SUM(lost), 0) AS lost, COALESCE(SUM(broken), 0) AS broken FROM " .
					$this->table('hour') .
					" WHERE hour >= '" .
					$from .
					"'"
			)->row
		);
		$e = $this->db->query(
			"SELECT COALESCE(SUM(h.n), 0) AS n, COALESCE(SUM(IF(f.level = 'fatal', h.n, 0)), 0) AS fatal, COALESCE(COUNT(DISTINCT IF(f.first >= '" .
				$from .
				"', f.mark, NULL)), 0) AS fresh FROM " .
				$this->table('fault_hour') .
				' h INNER JOIN ' .
				$this->table('fault') .
				" f ON (f.mark = h.mark) WHERE h.hour >= '" .
				$from .
				"'"
		)->row;
		$lines = [$this->store() . ', ' . $this->base(), '', $days === 1 ? 'The last 24 hours' : 'The last 7 days', ''];
		$lines[] =
			'Requests: ' .
			number_format($r['n']) .
			', with a bot name ' .
			number_format($r['n'] - $r['people']) .
			', without ' .
			number_format($r['people']) .
			'. The name is what the visitor says of itself.';
		$lines[] =
			'Average time of a page: ' .
			($r['n'] ? number_format($r['ms'] / $r['n'] / 1000, 2) . ' seconds' : 'nothing counted');
		$lines[] = 'Pages that ended in an error: ' . number_format($r['broken']);
		$lines[] =
			'Errors in the log: ' .
			number_format($e['n']) .
			', fatal or database ' .
			number_format($e['fatal']) .
			', new kinds ' .
			number_format($e['fresh']);
		$lines[] = 'Requests for pages that are not there: ' . number_format($r['lost']);

		foreach (
			$this->db->query(
				'SELECT l.path, l.n FROM ' .
					$this->table('lost') .
					' l LEFT JOIN ' .
					$this->table('redirect') .
					" d ON (d.path = l.path) WHERE d.redirect_id IS NULL AND l.last >= '" .
					$from .
					"' ORDER BY l.n DESC LIMIT 5"
			)->rows
			as $row
		) {
			// Strangers choose these words, so nothing that a mail program makes a link of.
			if (
				preg_match('~www\.|https?:|\.(com|net|org|info|biz|ru|cn|top|xyz|shop|site|online)\b~i', $row['path'])
			) {
				continue;
			}

			$lines[] =
				'  ' .
				(mb_strlen($row['path'], 'UTF-8') > 80 ? mb_substr($row['path'], 0, 80, 'UTF-8') . '…' : $row['path']) .
				', ' .
				number_format($row['n']) .
				' in all';
		}

		$list = [];

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->table('alert') .
					" WHERE seen >= '" .
					$from .
					"' ORDER BY alert_id DESC LIMIT 60"
			)->rows
			as $row
		) {
			if (isset($modes[$row['kind']]) && $modes[$row['kind']] !== 'page') {
				$list[] =
					substr($row['seen'], 0, 16) .
					'  ' .
					self::sentence($row['kind'], (array) json_decode($row['numbers'], true)) .
					($row['ended'] !== null
						? ' Not noticed any more, last ' . substr($row['last'], 0, 16) . '.'
						: ' Still noticed.');
			}
		}

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->table('event') .
					" WHERE alert = 1 AND last_seen >= '" .
					$from .
					"' ORDER BY kind IN ('number_burst', 'login_burst', 'db_burst', 'action'), last_seen DESC LIMIT 60"
			)->rows
			as $row
		) {
			$topic = self::topic($row['kind']);

			if ($topic === '' || $modes[$topic] !== 'page') {
				$list[] = substr($row['last_seen'], 0, 16) . '  ' . Webguard_Watch_Studio_Guard::describe($row);
			}
		}

		rsort($list);
		$lines[] = '';
		$lines[] = $list ? 'What was noticed' : 'Nothing met a rule that writes to you.';
		$lines = array_merge($lines, $list ? [''] : [], array_slice($list, 0, 60));
		$lines[] = '';
		$lines[] = 'The lists are in your admin under WebGuard, Monitor.';

		return $lines;
	}

	// What stands in the way of sending before anything is tried, or ''.
	private function unsendable($to, $from, $engine) {
		if (strlen($to) > 96 || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
			return 'There is no valid address to write to.';
		}

		if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
			return 'The store has no valid address to send from.';
		}

		if (in_array($engine, ['', 'mail'], true) && !function_exists('mail')) {
			return 'PHP on this server cannot send email. Choose SMTP on the Mail tab of the store settings.';
		}

		return '';
	}

	// Sends one email. Returns '' when it went out, or what stood in the way.
	public function send($subject, $lines) {
		$to = $this->to();
		$from = trim((string) $this->config->get('config_email'));
		$engine = (string) $this->config->get('config_mail_engine');

		if (($first = $this->unsendable($to, $from, $engine)) !== '') {
			return $first;
		}

		$complaints = [];
		$failed = '';

		// PHP's own complaints while sending are the only sign that the server's mail program refused.
		set_error_handler(function ($level, $message) use (&$complaints) {
			if ($level === E_WARNING || $level === E_USER_WARNING || $level === E_USER_ERROR) {
				$complaints[] = $message;
			}

			return true;
		});

		try {
			$mail = new Mail($engine !== '' ? $engine : 'mail');
			$mail->parameter = $this->config->get('config_mail_parameter');
			$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
			$mail->smtp_username = $this->config->get('config_mail_smtp_username');
			$mail->smtp_password = html_entity_decode(
				(string) $this->config->get('config_mail_smtp_password'),
				ENT_QUOTES,
				'UTF-8'
			);
			$mail->smtp_port = $this->config->get('config_mail_smtp_port');
			$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');
			$mail->setTo($to);
			$mail->setFrom($from);
			$mail->setSender($this->store());
			$mail->setSubject($subject);
			$mail->setText(implode("\n", $lines) . "\n");
			$mail->send();
		} catch (\Throwable $problem) {
			$failed = $problem->getMessage() !== '' ? $problem->getMessage() : 'The email could not be sent.';
		}

		restore_error_handler();

		if ($failed === '' && $complaints) {
			$failed = $complaints[0];
		}

		return $failed === ''
			? ''
			: mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags(self::text($failed)))), 0, 200, 'UTF-8');
	}

	// ---- now ----

	// Is the store fine? $may says which of the owner's data this user may see.
	public function now($may) {
		$items = [];
		$muted = [];
		$mutes = $this->mutes();
		$begun = [];

		foreach (
			$this->db->query('SELECT kind, seen, back FROM ' . $this->table('alert') . ' WHERE ended IS NULL')->rows
			as $row
		) {
			$begun[$row['kind']] = $row;
		}

		$guard = new Webguard_Watch_Studio_Guard($this->registry);
		$pages = new Webguard_Watch_Studio_Pages($this->registry);
		$add = function ($id, $level, $numbers, $tab, $filter = '', $what = '', $when = '') use (
			&$items,
			&$muted,
			$mutes,
			$begun,
			$may,
			$guard
		) {
			$item = [
				'id' => $id,
				'level' => $level,
				'grade' => $level === 'could' ? '' : self::grade($id),
				'numbers' => $numbers,
				'tab' => $tab,
				'filter' => $filter,
				'what' => $what,
				'when' => $when,
				'since' => isset($begun[$id]) && $id !== 'fatal' ? $begun[$id]['seen'] : '',
				'back' => isset($begun[$id]) && (int) $begun[$id]['back'] > 0,
				'mute' => self::mutable($id),
				'before' => ''
			];

			if (
				isset($mutes[$id]) &&
				!(
					$mutes[$id]['level'] > 0 &&
					isset($numbers[0]) &&
					self::grown($id, (float) $numbers[0], $mutes[$id]['level'])
				)
			) {
				$muted[] = [
					'id' => $id,
					'until' => $mutes[$id]['until'] ? date('Y-m-d H:i:s', $mutes[$id]['until']) : '',
					'grow' => $mutes[$id]['level'] > 0,
					'now' => true
				];

				return;
			}

			// What was changed just before it began, where the time it began is known. That is a time, not a cause.
			if ($may['people'] && $this->part('could') && ($id === 'fatal' || $id === 'broken' || $id === 'slow')) {
				$began = $id === 'fatal' ? $when : $this->began($id);
				$item['before'] = $began !== '' ? $guard->changedBefore($began) : '';
			}

			$items[] = $item;
		};
		$go = [
			'broken' => ['errors', 'fatal'],
			'slow' => ['visitors', 'pages'],
			'lost' => ['lost', ''],
			'orders' => ['orders', ''],
			'flood' => ['visitors', 'bot'],
			'disk' => ['errors', 'files'],
			'errors' => ['errors', ''],
			'fatal' => ['errors', 'fatal']
		];

		foreach (array_merge($this->look(), $may['errors'] ? $this->lookErrors() : []) as $found) {
			if ($found[0] === 'orders' && !$may['orders']) {
				continue;
			}

			$what = '';
			$when = '';

			// Which one it is, not only how many.
			if ($found[0] === 'fatal' && ($fatals = $this->fatals())) {
				$found[1][] = $fatals['first'];
				$found[1][] = $fatals['last'];
				$what = $fatals['text'];
				$when = $fatals['exact'];
			} elseif ($found[0] === 'broken') {
				$row = $this->db->query(
					'SELECT page FROM ' .
						$this->table('page') .
						" WHERE day = '" .
						date('Y-m-d') .
						"' AND broken > 0 ORDER BY broken DESC LIMIT 1"
				)->row;
				$what = $row ? 'page:' . $row['page'] : '';
			} elseif ($found[0] === 'lost') {
				$what = 'path:' . $pages->most(1);
			}

			$add($found[0], 'bad', $found[1], $go[$found[0]][0], $go[$found[0]][1], $what, $when);
		}

		$signs = $may['people'] ? $guard->open() : [];
		$newest = $signs ? $guard->newest() : [];

		foreach ($signs as $topic => $n) {
			$add(
				'sign_' . $topic,
				'bad',
				[$n],
				'security',
				$topic,
				isset($newest[$topic]) ? $newest[$topic][0] : '',
				isset($newest[$topic]) ? $newest[$topic][1] : ''
			);

			if ($topic === 'files' && $items && end($items)['id'] === 'sign_files') {
				$items[count($items) - 1]['files'] = $guard->openFiles();
			}
		}

		$day = date('Y-m-d H:00:00', time() - 23 * 3600);
		$r = array_map(
			'intval',
			$this->db->query(
				"SELECT COALESCE(SUM(n), 0) AS n, COALESCE(SUM(IF(kind = 'person', n, 0)), 0) AS people, COALESCE(SUM(lost), 0) AS lost, COALESCE(SUM(broken), 0) AS broken, COALESCE(SUM(ms), 0) AS ms FROM " .
					$this->table('hour') .
					" WHERE hour >= '" .
					$day .
					"'"
			)->row
		);
		$e = $this->db->query(
			"SELECT COALESCE(SUM(h.n), 0) AS n, COALESCE(SUM(IF(f.level = 'fatal', h.n, 0)), 0) AS fatal FROM " .
				$this->table('fault_hour') .
				' h INNER JOIN ' .
				$this->table('fault') .
				" f ON (f.mark = h.mark) WHERE h.hour >= '" .
				$day .
				"'"
		)->row;
		$open = $pages->open(7, true);
		$gone = $pages->open(1);

		if ($open[0]) {
			$add('open', 'warn', $open, 'lost', 'often', 'path:' . $pages->most(7));
		}

		if ($may['errors'] && $this->config->get('config_error_display')) {
			$add('display', 'warn', [], 'setting');
		}

		if ($may['errors'] && !$this->config->get('config_error_log')) {
			$add('nolog', 'warn', [], 'setting');
		}

		$path = DIR_LOGS . (new Webguard_Watch_Studio_Errors($this->registry))->main();

		if ($may['errors'] && is_file($path) && !is_readable($path)) {
			$add('unread', 'warn', [], 'errors', 'files');
		}

		$mail = $this->data('mail', []);

		if (!empty($mail['error'])) {
			$add('mail', 'warn', [$mail['error']], 'settings', 'mails');
		}

		// A guess, so it stands apart and counts nowhere.
		if ($may['people'] && $this->part('could') && $guard->unsure()) {
			$proxy = $this->data('proxy', []);
			$add(
				'proxy',
				'could',
				[
					Webguard_Watch_Studio_Guard::headerName(isset($proxy['source']) ? (string) $proxy['source'] : ''),
					isset($proxy['at']) ? date('Y-m-d H:i:s', (int) $proxy['at']) : ''
				],
				'settings',
				'address'
			);
		}

		// First what only someone inside can cause, then the store, then what comes from outside, then what could be better.
		$order = [
			'sign_picture' => 0,
			'sign_admins' => 1,
			'sign_session' => 2,
			'sign_settings' => 3,
			'sign_files' => 4,
			'orders' => 5,
			'broken' => 6,
			'fatal' => 7,
			'disk' => 8,
			'slow' => 9,
			'errors' => 10,
			'lost' => 11,
			'flood' => 12,
			'sign_code' => 13,
			'sign_database' => 14,
			'sign_signin' => 15,
			'sign_requests' => 16
		];

		foreach ($items as $i => $item) {
			$items[$i]['rank'] =
				($item['level'] === 'bad' ? 0 : ($item['level'] === 'could' ? 2000 : 1000)) +
				(isset($order[$item['id']]) ? $order[$item['id']] : 100 + $i);
		}

		usort($items, function ($a, $b) {
			return $a['rank'] - $b['rank'];
		});

		// Everything muted, also what is fine at the moment.
		foreach ($mutes as $topic => $mute) {
			if (
				!in_array($topic, array_column($muted, 'id'), true) &&
				!in_array($topic, array_column($items, 'id'), true)
			) {
				$muted[] = [
					'id' => $topic,
					'until' => $mute['until'] ? date('Y-m-d H:i:s', $mute['until']) : '',
					'grow' => $mute['level'] > 0,
					'now' => false
				];
			}
		}

		$ended = $this->db->query('SELECT MAX(last) AS t FROM ' . $this->table('alert'))->row['t'];
		$well = max(
			(string) $ended,
			(int) $this->setting('since') ? date('Y-m-d H:i:s', (int) $this->setting('since')) : ''
		);
		$walk = $this->data('walk', []);
		$watched = (int) $this->setting('since') ? time() - (int) $this->setting('since') : 0;

		return [
			'on' => (bool) $this->setting('status'),
			'checks' => $this->checks($may, $r['n'], $guard, $walk),
			'items' => $items,
			'fresh' => !$r['n'] && $watched < 7200,
			'requests' => $r['n'],
			'people' => $r['people'],
			'lost' => $gone[0],
			'avg' => $r['n'] ? (int) round($r['ms'] / $r['n']) : 0,
			'errors' => $may['errors'] ? (int) $e['n'] : null,
			'fatal' => (int) $e['fatal'],
			'signs' => $may['people'] ? array_sum($signs) : null,
			'muted' => $muted,
			'well' => $well,
			'quiet' => $this->quiet() ? date('Y-m-d H:i:s', $this->quiet()) : '',
			'checked' => $this->state('checked'),
			'learning' =>
				$this->setting('status') && $this->part('files') && !$this->active('guard') && empty($walk['learned']),
			'seen' => isset($walk['seen']) ? (int) $walk['seen'] : 0
		];
	}

	// What the answer rests on: what was read, what could not be, what was not looked at yet. Parts that are off are not named.
	private function checks($may, $requests, $guard, $walk) {
		$out = ['done' => [], 'could' => [], 'later' => []];
		$put = function ($id, $state) use (&$out) {
			$out[$state][] = $id;
		};

		if ($this->part('count')) {
			$put('requests', $requests ? 'done' : 'later');
		}

		if ($may['errors']) {
			$path = DIR_LOGS . (new Webguard_Watch_Studio_Errors($this->registry))->main();
			$put('log', is_file($path) ? (is_readable($path) ? 'done' : 'could') : 'later');
		}

		if ($this->part('lost') && !$this->active('log')) {
			$put('lost', 'done');
		}

		if ($may['orders']) {
			$put('orders', $this->orders >= 56 ? 'done' : 'could');
		}

		$put('disk', $this->disk ? 'done' : 'could');
		$put('week', $this->week() ? 'done' : 'later');

		if ($may['people']) {
			foreach (
				['sessions' => 'signins', 'users' => 'admins', 'numbers' => 'values', 'errors' => 'database']
				as $part => $id
			) {
				if ($guard->on($part)) {
					$put($id, 'done');
				}
			}

			if ($guard->on('files')) {
				$put('files', empty($walk['learned']) ? 'later' : 'done');
				$put('pictures', empty($walk['looked']) ? 'later' : 'done');
			}
		}

		$out['files'] = !empty($walk['finished']) ? date('Y-m-d H:i:s', (int) $walk['finished']) : '';

		return $out;
	}

	// ---- the event line ----

	private static $lanes = [
		'signins' => ['login', 'login_failed', 'login_burst', 'new_address', 'session_moved'],
		'extensions' => ['action', 'group_modules'],
		'files' => ['files_new', 'files_changed', 'files_gone', 'picture_program', 'picture_program_gone'],
		'alerts' => [
			'user_added',
			'user_changed',
			'user_gone',
			'group_added',
			'group_changed',
			'group_gone',
			'number_burst',
			'db_burst',
			'guard_off',
			'guard_wiped',
			'guard_changed',
			'proxy_seen'
		]
	];

	public function line($days, $may) {
		$from =
			$days === 1
				? date('Y-m-d H:00:00', time() - 23 * 3600)
				: date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
		$items = [];
		$hours = [];
		$more = false;

		if ($may['errors']) {
			foreach (
				$this->db->query(
					"SELECT h.hour, SUM(h.n) AS n, SUM(IF(f.level = 'fatal', h.n, 0)) AS fatal FROM " .
						$this->table('fault_hour') .
						' h INNER JOIN ' .
						$this->table('fault') .
						" f ON (f.mark = h.mark) WHERE h.hour >= '" .
						$from .
						"' GROUP BY h.hour"
				)->rows
				as $row
			) {
				$items[] = [
					't' => $row['hour'],
					'lane' => 'errors',
					'n' => (int) $row['n'],
					'bad' => (int) $row['fatal'] > 0,
					'text' =>
						number_format($row['n']) .
						((int) $row['n'] === 1 ? ' error' : ' errors') .
						((int) $row['fatal'] ? ', ' . number_format($row['fatal']) . ' important' : ''),
					'brief' =>
						number_format($row['n']) .
						((int) $row['n'] === 1 ? ' error' : ' errors') .
						((int) $row['fatal'] ? ', ' . number_format($row['fatal']) . ' important' : '')
				];
				$hours[] = $row['hour'];
			}

			// Which error it was, for the newest hours.
			rsort($hours);

			if ($hours) {
				$most = [];

				foreach (
					$this->db->query(
						'SELECT h.hour, LEFT(f.text, 400) AS text, f.file FROM ' .
							$this->table('fault_hour') .
							' h INNER JOIN ' .
							$this->table('fault') .
							" f ON (f.mark = h.mark) WHERE h.hour IN ('" .
							implode("','", array_slice($hours, 0, 40)) .
							"') ORDER BY f.level <> 'fatal', h.n DESC LIMIT 2000"
					)->rows
					as $row
				) {
					if (!isset($most[$row['hour']])) {
						$most[$row['hour']] = self::firstLine($row['text'], $row['file']);
					}
				}

				foreach ($items as $i => $item) {
					if (isset($most[$item['t']])) {
						$items[$i]['text'] .= '. ' . $most[$item['t']];
					}
				}
			}
		}

		foreach (
			$this->db->query(
				'SELECT hour, SUM(n) AS n, SUM(ms) AS ms, SUM(slow) AS slow FROM ' .
					$this->table('hour') .
					" WHERE hour >= '" .
					$from .
					"' GROUP BY hour HAVING SUM(n) >= 20 AND SUM(ms) >= SUM(n) * " .
					self::SLOW
			)->rows
			as $row
		) {
			$items[] = [
				't' => $row['hour'],
				'lane' => 'slow',
				'n' => 1,
				'bad' => true,
				'text' =>
					'Pages took ' .
					number_format($row['ms'] / $row['n'] / 1000, 1) .
					' seconds on average, ' .
					number_format($row['slow']) .
					' of ' .
					number_format($row['n']) .
					' took two seconds or more',
				'brief' => 'Pages took ' . number_format($row['ms'] / $row['n'] / 1000, 1) . ' seconds on average'
			];
		}

		foreach (
			$this->db->query(
				'SELECT kind, numbers, seen, last, ended FROM ' .
					$this->table('alert') .
					" WHERE seen >= '" .
					$from .
					"' ORDER BY alert_id DESC LIMIT 400"
			)->rows
			as $row
		) {
			$items[] = [
				't' => $row['seen'],
				'lane' => 'alerts',
				'n' => 1,
				'bad' => true,
				'text' =>
					self::sentence($row['kind'], (array) json_decode($row['numbers'], true)) .
					($row['ended'] !== null
						? ' Not noticed any more, last ' . substr($row['last'], 0, 16) . '.'
						: ' Still noticed.'),
				'brief' => ucfirst(self::label($row['kind']))
			];
		}

		if ($may['people']) {
			$lane = [];
			$kinds = [];

			foreach (self::$lanes as $name => $list) {
				foreach ($list as $kind) {
					$lane[$kind] = $name;
					$kinds[] = "'" . $kind . "'";
				}
			}

			$rows = $this->db->query(
				'SELECT * FROM ' .
					$this->table('event') .
					' WHERE kind IN (' .
					implode(',', $kinds) .
					") AND last_seen >= '" .
					$from .
					"' ORDER BY kind = 'login_failed', last_seen DESC LIMIT 1001"
			)->rows;
			$more = count($rows) > 1000;

			foreach (array_slice($rows, 0, 1000) as $row) {
				// One meaning: worth a look, then and now. Seen or not seen is said under Security.
				$detail = json_decode($row['detail'], true);
				$bad =
					(bool) $row['alert'] &&
					!in_array($row['kind'], ['action', 'guard_changed', 'proxy_seen'], true) &&
					empty($detail['known']);
				$items[] = [
					't' => $row['last_seen'],
					'lane' => $lane[$row['kind']],
					'n' => $lane[$row['kind']] === 'signins' ? max(1, (int) $row['hits']) : 1,
					'bad' => $bad,
					'text' => Webguard_Watch_Studio_Guard::describe($row),
					'brief' => Webguard_Watch_Studio_Guard::brief($row)
				];
			}
		}

		usort($items, function ($a, $b) {
			return strcmp($b['t'], $a['t']);
		});

		return ['from' => $from, 'to' => date('Y-m-d H:i:s'), 'items' => $items, 'more' => $more];
	}
}
