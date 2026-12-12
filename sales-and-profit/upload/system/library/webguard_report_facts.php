<?php
/**
 * Report Studio: what each order and each order line brought in, worked out once and kept in own tables.
 * OpenCart's own tables are only read. A changed order is noticed and worked out again before a report is shown.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Report_Facts {
	const CODE = 'module_webguard_report_studio';
	const PORTION = 1000;
	const AT_ONCE = 1500;
	const START = '1970-01-01';

	private $registry;
	private static $checked = null;
	private $roleList = null;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public function t($name) {
		return '`' . DB_PREFIX . 'webguard_report' . ($name === '' ? '' : '_' . $name) . '`';
	}

	// ---- own tables ----

	// Safe to repeat. Also brings a store with an older version up to date.
	public function tables() {
		$end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci';
		$m = "DECIMAL(15,4) NOT NULL DEFAULT '0.0000'";

		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('') .
				" (`report_id` INT NOT NULL AUTO_INCREMENT, `name` VARCHAR(100) NOT NULL, `definition` TEXT NOT NULL, `schedule` VARCHAR(8) NOT NULL DEFAULT '', `email` VARCHAR(96) NOT NULL DEFAULT '', `format` VARCHAR(4) NOT NULL DEFAULT 'xlsx', `user_id` INT NOT NULL DEFAULT 0, `sent` DATETIME NULL, `tried` DATETIME NULL, `problem` VARCHAR(255) NOT NULL DEFAULT '', `date_added` DATETIME NOT NULL, PRIMARY KEY (`report_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		// The worked out tables belong together. If one is missing or not as this version needs it, all are made anew.
		$whole = true;

		foreach (
			[
				'name' => ['product_id', 'name', 'model', 'order_product_id', 'csig'],
				'order' => [
					'order_id',
					'store_id',
					'line_x',
					'total_x',
					'who',
					'day',
					'at',
					'status',
					'buyer',
					'pay',
					'ship',
					'coupon',
					'total',
					'net',
					'fee',
					'knet',
					'kcost',
					'kextra',
					'kshare',
					'missing',
					'late',
					'auto',
					'sig',
					'built',
					'stale'
				],
				'line' => [
					'order_id',
					'order_product_id',
					'day',
					'status',
					'product_id',
					'buyer',
					'qty',
					'goods',
					'discount',
					'refund',
					'net',
					'share',
					'extra',
					'cost',
					'late'
				]
			]
			as $name => $needed
		) {
			$have = [];

			if (
				$this->db->query(
					"SHOW TABLES LIKE '" .
						$this->db->escape(addcslashes(DB_PREFIX . 'webguard_report_' . $name, '\\_%')) .
						"'"
				)->rows
			) {
				foreach ($this->db->query('SHOW COLUMNS FROM ' . $this->t($name))->rows as $row) {
					$have[] = $row['Field'];
				}
			}

			$whole = $whole && !array_diff($needed, $have);
		}

		if (!$whole) {
			$this->db->query('DROP TABLE IF EXISTS ' . $this->t('order'));
			$this->db->query('DROP TABLE IF EXISTS ' . $this->t('line'));
			$this->db->query('DROP TABLE IF EXISTS ' . $this->t('name'));
		}

		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('order') .
				" (`order_id` INT NOT NULL, `store_id` INT NOT NULL DEFAULT 0, `day` DATE NOT NULL, `at` DATETIME NOT NULL, `status` INT NOT NULL, `customer_id` INT NOT NULL DEFAULT 0, `buyer` VARCHAR(96) NOT NULL DEFAULT '', `person` VARCHAR(80) NOT NULL DEFAULT '', `country` VARCHAR(128) NOT NULL DEFAULT '', `pay` VARCHAR(128) NOT NULL DEFAULT '', `payname` VARCHAR(128) NOT NULL DEFAULT '', `ship` VARCHAR(128) NOT NULL DEFAULT '', `shipname` VARCHAR(128) NOT NULL DEFAULT '', `coupon` VARCHAR(64) NOT NULL DEFAULT '', `total` $m, `goods` $m, `discount` $m, `couponsum` $m, `refund` $m, `tax` $m, `shipping` $m, `shipdisc` $m, `shipcost` $m, `shipguess` TINYINT NOT NULL DEFAULT 0, `other` $m, `rest` $m, `sold` $m, `paid` $m, `fee` DECIMAL(15,4) NULL, `net` $m, `items` INT NOT NULL DEFAULT 0, `line_n` INT NOT NULL DEFAULT 0, `line_x` BIGINT NOT NULL DEFAULT 0, `total_x` BIGINT NOT NULL DEFAULT 0, `who` BIGINT NOT NULL DEFAULT 0, `knet` $m, `kcost` $m, `kextra` DOUBLE NOT NULL DEFAULT 0, `kshare` DOUBLE NOT NULL DEFAULT 0, `missing` INT NOT NULL DEFAULT 0, `late` $m, `auto` $m, `sig` BIGINT NOT NULL DEFAULT 0, `built` DATETIME NOT NULL, `stale` TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (`order_id`), KEY `day` (`day`), KEY `buyer` (`buyer`), KEY `customer_id` (`customer_id`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('line') .
				" (`order_id` INT NOT NULL, `order_product_id` INT NOT NULL, `day` DATE NOT NULL, `status` INT NOT NULL, `product_id` INT NOT NULL, `buyer` VARCHAR(96) NOT NULL DEFAULT '', `qty` INT NOT NULL, `goods` $m, `discount` $m, `refund` $m, `net` $m, `share` DOUBLE NOT NULL DEFAULT 0, `extra` DOUBLE NOT NULL DEFAULT 0, `cost` DECIMAL(17,4) NULL, `late` TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (`order_id`, `order_product_id`), KEY `product_day` (`product_id`, `day`), KEY `day` (`day`), KEY `buyer` (`buyer`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('name') .
				" (`product_id` INT NOT NULL, `name` VARCHAR(255) NOT NULL DEFAULT '', `model` VARCHAR(64) NOT NULL DEFAULT '', `order_product_id` INT NOT NULL DEFAULT 0, `csig` BIGINT NOT NULL DEFAULT 0, PRIMARY KEY (`product_id`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('cost') .
				" (`product_id` INT NOT NULL, `valid_from` DATE NOT NULL, `cost` DECIMAL(15,4) NOT NULL, `user_id` INT NOT NULL DEFAULT 0, `person` VARCHAR(64) NOT NULL DEFAULT '', `changed` DATETIME NOT NULL, PRIMARY KEY (`product_id`, `valid_from`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('change') .
				" (`change_id` INT NOT NULL AUTO_INCREMENT, `at` DATETIME NOT NULL, `user_id` INT NOT NULL DEFAULT 0, `n` INT NOT NULL DEFAULT 0, `label` VARCHAR(255) NOT NULL DEFAULT '', `old` MEDIUMTEXT NOT NULL, PRIMARY KEY (`change_id`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('todo') .
				' (`product_id` INT NOT NULL, PRIMARY KEY (`product_id`))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('fee') .
				" (`kind` VARCHAR(8) NOT NULL, `code` VARCHAR(128) NOT NULL, `valid_from` DATE NOT NULL, `percent` DECIMAL(7,4) NOT NULL DEFAULT '0.0000', `fixed` $m, PRIMARY KEY (`kind`, `code`, `valid_from`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('refund') .
				" (`order_id` INT NOT NULL, `amount` $m, `user_id` INT NOT NULL DEFAULT 0, `changed` DATETIME NOT NULL, PRIMARY KEY (`order_id`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('digest') .
				" (`digest_id` INT NOT NULL AUTO_INCREMENT, `name` VARCHAR(100) NOT NULL, `email` VARCHAR(96) NOT NULL, `schedule` VARCHAR(8) NOT NULL, `parts` VARCHAR(255) NOT NULL DEFAULT '', `user_id` INT NOT NULL DEFAULT 0, `sent` DATETIME NULL, `tried` DATETIME NULL, `problem` VARCHAR(255) NOT NULL DEFAULT '', `date_added` DATETIME NOT NULL, PRIMARY KEY (`digest_id`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('sent') .
				" (`sent_id` INT NOT NULL AUTO_INCREMENT, `at` DATETIME NOT NULL, `kind` VARCHAR(8) NOT NULL, `ref` INT NOT NULL DEFAULT 0, `name` VARCHAR(100) NOT NULL, `email` VARCHAR(96) NOT NULL, `problem` VARCHAR(255) NOT NULL DEFAULT '', `content` MEDIUMTEXT NOT NULL, PRIMARY KEY (`sent_id`), KEY `at` (`at`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('state') .
				" (`name` VARCHAR(32) NOT NULL, `value` VARCHAR(255) NOT NULL DEFAULT '', PRIMARY KEY (`name`))" .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$this->t('keep') .
				' (`name` VARCHAR(32) NOT NULL, `value` MEDIUMTEXT NOT NULL, PRIMARY KEY (`name`))' .
				$end
		);
	}

	// What can be worked out again goes. What was typed or set by hand stays: costs, fees, refund amounts, reports, emails and settings.
	public function drop() {
		foreach (['order', 'line', 'name', 'change', 'todo', 'sent', 'state'] as $name) {
			$this->db->query('DROP TABLE IF EXISTS ' . $this->t($name));
		}
	}

	// Outlives an uninstall, because OpenCart takes the settings away before it asks us.
	public function keep($name, $value = null) {
		if ($value !== null) {
			$this->db->query(
				'REPLACE INTO ' .
					$this->t('keep') .
					" SET name = '" .
					$this->db->escape($name) .
					"', value = '" .
					$this->db->escape(json_encode($value)) .
					"'"
			);

			return $value;
		}

		$row = $this->db->query(
			'SELECT value FROM ' . $this->t('keep') . " WHERE name = '" . $this->db->escape($name) . "'"
		)->row;
		$value = $row ? json_decode($row['value'], true) : null;

		return is_array($value) ? $value : [];
	}

	public function state($name, $value = null) {
		if ($value !== null) {
			$this->db->query(
				'REPLACE INTO ' .
					$this->t('state') .
					" SET name = '" .
					$this->db->escape($name) .
					"', value = '" .
					$this->db->escape(substr((string) $value, 0, 255)) .
					"'"
			);

			return $value;
		}

		$row = $this->db->query(
			'SELECT value FROM ' . $this->t('state') . " WHERE name = '" . $this->db->escape($name) . "'"
		)->row;

		return $row ? $row['value'] : '';
	}

	// ---- settings ----

	private function kept($name) {
		$value = $this->config->get(self::CODE . '_' . $name);
		$value = is_array($value) ? $value : json_decode((string) $value, true);

		return is_array($value) ? $value : [];
	}

	// status id => sale, refund, part or out.
	public function roles() {
		if ($this->roleList === null) {
			$this->roleList = $this->workRoles();
		}

		return $this->roleList;
	}

	private function workRoles() {
		$own = $this->kept('statuses');
		$counted = [];

		foreach (['config_processing_status', 'config_complete_status'] as $key) {
			$list = $this->config->get($key);

			foreach (is_array($list) ? $list : (array) json_decode((string) $list, true) as $id) {
				$counted[(int) $id] = true;
			}
		}

		$names = [];

		foreach ($this->db->query('SELECT order_status_id, name FROM `' . DB_PREFIX . 'order_status`')->rows as $row) {
			$id = (int) $row['order_status_id'];
			$names[$id] =
				(isset($names[$id]) ? $names[$id] . ' ' : '') .
				mb_strtolower(Webguard_Report_Studio::clean($row['name']), 'UTF-8');
		}

		// A status that was removed still stands in old orders.
		foreach ($this->db->query('SELECT DISTINCT status FROM ' . $this->t('order'))->rows as $row) {
			$names += [(int) $row['status'] => ''];
		}

		// What a status was taken for stays, so that a new name does not change the figures of past months.
		$seen = $this->keep('kinds');
		$out = $new = [];

		foreach ($names as $id => $name) {
			$kind = self::refundKind($name);

			if (!isset($seen[$id]) && $name !== '') {
				$new[$id] = $kind;
			} elseif (isset($seen[$id]) && ($seen[$id] === '' || !isset($counted[$id]))) {
				$kind = $seen[$id];
			}

			if (isset($own[$id]) && in_array($own[$id], ['sale', 'refund', 'part', 'out'], true)) {
				$out[$id] = $own[$id];
			} elseif ($kind !== '') {
				$out[$id] = $kind;
			} else {
				$out[$id] = !$counted || isset($counted[$id]) ? 'sale' : 'out';
			}
		}

		if ($new) {
			$this->keep('kinds', $seen + $new);
		}

		return $out;
	}

	// refund, part or '' by the name of a status, in the languages of most stores.
	public static function refundKind($name) {
		$name = preg_replace('/\b(?:no|not|non|un)[ -]?(?=refund|chargeback)/u', 'x', $name);

		if (
			!preg_match(
				'/(?<!x)refund|(?<!x)chargeback|(?<!canceled )(?<!cancelled )reversed|erstattet|rembours|reembols|rimbors|terugbetaald|zwróc|zwrot|возврат|возвращ|повернен|επιστροφ|\biade/u',
				$name
			)
		) {
			return '';
		}

		return preg_match(
			'/partial|partly|teilweise|partiel|parcial|parzial|gedeeltelijk|częściow|частич|частков|μερικ|kısmi/u',
			$name
		)
			? 'part'
			: 'refund';
	}

	// The statuses of one or more roles as a list for SQL.
	public function statuses($wanted) {
		$list = [];

		foreach ($this->roles() as $id => $role) {
			if (in_array($role, (array) $wanted, true)) {
				$list[] = (int) $id;
			}
		}

		return $list ? implode(',', $list) : '0';
	}

	// What each kind of order line is taken for. Kinds OpenCart does not have can be set by the owner.
	public function lineRoles() {
		$out = [
			'sub_total' => 'skip',
			'total' => 'skip',
			'tax' => 'tax',
			'shipping' => 'shipping',
			'coupon' => 'discount',
			'reward' => 'discount',
			'voucher' => 'paid',
			'credit' => 'paid',
			'handling' => 'other',
			'low_order_fee' => 'other'
		];

		foreach ($this->kept('lines') as $code => $role) {
			if (!isset($out[$code]) && in_array($role, ['tax', 'shipping', 'discount', 'paid', 'other'], true)) {
				$out[$code] = $role;
			}
		}

		return $out;
	}

	public function shipMode() {
		$mode = (string) $this->config->get(self::CODE . '_shipmode');

		return in_array($mode, ['order', 'method'], true) ? $mode : 'paid';
	}

	// ---- keeping in step with the orders ----

	// Everything in a report is true for this moment. Returns null when it is, else how many orders and products are left.
	public function fresh($seconds = 1.5, $portion = self::AT_ONCE) {
		if (self::$checked === true) {
			return null;
		}

		$this->noticeCosts();

		// While there is a long list to work through, it is the list that is read and not the number over all orders.
		$same = $portion > 1 ? $this->same() : false;

		if ($same && !$this->costsLeft()) {
			self::$checked = true;

			return null;
		}

		// One call works, the others wait for it or say that there is work.
		if (!(int) $this->db->query("SELECT GET_LOCK('" . $this->lock() . "', 4) AS l")->row['l']) {
			return [1];
		}

		try {
			$ids = $same ? [] : $this->pending(20000);

			// The clock starts after the search, and every call does some work, so that a slow server comes to the end too.
			$until = microtime(true) + $seconds;
			$small = $portion >= count($ids);
			$more = count($ids) === 20000;

			while ($ids && ($small || microtime(true) < $until)) {
				$this->make(array_splice($ids, 0, $small ? self::PORTION : 500));
			}

			for ($i = 0; !$ids && !$more && (!$i || microtime(true) < $until) && $this->costsLeft(); $i++) {
				$this->recostSome();
			}

			$left = count($ids) + $this->costsLeft();

			if ($more) {
				// Near enough for a progress bar, and quick.
				$left = max(
					$left,
					(int) $this->db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'order`')->row['n'] -
						(int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->t('order') . ' WHERE stale = 0')
							->row['n']
				);
			}

			if (!$left && !$same) {
				$this->clean();
			}
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $this->lock() . "')");
		}

		if ($left) {
			return [$left];
		}

		self::$checked = true;

		return null;
	}

	private function lock() {
		return 'wgrs_' . substr(md5(DB_DATABASE . DB_PREFIX), 0, 20);
	}

	private function all() {
		return (int) $this->db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'order` WHERE order_status_id > 0')
			->row['n'];
	}

	private function costsLeft() {
		return (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->t('todo'))->row['n'];
	}

	// Costs another program wrote straight into the table.
	private function noticeCosts() {
		$each = self::costSig();
		$row = $this->db->query("SELECT COUNT(*) AS n, COALESCE(BIT_XOR({$each}), 0) AS x FROM " . $this->t('cost'))
			->row;
		$now = $row['n'] . ' ' . $row['x'];

		if ($this->state('costs') !== $now) {
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->t('todo') .
					' (product_id) SELECT n.product_id FROM ' .
					$this->t('name') .
					" n LEFT JOIN (SELECT product_id, BIT_XOR({$each}) AS x FROM " .
					$this->t('cost') .
					' GROUP BY product_id) c ON (c.product_id = n.product_id) WHERE n.product_id > 0 AND n.csig <> COALESCE(c.x, 0)'
			);
			$this->state('costs', $now);
		}
	}

	private static function costSig() {
		return "CRC32(CONCAT_WS('|', product_id, valid_from, cost))";
	}

	// A number that changes with anything a report takes from an order.
	private static function sig($a) {
		$list = [];

		foreach (
			[
				'order_id',
				'order_status_id',
				'total',
				'customer_id',
				'firstname',
				'lastname',
				'email',
				'payment_country',
				'payment_method',
				'payment_code',
				'shipping_method',
				'shipping_code'
			]
			as $column
		) {
			$list[] = $a . '.' . $column;
		}

		return "CRC32(CONCAT_WS('|', " . implode(', ', $list) . ", {$a}.date_modified + 0, {$a}.date_added + 0))";
	}

	// One number over all orders, and the same number over what is kept. While both are equal nothing has to be read.
	private function same() {
		if ($this->stale()) {
			return false;
		}

		$a = $this->db->query(
			'SELECT COUNT(*) AS n, COALESCE(BIT_XOR(' .
				self::sig('o') .
				'), 0) AS x FROM `' .
				DB_PREFIX .
				'order` o WHERE o.order_status_id > 0'
		)->row;
		$b = $this->db->query('SELECT COUNT(*) AS n, COALESCE(BIT_XOR(sig), 0) AS x FROM ' . $this->t('order'))->row;

		return (string) $a['n'] === (string) $b['n'] && (string) $a['x'] === (string) $b['x'];
	}

	private function pending($limit) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT o.order_id FROM `' .
					DB_PREFIX .
					'order` o LEFT JOIN ' .
					$this->t('order') .
					' f ON (f.order_id = o.order_id) WHERE o.order_status_id > 0 AND (f.order_id IS NULL OR f.stale = 1 OR f.sig <> ' .
					self::sig('o') .
					') ORDER BY o.order_id DESC LIMIT ' .
					(int) $limit
			)->rows
			as $row
		) {
			$out[] = (int) $row['order_id'];
		}

		return $out;
	}

	// Orders that are gone from the store.
	private function clean() {
		$have = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->t('order'))->row['n'];

		if ($have !== $this->all()) {
			foreach (['line', 'order'] as $name) {
				$this->db->query(
					'DELETE f FROM ' .
						$this->t($name) .
						' f LEFT JOIN `' .
						DB_PREFIX .
						'order` o ON (o.order_id = f.order_id) WHERE o.order_id IS NULL OR o.order_status_id = 0'
				);
			}
		}
	}

	// Order lines another program changed without touching the order itself. A whole look takes several calls, and one
	// look in ten minutes is enough. Returns true when it is done.
	public function look($now = false, $seconds = 1) {
		$at = (int) $this->state('lookat');

		if (!$at && !$now && (int) $this->state('looked') > time() - 600) {
			return true;
		}

		$until = microtime(true) + $seconds;
		$last = (int) $this->db->query('SELECT COALESCE(MAX(order_id), 0) AS m FROM ' . $this->t('order'))->row['m'];
		$p = DB_PREFIX;

		for ($i = 0; $at < $last && (!$i || microtime(true) < $until); $i++) {
			$row = $this->db->query(
				'SELECT MAX(order_id) AS m FROM (SELECT order_id FROM ' .
					$this->t('order') .
					" WHERE order_id > {$at} ORDER BY order_id LIMIT 5000) t"
			)->row;
			$to = (int) $row['m'];
			$range = "order_id > {$at} AND order_id <= {$to}";
			$fRange = "f.order_id > {$at} AND f.order_id <= {$to}";
			$this->db->query(
				'UPDATE ' .
					$this->t('order') .
					' f LEFT JOIN (SELECT order_id, SUM(' .
					self::lineSig() .
					") AS x FROM `{$p}order_product` WHERE {$range} GROUP BY order_id) x ON (x.order_id = f.order_id) SET f.stale = 1 WHERE {$fRange} AND f.line_x <> COALESCE(x.x, 0)"
			);
			$this->db->query(
				'UPDATE ' .
					$this->t('order') .
					' f LEFT JOIN (SELECT order_id, SUM(' .
					self::totalSig() .
					") AS x FROM `{$p}order_total` WHERE {$range} GROUP BY order_id) x ON (x.order_id = f.order_id) SET f.stale = 1 WHERE {$fRange} AND f.total_x <> COALESCE(x.x, 0)"
			);
			$this->db->query(
				'UPDATE ' .
					$this->t('order') .
					" f LEFT JOIN (SELECT order_id, SUM(amount) AS x FROM `{$p}order_voucher` WHERE {$range} GROUP BY order_id) x ON (x.order_id = f.order_id) SET f.stale = 1 WHERE {$fRange} AND f.sold <> COALESCE(x.x, 0)"
			);
			// A customer who has another email address now, or whose account is gone.
			$this->db->query(
				'UPDATE ' .
					$this->t('order') .
					" f LEFT JOIN `{$p}customer` c ON (c.customer_id = f.customer_id) SET f.stale = 1 WHERE {$fRange} AND f.customer_id > 0 AND f.who <> COALESCE(CRC32(c.email), 0)"
			);
			$at = $to;
		}

		if ($at < $last) {
			$this->state('lookat', $at);

			return false;
		}

		$this->state('lookat', '0');
		$this->state('looked', time());

		return true;
	}

	private static function lineSig() {
		return "CRC32(CONCAT_WS('|', product_id, quantity, total))";
	}

	private static function totalSig() {
		return "CRC32(CONCAT_WS('|', code, title, value))";
	}

	// After a change of the settings every order is worked out again.
	public function again() {
		$this->roleList = null;
		$this->db->query('UPDATE ' . $this->t('order') . ' SET stale = 1');
		self::$checked = null;
	}

	public function stale() {
		return (int) $this->db->query('SELECT COALESCE(MAX(stale), 0) AS s FROM ' . $this->t('order'))->row['s'];
	}

	public function forget() {
		$this->roleList = null;
	}

	public function againOrder($id) {
		$this->db->query('UPDATE ' . $this->t('order') . ' SET stale = 1 WHERE order_id = ' . (int) $id);
		self::$checked = null;
	}

	// ---- working out ----

	// Shares an amount by weight, so that the parts add up to it exactly.
	private static function shared($amount, $weights, $sum) {
		$out = [];
		$left = round($amount, 4);
		$big = null;

		foreach ($weights as $i => $w) {
			$out[$i] = round(($amount * $w) / $sum, 4);
			$left -= $out[$i];

			if ($big === null || $w > $weights[$big]) {
				$big = $i;
			}
		}

		if ($big !== null) {
			$out[$big] = round($out[$big] + $left, 4);
		}

		return $out;
	}

	private function rules() {
		$out = [];

		foreach ($this->db->query('SELECT * FROM ' . $this->t('fee') . ' ORDER BY valid_from')->rows as $row) {
			$out[$row['kind']][$row['code']][] = $row;
		}

		return $out;
	}

	private static function rule($rules, $kind, $code, $day) {
		$found = null;

		foreach (isset($rules[$kind][$code]) ? $rules[$kind][$code] : [] as $row) {
			if (strcmp($row['valid_from'], $day) <= 0) {
				$found = $row;
			}
		}

		return $found;
	}

	private static function cut($value, $length) {
		return mb_substr(Webguard_Report_Studio::clean($value), 0, $length, 'UTF-8');
	}

	public static function number($value) {
		return sprintf('%.4F', round((float) $value, 4));
	}

	public static function couponCode($title) {
		$start = strpos($title, '(');
		$end = strrpos($title, ')');

		return $start !== false && $end !== false && $end > $start + 1
			? trim(substr($title, $start + 1, $end - $start - 1))
			: '';
	}

	public function make($ids) {
		$p = DB_PREFIX;
		$in = implode(',', array_map('intval', $ids));

		if ($in === '') {
			return;
		}

		$roles = $this->lineRoles();
		$rules = $this->rules();
		$mode = $this->shipMode();
		$orders = $lines = $totals = $sold = $refunds = $costs = $names = $pids = $codes = $free = $only = $points = $accounts = $people = $csig = [];

		foreach (
			$this->db->query(
				"SELECT order_id, store_id, customer_id, TRIM(CONCAT(firstname, ' ', lastname)) AS person, email, payment_country, payment_method, payment_code, shipping_method, shipping_code, total, order_status_id, date_added, " .
					self::sig('o') .
					" AS sig, (date_modified <= NOW() AND date_modified > DATE_SUB(NOW(), INTERVAL 3 SECOND)) AS young FROM `{$p}order` o WHERE order_id IN ({$in}) AND order_status_id > 0"
			)->rows
			as $row
		) {
			$orders[(int) $row['order_id']] = $row;
			$people[(int) $row['customer_id']] = true;
		}

		foreach (
			$this->db->query(
				'SELECT order_product_id, order_id, product_id, name, model, quantity, total, ' .
					self::lineSig() .
					" AS x FROM `{$p}order_product` WHERE order_id IN ({$in}) ORDER BY order_product_id"
			)->rows
			as $row
		) {
			$lines[(int) $row['order_id']][] = $row;
			$pids[(int) $row['product_id']] = true;
			$names[(int) $row['product_id']] = $row;
		}

		foreach (
			$this->db->query(
				'SELECT order_id, code, title, value, ' .
					self::totalSig() .
					" AS x FROM `{$p}order_total` WHERE order_id IN ({$in})"
			)->rows
			as $row
		) {
			$totals[(int) $row['order_id']][] = $row;

			if ($row['code'] === 'coupon') {
				$codes[self::couponCode($row['title'])] = true;
			}
		}

		foreach (
			$this->db->query(
				"SELECT order_id, SUM(amount) AS amount FROM `{$p}order_voucher` WHERE order_id IN ({$in}) GROUP BY order_id"
			)->rows
			as $row
		) {
			$sold[(int) $row['order_id']] = (float) $row['amount'];
		}

		foreach (
			$this->db->query('SELECT order_id, amount FROM ' . $this->t('refund') . " WHERE order_id IN ({$in})")->rows
			as $row
		) {
			$refunds[(int) $row['order_id']] = (float) $row['amount'];
		}

		if ($pids) {
			foreach (
				$this->db->query(
					'SELECT product_id, valid_from, cost, changed, ' .
						self::costSig() .
						' AS x FROM ' .
						$this->t('cost') .
						' WHERE product_id IN (' .
						implode(',', array_keys($pids)) .
						') ORDER BY valid_from'
				)->rows
				as $row
			) {
				$pid = (int) $row['product_id'];
				$costs[$pid][] = $row;
				$csig[$pid] = (isset($csig[$pid]) ? $csig[$pid] : 0) ^ (int) $row['x'];
			}
		}

		unset($people[0]);

		// An order belongs to the account it was placed with, also when the account has another email address now.
		if ($people) {
			foreach (
				$this->db->query(
					"SELECT customer_id, email, CRC32(email) AS x FROM `{$p}customer` WHERE customer_id IN (" .
						implode(',', array_keys($people)) .
						')'
				)->rows
				as $row
			) {
				$accounts[(int) $row['customer_id']] = $row;
			}
		}

		// A coupon can also pay for the shipping. That part is no discount on goods.
		unset($codes['']);

		if ($codes) {
			$list = [];

			foreach (array_keys($codes) as $code) {
				$list[] = "'" . $this->db->escape((string) $code) . "'";
			}

			$coupons = [];

			foreach (
				$this->db->query(
					"SELECT coupon_id, code, shipping FROM `{$p}coupon` WHERE code IN (" . implode(',', $list) . ')'
				)->rows
				as $row
			) {
				$code = mb_strtolower($row['code'], 'UTF-8');
				$coupons[(int) $row['coupon_id']] = $code;

				if ($row['shipping']) {
					$free[$code] = true;
				}
			}

			// A coupon for some products takes nothing off the others.
			if ($coupons && $pids) {
				$couponIn = implode(',', array_keys($coupons));
				$pidIn = implode(',', array_keys($pids));

				foreach (
					$this->db->query(
						"SELECT coupon_id, product_id FROM `{$p}coupon_product` WHERE coupon_id IN ({$couponIn}) UNION SELECT cc.coupon_id, pc.product_id FROM `{$p}coupon_category` cc JOIN `{$p}category_path` cp ON (cp.path_id = cc.category_id) JOIN `{$p}product_to_category` pc ON (pc.category_id = cp.category_id) WHERE cc.coupon_id IN ({$couponIn}) AND pc.product_id IN ({$pidIn})"
					)->rows
					as $row
				) {
					$only[$coupons[(int) $row['coupon_id']]][(int) $row['product_id']] = true;
				}
			}
		}

		// Reward points pay for the products that can be bought with points.
		foreach (
			$pids
				? $this->db->query(
					"SELECT product_id FROM `{$p}product` WHERE points > 0 AND product_id IN (" .
						implode(',', array_keys($pids)) .
						')'
				)->rows
				: []
			as $row
		) {
			$points[(int) $row['product_id']] = true;
		}

		$orderRows = $lineRows = [];

		foreach ($orders as $id => $o) {
			$mine = isset($lines[$id]) ? $lines[$id] : [];
			$goods = $items = $tax = $shipping = $discount = $couponsum = $paid = $other = $lineX = $totalX = $auto = $lateNet = 0;
			$cuts = ['' => 0, 'coupon' => 0, 'reward' => 0];
			$coupon = '';
			$hasShipping = trim($o['shipping_code'] . $o['shipping_method']) !== '';

			foreach ($mine as $line) {
				$goods += (float) $line['total'];
				$items += (int) $line['quantity'];
				$lineX += (int) $line['x'];
			}

			foreach (isset($totals[$id]) ? $totals[$id] : [] as $row) {
				$value = (float) $row['value'];
				$totalX += (int) $row['x'];
				$auto += isset($roles[$row['code']]) ? 0 : abs($value);
				$role = isset($roles[$row['code']]) ? $roles[$row['code']] : ($value < 0 ? 'discount' : 'other');

				if ($role === 'tax') {
					$tax += $value;
				} elseif ($role === 'shipping') {
					$shipping += $value;
					$hasShipping = true;
				} elseif ($role === 'discount') {
					$discount -= $value;
					$cuts[isset($cuts[$row['code']]) ? $row['code'] : ''] -= $value;
				} elseif ($role === 'paid') {
					$paid -= $value;
				} elseif ($role === 'other') {
					$other += $value;
				}

				if ($row['code'] === 'coupon') {
					$couponsum -= $value;
					$coupon = self::couponCode($row['title']);
				}
			}

			$shipdisc = 0;

			if ($couponsum > 0 && $shipping > 0) {
				if (isset($free[mb_strtolower($coupon, 'UTF-8')])) {
					$shipdisc = min($couponsum, $shipping);
				} elseif ($discount > $goods + 0.00005) {
					$shipdisc = min($discount - $goods, $couponsum, $shipping);
				}
			}

			$discount -= $shipdisc;
			$cuts['coupon'] -= $shipdisc;
			$shipping -= $shipdisc;
			$vouchers = isset($sold[$id]) ? $sold[$id] : 0;
			$total = (float) $o['total'];
			$rest = round($total - ($goods + $vouchers - $discount + $shipping + $tax + $other - $paid), 4);
			$refund = isset($refunds[$id]) ? $refunds[$id] : 0;
			$net = round($goods - $discount - $refund, 4);
			$day = substr((string) $o['date_added'], 0, 10);
			$day = strcmp($day, self::START) < 0 ? self::START : $day;
			$at = $day === substr((string) $o['date_added'], 0, 10) ? $o['date_added'] : $day . ' 00:00:00';
			$payname = self::cut($o['payment_method'], 128);
			$pay = trim($o['payment_code']) === '' ? $payname : self::cut($o['payment_code'], 128);
			$shipname = self::cut(strip_tags(html_entity_decode($o['shipping_method'], ENT_QUOTES, 'UTF-8')), 128);
			$ship = trim($o['shipping_code']) === '' ? $shipname : self::cut($o['shipping_code'], 128);
			$rule = self::rule($rules, 'pay', $pay, $day);
			$fee = $total <= 0 ? 0 : ($rule ? round(($total * $rule['percent']) / 100 + $rule['fixed'], 4) : null);
			$shipcost = $shipping;
			$guess = 0;

			if ($mode !== 'paid') {
				$rule =
					$mode === 'order' ? self::rule($rules, 'order', '', $day) : self::rule($rules, 'ship', $ship, $day);
				$shipcost = !$hasShipping ? 0 : ($rule ? (float) $rule['fixed'] : $shipping);
				$guess = $hasShipping && !$rule ? 1 : 0;
			}

			$account = isset($accounts[(int) $o['customer_id']]) ? $accounts[(int) $o['customer_id']] : null;
			$email = mb_strtolower(
				self::cut($account && trim($account['email']) !== '' ? $account['email'] : $o['email'], 96),
				'UTF-8'
			);
			$buyer = $email !== '' ? $email : ((int) $o['customer_id'] ? '#c' . (int) $o['customer_id'] : '#o' . $id);
			$extra = round($shipping - $shipcost + $other - (float) $fee, 4);

			// An order without goods still has its fee and shipping.
			if (!$mine) {
				$mine[] = ['order_product_id' => 0, 'product_id' => 0, 'quantity' => 0, 'total' => 0];
			}

			$weights = [];

			foreach (['total', 'quantity', ''] as $by) {
				foreach ($mine as $i => $line) {
					$weights[$i] = $by === '' ? 1 : max(0, (float) $line[$by]);
				}

				if (array_sum($weights) > 0) {
					break;
				}
			}

			$whole = array_sum($weights);
			$off = array_fill_keys(array_keys($weights), 0);

			foreach ($cuts as $kind => $amount) {
				$some = $kind === 'reward' ? $points : [];

				if ($kind === 'coupon') {
					$code = mb_strtolower($coupon, 'UTF-8');
					$some = isset($only[$code]) ? $only[$code] : [];
				}

				$part = [];

				foreach ($mine as $i => $line) {
					$part[$i] = isset($some[(int) $line['product_id']]) ? $weights[$i] : 0;
				}

				// Where those products are not in the order any more, or cost less than was taken off, all of them share it.
				$sum = array_sum($part);
				$fits = $sum > 0 && ($goods <= 0 || $amount <= $sum + 0.01);

				foreach (
					abs($amount) > 0.00004 ? self::shared($amount, $fits ? $part : $weights, $fits ? $sum : $whole) : []
					as $i => $value
				) {
					$off[$i] = round($off[$i] + $value, 4);
				}
			}

			$back = self::shared($refund, $weights, $whole);
			$knet = $kcost = $kshare = $missing = 0;

			foreach ($mine as $i => $line) {
				$pid = (int) $line['product_id'];
				$qty = (int) $line['quantity'];
				$cost = null;
				$late = 0;

				if ($qty === 0) {
					$cost = 0;
				} else {
					foreach (isset($costs[$pid]) ? $costs[$pid] : [] as $row) {
						if (strcmp($row['valid_from'], $day) <= 0) {
							$cost = round($qty * $row['cost'], 4);
							$late = strcmp(substr((string) $row['changed'], 0, 10), $day) > 0 ? 1 : 0;
						}
					}
				}

				$share = $weights[$i] / $whole;
				$lineNet = round((float) $line['total'] - $off[$i] - $back[$i], 4);

				if ($cost === null) {
					$missing++;
				} else {
					$knet += $lineNet;
					$kcost += $cost;
					$kshare += $share;
					$lateNet += $late ? $lineNet : 0;
				}

				$lineRows[] =
					'(' .
					$id .
					', ' .
					(int) $line['order_product_id'] .
					", '" .
					$day .
					"', " .
					(int) $o['order_status_id'] .
					', ' .
					$pid .
					", '" .
					$this->db->escape($buyer) .
					"', " .
					$qty .
					', ' .
					self::number($line['total']) .
					', ' .
					self::number($off[$i]) .
					', ' .
					self::number($back[$i]) .
					', ' .
					self::number($lineNet) .
					', ' .
					sprintf('%.17G', $share) .
					', ' .
					sprintf('%.17G', $share * $extra) .
					', ' .
					($cost === null ? 'NULL' : self::number($cost)) .
					', ' .
					$late .
					')';
			}

			$orderRows[] =
				'(' .
				$id .
				', ' .
				(int) $o['store_id'] .
				", '" .
				$day .
				"', '" .
				$this->db->escape($at) .
				"', " .
				(int) $o['order_status_id'] .
				', ' .
				(int) $o['customer_id'] .
				", '" .
				$this->db->escape($buyer) .
				"', '" .
				$this->db->escape(self::cut($o['person'], 80)) .
				"', '" .
				$this->db->escape(self::cut($o['payment_country'], 128)) .
				"', '" .
				$this->db->escape($pay) .
				"', '" .
				$this->db->escape($payname) .
				"', '" .
				$this->db->escape($ship) .
				"', '" .
				$this->db->escape($shipname) .
				"', '" .
				$this->db->escape(self::cut($coupon, 64)) .
				"', " .
				implode(
					', ',
					array_map(
						['Webguard_Report_Facts', 'number'],
						[$total, $goods, $discount, $couponsum, $refund, $tax, $shipping, $shipdisc, $shipcost]
					)
				) .
				', ' .
				$guess .
				', ' .
				implode(', ', array_map(['Webguard_Report_Facts', 'number'], [$other, $rest, $vouchers, $paid])) .
				', ' .
				($fee === null ? 'NULL' : self::number($fee)) .
				', ' .
				self::number($net) .
				', ' .
				$items .
				', ' .
				(isset($lines[$id]) ? count($lines[$id]) : 0) .
				sprintf(', %.0F, %.0F, %.0F, ', $lineX, $totalX, $account ? $account['x'] : 0) .
				self::number($knet) .
				', ' .
				self::number($kcost) .
				', ' .
				sprintf('%.17G', $kshare * $extra) .
				', ' .
				sprintf('%.17G', $kshare) .
				', ' .
				$missing .
				', ' .
				self::number($lateNet) .
				', ' .
				self::number($auto) .
				', ' .
				sprintf('%.0F', $o['sig']) .
				', NOW(), ' .
				(int) $o['young'] .
				')';
		}

		$this->db->query('START TRANSACTION');

		try {
			$this->db->query('DELETE FROM ' . $this->t('line') . " WHERE order_id IN ({$in})");
			$this->db->query('DELETE FROM ' . $this->t('order') . " WHERE order_id IN ({$in})");

			foreach (array_chunk($lineRows, 400) as $part) {
				$this->db->query(
					'INSERT INTO ' .
						$this->t('line') .
						' (order_id, order_product_id, day, status, product_id, buyer, qty, goods, discount, refund, net, share, extra, cost, late) VALUES ' .
						implode(', ', $part)
				);
			}

			foreach (array_chunk($orderRows, 200) as $part) {
				$this->db->query(
					'INSERT INTO ' .
						$this->t('order') .
						' (order_id, store_id, day, at, status, customer_id, buyer, person, country, pay, payname, ship, shipname, coupon, total, goods, discount, couponsum, refund, tax, shipping, shipdisc, shipcost, shipguess, other, rest, sold, paid, fee, net, items, line_n, line_x, total_x, who, knet, kcost, kextra, kshare, missing, late, auto, sig, built, stale) VALUES ' .
						implode(', ', $part)
				);
			}

			// The name a product was last sold under, for products that are no longer in the catalog.
			$rows = [];

			foreach ($names as $pid => $row) {
				$rows[] =
					'(' .
					(int) $pid .
					", '" .
					$this->db->escape(self::cut($row['name'], 255)) .
					"', '" .
					$this->db->escape(self::cut($row['model'], 64)) .
					"', " .
					(int) $row['order_product_id'] .
					sprintf(', %.0F)', isset($csig[(int) $pid]) ? $csig[(int) $pid] : 0);
			}

			foreach (array_chunk($rows, 300) as $part) {
				$this->db->query(
					'INSERT INTO ' .
						$this->t('name') .
						' (product_id, name, model, order_product_id, csig) VALUES ' .
						implode(', ', $part) .
						' ON DUPLICATE KEY UPDATE name = IF(VALUES(order_product_id) >= order_product_id, VALUES(name), name), model = IF(VALUES(order_product_id) >= order_product_id, VALUES(model), model), order_product_id = GREATEST(order_product_id, VALUES(order_product_id))'
				);
			}

			$this->db->query('COMMIT');
		} catch (\Throwable $problem) {
			$this->db->query('ROLLBACK');

			throw $problem;
		}
	}

	// ---- costs ----

	// Products whose cost changed wait here until their order lines have the new cost.
	public function costChanged($pids) {
		self::$checked = null;

		foreach (array_chunk(array_map('intval', $pids), 500) as $part) {
			$this->db->query(
				'INSERT IGNORE INTO ' . $this->t('todo') . ' (product_id) VALUES (' . implode('), (', $part) . ')'
			);
		}
	}

	private function recostSome() {
		$pids = [];

		foreach (
			$this->db->query(
				'SELECT t.product_id, COUNT(l.order_id) AS n FROM (SELECT product_id FROM ' .
					$this->t('todo') .
					' ORDER BY product_id LIMIT 60) t LEFT JOIN ' .
					$this->t('line') .
					' l ON (l.product_id = t.product_id) GROUP BY t.product_id ORDER BY t.product_id'
			)->rows
			as $row
		) {
			$pids[(int) $row['product_id']] = (int) $row['n'];
		}

		$take = [];
		$n = 0;

		foreach ($pids as $pid => $count) {
			if ($take && $n + $count > 4000) {
				break;
			}

			$take[] = $pid;
			$n += $count;
		}

		if (!$take) {
			return;
		}

		$in = implode(',', $take);
		$this->db->query('START TRANSACTION');

		try {
			$this->db->query(
				'UPDATE ' .
					$this->t('line') .
					' l SET l.cost = IF(l.qty = 0, 0, l.qty * (SELECT c.cost FROM ' .
					$this->t('cost') .
					' c WHERE c.product_id = l.product_id AND c.valid_from <= l.day ORDER BY c.valid_from DESC LIMIT 1)), l.late = IF(l.qty = 0, 0, COALESCE((SELECT DATE(c.changed) > l.day FROM ' .
					$this->t('cost') .
					" c WHERE c.product_id = l.product_id AND c.valid_from <= l.day ORDER BY c.valid_from DESC LIMIT 1), 0)) WHERE l.product_id IN ({$in})"
			);
			$this->db->query(
				'UPDATE ' .
					$this->t('order') .
					' o JOIN (SELECT l.order_id, SUM(IF(l.cost IS NULL, 0, l.net)) AS knet, SUM(COALESCE(l.cost, 0)) AS kcost, SUM(IF(l.cost IS NULL, 0, l.extra)) AS kextra, SUM(IF(l.cost IS NULL, 0, l.share)) AS kshare, SUM(l.cost IS NULL) AS missing, SUM(IF(l.late = 1, l.net, 0)) AS late FROM (SELECT DISTINCT order_id FROM ' .
					$this->t('line') .
					" WHERE product_id IN ({$in})) d JOIN " .
					$this->t('line') .
					' l ON (l.order_id = d.order_id) GROUP BY l.order_id) x ON (x.order_id = o.order_id) SET o.knet = x.knet, o.kcost = x.kcost, o.kextra = x.kextra, o.kshare = x.kshare, o.missing = x.missing, o.late = x.late'
			);
			$this->db->query(
				'UPDATE ' .
					$this->t('name') .
					' n LEFT JOIN (SELECT product_id, BIT_XOR(' .
					self::costSig() .
					') AS x FROM ' .
					$this->t('cost') .
					" WHERE product_id IN ({$in}) GROUP BY product_id) c ON (c.product_id = n.product_id) SET n.csig = COALESCE(c.x, 0) WHERE n.product_id IN ({$in})"
			);
			$this->db->query('DELETE FROM ' . $this->t('todo') . " WHERE product_id IN ({$in})");
			$this->db->query('COMMIT');
		} catch (\Throwable $problem) {
			$this->db->query('ROLLBACK');

			throw $problem;
		}
	}
}
