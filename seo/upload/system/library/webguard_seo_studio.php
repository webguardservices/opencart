<?php
/**
 * SEO Studio: what every page of the store lacks for search engines, kept as one list, and what changed since the last look.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Seo_Studio {
	const VERSION = '1.1.0';
	const CODE = 'module_webguard_seo_studio';
	const ROUTE = 'extension/module/webguard_seo_studio';
	const PORTION = 200;

	private $registry;
	private $parts = [];

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public function table($name) {
		return '`' . DB_PREFIX . 'webguard_seo_' . $name . '`';
	}

	public function setting($key, $default = '') {
		$value = $this->config->get(self::CODE . '_' . $key);

		return $value === null ? $default : $value;
	}

	public function base() {
		return defined('HTTPS_CATALOG') ? HTTPS_CATALOG : HTTPS_SERVER;
	}

	public function texts() {
		return $this->part('Texts');
	}

	public function addresses() {
		return $this->part('Addresses');
	}

	public function map() {
		return $this->part('Map');
	}

	private function part($name) {
		if (!isset($this->parts[$name])) {
			$class = 'Webguard_Seo_Studio_' . $name;
			$this->parts[$name] = new $class($this->registry, $this);
		}

		return $this->parts[$name];
	}

	// Runs something that must never disturb a page: no message, no exception.
	public static function quiet($do) {
		set_error_handler(function () {
			return true;
		});

		try {
			$out = $do();
		} catch (\Throwable $problem) {
			$out = false;
		}

		restore_error_handler();

		return $out;
	}

	// Each check: where it belongs, how much it matters, how it is kept, and the bit of those kept with the page.
	// 1 is not reachable or shut out, 2 is missing or not right, 3 is worth a look, 0 is only a filter and no finding.
	// 4 could be something and needs review. It is in no sum and no state.
	public static function all() {
		return [
			't_none' => ['text', 2, 'flag', 1],
			't_same' => ['text', 2, 'flag', 4],
			'n_none' => ['text', 2, 'flag', 16384],
			'd_none' => ['text', 2, 'flag', 2],
			'p_none' => ['text', 2, 'flag', 8192],
			'd_same' => ['text', 3, 'flag', 8],
			't_long' => ['text', 4, 'flag', 128],
			'd_long' => ['text', 4, 'flag', 512],
			'c_thin' => ['text', 3, 'flag', 64],
			'h_many' => ['text', 3, 'flag', 2048],
			'a_alt' => ['text', 3, 'flag', 4096],
			't_short' => ['text', 0, 'flag', 256],
			'd_short' => ['text', 0, 'flag', 1024],
			'x_same' => ['address', 1, 'item', 0],
			'x_moved' => ['address', 2, 'item', 0],
			'x_none' => ['address', 2, 'item', 0],
			'x_bad' => ['address', 2, 'item', 0],
			'r_dead' => ['address', 3, 'item', 0],
			'x_gone' => ['address', 3, 'item', 0],
			'x_odd' => ['address', 0, 'item', 0],
			's_blocked' => ['store', 1, 'live', 0],
			's_friendly' => ['store', 2, 'item', 0],
			's_sitemap' => ['store', 3, 'live', 0],
			'l_status' => ['page', 1, 'live', 0],
			'l_robots' => ['page', 1, 'live', 0],
			'l_elsewhere' => ['page', 2, 'live', 0],
			'l_title' => ['page', 2, 'live', 0],
			'l_desc' => ['page', 2, 'live', 0],
			'l_product' => ['page', 2, 'live', 0],
			'l_broken' => ['page', 2, 'live', 0],
			'l_twice' => ['page', 2, 'live', 0],
			'l_viewport' => ['page', 2, 'live', 0],
			'l_size' => ['page', 2, 'live', 0],
			'l_mixed' => ['page', 3, 'live', 0],
			'l_main' => ['page', 3, 'live', 0],
			'l_h1' => ['page', 0, 'live', 0],
			'l_other' => ['page', 3, 'live', 0],
			'l_share' => ['page', 3, 'live', 0],
			'l_data' => ['page', 3, 'live', 0],
			'l_alt' => ['page', 3, 'live', 0],
			'l_lang' => ['page', 3, 'live', 0],
			'f_price' => ['feed', 1, 'flag', 1 << 20],
			'f_image' => ['feed', 1, 'flag', 1 << 21],
			'f_text' => ['feed', 1, 'flag', 1 << 26],
			'f_code' => ['feed', 2, 'flag', 1 << 22],
			'f_same' => ['feed', 2, 'flag', 1 << 23],
			'f_gtin' => ['feed', 3, 'flag', 1 << 24],
			'f_brand' => ['feed', 2, 'flag', 1 << 25],
			'f_mpn' => ['feed', 2, 'flag', 1 << 28],
			'f_name' => ['feed', 3, 'flag', 1 << 27],
			'f_caps' => ['feed', 3, 'flag', 1 << 29],
			'f_weight' => ['feed', 3, 'flag', 1 << 30]
		];
	}

	public static function flags() {
		$out = [];

		foreach (self::all() as $code => $check) {
			if ($check[2] === 'flag') {
				$out[$code] = $check[3];
			}
		}

		return $out;
	}

	public static function types() {
		return ['product', 'category', 'information', 'manufacturer'];
	}

	// What a number of a check counts, for the words on a button.
	public static function noun($code) {
		$own = ['p_none' => 'product', 'x_none' => 'page', 'x_same' => 'page', 'r_dead' => 'redirect'];
		$all = self::all();
		$area = ['feed' => 'product', 'address' => 'address', 'store' => 'store'];

		return isset($own[$code]) ? $own[$code] : (isset($area[$all[$code][0]]) ? $area[$all[$code][0]] : 'page');
	}

	// What a look goes through, in order.
	private static function stages() {
		return array_merge(self::types(), ['compare', 'address', 'close']);
	}

	// Text of the store as a person reads it, whatever it was saved in.
	public static function text($value) {
		return html_entity_decode(self::utf8((string) $value), ENT_QUOTES, 'UTF-8');
	}

	public static function utf8($value) {
		return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
	}

	public static function plain($html) {
		$html = preg_replace('~<(script|style)\b.*?</\1>~is', ' ', self::utf8((string) $html));

		return trim(
			(string) preg_replace(
				'/\s+/u',
				' ',
				html_entity_decode(
					strip_tags((string) preg_replace('/<[^>]+>/', ' $0', (string) $html)),
					ENT_QUOTES,
					'UTF-8'
				)
			)
		);
	}

	public static function mark($text) {
		return $text === '' ? '' : md5(mb_strtolower($text, 'UTF-8'));
	}

	// Whether the digits of a product code fit together.
	public static function gtin($code) {
		$code = preg_replace('/[\s-]/', '', (string) $code);

		if (!preg_match('/^(\d{8}|\d{12,14})$/D', $code) || (int) $code === 0) {
			return false;
		}

		// Numbers a store or a coupon maker gives itself are not codes of a product.
		if (
			strlen($code) === 8
				? $code[0] === '0' || $code[0] === '2'
				: preg_match('/^(0[245]|2|98[0-4]|99)/', substr(str_pad($code, 14, '0', STR_PAD_LEFT), 1))
		) {
			return false;
		}

		$sum = 0;

		foreach (str_split(strrev(substr($code, 0, -1))) as $i => $digit) {
			$sum += (int) $digit * ($i % 2 ? 1 : 3);
		}

		return (10 - ($sum % 10)) % 10 === (int) substr($code, -1);
	}

	// What a page lacks, from its own words only. Doubles are found afterwards.
	public static function look($type, $row) {
		$f = self::flags();
		$out = trim($row['name']) === '' ? $f['n_none'] : 0;

		if ($type !== 'manufacturer') {
			$t = mb_strlen($row['title'], 'UTF-8');
			$d = mb_strlen($row['description'], 'UTF-8');
			$out |=
				$t === 0
					? $f['t_none']
					: (Webguard_Seo_Studio_Width::of($row['title'], 20) > Webguard_Seo_Studio_Width::TITLE
						? $f['t_long']
						: ($t < 15
							? $f['t_short']
							: 0));
			$out |=
				$d === 0
					? $f['d_none']
					: (Webguard_Seo_Studio_Width::of($row['description'], 14) > Webguard_Seo_Studio_Width::DESCRIPTION
						? $f['d_long']
						: ($d < 50
							? $f['d_short']
							: 0));
			// A category shows its products. Other pages have only their text.
			$out |= $type !== 'category' && mb_strlen(self::plain($row['body']), 'UTF-8') < 50 ? $f['c_thin'] : 0;
			$out |= preg_match('/<h1\b/i', $row['body']) ? $f['h_many'] : 0;
			$out |= preg_match('/<img\b(?![^>]*\balt\s*=\s*["\'][^"\']*\S[^"\']*["\'])[^>]*>/i', $row['body'])
				? $f['a_alt']
				: 0;
		}

		if ($type === 'product' && $row['image'] === '') {
			$out |= $f['p_none'];
		}

		return $out;
	}

	// What a product feed would lack. Counted once, in the main language.
	public static function feed($row) {
		$f = self::flags();
		$codes = array_filter([$row['ean'], $row['upc'], $row['jan'], $row['isbn']], function ($code) {
			return trim((string) $code) !== '';
		});
		$name = trim($row['name']);
		$out = (float) $row['price'] <= 0 ? $f['f_price'] : 0;
		$out |= $row['image'] === '' ? $f['f_image'] : 0;
		$out |= !$codes ? (trim((string) $row['mpn']) === '' ? $f['f_mpn'] : $f['f_gtin']) : 0;

		foreach ($codes as $code) {
			$isbn = preg_replace('/[\s-]/', '', $code);
			$out |= !self::gtin($code) && !preg_match('/^\d{9}[\dX]$/Di', $isbn) ? $f['f_code'] : 0;
		}

		$out |= !(int) $row['manufacturer_id'] ? $f['f_brand'] : 0;
		$out |= self::plain($row['body']) === '' ? $f['f_text'] : 0;
		$out |= mb_strlen($name, 'UTF-8') > 150 ? $f['f_name'] : 0;
		$out |=
			mb_strlen($name, 'UTF-8') > 8 &&
			mb_strtoupper($name, 'UTF-8') === $name &&
			mb_strtolower($name, 'UTF-8') !== $name
				? $f['f_caps']
				: 0;
		$out |= (float) $row['weight'] <= 0 && (int) $row['shipping'] ? $f['f_weight'] : 0;

		return $out;
	}

	// The main language of the store, not the one of the admin.
	public function main() {
		static $id = null;

		if ($id === null) {
			$row = $this->db->query(
				'SELECT l.language_id FROM `' .
					DB_PREFIX .
					'language` l JOIN `' .
					DB_PREFIX .
					"setting` s ON (s.store_id = 0 AND s.`key` = 'config_language' AND s.value = l.code) WHERE l.status = 1"
			)->row;
			$id = $row ? (int) $row['language_id'] : (int) $this->config->get('config_language_id');
		}

		return $id;
	}

	public function languages() {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT language_id, name, code FROM `' .
					DB_PREFIX .
					'language` WHERE status = 1 ORDER BY sort_order, name'
			)->rows
			as $row
		) {
			$out[(int) $row['language_id']] = ['name' => self::text($row['name']), 'code' => (string) $row['code']];
		}

		return $out;
	}

	public function stores() {
		$out = [0 => self::text($this->config->get('config_name'))];

		foreach (
			$this->db->query('SELECT store_id, name FROM `' . DB_PREFIX . 'store` ORDER BY store_id LIMIT 100')->rows
			as $row
		) {
			$out[(int) $row['store_id']] = self::text($row['name']);
		}

		return $out;
	}

	private function source($type) {
		$p = DB_PREFIX;
		$main = $this->main();

		if ($type === 'manufacturer') {
			return "SELECT t.manufacturer_id AS id, l.language_id AS lang, t.name AS name, t.name AS other, '' AS title, '' AS description, '' AS body, t.image AS image, 0 AS off, 0 AS views FROM `{$p}manufacturer` t JOIN `{$p}language` l ON (l.status = 1)";
		}

		$name = $type === 'information' ? 'title' : 'name';
		$image = $type === 'information' ? "''" : 't.image';
		$more =
			$type === 'product'
				? 't.viewed AS views, t.price, t.ean, t.upc, t.jan, t.isbn, t.mpn, t.manufacturer_id, t.weight, t.shipping'
				: '0 AS views';

		return "SELECT t.{$type}_id AS id, l.language_id AS lang, d.{$name} AS name, m.{$name} AS other, d.meta_title AS title, d.meta_description AS description, d.description AS body, {$image} AS image, (t.status = 0) AS off, {$more} FROM `{$p}{$type}` t JOIN `{$p}language` l ON (l.status = 1) LEFT JOIN `{$p}{$type}_description` d ON (d.{$type}_id = t.{$type}_id AND d.language_id = l.language_id) LEFT JOIN `{$p}{$type}_description` m ON (m.{$type}_id = t.{$type}_id AND m.language_id = {$main})";
	}

	// A page as it is now, read from a row of the store.
	private function page($type, $row) {
		$page = [
			'name' => trim(self::text($row['name'])),
			'title' => trim(self::text($row['title'])),
			'description' => trim(self::text($row['description'])),
			'body' => self::text($row['body']),
			'image' => (string) $row['image']
		];
		$page['flags'] = self::look($type, $page);

		if ($type === 'product' && (int) $row['lang'] === $this->main()) {
			$page['flags'] |= self::feed($page + $row);
		}

		return $page;
	}

	private function keywords($type, $ids) {
		$names = [];
		$out = [];

		foreach ($ids as $id) {
			$names[] = "'" . $type . '_id=' . (int) $id . "'";
		}

		foreach (
			$names
				? $this->db->query(
					'SELECT query, language_id, keyword FROM `' .
						DB_PREFIX .
						'seo_url` WHERE store_id = 0 AND query IN (' .
						implode(',', $names) .
						') ORDER BY seo_url_id DESC'
				)->rows
				: []
			as $row
		) {
			$out[$row['query'] . '/' . $row['language_id']] = self::text($row['keyword']);
		}

		return $out;
	}

	private function cut($text, $n) {
		return "'" . $this->db->escape(mb_substr($text, 0, $n, 'UTF-8')) . "'";
	}

	// One portion of one kind of page. Returns the last id, or 0 when there is nothing more.
	private function portion($type, $after) {
		$ids = $this->db->query(
			'SELECT ' .
				$type .
				'_id AS id FROM `' .
				DB_PREFIX .
				$type .
				'` WHERE ' .
				$type .
				'_id > ' .
				(int) $after .
				' ORDER BY ' .
				$type .
				'_id LIMIT ' .
				self::PORTION
		)->rows;

		if (!$ids) {
			return 0;
		}

		$last = (int) $ids[count($ids) - 1]['id'];
		$keywords = $this->keywords($type, array_column($ids, 'id'));
		$values = [];

		foreach (
			$this->db->query(
				$this->source($type) .
					' WHERE t.' .
					$type .
					'_id > ' .
					(int) $after .
					' AND t.' .
					$type .
					'_id <= ' .
					$last
			)->rows
			as $row
		) {
			$key = $type . '_id=' . $row['id'] . '/' . $row['lang'];
			$page = $this->page($type, $row);
			$values[] =
				"('" .
				$type .
				"', " .
				(int) $row['id'] .
				', ' .
				(int) $row['lang'] .
				', ' .
				$this->cut($page['name'] !== '' ? $page['name'] : self::text($row['other']), 255) .
				', ' .
				$this->cut($page['title'], 255) .
				', ' .
				$this->cut($page['description'], 255) .
				', ' .
				$this->cut(isset($keywords[$key]) ? $keywords[$key] : '', 255) .
				", '" .
				self::mark($page['title']) .
				"', '" .
				self::mark($page['description']) .
				"', " .
				$page['flags'] .
				', 0, ' .
				(int) $row['off'] .
				', 0, ' .
				(int) $row['views'] .
				', ' .
				Webguard_Seo_Studio_Width::of($page['title'], 20) .
				', ' .
				Webguard_Seo_Studio_Width::of($page['description'], 14) .
				')';
		}

		foreach (array_chunk($values, 100) as $some) {
			$this->db->query(
				'REPLACE INTO ' .
					$this->table('new') .
					' (type, id, lang, name, title, description, keyword, tm, dm, flags, was, off, gone, views, tw, dw) VALUES ' .
					implode(',', $some)
			);
		}

		return $last;
	}

	// ---- a whole look, in steps ----

	public function begin() {
		foreach (['new' => 'page', 'inew' => 'item'] as $name => $like) {
			$this->db->query('DROP TABLE IF EXISTS ' . $this->table($name));
			$this->db->query('CREATE TABLE ' . $this->table($name) . ' LIKE ' . $this->table($like));
		}

		$run = bin2hex(random_bytes(16));
		$this->remember('run', $run);
		$this->remember('trouble', '[]');
		$types = self::types();
		$this->remember('at', json_encode(['type' => $types[0], 'after' => 0, 'time' => time()]));

		return ['type' => $types[0], 'after' => 0, 'run' => $run, 'seen' => 0, 'share' => 0];
	}

	// Goes on with a look. What could not be read keeps what was known, and is named.
	public function step($run, $type, $after) {
		$stages = self::stages();
		$at = array_search($type, $stages, true);

		if ($at === false || $run === '' || $this->state('run') !== $run) {
			return ['stale' => true];
		}

		$last = 0;

		try {
			if (in_array($type, self::types(), true)) {
				$last = $this->portion($type, $after);
			} elseif ($type === 'compare') {
				$this->compare();
			} elseif ($type === 'address') {
				$this->addressItems();
			} else {
				$this->close();

				return ['done' => true];
			}
		} catch (\Throwable $problem) {
			// Another person began anew and took the tables away.
			if ($this->state('run') !== $run) {
				return ['stale' => true];
			}

			if (!in_array($type, self::types(), true)) {
				throw $problem;
			}

			$this->trouble($type);
			$this->db->query(
				'REPLACE INTO ' .
					$this->table('new') .
					' SELECT * FROM ' .
					$this->table('page') .
					" WHERE type = '" .
					$type .
					"' AND gone = 0"
			);
		}

		$next = $last ? [$type, $last] : [$stages[$at + 1], 0];
		$this->remember('at', json_encode(['type' => $next[0], 'after' => $next[1], 'time' => time()]));
		$seen = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('new'))->row['n'];

		return [
			'type' => $next[0],
			'after' => $next[1],
			'run' => $run,
			'seen' => $seen,
			'share' => $this->share($next[0], $seen)
		];
	}

	private function share($type, $seen) {
		if ($type === 'close') {
			return 98;
		}

		if (!in_array($type, self::types(), true)) {
			return 90;
		}

		$all = 0;

		foreach (self::types() as $one) {
			try {
				$all += (int) $this->db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . $one . '`')->row['n'];
			} catch (\Throwable $problem) {
				continue;
			}
		}

		return (int) min(89, floor(($seen / max(1, $all * max(1, count($this->languages())))) * 90));
	}

	private function trouble($name) {
		$list = json_decode($this->state('trouble'), true);
		$list = is_array($list) ? $list : [];
		$list[] = $name;
		$this->remember('trouble', json_encode(array_values(array_unique($list))));
	}

	// Doubles, and how each page stood at the last look.
	private function compare() {
		$f = self::flags();
		$new = $this->table('new');
		$first = $this->state('looked') === '' || $this->state('again') !== '';

		foreach (['tm' => 't_same', 'dm' => 'd_same'] as $mark => $flag) {
			$this->db->query(
				'UPDATE ' .
					$new .
					' n JOIN (SELECT lang, ' .
					$mark .
					' FROM ' .
					$new .
					' WHERE ' .
					$mark .
					" <> '' AND off = 0 GROUP BY lang, " .
					$mark .
					' HAVING COUNT(*) > 1) s ON (s.lang = n.lang AND s.' .
					$mark .
					' = n.' .
					$mark .
					') SET n.flags = n.flags | ' .
					$f[$flag]
			);
		}

		// The same product code on two products. Codes are few letters, so the store's own column is compared.
		try {
			$this->db->query(
				'UPDATE ' .
					$new .
					' n JOIN (SELECT p.product_id FROM `' .
					DB_PREFIX .
					'product` p JOIN (SELECT ean FROM `' .
					DB_PREFIX .
					"product` WHERE ean <> '' AND status = 1 GROUP BY ean HAVING COUNT(*) > 1) s ON (s.ean = p.ean)) t ON (t.product_id = n.id) SET n.flags = n.flags | " .
					$f['f_same'] .
					" WHERE n.type = 'product' AND n.lang = " .
					$this->main()
			);
		} catch (\Throwable $problem) {
			$this->trouble('f_same');
		}

		if ($first) {
			$this->db->query('UPDATE ' . $new . ' SET was = flags');

			return;
		}

		$this->db->query(
			'UPDATE ' .
				$new .
				' n JOIN ' .
				$this->table('page') .
				' o ON (o.type = n.type AND o.id = n.id AND o.lang = n.lang AND o.gone = 0) SET n.was = o.flags'
		);
		$this->db->query(
			'INSERT IGNORE INTO ' .
				$new .
				" (type, id, lang, name, title, description, keyword, tm, dm, flags, was, off, gone, views, tw, dw) SELECT o.type, o.id, o.lang, o.name, '', '', '', '', '', 0, o.flags, o.off, 1, 0, 0, 0 FROM " .
				$this->table('page') .
				' o LEFT JOIN ' .
				$new .
				' n ON (n.type = o.type AND n.id = o.id AND n.lang = o.lang) WHERE n.id IS NULL AND o.gone = 0 AND o.flags > 0 LIMIT 50000'
		);
	}

	public static function keys() {
		return [
			'product' => 'product_id',
			'category' => 'category_id',
			'information' => 'information_id',
			'manufacturer' => 'manufacturer_id'
		];
	}

	private static function kindOf($column) {
		$sql = '(CASE';

		foreach (self::keys() as $type => $key) {
			$sql .= ' WHEN ' . $column . " LIKE '" . str_replace('_', '\\_', $key) . "=%' THEN '" . $type . "'";
		}

		return $sql . " ELSE 'other' END)";
	}

	private static function idOf($column) {
		return '(CASE WHEN ' .
			$column .
			" LIKE '%\\_id=%' THEN CAST(SUBSTRING_INDEX(" .
			$column .
			", '=', -1) AS UNSIGNED) ELSE 0 END)";
	}

	// A column of ours written the way OpenCart's address table is, so that its index is used and no two ways of writing are mixed.
	private function alike($column) {
		static $way = null;

		if ($way === null) {
			$row = $this->db->query('SHOW FULL COLUMNS FROM `' . DB_PREFIX . "seo_url` LIKE 'query'")->row;
			$way =
				$row &&
				isset($row['Collation']) &&
				preg_match('/^([a-z0-9]+)_[a-z0-9_]+$/D', (string) $row['Collation'], $m)
					? $m
					: [];
		}

		return $way ? 'CONVERT(' . $column . ' USING ' . $way[1] . ') COLLATE ' . $way[0] : $column;
	}

	// The queries behind the address checks. Each gives mark, type, id, lang, store, ref, note.
	private function addressSql($code) {
		$p = DB_PREFIX;
		$all = [];
		$row =
			"SELECT MD5(CONCAT(su.seo_url_id, '/', su.keyword)) AS mark, " .
			self::kindOf('su.query') .
			' AS type, ' .
			self::idOf('su.query') .
			" AS id, su.language_id AS lang, su.store_id AS store, su.query AS ref, su.keyword AS note FROM `{$p}seo_url` su";

		if ($code === 'x_none') {
			// A page needs an address for every store it is in and every language the store speaks.
			foreach (self::keys() as $type => $key) {
				$all[] = "SELECT MD5(CONCAT('{$key}=', e.{$key}, '/', es.store_id, '/', l.language_id)) AS mark, '{$type}' AS type, e.{$key} AS id, l.language_id AS lang, es.store_id AS store, CONCAT('{$key}=', e.{$key}) AS ref, '' AS note FROM `{$p}{$type}` e JOIN `{$p}{$type}_to_store` es ON (es.{$key} = e.{$key}) JOIN `{$p}language` l ON (l.status = 1) LEFT JOIN `{$p}seo_url` su ON (su.query = CONCAT('{$key}=', e.{$key}) AND su.store_id = es.store_id AND su.language_id = l.language_id AND su.keyword <> '') WHERE su.seo_url_id IS NULL";
			}
		} elseif ($code === 'x_same') {
			// OpenCart finds a page by the words of its address and the store alone. The same words for one page in two languages are no collision.
			$all[] =
				$row .
				" JOIN (SELECT keyword, store_id FROM `{$p}seo_url` WHERE keyword <> '' GROUP BY keyword, store_id HAVING COUNT(DISTINCT `query`) > 1) twice ON (twice.keyword = su.keyword AND twice.store_id = su.store_id)";
		} elseif ($code === 'x_bad' || $code === 'x_odd') {
			// Signs that end an address or split it. The others work and are only unusual.
			$bad = ["su.keyword LIKE '%\\%%'", "su.keyword LIKE '%..%'"];
			$odd = [
				'CAST(su.keyword AS BINARY) <> CAST(LOWER(su.keyword) AS BINARY)',
				"su.keyword LIKE '%\\_%'",
				"su.keyword LIKE '%''%'",
				"su.keyword LIKE '%+%'"
			];

			foreach ([' ', '?', '#', '&', '/', '"', '<', '>'] as $sign) {
				$bad[] = "su.keyword LIKE '%" . $sign . "%'";
			}

			$all[] =
				$row .
				" WHERE su.keyword <> '' AND " .
				($code === 'x_odd' ? 'NOT ' : '') .
				'(' .
				implode(' OR ', $bad) .
				')' .
				($code === 'x_odd' ? ' AND (' . implode(' OR ', $odd) . ')' : '');
		} elseif ($code === 'x_gone') {
			foreach (self::keys() as $type => $key) {
				$all[] =
					$row .
					" LEFT JOIN `{$p}{$type}` e ON (e.{$key} = CAST(SUBSTRING(su.query, " .
					(strlen($key) + 2) .
					") AS UNSIGNED)) WHERE su.query LIKE '" .
					str_replace('_', '\\_', $key) .
					"=%' AND e.{$key} IS NULL";
			}
		} elseif ($code === 'x_moved') {
			// Changed somewhere else since the last look, and nothing leads from the old address to the page.
			$free =
				"NOT EXISTS (SELECT 1 FROM `{$p}seo_url` o WHERE o.keyword = %3\$s AND o.store_id = %2\$s) AND NOT EXISTS (SELECT 1 FROM " .
				$this->table('redirect') .
				" r WHERE r.path = %1\$s AND r.store = %2\$s)";
			$all[] =
				"SELECT MD5(CONCAT(a.store, '/', a.keyword)) AS mark, " .
				self::kindOf('a.query') .
				' AS type, ' .
				self::idOf('a.query') .
				' AS id, a.lang AS lang, a.store AS store, a.query AS ref, a.keyword AS note FROM ' .
				$this->table('addr') .
				" a JOIN `{$p}seo_url` su ON (su.query = " .
				$this->alike('a.query') .
				" AND su.store_id = a.store AND su.language_id = a.lang AND su.keyword <> '' AND su.keyword <> " .
				$this->alike('a.keyword') .
				') WHERE ' .
				self::kindOf('a.query') .
				" <> 'other' AND " .
				sprintf($free, 'a.keyword', 'a.store', $this->alike('a.keyword'));
			$all[] =
				'SELECT i.mark, i.type, i.id, i.lang, i.store, i.ref, i.note FROM ' .
				$this->table('item') .
				" i JOIN `{$p}seo_url` su ON (su.query = " .
				$this->alike('i.ref') .
				" AND su.store_id = i.store AND su.language_id = i.lang AND su.keyword <> '') WHERE i.code = 'x_moved' AND i.state <> 'gone' AND " .
				sprintf($free, 'i.note', 'i.store', $this->alike('i.note'));
		} elseif ($code === 'r_dead') {
			foreach (self::keys() as $type => $key) {
				$on = $type === 'manufacturer' ? '' : ' AND e.status = 1';
				$all[] =
					"SELECT MD5(CONCAT('r', r.redirect_id)) AS mark, '{$type}' AS type, CAST(SUBSTRING(r.query, " .
					(strlen($key) + 2) .
					') AS UNSIGNED) AS id, r.lang AS lang, r.store AS store, r.query AS ref, r.path AS note FROM ' .
					$this->table('redirect') .
					" r LEFT JOIN `{$p}{$type}` e ON (e.{$key} = CAST(SUBSTRING(r.query, " .
					(strlen($key) + 2) .
					") AS UNSIGNED){$on}) WHERE r.query LIKE '" .
					str_replace('_', '\\_', $key) .
					"=%' AND e.{$key} IS NULL";
			}
		} elseif ($code === 's_friendly') {
			// A store without its own setting follows the first one.
			$off = [];
			$values = [];

			foreach (
				$this->db->query("SELECT store_id, value FROM `{$p}setting` WHERE `key` = 'config_seo_url'")->rows
				as $one
			) {
				$values[(int) $one['store_id']] = $one['value'];
			}

			foreach ($this->stores() as $store => $name) {
				$value = isset($values[$store]) ? $values[$store] : (isset($values[0]) ? $values[0] : '0');

				if (!(int) $value) {
					$off[] =
						"SELECT MD5('s" .
						(int) $store .
						"') AS mark, 'store' AS type, " .
						(int) $store .
						' AS id, 0 AS lang, ' .
						(int) $store .
						" AS store, '' AS ref, '' AS note";
				}
			}

			$all = $off;
		}

		return $all ? implode(' UNION ALL ', $all) : '';
	}

	// Names and whether a page is switched off come from the pages just read.
	private function addressInsert($code, $into, $pages, $where = '') {
		$sql = $this->addressSql($code);

		if ($sql !== '') {
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$into .
					" (code, mark, type, id, lang, store, ref, name, note, off, state, since) SELECT '" .
					$code .
					"', f.mark, f.type, f.id, f.lang, f.store, LEFT(f.ref, 255), COALESCE(p.name, ''), LEFT(f.note, 255), " .
					($code === 'r_dead' ? '0' : 'COALESCE(p.off, 0)') .
					", 'new', '" .
					date('Y-m-d H:i:s') .
					"' FROM (" .
					$sql .
					') f LEFT JOIN ' .
					$pages .
					' p ON (p.type = f.type AND p.id = f.id AND p.lang = ' .
					$this->main() .
					' AND p.gone = 0)' .
					$where .
					' LIMIT 400000'
			);
		}
	}

	public static function itemCodes() {
		$out = [];

		foreach (self::all() as $code => $check) {
			if ($check[2] === 'item') {
				$out[] = $code;
			}
		}

		return $out;
	}

	private function addressItems() {
		$inew = $this->table('inew');
		$item = $this->table('item');
		$first = $this->state('looked') === '' || $this->state('again') !== '';

		foreach (self::itemCodes() as $code) {
			try {
				$this->addressInsert($code, $inew, $this->table('new'));
			} catch (\Throwable $problem) {
				$this->trouble($code);
				$this->db->query('DELETE FROM ' . $inew . " WHERE code = '" . $code . "'");
				$this->db->query(
					'INSERT IGNORE INTO ' .
						$inew .
						' SELECT * FROM ' .
						$item .
						" WHERE code = '" .
						$code .
						"' AND state <> 'gone'"
				);
			}
		}

		$this->db->query(
			'UPDATE ' .
				$inew .
				' n JOIN ' .
				$item .
				" o ON (o.code = n.code AND o.mark = n.mark AND o.state <> 'gone') SET n.state = 'same', n.since = o.since"
		);

		if ($first) {
			$this->db->query('UPDATE ' . $inew . " SET state = 'same'");
		}

		// What is not there any more. A page that went away is told apart from one put right.
		if (!$first) {
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$inew .
					" (code, mark, type, id, lang, store, ref, name, note, off, state, since) SELECT o.code, o.mark, o.type, o.id, o.lang, o.store, o.ref, o.name, o.note, o.off, 'gone', o.since FROM " .
					$item .
					' o LEFT JOIN ' .
					$inew .
					" n ON (n.code = o.code AND n.mark = o.mark) WHERE n.code IS NULL AND o.state <> 'gone' AND o.code IN ('" .
					implode("','", self::itemCodes()) .
					"') LIMIT 50000"
			);
		}

		// What the browser read stays, as long as its page is there.
		$this->db->query(
			'INSERT IGNORE INTO ' .
				$inew .
				' SELECT o.* FROM ' .
				$item .
				" o WHERE o.code NOT IN ('" .
				implode("','", self::itemCodes()) .
				"') AND (o.type IN ('store', 'home') OR EXISTS (SELECT 1 FROM " .
				$this->table('new') .
				' p WHERE p.type = o.type AND p.id = o.id AND p.gone = 0))'
		);
	}

	// The new look takes the place of the old one only when it is whole.
	private function close() {
		$names = [];

		foreach (['page' => 'new', 'item' => 'inew'] as $now => $next) {
			$this->db->query('DROP TABLE IF EXISTS ' . $this->table('o' . $now));
			$names[] =
				$this->table($now) .
				' TO ' .
				$this->table('o' . $now) .
				', ' .
				$this->table($next) .
				' TO ' .
				$this->table($now);
		}

		$this->db->query('RENAME TABLE ' . implode(', ', $names));
		$this->db->query('DROP TABLE ' . $this->table('opage'));
		$this->db->query('DROP TABLE ' . $this->table('oitem'));

		// How the addresses stand now, to see at the next look which were changed elsewhere.
		$this->db->query('DELETE FROM ' . $this->table('addr'));
		$this->db->query(
			'INSERT INTO ' .
				$this->table('addr') .
				' (store, lang, query, keyword) SELECT store_id, language_id, LEFT(query, 100), LEFT(keyword, 190) FROM `' .
				DB_PREFIX .
				"seo_url` WHERE keyword <> '' LIMIT 500000"
		);
		$this->remember('missed', $this->state('trouble'));
		$this->remember('looked', date('Y-m-d H:i:s'));
		$this->db->query('DELETE FROM ' . $this->table('state') . " WHERE name IN ('run', 'at', 'trouble', 'again')");
		$all = $this->counts(self::types());
		$sum = [0, 0, 0];

		$checks = self::all();

		foreach ($all['codes'] as $code => $c) {
			if ($checks[$code][0] === 'feed' || !$checks[$code][1] || $checks[$code][1] > 3) {
				continue;
			}

			$sum[0] += $c['n'];
			$sum[1] += $c['fresh'];
			$sum[2] += $c['gone'];
		}

		$this->db->query(
			'INSERT INTO ' .
				$this->table('run') .
				" SET finished = '" .
				date('Y-m-d H:i:s') .
				"', pages = " .
				(int) $all['pages'] .
				', found = ' .
				$sum[0] .
				', fresh = ' .
				$sum[1] .
				', gone = ' .
				$sum[2]
		);
		$this->db->query(
			'DELETE FROM ' .
				$this->table('run') .
				' WHERE run_id <= (SELECT m FROM (SELECT MAX(run_id) - 60 AS m FROM ' .
				$this->table('run') .
				') x)'
		);
	}

	public function state($name) {
		$row = $this->db->query(
			'SELECT value FROM ' . $this->table('state') . " WHERE name = '" . $this->db->escape($name) . "'"
		)->row;

		return $row ? (string) $row['value'] : '';
	}

	public function remember($name, $value) {
		$this->db->query(
			'REPLACE INTO ' .
				$this->table('state') .
				" SET name = '" .
				$this->db->escape($name) .
				"', value = '" .
				$this->db->escape((string) $value) .
				"'"
		);
	}

	// ---- what the look found ----

	private static function in($types) {
		return "'" .
			implode("','", array_intersect(array_merge(self::types(), ['other', 'store', 'home']), $types)) .
			"'";
	}

	private function still() {
		return "(h.until IS NULL OR h.until >= '" . date('Y-m-d') . "')";
	}

	// How many of each, for the kinds of page a person may see.
	public function counts($types) {
		$flags = self::flags();
		$parts = ['off', 'gone', 'COUNT(*) AS pages', 'COALESCE(SUM(flags > 0), 0) AS found'];

		foreach ($flags as $code => $bit) {
			$parts[] = "SUM(flags & {$bit} > 0) AS n_{$code}, SUM(flags & {$bit} > 0 AND was & {$bit} = 0) AS f_{$code}, SUM(flags & {$bit} = 0 AND was & {$bit} > 0) AS g_{$code}";
		}

		$codes = [];

		foreach (self::all() as $code => $check) {
			$codes[$code] = ['n' => 0, 'fresh' => 0, 'gone' => 0, 'left' => 0, 'off' => 0, 'hidden' => 0];
		}

		$out = ['pages' => 0, 'types' => []];

		foreach (
			$this->db->query(
				'SELECT ' .
					implode(', ', $parts) .
					' FROM ' .
					$this->table('page') .
					' WHERE type IN (' .
					self::in($types) .
					') GROUP BY off, gone'
			)->rows
			as $row
		) {
			$out['pages'] += (int) $row['gone'] || (int) $row['off'] ? 0 : (int) $row['pages'];

			foreach ($flags as $code => $bit) {
				if ((int) $row['gone']) {
					$codes[$code]['left'] += (int) $row['off'] ? 0 : (int) $row['g_' . $code];
				} elseif ((int) $row['off']) {
					$codes[$code]['off'] += (int) $row['n_' . $code];
				} else {
					$codes[$code]['n'] += (int) $row['n_' . $code];
					$codes[$code]['fresh'] += (int) $row['f_' . $code];
					$codes[$code]['gone'] += (int) $row['g_' . $code];
				}
			}
		}

		foreach (
			$this->db->query(
				'SELECT type, COUNT(*) AS n FROM ' .
					$this->table('page') .
					' WHERE off = 0 AND gone = 0 AND lang = ' .
					$this->main() .
					' AND type IN (' .
					self::in($types) .
					') GROUP BY type'
			)->rows
			as $row
		) {
			$out['types'][$row['type']] = (int) $row['n'];
		}

		foreach (
			$this->db->query(
				'SELECT code, off, state, COUNT(*) AS n FROM ' .
					$this->table('item') .
					' WHERE type IN (' .
					self::in($types) .
					') GROUP BY code, off, state'
			)->rows
			as $row
		) {
			if (!isset($codes[$row['code']])) {
				continue;
			}

			if ($row['state'] === 'gone') {
				$codes[$row['code']]['gone'] += (int) $row['off'] ? 0 : (int) $row['n'];
			} elseif ((int) $row['off']) {
				$codes[$row['code']]['off'] += (int) $row['n'];
			} else {
				$codes[$row['code']]['n'] += (int) $row['n'];
				$codes[$row['code']]['fresh'] += $row['state'] === 'new' ? (int) $row['n'] : 0;
			}
		}

		// What a person set aside.
		foreach (
			$this->db->query(
				'SELECT h.code, p.flags, p.was FROM ' .
					$this->table('hide') .
					' h JOIN ' .
					$this->table('page') .
					" p ON (p.type = h.type AND p.id = h.id AND p.lang = h.lang) WHERE h.mark <> '' AND p.off = 0 AND p.gone = 0 AND p.type IN (" .
					self::in($types) .
					') AND ' .
					$this->still()
			)->rows
			as $row
		) {
			if (isset($flags[$row['code']]) && (int) $row['flags'] & $flags[$row['code']]) {
				$codes[$row['code']]['n']--;
				$codes[$row['code']]['hidden']++;
				$codes[$row['code']]['fresh'] -= (int) $row['was'] & $flags[$row['code']] ? 0 : 1;
			}
		}

		foreach (
			$this->db->query(
				'SELECT h.code, i.state, COUNT(*) AS n FROM ' .
					$this->table('hide') .
					' h JOIN ' .
					$this->table('item') .
					" i ON (i.code = h.code AND i.mark = h.mark) WHERE h.mark <> '' AND i.state <> 'gone' AND i.off = 0 AND i.type IN (" .
					self::in($types) .
					') AND ' .
					$this->still() .
					' GROUP BY h.code, i.state'
			)->rows
			as $row
		) {
			if (isset($codes[$row['code']])) {
				$codes[$row['code']]['n'] -= (int) $row['n'];
				$codes[$row['code']]['hidden'] += (int) $row['n'];
				$codes[$row['code']]['fresh'] -= $row['state'] === 'new' ? (int) $row['n'] : 0;
			}
		}

		$out['codes'] = $codes;

		return $out;
	}

	public function overview($types) {
		$counts = $this->counts($types);
		$whole = [];

		foreach (
			$this->db->query(
				'SELECT code, reason, until FROM ' . $this->table('hide') . " h WHERE mark = '' AND " . $this->still()
			)->rows
			as $row
		) {
			$whole[$row['code']] = ['reason' => (string) $row['reason'], 'until' => (string) $row['until']];
		}

		$missed = json_decode($this->state('missed'), true);
		$at = json_decode($this->state('at'), true);
		$run = $this->state('run');
		$out = [
			'brief' => $this->brief($types, $counts),
			'looked' => $this->state('looked'),
			'again' => $this->state('again') !== '',
			'quiet' => [],
			'friendly' => !$this->unused(),
			'pages' => $counts['pages'],
			'types' => $counts['types'],
			'findings' => [],
			'fine' => [],
			'hidden' => [],
			'missed' => is_array($missed) ? $missed : [],
			'work' => $run !== '' && is_array($at) && time() - (int) $at['time'] < 900 ? $at + ['run' => $run] : null
		];
		$visits = $this->db->query(
			'SELECT COUNT(*) AS n, COALESCE(SUM(ok = 0), 0) AS failed, MAX(seen) AS seen FROM ' . $this->table('visit')
		)->row;
		$out['files'] = $this->state('files');
		$out['live'] = [
			'n' => (int) $visits['n'],
			'failed' => (int) $visits['failed'],
			'seen' => (string) $visits['seen']
		];
		$out['first'] = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('run'))->row['n'] < 2;

		foreach (self::all() as $code => $check) {
			$c = $counts['codes'][$code];
			$row = ['code' => $code] + $c;

			if (!$check[1]) {
				$out['quiet'][] = $row;
			} elseif (isset($whole[$code])) {
				if ($c['n']) {
					$out['hidden'][] = $row + $whole[$code];
				}
			} elseif ($c['n'] > 0) {
				$out['findings'][] = $row + ['names' => $this->examples($code, $types)];
			} elseif ($this->checked($code, $check, $out)) {
				$out['fine'][] = $row;
			}
		}

		return $out;
	}

	// Nothing found is said only of what was read.
	private function checked($code, $check, $out) {
		if ($check[2] === 'live') {
			return $check[0] === 'store' ? $out['files'] !== '' : $out['live']['n'] > $out['live']['failed'];
		}

		return !in_array($code, $out['missed'], true) &&
			($check[2] === 'item' || !array_intersect($out['missed'], self::types()));
	}

	// Whether no store uses its addresses.
	private function unused() {
		$off = $this->addressSql('s_friendly');

		return $off !== '' && count($this->stores()) === substr_count($off, ' UNION ALL ') + 1;
	}

	// The one state of the store that this page and Home both tell. bad: something is not reachable or shut out. look: something
	// is missing or not right. fine: neither. unsure: nothing found, and some could not be read. none: not checked yet, or no pages.
	// What is ignored, worth a look, could be, or of the product feed does not count.
	public function brief($types, $counts = null) {
		$out = [
			'state' => 'none',
			'looked' => $this->state('looked'),
			'pages' => 0,
			'of' => 0,
			'fresh' => 0,
			'opened' => 0,
			'findings' => []
		];

		if ($out['looked'] === '') {
			return $out;
		}

		$counts = $counts === null ? $this->counts($types) : $counts;
		$whole = array_column(
			$this->db->query('SELECT code FROM ' . $this->table('hide') . " h WHERE mark = '' AND " . $this->still())
				->rows,
			'code'
		);
		$unused = $this->unused();
		$bits = 0;
		$items = ["''"];
		$cases = '';
		$out['state'] = 'fine';

		foreach (self::all() as $code => $check) {
			$n = $counts['codes'][$code]['n'];

			if (
				$check[0] === 'feed' ||
				!$check[1] ||
				$check[1] > 2 ||
				$n < 1 ||
				in_array($code, $whole, true) ||
				($unused && $check[0] === 'address')
			) {
				continue;
			}

			$out['findings'][] = ['code' => $code, 'level' => $check[1], 'n' => $n];
			$out['fresh'] += $counts['codes'][$code]['fresh'];
			$out['state'] = $check[1] === 1 ? 'bad' : ($out['state'] === 'fine' ? 'look' : $out['state']);

			if ($check[2] === 'flag') {
				$bits |= $check[3];
				$cases .= " WHEN '" . $code . "' THEN " . $check[3];
			} else {
				$items[] = "'" . $code . "'";
			}
		}

		usort($out['findings'], function ($a, $b) {
			return $a['level'] - $b['level'] ?: $b['n'] - $a['n'];
		});
		$in = self::in(array_intersect(self::types(), $types));
		$parts = [
			'SELECT i.type, i.id FROM ' .
			$this->table('item') .
			' i LEFT JOIN ' .
			$this->table('hide') .
			" h ON (h.code = i.code AND h.mark = i.mark AND h.mark <> '' AND " .
			$this->still() .
			') WHERE i.code IN (' .
			implode(',', $items) .
			") AND i.state <> 'gone' AND i.off = 0 AND h.code IS NULL AND i.type IN (" .
			$in .
			')'
		];

		if ($bits) {
			$parts[] =
				'SELECT p.type, p.id FROM ' .
				$this->table('page') .
				' p LEFT JOIN (SELECT type, id, lang, BIT_OR(CASE code' .
				$cases .
				' ELSE 0 END) AS bits FROM ' .
				$this->table('hide') .
				" h WHERE mark <> '' AND " .
				$this->still() .
				' GROUP BY type, id, lang) h ON (h.type = p.type AND h.id = p.id AND h.lang = p.lang) WHERE p.off = 0 AND p.gone = 0 AND p.flags & ' .
				$bits .
				' & ~COALESCE(h.bits, 0) > 0 AND p.type IN (' .
				$in .
				')';
		}

		$out['pages'] = (int) $this->db->query('SELECT COUNT(*) AS n FROM (' . implode(' UNION ', $parts) . ') x')->row[
			'n'
		];
		$missed = json_decode($this->state('missed'), true);
		$out['state'] = $out['state'] === 'fine' && $missed ? 'unsure' : $out['state'];
		$out['of'] = (int) array_sum($counts['types']);
		$out['state'] = $out['state'] === 'fine' && !$out['of'] ? 'none' : $out['state'];
		$out['opened'] = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('visit') . ' WHERE ok = 1')
			->row['n'];

		return $out;
	}

	private function examples($code, $types) {
		$out = [];

		foreach ($this->items($code, 'now', false, '', 0, 3, $types, false) as $row) {
			$out[] = [$row['name'], $row['note'], $row['store'], $row['type'], (int) $row['id']];
		}

		return $out;
	}

	private function sqlFor($code, $what, $off, $find, $types) {
		$all = self::all();
		$check = $all[$code];
		$like = $find !== '' ? "LIKE '%" . $this->db->escape(addcslashes($find, '\\%_')) . "%'" : '';

		if ($check[2] === 'flag') {
			$bit = $check[3];
			$state = [
				'now' => "p.flags & {$bit} > 0 AND p.gone = 0",
				'new' => "p.flags & {$bit} > 0 AND p.was & {$bit} = 0 AND p.gone = 0",
				'gone' => "p.flags & {$bit} = 0 AND p.was & {$bit} > 0 AND p.gone = 0",
				'left' => "p.was & {$bit} > 0 AND p.gone = 1",
				'hidden' => "p.flags & {$bit} > 0 AND p.gone = 0"
			];
			$where = $state[$what] . ' AND p.type IN (' . self::in($types) . ')' . ($off ? '' : ' AND p.off = 0');
			$where .= $like !== '' ? " AND (p.name {$like} OR p.title {$like} OR p.keyword {$like})" : '';
			$join =
				'FROM ' .
				$this->table('page') .
				' p ' .
				($what === 'hidden' ? '' : 'LEFT ') .
				'JOIN ' .
				$this->table('hide') .
				" h ON (h.code = '" .
				$code .
				"' AND h.type = p.type AND h.id = p.id AND h.lang = p.lang AND h.mark <> '' AND " .
				$this->still() .
				')';
		} else {
			$state = [
				'now' => "p.state <> 'gone'",
				'new' => "p.state = 'new'",
				'gone' => "p.state = 'gone'",
				'left' => '0',
				'hidden' => "p.state <> 'gone'"
			];
			$where =
				"p.code = '" .
				$code .
				"' AND " .
				$state[$what] .
				' AND p.type IN (' .
				self::in($types) .
				')' .
				($off ? '' : ' AND p.off = 0');
			$where .= $like !== '' ? " AND (p.name {$like} OR p.note {$like} OR p.ref {$like})" : '';
			$join =
				'FROM ' .
				$this->table('item') .
				' p ' .
				($what === 'hidden' ? '' : 'LEFT ') .
				'JOIN ' .
				$this->table('hide') .
				" h ON (h.code = p.code AND h.mark = p.mark AND h.mark <> '' AND " .
				$this->still() .
				')';
		}

		return [
			$join,
			$where . ($what === 'hidden' || $what === 'gone' || $what === 'left' ? '' : ' AND h.code IS NULL')
		];
	}

	// The things behind a number, those opened most often first.
	public function items($code, $what, $off, $find, $page, $limit, $types, $count = true) {
		$all = self::all();

		if (!isset($all[$code])) {
			return $count ? ['rows' => [], 'count' => 0] : [];
		}

		$what = in_array($what, ['now', 'new', 'gone', 'left', 'hidden'], true) ? $what : 'now';
		$sql = $this->sqlFor($code, $what, $off, $find, $types);
		$bit = $all[$code][3];
		$flag = $all[$code][2] === 'flag';

		if ($flag) {
			$columns = "p.type, p.id, p.lang, 0 AS store, p.name, p.title, p.description, p.keyword, p.views, p.off, p.tw, p.dw, (p.was & {$bit} = 0 AND p.flags & {$bit} > 0) AS fresh, '' AS ref, '' AS since, CONCAT(p.type, ':', p.id, ':', p.lang) AS mark";
			$order = ['t_same' => 'p.tm, ', 'd_same' => 'p.dm, '];
			$order =
				(isset($order[$code]) ? 'p.lang, ' . $order[$code] : '') .
				($count ? 'p.views DESC, ' : '') .
				'p.type, p.id, p.lang';
		} else {
			$columns =
				"p.type, p.id, p.lang, p.store, p.name, p.note, p.off, (p.state = 'new') AS fresh, p.ref, p.since, p.mark";
			$order =
				$code === 'x_same' ? 'p.store, p.note, p.type, p.id, p.lang' : 'p.type, p.id, p.store, p.lang, p.mark';
		}

		$rows = $this->db->query(
			'SELECT ' .
				$columns .
				', h.reason, h.until ' .
				$sql[0] .
				' WHERE ' .
				$sql[1] .
				' ORDER BY ' .
				$order .
				' LIMIT ' .
				max(0, (int) $page) * $limit .
				', ' .
				(int) $limit
		)->rows;

		foreach ($rows as &$row) {
			if ($flag) {
				$row['note'] = $this->proof($code, $row);
				unset($row['title'], $row['description'], $row['tw'], $row['dw']);
			} else {
				$row['keyword'] = '';
				$row['views'] = 0;
				$row['note'] = self::text($row['note']);
			}

			$row['name'] = self::text($row['name']);
		}

		unset($row);

		if (!$count) {
			return $rows;
		}

		return [
			'rows' => $rows,
			'count' => (int) $this->db->query('SELECT COUNT(*) AS n ' . $sql[0] . ' WHERE ' . $sql[1])->row['n']
		];
	}

	private function proof($code, $row) {
		if ($code === 't_long') {
			return $row['title'] . ' (' . (int) $row['tw'] . ' px)';
		}

		if ($code === 'd_long') {
			return $row['description'] . ' (' . (int) $row['dw'] . ' px)';
		}

		if ($code === 't_same' || $code === 't_short') {
			return $row['title'];
		}

		if ($code === 'd_same' || $code === 'd_short') {
			return $row['description'];
		}

		return '';
	}

	// Addresses of small pictures, by product. A picture that is very large or cannot be read is left out.
	public function thumbs($ids) {
		$this->load->model('tool/image');
		$until = microtime(true) + 4;
		$out = [];

		foreach (
			$this->db->query(
				'SELECT product_id, image FROM `' .
					DB_PREFIX .
					'product` WHERE product_id IN (' .
					implode(',', array_map('intval', $ids)) .
					") AND image <> ''"
			)->rows
			as $row
		) {
			if (microtime(true) > $until) {
				break;
			}

			$file = html_entity_decode((string) $row['image'], ENT_QUOTES, 'UTF-8');
			$url =
				strpos($file, '..') !== false
					? ''
					: self::quiet(function () use ($file) {
						$size = is_file(DIR_IMAGE . $file) ? getimagesize(DIR_IMAGE . $file) : false;

						return is_array($size) &&
							in_array($size[2], [1, 2, 3, 18], true) &&
							$size[0] * $size[1] <= 16000000
							? $this->model_tool_image->resize($file, 100, 100)
							: '';
					});

			if (is_string($url) && $url !== '') {
				$out[(int) $row['product_id']] = $url;
			}
		}

		return $out;
	}

	// ---- one page again ----

	// Looks again at one page after a change. Doubles of other pages are told at the next whole look, except the ones that fit together with it.
	public function again($type, $id, $lang) {
		if (!in_array($type, self::types(), true)) {
			return null;
		}

		$row = $this->db->query(
			$this->source($type) . ' WHERE t.' . $type . '_id = ' . (int) $id . ' AND l.language_id = ' . (int) $lang
		)->row;

		if (!$row) {
			return null;
		}

		$f = self::flags();
		$page = $this->page($type, $row);
		$where = "type = '" . $type . "' AND id = " . (int) $id . ' AND lang = ' . (int) $lang;
		$old = $this->db->query(
			'SELECT tm, dm, flags FROM ' . $this->table('page') . ' WHERE ' . $where . ' AND gone = 0'
		)->row;

		if (!$old) {
			return $page['flags'];
		}

		$flags = $page['flags'] | ((int) $old['flags'] & $f['f_same']);

		foreach (['title' => ['tm', 't_same'], 'description' => ['dm', 'd_same']] as $field => $pair) {
			$mark = self::mark($page[$field]);
			$with =
				'SELECT type, id FROM ' .
				$this->table('page') .
				' WHERE lang = ' .
				(int) $lang .
				" AND off = 0 AND gone = 0 AND NOT (type = '" .
				$type .
				"' AND id = " .
				(int) $id .
				') AND ' .
				$pair[0] .
				" = '";

			// Two are enough to know. Where there were two already, the others are marked.
			$same = $mark !== '' ? $this->db->query($with . $mark . "' LIMIT 2")->num_rows : 0;

			if ($same) {
				$flags |= $f[$pair[1]];
			}

			if ($same === 1) {
				$this->db->query(
					'UPDATE ' .
						$this->table('page') .
						' SET flags = flags | ' .
						$f[$pair[1]] .
						' WHERE lang = ' .
						(int) $lang .
						' AND off = 0 AND gone = 0 AND ' .
						$pair[0] .
						" = '" .
						$mark .
						"'"
				);
			}

			// The one that had the same text until now, when it is the only one left.
			if ($old[$pair[0]] !== '' && $old[$pair[0]] !== $mark) {
				$left = $this->db->query($with . $old[$pair[0]] . "' LIMIT 2")->rows;

				if (count($left) === 1) {
					$this->db->query(
						'UPDATE ' .
							$this->table('page') .
							' SET flags = flags & ~' .
							$f[$pair[1]] .
							" WHERE type = '" .
							$this->db->escape($left[0]['type']) .
							"' AND id = " .
							(int) $left[0]['id'] .
							' AND lang = ' .
							(int) $lang
					);
				}
			}
		}

		$keywords = $this->keywords($type, [(int) $id]);
		$key = $type . '_id=' . (int) $id . '/' . (int) $lang;
		$this->db->query(
			'UPDATE ' .
				$this->table('page') .
				' SET name = ' .
				$this->cut($page['name'] !== '' ? $page['name'] : self::text($row['other']), 255) .
				', title = ' .
				$this->cut($page['title'], 255) .
				', description = ' .
				$this->cut($page['description'], 255) .
				', keyword = ' .
				$this->cut(isset($keywords[$key]) ? $keywords[$key] : '', 255) .
				", tm = '" .
				self::mark($page['title']) .
				"', dm = '" .
				self::mark($page['description']) .
				"', tw = " .
				Webguard_Seo_Studio_Width::of($page['title'], 20) .
				', dw = ' .
				Webguard_Seo_Studio_Width::of($page['description'], 14) .
				', off = ' .
				(int) $row['off'] .
				', flags = ' .
				$flags .
				' WHERE ' .
				$where
		);

		return $flags;
	}

	// Only the address of a page changed.
	public function againKeyword($type, $id, $lang) {
		$keywords = $this->keywords($type, [(int) $id]);
		$key = $type . '_id=' . (int) $id . '/' . (int) $lang;
		$this->db->query(
			'UPDATE ' .
				$this->table('page') .
				' SET keyword = ' .
				$this->cut(isset($keywords[$key]) ? $keywords[$key] : '', 255) .
				" WHERE type = '" .
				$this->db->escape($type) .
				"' AND id = " .
				(int) $id .
				' AND lang = ' .
				(int) $lang
		);
	}

	// The address checks of some pages again, and of the others that shared an address with them.
	public function againAddress($refs) {
		$quote = function ($list) {
			$out = [];

			foreach ($list as $one) {
				$out[] = "'" . $this->db->escape($one) . "'";
			}

			return implode(',', $out);
		};
		$refs = array_slice(array_values(array_unique(array_filter($refs, 'strlen'))), 0, 200);
		$item = $this->table('item');

		if (!$refs) {
			return;
		}

		foreach (self::itemCodes() as $code) {
			if ($code === 's_friendly') {
				continue;
			}

			try {
				$list = $quote($refs);

				if ($code === 'x_same') {
					$with = $this->db->query(
						'SELECT DISTINCT b.ref FROM ' .
							$item .
							' a JOIN ' .
							$item .
							" b ON (b.code = a.code AND b.note = a.note AND b.store = a.store) WHERE a.code = 'x_same' AND a.ref IN (" .
							$list .
							') LIMIT 200'
					)->rows;
					$list = $quote(array_unique(array_merge($refs, array_column($with, 'ref'))));
				}

				$found = $this->db->query(
					"SELECT f.*, COALESCE(p.name, '') AS name, COALESCE(p.off, 0) AS off FROM (" .
						$this->addressSqlFor($code, $list) .
						') f LEFT JOIN ' .
						$this->table('page') .
						' p ON (p.type = f.type AND p.id = f.id AND p.lang = ' .
						$this->main() .
						' AND p.gone = 0) LIMIT 2000'
				)->rows;
				$marks = array_column($found, 'mark');
				$this->db->query(
					'UPDATE ' .
						$item .
						" SET state = 'gone' WHERE code = '" .
						$code .
						"' AND state <> 'gone' AND ref IN (" .
						$list .
						')' .
						($marks ? ' AND mark NOT IN (' . $quote($marks) . ')' : '')
				);

				foreach ($found as $row) {
					$this->db->query(
						'INSERT INTO ' .
							$item .
							" SET code = '" .
							$code .
							"', mark = '" .
							$this->db->escape($row['mark']) .
							"', type = '" .
							$this->db->escape($row['type']) .
							"', id = " .
							(int) $row['id'] .
							', lang = ' .
							(int) $row['lang'] .
							', store = ' .
							(int) $row['store'] .
							", ref = '" .
							$this->db->escape($row['ref']) .
							"', name = '" .
							$this->db->escape($row['name']) .
							"', note = " .
							$this->cut($row['note'], 255) .
							', off = ' .
							($code === 'r_dead' ? 0 : (int) $row['off']) .
							", state = 'new', since = '" .
							date('Y-m-d H:i:s') .
							"' ON DUPLICATE KEY UPDATE state = IF(state = 'gone', 'same', state)"
					);
				}
			} catch (\Throwable $problem) {
				continue;
			}
		}
	}

	// The same queries, narrowed to some pages so that they stay quick in a large store.
	private function addressSqlFor($code, $list) {
		$sql = $this->addressSql($code);
		$keys = self::keys();

		if ($code === 'x_none') {
			$parts = [];

			foreach (explode(' UNION ALL ', $sql) as $i => $part) {
				$key = array_values($keys)[$i];
				$ids = [];

				foreach (explode(',', $list) as $one) {
					if (preg_match("/^'" . $key . "=(\d+)'$/D", $one, $m)) {
						$ids[] = (int) $m[1];
					}
				}

				if ($ids) {
					$parts[] = $part . ' AND e.' . $key . ' IN (' . implode(',', $ids) . ')';
				}
			}

			return $parts
				? implode(' UNION ALL ', $parts)
				: "SELECT '' AS mark, '' AS type, 0 AS id, 0 AS lang, 0 AS store, '' AS ref, '' AS note FROM DUAL WHERE 1 = 0";
		}

		return 'SELECT * FROM (' . $sql . ') x WHERE x.ref IN (' . $list . ')';
	}

	// Looks at one thing again and says how it came out.
	public function recheck($code, $type, $id, $lang, $mark) {
		$all = self::all();

		if ($all[$code][2] === 'flag') {
			$flags = $this->again($type, $id, $lang);

			return $flags === null ? 'unsure' : ($flags & $all[$code][3] ? 'still' : 'fixed');
		}

		if ($code === 's_friendly') {
			$rows = $this->db->query(
				'SELECT mark FROM (' .
					($this->addressSql($code) ?: "SELECT '' AS mark") .
					") f WHERE mark = '" .
					$this->db->escape($mark) .
					"'"
			)->rows;

			if (!$rows) {
				$this->db->query(
					'UPDATE ' .
						$this->table('item') .
						" SET state = 'gone' WHERE code = 's_friendly' AND mark = '" .
						$this->db->escape($mark) .
						"'"
				);
			}

			return $rows ? 'still' : 'fixed';
		}

		$row = $this->db->query(
			'SELECT ref FROM ' .
				$this->table('item') .
				" WHERE code = '" .
				$code .
				"' AND mark = '" .
				$this->db->escape($mark) .
				"'"
		)->row;

		if (!$row) {
			return 'unsure';
		}

		$this->againAddress([$row['ref']]);
		$row = $this->db->query(
			'SELECT state FROM ' .
				$this->table('item') .
				" WHERE code = '" .
				$code .
				"' AND mark = '" .
				$this->db->escape($mark) .
				"'"
		)->row;

		return $row && $row['state'] !== 'gone' ? 'still' : 'fixed';
	}

	// ---- pages read by the owner's browser ----

	// Pages of each kind, those opened most often first.
	public function queue($each, $types) {
		$p = DB_PREFIX;
		$out = [
			[
				'type' => 'home',
				'id' => 0,
				'name' => '',
				'url' => $this->base(),
				'title' => self::text($this->config->get('config_meta_title')),
				'description' => ''
			]
		];
		$routes = [
			'product' => ['product/product', 'product_id', 'p.viewed DESC, t.id'],
			'category' => ['product/category', 'path', 't.id'],
			'information' => ['information/information', 'information_id', 't.id'],
			'manufacturer' => ['product/manufacturer/info', 'manufacturer_id', 't.id']
		];

		foreach ($routes as $type => $route) {
			if (!in_array($type, $types, true)) {
				continue;
			}

			try {
				$join =
					$type === 'product'
						? "JOIN `{$p}product` p ON (p.product_id = t.id AND p.date_available <= NOW())"
						: '';

				foreach (
					$this->db->query(
						'SELECT t.id, t.name, t.title, t.description FROM ' .
							$this->table('page') .
							" t JOIN `{$p}{$type}_to_store` s ON (s.{$type}_id = t.id AND s.store_id = 0) {$join} WHERE t.type = '{$type}' AND t.lang = " .
							$this->main() .
							" AND t.off = 0 AND t.gone = 0 ORDER BY {$route[2]} LIMIT " .
							(int) $each
					)->rows
					as $row
				) {
					$out[] = [
						'type' => $type,
						'id' => (int) $row['id'],
						'name' => $row['name'],
						'url' =>
							$this->base() . 'index.php?route=' . $route[0] . '&' . $route[1] . '=' . (int) $row['id'],
						'title' => $row['title'],
						'description' => $row['description']
					];
				}
			} catch (\Throwable $problem) {
				continue;
			}
		}

		return $out;
	}

	public function visitBegin() {
		$codes = [];

		foreach (self::all() as $code => $check) {
			if ($check[2] === 'live') {
				$codes[] = $code;
			}
		}

		$item = $this->table('item');
		$this->db->query(
			'DELETE FROM ' . $item . " WHERE state = 'gone' AND code IN ('" . implode("','", $codes) . "')"
		);
		$this->db->query(
			'UPDATE ' . $item . " SET state = 'same' WHERE state = 'new' AND code IN ('" . implode("','", $codes) . "')"
		);
		$first = !(int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('visit'))->row['n'];
		$this->remember('visit', json_encode(['first' => $first, 'time' => time()]));
	}

	// What the browser found on pages. Only known checks of pages that exist are kept, and only short notes.
	public function visited($rows, $types) {
		$all = self::all();
		$begun = json_decode($this->state('visit'), true);
		$first = !is_array($begun) || !empty($begun['first']);
		$item = $this->table('item');
		$now = date('Y-m-d H:i:s');
		$kept = 0;

		foreach ($rows as $row) {
			$type = is_array($row) && isset($row['type']) && is_string($row['type']) ? $row['type'] : '';
			$id = is_array($row) && isset($row['id']) && is_numeric($row['id']) ? max(0, (int) $row['id']) : 0;
			$whole = $type === 'home' || $type === 'store';

			if (!$whole && !in_array($type, array_intersect(self::types(), $types), true)) {
				continue;
			}

			$id = $whole ? 0 : $id;
			$name = '';

			if (!$whole) {
				$page = $this->db->query(
					'SELECT name FROM ' .
						$this->table('page') .
						" WHERE type = '" .
						$type .
						"' AND id = " .
						$id .
						' AND lang = ' .
						$this->main() .
						' AND gone = 0'
				)->row;

				if (!$page) {
					continue;
				}

				$name = $page['name'];
			}

			$ok = empty($row['failed']) ? 1 : 0;
			$facts =
				isset($row['facts']) && is_array($row['facts'])
					? json_encode($row['facts'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR)
					: '{}';
			$facts = strlen($facts) > 6000 ? '{}' : $facts;

			if ($type !== 'store') {
				$this->db->query(
					'INSERT INTO ' .
						$this->table('visit') .
						" SET type = '" .
						$type .
						"', id = " .
						$id .
						', ok = ' .
						$ok .
						", seen = '" .
						$now .
						"', facts = '" .
						$this->db->escape($facts) .
						"' ON DUPLICATE KEY UPDATE ok = VALUES(ok), seen = VALUES(seen)" .
						($ok ? ', facts = VALUES(facts)' : '')
				);
			}

			if ($type === 'store' && $ok) {
				$this->remember('files', $now);
			}

			$kept++;

			// A page that could not be opened says nothing about itself.
			if (!$ok) {
				continue;
			}

			$found = isset($row['found']) && is_array($row['found']) ? $row['found'] : [];
			$marks = [];

			foreach ($found as $code => $note) {
				if (
					!isset($all[$code]) ||
					$all[$code][2] !== 'live' ||
					($all[$code][0] === 'store') !== ($type === 'store')
				) {
					continue;
				}

				$mark = md5($type . '/' . $id);
				$marks[] = "'" . $code . "'";
				$this->db->query(
					'INSERT INTO ' .
						$item .
						" SET code = '" .
						$code .
						"', mark = '" .
						$mark .
						"', type = '" .
						$type .
						"', id = " .
						$id .
						", lang = 0, store = 0, ref = '', name = " .
						$this->cut($name, 255) .
						', note = ' .
						$this->cut(is_scalar($note) ? self::utf8((string) $note) : '', 250) .
						", off = 0, state = '" .
						($first ? 'same' : 'new') .
						"', since = '" .
						$now .
						"' ON DUPLICATE KEY UPDATE state = IF(state = 'gone', 'new', state), note = VALUES(note), name = VALUES(name)"
				);
			}

			$this->db->query(
				'UPDATE ' .
					$item .
					" SET state = 'gone' WHERE type = '" .
					$type .
					"' AND id = " .
					$id .
					" AND code IN ('" .
					implode(
						"','",
						array_keys(
							array_filter($all, function ($check) {
								return $check[2] === 'live';
							})
						)
					) .
					"')" .
					($marks ? ' AND code NOT IN (' . implode(',', $marks) . ')' : '')
			);
		}

		return $kept;
	}

	public function visits($types) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT v.type, v.id, v.ok, v.seen, v.facts, p.name FROM ' .
					$this->table('visit') .
					' v LEFT JOIN ' .
					$this->table('page') .
					' p ON (p.type = v.type AND p.id = v.id AND p.lang = ' .
					$this->main() .
					' AND p.gone = 0) WHERE v.type IN (' .
					self::in($types) .
					") AND (v.type = 'home' OR p.id IS NOT NULL) ORDER BY v.type = 'home' DESC, v.type = 'product' DESC, v.type, v.id LIMIT 1000"
			)->rows
			as $row
		) {
			$facts = json_decode($row['facts'], true);
			$out[] = [
				'type' => $row['type'],
				'id' => (int) $row['id'],
				'ok' => (int) $row['ok'],
				'seen' => $row['seen'],
				'name' => self::text($row['name']),
				'facts' => is_array($facts) && $facts ? $facts : null
			];
		}

		return $out;
	}

	// ---- other extensions that may write the same ----

	public function others() {
		$out = [];
		$like =
			'/(^|[^a-z])(seo|sitemap|rich[ _-]?snippet|schema|opengraph|open[ _-]?graph|canonical|hreflang|structured[ _-]?data|meta[ _-]?tag)/i';
		$p = DB_PREFIX;

		foreach (
			[
				"SELECT code AS name FROM `{$p}extension` WHERE type IN ('module', 'feed', 'analytics', 'other') LIMIT 500",
				"SELECT name FROM `{$p}modification` WHERE status = 1 LIMIT 500",
				"SELECT code AS name FROM `{$p}event` WHERE status = 1 LIMIT 1000"
			]
			as $sql
		) {
			try {
				foreach ($this->db->query($sql)->rows as $row) {
					$name = self::text($row['name']);

					if (
						preg_match($like, $name) &&
						stripos($name, 'webguard') === false &&
						$name !== 'google_sitemap'
					) {
						$out[mb_strtolower($name, 'UTF-8')] = mb_substr($name, 0, 80, 'UTF-8');
					}
				}
			} catch (\Throwable $problem) {
				continue;
			}
		}

		return array_slice(array_values($out), 0, 10);
	}

	// ---- tables ----

	private function has($table, $column) {
		return (bool) $this->db->query(
			'SHOW COLUMNS FROM ' . $this->table($table) . " LIKE '" . $column . "'"
		)->num_rows;
	}

	// Safe to repeat. Tables of 0.1.0 are brought along with what is in them.
	public function setup() {
		$end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
		$make = function ($name, $columns) use ($end) {
			$this->db->query('CREATE TABLE IF NOT EXISTS ' . $this->table($name) . ' (' . $columns . ')' . $end);
		};
		$page =
			'type VARCHAR(12) NOT NULL, id INT NOT NULL, lang INT NOT NULL, name VARCHAR(255) NOT NULL, title VARCHAR(255) NOT NULL, description VARCHAR(255) NOT NULL, keyword VARCHAR(255) NOT NULL, tm CHAR(32) CHARACTER SET ascii NOT NULL, dm CHAR(32) CHARACTER SET ascii NOT NULL, flags BIGINT NOT NULL, was BIGINT NOT NULL, off TINYINT NOT NULL, gone TINYINT NOT NULL, views INT NOT NULL, tw INT NOT NULL, dw INT NOT NULL, PRIMARY KEY (type, id, lang), KEY tm (lang, tm), KEY dm (lang, dm), KEY views (views)';
		$make('state', 'name VARCHAR(16) NOT NULL, value MEDIUMTEXT NOT NULL, PRIMARY KEY (name)');
		$make('page', $page);
		$make(
			'change',
			"change_id INT NOT NULL AUTO_INCREMENT, batch CHAR(16) NOT NULL, type VARCHAR(12) NOT NULL, id INT NOT NULL, lang INT NOT NULL, store INT NOT NULL DEFAULT 0, field VARCHAR(16) NOT NULL, before_text MEDIUMTEXT NOT NULL, after_text MEDIUMTEXT NOT NULL, how VARCHAR(8) NOT NULL DEFAULT '', user_id INT NOT NULL, made DATETIME NOT NULL, undone TINYINT NOT NULL, PRIMARY KEY (change_id), KEY batch (batch), KEY thing (type, id, lang, field)"
		);

		// Only a look that can be made again is thrown away.
		if (!$this->has('page', 'was')) {
			$this->db->query('DROP TABLE ' . $this->table('page'));
			$make('page', $page);
			$this->db->query('DELETE FROM ' . $this->table('state') . " WHERE name IN ('looked', 'run')");
		}

		if (!$this->has('change', 'how')) {
			$this->db->query(
				'ALTER TABLE ' .
					$this->table('change') .
					" ADD store INT NOT NULL DEFAULT 0, ADD how VARCHAR(8) NOT NULL DEFAULT '', MODIFY before_text MEDIUMTEXT NOT NULL, MODIFY after_text MEDIUMTEXT NOT NULL, ADD KEY thing (type, id, lang, field)"
			);
			$this->db->query('ALTER TABLE ' . $this->table('state') . ' MODIFY value MEDIUMTEXT NOT NULL');
		}

		$make(
			'item',
			'code VARCHAR(12) NOT NULL, mark CHAR(32) CHARACTER SET ascii NOT NULL, type VARCHAR(12) NOT NULL, id INT NOT NULL, lang INT NOT NULL, store INT NOT NULL, ref VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, note VARCHAR(255) NOT NULL, off TINYINT NOT NULL, state VARCHAR(5) NOT NULL, since DATETIME NOT NULL, PRIMARY KEY (code, mark), KEY thing (type, id), KEY ref (ref(60))'
		);
		$make(
			'run',
			'run_id INT NOT NULL AUTO_INCREMENT, finished DATETIME NOT NULL, pages INT NOT NULL, found INT NOT NULL, fresh INT NOT NULL, gone INT NOT NULL, PRIMARY KEY (run_id)'
		);
		$make(
			'hide',
			'code VARCHAR(12) NOT NULL, mark VARCHAR(40) CHARACTER SET ascii NOT NULL, type VARCHAR(12) NOT NULL, id INT NOT NULL, lang INT NOT NULL, reason VARCHAR(255) NOT NULL, until DATE NULL, user_id INT NOT NULL, made DATETIME NOT NULL, PRIMARY KEY (code, mark), KEY thing (code, type, id, lang)'
		);
		$make(
			'addr',
			'store INT NOT NULL, lang INT NOT NULL, query VARCHAR(100) NOT NULL, keyword VARCHAR(190) NOT NULL, KEY query (query, store, lang)'
		);
		$make(
			'redirect',
			'redirect_id INT NOT NULL AUTO_INCREMENT, store INT NOT NULL, path VARCHAR(190) NOT NULL, query VARCHAR(100) NOT NULL, lang INT NOT NULL, n INT NOT NULL, last DATETIME NULL, added DATETIME NOT NULL, PRIMARY KEY (redirect_id), UNIQUE KEY path (store, path), KEY query (query)'
		);
		$make(
			'visit',
			'type VARCHAR(12) NOT NULL, id INT NOT NULL, ok TINYINT NOT NULL, seen DATETIME NOT NULL, facts TEXT NOT NULL, PRIMARY KEY (type, id)'
		);
		// The rules of some checks changed. What was found by the old ones is found again at the next look, and is not new by that.
		$was = $this->state('version');

		if ($was !== '' && $was !== self::VERSION && $this->state('looked') !== '') {
			$this->remember('again', '1');
		}

		$this->remember('version', self::VERSION);
	}

	public static function tables() {
		return [
			'page',
			'new',
			'opage',
			'item',
			'inew',
			'oitem',
			'run',
			'hide',
			'addr',
			'redirect',
			'visit',
			'change',
			'state'
		];
	}

	// How large the tables are, for Settings.
	public function size() {
		$row = $this->db->query(
			"SELECT COALESCE(SUM(data_length + index_length), 0) AS n FROM information_schema.tables WHERE table_schema = '" .
				$this->db->escape(DB_DATABASE) .
				"' AND table_name LIKE '" .
				$this->db->escape(str_replace('_', '\\_', DB_PREFIX . 'webguard_seo_')) .
				"%'"
		)->row;

		return (int) reset($row);
	}
}
