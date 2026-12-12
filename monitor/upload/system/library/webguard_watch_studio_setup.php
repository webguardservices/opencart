<?php
/**
 * Watch Studio: its tables, and what it takes over from version 0.1, Log Studio and Store Guard.
 * Everything here can be done again and again. Nothing is counted twice, and what was deleted in Watch stays deleted.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Watch_Studio_Setup {
	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Watch_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public static function tables() {
		return [
			'hour',
			'page',
			'bot',
			'use',
			'alert',
			'state',
			'lost',
			'redirect',
			'browser',
			'event',
			'file',
			'address',
			'fault',
			'fault_hour'
		];
	}

	public function events() {
		$route = Webguard_Watch_Studio::ROUTE;

		return [
			'webguard_watch_studio_menu' => ['admin/view/common/column_left/before', $route . '/menu', 100],
			'webguard_watch_studio_admin' => ['admin/controller/*/before', $route . '/guardAdmin', -10],
			'webguard_watch_studio_login' => ['admin/controller/common/login/after', $route . '/loginAfter', 0],
			'webguard_watch_studio_note' => ['catalog/controller/*/before', $route . '/note', -10],
			'webguard_watch_studio_lost' => ['catalog/controller/error/not_found/before', $route . '/lost', 0],
			'webguard_watch_studio_script' => ['catalog/view/common/header/after', $route . '/script', 0]
		];
	}

	public function has($table) {
		return (bool) $this->db->query(
			"SHOW TABLES LIKE '" . $this->db->escape(str_replace('_', '\\_', DB_PREFIX . $table)) . "'"
		)->num_rows;
	}

	public function complete() {
		$have = [];

		foreach (
			$this->db->query(
				"SHOW TABLES LIKE '" . $this->db->escape(str_replace('_', '\\_', DB_PREFIX . 'webguard_watch_')) . "%'"
			)->rows
			as $row
		) {
			$have[reset($row)] = true;
		}

		foreach (self::tables() as $name) {
			if (!isset($have[DB_PREFIX . 'webguard_watch_' . $name])) {
				return false;
			}
		}

		return (bool) $this->db->query('SHOW COLUMNS FROM ' . $this->core->table('alert') . " LIKE 'ended'")->num_rows;
	}

	// ---- tables ----

	private function create() {
		$t = function ($name) {
			return 'CREATE TABLE IF NOT EXISTS ' . $this->core->table($name) . ' ';
		};
		$end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
		$bin = $end . ' COLLATE=utf8mb4_bin';
		$this->db->query(
			$t('hour') .
				'(hour DATETIME NOT NULL, kind VARCHAR(8) NOT NULL, n INT NOT NULL, ms BIGINT NOT NULL, slow INT NOT NULL, lost INT NOT NULL, broken INT NOT NULL, PRIMARY KEY (hour, kind))' .
				$end
		);
		$this->db->query(
			$t('page') .
				'(day DATE NOT NULL, page VARCHAR(64) NOT NULL, n INT NOT NULL, ms BIGINT NOT NULL, top INT NOT NULL, broken INT NOT NULL, PRIMARY KEY (day, page))' .
				$end
		);
		$this->db->query(
			$t('bot') .
				'(day DATE NOT NULL, name VARCHAR(40) NOT NULL, kind VARCHAR(8) NOT NULL, n INT NOT NULL, ms BIGINT NOT NULL, lost INT NOT NULL, PRIMARY KEY (day, name))' .
				$end
		);
		$this->db->query(
			$t('use') .
				'(day DATE NOT NULL, name VARCHAR(40) NOT NULL, area VARCHAR(12) NOT NULL, kind VARCHAR(8) NOT NULL, n INT NOT NULL, ms BIGINT NOT NULL, PRIMARY KEY (day, name, area))' .
				$end
		);
		$this->db->query(
			$t('alert') .
				'(alert_id INT NOT NULL AUTO_INCREMENT, kind VARCHAR(8) NOT NULL, day DATE NOT NULL, numbers VARCHAR(255) NOT NULL, seen DATETIME NOT NULL, mailed TINYINT NOT NULL, last DATETIME NULL, ended DATETIME NULL, hits INT NOT NULL DEFAULT 1, back INT NOT NULL DEFAULT 0, overmailed TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (alert_id), KEY kind_seen (kind, seen))' .
				$end
		);
		$this->db->query(
			$t('state') . '(name VARCHAR(64) NOT NULL, value MEDIUMTEXT NOT NULL, PRIMARY KEY (name))' . $end
		);
		$this->db->query(
			$t('lost') .
				"(lost_id INT NOT NULL AUTO_INCREMENT, path VARCHAR(190) NOT NULL, n INT NOT NULL, host VARCHAR(80) NOT NULL DEFAULT '', first DATETIME NOT NULL, last DATETIME NOT NULL, old INT NOT NULL DEFAULT 0, PRIMARY KEY (lost_id), UNIQUE KEY path (path))" .
				$bin
		);
		$this->db->query(
			$t('redirect') .
				'(redirect_id INT NOT NULL AUTO_INCREMENT, path VARCHAR(190) NOT NULL, target VARCHAR(190) NOT NULL, n INT NOT NULL, added DATETIME NOT NULL, last DATETIME NULL, old INT NOT NULL DEFAULT 0, PRIMARY KEY (redirect_id), UNIQUE KEY path (path))' .
				$bin
		);
		$this->db->query(
			$t('browser') .
				'(mark CHAR(32) NOT NULL, text VARCHAR(300) NOT NULL, file VARCHAR(190) NOT NULL, line INT NOT NULL, page VARCHAR(190) NOT NULL, n INT NOT NULL, first DATETIME NOT NULL, last DATETIME NOT NULL, old INT NOT NULL DEFAULT 0, PRIMARY KEY (mark))' .
				$bin
		);
		$this->db->query(
			$t('event') .
				'(event_id INT NOT NULL AUTO_INCREMENT, bucket CHAR(40) NOT NULL, kind VARCHAR(32) NOT NULL, side VARCHAR(8) NOT NULL, route VARCHAR(120) NOT NULL, name VARCHAR(190) NOT NULL, detail TEXT NOT NULL, ip VARCHAR(45) NOT NULL, user_id INT NOT NULL, user_name VARCHAR(64) NOT NULL, hits INT NOT NULL, first_seen DATETIME NOT NULL, last_seen DATETIME NOT NULL, alert TINYINT NOT NULL, told TINYINT NOT NULL, seen TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (event_id), UNIQUE KEY bucket (bucket), KEY kind_seen (kind, last_seen), KEY ip_seen (ip, last_seen), KEY last_seen (last_seen), KEY untold (alert, told))' .
				$end
		);
		$this->db->query(
			$t('file') .
				'(path_hash CHAR(40) NOT NULL, dir_hash CHAR(40) NOT NULL, path VARCHAR(600) NOT NULL, size BIGINT NOT NULL, mtime INT NOT NULL, pass INT NOT NULL, kind VARCHAR(8) NOT NULL, PRIMARY KEY (path_hash), KEY dir_hash (dir_hash), KEY kind_pass (kind, pass))' .
				$end
		);
		$this->db->query(
			$t('address') .
				'(user_id INT NOT NULL, net VARCHAR(45) NOT NULL, ip VARCHAR(45) NOT NULL, first_seen DATETIME NOT NULL, last_seen DATETIME NOT NULL, times INT NOT NULL, PRIMARY KEY (user_id, net))' .
				$end
		);
		$this->db->query(
			$t('fault') .
				'(mark CHAR(32) NOT NULL, level VARCHAR(8) NOT NULL, kind VARCHAR(8) NOT NULL, text VARCHAR(1500) NOT NULL, file VARCHAR(190) NOT NULL, line INT NOT NULL, n INT NOT NULL, first DATETIME NOT NULL, last DATETIME NOT NULL, PRIMARY KEY (mark), KEY first (first))' .
				$bin
		);
		$this->db->query(
			$t('fault_hour') .
				'(hour DATETIME NOT NULL, mark CHAR(32) NOT NULL, n INT NOT NULL, PRIMARY KEY (hour, mark), KEY mark (mark, hour))' .
				$bin
		);

		// Version 0.1 kept short values only.
		$columns = [];

		foreach ($this->db->query('SHOW COLUMNS FROM ' . $this->core->table('state'))->rows as $row) {
			$columns[$row['Field']] = strtolower($row['Type']);
		}

		if ($columns['value'] !== 'mediumtext') {
			$this->db->query(
				'ALTER TABLE ' .
					$this->core->table('state') .
					' MODIFY name VARCHAR(64) NOT NULL, MODIFY value MEDIUMTEXT NOT NULL'
			);
		}

		$this->alterAlert();
	}

	// Version 0.1 kept one line a day. From now on there is one line for one problem.
	private function alterAlert() {
		$have = [];

		foreach ($this->db->query('SHOW COLUMNS FROM ' . $this->core->table('alert'))->rows as $row) {
			$have[] = $row['Field'];
		}

		if (!in_array('ended', $have, true)) {
			$this->db->query(
				'ALTER TABLE ' .
					$this->core->table('alert') .
					' ADD last DATETIME NULL, ADD ended DATETIME NULL, ADD hits INT NOT NULL DEFAULT 1, ADD back INT NOT NULL DEFAULT 0, ADD overmailed TINYINT NOT NULL DEFAULT 0'
			);
			$this->db->query(
				'UPDATE ' . $this->core->table('alert') . ' SET last = seen, ended = seen, overmailed = 1'
			);
		}

		$keys = [];

		foreach ($this->db->query('SHOW INDEX FROM ' . $this->core->table('alert'))->rows as $row) {
			$keys[$row['Key_name']] = true;
		}

		if (isset($keys['one'])) {
			$this->db->query(
				'ALTER TABLE ' .
					$this->core->table('alert') .
					' DROP INDEX one' .
					(isset($keys['kind_seen']) ? '' : ', ADD INDEX kind_seen (kind, seen)')
			);
		}
	}

	// ---- settings ----

	public static function defaults() {
		return [
			'status' => '1',
			'email' => '',
			'count' => '1',
			'lost' => '1',
			'browser' => '0',
			'numbers' => '1',
			'sessions' => '1',
			'actions' => '1',
			'files' => '1',
			'users' => '1',
			'errors' => '1',
			'address' => 'auto',
			'keep' => '30',
			'could' => '1',
			'tidy' => '0',
			'size' => '10',
			'keeplogs' => '180',
			'modes' => '{}',
			'digest' => '',
			'hour' => '7',
			'weekday' => '1',
			'cap' => '5',
			'choices' => '{}',
			'addresses' => '',
			'next' => '0'
		];
	}

	// Installs, brings an older version up to date, and repairs. Says what it took over.
	public function run($alone = false) {
		$this->create();

		// Two pages opened at once bring it up to date once.
		if ($alone && !$this->core->due('setup_lock', 20)) {
			return [];
		}

		$before = (string) $this->core->setting('version');
		$old = $this->config->get(Webguard_Watch_Studio::CODE . '_alerts');

		// Installed again: the settings are as they were.
		$kept = $this->core->data('settings', []);

		foreach (self::defaults() as $key => $value) {
			if ($this->config->get(Webguard_Watch_Studio::CODE . '_' . $key) === null) {
				$this->core->put(
					$key,
					$key !== 'next' && isset($kept[$key]) && is_string($kept[$key]) ? $kept[$key] : $value
				);
			}
		}

		if (strlen((string) $this->core->setting('cron')) !== 32) {
			$this->core->put(
				'cron',
				isset($kept['cron']) && is_string($kept['cron']) && preg_match('/^[0-9a-f]{32}$/D', $kept['cron'])
					? $kept['cron']
					: bin2hex(random_bytes(16))
			);
		}

		if ($kept) {
			$this->core->keep('settings', []);
		}

		// Version 0.2.0 kept the address of a visitor who met a database error.
		if ($before === '0.2.0') {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('event') .
					" SET ip = '', detail = '{}' WHERE kind = 'db_error' AND side = 'catalog'"
			);
		}

		if (!(int) $this->core->setting('since')) {
			$this->core->put('since', (string) time());
		}

		// Version 0.1: who had switched an alert off goes on without it.
		if ($before === '' && is_string($old) && $old !== 'broken,slow,lost,orders,flood,disk') {
			$modes = [];

			foreach (['broken', 'slow', 'lost', 'orders', 'flood', 'disk'] as $kind) {
				$modes[$kind] = in_array($kind, explode(',', $old), true) ? 'now' : 'page';
			}

			$this->core->put('modes', json_encode($modes));
		}

		$took = $this->take();
		$guard = new Webguard_Watch_Studio_Guard($this->registry);
		$this->db->query('INSERT IGNORE INTO ' . $this->core->table('state') . " SET name = 'lock', value = '0'");

		if (!is_array($this->core->data('users'))) {
			$guard->learn();
		}

		$guard->adopt();
		$this->load->model('setting/event');

		foreach ($this->events() as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $event[0], $event[1], 1, $event[2]);
		}

		$this->core->put('version', Webguard_Watch_Studio::VERSION);

		return $took;
	}

	// What Watch has gathered, the redirects and the settings stay. Nothing of it is in use until it is installed again.
	public function remove() {
		$kept = [];

		foreach (array_merge(array_keys(self::defaults()), ['cron']) as $key) {
			$kept[$key] = (string) $this->core->setting($key);
		}

		// OpenCart has taken the settings out of the database by now. This request still knows them.
		Webguard_Watch_Studio::quietly(function () use ($kept) {
			try {
				$this->core->keep('settings', $kept);
			} catch (\Throwable $problem) {
				// A table that is gone keeps nothing.
			}
		});

		$this->load->model('setting/event');

		foreach ($this->events() as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting(Webguard_Watch_Studio::CODE);
	}

	// Everything Watch has gathered, by the owner's own wish. Settings stay, the copy of robots.txt stays, and the
	// limit of emails. What was taken over from older tools is not taken over a second time.
	public function wipe() {
		foreach (
			[
				'hour',
				'page',
				'bot',
				'use',
				'alert',
				'lost',
				'redirect',
				'browser',
				'event',
				'file',
				'address',
				'fault',
				'fault_hour'
			]
			as $name
		) {
			$this->db->query('DELETE FROM ' . $this->core->table($name));
		}

		$this->db->query(
			'DELETE FROM ' .
				$this->core->table('state') .
				" WHERE name IN ('walk', 'users', 'proxy', 'once', 'mutes', 'checked', 'held') OR name LIKE 'visit\\_%'"
		);
		$this->core->put('since', (string) time());
		(new Webguard_Watch_Studio_Guard($this->registry))->learn();
	}

	// ---- taking over ----

	private function setting($code, $key) {
		$row = $this->db->query(
			'SELECT `value` FROM `' .
				DB_PREFIX .
				"setting` WHERE store_id = 0 AND `code` = '" .
				$this->db->escape($code) .
				"' AND `key` = '" .
				$this->db->escape($code . '_' . $key) .
				"' LIMIT 1"
		)->row;

		return $row ? (string) $row['value'] : null;
	}

	private function columns($table, $want) {
		$have = [];

		foreach ($this->db->query('SHOW COLUMNS FROM `' . DB_PREFIX . $table . '`')->rows as $row) {
			$have[] = $row['Field'];
		}

		return !array_diff($want, $have);
	}

	// Store Guard wrote the time of the database, Watch writes the time of the store.
	private function shift() {
		$now = $this->db->query('SELECT NOW() AS t')->row['t'];

		return (int) (round((strtotime($now) - time()) / 900) * 900);
	}

	public function take() {
		$took = [];

		foreach (['log', 'guard'] as $tool) {
			// A tool that is damaged must not keep Watch from being installed.
			try {
				if ($tool === 'log' ? $this->takeLog() : $this->takeGuard()) {
					$took[] = $tool;
				}
			} catch (\Throwable $problem) {
				$this->core->keep(
					'took_' . $tool . '_problem',
					mb_substr(Webguard_Watch_Studio::text($problem->getMessage()), 0, 300, 'UTF-8')
				);
			}
		}

		$this->core->forgetActive();

		return $took;
	}

	private function off($codes) {
		$this->db->query(
			'UPDATE `' . DB_PREFIX . "event` SET status = 0 WHERE `code` IN ('" . implode("','", $codes) . "')"
		);
	}

	private function takeLog() {
		$code = 'module_webguard_log_studio';

		if (
			!$this->has('webguard_log_lost') ||
			!$this->has('webguard_log_lead') ||
			!$this->has('webguard_log_browser') ||
			!$this->columns('webguard_log_lost', ['lost_id', 'path', 'n', 'host', 'first', 'last']) ||
			!$this->columns('webguard_log_lead', ['lead_id', 'path', 'target', 'n', 'added', 'last']) ||
			!$this->columns('webguard_log_browser', ['mark', 'text', 'file', 'line', 'page', 'n', 'first', 'last'])
		) {
			return false;
		}

		// Its own secret is another one after each new install, so a begun anew table is told from a grown one.
		$id = sha1((string) $this->setting($code, 'cron'));
		$kept = $this->core->data('took_log', []);
		$first = !isset($kept['id']) || $kept['id'] !== $id;
		$lost = $first ? 0 : (int) $kept['lost'];
		$lead = $first ? 0 : (int) $kept['lead'];
		$since = $first ? '' : $kept['at'];
		$old = '`' . DB_PREFIX . 'webguard_log_';

		// The old one stops first. What is counted from here on is counted by Watch.
		$this->off(['webguard_log_studio_lost', 'webguard_log_studio_script', 'webguard_log_studio_menu']);
		$top = (int) $this->db->query('SELECT COALESCE(MAX(lost_id), 0) AS n FROM ' . $old . 'lost`')->row['n'];
		$topLead = (int) $this->db->query('SELECT COALESCE(MAX(lead_id), 0) AS n FROM ' . $old . 'lead`')->row['n'];
		$this->db->query('START TRANSACTION');

		try {
			if ($first) {
				foreach (['lost', 'redirect', 'browser'] as $name) {
					$this->db->query('UPDATE ' . $this->core->table($name) . ' SET old = 0');
				}
			}

			// What is there already grows by what came since. What is new is copied.
			$this->db->query(
				'UPDATE ' .
					$this->core->table('lost') .
					' w INNER JOIN ' .
					$old .
					'lost` o ON (o.path = w.path) SET w.n = w.n + GREATEST(0, o.n - w.old), w.last = GREATEST(w.last, o.last), w.first = LEAST(w.first, o.first), w.old = o.n'
			);
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->core->table('lost') .
					' (path, n, host, first, last, old) SELECT path, n, host, first, last, n FROM ' .
					$old .
					'lost` WHERE lost_id > ' .
					$lost .
					' ORDER BY lost_id LIMIT 5000'
			);
			$this->db->query(
				'UPDATE ' .
					$this->core->table('redirect') .
					' w INNER JOIN ' .
					$old .
					'lead` o ON (o.path = w.path) SET w.n = w.n + GREATEST(0, o.n - w.old), w.last = GREATEST(COALESCE(w.last, o.last), COALESCE(o.last, w.last)), w.old = o.n'
			);
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->core->table('redirect') .
					' (path, target, n, added, last, old) SELECT path, target, n, added, last, n FROM ' .
					$old .
					'lead` WHERE lead_id > ' .
					$lead .
					' ORDER BY lead_id'
			);
			$this->db->query(
				'UPDATE ' .
					$this->core->table('browser') .
					' w INNER JOIN ' .
					$old .
					'browser` o ON (o.mark = w.mark) SET w.n = w.n + GREATEST(0, o.n - w.old), w.last = GREATEST(w.last, o.last), w.old = o.n'
			);
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->core->table('browser') .
					' (mark, text, file, line, page, n, first, last, old) SELECT mark, text, file, line, page, n, first, last, n FROM ' .
					$old .
					'browser`' .
					($since !== '' ? " WHERE first > '" . $this->db->escape($since) . "'" : '')
			);
			$this->core->keep('took_log', [
				'id' => $id,
				'lost' => $top,
				'lead' => $topLead,
				'at' => date('Y-m-d H:i:s')
			]);
			$this->db->query('COMMIT');
		} catch (\Throwable $problem) {
			$this->db->query('ROLLBACK');

			throw $problem;
		}

		if (!isset($kept['id'])) {
			foreach (
				[
					'lost' => 'lost',
					'browser' => 'browser',
					'tidy' => 'tidy',
					'size' => 'size',
					'keep' => 'keeplogs'
				]
				as $from => $to
			) {
				$value = $this->setting($code, $from);

				if ($value !== null && strlen($value) <= 8192) {
					$this->core->put($to, $value);
				}
			}
		}

		// One of them packs the logs, not both.
		$this->db->query(
			'UPDATE `' .
				DB_PREFIX .
				"setting` SET `value` = '0' WHERE `code` = '" .
				$code .
				"' AND `key` = '" .
				$code .
				"_tidy'"
		);

		return true;
	}

	private function takeGuard() {
		$code = 'module_webguard_store_guard';

		if (
			!$this->has('webguard_guard_event') ||
			!$this->has('webguard_guard_state') ||
			!$this->has('webguard_guard_address') ||
			!$this->has('webguard_guard_file') ||
			!$this->columns('webguard_guard_event', [
				'event_id',
				'bucket',
				'kind',
				'side',
				'route',
				'name',
				'detail',
				'ip',
				'user_id',
				'user_name',
				'hits',
				'first_seen',
				'last_seen',
				'alert',
				'told'
			])
		) {
			return false;
		}

		$id = sha1('since ' . (string) $this->setting($code, 'since'));
		$kept = $this->core->data('took_guard', []);
		$first = !isset($kept['id']) || $kept['id'] !== $id;
		$from = $first ? 0 : (int) $kept['event'];
		$old = '`' . DB_PREFIX . 'webguard_guard_';
		$shift = $this->shift();
		$time = function ($column) use ($shift) {
			return $shift ? 'DATE_SUB(' . $column . ', INTERVAL ' . $shift . ' SECOND)' : $column;
		};
		$this->off([
			'webguard_store_guard_admin',
			'webguard_store_guard_catalog',
			'webguard_store_guard_login',
			'webguard_store_guard_menu'
		]);
		$top = (int) $this->db->query('SELECT COALESCE(MAX(event_id), 0) AS n FROM ' . $old . 'event`')->row['n'];
		$week = date('Y-m-d H:i:s', time() - 7 * 86400);
		$this->db->query('START TRANSACTION');

		try {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('event') .
					' w INNER JOIN ' .
					$old .
					'event` o ON (o.bucket = w.bucket) SET w.hits = GREATEST(w.hits, o.hits), w.last_seen = GREATEST(w.last_seen, ' .
					$time('o.last_seen') .
					'), w.told = GREATEST(w.told, o.told)'
			);
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->core->table('event') .
					' (bucket, kind, side, route, name, detail, ip, user_id, user_name, hits, first_seen, last_seen, alert, told, seen) SELECT bucket, kind, side, route, name, detail, ip, user_id, user_name, hits, ' .
					$time('first_seen') .
					', ' .
					$time('last_seen') .
					', alert, told, IF(' .
					$time('last_seen') .
					" < '" .
					$week .
					"', 1, 0) FROM " .
					$old .
					'event` WHERE event_id > ' .
					$from .
					' ORDER BY event_id'
			);
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->core->table('address') .
					' (user_id, net, ip, first_seen, last_seen, times) SELECT user_id, net, ip, ' .
					$time('first_seen') .
					', ' .
					$time('last_seen') .
					', times FROM ' .
					$old .
					'address`'
			);

			// What it has learned about the store, so that a file changed between the two is noticed.
			if (
				!is_array($this->core->data('walk')) &&
				!(int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->core->table('file'))->row['n']
			) {
				$this->db->query(
					'INSERT IGNORE INTO ' .
						$this->core->table('file') .
						' (path_hash, dir_hash, path, size, mtime, pass, kind) SELECT path_hash, dir_hash, path, size, mtime, pass, kind FROM ' .
						$old .
						'file`'
				);

				foreach (
					$this->db->query(
						'SELECT name, value FROM ' . $old . "state` WHERE name IN ('walk', 'users', 'proxy')"
					)->rows
					as $row
				) {
					if (json_decode($row['value'], true) !== null && !is_array($this->core->data($row['name']))) {
						$this->core->keep($row['name'], $row['value']);
					}
				}
			}

			$this->core->keep('took_guard', ['id' => $id, 'event' => $top, 'at' => date('Y-m-d H:i:s')]);
			$this->db->query('COMMIT');
		} catch (\Throwable $problem) {
			$this->db->query('ROLLBACK');

			throw $problem;
		}

		// Watch writes about these now.
		$this->db->query('UPDATE ' . $old . 'event` SET told = 1 WHERE alert = 1 AND told = 0 AND event_id <= ' . $top);

		if (!isset($kept['id'])) {
			foreach (['numbers', 'sessions', 'actions', 'files', 'users', 'errors', 'address', 'keep'] as $key) {
				$value = $this->setting($code, $key);

				if ($value !== null) {
					$this->core->put($key, $value);
				}
			}

			// Its emails go on as they were.
			$modes = $this->core->modes();

			foreach (Webguard_Watch_Studio::topics() as $topic => $about) {
				if ($about[0] === 'guard') {
					$modes[$topic] = 'now';
				}
			}

			if ($this->setting($code, 'status') === '0') {
				foreach (['numbers', 'sessions', 'actions', 'files', 'users', 'errors'] as $key) {
					$this->core->put($key, '0');
				}
			}

			$this->core->put('modes', json_encode($modes));

			if ((string) $this->core->setting('email') === '' && (string) $this->setting($code, 'email') !== '') {
				$this->core->put('email', (string) $this->setting($code, 'email'));
			}
		}

		return true;
	}

	// The tools Watch takes the place of, as they stand in this store.
	public function others() {
		$names = [
			'webguard_log_studio' => ['log', 'Log Studio'],
			'webguard_store_guard' => ['guard', 'Store Guard'],
			'webguard_error_log_summary' => ['', 'Error Log Summary']
		];
		$out = [];

		foreach (
			$this->db->query(
				'SELECT `code` FROM `' .
					DB_PREFIX .
					"extension` WHERE type = 'module' AND `code` IN ('" .
					implode("','", array_keys($names)) .
					"')"
			)->rows
			as $row
		) {
			$tool = $names[$row['code']];
			$out[] = [
				'code' => $row['code'],
				'name' => $tool[1],
				'active' => $tool[0] !== '' && $this->core->active($tool[0])
			];
		}

		return $out;
	}
}
