<?php
/**
 * Watch Studio: the signs of a break-in.
 * It watches and tells. It refuses no request, signs nobody out and changes nothing in the store except its own
 * tables, its own settings and its own rows in the event table.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Watch_Studio_Guard {
	const CODE = 'module_webguard_watch_studio';
	const MARK = 'webguard_watch';
	const SAMPLE = 120;
	const BURST_NUMBER = 20;
	const BURST_LOGIN = 10;
	const BURST_ERRORS = 20;
	const SLICE_EVERY = 60;
	const WALK_EVERY = 600;

	// How many rows of one kind an hour may bring, in all and from one address. The rest is counted on one row.
	private static $limits = [
		'number' => [300, 30],
		'login_failed' => [300, 30],
		'db_error' => [300, 300],
		'number_burst' => [50, 50],
		'login_burst' => [50, 50],
		'session_moved' => [100, 100],
		'action' => [300, 300]
	];

	private static $armed = false;
	private static $alerted = false;

	// Where a visitor's address can come from when the store sits behind a delivery network or a
	// proxy: the name of the setting, the server's name for the header, the header as it is written.
	private static $carriers = [
		'cloudflare' => ['HTTP_CF_CONNECTING_IP', 'CF-Connecting-IP'],
		'fastly' => ['HTTP_FASTLY_CLIENT_IP', 'Fastly-Client-IP'],
		'real' => ['HTTP_X_REAL_IP', 'X-Real-IP'],
		'forwarded' => ['HTTP_X_FORWARDED_FOR', 'X-Forwarded-For']
	];

	private $registry;
	private $core;
	private $db;
	private $config;
	private $request;
	private $session;
	private $side = '';
	private $route = '';
	private $started = 0.0;
	private $budget = 0.0;
	private $many = false;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Watch_Studio($registry);
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
		$this->request = $registry->get('request');
		$this->session = $registry->get('session');
	}

	/**
	 * Called once for each request, before the page's own code runs. It looks, writes down what
	 * breaks a rule, and lets the request go on whatever it found.
	 */
	public function watch($side) {
		if (self::$armed) {
			return;
		}

		self::$armed = true;

		$this->side = $side == 'admin' ? 'admin' : 'catalog';
		$this->route = $this->routeNow();

		if (!$this->core->setting('status')) {
			return;
		}

		try {
			if ($this->on('numbers')) {
				$this->numbers();
			}

			if ($this->side == 'admin') {
				if ($this->on('sessions')) {
					$this->adminSession();

					// A sign-in form sent to another address than the sign-in page's own. OpenCart has
					// tried it by now, and the page that follows is the sign-in page again.
					if ($this->route != 'common/login' && $this->signInSent()) {
						$this->failedSignIn();
					}
				}

				if ($this->on('actions')) {
					$this->strongAction();
				}
			}
		} catch (\Throwable $problem) {
			// The guard never stands between a visitor and a page.
		}

		register_shutdown_function([$this, 'finish']);
	}

	/**
	 * Is the guard, or one part of it, switched on? A part is on unless it was switched off.
	 */
	public function on($part) {
		if (!$this->config->get(self::CODE . '_status')) {
			return false;
		}

		// While Store Guard is switched on, the signs are its work. Nothing is written down or told twice.
		try {
			if ($this->core->active('guard')) {
				return false;
			}
		} catch (\Throwable $problem) {
			return false;
		}

		if ($part === 'status') {
			return true;
		}

		$value = $this->config->get(self::CODE . '_' . $part);

		return $value === null || (bool) $value;
	}

	/**
	 * The sender's address. By default the address of the connection. A header set by a proxy
	 * service counts only when the store owner chose it, and the connection's address is kept beside it.
	 */
	public function address() {
		$server = $this->request->server;
		$remote =
			isset($server['REMOTE_ADDR']) && is_string($server['REMOTE_ADDR'])
				? $this->plain(substr($server['REMOTE_ADDR'], 0, 45))
				: '';
		$header = $this->carried($this->source());

		if ($header !== '') {
			return ['ip' => $header, 'remote' => $remote];
		}

		return ['ip' => $remote, 'remote' => $remote];
	}

	/**
	 * Where a visitor's address is taken from. "auto" means the owner has not chosen: the address
	 * of the connection is used, and no header is believed.
	 */
	public function source() {
		$source = (string) $this->config->get(self::CODE . '_address');

		return $source === 'remote' || isset(self::$carriers[$source]) ? $source : 'auto';
	}

	/**
	 * The name of the header a source reads, as it is written.
	 */
	public static function headerName($source) {
		return isset(self::$carriers[$source]) ? self::$carriers[$source][1] : '';
	}

	/**
	 * The visitor address that the header of this source carries with this request, or '' when it
	 * carries none that is an address.
	 */
	private function carried($source) {
		if (!isset(self::$carriers[$source])) {
			return '';
		}

		$server = $this->request->server;
		$key = self::$carriers[$source][0];

		if (!isset($server[$key]) || !is_string($server[$key])) {
			return '';
		}

		$value = $server[$key];

		if ($source == 'forwarded') {
			// A visitor can write anything in front. The last address that is not of a private network is the one the proxy saw.
			$parts = array_reverse(array_map('trim', array_slice(explode(',', substr($value, -400)), -8)));
			$value = $parts[0];

			foreach ($parts as $part) {
				if (filter_var($part, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
					$value = $part;

					break;
				}
			}
		}

		$value = trim($value);

		return $value !== '' && strlen($value) <= 45 && filter_var($value, FILTER_VALIDATE_IP) ? $value : '';
	}

	/**
	 * The sign that this store sits behind a delivery network or a proxy: one of the known headers
	 * carries an address that is not the address of the connection. Returns the source that would
	 * read it, or ''.
	 */
	public function proxySign() {
		$server = $this->request->server;
		$remote = isset($server['REMOTE_ADDR']) && is_string($server['REMOTE_ADDR']) ? $server['REMOTE_ADDR'] : '';

		foreach (self::$carriers as $source => $carrier) {
			$value = $this->carried($source);

			if ($value !== '' && $value !== $remote) {
				return $source;
			}
		}

		return '';
	}

	/**
	 * The owner has not chosen where a visitor's address comes from, and a sign-in arrived through
	 * a proxy. Then the addresses the guard sees are the proxy's, and it must not cry wolf about them.
	 */
	public function unsure() {
		return $this->source() === 'auto' && is_array($this->state('proxy'));
	}

	/**
	 * How long a session of this store stays good, in seconds. OpenCart's own session code takes it
	 * from this PHP setting, in every version of OpenCart 3.
	 */
	public function sessionLifetime() {
		$value = ini_get('session.gc_maxlifetime');

		return $value !== false && (int) $value > 0 ? (int) $value : 1440;
	}

	/**
	 * About how many rows the table of sessions holds, or null when that cannot be said. The
	 * database's own figure is asked for: counting a table of millions holds a store up.
	 */
	public function sessionRows() {
		if ((string) $this->config->get('session_engine') !== 'db') {
			return null;
		}

		try {
			$query = $this->db->query(
				"SHOW TABLE STATUS LIKE '" .
					$this->db->escape(str_replace(['_', '%'], ['\\_', '\\%'], DB_PREFIX . 'session')) .
					"'"
			);
		} catch (\Throwable $problem) {
			return null;
		}

		return $query->num_rows && isset($query->row['Rows']) ? (int) $query->row['Rows'] : null;
	}

	/**
	 * The active users whose group may put code into the store: upload an extension, add or change
	 * a modification, change a template, or put a backup back.
	 */
	public function installers() {
		$routes = [
			'marketplace/installer',
			'marketplace/install',
			'marketplace/modification',
			'design/theme',
			'tool/backup'
		];
		$names = [];
		$active = 0;

		$query = $this->db->query(
			'SELECT u.username, ug.permission FROM `' .
				DB_PREFIX .
				'user` u LEFT JOIN `' .
				DB_PREFIX .
				"user_group` ug ON (ug.user_group_id = u.user_group_id) WHERE u.status = '1' ORDER BY u.username ASC"
		);

		foreach ($query->rows as $row) {
			$active++;

			$permission = json_decode((string) $row['permission'], true);
			$modify =
				is_array($permission) && isset($permission['modify']) && is_array($permission['modify'])
					? $permission['modify']
					: [];

			if (array_intersect($routes, $modify)) {
				$names[] = $this->plain(substr((string) $row['username'], 0, 64));
			}
		}

		return ['names' => $names, 'active' => $active];
	}

	/**
	 * Two addresses count as the same place when they are equal, or, for IPv6, in the same /64.
	 */
	public function net($ip) {
		if (
			strpos($ip, ':') === false ||
			!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ||
			!function_exists('inet_pton')
		) {
			return $ip;
		}

		$packed = inet_pton($ip);

		if ($packed === false || strlen($packed) != 16) {
			return $ip;
		}

		return bin2hex(substr($packed, 0, 8)) . '/64';
	}

	/**
	 * Writes one thing down. A thing with the same bucket is counted on the same row.
	 * Returns true when the row is new.
	 */
	public function note($kind, $bucket, $fields, $at, $who, $alert, $seen = false) {
		$detail = json_encode(isset($fields['detail']) ? $fields['detail'] : [], JSON_PARTIAL_OUTPUT_ON_ERROR);
		$hits = isset($fields['hits']) ? (int) $fields['hits'] : 0;
		$side = isset($fields['side']) ? $fields['side'] : $this->side;
		$route = isset($fields['route']) ? $fields['route'] : $this->route;
		$name = isset($fields['name']) ? $fields['name'] : '';
		$this->many = false;

		// Someone who sends something new with every request cannot fill the table.
		if (
			isset(self::$limits[$kind]) &&
			!$this->db->query(
				'SELECT event_id FROM ' . $this->table('event') . " WHERE bucket = '" . sha1($bucket) . "'"
			)->num_rows
		) {
			$rows = $this->db->query(
				"SELECT COUNT(*) AS n, COALESCE(SUM(ip = '" .
					$this->db->escape($at['ip']) .
					"'), 0) AS own FROM " .
					$this->table('event') .
					" WHERE kind = '" .
					$this->db->escape($kind) .
					"' AND last_seen > '" .
					date('Y-m-d H:i:s', time() - 3600) .
					"'"
			)->row;

			if ((int) $rows['n'] >= self::$limits[$kind][0]) {
				$this->many = true;
				$at = ['ip' => '', 'remote' => ''];
			}

			if ($this->many || (int) $rows['own'] >= self::$limits[$kind][1]) {
				$bucket = 'many|' . $kind . '|' . $at['ip'] . '|' . date('YmdH');
				$route = '';
				$name = '';
				$detail = '{"many":1}';
				$who = ['id' => 0, 'name' => ''];
			}
		}

		$sql =
			'INSERT INTO ' .
			$this->table('event') .
			" SET bucket = '" .
			sha1($bucket) .
			"', kind = '" .
			$this->db->escape($kind) .
			"', side = '" .
			$this->db->escape($side) .
			"', route = '" .
			$this->db->escape(substr($route, 0, 120)) .
			"', name = '" .
			$this->db->escape(substr($name, 0, 190)) .
			"', detail = '" .
			$this->db->escape($detail) .
			"', ip = '" .
			$this->db->escape($at['ip']) .
			"', user_id = '" .
			(int) $who['id'] .
			"', user_name = '" .
			$this->db->escape($who['name']) .
			"', hits = '" .
			($hits ? $hits : 1) .
			"', first_seen = '" .
			date('Y-m-d H:i:s') .
			"', last_seen = '" .
			date('Y-m-d H:i:s') .
			"', alert = '" .
			($alert ? 1 : 0) .
			"', told = '0', seen = '" .
			($seen ? 1 : 0) .
			"'";
		$sql .=
			' ON DUPLICATE KEY UPDATE hits = ' .
			($hits ? "'" . $hits . "'" : 'hits + 1') .
			", last_seen = '" .
			date('Y-m-d H:i:s') .
			"', detail = '" .
			$this->db->escape($detail) .
			"'";

		$this->db->query($sql);

		$new = $this->db->countAffected() == 1;

		if ($alert && $new && !$seen) {
			self::$alerted = true;
		}

		return $new;
	}

	private function state($name, $default = null) {
		return $this->core->data($name, $default);
	}

	private function keep($name, $value) {
		$this->core->keep($name, $value);
	}

	/**
	 * After the sign-in page of the admin: a form that was sent and did not end signed in.
	 */
	public function loginAfter() {
		if (!$this->on('sessions')) {
			return;
		}

		try {
			$this->side = 'admin';
			$this->route = 'common/login';

			if (!$this->signInSent()) {
				return;
			}

			$this->failedSignIn();

			if (!self::$armed) {
				self::$armed = true;

				register_shutdown_function([$this, 'finish']);
			}
		} catch (\Throwable $problem) {
			// Never in the way of the sign-in page.
		}
	}

	/**
	 * Runs when the page has been made: writes down a page that ended in a database error, and
	 * does a slice of the slower work when one is due.
	 */
	public function finish() {
		try {
			Webguard_Watch_Studio::quietly(function () {
				if ($this->on('errors')) {
					$this->databaseError();
				}

				$this->maybeSlice();
			});
		} catch (\Throwable $problem) {
			// Nothing to tell the visitor.
		}
	}

	/**
	 * A slice of the slower work: users, emails, files. It stops when its time is used up and goes
	 * on from there in the next slice.
	 */
	public function slice($budget, $eager = false) {
		$this->started = microtime(true);
		$this->budget = (float) $budget;

		if ($this->on('users')) {
			$this->users();
		}

		// One walker at a time. A walker that died leaves its mark behind, so a mark older than half
		// a minute does not count.
		if ($this->on('files')) {
			$now = time();

			$this->db->query(
				'UPDATE ' .
					$this->table('state') .
					" SET value = '" .
					$now .
					"' WHERE name = 'lock' AND CAST(value AS UNSIGNED) < '" .
					($now - 30) .
					"'"
			);

			if ($this->db->countAffected() == 1) {
				$this->files($eager);
				$this->keep('lock', 0);
			}
		}

		$this->core->work($budget);

		// The email comes last, so that what this slice found is told by this slice.
		$this->core->tell();

		$this->prune();

		return $this->state('walk', []);
	}

	/**
	 * The addresses the users had before the guard came, so that the first sign-in after it is
	 * already compared with something. OpenCart keeps the last address of each user.
	 */
	public function learn() {
		$query = $this->db->query('SELECT user_id, ip FROM `' . DB_PREFIX . "user` WHERE ip != ''");

		foreach ($query->rows as $row) {
			$ip = $this->plain(substr($row['ip'], 0, 45));

			if (!filter_var($ip, FILTER_VALIDATE_IP)) {
				continue;
			}

			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->table('address') .
					" SET user_id = '" .
					(int) $row['user_id'] .
					"', net = '" .
					$this->db->escape($this->net($ip)) .
					"', ip = '" .
					$this->db->escape($ip) .
					"', first_seen = '" .
					date('Y-m-d H:i:s') .
					"', last_seen = '" .
					date('Y-m-d H:i:s') .
					"', times = '0'"
			);
		}

		$this->keep('users', $this->usersNow());
	}

	/**
	 * One sentence for one thing that was noticed, for the page and for the email.
	 */
	public static function describe($row) {
		$detail = json_decode($row['detail'], true);

		if (!is_array($detail)) {
			$detail = [];
		}

		$user = $row['user_name'] !== '' ? '"' . $row['user_name'] . '"' : 'someone who was not signed in';
		$from = $row['ip'] !== '' ? ' from ' . $row['ip'] : '';
		$side = $row['side'] == 'admin' ? 'the admin' : 'the storefront';
		$hits = (int) $row['hits'];
		$quiet =
			!empty($detail['header']) && is_string($detail['header'])
				? ' The request also carried the header ' . $detail['header'] . '.'
				: '';

		if (!empty($detail['many']) && $row['ip'] === '') {
			$from = ' from many addresses';
		}

		switch ($row['kind']) {
			case 'number':
				if (!empty($detail['many'])) {
					return $hits . ' more request' . ($hits == 1 ? '' : 's') . ' with a wrong value' . $from . '.';
				}

				return 'Request with a wrong value to ' .
					$row['route'] .
					' on ' .
					$side .
					$from .
					($hits > 1 ? ', ' . $hits . ' times' : '') .
					'. Instead of a number, "' .
					$row['name'] .
					'" was: ' .
					(isset($detail['sample']) ? $detail['sample'] : '');
			case 'number_burst':
				return $hits . ' requests' . $from . ' within an hour had something else where a number belongs.';
			case 'login':
				return $user . ' signed in' . $from . '.';
			case 'session_moved':
				return 'The admin session of ' .
					$user .
					' was used from another address: ' .
					$row['ip'] .
					'. It had started from ' .
					(isset($detail['first']) ? $detail['first'] : 'another address') .
					'.' .
					$quiet;
			case 'new_address':
				return $user .
					' signed in to the admin from an address not seen for this user before: ' .
					$row['ip'] .
					'.' .
					$quiet;
			case 'proxy_seen':
				return 'A sign-in of ' .
					$user .
					' carried the header ' .
					self::headerName(isset($detail['source']) ? $detail['source'] : '') .
					'. Could be. Needs review. A service between visitors and store writes that header, and a visitor can write it too.';
			case 'login_failed':
				return $hits . ' failed sign-in' . ($hits == 1 ? '' : 's') . ' to the admin' . $from . '.';
			case 'login_burst':
				return $hits . ' failed sign-ins to the admin' . $from . ' within an hour.';
			case 'action':
				if (!empty($detail['many'])) {
					return $hits . ' more request' . ($hits == 1 ? '' : 's') . ' of administrators for such changes.';
				}

				return $user .
					$from .
					' asked for ' .
					self::actionText($row['name']) .
					(isset($detail['what']) && $detail['what'] !== '' ? ' (' . $detail['what'] . ')' : '') .
					'.';
			case 'files_new':
			case 'files_changed':
			case 'files_gone':
				$total = isset($detail['total']) ? (int) $detail['total'] : 0;
				$word = [
					'files_new' => $total == 1 ? ' is new' : ' are new',
					'files_changed' => ' changed',
					'files_gone' => $total == 1 ? ' is gone' : ' are gone'
				];
				$why = [
					1 => ' OpenCart lists them in a package installed in the half hour before.',
					2 => ' They lie in the folder of modified copies, and an administrator asked for a refresh of it in the half hour before.',
					3 => ' In the half hour before, an administrator asked to remove the files of an extension.',
					11 => ' OpenCart lists them in a package it installed, and they were not written after that.',
					12 => ' They lie in the folder of modified copies and were written when an administrator asked for a refresh.',
					13 => ' Since the look before, an administrator asked to remove the files of an extension.'
				];
				$known =
					isset($detail['known']) && is_int($detail['known']) && isset($why[$detail['known']])
						? $why[$detail['known']]
						: '';
				$list = isset($detail['list']) && is_array($detail['list']) ? $detail['list'] : [];

				return $total .
					' program file' .
					($total == 1 ? '' : 's') .
					$word[$row['kind']] .
					': ' .
					implode(', ', $list) .
					($total > count($list) ? ' and more' : '') .
					'.' .
					$known;
			case 'picture_program':
				return !empty($detail['hidden'])
					? 'A file with the name of a picture contains "' .
							(isset($detail['mark']) && $detail['mark'] === '<?=' ? '<?=' : '<?php') .
							'", as program files do: ' .
							$row['name'] .
							'.'
					: 'A file with the ending of a program is in the picture folder: ' . $row['name'] . '.';
			case 'picture_program_gone':
				return 'This file is no longer in the picture folder: ' . $row['name'] . '.';
			case 'user_added':
				return 'A new administrator is in the database: "' . $row['name'] . '".';
			case 'user_changed':
				return 'The administrator "' .
					$row['name'] .
					'" was changed: ' .
					(isset($detail['changed']) ? implode(', ', (array) $detail['changed']) : '') .
					'.';
			case 'user_gone':
				return 'The administrator "' . $row['name'] . '" was removed.';
			case 'group_added':
				return 'A new user group is in the database: "' . $row['name'] . '".';
			case 'group_changed':
				return 'The rights of the user group "' . $row['name'] . '" were changed.';
			case 'group_modules':
				$list = isset($detail['list']) && is_array($detail['list']) ? array_slice($detail['list'], 0, 10) : [];

				return !empty($detail['gone'])
					? 'The user group "' . $row['name'] . '" lost rights to modules.'
					: 'Modules were installed. The user group "' .
							$row['name'] .
							'" got the rights to them' .
							($list ? ': ' . implode(', ', $list) : '') .
							'.';
			case 'group_gone':
				return 'The user group "' . $row['name'] . '" was removed.';
			case 'db_error':
				return $hits .
					' page' .
					($hits == 1 ? '' : 's') .
					($row['route'] !== '' ? ' of ' . $row['route'] : '') .
					' on ' .
					$side .
					' ended in a database error' .
					($row['ip'] !== '' ? $from : '') .
					'.';
			case 'db_burst':
				return $hits . ' pages ended in a database error within ten minutes.';
			case 'learned':
				return 'Monitor has noted the program files of this store: ' .
					(isset($detail['total']) ? (int) $detail['total'] : 0) .
					' files.';
			case 'guard_off':
				return 'Monitor was switched off by ' . $user . $from . '.';
			case 'guard_wiped':
				return 'All data of Monitor was deleted by ' . $user . $from . '.';
			case 'guard_changed':
				return 'The settings of Monitor were changed by ' . $user . $from . '.';
		}

		return 'Something else was noticed (' . $row['kind'] . ').';
	}

	// The same for a busy person: what happened, without addresses and paths.
	public static function brief($row) {
		$detail = (array) json_decode($row['detail'], true);
		$user = $row['user_name'] !== '' ? '"' . $row['user_name'] . '"' : 'Someone who was not signed in';
		$total = isset($detail['total']) ? (int) $detail['total'] : 0;
		$files = $total . ($total === 1 ? ' file' : ' files');
		$why = isset($detail['known']) && is_int($detail['known']) ? $detail['known'] % 10 : 0;
		$known = [
			1 => ', listed in an installed package',
			2 => ', in the folder of modified copies',
			3 => ', after a request to remove an extension'
		];
		$known = isset($known[$why]) ? $known[$why] : '';
		$texts = [
			'number' => !empty($detail['many']) ? 'More requests with a wrong value' : 'Request with a wrong value',
			'number_burst' => 'Many requests with a wrong value',
			'login' => $user . ' signed in',
			'session_moved' => 'The admin session of ' . $user . ' was used from another internet address',
			'new_address' => $user . ' signed in from an internet address not seen before',
			'proxy_seen' => 'A sign-in came with the header of a service in between',
			'login_failed' => 'Failed sign-in to the admin',
			'login_burst' => 'Many failed sign-ins to the admin',
			'action' => !empty($detail['many'])
				? 'More requests for big changes'
				: $user . ' asked for ' . self::actionText($row['name']),
			'files_new' => $files . ($total === 1 ? ' is new' : ' are new') . $known,
			'files_changed' => $files . ' changed' . $known,
			'files_gone' => $files . ($total === 1 ? ' is gone' : ' are gone') . $known,
			'picture_program' => !empty($detail['hidden'])
				? 'A picture file holds the mark of a program'
				: 'A program file is in the picture folder',
			'picture_program_gone' => 'A file is no longer in the picture folder',
			'db_error' => 'A page ended in a database error',
			'db_burst' => 'Many pages ended in a database error',
			'group_modules' => !empty($detail['gone'])
				? 'A user group lost rights to modules'
				: 'Modules were installed',
			'learned' => 'Monitor has noted the files of your store'
		];

		// Administrators and settings are said in one sentence already.
		return isset($texts[$row['kind']]) ? $texts[$row['kind']] : rtrim(self::describe(['ip' => ''] + $row), '.');
	}

	// The open changes of files. The number of files is said where one look found them all.
	public function openFiles() {
		$rows = $this->db->query(
			'SELECT kind, detail FROM ' .
				$this->table('event') .
				' WHERE ' .
				$this->openWhere() .
				" AND kind IN ('files_new', 'files_changed', 'files_gone') LIMIT 2"
		)->rows;
		$detail = $rows ? json_decode($rows[0]['detail'], true) : [];

		return [
			'kind' => count($rows) === 1 ? $rows[0]['kind'] : '',
			'total' => count($rows) === 1 && isset($detail['total']) ? (int) $detail['total'] : 0
		];
	}

	// ---- what the page reads ----

	public static function groups() {
		return [
			'sessions' => ['login', 'session_moved', 'new_address', 'login_failed', 'login_burst', 'proxy_seen'],
			'files' => [
				'files_new',
				'files_changed',
				'files_gone',
				'picture_program',
				'picture_program_gone',
				'learned'
			],
			'actions' => ['action', 'guard_off', 'guard_wiped', 'guard_changed'],
			'users' => [
				'user_added',
				'user_changed',
				'user_gone',
				'group_added',
				'group_changed',
				'group_gone',
				'group_modules'
			],
			'requests' => ['number', 'number_burst'],
			'errors' => ['db_error', 'db_burst']
		];
	}

	// What stands open: worth a look and not looked at. What an administrator asked for is no sign by itself.
	private function openWhere() {
		return "alert = 1 AND seen = 0 AND kind NOT IN ('action', 'guard_changed', 'proxy_seen') AND last_seen > '" .
			date('Y-m-d H:i:s', time() - 30 * 86400) .
			"'";
	}

	public function open() {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT kind, COUNT(*) AS n FROM ' .
					$this->table('event') .
					' WHERE ' .
					$this->openWhere() .
					' GROUP BY kind'
			)->rows
			as $row
		) {
			$topic = self::about($row['kind']);
			$out[$topic] = (isset($out[$topic]) ? $out[$topic] : 0) + (int) $row['n'];
		}

		return $out;
	}

	private static function about($kind) {
		$topic = Webguard_Watch_Studio::topic($kind);

		return $topic === '' ? 'settings' : $topic;
	}

	// The newest open sign of each topic, in words.
	public function newest() {
		$out = [];
		$ids = [];

		foreach (
			$this->db->query(
				'SELECT MAX(event_id) AS id FROM ' .
					$this->table('event') .
					' WHERE ' .
					$this->openWhere() .
					' GROUP BY kind'
			)->rows
			as $row
		) {
			$ids[] = (int) $row['id'];
		}

		if ($ids) {
			foreach (
				$this->db->query(
					'SELECT * FROM ' .
						$this->table('event') .
						' WHERE event_id IN (' .
						implode(',', $ids) .
						') ORDER BY last_seen, event_id'
				)->rows
				as $row
			) {
				$text = self::describe($row);
				$out[self::about($row['kind'])] = [
					mb_strlen($text, 'UTF-8') > 200 ? mb_substr($text, 0, 200, 'UTF-8') . '…' : $text,
					$row['last_seen']
				];
			}
		}

		return $out;
	}

	// What was changed in the store in the two hours before this time, newest first. Nothing that Watch or another of
	// our own packages did, nothing that OpenCart wrote while it installed a package, and nothing when Watch was not there yet.
	public function changedBefore($time) {
		$at = strtotime($time);

		if ($at <= (int) $this->core->setting('since')) {
			return '';
		}

		$rows = $this->db->query(
			'SELECT * FROM ' .
				$this->table('event') .
				" WHERE kind IN ('action', 'files_new', 'files_changed', 'files_gone') AND last_seen < '" .
				date('Y-m-d H:i:s', $at) .
				"' AND first_seen >= '" .
				date('Y-m-d H:i:s', $at - 7200) .
				"' ORDER BY last_seen DESC, event_id DESC LIMIT 100"
		)->rows;
		$own = [];

		foreach ($rows as $row) {
			if ($row['kind'] === 'action' && self::ours($row)) {
				$own[] = strtotime($row['last_seen']);
			}
		}

		foreach ($rows as $row) {
			$detail = json_decode($row['detail'], true);

			if (!empty($detail['known']) || !empty($detail['many']) || self::ours($row)) {
				continue;
			}

			if (
				$row['kind'] === 'action' &&
				in_array(
					$row['name'],
					['files_written', 'modification_added', 'modification_refresh', 'extension_files_removed'],
					true
				)
			) {
				foreach ($own as $when) {
					if (abs($when - strtotime($row['last_seen'])) <= 120) {
						continue 2;
					}
				}
			}

			$text = self::describe($row);

			return substr($row['last_seen'], 0, 16) .
				'|' .
				(mb_strlen($text, 'UTF-8') > 160 ? mb_substr($text, 0, 160, 'UTF-8') . '…' : $text);
		}

		return '';
	}

	private static function ours($row) {
		$detail = json_decode($row['detail'], true);

		if ($row['kind'] === 'action') {
			return isset($detail['what']) &&
				is_string($detail['what']) &&
				preg_match('/webguard|^[A-Za-z]+[- ]Studio[- .]|^Store-Guard|^[A-Za-z]+-Studio$/i', $detail['what']) ===
					1;
		}

		$list = isset($detail['list']) && is_array($detail['list']) ? $detail['list'] : [];

		foreach ($list as $path) {
			if (strpos(basename((string) $path), 'webguard_') !== 0) {
				return false;
			}
		}

		return (bool) $list;
	}

	private function where($show) {
		$groups = self::groups();

		if ($show === 'look') {
			return ' WHERE ' . $this->openWhere();
		}

		return isset($groups[$show]) ? " WHERE kind IN ('" . implode("','", $groups[$show]) . "')" : '';
	}

	public function signs($show, $start, $limit) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->table('event') .
					$this->where($show) .
					' ORDER BY last_seen DESC, event_id DESC LIMIT ' .
					(int) $start .
					', ' .
					(int) $limit
			)->rows
			as $row
		) {
			$out[] = [
				'id' => (int) $row['event_id'],
				'kind' => $row['kind'],
				'topic' => self::about($row['kind']),
				'when' => $row['last_seen'],
				'text' => self::describe($row),
				'brief' => self::brief($row),
				'hits' => (int) $row['hits'],
				'alert' => (bool) $row['alert'],
				'seen' => (bool) $row['seen'],
				'told' => (int) $row['told'] === 1
			];
		}

		return $out;
	}

	public function total($show) {
		return (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM ' . $this->table('event') . $this->where($show)
		)->row['n'];
	}

	// How often each group was met in the last day and the last seven days. A burst is a second row about requests that are counted already.
	public function counts() {
		$out = [];
		$day = date('Y-m-d H:i:s', time() - 86400);

		foreach (self::groups() as $group => $kinds) {
			$out[$group] = ['day' => 0, 'week' => 0];
		}

		foreach (
			$this->db->query(
				"SELECT kind, SUM(IF(last_seen > '" .
					$day .
					"', hits, 0)) AS day, SUM(hits) AS week FROM " .
					$this->table('event') .
					" WHERE last_seen > '" .
					date('Y-m-d H:i:s', time() - 7 * 86400) .
					"' GROUP BY kind"
			)->rows
			as $row
		) {
			foreach (self::groups() as $group => $kinds) {
				if (
					in_array($row['kind'], $kinds, true) &&
					!in_array(
						$row['kind'],
						['number_burst', 'login_burst', 'db_burst', 'learned', 'picture_program_gone'],
						true
					)
				) {
					$out[$group]['day'] += (int) $row['day'];
					$out[$group]['week'] += (int) $row['week'];
				}
			}
		}

		return $out;
	}

	// The requests that sent something else where a number belongs, by page and name.
	public function refused() {
		return $this->db->query(
			'SELECT side, route, name, SUM(hits) AS hits, COUNT(DISTINCT ip) AS senders, MAX(last_seen) AS last FROM ' .
				$this->table('event') .
				" WHERE kind = 'number' GROUP BY side, route, name ORDER BY hits DESC, last DESC LIMIT 100"
		)->rows;
	}

	// Marks one, or all that stand open, as seen. Gives back which, so that it can be undone.
	public function seen($id) {
		$ids = [];

		foreach (
			$this->db->query(
				'SELECT event_id FROM ' .
					$this->table('event') .
					' WHERE ' .
					$this->openWhere() .
					($id ? ' AND event_id = ' . (int) $id : '') .
					' ORDER BY event_id DESC LIMIT 5000'
			)->rows
			as $row
		) {
			$ids[] = (int) $row['event_id'];
		}

		if ($ids) {
			$this->db->query(
				'UPDATE ' . $this->table('event') . ' SET seen = 1 WHERE event_id IN (' . implode(',', $ids) . ')'
			);
		}

		return $ids;
	}

	public function unseen($ids) {
		$ids = array_slice(array_values(array_filter($ids, 'is_int')), 0, 5000);

		if ($ids) {
			$this->db->query(
				'UPDATE ' .
					$this->table('event') .
					' SET seen = 0 WHERE alert = 1 AND event_id IN (' .
					implode(',', array_map('intval', $ids)) .
					')'
			);
		}
	}

	// The administrators, when each was here last, and who of them can put code into the store.
	public function people() {
		$able = $this->installers();
		$last = [];
		$places = [];

		foreach (
			$this->db->query(
				'SELECT user_id, COUNT(*) AS n, MAX(last_seen) AS last FROM ' .
					$this->table('address') .
					' WHERE times > 0 GROUP BY user_id'
			)->rows
			as $row
		) {
			$last[$row['user_id']] = $row['last'];
			$places[$row['user_id']] = (int) $row['n'];
		}

		$out = [];

		foreach (
			$this->db->query(
				'SELECT u.user_id, u.username, u.status, g.name FROM `' .
					DB_PREFIX .
					'user` u LEFT JOIN `' .
					DB_PREFIX .
					'user_group` g ON (g.user_group_id = u.user_group_id) ORDER BY u.status DESC, u.username LIMIT 200'
			)->rows
			as $row
		) {
			$out[] = [
				'id' => (int) $row['user_id'],
				'name' => Webguard_Watch_Studio::text(
					html_entity_decode((string) $row['username'], ENT_QUOTES, 'UTF-8')
				),
				'group' => Webguard_Watch_Studio::text(html_entity_decode((string) $row['name'], ENT_QUOTES, 'UTF-8')),
				'on' => (bool) $row['status'],
				'code' =>
					(bool) $row['status'] &&
					in_array($this->plain(substr((string) $row['username'], 0, 64)), $able['names'], true),
				'last' => isset($last[$row['user_id']]) ? $last[$row['user_id']] : '',
				'places' => isset($places[$row['user_id']]) ? $places[$row['user_id']] : 0
			];
		}

		return $out;
	}

	// What in the store itself turns a small hole into a break-in. Each: id, how it stands, the number in its sentence.
	public function setup() {
		$life = $this->sessionLifetime();
		$rows = $this->sessionRows();
		$able = $this->installers();
		$walk = $this->state('walk', []);
		$root = $this->root();
		$open = @is_dir($root . '/install');
		$inside = strpos($this->storage() . '/', $root . '/') === 0;
		$admin = strtolower(basename(rtrim(str_replace('\\', '/', DIR_APPLICATION), '/')));

		return [
			['display', $this->config->get('config_error_display') ? 'bad' : 'good', ''],
			['install', $open ? 'bad' : 'good', ''],
			['life', $life > 2592000 ? 'bad' : 'good', $this->span($life)],
			[
				'rows',
				$rows !== null && $rows >= 500000 ? 'could' : ($rows === null ? 'info' : 'good'),
				$rows === null ? '' : number_format($rows)
			],
			['storage', $inside ? 'warn' : 'good', ''],
			['admin', $admin === 'admin' ? 'warn' : 'good', ''],
			['code', 'info', count($able['names'])],
			[
				'files',
				empty($walk['learned']) ? 'info' : 'good',
				number_format(
					isset($walk['total']) && !empty($walk['learned'])
						? (int) $walk['total']
						: (isset($walk['seen'])
							? (int) $walk['seen']
							: 0)
				)
			]
		];
	}

	private function span($seconds) {
		if ($seconds < 7200) {
			return max(1, (int) round($seconds / 60)) . ' minutes';
		}

		return $seconds < 172800 ? (int) round($seconds / 3600) . ' hours' : (int) round($seconds / 86400) . ' days';
	}

	public function who() {
		$user = $this->side == 'admin' ? $this->registry->get('user') : null;

		if ($user && $user->isLogged()) {
			return ['id' => (int) $user->getId(), 'name' => $this->plain(substr((string) $user->getUserName(), 0, 64))];
		}

		return ['id' => 0, 'name' => ''];
	}

	public function asAdmin($route) {
		$this->side = 'admin';
		$this->route = $route;
	}

	// ---------------------------------------------------------------- the number rule

	private function numbers() {
		$found = [];

		$this->scan($this->request->get, 'address', '', '', $found, 0);
		$this->scan($this->request->post, 'form', '', '', $found, 0);

		if (!$found) {
			return;
		}

		$at = $this->address();
		$who = $this->who();

		$many = false;

		foreach ($found as $one) {
			$this->note(
				'number',
				implode('|', ['number', $this->side, $this->route, $one['name'], $at['ip'], date('YmdH')]),
				[
					'name' => $one['name'],
					'detail' => [
						'where' => $one['where'],
						'sample' => $one['sample'],
						'length' => $one['length'],
						'remote' => $at['remote']
					]
				],
				$at,
				$who,
				false
			);
			$many = $many || $this->many;
		}

		if ($many) {
			$at = ['ip' => '', 'remote' => ''];
		}

		$total = $this->db->query(
			'SELECT SUM(hits) AS total FROM ' .
				$this->table('event') .
				" WHERE kind = 'number' AND ip = '" .
				$this->db->escape($at['ip']) .
				"' AND last_seen > DATE_SUB('" .
				date('Y-m-d H:i:s') .
				"', INTERVAL 1 HOUR)"
		);

		if ((int) $total->row['total'] >= self::BURST_NUMBER) {
			$this->note(
				'number_burst',
				'number_burst|' . $at['ip'] . '|' . date('YmdH'),
				['hits' => (int) $total->row['total'], 'detail' => ['remote' => $at['remote']]],
				$at,
				$who,
				true
			);
		}
	}

	private function scan($values, $where, $path, $named, &$found, $depth) {
		if (!is_array($values) || $depth > 5) {
			return;
		}

		foreach ($values as $key => $value) {
			if (count($found) >= 5) {
				return;
			}

			$key = (string) $key;
			$numbered = (bool) preg_match('/^[0-9]+$/', $key);
			// A list's own name counts for its numbered entries: product_id[] is a list of product numbers.
			$name = $numbered ? $named : $key;
			$full = $path === '' ? $key : $path . '[' . ($numbered ? '' : $key) . ']';

			if (is_array($value)) {
				$this->scan($value, $where, $full, $name, $found, $depth + 1);

				continue;
			}

			$rule = $this->rule($name);

			if ($rule === '') {
				continue;
			}

			$value = (string) $value;

			if ($value === '' || preg_match($rule, $value)) {
				continue;
			}

			$found[] = [
				'name' => $this->plain(substr($full, 0, 64)),
				'where' => $where,
				// Without the spaces at its ends. OpenCart 3.0.5.1 has taken them away already, older versions have not.
				'sample' => trim(
					$this->plain(substr(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), 0, self::SAMPLE))
				),
				'length' => strlen($value)
			];
		}
	}

	private function rule($name) {
		$name = strtolower((string) $name);

		if ($name === 'id' || substr($name, -3) === '_id' || $name === 'page' || $name === 'limit') {
			return '/^[0-9]{1,20}$/';
		}

		if ($this->side == 'catalog' && $name === 'path') {
			return '/^[0-9]{1,10}(_[0-9]{1,10}){0,20}$/';
		}

		if ($this->side == 'catalog' && $name === 'filter') {
			return '/^[0-9]{1,10}(,[0-9]{1,10}){0,200}$/';
		}

		return '';
	}

	// ---------------------------------------------------------------- the admin session

	private function adminSession() {
		$user = $this->registry->get('user');

		if (
			!$user ||
			!$user->isLogged() ||
			empty($this->session->data['user_token']) ||
			!is_string($this->session->data['user_token'])
		) {
			return;
		}

		$who = $this->who();
		$at = $this->address();
		$token = sha1($this->session->data['user_token']);
		$mark = isset($this->session->data[self::MARK]) ? $this->session->data[self::MARK] : null;

		$source = $this->source();
		$same =
			is_array($mark) &&
			isset($mark['user_id']) &&
			isset($mark['token']) &&
			!empty($mark['places']) &&
			is_array($mark['places']) &&
			(int) $mark['user_id'] === $who['id'] &&
			$mark['token'] === $token;

		if ($same && (!isset($mark['source']) || $mark['source'] !== $source)) {
			// The owner chose another place to take a visitor's address from since this session got
			// its note. The old note holds addresses of the other kind, so the session gets a new one,
			// and the address is learned without a word.
			$this->session->data[self::MARK] = [
				'user_id' => $who['id'],
				'token' => $token,
				'places' => [$at['ip']],
				'since' => time(),
				'source' => $source
			];

			$this->knownAddress($who, $at, true);

			return;
		}

		if (!$same) {
			// The first signed-in request of this sign-in: the session gets its note.
			$this->session->data[self::MARK] = [
				'user_id' => $who['id'],
				'token' => $token,
				'places' => [$at['ip']],
				'since' => time(),
				'source' => $source
			];

			// A sign-in that arrives through a proxy while nobody has told the guard about one. It is
			// looked for here and nowhere else: a session that is already under way could carry such
			// a header on purpose, to be taken for a visitor behind a proxy.
			if ($source === 'auto' && !is_array($this->state('proxy'))) {
				$sign = $this->proxySign();

				if ($sign !== '') {
					$this->keep('proxy', ['source' => $sign, 'at' => time()]);
					$this->note(
						'proxy_seen',
						'proxy_seen',
						['detail' => ['source' => $sign, 'remote' => $at['remote']]],
						$at,
						$who,
						false
					);
				}
			}

			// The session of somebody who was signed in before Watch came is no new sign-in.
			if (!$this->before($token)) {
				$this->note('login', 'login|' . $token, ['detail' => ['remote' => $at['remote']]], $at, $who, false);
			}

			$this->knownAddress($who, $at);

			return;
		}

		$here = $this->net($at['ip']);

		foreach ($mark['places'] as $place) {
			if ($this->net((string) $place) === $here) {
				return;
			}
		}

		$unsure = $this->unsure();

		$this->note(
			'session_moved',
			'session_moved|' . $token . '|' . $here,
			[
				'detail' => [
					'first' => $this->plain(substr((string) $mark['places'][0], 0, 45)),
					'remote' => $at['remote'],
					'unsure' => $unsure ? 1 : 0,
					'header' => $unsure ? $this->headerSeen() : ''
				]
			],
			$at,
			$who,
			true
		);

		// Written into the session so that the same move is told once. The address is not added to
		// the user's known addresses: a thief's address must stay unknown.
		if (count($mark['places']) < 8) {
			$mark['places'][] = $at['ip'];

			$this->session->data[self::MARK] = $mark;
		}
	}

	// The header of this request that such services write, by its name, or ''.
	private function headerSeen() {
		return self::headerName($this->proxySign());
	}

	// Store Guard left its note in this session.
	private function before($token) {
		$mark = isset($this->session->data['webguard_store_guard'])
			? $this->session->data['webguard_store_guard']
			: null;

		return is_array($mark) && isset($mark['token']) && $mark['token'] === $token;
	}

	// The session that installs Watch is known from the start.
	public function adopt() {
		$this->side = 'admin';
		$user = $this->registry->get('user');

		if (
			$user &&
			$user->isLogged() &&
			!empty($this->session->data['user_token']) &&
			is_string($this->session->data['user_token']) &&
			!isset($this->session->data[self::MARK])
		) {
			$at = $this->address();
			$this->session->data[self::MARK] = [
				'user_id' => (int) $user->getId(),
				'token' => sha1($this->session->data['user_token']),
				'places' => [$at['ip']],
				'since' => time(),
				'source' => $this->source()
			];
			$this->knownAddress($this->who(), $at, true);
		}
	}

	/**
	 * A sign-in form was sent with this request, and nobody is signed in.
	 */
	private function signInSent() {
		$method = isset($this->request->server['REQUEST_METHOD']) ? $this->request->server['REQUEST_METHOD'] : '';

		if ($method != 'POST' || !isset($this->request->post['username']) || !isset($this->request->post['password'])) {
			return false;
		}

		$user = $this->registry->get('user');

		return !($user && $user->isLogged());
	}

	/**
	 * Counted by sender and hour. What was typed is not kept: people type passwords into the
	 * name box by mistake.
	 */
	private function failedSignIn() {
		$at = $this->address();
		$who = ['id' => 0, 'name' => ''];

		$this->note(
			'login_failed',
			'login_failed|' . $at['ip'] . '|' . date('YmdH'),
			['route' => 'common/login', 'detail' => ['remote' => $at['remote']]],
			$at,
			$who,
			false
		);

		if ($this->many) {
			$at = ['ip' => '', 'remote' => ''];
		}

		$total = $this->db->query(
			'SELECT SUM(hits) AS total FROM ' .
				$this->table('event') .
				" WHERE kind = 'login_failed' AND ip = '" .
				$this->db->escape($at['ip']) .
				"' AND last_seen > DATE_SUB('" .
				date('Y-m-d H:i:s') .
				"', INTERVAL 1 HOUR)"
		);

		if ((int) $total->row['total'] >= self::BURST_LOGIN) {
			$this->note(
				'login_burst',
				'login_burst|' . $at['ip'] . '|' . date('YmdH'),
				[
					'route' => 'common/login',
					'hits' => (int) $total->row['total'],
					'detail' => ['remote' => $at['remote']]
				],
				$at,
				$who,
				true
			);
		}
	}

	private function knownAddress($who, $at, $quiet = false) {
		if ($at['ip'] === '') {
			return;
		}

		$net = $this->net($at['ip']);

		$this->db->query(
			'INSERT INTO ' .
				$this->table('address') .
				" SET user_id = '" .
				(int) $who['id'] .
				"', net = '" .
				$this->db->escape($net) .
				"', ip = '" .
				$this->db->escape($at['ip']) .
				"', first_seen = '" .
				date('Y-m-d H:i:s') .
				"', last_seen = '" .
				date('Y-m-d H:i:s') .
				"', times = '1' ON DUPLICATE KEY UPDATE last_seen = '" .
				date('Y-m-d H:i:s') .
				"', times = times + 1, ip = '" .
				$this->db->escape($at['ip']) .
				"'"
		);

		if ($quiet || $this->db->countAffected() != 1) {
			return;
		}

		$others = $this->db->query(
			'SELECT COUNT(*) AS total FROM ' . $this->table('address') . " WHERE user_id = '" . (int) $who['id'] . "'"
		);

		// The very first address of a user only teaches.
		if ((int) $others->row['total'] > 1) {
			$unsure = $this->unsure();

			$this->note(
				'new_address',
				'new_address|' . $who['id'] . '|' . $net,
				[
					'detail' => [
						'remote' => $at['remote'],
						'unsure' => $unsure ? 1 : 0,
						'header' => $unsure ? $this->headerSeen() : ''
					]
				],
				$at,
				$who,
				true
			);
		}
	}

	// ---------------------------------------------------------------- strong actions in the admin

	private function strongAction() {
		$route = $this->route;
		$method = isset($this->request->server['REQUEST_METHOD']) ? $this->request->server['REQUEST_METHOD'] : '';
		$sent = $method == 'POST';
		$what = '';
		$alert = true;
		$name = '';

		$always = [
			'marketplace/installer/upload' => 'upload',
			'marketplace/install/move' => 'files_written',
			'marketplace/install/xml' => 'modification_added',
			'marketplace/install/uninstall' => 'extension_files_removed',
			'marketplace/marketplace/download' => 'marketplace_download',
			'marketplace/modification/delete' => 'modification_deleted',
			'marketplace/event/enable' => 'event_switched',
			'marketplace/event/disable' => 'event_switched',
			'marketplace/event/delete' => 'event_switched',
			'design/theme/save' => 'theme_saved',
			'design/theme/reset' => 'theme_saved',
			'tool/backup/import' => 'backup_import',
			'tool/backup/export' => 'backup_export',
			'common/security/move' => 'storage_moved'
		];

		$listed = [
			'marketplace/modification/refresh' => 'modification_refresh',
			'marketplace/modification/clear' => 'modification_refresh',
			'marketplace/modification/enable' => 'modification_switched',
			'marketplace/modification/disable' => 'modification_switched'
		];

		$forms = [
			'user/user/add' => 'user_form',
			'user/user/edit' => 'user_form',
			'user/user/delete' => 'user_form',
			'user/user_permission/add' => 'group_form',
			'user/user_permission/edit' => 'group_form',
			'user/user_permission/delete' => 'group_form',
			'user/api/add' => 'api_form',
			'user/api/edit' => 'api_form',
			'user/api/delete' => 'api_form'
		];

		if (isset($always[$route])) {
			$name = $always[$route];
		} elseif (isset($listed[$route])) {
			$name = $listed[$route];
			$alert = false;
		} elseif ($sent && isset($forms[$route])) {
			$name = $forms[$route];
		} elseif ($sent && $route == 'setting/setting') {
			$name = 'settings_saved';
			$alert = false;
		} elseif (preg_match('/^extension\/extension\/[a-z_]+\/(install|uninstall)$/', $route, $match)) {
			$name = 'extension_' . $match[1];
		} else {
			return;
		}

		if (
			$name == 'upload' &&
			isset($this->request->files['file']['name']) &&
			is_string($this->request->files['file']['name'])
		) {
			$what = $this->request->files['file']['name'];
		} elseif (
			($name == 'extension_install' || $name == 'extension_uninstall') &&
			isset($this->request->get['extension']) &&
			is_string($this->request->get['extension'])
		) {
			$what = $this->request->get['extension'];
		} elseif (
			$name == 'theme_saved' &&
			isset($this->request->get['path']) &&
			is_string($this->request->get['path'])
		) {
			$what = $this->request->get['path'];
		} elseif (
			$name == 'user_form' &&
			isset($this->request->post['username']) &&
			is_string($this->request->post['username'])
		) {
			$what = $this->request->post['username'];
		} elseif (
			($name == 'group_form' || $name == 'api_form') &&
			isset($this->request->post['name']) &&
			is_string($this->request->post['name'])
		) {
			$what = $this->request->post['name'];
		}

		// The guard's own uninstall is told by the uninstall itself.
		if ($name == 'extension_uninstall' && $what == 'webguard_watch_studio') {
			return;
		}

		// OpenCart's Installer asks for these two steps with every package. A modification is added
		// only when the unpacked package holds an install.xml, and files are written only when it
		// holds a folder "upload". So each is written down only then.
		if ($name == 'modification_added' || $name == 'files_written') {
			$install =
				$this->session && isset($this->session->data['install']) && is_string($this->session->data['install'])
					? $this->session->data['install']
					: '';

			if ($install === '' || !preg_match('/^[A-Za-z0-9]+$/', $install) || !defined('DIR_UPLOAD')) {
				return;
			}

			if ($name == 'modification_added' && !is_file(DIR_UPLOAD . 'tmp-' . $install . '/install.xml')) {
				return;
			}

			if ($name == 'files_written' && !is_dir(DIR_UPLOAD . 'tmp-' . $install . '/upload')) {
				return;
			}
		}

		// Only what OpenCart will do. A stranger who calls such an address is sent to the sign-in page, and nothing happens.
		$user = $this->registry->get('user');
		$token = isset($this->request->get['user_token']) ? $this->request->get['user_token'] : '';

		if (
			!$user ||
			!$user->isLogged() ||
			empty($this->session->data['user_token']) ||
			$token !== $this->session->data['user_token'] ||
			!$user->hasPermission(
				'modify',
				implode('/', array_slice(explode('/', $route), 0, strpos($route, 'extension/extension/') === 0 ? 3 : 2))
			)
		) {
			return;
		}

		$what = $this->plain(substr(html_entity_decode($what, ENT_QUOTES, 'UTF-8'), 0, 80));
		$at = $this->address();
		$who = $this->who();

		$this->note(
			'action',
			implode('|', ['action', $name, $who['id'], $at['ip'], $what, date('YmdHi')]),
			['name' => $name, 'detail' => ['what' => $what, 'remote' => $at['remote']]],
			$at,
			$who,
			$alert
		);
	}

	private static function actionText($name) {
		$texts = [
			'upload' => 'the upload of an extension package in the Installer',
			'files_written' => 'the files of an uploaded extension to be written into the store',
			'modification_added' => 'a modification from an uploaded extension to be added',
			'extension_files_removed' => 'the files of an extension to be removed in the Installer',
			'marketplace_download' => 'the download of an extension from the marketplace into the store',
			'modification_deleted' => 'a modification to be deleted',
			'modification_refresh' => 'the modifications to be refreshed or cleared',
			'modification_switched' => 'a modification to be switched on or off',
			'event_switched' => 'an event to be switched on, off or deleted',
			'theme_saved' => 'a theme file to be saved in the theme editor',
			'backup_import' => 'a file to be imported into the database',
			'backup_export' => 'the download of the database',
			'storage_moved' => 'the storage folder to be moved',
			'user_form' => 'an administrator to be added, changed or deleted',
			'group_form' => 'a user group to be added, changed or deleted',
			'api_form' => 'an API user to be added, changed or deleted',
			'settings_saved' => 'the store settings to be saved',
			'extension_install' => 'an extension to be installed',
			'extension_uninstall' => 'an extension to be uninstalled'
		];

		return isset($texts[$name]) ? $texts[$name] : $name;
	}

	// ---------------------------------------------------------------- after the page

	private function databaseError() {
		$error = error_get_last();

		if (!is_array($error) || !in_array($error['type'], [E_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
			return;
		}

		$message = (string) $error['message'];

		if (strpos($message, 'Error No:') === false && stripos($message, 'SQL syntax') === false) {
			return;
		}

		// Only the database's own words and number are kept. The question that failed can hold customer data.
		$words = $message;
		$cut = strpos($words, 'Error No:');

		if ($cut !== false) {
			$words = substr($words, 0, $cut + 9) . ' ' . (int) trim(substr($words, $cut + 9, 8));
		}

		$words = $this->plain(substr(strip_tags(str_replace('<br />', ' ', $words)), 0, 200));
		// Who met the error in the storefront is a visitor like any other, so no address is kept.
		$at = $this->side == 'admin' ? $this->address() : ['ip' => '', 'remote' => ''];
		$who = $this->who();

		$this->note(
			'db_error',
			implode('|', ['db_error', $this->side, $this->route, $at['ip'], date('YmdH')]),
			['detail' => ['words' => $words, 'remote' => $at['remote']]],
			$at,
			$who,
			false
		);

		$total = $this->db->query(
			'SELECT SUM(hits) AS total FROM ' .
				$this->table('event') .
				" WHERE kind = 'db_error' AND last_seen > DATE_SUB('" .
				date('Y-m-d H:i:s') .
				"', INTERVAL 10 MINUTE)"
		);

		if ((int) $total->row['total'] >= self::BURST_ERRORS) {
			$this->note(
				'db_burst',
				'db_burst|' . date('YmdH') . '|' . (int) (date('i') / 10),
				['side' => '', 'route' => '', 'hits' => (int) $total->row['total']],
				['ip' => '', 'remote' => ''],
				['id' => 0, 'name' => ''],
				true
			);
		}
	}

	private function maybeSlice() {
		$stored = $this->config->get(self::CODE . '_next');
		$now = time();

		if ($stored === null) {
			return;
		}

		$due = (int) $stored <= $now;

		// In the storefront a slice rides only on a plain page view, never on the way to a payment.
		if ($due && $this->side == 'catalog') {
			$method = isset($this->request->server['REQUEST_METHOD']) ? $this->request->server['REQUEST_METHOD'] : '';

			if (
				$method != 'GET' ||
				preg_match('/^(checkout|api|extension\/payment|extension\/total|extension\/shipping)\//', $this->route)
			) {
				$due = false;
			}
		}

		if ($due) {
			// One request gets the slice: the one whose update finds the old value still there.
			$this->db->query(
				'UPDATE `' .
					DB_PREFIX .
					"setting` SET `value` = '" .
					(int) ($now + self::SLICE_EVERY) .
					"' WHERE `code` = '" .
					self::CODE .
					"' AND `key` = '" .
					self::CODE .
					"_next' AND `value` = '" .
					$this->db->escape((string) $stored) .
					"'"
			);

			$due = $this->db->countAffected() == 1;
		}

		if ($due) {
			$this->release();
			$this->slice($this->side == 'admin' ? 0.5 : 0.15);

			return;
		}

		// Something worth an email was just written down. Its email does not wait for the next slice.
		// (It used to take the slice with it, and lost it when another slice had been given out in
		// the same second.)
		if (self::$alerted) {
			$this->release();

			// The users are looked at first. An email about the form that adds an administrator then
			// also says that the new administrator is in the database.
			if ($this->on('users')) {
				$this->users();
			}

			$this->core->tell();
		}
	}

	/**
	 * Lets the page go out to the visitor before the slice starts.
	 */
	private function release() {
		ignore_user_abort(true);

		while (ob_get_level() > 0) {
			if (!ob_end_flush()) {
				break;
			}
		}

		flush();

		if (function_exists('fastcgi_finish_request')) {
			fastcgi_finish_request();
		}
	}

	private function left() {
		return microtime(true) - $this->started < $this->budget;
	}

	// ---------------------------------------------------------------- users

	private function usersNow() {
		$now = [];
		$query = $this->db->query('SELECT * FROM `' . DB_PREFIX . 'user`');

		foreach ($query->rows as $row) {
			$now['u' . (int) $row['user_id']] = [
				'n' => $this->plain(substr((string) $row['username'], 0, 64)),
				'g' => (int) $row['user_group_id'],
				's' => (int) $row['status'],
				'p' => sha1($row['password'] . '|' . (isset($row['salt']) ? $row['salt'] : '')),
				'e' => sha1(strtolower((string) $row['email']))
			];
		}

		$query = $this->db->query('SELECT user_group_id, name, permission FROM `' . DB_PREFIX . 'user_group`');

		foreach ($query->rows as $row) {
			[$core, $modules] = $this->rights((string) $row['permission']);
			$now['g' . (int) $row['user_group_id']] = [
				'n' => $this->plain(substr((string) $row['name'], 0, 64)),
				'p' => sha1((string) $row['permission']),
				'c' => $core,
				'm' => $modules
			];
		}

		$installed = [];

		foreach (
			$this->db->query('SELECT DISTINCT type, `code` FROM `' . DB_PREFIX . 'extension` ORDER BY type, `code`')
				->rows
			as $row
		) {
			$installed[] = $this->plain($row['type'] . '/' . $row['code']);
		}

		$now['x'] = $installed;

		return $now;
	}

	// The rights of a user group in two parts: those of OpenCart as one mark, those of single modules by name.
	// OpenCart writes a right again with each install, so the same right twice is the same.
	private function rights($text) {
		$all = json_decode($text, true);
		$core = [];
		$modules = [];

		foreach (['access', 'modify'] as $way) {
			foreach (isset($all[$way]) && is_array($all[$way]) ? $all[$way] : [] as $route) {
				if (is_string($route) && preg_match('~^extension/(?!extension/)[a-z_]+/[A-Za-z0-9_]+~', $route)) {
					$modules[$way[0] . ':' . $this->plain($route)] = true;
				} else {
					$core[$way . ':' . (is_string($route) ? $route : '?')] = true;
				}
			}
		}

		ksort($core);
		ksort($modules);

		return [sha1(implode('|', array_keys($core))), array_keys($modules)];
	}

	// OpenCart's install writes the right to a module behind the others, once to look and once to change. Taken off again
	// from the end, the rest is the text of before when its mark says so. Then nothing else was changed. Else null.
	private function unwound($id, $mark) {
		$row = $this->db->query(
			'SELECT permission FROM `' . DB_PREFIX . "user_group` WHERE user_group_id = '" . (int) $id . "'"
		)->row;
		$all = $row ? json_decode((string) $row['permission'], true) : null;

		for ($i = 0; $i < 50; $i++) {
			if (!isset($all['access'], $all['modify']) || !is_array($all['access']) || !is_array($all['modify'])) {
				return null;
			}

			$one = array_pop($all['access']);

			if (
				!is_string($one) ||
				$one !== array_pop($all['modify']) ||
				!preg_match('~^extension/(?!extension/)[a-z_]+/[A-Za-z0-9_]+$~D', $one)
			) {
				return null;
			}

			$text = json_encode($all);

			if (sha1($text) === $mark) {
				return $this->rights($text);
			}
		}

		return null;
	}

	// The modules of today's line, with the new ones.
	private function modulesToday($bucket, $added) {
		$row = $this->db->query(
			'SELECT detail FROM ' . $this->table('event') . " WHERE bucket = '" . sha1($bucket) . "'"
		)->row;
		$kept = $row ? json_decode($row['detail'], true) : [];
		$list = isset($kept['list']) && is_array($kept['list']) ? array_flip($kept['list']) : [];

		foreach ($added as $right) {
			$list[implode('/', array_slice(explode('/', substr($right, 2)), 1, 2))] = true;
		}

		return array_slice(array_keys($list), 0, 100);
	}

	// What became of the rights of a group: '' nothing, 'modules' rights to modules just installed, 'fewer' rights to modules less, or 'rights'.
	private function rightsChanged($id, $now, $before, $newly, $installed, &$added) {
		$added = [];

		if (!isset($before['p']) || $before['p'] === $now['p']) {
			return '';
		}

		// Kept by a version that did not keep the rights in parts.
		if (!isset($before['c'], $before['m']) || !is_array($before['m'])) {
			$was = $this->unwound($id, $before['p']);

			if ($was === null) {
				return 'rights';
			}

			[$before['c'], $before['m']] = $was;
		}

		if ($before['c'] !== $now['c']) {
			return 'rights';
		}

		$added = array_diff($now['m'], $before['m']);

		if (!$added) {
			return array_diff($before['m'], $now['m']) ? 'fewer' : '';
		}

		$lately = $this->lately(['extension_install']);

		foreach ($added as $right) {
			$part = explode('/', substr($right, 2));

			if (!in_array($part[1] . '/' . $part[2], $lately ? $installed : $newly, true)) {
				return 'rights';
			}
		}

		return 'modules';
	}

	private function users() {
		$now = $this->usersNow();
		$before = $this->state('users');

		if (!is_array($before)) {
			$this->keep('users', $now);

			return;
		}

		if ($before == $now) {
			return;
		}

		$nobody = ['id' => 0, 'name' => ''];
		$nowhere = ['ip' => '', 'remote' => ''];
		$labels = ['n' => 'name', 'g' => 'user group', 's' => 'status', 'p' => 'password', 'e' => 'email'];
		$stamp = date('YmdHis');
		$newly = isset($before['x']) && is_array($before['x']) ? array_diff($now['x'], $before['x']) : $now['x'];

		foreach ($now as $key => $one) {
			if ($key === 'x') {
				continue;
			}

			$kind = $key[0] == 'u' ? 'user' : 'group';

			if (!isset($before[$key])) {
				$this->note(
					$kind . '_added',
					$kind . '_added|' . $key . '|' . $stamp,
					['side' => '', 'route' => '', 'name' => $one['n']],
					$nowhere,
					$nobody,
					true
				);

				continue;
			}

			$changed = [];

			foreach ($labels as $field => $label) {
				if ($kind == 'group' && $field == 'p') {
					$how = $this->rightsChanged((int) substr($key, 1), $one, $before[$key], $newly, $now['x'], $added);

					if ($how === 'modules') {
						$this->note(
							'group_modules',
							'group_modules|' . $key . '|' . date('Ymd'),
							[
								'side' => '',
								'route' => '',
								'name' => $one['n'],
								'detail' => [
									'list' => $this->modulesToday('group_modules|' . $key . '|' . date('Ymd'), $added)
								]
							],
							$nowhere,
							$nobody,
							false
						);
					} elseif ($how === 'fewer') {
						$this->note(
							'group_modules',
							'group_fewer|' . $key . '|' . date('Ymd'),
							['side' => '', 'route' => '', 'name' => $one['n'], 'detail' => ['gone' => 1]],
							$nowhere,
							$nobody,
							false
						);
					} elseif ($how === 'rights') {
						$changed[] = 'rights';
					}

					continue;
				}

				if (isset($one[$field]) && (!isset($before[$key][$field]) || $before[$key][$field] != $one[$field])) {
					$changed[] = $label;
				}
			}

			if ($changed) {
				$this->note(
					$kind . '_changed',
					$kind . '_changed|' . $key . '|' . $stamp,
					['side' => '', 'route' => '', 'name' => $one['n'], 'detail' => ['changed' => $changed]],
					$nowhere,
					$nobody,
					true
				);
			}
		}

		foreach ($before as $key => $one) {
			if (!isset($now[$key]) && is_array($one) && isset($one['n'])) {
				$kind = $key[0] == 'u' ? 'user' : 'group';

				$this->note(
					$kind . '_gone',
					$kind . '_gone|' . $key . '|' . $stamp,
					['side' => '', 'route' => '', 'name' => isset($one['n']) ? $one['n'] : ''],
					$nowhere,
					$nobody,
					true
				);
			}
		}

		$this->keep('users', $now);
	}

	// ---------------------------------------------------------------- files

	private function root() {
		return rtrim(str_replace('\\', '/', dirname(rtrim(str_replace('\\', '/', DIR_SYSTEM), '/'))), '/');
	}

	private function storage() {
		return rtrim(str_replace('\\', '/', defined('DIR_STORAGE') ? DIR_STORAGE : DIR_SYSTEM . 'storage/'), '/');
	}

	private function pictureFolder() {
		return rtrim(str_replace('\\', '/', DIR_IMAGE), '/');
	}

	private function relative($path, $root) {
		if (strpos($path, $root . '/') === 0) {
			$path = substr($path, strlen($root) + 1);
		} elseif ($path === $root) {
			$path = '';
		}

		return $this->plain(substr($path, 0, 600));
	}

	private function skipped($dir) {
		if ($dir === $this->pictureFolder()) {
			return true;
		}

		$storage = $this->storage();

		foreach (['cache', 'logs', 'session', 'upload', 'download', 'backup'] as $inner) {
			if ($dir === $storage . '/' . $inner) {
				return true;
			}
		}

		return in_array(basename($dir), ['.git', '.svn', 'node_modules'], true);
	}

	private function program($name) {
		$name = strtolower($name);

		if (
			$name === '.htaccess' ||
			$name === '.user.ini' ||
			$name === 'php.ini' ||
			substr($name, -10) === '.ocmod.xml'
		) {
			return true;
		}

		$dot = strrpos($name, '.');

		if ($dot === false) {
			return false;
		}

		return in_array(
			substr($name, $dot + 1),
			['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht', 'inc', 'twig', 'tpl', 'js'],
			true
		);
	}

	private function files($eager) {
		$walk = $this->state('walk');
		$root = $this->root();

		if (!is_array($walk) || !isset($walk['phase'])) {
			$walk = [
				'pass' => 0,
				'phase' => 'rest',
				'queue' => [],
				'learned' => 0,
				'telling' => 0,
				'finished' => 0,
				'seen' => 0,
				'total' => 0
			];
		}

		$new = [];
		$changed = [];
		$gone = [];

		if (
			$walk['phase'] == 'rest' &&
			($eager || !$walk['finished'] || time() - (int) $walk['finished'] >= self::WALK_EVERY)
		) {
			$walk['pass'] = (int) $walk['pass'] + 1;
			$walk['phase'] = 'code';
			// Every file was looked at since the look before this one began.
			$walk['from'] = isset($walk['began'])
				? (int) $walk['began']
				: ((int) $walk['finished']
					? (int) $walk['finished'] - 3600
					: 0);
			$walk['began'] = time();
			$walk['telling'] = $walk['learned'] ? 1 : 0;
			$walk['seen'] = 0;
			$walk['queue'] = [$root];

			// A storage folder outside the store: the modified copies and the libraries in it run as well.
			if (strpos($this->storage() . '/', $root . '/') !== 0) {
				$walk['queue'][] = $this->storage() . '/modification';
				$walk['queue'][] = $this->storage() . '/vendor';
			}
		}

		while ($walk['phase'] == 'code' && $walk['queue'] && $this->left()) {
			$this->folder(array_pop($walk['queue']), $root, $walk, $new, $changed, $gone);
		}

		if ($walk['phase'] == 'code' && !$walk['queue']) {
			// The walk is through. What it did not meet is gone, whole folders included.
			$query = $this->db->query(
				'SELECT path FROM ' .
					$this->table('file') .
					" WHERE kind = 'code' AND pass < '" .
					(int) $walk['pass'] .
					"' LIMIT 500"
			);

			foreach ($query->rows as $row) {
				$gone[] = $row['path'];
			}

			$this->db->query(
				'DELETE FROM ' . $this->table('file') . " WHERE kind = 'code' AND pass < '" . (int) $walk['pass'] . "'"
			);

			$walk['total'] = (int) $walk['seen'];

			if (!$walk['learned']) {
				$walk['learned'] = time();

				$this->note(
					'learned',
					'learned|' . $walk['learned'],
					['side' => '', 'route' => '', 'detail' => ['total' => $walk['total']]],
					['ip' => '', 'remote' => ''],
					['id' => 0, 'name' => ''],
					false
				);
			}

			$walk['phase'] = 'pictures';
			$walk['queue'] = [$this->pictureFolder()];
			$walk['looking'] = time();

			unset($walk['at']);

			$this->picturesKnown();
		}

		while ($walk['phase'] == 'pictures' && $walk['queue'] && $this->left()) {
			$this->pictures(array_pop($walk['queue']), $root, $walk);
		}

		if ($walk['phase'] == 'pictures' && !$walk['queue']) {
			$walk['phase'] = 'rest';
			$walk['finished'] = time();

			// From the next look on, a picture is opened only when it was written after this look began.
			$walk['looked'] = isset($walk['looking']) ? (int) $walk['looking'] : time();
		}

		if ($walk['telling']) {
			$nowhere = ['ip' => '', 'remote' => ''];
			$nobody = ['id' => 0, 'name' => ''];
			$stamp = date('YmdHis') . '|' . mt_rand();

			foreach (['files_new' => $new, 'files_changed' => $changed, 'files_gone' => $gone] as $kind => $list) {
				$known = $list ? $this->expected($kind, $list, isset($walk['from']) ? (int) $walk['from'] : 0) : [];

				foreach ([0, 11, 12, 13] as $is) {
					$part = array_keys($known, $is, true);

					if ($part) {
						$this->note(
							$kind,
							$kind . '|' . (int) $is . '|' . $stamp,
							[
								'side' => '',
								'route' => '',
								'detail' => [
									'total' => count($part),
									'list' => array_slice($part, 0, 20),
									'known' => $is
								]
							],
							$nowhere,
							$nobody,
							true,
							$is > 0
						);
					}
				}
			}
		}

		$this->keep('walk', $walk);
	}

	// When an administrator asked for one of these, since then, by default in the last half hour.
	private function times($names, $from) {
		$list = [];
		$out = [];

		foreach ($names as $name) {
			$list[] = "'" . $this->db->escape($name) . "'";
		}

		foreach (
			$this->db->query(
				'SELECT first_seen, last_seen FROM ' .
					$this->table('event') .
					" WHERE kind = 'action' AND name IN (" .
					implode(',', $list) .
					") AND last_seen > '" .
					date('Y-m-d H:i:s', $from) .
					"' ORDER BY event_id DESC LIMIT 200"
			)->rows
			as $row
		) {
			$out[] = [strtotime($row['first_seen']), strtotime($row['last_seen'])];
		}

		return $out;
	}

	private function lately($names) {
		return (bool) $this->times($names, time() - 1800);
	}

	/**
	 * Which of these files OpenCart itself wrote or removed since the look before ($from): files of a package that an
	 * administrator installed, and the modified copies after a refresh. A look goes on in slices, and on a quiet store
	 * it can take hours, so the time of the file itself is compared and not the time of the look. A file that was written
	 * again after its package was installed is a sign, also when the package brought it. What is expected is written
	 * down like all others and needs nobody.
	 */
	private function expected($kind, $list, $from) {
		$out = array_fill_keys($list, 0);
		$from = min(time() - 1800, $from > 0 ? $from : time());

		if ($kind === 'files_gone') {
			return $this->times(['extension_files_removed'], $from) ? array_fill_keys($list, 13) : $out;
		}

		$root = $this->root();
		$written = [];
		clearstatcache();

		foreach ($list as $path) {
			$stat = @stat(preg_match('~^(/|[A-Za-z]:/)~', $path) ? $path : $root . '/' . $path);
			$written[$path] = is_array($stat) ? max((int) $stat['mtime'], (int) $stat['ctime']) : PHP_INT_MAX;
		}

		// Watch that was itself installed since then saw nothing of that upload.
		if ($this->times(['files_written'], $from) || (int) $this->core->setting('since') > $from) {
			// The database can have another clock.
			$shift = strtotime($this->db->query('SELECT NOW() AS t')->row['t']) - time();

			foreach (array_chunk($list, 200) as $chunk) {
				$names = [];

				foreach ($chunk as $path) {
					$names[] = "'" . $this->db->escape($path) . "'";
				}

				foreach (
					$this->db->query(
						'SELECT path, MAX(date_added) AS added FROM `' .
							DB_PREFIX .
							'extension_path` WHERE path IN (' .
							implode(',', $names) .
							") AND date_added > '" .
							date('Y-m-d H:i:s', $from + $shift) .
							"' GROUP BY path"
					)->rows
					as $row
				) {
					if (
						isset($written[$row['path']]) &&
						$written[$row['path']] <= strtotime($row['added']) - $shift + 60
					) {
						$out[$row['path']] = 11;
					}
				}
			}
		}

		$copies = $this->relative($this->storage() . '/modification', $root) . '/';
		$refreshed = $this->times(
			['modification_refresh', 'modification_switched', 'modification_added', 'modification_deleted'],
			$from
		);

		foreach ($list as $path) {
			foreach ($out[$path] || strpos($path, $copies) !== 0 ? [] : $refreshed as $time) {
				if ($written[$path] >= $time[0] - 5 && $written[$path] <= $time[1] + 900) {
					$out[$path] = 12;
				}
			}
		}

		return $out;
	}

	private function folder($dir, $root, &$walk, &$new, &$changed, &$gone) {
		$entries = is_dir($dir) ? scandir($dir) : false;

		if ($entries === false) {
			return;
		}

		$files = [];

		foreach ($entries as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			$full = $dir . '/' . $entry;

			if (is_link($full)) {
				continue;
			}

			if (is_dir($full)) {
				if (!$this->skipped($full)) {
					$walk['queue'][] = $full;
				}

				continue;
			}

			if ($this->program($entry)) {
				$files[$this->relative($full, $root)] = [(int) filesize($full), (int) filemtime($full)];
			}
		}

		$folder = sha1($this->relative($dir, $root));
		$known = [];
		$query = $this->db->query(
			'SELECT path, size, mtime FROM ' .
				$this->table('file') .
				" WHERE dir_hash = '" .
				$folder .
				"' AND kind = 'code'"
		);

		foreach ($query->rows as $row) {
			$known[$row['path']] = $row;
		}

		$insert = [];

		foreach ($files as $path => $stat) {
			if (!isset($known[$path])) {
				$insert[] =
					"('" .
					sha1($path) .
					"', '" .
					$folder .
					"', '" .
					$this->db->escape($path) .
					"', '" .
					$stat[0] .
					"', '" .
					$stat[1] .
					"', '" .
					(int) $walk['pass'] .
					"', 'code')";
				$new[] = $path;

				continue;
			}

			if ((int) $known[$path]['size'] != $stat[0] || (int) $known[$path]['mtime'] != $stat[1]) {
				$this->db->query(
					'UPDATE ' .
						$this->table('file') .
						" SET size = '" .
						$stat[0] .
						"', mtime = '" .
						$stat[1] .
						"' WHERE path_hash = '" .
						sha1($path) .
						"'"
				);

				$changed[] = $path;
			}

			unset($known[$path]);
		}

		foreach (array_chunk($insert, 200) as $chunk) {
			$this->db->query(
				'REPLACE INTO ' .
					$this->table('file') .
					' (path_hash, dir_hash, path, size, mtime, pass, kind) VALUES ' .
					implode(', ', $chunk)
			);
		}

		// What the table knows in this folder and the folder no longer holds.
		if ($known) {
			$hashes = [];

			foreach ($known as $path => $row) {
				$gone[] = $path;
				$hashes[] = "'" . sha1($path) . "'";
			}

			$this->db->query(
				'DELETE FROM ' . $this->table('file') . ' WHERE path_hash IN (' . implode(', ', $hashes) . ')'
			);
		}

		if ($files) {
			$this->db->query(
				'UPDATE ' .
					$this->table('file') .
					" SET pass = '" .
					(int) $walk['pass'] .
					"' WHERE dir_hash = '" .
					$folder .
					"' AND kind = 'code'"
			);
		}

		$walk['seen'] = (int) $walk['seen'] + count($files);
	}

	/**
	 * The picture folder is looked through for files that can run, by their names, and for files
	 * with the name of a picture that hold program code. Pictures are not written down.
	 *
	 * A folder can hold hundreds of thousands of pictures. So the look stops when the slice's time
	 * is used up, keeps the name it stopped at, and goes on behind it in the next slice.
	 */
	private function pictures($dir, $root, &$walk) {
		$entries = is_dir($dir) ? scandir($dir, 2) : false;

		if ($entries === false) {
			return;
		}

		// By the bytes of the names, the same on every server, so that "behind this name" means one thing.
		sort($entries, SORT_STRING);

		$after =
			isset($walk['at']) && is_array($walk['at']) && isset($walk['at']['dir']) && $walk['at']['dir'] === $dir
				? (string) $walk['at']['after']
				: null;
		$since = isset($walk['looked']) ? (int) $walk['looked'] - 5 : 0;
		$done = 0;
		$last = '';

		// Reading the names of a very large folder can use up a slice by itself. So each call works
		// on for at least a tenth of a second, or it would never get through such a folder.
		$floor = microtime(true) + 0.1;

		unset($walk['at']);

		foreach ($entries as $entry) {
			if ($entry === '.' || $entry === '..' || ($after !== null && strcmp($entry, $after) <= 0)) {
				continue;
			}

			if (++$done % 40 == 0 && !$this->left() && microtime(true) > $floor) {
				$walk['at'] = ['dir' => $dir, 'after' => $last];
				$walk['queue'][] = $dir;

				return;
			}

			$last = $entry;
			$lower = strtolower($entry);
			$full = $dir . '/' . $entry;

			if (
				preg_match('/\.(php[0-9]?|phtml|phps|phar|pht|inc|cgi|pl|py|sh)(\.|$)/', $lower) ||
				$lower === '.user.ini'
			) {
				if (is_file($full)) {
					$this->pictureProgram($full, $dir, $root, $walk, false);

					continue;
				}
			}

			// A file with the name of a picture is opened, and its beginning and its end are read.
			if (preg_match('/\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?)$/', $lower)) {
				$mark = $this->hiddenCode($full, $since);

				if ($mark) {
					$this->pictureProgram($full, $dir, $root, $walk, $mark);
				}

				continue;
			}

			// A name that ends like another plain file is not asked about any further.
			if (preg_match('/\.(pdf|txt|css|csv|zip|mp4|webm|woff2?|ttf|eot|json|xml|html?)$/', $lower)) {
				continue;
			}

			if (!is_link($full) && is_dir($full)) {
				$walk['queue'][] = $full;
			}
		}
	}

	private function pictureProgram($full, $dir, $root, &$walk, $hidden) {
		$path = $this->relative($full, $root);

		$this->db->query(
			'INSERT IGNORE INTO ' .
				$this->table('file') .
				" SET path_hash = '" .
				sha1($path) .
				"', dir_hash = '" .
				sha1($this->relative($dir, $root)) .
				"', path = '" .
				$this->db->escape($path) .
				"', size = '" .
				(int) filesize($full) .
				"', mtime = '" .
				(int) filemtime($full) .
				"', pass = '" .
				(int) $walk['pass'] .
				"', kind = 'picture'"
		);

		if ($this->db->countAffected() == 1) {
			// Told at first sight, also while the guard is still learning: it does not belong there.
			$this->note(
				'picture_program',
				'picture_program|' . $path,
				[
					'side' => '',
					'route' => '',
					'name' => $path,
					'detail' => $hidden ? ['hidden' => 1, 'mark' => $hidden] : []
				],
				['ip' => '', 'remote' => ''],
				['id' => 0, 'name' => ''],
				true
			);
		}
	}

	/**
	 * Does a file with the name of a picture hold program code? Its first and its last 4,096 bytes
	 * are read, which is where such code is put: a program file under another name begins with
	 * it, and code that rides on a real picture is hung on behind it or sits in the notes at its
	 * start. A file that was not written since the last look is not opened again.
	 */
	private function hiddenCode($full, $since) {
		$stat = @stat($full);

		if (!is_array($stat) || empty($stat['size']) || ($stat['mode'] & 0170000) != 0100000) {
			return false;
		}

		if ($since > 0 && max((int) $stat['mtime'], (int) $stat['ctime']) < $since) {
			return false;
		}

		$handle = @fopen($full, 'rb');

		if (!$handle) {
			return false;
		}

		$text = (string) fread($handle, 4096);

		if ((int) $stat['size'] > 4096) {
			fseek($handle, -min(4096, (int) $stat['size'] - 4096), SEEK_END);

			$text .= "\n" . (string) fread($handle, 4096);
		}

		fclose($handle);

		// The long tag, in any case. Or the short one, which three stray bytes of a real picture can
		// look like: then it has to be followed by the start of a name and by an end within a few
		// words, with no zero byte in between.
		if (stripos($text, '<?php') !== false) {
			return '<?php';
		}

		return preg_match('/<\?=\s*[@$A-Za-z_(\'"`][^\x00]{0,200}?(\?>|;)/', $text) === 1 ? '<?=' : '';
	}

	/**
	 * A program file in the picture folder that was told before and is no longer there.
	 */
	private function picturesKnown() {
		$root = $this->root();
		$query = $this->db->query(
			'SELECT path_hash, path FROM ' . $this->table('file') . " WHERE kind = 'picture' LIMIT 200"
		);

		foreach ($query->rows as $row) {
			if (!$this->there($root . '/' . $row['path'])) {
				$this->db->query(
					'DELETE FROM ' .
						$this->table('file') .
						" WHERE path_hash = '" .
						$this->db->escape($row['path_hash']) .
						"'"
				);

				$this->note(
					'picture_program_gone',
					'picture_program_gone|' . $row['path'] . '|' . date('YmdHis'),
					['side' => '', 'route' => '', 'name' => $row['path']],
					['ip' => '', 'remote' => ''],
					['id' => 0, 'name' => ''],
					false
				);
			}
		}
	}

	// A name that is not plain ASCII was kept with question marks, so it is looked for among the names of its folder.
	private function there($path) {
		if (strpos($path, '?') === false) {
			return is_file($path);
		}

		$at = strrpos($path, '/');
		$dir = substr($path, 0, $at);

		if (strpos($dir, '?') !== false) {
			return true;
		}

		foreach (is_dir($dir) ? scandir($dir) : [] as $entry) {
			if ($this->plain($entry) === substr($path, $at + 1)) {
				return true;
			}
		}

		return false;
	}

	// ---------------------------------------------------------------- emails and housekeeping

	private function prune() {
		$last = (int) $this->state('pruned', 0);

		if (time() - $last < 86400) {
			return;
		}

		$days = (int) $this->config->get(self::CODE . '_keep');

		if ($days < 1 || $days > 365) {
			$days = 30;
		}

		$this->db->query(
			'DELETE FROM ' .
				$this->table('event') .
				" WHERE last_seen < DATE_SUB('" .
				date('Y-m-d H:i:s') .
				"', INTERVAL " .
				$days .
				' DAY)'
		);
		// And never more than so many of what strangers can cause.
		$old = $this->db->query(
			'SELECT last_seen FROM ' .
				$this->table('event') .
				" WHERE kind IN ('number', 'login_failed', 'db_error', 'number_burst', 'login_burst') ORDER BY last_seen DESC LIMIT 50000, 1"
		)->row;

		if ($old) {
			$this->db->query(
				'DELETE FROM ' .
					$this->table('event') .
					" WHERE kind IN ('number', 'login_failed', 'db_error', 'number_burst', 'login_burst') AND last_seen <= '" .
					$this->db->escape($old['last_seen']) .
					"'"
			);
		}

		$this->keep('pruned', time());
	}

	// ---------------------------------------------------------------- small helpers

	private function routeNow() {
		$route =
			isset($this->request->get['route']) && is_string($this->request->get['route'])
				? $this->request->get['route']
				: '';
		$route = preg_replace('/[^a-zA-Z0-9_\/]/', '', $route);

		if ($route === '') {
			$route = $this->side == 'admin' ? 'common/dashboard' : 'common/home';
		}

		return substr($route, 0, 120);
	}

	private function table($name) {
		return $this->core->table($name);
	}

	/**
	 * Text that came from outside, made plain: printable ASCII only, so it can go into a table,
	 * a page and an email without surprises.
	 */
	private function plain($text) {
		return preg_replace('/[^\x20-\x7E]/', '?', (string) $text);
	}
}
