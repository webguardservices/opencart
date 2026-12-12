<?php
/**
 * Products Studio: reads the catalog for the sheet, understands what was typed, and writes one value at a time, each only
 * where the store still holds what the person saw.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Products_Studio {
	const CODE = 'module_webguard_products_studio';
	const ROUTE = 'extension/module/webguard_products_studio';

	// The name of a product in a language that has no text yet. No text of a store can be this.
	const NOTEXT = "\0";

	// Settings that come back after the module was uninstalled and installed again.
	const REMEMBERED = ['days', 'fall', 'floor', 'tell', 'cron'];

	protected $registry;
	private $names = [];
	private $wide = [];

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// ---- settings ----

	public function table($name) {
		return '`' . DB_PREFIX . 'webguard_products_' . $name . '`';
	}

	public function setting($key, $default = '') {
		$value = $this->config->get(self::CODE . '_' . $key);

		return $value === null ? $default : $value;
	}

	// Does something that must never print a message into a page, whatever goes wrong in it.
	public static function quietly($do) {
		set_error_handler(function () {
			return true;
		});

		try {
			return $do();
		} catch (\Throwable $e) {
			return null;
		} finally {
			restore_error_handler();
		}
	}

	// One setting, without touching the others. OpenCart deletes the settings when a module is uninstalled, so some are
	// also kept beside.
	public function keep($key, $value) {
		$at =
			"store_id = 0 AND code = '" .
			self::CODE .
			"' AND `key` = '" .
			$this->db->escape(self::CODE . '_' . $key) .
			"'";

		if ($this->db->query('SELECT setting_id FROM `' . DB_PREFIX . 'setting` WHERE ' . $at . ' LIMIT 1')->row) {
			$this->db->query(
				'UPDATE `' .
					DB_PREFIX .
					"setting` SET value = '" .
					$this->db->escape($value) .
					"', serialized = 0 WHERE " .
					$at
			);
		} else {
			$this->db->query(
				'INSERT INTO `' .
					DB_PREFIX .
					'setting` SET ' .
					str_replace(' AND ', ', ', $at) .
					", value = '" .
					$this->db->escape($value) .
					"', serialized = 0"
			);
		}

		$this->config->set(self::CODE . '_' . $key, (string) $value);

		if (in_array($key, self::REMEMBERED, true)) {
			$this->setState('kept_' . $key, (string) $value);
		}
	}

	// Brings the tables of an older version up to this one, once.
	public function upgrade() {
		if ($this->state('schema') === '3') {
			return;
		}

		// When each product was looked at, and the look before a difference was found.
		foreach (['now' => 'looked', 'log' => 'prev'] as $table => $column) {
			if (
				!$this->db->query('SHOW COLUMNS FROM ' . $this->table($table) . " WHERE Field = '" . $column . "'")->row
			) {
				$this->db->query('ALTER TABLE ' . $this->table($table) . ' ADD ' . $column . ' INT NOT NULL DEFAULT 0');
			}
		}

		$this->db->query('ALTER TABLE ' . $this->table('state') . ' MODIFY value TEXT NOT NULL');

		foreach (self::REMEMBERED as $key) {
			if ($this->config->has(self::CODE . '_' . $key) && $this->state('kept_' . $key) === '') {
				$this->setState('kept_' . $key, (string) $this->setting($key));
			}
		}

		$this->setState('schema', '3');
	}

	// ---- dates as the store shows them ----

	public function format() {
		$format = (string) $this->language->get('date_format_short');

		return $format === '' || $format === 'date_format_short' ? 'Y-m-d' : $format;
	}

	public function day($iso) {
		if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})/', (string) $iso, $m) || $m[1] === '0000') {
			return '';
		}

		return date($this->format(), (int) mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]));
	}

	public function when($time) {
		return (int) $time ? date(date('Y', (int) $time) === date('Y') ? 'M j, H:i' : 'M j, Y, H:i', (int) $time) : '';
	}

	public function state($name, $default = '') {
		$row = $this->db->query(
			'SELECT value FROM ' . $this->table('state') . " WHERE name = '" . $this->db->escape($name) . "'"
		)->row;

		return $row ? $row['value'] : $default;
	}

	public function setState($name, $value) {
		$this->db->query(
			'REPLACE INTO ' .
				$this->table('state') .
				" SET name = '" .
				$this->db->escape($name) .
				"', value = '" .
				$this->db->escape($value) .
				"'"
		);
	}

	public function base() {
		return defined('HTTPS_CATALOG') ? HTTPS_CATALOG : HTTPS_SERVER;
	}

	public function group() {
		return (int) $this->config->get('config_customer_group_id');
	}

	public function lock($name, $wait = 0) {
		return (int) $this->db->query("SELECT GET_LOCK('" . $this->lockName($name) . "', " . (int) $wait . ') AS l')
			->row['l'] === 1;
	}

	public function unlock($name) {
		$this->db->query("SELECT RELEASE_LOCK('" . $this->lockName($name) . "')");
	}

	private function lockName($name) {
		return 'wgpr_' . substr(md5(DB_DATABASE . DB_PREFIX), 0, 12) . '_' . preg_replace('/[^a-z0-9]/', '', $name);
	}

	public function ids($list) {
		$out = [];

		foreach (is_array($list) ? $list : [] as $id) {
			if (is_scalar($id) && (int) $id > 0) {
				$out[(int) $id] = (int) $id;
			}
		}

		return array_values($out);
	}

	// ---- the fields ----

	// t: where it is kept. p product, d text per language, s special price, c categories, o one option value. k: what kind.
	public static function fields() {
		return [
			'name' => ['t' => 'd', 'k' => 'text', 'max' => 255, 'min' => 1],
			'model' => ['t' => 'p', 'k' => 'text', 'max' => 64, 'min' => 1],
			'sku' => ['t' => 'p', 'k' => 'text', 'max' => 64, 'min' => 0],
			'price' => ['t' => 'p', 'k' => 'money'],
			'special' => ['t' => 's', 'k' => 'special'],
			'quantity' => ['t' => 'p', 'k' => 'int', 'from' => -2147483647],
			'status' => ['t' => 'p', 'k' => 'bool'],
			'categories' => ['t' => 'c', 'k' => 'categories'],
			'manufacturer_id' => ['t' => 'p', 'k' => 'ref'],
			'weight' => ['t' => 'p', 'k' => 'weight'],
			'weight_class_id' => ['t' => 'p', 'k' => 'ref'],
			'tax_class_id' => ['t' => 'p', 'k' => 'ref'],
			'stock_status_id' => ['t' => 'p', 'k' => 'ref'],
			'minimum' => ['t' => 'p', 'k' => 'int', 'from' => 1],
			'sort_order' => ['t' => 'p', 'k' => 'int', 'from' => -2147483647],
			'date_available' => ['t' => 'p', 'k' => 'date'],
			'points' => ['t' => 'p', 'k' => 'int', 'from' => -2147483647],
			'subtract' => ['t' => 'p', 'k' => 'bool'],
			'shipping' => ['t' => 'p', 'k' => 'bool'],
			'ean' => ['t' => 'p', 'k' => 'text', 'max' => 14, 'min' => 0],
			'upc' => ['t' => 'p', 'k' => 'text', 'max' => 12, 'min' => 0],
			'mpn' => ['t' => 'p', 'k' => 'text', 'max' => 64, 'min' => 0],
			'location' => ['t' => 'p', 'k' => 'text', 'max' => 128, 'min' => 0],
			'meta_title' => ['t' => 'd', 'k' => 'text', 'max' => 255, 'min' => 1],
			'meta_description' => ['t' => 'd', 'k' => 'text', 'max' => 255, 'min' => 0],
			'meta_keyword' => ['t' => 'd', 'k' => 'text', 'max' => 255, 'min' => 0],
			'tag' => ['t' => 'd', 'k' => 'text', 'max' => 2000, 'min' => 0],
			'description' => ['t' => 'd', 'k' => 'long', 'max' => 60000, 'min' => 0],
			'option_price' => ['t' => 'o', 'k' => 'signed'],
			'option_quantity' => ['t' => 'o', 'k' => 'int', 'from' => -2147483647]
		];
	}

	public static function field($name) {
		static $fields;

		if ($fields === null) {
			$fields = self::fields();
		}

		return is_string($name) && isset($fields[$name]) ? $fields[$name] : null;
	}

	// Text of the store as readable UTF-8, whatever bytes are there.
	public static function text($value) {
		$value = (string) $value;

		if (!mb_check_encoding($value, 'UTF-8')) {
			$value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
		}

		return htmlspecialchars_decode($value, ENT_QUOTES);
	}

	// As OpenCart keeps what its own form sends.
	public static function packed($text) {
		return htmlspecialchars($text, ENT_COMPAT, 'UTF-8');
	}

	// The value as the sheet shows it. The same string comes back when somebody changes the cell.
	public static function show($field, $raw) {
		$f = self::field($field);

		if ($raw === self::NOTEXT) {
			return '';
		}

		switch ($f['k']) {
			case 'money':
				return Webguard_Products_Studio_Money::show(Webguard_Products_Studio_Money::plain($raw, 4), 2);
			case 'weight':
				return Webguard_Products_Studio_Money::show(Webguard_Products_Studio_Money::plain($raw, 8), 2);
			case 'signed':
				return $raw === ''
					? ''
					: $raw[0] .
							Webguard_Products_Studio_Money::show(
								Webguard_Products_Studio_Money::plain(substr($raw, 1), 4),
								2
							);
			case 'date':
				return $raw === '0000-00-00' ? '' : (string) $raw;
			case 'special':
				if ($raw === '' || $raw[0] === '~') {
					return '';
				}

				$p = array_pad(explode('|', $raw), 3, '');

				return Webguard_Products_Studio_Money::show($p[0], 2) .
					'|' .
					($p[1] === '0000-00-00' ? '' : $p[1]) .
					'|' .
					($p[2] === '0000-00-00' ? '' : $p[2]);
			case 'text':
			case 'long':
				return self::text($raw);
			default:
				return (string) $raw;
		}
	}

	// The value in words, for the review and the history.
	public function words($field, $raw, $say) {
		$f = self::field($field);

		if (!$f) {
			return self::text($raw);
		}

		$raw = (string) $raw;
		$shown = self::show($field, $raw);

		if ($f['k'] === 'bool') {
			return $say($field === 'status' ? ($shown ? 'js_on' : 'js_off') : ($shown ? 'js_yes' : 'js_no'));
		}

		if ($f['k'] === 'ref') {
			$names = $this->names($field);

			return (int) $raw === 0 ? '' : (isset($names[(int) $raw]) ? $names[(int) $raw] : '#' . (int) $raw);
		}

		if ($f['k'] === 'categories') {
			$names = $this->names('categories');
			$out = [];

			foreach ($shown === '' ? [] : explode(',', $shown) as $id) {
				$out[] = isset($names[(int) $id]) ? $names[(int) $id] : '#' . (int) $id;
			}

			return implode(' | ', $out);
		}

		if ($f['k'] === 'special') {
			if ($shown === '') {
				return '';
			}

			[$price, $from, $to] = explode('|', $shown);

			return $price .
				($from === '' ? '' : ' ' . $say('js_from') . ' ' . $this->day($from)) .
				($to === '' ? '' : ' ' . $say('js_until') . ' ' . $this->day($to));
		}

		return $f['k'] === 'date' ? $this->day($shown) : $shown;
	}

	// id => name of everything a cell can point to.
	public function names($field) {
		if (isset($this->names[$field])) {
			return $this->names[$field];
		}

		$p = DB_PREFIX;
		$lang = (int) $this->config->get('config_language_id');
		$sql = [
			'manufacturer_id' => "SELECT manufacturer_id AS id, name FROM `{$p}manufacturer` ORDER BY name LIMIT 5000",
			'tax_class_id' => "SELECT tax_class_id AS id, title AS name FROM `{$p}tax_class` ORDER BY title",
			'stock_status_id' => "SELECT stock_status_id AS id, name FROM `{$p}stock_status` WHERE language_id = {$lang} ORDER BY name",
			'weight_class_id' => "SELECT weight_class_id AS id, title AS name FROM `{$p}weight_class_description` WHERE language_id = {$lang} ORDER BY title",
			'categories' => "SELECT cp.category_id AS id, GROUP_CONCAT(cd.name ORDER BY cp.level SEPARATOR ' > ') AS name FROM `{$p}category_path` cp JOIN `{$p}category_description` cd ON (cd.category_id = cp.path_id AND cd.language_id = {$lang}) GROUP BY cp.category_id ORDER BY name LIMIT 10000",
			'store' => "SELECT store_id AS id, name FROM `{$p}store` ORDER BY name LIMIT 500",
			'group' => "SELECT g.customer_group_id AS id, d.name FROM `{$p}customer_group` g LEFT JOIN `{$p}customer_group_description` d ON (d.customer_group_id = g.customer_group_id AND d.language_id = {$lang}) ORDER BY g.sort_order, d.name",
			'language' => "SELECT language_id AS id, name FROM `{$p}language` WHERE status = 1 ORDER BY sort_order, name"
		];
		$out = [];

		if ($field === 'store') {
			$out[0] = self::text($this->config->get('config_name'));
		}

		foreach ($this->db->query($sql[$field])->rows as $row) {
			$out[(int) $row['id']] = self::text($row['name']);
		}

		return $this->names[$field] = $out;
	}

	// What a person typed, as the database keeps it. $named: names instead of numbers, as in a file. Throws the reason.
	public function parse($field, $text, $named = false) {
		$f = self::field($field);

		if (!$f || !is_scalar($text)) {
			throw new InvalidArgumentException('e_field');
		}

		$text = (string) $text;

		if (!mb_check_encoding($text, 'UTF-8')) {
			throw new InvalidArgumentException('e_text');
		}

		if ($f['k'] === 'text' || $f['k'] === 'long') {
			$text =
				$f['k'] === 'long'
					? str_replace("\0", '', $text)
					: trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text));
			$raw = self::packed($text);

			if (mb_strlen($raw, 'UTF-8') < $f['min']) {
				throw new InvalidArgumentException('e_empty');
			}

			if (mb_strlen($raw, 'UTF-8') > $f['max'] || ($f['k'] === 'long' && strlen($raw) > 65000)) {
				throw new InvalidArgumentException('e_long');
			}

			if (self::four($raw) && !$this->wide($field)) {
				throw new InvalidArgumentException('e_wide');
			}

			return $raw;
		}

		$text = trim($text);

		switch ($f['k']) {
			case 'money':
			case 'weight':
				return $this->number($text, $f['k'] === 'money' ? 4 : 8, $f['k'] === 'money' ? 11 : 7);
			case 'int':
				$n = (int) $this->number($text, 0, 10);

				if ($n > 2147483647 || $n < $f['from']) {
					throw new InvalidArgumentException($field === 'minimum' ? 'e_minimum' : 'e_range');
				}

				return (string) $n;
			case 'signed':
				$sign = $text !== '' && $text[0] === '-' ? '-' : '+';

				return $sign . $this->number(ltrim($text, '+-'), 4, 11);
			case 'bool':
				$low = strtolower($text);

				if (in_array($low, ['1', 'yes', 'on', 'true', 'enabled'], true)) {
					return '1';
				}

				if (in_array($low, ['0', 'no', 'off', 'false', 'disabled'], true)) {
					return '0';
				}

				throw new InvalidArgumentException('e_yesno');
			case 'date':
				return $this->date($text);
			case 'ref':
				return (string) $this->find($field, $text, $named);
			case 'categories':
				$out = [];

				foreach (preg_split($named ? '/\s*\|\s*/u' : '/,/', $text, -1, PREG_SPLIT_NO_EMPTY) as $one) {
					$out[] = $this->find('categories', $one, $named);
				}

				$out = array_values(array_unique($out));
				sort($out);

				return implode(',', $out);
			case 'special':
				if (trim($text, '| ') === '') {
					return '';
				}

				$part = array_pad(explode('|', $text), 3, '');

				if (trim($part[0]) === '') {
					throw new InvalidArgumentException('e_special');
				}

				$price = $this->number(trim($part[0]), 4, 11);
				$from = $this->date(trim($part[1]));
				$to = $this->date(trim($part[2]));

				if ($from !== '0000-00-00' && $to !== '0000-00-00' && $to <= $from) {
					throw new InvalidArgumentException('e_dates');
				}

				return $price . '|' . $from . '|' . $to;
		}

		throw new InvalidArgumentException('e_field');
	}

	private function number($text, $places, $digits) {
		$n = Webguard_Products_Studio_Money::read($text, $places, $digits);

		if ($n === null || $n === false) {
			throw new InvalidArgumentException($n === false ? 'e_unclear' : 'e_number');
		}

		if ($places && $n[0] === '-') {
			throw new InvalidArgumentException('e_negative');
		}

		return $n;
	}

	private function date($text) {
		if ($text === '' || $text === '0000-00-00') {
			return '0000-00-00';
		}

		// As the store writes dates, when that can be read in one way only.
		$format = $this->format();

		if (preg_match('/^[dmYjny .\/-]+$/D', $format) && !preg_match('/^[0-9]{4}-/', $text)) {
			$d = DateTime::createFromFormat('!' . $format, $text);

			if ($d && $d->format($format) === $text) {
				$text = $d->format('Y-m-d');
			}
		}

		if (
			!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $text, $m) ||
			!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ||
			(int) $m[1] < 1000
		) {
			throw new InvalidArgumentException('e_date');
		}

		return $text;
	}

	private function find($field, $text, $named) {
		$names = $this->names($field);

		if ($text === '' || $text === '0') {
			if ($field !== 'manufacturer_id' && $field !== 'tax_class_id') {
				throw new InvalidArgumentException('e_unknown');
			}

			return 0;
		}

		if ($named) {
			$low = mb_strtolower($text, 'UTF-8');
			$hits = [];

			foreach ($names as $id => $name) {
				if (mb_strtolower($name, 'UTF-8') === $low) {
					$hits[] = $id;
				}
			}

			if (count($hits) > 1) {
				throw new InvalidArgumentException('e_twice');
			}

			if ($hits) {
				return $hits[0];
			}
		}

		if (!ctype_digit($text) || strlen($text) > 10 || !isset($names[(int) $text])) {
			throw new InvalidArgumentException('e_unknown');
		}

		return (int) $text;
	}

	protected static function four($text) {
		return (bool) preg_match('/[\x{10000}-\x{10FFFF}]/u', $text);
	}

	// Whether the column of this field keeps characters of four bytes. Each column can be different.
	protected function wide($field) {
		if (!isset($this->wide[$field])) {
			$f = self::field($field);
			$row = $this->db->query(
				'SHOW FULL COLUMNS FROM `' .
					DB_PREFIX .
					($f['t'] === 'd' ? 'product_description' : 'product') .
					"` WHERE Field = '" .
					$this->db->escape($field) .
					"'"
			)->row;
			$set = $row ? (string) $row['Collation'] : 'utf8';
			$this->wide[$field] =
				$row &&
				($set === '' ||
					strpos($set, 'utf8mb4') === 0 ||
					strpos($set, 'utf16') === 0 ||
					strpos($set, 'utf32') === 0);
		}

		return $this->wide[$field];
	}

	// ---- reading ----

	// Values as the database keeps them: id => "field@lang" => value. $need: list of array(field, lang).
	// $expected: the special price lines somebody saw, so that the same line is found again.
	public function read($ids, $need, $expected = []) {
		$out = [];

		if (!$ids) {
			return $out;
		}

		$in = implode(',', array_map('intval', $ids));
		$cols = $texts = $groups = $options = [];
		$categories = false;

		foreach ($need as $one) {
			$f = self::field($one[0]);

			if ($f['t'] === 'p') {
				$cols[$one[0]] = '`' . $one[0] . '`';
			} elseif ($f['t'] === 'd') {
				$texts[(int) $one[1]][$one[0]] = '`' . $one[0] . '`';
			} elseif ($f['t'] === 's') {
				$groups[(int) $one[1]] = true;
			} elseif ($f['t'] === 'o') {
				$options[(int) $one[1]] = (int) $one[1];
			} else {
				$categories = true;
			}
		}

		foreach (
			$this->db->query(
				'SELECT product_id' .
					($cols ? ', ' . implode(', ', $cols) : '') .
					' FROM `' .
					DB_PREFIX .
					'product` WHERE product_id IN (' .
					$in .
					')'
			)->rows
			as $row
		) {
			$id = (int) $row['product_id'];
			$out[$id] = [];

			foreach ($cols as $name => $sql) {
				$f = self::field($name);
				$out[$id][$name . '@0'] =
					$f['k'] === 'money'
						? Webguard_Products_Studio_Money::plain($row[$name], 4)
						: ($f['k'] === 'weight'
							? Webguard_Products_Studio_Money::plain($row[$name], 8)
							: (string) $row[$name]);
			}

			if ($categories) {
				$out[$id]['categories@0'] = [];
			}
		}

		foreach ($texts as $lang => $list) {
			foreach (
				$this->db->query(
					'SELECT product_id, ' .
						implode(', ', $list) .
						' FROM `' .
						DB_PREFIX .
						'product_description` WHERE language_id = ' .
						(int) $lang .
						' AND product_id IN (' .
						$in .
						')'
				)->rows
				as $row
			) {
				foreach ($list as $name => $sql) {
					if (isset($out[(int) $row['product_id']])) {
						$out[(int) $row['product_id']][$name . '@' . $lang] = (string) $row[$name];
					}
				}
			}

			// A text in a new language begins with the name.
			foreach (isset($list['name']) ? array_keys($out) : [] as $id) {
				$out[$id] += ['name@' . $lang => self::NOTEXT];
			}
		}

		if ($categories) {
			foreach (
				$this->db->query(
					'SELECT product_id, category_id FROM `' .
						DB_PREFIX .
						'product_to_category` WHERE product_id IN (' .
						$in .
						') ORDER BY category_id'
				)->rows
				as $row
			) {
				if (isset($out[(int) $row['product_id']])) {
					$out[(int) $row['product_id']]['categories@0'][] = (int) $row['category_id'];
				}
			}

			foreach ($out as $id => $row) {
				$out[$id]['categories@0'] = implode(',', $row['categories@0']);
			}
		}

		if ($options) {
			foreach (
				$this->db->query(
					'SELECT product_option_value_id AS o, product_id, quantity, price_prefix, price FROM `' .
						DB_PREFIX .
						'product_option_value` WHERE product_id IN (' .
						$in .
						') AND product_option_value_id IN (' .
						implode(',', $options) .
						')'
				)->rows
				as $row
			) {
				if (!isset($out[(int) $row['product_id']])) {
					continue;
				}

				// Other extensions know more signs. Their prices are left alone.
				if ($row['price_prefix'] === '+' || $row['price_prefix'] === '-') {
					$out[(int) $row['product_id']]['option_price@' . (int) $row['o']] =
						$row['price_prefix'] . Webguard_Products_Studio_Money::plain($row['price'], 4);
				}
				$out[(int) $row['product_id']]['option_quantity@' . (int) $row['o']] = (string) $row['quantity'];
			}
		}

		foreach (array_keys($groups) as $group) {
			$rows = $this->specials($ids, $group);

			foreach ($out as $id => $row) {
				$want = isset($expected[$id]['special@' . $group]) ? $expected[$id]['special@' . $group] : null;
				$out[$id]['special@' . $group] = $this->special(isset($rows[$id]) ? $rows[$id] : [], $want);
			}
		}

		return $out;
	}

	// The special prices of one customer group, in OpenCart's own order.
	public function specials($ids, $group) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT product_special_id, product_id, priority, price, date_start, date_end FROM `' .
					DB_PREFIX .
					'product_special` WHERE customer_group_id = ' .
					(int) $group .
					' AND product_id IN (' .
					implode(',', array_map('intval', $ids)) .
					') ORDER BY product_id, priority, price, product_special_id'
			)->rows
			as $row
		) {
			$row['key'] =
				Webguard_Products_Studio_Money::plain($row['price'], 4) .
				'|' .
				$row['date_start'] .
				'|' .
				$row['date_end'] .
				'|' .
				(int) $row['priority'];
			$out[(int) $row['product_id']][] = $row;
		}

		return $out;
	}

	// What "no special price" looks like when other lines of the same group stay.
	private static function none($rows) {
		return $rows ? '~' . substr(md5(implode(';', array_column($rows, 'key'))), 0, 12) : '';
	}

	// Which line the sheet shows: the one in force, else the next, else the last one.
	public function special($rows, $want = null) {
		if ($want !== null && $want !== '' && $want[0] !== '~') {
			foreach ($rows as $row) {
				if ($row['key'] === $want) {
					return $want;
				}
			}
		} elseif ($want !== null && self::none($rows) === $want) {
			return $want;
		}

		$today = date('Y-m-d');
		$next = $last = null;

		foreach ($rows as $row) {
			$begun = $row['date_start'] === '0000-00-00' || $row['date_start'] <= $today;
			$over = $row['date_end'] !== '0000-00-00' && $row['date_end'] <= $today;

			if ($begun && !$over) {
				return $row['key'];
			}

			if (!$begun && !$over && ($next === null || $row['date_start'] < $next['date_start'])) {
				$next = $row;
			}

			if ($over && ($last === null || $row['date_end'] > $last['date_end'])) {
				$last = $row;
			}
		}

		$row = $next !== null ? $next : $last;

		return $row ? $row['key'] : '';
	}

	// ---- finding products ----

	public function where($f, $lang) {
		$f = is_array($f) ? $f : [];
		$p = DB_PREFIX;
		$w = [];
		$get = function ($key) use ($f) {
			return isset($f[$key]) && is_scalar($f[$key]) ? trim((string) $f[$key]) : '';
		};
		$find = mb_check_encoding($get('find'), 'UTF-8') ? mb_substr($get('find'), 0, 100, 'UTF-8') : '';

		foreach (preg_split('/\s+/u', $find, 8, PREG_SPLIT_NO_EMPTY) as $word) {
			$like = " LIKE '%" . $this->db->escape(addcslashes(self::packed($word), '%_\\')) . "%'";
			$any = [];

			// A column that cannot keep such a character cannot be compared with it either.
			foreach (
				['name' => 'd.name', 'model' => 'p.model', 'sku' => 'p.sku', 'ean' => 'p.ean']
				as $field => $column
			) {
				if (!self::four($word) || $this->wide($field)) {
					$any[] = $column . $like;
				}
			}

			if (ctype_digit($word) && strlen($word) < 10) {
				$any[] = 'p.product_id = ' . (int) $word;
			}

			$w[] = $any ? '(' . implode(' OR ', $any) . ')' : '0';
		}

		if (ctype_digit($get('category')) && $get('category') !== '0') {
			$w[] =
				"p.product_id IN (SELECT pc.product_id FROM `{$p}product_to_category` pc JOIN `{$p}category_path` cp ON (cp.category_id = pc.category_id) WHERE cp.path_id = " .
				(int) $get('category') .
				')';
		} elseif ($get('category') === 'none') {
			$w[] = "NOT EXISTS (SELECT 1 FROM `{$p}product_to_category` pc WHERE pc.product_id = p.product_id)";
		}

		foreach (
			['manufacturer' => 'manufacturer_id', 'tax' => 'tax_class_id', 'stock_status' => 'stock_status_id']
			as $key => $column
		) {
			if (ctype_digit($get($key))) {
				$w[] = 'p.' . $column . ' = ' . (int) $get($key);
			}
		}

		if ($get('status') === '1' || $get('status') === '0') {
			$w[] = 'p.status = ' . (int) $get('status');
		}

		if (ctype_digit($get('store'))) {
			$w[] =
				"EXISTS (SELECT 1 FROM `{$p}product_to_store` ps WHERE ps.product_id = p.product_id AND ps.store_id = " .
				(int) $get('store') .
				')';
		}

		$stock = [
			'out' => 'p.quantity <= 0',
			'negative' => 'p.quantity < 0',
			'in' => 'p.quantity > 0',
			'under' => '(p.quantity > 0 AND p.quantity < p.minimum)'
		];

		if (isset($stock[$get('stock')])) {
			$w[] = $stock[$get('stock')];
		}

		foreach (
			[
				'price_from' => ['p.price >=', 4],
				'price_to' => ['p.price <=', 4],
				'quantity_from' => ['p.quantity >=', 0],
				'quantity_to' => ['p.quantity <=', 0]
			]
			as $key => $how
		) {
			$n = $get($key) === '' ? null : Webguard_Products_Studio_Money::read($get($key), $how[1], 9);

			if (is_string($n)) {
				$w[] = $how[0] . ' ' . $n;
			}
		}

		$of =
			"`{$p}product_special` s WHERE s.product_id = p.product_id AND s.customer_group_id = " .
			((int) $get('group') ? (int) $get('group') : $this->group());
		$on =
			"(s.date_start = '0000-00-00' OR s.date_start < NOW()) AND (s.date_end = '0000-00-00' OR s.date_end > NOW())";

		switch ($get('special')) {
			case 'on':
				$w[] = 'EXISTS (SELECT 1 FROM ' . $of . ' AND ' . $on . ')';
				break;
			case 'none':
				$w[] = 'NOT EXISTS (SELECT 1 FROM ' . $of . ')';
				break;
			case 'ended':
				$w[] =
					'EXISTS (SELECT 1 FROM ' .
					$of .
					" AND s.date_end <> '0000-00-00' AND s.date_end <= NOW()) AND NOT EXISTS (SELECT 1 FROM " .
					$of .
					" AND (s.date_end = '0000-00-00' OR s.date_end > NOW()))";
				break;
			case 'above':
				$w[] = 'EXISTS (SELECT 1 FROM ' . $of . ' AND ' . $on . ' AND s.price >= p.price)';
				break;
		}

		if (isset($f['models']) && is_array($f['models']) && $f['models']) {
			$list = [];

			foreach (array_slice($f['models'], 0, 5000) as $model) {
				if (
					is_scalar($model) &&
					trim((string) $model) !== '' &&
					mb_check_encoding((string) $model, 'UTF-8') &&
					(!self::four((string) $model) || $this->wide('model'))
				) {
					$list[] =
						"'" . $this->db->escape(mb_substr(self::packed(trim((string) $model)), 0, 64, 'UTF-8')) . "'";
				}
			}

			$w[] = $list ? 'p.model IN (' . implode(',', array_unique($list)) . ')' : '0';
		}

		if (isset($f['ids']) && is_array($f['ids'])) {
			$ids = array_slice($this->ids($f['ids']), 0, 20000);
			$w[] = $ids ? 'p.product_id IN (' . implode(',', $ids) . ')' : '0';
		}

		return " FROM `{$p}product` p LEFT JOIN `{$p}product_description` d ON (d.product_id = p.product_id AND d.language_id = " .
			(int) $lang .
			')' .
			($w ? ' WHERE ' . implode(' AND ', $w) : ' WHERE 1');
	}

	public function count($filter, $lang) {
		$from = $this->where($filter, $lang);

		// The text table is only needed when words are looked for.
		if (strpos($from, '(d.name LIKE') === false && strpos($from, 'd.name') === false) {
			$from = preg_replace('/ LEFT JOIN `[^`]+` d ON \([^)]*\)/', '', $from, 1);
		}

		return (int) $this->db->query('SELECT COUNT(*) AS n' . $from)->row['n'];
	}

	// One block of the sheet. $columns: "field@lang".
	public function rows($filter, $sort, $down, $offset, $limit, $lang, $group, $columns, $options = false) {
		$order = ['id' => 'p.product_id', 'name' => 'd.name', 'manufacturer_id' => 'm.name'];
		$f = self::field($sort);
		$by = isset($order[$sort]) ? $order[$sort] : ($f && $f['t'] === 'p' ? 'p.`' . $sort . '`' : 'd.name');
		$ids = [];

		$from = $this->where($filter, $lang);

		if ($by === 'm.name') {
			$from = preg_replace(
				'/ WHERE /',
				' LEFT JOIN `' . DB_PREFIX . 'manufacturer` m ON (m.manufacturer_id = p.manufacturer_id) WHERE ',
				$from,
				1
			);
		}

		foreach (
			$this->db->query(
				'SELECT p.product_id' .
					$from .
					' ORDER BY ' .
					$by .
					($down ? ' DESC' : '') .
					', p.product_id LIMIT ' .
					max(0, (int) $offset) .
					', ' .
					max(1, min(1000, (int) $limit))
			)->rows
			as $row
		) {
			$ids[] = (int) $row['product_id'];
		}

		return $this->rowsOf($ids, $lang, $group, $columns, $options);
	}

	public function rowsOf($ids, $lang, $group, $columns, $options = false) {
		if (!$ids) {
			return [];
		}

		$need = [['name', $lang], ['model', 0], ['price', 0], ['special', $group]];

		foreach ($columns as $column) {
			$one = $this->column($column);

			if ($one) {
				$need[] = $one;
			}
		}

		$values = $this->read($ids, $need);
		$in = implode(',', $ids);
		$more = $image = [];

		foreach (
			$this->db->query(
				'SELECT product_id, COUNT(*) AS n, SUM(customer_group_id <> ' .
					(int) $group .
					') AS other FROM `' .
					DB_PREFIX .
					'product_special` WHERE product_id IN (' .
					$in .
					') GROUP BY product_id'
			)->rows
			as $row
		) {
			$more[(int) $row['product_id']] = [(int) $row['other'], (int) $row['n'] - (int) $row['other'], 0];
		}

		foreach (
			$this->db->query(
				'SELECT product_id, COUNT(*) AS n FROM `' .
					DB_PREFIX .
					'product_discount` WHERE product_id IN (' .
					$in .
					') GROUP BY product_id'
			)->rows
			as $row
		) {
			$more[(int) $row['product_id']] = isset($more[(int) $row['product_id']])
				? $more[(int) $row['product_id']]
				: [0, 0, 0];
			$more[(int) $row['product_id']][2] = (int) $row['n'];
		}

		foreach (
			$this->db->query(
				'SELECT product_id, image FROM `' . DB_PREFIX . 'product` WHERE product_id IN (' . $in . ')'
			)->rows
			as $row
		) {
			$image[(int) $row['product_id']] = (string) $row['image'];
		}

		$list = $options ? $this->options($ids, $lang) : [];
		$out = [];

		foreach ($ids as $id) {
			if (!isset($values[$id])) {
				continue;
			}

			$v = [];

			foreach ($values[$id] as $key => $raw) {
				[$field] = explode('@', $key);
				$shown = self::show($field, $raw);
				$v[$key] =
					$field === 'description'
						? mb_substr(
							trim(
								preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($shown), ENT_QUOTES, 'UTF-8'))
							),
							0,
							120,
							'UTF-8'
						)
						: $shown;
			}

			$out[] = [
				'id' => $id,
				'v' => $v,
				'image' => isset($image[$id]) ? $image[$id] : '',
				'more' => isset($more[$id]) ? $more[$id] : [0, 0, 0],
				'options' => isset($list[$id]) ? $list[$id] : []
			];
		}

		return $out;
	}

	// The option values of these products, with their names.
	public function options($ids, $lang, $only = []) {
		$p = DB_PREFIX;
		$out = [];

		foreach (
			$this->db->query(
				"SELECT v.product_option_value_id AS o, v.product_id, v.quantity, v.price_prefix, v.price, n.name AS option_name, w.name AS value_name FROM `{$p}product_option_value` v LEFT JOIN `{$p}option_description` n ON (n.option_id = v.option_id AND n.language_id = " .
					(int) $lang .
					") LEFT JOIN `{$p}option_value_description` w ON (w.option_value_id = v.option_value_id AND w.language_id = " .
					(int) $lang .
					") LEFT JOIN `{$p}option_value` s ON (s.option_value_id = v.option_value_id) WHERE v.product_id IN (" .
					implode(',', array_map('intval', $ids)) .
					')' .
					($only
						? ' AND v.product_option_value_id IN (' . implode(',', array_map('intval', $only)) . ')'
						: '') .
					' ORDER BY v.product_id, v.product_option_id, s.sort_order, w.name LIMIT 20000'
			)->rows
			as $row
		) {
			$known = $row['price_prefix'] === '+' || $row['price_prefix'] === '-';
			$price = Webguard_Products_Studio_Money::show(Webguard_Products_Studio_Money::plain($row['price'], 4), 2);
			$out[(int) $row['product_id']][] = [
				'o' => (int) $row['o'],
				'name' => self::text((string) $row['option_name']) . ': ' . self::text((string) $row['value_name']),
				'price' => $known ? $row['price_prefix'] . $price : null,
				'fixed' => self::text($row['price_prefix']) . $price,
				'quantity' => (string) $row['quantity']
			];
		}

		return $out;
	}

	// "name@2" as array('name', 2), or null when there is no such thing.
	public function column($key) {
		if (
			!is_string($key) ||
			!preg_match('/^([a-z_]+)@([0-9]{1,6})$/D', $key, $m) ||
			!$this->fits($m[1], (int) $m[2])
		) {
			return null;
		}

		return [$m[1], (int) $m[2]];
	}

	// Whether this text or group exists. Fields without one have 0.
	public function fits($field, $lang) {
		$f = self::field($field);

		if (!$f) {
			return false;
		}

		if ($f['t'] === 'd') {
			$names = $this->names('language');

			return isset($names[$lang]);
		}

		if ($f['t'] === 's') {
			$names = $this->names('group');

			return isset($names[$lang]);
		}

		return $f['t'] === 'o' ? $lang > 0 : $lang === 0;
	}

	// The numbers above the sheet.
	public function counts($lang) {
		$row = $this->db->query(
			'SELECT COUNT(*) AS n, SUM(price <= 0) AS noprice, SUM(quantity < 0) AS negative, SUM(quantity <= 0 AND status = 1) AS soldout FROM `' .
				DB_PREFIX .
				'product`'
		)->row;

		$groups = $this->names('group');

		return [
			'at' => $this->when(time()),
			'group' => isset($groups[$this->group()]) ? $groups[$this->group()] : '#' . $this->group(),
			'round' => $this->when($this->state('round', '0')),
			'all' => (int) $row['n'],
			'noprice' => (int) $row['noprice'],
			'negative' => (int) $row['negative'],
			'soldout' => (int) $row['soldout'],
			'ended' => $this->count(['special' => 'ended'], $lang),
			'above' => $this->count(['special' => 'above'], $lang)
		];
	}

	// ---- writing one value ----

	// Writes only where the store still holds $old. Returns array('ok'|'changed'|'gone', what is there now).
	public function write($id, $field, $lang, $old, $new) {
		$f = self::field($field);
		$id = (int) $id;
		$lang = (int) $lang;

		if ($f['t'] === 's') {
			return $this->writeSpecial($id, $lang, $old, $new);
		}

		if ($f['t'] === 'c') {
			return $this->writeCategories($id, $old, $new);
		}

		if ($f['t'] === 'o') {
			return $this->writeOption($id, $field, $lang, $old, $new);
		}

		if ($field === 'name' && ($old === self::NOTEXT || $new === self::NOTEXT)) {
			return $this->writeName($id, $lang, $old, $new);
		}

		$column = '`' . $field . '`';

		if ($f['t'] === 'p') {
			$table = '`' . DB_PREFIX . 'product`';
			$at = 'product_id = ' . $id;
			$set = $column . ' = ' . $this->literal($f, $new) . ', date_modified = NOW()';
		} else {
			$table = '`' . DB_PREFIX . 'product_description`';
			$at = 'product_id = ' . $id . ' AND language_id = ' . $lang;
			$set = $column . " = '" . $this->db->escape($new) . "'";
		}

		// The old value stands in the condition of every attempt, so nothing that came in between is written over.
		$same = [$column . ' = ' . $this->literal($f, $old)];

		if ($f['k'] === 'text' || $f['k'] === 'long') {
			$same = [
				'MD5(' . $column . ") = '" . md5($old) . "'",
				'MD5(CONVERT(' . $column . " USING utf8mb4)) = '" . md5($old) . "'"
			];
		} elseif ($f['k'] === 'money' || $f['k'] === 'weight') {
			// A store that keeps prices as floating numbers.
			$same[] =
				'ABS(' .
				$column .
				' - ' .
				$this->literal($f, $old) .
				') < ' .
				($f['k'] === 'money' ? '0.00005' : '0.000000005');
		}

		$done = false;

		foreach ($same as $one) {
			$this->db->query('UPDATE ' . $table . ' SET ' . $set . ' WHERE ' . $at . ' AND ' . $one);

			if ($this->db->countAffected() === 1) {
				$done = true;
				break;
			}
		}

		if (!$done) {
			$now = $this->read([$id], [[$field, $lang]]);
			$key = $field . '@' . ($f['t'] === 'p' ? 0 : $lang);

			if (!isset($now[$id][$key]) || $now[$id][$key] === self::NOTEXT) {
				return ['gone', ''];
			}

			return ['changed', $now[$id][$key]];
		}

		if ($f['t'] === 'd') {
			$this->touch($id);
		}

		return ['ok', $new];
	}

	protected function literal($f, $value) {
		if ($f['k'] === 'money' || $f['k'] === 'weight') {
			return preg_match('/^-?[0-9]+\.[0-9]+$/D', $value) ? $value : '0';
		}

		return $f['k'] === 'text' || $f['k'] === 'long' || $f['k'] === 'date'
			? "'" . $this->db->escape($value) . "'"
			: (string) (int) $value;
	}

	private function touch($id) {
		$this->db->query('UPDATE `' . DB_PREFIX . 'product` SET date_modified = NOW() WHERE product_id = ' . (int) $id);
	}

	// The first text of a product in a language, and taking it away again while nothing else was added to it.
	private function writeName($id, $lang, $old, $new) {
		$table = '`' . DB_PREFIX . 'product_description`';

		if ($old === self::NOTEXT && $new === self::NOTEXT) {
			return ['ok', $new];
		}

		if ($old === self::NOTEXT) {
			$text = "'" . $this->db->escape($new) . "'";
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$table .
					' (product_id, language_id, name, description, tag, meta_title, meta_description, meta_keyword) SELECT product_id, ' .
					$lang .
					', ' .
					$text .
					", '', '', " .
					$text .
					", '', '' FROM `" .
					DB_PREFIX .
					'product` WHERE product_id = ' .
					$id
			);
		} else {
			$this->db->query(
				'DELETE FROM ' .
					$table .
					' WHERE product_id = ' .
					$id .
					' AND language_id = ' .
					$lang .
					" AND MD5(name) = '" .
					md5($old) .
					"' AND MD5(meta_title) = '" .
					md5($old) .
					"' AND description = '' AND tag = '' AND meta_description = '' AND meta_keyword = ''"
			);
		}

		if ($this->db->countAffected() !== 1) {
			$now = $this->read([$id], [['name', $lang]]);

			return isset($now[$id]) ? ['changed', $now[$id]['name@' . $lang]] : ['gone', ''];
		}

		$this->touch($id);

		return ['ok', $new];
	}

	// Whether the store already holds what this change wanted. For changes that were cut off.
	protected function arrived($row) {
		$id = (int) $row['product_id'];
		$key = $row['field'] . '@' . (int) $row['lang'];
		$new = (string) $row['new_text'];

		if ($row['field'] === 'special') {
			$rows = $this->specials([$id], (int) $row['lang']);
			$rows = isset($rows[$id]) ? $rows[$id] : [];
			$keys = array_column($rows, 'key');

			if ($new === '' || $new[0] === '~') {
				return in_array((string) $row['old_text'], $keys, true) ? null : self::none($rows);
			}

			return in_array($new, $keys, true) ? $new : null;
		}

		$now = $this->read([$id], [[$row['field'], (int) $row['lang']]]);

		return isset($now[$id][$key]) && $now[$id][$key] === $new ? $new : null;
	}

	// Categories that were cut off in the middle hold only some of the old and some of the new ones.
	protected function partly($old, $new, $now) {
		$old = $old === '' ? [] : explode(',', $old);
		$new = $new === '' ? [] : explode(',', $new);
		$now = $now === '' ? [] : explode(',', $now);

		return !array_diff($now, $old, $new) && !array_diff(array_intersect($old, $new), $now);
	}

	// One option value. Found by its own number and its product.
	private function writeOption($id, $field, $option, $old, $new) {
		$money = ['k' => 'money'];
		$int = ['k' => 'int'];
		$part = function ($raw) use ($field, $money, $int) {
			return $field === 'option_price'
				? [
					"price_prefix = '" . $this->db->escape(substr($raw, 0, 1)) . "'",
					'price = ' . $this->literal($money, substr($raw, 1))
				]
				: ['quantity = ' . $this->literal($int, $raw)];
		};
		$at = ' WHERE product_option_value_id = ' . $option . ' AND product_id = ' . $id;
		$this->db->query(
			'UPDATE `' .
				DB_PREFIX .
				'product_option_value` SET ' .
				implode(', ', $part($new)) .
				$at .
				' AND ' .
				implode(' AND ', $part($old))
		);

		if ($this->db->countAffected() !== 1) {
			$now = $this->read([$id], [[$field, $option]]);

			return isset($now[$id][$field . '@' . $option])
				? ['changed', $now[$id][$field . '@' . $option]]
				: ['gone', ''];
		}

		$this->touch($id);

		return ['ok', $new];
	}

	// Only the line that was shown is changed. Lines of other groups and other dates stay.
	private function writeSpecial($id, $group, $old, $new) {
		if (!$this->db->query('SELECT product_id FROM `' . DB_PREFIX . 'product` WHERE product_id = ' . $id)->row) {
			return ['gone', ''];
		}

		$money = ['k' => 'money'];
		$rows = $this->specials([$id], $group);
		$rows = isset($rows[$id]) ? $rows[$id] : [];
		$now = $this->special($rows, $old);

		// The line the sheet shows can be another one at midnight. What was seen must still be there as it was.

		if ($now !== $old) {
			return ['changed', $now];
		}

		$table = '`' . DB_PREFIX . 'product_special`';
		$none = $new === '' || $new[0] === '~';

		if ($old === '' || $old[0] === '~') {
			if ($none) {
				return ['ok', $old];
			}

			$p = array_pad(explode('|', $new), 4, '1');
			$this->db->query(
				'INSERT INTO ' .
					$table .
					' SET product_id = ' .
					$id .
					', customer_group_id = ' .
					$group .
					', priority = ' .
					(int) $p[3] .
					', price = ' .
					$this->literal($money, $p[0]) .
					", date_start = '" .
					$this->db->escape($p[1]) .
					"', date_end = '" .
					$this->db->escape($p[2]) .
					"'"
			);
			$new = $p[0] . '|' . $p[1] . '|' . $p[2] . '|' . (int) $p[3];
		} else {
			$o = explode('|', $old);
			$row = null;

			foreach ($rows as $one) {
				$row = $row === null && $one['key'] === $old ? $one : $row;
			}

			$at =
				'product_special_id = ' .
				(int) $row['product_special_id'] .
				' AND product_id = ' .
				$id .
				' AND customer_group_id = ' .
				$group .
				' AND price = ' .
				$this->literal($money, $o[0]) .
				" AND date_start = '" .
				$this->db->escape($o[1]) .
				"' AND date_end = '" .
				$this->db->escape($o[2]) .
				"' AND priority = " .
				(int) $o[3];

			if ($none) {
				$this->db->query('DELETE FROM ' . $table . ' WHERE ' . $at);
			} else {
				$p = array_pad(explode('|', $new), 4, $o[3]);
				$new = $p[0] . '|' . $p[1] . '|' . $p[2] . '|' . (int) $p[3];
				$this->db->query(
					'UPDATE ' .
						$table .
						' SET price = ' .
						$this->literal($money, $p[0]) .
						", date_start = '" .
						$this->db->escape($p[1]) .
						"', date_end = '" .
						$this->db->escape($p[2]) .
						"', priority = " .
						(int) $p[3] .
						' WHERE ' .
						$at
				);
			}

			if ($new !== $old && $this->db->countAffected() < 1) {
				$rows = $this->specials([$id], $group);

				return ['changed', $this->special(isset($rows[$id]) ? $rows[$id] : [])];
			}

			if ($none) {
				$rows = $this->specials([$id], $group);
				$new = self::none(isset($rows[$id]) ? $rows[$id] : []);
			}
		}

		$this->touch($id);

		return ['ok', $new];
	}

	// Adds and takes away only what differs.
	private function writeCategories($id, $old, $new) {
		$now = $this->read([$id], [['categories', 0]]);

		if (!isset($now[$id])) {
			return ['gone', ''];
		}

		if ($now[$id]['categories@0'] !== $old) {
			return ['changed', $now[$id]['categories@0']];
		}

		$was = $old === '' ? [] : array_map('intval', explode(',', $old));
		$will = $new === '' ? [] : array_map('intval', explode(',', $new));

		foreach (array_diff($will, $was) as $category) {
			$this->db->query(
				'REPLACE INTO `' .
					DB_PREFIX .
					'product_to_category` SET product_id = ' .
					$id .
					', category_id = ' .
					(int) $category
			);
		}

		foreach (array_diff($was, $will) as $category) {
			$this->db->query(
				'DELETE FROM `' .
					DB_PREFIX .
					'product_to_category` WHERE product_id = ' .
					$id .
					' AND category_id = ' .
					(int) $category
			);
		}

		$this->touch($id);

		return ['ok', $new];
	}
}
