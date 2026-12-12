<?php
/**
 * Mail Studio: its tables, and what version 0.1 left. Everything here can be done again and again.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Setup {
	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public static function tables() {
		return [
			'subscriber',
			'campaign',
			'send',
			'flow',
			'run',
			'group',
			'never',
			'state',
			'order',
			'customer',
			'buyer',
			'block'
		];
	}

	public function events() {
		$route = Webguard_Mail_Studio::ROUTE;

		return [
			// After the others, so that their entries are there to be put in order.
			'webguard_mail_studio_menu' => ['admin/view/common/column_left/before', $route . '/menu', 99],
			'webguard_mail_studio_block' => ['catalog/view/common/footer/after', $route . '/block', 0],
			'webguard_mail_studio_note' => ['catalog/controller/*/before', $route . '/note', -9]
		];
	}

	public function complete() {
		$have = [];

		foreach (
			$this->db->query(
				"SHOW TABLES LIKE '" . $this->db->escape(str_replace('_', '\\_', DB_PREFIX . 'webguard_mail_')) . "%'"
			)->rows
			as $row
		) {
			$have[reset($row)] = true;
		}

		foreach (self::tables() as $name) {
			if (!isset($have[DB_PREFIX . 'webguard_mail_' . $name])) {
				return false;
			}
		}

		return true;
	}

	private function columns($name) {
		$out = [];

		foreach ($this->db->query('SHOW COLUMNS FROM ' . $this->core->table($name))->rows as $row) {
			$out[$row['Field']] = true;
		}

		return $out;
	}

	private function grow($name, $want) {
		$have = $this->columns($name);
		$add = [];

		foreach ($want as $column => $type) {
			if (!isset($have[$column])) {
				$add[] = 'ADD `' . $column . '` ' . $type;
			}
		}

		if ($add) {
			$this->db->query('ALTER TABLE ' . $this->core->table($name) . ' ' . implode(', ', $add));
		}

		return (bool) $add;
	}

	private function keys($name) {
		$out = [];

		foreach ($this->db->query('SHOW INDEX FROM ' . $this->core->table($name))->rows as $row) {
			$out[$row['Key_name']][] = $row['Column_name'];
		}

		return $out;
	}

	public function create() {
		$t = function ($name) {
			return 'CREATE TABLE IF NOT EXISTS ' . $this->core->table($name) . ' ';
		};
		$end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
		$low = 'VARCHAR(96) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL';
		$this->db->query(
			$t('subscriber') .
				'(subscriber_id INT NOT NULL AUTO_INCREMENT, email ' .
				$low .
				", name VARCHAR(64) NOT NULL DEFAULT '', status VARCHAR(8) NOT NULL, source VARCHAR(10) NOT NULL DEFAULT '', token CHAR(32) NOT NULL, mark VARCHAR(32) NOT NULL DEFAULT '', added DATETIME NOT NULL, asked DATETIME NULL, confirmed DATETIME NULL, gone DATETIME NULL, PRIMARY KEY (subscriber_id), UNIQUE KEY email (email), UNIQUE KEY token (token), KEY mark (mark))" .
				$end
		);
		$this->db->query(
			$t('campaign') .
				"(campaign_id INT NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, subject VARCHAR(150) NOT NULL DEFAULT '', preview VARCHAR(150) NOT NULL DEFAULT '', body MEDIUMTEXT NOT NULL, status VARCHAR(8) NOT NULL, added DATETIME NOT NULL, due DATETIME NULL, started DATETIME NULL, ended DATETIME NULL, PRIMARY KEY (campaign_id))" .
				$end
		);
		$this->db->query(
			$t('send') .
				"(send_id INT NOT NULL AUTO_INCREMENT, campaign_id INT NOT NULL, subscriber_id INT NOT NULL, status VARCHAR(8) NOT NULL, token CHAR(32) NOT NULL, problem VARCHAR(255) NOT NULL DEFAULT '', tried DATETIME NULL, opened DATETIME NULL, clicked DATETIME NULL, PRIMARY KEY (send_id), UNIQUE KEY one (campaign_id, subscriber_id), KEY token (token), KEY subscriber_id (subscriber_id))" .
				$end
		);
		$this->db->query(
			$t('flow') .
				'(flow_id INT NOT NULL AUTO_INCREMENT, kind VARCHAR(12) NOT NULL, status VARCHAR(8) NOT NULL, body MEDIUMTEXT NOT NULL, since INT NOT NULL DEFAULT 0, changed INT NOT NULL DEFAULT 0, PRIMARY KEY (flow_id), UNIQUE KEY kind (kind))' .
				$end
		);
		$this->db->query(
			$t('run') .
				"(run_id INT NOT NULL AUTO_INCREMENT, flow_id INT NOT NULL, subscriber_id INT NOT NULL, ref VARCHAR(40) NOT NULL, test TINYINT NOT NULL DEFAULT 0, customer_id INT NOT NULL, order_id INT NOT NULL, store_id INT NOT NULL, language_id INT NOT NULL, step TINYINT NOT NULL, due INT NOT NULL, status VARCHAR(8) NOT NULL, reason VARCHAR(12) NOT NULL, began INT NOT NULL, changed INT NOT NULL, coupon VARCHAR(20) NOT NULL DEFAULT '', PRIMARY KEY (run_id), UNIQUE KEY one (flow_id, subscriber_id, ref), KEY due (status, due), KEY person (subscriber_id))" .
				$end
		);
		$this->db->query(
			$t('group') .
				'(group_id INT NOT NULL AUTO_INCREMENT, name VARCHAR(190) NOT NULL, body TEXT NOT NULL, added DATETIME NOT NULL, PRIMARY KEY (group_id))' .
				$end
		);
		$this->db->query(
			$t('never') . '(mark CHAR(64) CHARACTER SET ascii NOT NULL, at INT NOT NULL, PRIMARY KEY (mark))' . $end
		);
		$this->db->query(
			$t('state') . '(name VARCHAR(64) NOT NULL, value MEDIUMTEXT NOT NULL, PRIMARY KEY (name))' . $end
		);

		// The copy of who ordered and who is a customer. It can be made again at any time.
		$this->db->query(
			$t('order') .
				'(order_id INT NOT NULL, mark BINARY(16) NOT NULL, state INT NOT NULL, total DECIMAL(15,4) NOT NULL, at DATETIME NOT NULL, country INT NOT NULL, PRIMARY KEY (order_id), KEY mark (mark))' .
				$end
		);
		$this->db->query(
			$t('customer') .
				'(customer_id INT NOT NULL, mark BINARY(16) NOT NULL, news TINYINT NOT NULL, active TINYINT NOT NULL, PRIMARY KEY (customer_id), KEY mark (mark))' .
				$end
		);
		$this->db->query(
			$t('buyer') .
				'(mark BINARY(16) NOT NULL, last INT NOT NULL DEFAULT 0, last_state INT NOT NULL DEFAULT 0, bought INT NOT NULL DEFAULT 0, spent DECIMAL(15,4) NOT NULL DEFAULT 0, bought_at DATETIME NULL, acct INT NOT NULL DEFAULT 0, acct_on TINYINT NOT NULL DEFAULT 0, news TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (mark))' .
				$end
		);
		$this->db->query(
			$t('block') .
				'(kind CHAR(1) CHARACTER SET ascii NOT NULL, block INT NOT NULL, sum VARCHAR(40) NOT NULL, PRIMARY KEY (kind, block))' .
				$end
		);

		// Version 0.1.
		$have = $this->columns('subscriber');

		if (!isset($have['language_id'])) {
			$this->db->query('ALTER TABLE ' . $this->core->table('subscriber') . ' MODIFY email ' . $low);
		}

		$this->grow('subscriber', [
			'language_id' => 'INT NOT NULL DEFAULT 0',
			'store_id' => 'INT NOT NULL DEFAULT 0',
			'bad' => 'TINYINT NOT NULL DEFAULT 0',
			'badtext' => "VARCHAR(255) NOT NULL DEFAULT ''",
			'reason' => "VARCHAR(255) NOT NULL DEFAULT ''",
			'note' => "VARCHAR(255) NOT NULL DEFAULT ''"
		]);
		$this->grow('subscriber', ['hash' => "VARBINARY(16) NOT NULL DEFAULT ''"]);
		$keys = $this->keys('subscriber');

		foreach (['hash' => '(hash)', 'asked' => '(asked)', 'state' => '(status)'] as $name => $columns) {
			if (!isset($keys[$name])) {
				$this->db->query(
					'ALTER TABLE ' . $this->core->table('subscriber') . ' ADD KEY `' . $name . '` ' . $columns
				);
			}
		}

		$this->grow('flow', ['rev' => 'INT NOT NULL DEFAULT 0']);

		// What was started by version 0.1 has its list already.
		if (
			$this->grow('campaign', [
				'group_id' => 'INT NOT NULL DEFAULT 0',
				'filled' => 'TINYINT NOT NULL DEFAULT 0',
				'why' => "VARCHAR(12) NOT NULL DEFAULT ''",
				'kept' => "VARCHAR(255) NOT NULL DEFAULT ''"
			])
		) {
			$this->db->query(
				'ALTER TABLE ' .
					$this->core->table('campaign') .
					" MODIFY name VARCHAR(190) NOT NULL, MODIFY subject VARCHAR(255) NOT NULL DEFAULT '', MODIFY preview VARCHAR(255) NOT NULL DEFAULT ''"
			);
			$this->db->query('UPDATE ' . $this->core->table('campaign') . ' SET filled = 1 WHERE started IS NOT NULL');
		}

		// Texts in other languages, the moment it goes out as a number that no change of the clock moves, and for how many it was confirmed.
		if (
			$this->grow('campaign', [
				'texts' => 'MEDIUMTEXT NULL',
				'rev' => 'INT NOT NULL DEFAULT 0',
				'goes' => 'INT NOT NULL DEFAULT 0',
				'people' => 'INT NOT NULL DEFAULT 0'
			])
		) {
			foreach (
				$this->db->query(
					'SELECT campaign_id, due FROM ' . $this->core->table('campaign') . ' WHERE due IS NOT NULL'
				)->rows
				as $row
			) {
				$this->db->query(
					'UPDATE ' .
						$this->core->table('campaign') .
						' SET goes = ' .
						(int) strtotime($row['due']) .
						' WHERE campaign_id = ' .
						(int) $row['campaign_id']
				);
			}
		}

		if (
			$this->grow('send', [
				'flow_id' => 'INT NOT NULL DEFAULT 0',
				'run_id' => 'INT NOT NULL DEFAULT 0',
				'step' => 'TINYINT NOT NULL DEFAULT 0',
				'test' => 'TINYINT NOT NULL DEFAULT 0',
				'email' => $low . " DEFAULT ''",
				'subject' => "VARCHAR(255) NOT NULL DEFAULT ''",
				'at' => 'INT NOT NULL DEFAULT 0',
				'tries' => 'TINYINT NOT NULL DEFAULT 0',
				'next' => 'INT NOT NULL DEFAULT 0',
				'answer' => "VARCHAR(12) NOT NULL DEFAULT ''",
				'coupon' => "VARCHAR(20) NOT NULL DEFAULT ''"
			])
		) {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('send') .
					' s LEFT JOIN ' .
					$this->core->table('subscriber') .
					' u ON (u.subscriber_id = s.subscriber_id) LEFT JOIN ' .
					$this->core->table('campaign') .
					" c ON (c.campaign_id = s.campaign_id) SET s.`at` = COALESCE(UNIX_TIMESTAMP(s.tried), 0), s.email = COALESCE(u.email, ''), s.subject = COALESCE(c.subject, '') WHERE s.tried IS NOT NULL"
			);
			// It was counted as failed, and what the server said is there.
			$this->db->query('UPDATE ' . $this->core->table('send') . " SET answer = 'old' WHERE status = 'failed'");
		}

		$keys = $this->keys('send');

		if (isset($keys['one']) && count($keys['one']) === 2) {
			$this->db->query(
				'ALTER TABLE ' .
					$this->core->table('send') .
					' DROP INDEX one, ADD UNIQUE KEY one (campaign_id, run_id, subscriber_id, step)'
			);
		}

		foreach (
			['at' => '(`at`)', 'state' => '(status, next)', 'who' => '(email, `at`)', 'flow' => '(flow_id, status)']
			as $name => $columns
		) {
			if (!isset($keys[$name])) {
				$this->db->query('ALTER TABLE ' . $this->core->table('send') . ' ADD KEY `' . $name . '` ' . $columns);
			}
		}
	}

	// Installs, brings an older version up to date, and repairs.
	public function run($alone = false) {
		$this->create();

		// Two pages opened at once bring it up to date once.
		if ($alone && !$this->core->due('setup_lock', 20)) {
			return;
		}

		$fresh = $this->config->get(Webguard_Mail_Studio::CODE . '_status') === null;

		foreach (Webguard_Mail_Studio::defaults() as $key => $value) {
			$have = $this->config->get(Webguard_Mail_Studio::CODE . '_' . $key);

			if ($have === null) {
				// Back after it was uninstalled: everything as it was, only nothing is shown or sent by itself.
				$kept = $this->core->state('set_' . $key);
				$have = $kept !== '' && $key !== 'block' && $key !== 'status' ? $kept : $value;
			}

			if ($key === 'cron' && strlen($have) !== 32) {
				$have = bin2hex(random_bytes(16));
			}

			$this->core->put($key, $have);
		}

		$guard = new Webguard_Mail_Studio_Guard($this->registry);

		// Nothing was ever kept here, so nothing beside the database belongs to it.
		if ($this->core->state('beat') === '') {
			$empty = true;

			foreach (['subscriber', 'send', 'run', 'campaign'] as $name) {
				$empty =
					$empty &&
					!$this->db->query('SELECT 1 AS yes FROM ' . $this->core->table($name) . ' LIMIT 1')->num_rows;
			}

			if ($empty) {
				$guard->begin();
			}

			$this->core->keep('beat', '0');
		}

		if (!$guard->places()) {
			$guard->learn();
		}

		// Opens and clicks are not counted any more.
		$this->db->query(
			'DELETE FROM ' .
				$this->core->own('setting') .
				" WHERE `code` = '" .
				Webguard_Mail_Studio::CODE .
				"' AND `key` = '" .
				Webguard_Mail_Studio::CODE .
				"_count'"
		);
		$language = $this->core->language(0);

		foreach (Webguard_Mail_Studio_Flows::kinds() as $kind) {
			if (
				!$this->db->query('SELECT flow_id FROM ' . $this->core->table('flow') . " WHERE kind = '" . $kind . "'")
					->num_rows
			) {
				$begin = Webguard_Mail_Studio_Flows::begin($kind, $language, $this->core->base());
				$this->db->query(
					'INSERT IGNORE INTO ' .
						$this->core->table('flow') .
						" SET kind = '" .
						$kind .
						"', status = 'off', body = '" .
						$this->db->escape(json_encode($begin['body'])) .
						"', since = 0, changed = " .
						time()
				);
			}
		}

		if ($fresh) {
			$this->rest();
		}

		$this->load->model('setting/event');

		foreach ($this->events() as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $event[0], $event[1], 1, $event[2]);
		}

		$this->core->put('version', Webguard_Mail_Studio::VERSION);
	}

	// Nothing goes out by itself until the owner says so again.
	public function rest() {
		$this->db->query('UPDATE ' . $this->core->table('flow') . " SET status = 'off'");
		$this->db->query(
			'UPDATE ' .
				$this->core->table('run') .
				" SET status = 'stopped', reason = 'off', changed = " .
				time() .
				" WHERE status = 'wait'"
		);
		$this->db->query(
			'UPDATE ' .
				$this->core->table('campaign') .
				" SET status = IF(started IS NULL, 'draft', 'paused') WHERE status IN ('waiting', 'sending')"
		);
		$this->db->query(
			'UPDATE ' .
				$this->core->table('send') .
				" SET status = 'left', answer = 'off' WHERE status = 'waiting' AND run_id > 0"
		);
	}

	// The list, who unsubscribed and the emails stay. OpenCart has already removed the settings.
	public function remove() {
		$this->load->model('setting/event');

		foreach ($this->events() as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting(Webguard_Mail_Studio::CODE);
		Webguard_Mail_Studio::quietly(function () {
			try {
				$this->rest();
			} catch (\Throwable $problem) {
				// A table that is gone has nothing to switch off.
			}
		});
	}

	// Everything Mail keeps, by the owner's own wish. Who unsubscribed stays as a fingerprint.
	public function wipe() {
		foreach (
			$this->db->query('SELECT email FROM ' . $this->core->table('subscriber') . " WHERE status = 'out'")->rows
			as $row
		) {
			$this->db->query(
				'REPLACE INTO ' .
					$this->core->table('never') .
					" SET mark = '" .
					$this->core->fingerprint($row['email']) .
					"', at = " .
					time()
			);
		}

		foreach (['send', 'run', 'campaign', 'group', 'flow', 'subscriber'] as $name) {
			$this->db->query('DELETE FROM ' . $this->core->table($name));
		}

		foreach (['order', 'customer', 'buyer', 'block'] as $name) {
			$this->db->query('DELETE FROM ' . $this->core->table($name));
		}

		$this->db->query('DELETE FROM ' . $this->core->table('state') . " WHERE name IN ('known', 'undo')");
		$this->run();
	}

	public function older() {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT `code` FROM ' .
					$this->core->own('extension') .
					" WHERE type = 'module' AND `code` = 'webguard_mail_check'"
			)->rows
			as $row
		) {
			$out[] = ['code' => $row['code'], 'name' => 'Mail Check'];
		}

		return $out;
	}
}
