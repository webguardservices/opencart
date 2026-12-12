<?php
/**
 * Mail Studio: what all parts of it share, and the people in the list.
 * Used by the admin page and by the storefront. It writes into its own tables. In OpenCart's own tables it switches a
 * customer's newsletter off when that customer asks to get no more mail, and adds the coupons the owner asked for.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio {
	const VERSION = '1.1.0';
	const CODE = 'module_webguard_mail_studio';
	const ROUTE = 'extension/module/webguard_mail_studio';
	const PREPARE = 600; // seconds between Send and the first email

	private static $stores = null;
	private static $languages = null;
	private static $salt = null;

	private $registry;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public function table($name) {
		return '`' . DB_PREFIX . 'webguard_mail_' . $name . '`';
	}

	public function own($name) {
		return '`' . DB_PREFIX . $name . '`';
	}

	// ---- settings ----

	public static function defaults() {
		return [
			'status' => '1',
			'cron' => '',
			'block' => '0',
			'portion' => '50',
			'hour' => '200',
			'traffic' => '1',
			'gap' => '24',
			'after' => '7',
			'keep' => '365',
			'title' => 'News from our store',
			'text' => 'New products and offers, now and then.',
			'button' => 'Sign up',
			'color' => '#1d6a3f',
			'owner' => ''
		];
	}

	public function setting($key, $default = '') {
		$value = $this->config->get(self::CODE . '_' . $key);

		if ($value === null && $default === '') {
			$all = self::defaults();

			return isset($all[$key]) ? $all[$key] : '';
		}

		return $value === null ? $default : $value;
	}

	// How many days an order is shown after an email. 0: not at all.
	public function within() {
		return max(0, min(60, (int) $this->setting('after')));
	}

	// One row at a time: the settings are never away. A second copy stays when OpenCart deletes its own.
	public function put($key, $value) {
		$name = self::CODE . '_' . $key;
		$where = "store_id = 0 AND `code` = '" . self::CODE . "' AND `key` = '" . $this->db->escape($name) . "'";

		if (
			$this->db->query('SELECT setting_id FROM ' . $this->own('setting') . ' WHERE ' . $where . ' LIMIT 1')
				->num_rows
		) {
			$this->db->query(
				'UPDATE ' . $this->own('setting') . " SET `value` = '" . $this->db->escape($value) . "' WHERE " . $where
			);
		} else {
			$this->db->query(
				'INSERT INTO ' .
					$this->own('setting') .
					" SET store_id = 0, `code` = '" .
					self::CODE .
					"', `key` = '" .
					$this->db->escape($name) .
					"', `value` = '" .
					$this->db->escape($value) .
					"', serialized = 0"
			);
		}

		$this->config->set($name, $value);
		$this->keep('set_' . $key, (string) $value);
	}

	public function state($name) {
		$row = $this->db->query(
			'SELECT value FROM ' . $this->table('state') . " WHERE name = '" . $this->db->escape($name) . "'"
		)->row;

		return $row ? (string) $row['value'] : '';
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

	// True for one request in this many seconds. A time in the future means that the clock was set back.
	public function due($name, $seconds) {
		$now = time();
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
				$now .
				"' WHERE name = '" .
				$this->db->escape($name) .
				"' AND (CAST(value AS UNSIGNED) <= " .
				(int) ($now - $seconds) .
				' OR CAST(value AS UNSIGNED) > ' .
				(int) ($now + $seconds) .
				')'
		);

		return $this->db->countAffected() === 1;
	}

	public function base() {
		return defined('HTTPS_CATALOG') ? HTTPS_CATALOG : HTTPS_SERVER;
	}

	// ---- text ----

	// Text that can be shown and kept, also when it came as something else than UTF-8.
	public static function text($value) {
		$value = is_scalar($value) ? (string) $value : '';
		$value = mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');

		return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
	}

	// One line of text: no line break can get into a header of an email.
	public static function line($value, $limit = 190) {
		return trim(
			mb_substr(
				preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]+/', ' ', self::text($value))),
				0,
				$limit,
				'UTF-8'
			)
		);
	}

	// As OpenCart keeps its texts.
	public static function plain($value) {
		return html_entity_decode(self::text($value), ENT_QUOTES, 'UTF-8');
	}

	// OpenCart's connection knows no four byte characters, so they are kept as their number.
	public static function pack($text) {
		return preg_replace_callback(
			'/[\x{10000}-\x{10FFFF}]/u',
			function ($m) {
				return '&#' . mb_ord($m[0], 'UTF-8') . ';';
			},
			self::text($text)
		);
	}

	public static function unpack($text) {
		return preg_replace_callback(
			'/&#(\d{5,7});/',
			function ($m) {
				return (int) $m[1] >= 0x10000 && (int) $m[1] <= 0x10ffff ? mb_chr((int) $m[1], 'UTF-8') : $m[0];
			},
			self::text($text)
		);
	}

	// 99,00 and 99.00 are the same.
	public static function money($value) {
		$value = preg_replace('/[^\d.,\-]/', '', is_scalar($value) ? (string) $value : '');

		if (preg_match('/^(-?\d{1,3}(?:[.,]\d{3})*)([.,])(\d{1,2})$/', $value, $m)) {
			$value = str_replace(['.', ','], '', $m[1]) . '.' . $m[3];
		} elseif (preg_match('/^-?\d{1,3}([.,]\d{3})+$/', $value)) {
			$value = str_replace(['.', ','], '', $value);
		} else {
			$value = str_replace(',', '.', $value);
		}

		return is_numeric($value) ? (float) $value : 0.0;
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

	// ---- stores and languages ----

	public function stores() {
		if (self::$stores === null) {
			$out = [0 => ['id' => 0, 'base' => $this->base()]];

			foreach ($this->db->query('SELECT * FROM ' . $this->own('store') . ' LIMIT 100')->rows as $row) {
				$ssl = isset($row['ssl']) ? (string) $row['ssl'] : '';
				$out[(int) $row['store_id']] = [
					'id' => (int) $row['store_id'],
					'base' => stripos($ssl, 'https://') === 0 ? $ssl : (string) $row['url']
				];
			}

			$values = [];

			foreach (
				$this->db->query(
					'SELECT store_id, `key`, `value` FROM ' .
						$this->own('setting') .
						" WHERE `key` IN ('config_name', 'config_email', 'config_address', 'config_logo', 'config_language', 'config_currency')"
				)->rows
				as $row
			) {
				$values[(int) $row['store_id']][$row['key']] = (string) $row['value'];
			}

			foreach ($out as $id => $store) {
				foreach (['name', 'email', 'address', 'logo', 'language', 'currency'] as $key) {
					$value = isset($values[$id]['config_' . $key]) ? $values[$id]['config_' . $key] : '';

					if (trim($value) === '' && $key !== 'logo') {
						$value = isset($values[0]['config_' . $key]) ? $values[0]['config_' . $key] : '';
					}

					$out[$id][$key] = trim(self::plain($value));
				}

				$out[$id]['name'] = $out[$id]['name'] !== '' ? self::line($out[$id]['name'], 100) : 'Store';
			}

			self::$stores = $out;
		}

		return self::$stores;
	}

	public function store($id) {
		$stores = $this->stores();

		return isset($stores[(int) $id]) ? $stores[(int) $id] : $stores[0];
	}

	// The languages customers can choose.
	public function languages() {
		if (self::$languages === null) {
			self::$languages = [];

			foreach (
				$this->db->query(
					'SELECT language_id, name, `code` FROM ' .
						$this->own('language') .
						' WHERE status = 1 ORDER BY sort_order, language_id LIMIT 60'
				)->rows
				as $row
			) {
				self::$languages[(int) $row['language_id']] = [
					'id' => (int) $row['language_id'],
					'name' => self::plain($row['name']),
					'code' => (string) $row['code']
				];
			}
		}

		return self::$languages;
	}

	// The language of a person, or the one of the store when it is not known or switched off.
	public function language($id, $store = 0) {
		$all = $this->languages();

		if (isset($all[(int) $id])) {
			return (int) $id;
		}

		$about = $this->store($store);

		foreach ($all as $one) {
			if ($one['code'] === $about['language']) {
				return $one['id'];
			}
		}

		return $all ? (int) key($all) : (int) $this->config->get('config_language_id');
	}

	// The few words that stand in every email. The owner can write them in each language.
	public static function wordDefaults() {
		return [
			'there' => 'there',
			'stop' => 'Unsubscribe',
			'why_list' => 'You get this email because you agreed to emails from {store}.',
			'why_cart' => 'You get this email because you left products in your cart at {store}.',
			'why_customer' => 'You get this email because you are a customer of {store}.',
			'why_order' => 'You get this email because you ordered at {store}.',
			'until' => 'Good until {date}, once.',
			'code' => 'Your coupon',
			'was' => 'was {price}'
		];
	}

	public function words($language) {
		$all = $this->data('words', []);
		$own = isset($all[(int) $language]) && is_array($all[(int) $language]) ? $all[(int) $language] : [];
		$out = self::wordDefaults();

		foreach ($out as $key => $value) {
			if (isset($own[$key]) && is_string($own[$key]) && trim($own[$key]) !== '') {
				$out[$key] = $own[$key];
			}
		}

		return $out;
	}

	// ---- order states ----

	// What each order state means here: 'bought' counts as a purchase, 'stop' ends mail to its address.
	public function states() {
		$kept = $this->data('states', null);
		$out = [];
		$good = array_merge(
			(array) $this->config->get('config_processing_status'),
			(array) $this->config->get('config_complete_status')
		);
		// Canceled, Denied, Failed, Reversed, Chargeback, Expired and Voided as OpenCart installs them.
		$bad = [7, 8, 10, 12, 13, 14, 16, (int) $this->config->get('config_fraud_status_id')];

		foreach (
			$this->db->query('SELECT DISTINCT order_status_id FROM ' . $this->own('order_status') . ' LIMIT 200')->rows
			as $row
		) {
			$id = (int) $row['order_status_id'];

			if (is_array($kept) && isset($kept[$id])) {
				$out[$id] = in_array($kept[$id], ['bought', 'stop'], true) ? $kept[$id] : '';
			} else {
				$out[$id] = in_array($id, $bad, true)
					? 'stop'
					: (in_array($id, array_map('intval', $good), true)
						? 'bought'
						: '');
			}
		}

		return $out;
	}

	public function stateIds($what) {
		$out = [0 => -1];

		foreach ($this->states() as $id => $is) {
			if ($is === $what) {
				$out[] = $id;
			}
		}

		return implode(',', $out);
	}

	// ---- addresses ----

	public static function email($text) {
		$text = trim(is_scalar($text) ? (string) $text : '');

		return strlen($text) <= 96 && filter_var($text, FILTER_VALIDATE_EMAIL) ? $text : '';
	}

	public static function low($email) {
		return mb_strtolower(trim(self::text($email)), 'UTF-8');
	}

	// An address that can never be delivered. Names kept for tests are wrong in a real store, and right in a test store.
	public function wrong($email) {
		if (self::email($email) === '') {
			return true;
		}

		$domain = substr(self::low($email), strrpos($email, '@') + 1);
		$reserved = '/(^|\.)(invalid|test|example|localhost)$|^example\.(com|net|org)$/D';

		if (strpos($domain, '.') === false) {
			return true;
		}

		$from = $this->store(0);

		return preg_match($reserved, $domain) &&
			!preg_match($reserved, substr(self::low($from['email']), (int) strrpos($from['email'], '@') + 1));
	}

	// ---- people ----

	public function find($email) {
		return $this->db->query(
			'SELECT * FROM ' .
				$this->table('subscriber') .
				" WHERE email = '" .
				$this->db->escape(self::low($email)) .
				"'"
		)->row;
	}

	public function byToken($token) {
		return is_string($token) && preg_match('/^[a-f0-9]{32}$/D', $token)
			? $this->db->query('SELECT * FROM ' . $this->table('subscriber') . " WHERE token = '" . $token . "'")->row
			: [];
	}

	// A keyed fingerprint. Of a deleted person nothing else is left, so that no mail goes there again.
	public function fingerprint($email) {
		return hash_hmac('sha256', self::low($email), $this->salt());
	}

	public function salt() {
		if (self::$salt === null || self::$salt === '') {
			self::$salt = $this->state('salt');

			if (self::$salt === '') {
				$this->db->query(
					'INSERT IGNORE INTO ' .
						$this->table('state') .
						" SET name = 'salt', value = '" .
						bin2hex(random_bytes(16)) .
						"'"
				);
				self::$salt = $this->state('salt');
			}

			// It stands in SQL, so it is only what it was made as.
			self::$salt = preg_replace('/[^a-f0-9]/', '', self::$salt);
		}

		return self::$salt;
	}

	public function never($email) {
		return (bool) $this->db->query(
			'SELECT mark FROM ' . $this->table('never') . " WHERE mark = '" . $this->fingerprint($email) . "'"
		)->num_rows;
	}

	private function insert($email, $name, $status, $source, $more) {
		$set = [
			"email = '" . $this->db->escape(self::low($email)) . "'",
			"hash = X'" . md5($this->salt() . self::low($email)) . "'",
			"name = '" . $this->db->escape(mb_substr(self::line($name, 64), 0, 64, 'UTF-8')) . "'",
			"status = '" . $status . "'",
			"source = '" . $this->db->escape($source) . "'",
			"token = '" . bin2hex(random_bytes(16)) . "'",
			"added = '" . date('Y-m-d H:i:s') . "'"
		];

		foreach ($more as $key => $value) {
			$set[] = $key . " = '" . $this->db->escape($value) . "'";
		}

		$this->db->query('INSERT IGNORE INTO ' . $this->table('subscriber') . ' SET ' . implode(', ', $set));

		return $this->db->countAffected() > 0;
	}

	// The row of a person who is mailed without being in the list: a token to unsubscribe is needed for everybody.
	public function known($email, $name, $language, $store) {
		$row = $this->find($email);

		if (!$row) {
			$this->insert($email, $name, 'none', 'shop', [
				'language_id' => (int) $language,
				'store_id' => (int) $store
			]);
			$row = $this->find($email);
		}

		return $row;
	}

	// Someone the owner brings in, who agreed before. A person who said no stays out.
	public function bring($email, $name, $source, $more = []) {
		$email = self::email($email);

		if ($email === '') {
			return 'wrong';
		}

		$old = $this->find($email);

		if ($old && $old['status'] !== 'pending' && $old['status'] !== 'none') {
			return $old['status'] === 'out' ? 'out' : 'there';
		}

		if ($this->never($email)) {
			return 'out';
		}

		$more['confirmed'] = date('Y-m-d H:i:s');

		if ($old) {
			$set = "status = 'active', source = '" . $this->db->escape($source) . "'";

			foreach ($more as $key => $value) {
				$set .= ', ' . $key . " = '" . $this->db->escape($value) . "'";
			}

			$this->db->query(
				'UPDATE ' .
					$this->table('subscriber') .
					' SET ' .
					$set .
					' WHERE subscriber_id = ' .
					(int) $old['subscriber_id'] .
					" AND status IN ('pending', 'none')"
			);

			return $this->db->countAffected() ? 'new' : 'there';
		}

		return $this->insert($email, $name, 'active', $source, $more) ? 'new' : 'there';
	}

	// Somebody the owner takes out by the address. Who is not known yet is written down, so that no list brings them in.
	public function out($email, &$undo) {
		$email = self::email($email);

		if ($email === '') {
			return 'wrong';
		}

		$row = $this->find($email);

		if ($row && $row['status'] === 'out') {
			return 'there';
		}

		if (!$row) {
			$this->insert($email, '', 'none', 'list', []);
			$row = $this->find($email);
		}

		if (!$row) {
			return 'wrong';
		}

		$this->take($row, $undo);

		return 'new';
	}

	// Takes somebody out and remembers what it was, so that it can be put back.
	public function take($row, &$undo) {
		$customers = $this->leave($row, 'owner', true, true);

		if (count($undo['rows']) < 20000) {
			$undo['rows'][(int) $row['subscriber_id']] = $row['status'];
			$undo['customers'] = array_merge($undo['customers'], $customers);
		}
	}

	// Puts back the last of it, a portion at a time. Who said no since, or is not as it was left, stays out.
	public function putBack() {
		$undo = $this->data('undo', []);
		$out = ['back' => 0, 'stay' => 0];

		if (empty($undo['rows'])) {
			return null;
		}

		$guard = new Webguard_Mail_Studio_Guard($this->registry);

		$some = array_slice($undo['rows'], 0, 500, true);
		$emails = [];

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->table('subscriber') .
					' WHERE subscriber_id IN (' .
					implode(',', array_map('intval', array_keys($some))) .
					") AND status = 'out' AND reason = 'owner'"
			)->rows
			as $row
		) {
			$was = (string) $some[(int) $row['subscriber_id']];
			$this->db->query(
				'UPDATE ' .
					$this->table('subscriber') .
					" SET status = '" .
					(in_array($was, ['active', 'pending', 'none'], true) ? $was : 'none') .
					"', gone = NULL, reason = '' WHERE subscriber_id = " .
					(int) $row['subscriber_id'] .
					" AND status = 'out' AND reason = 'owner'"
			);

			if ($this->db->countAffected()) {
				$guard->wrote($row['email'], false);
				$emails[] = "'" . $this->db->escape($row['email']) . "'";
				$out['back']++;
			}
		}

		foreach ($emails ? array_chunk($undo['customers'], 1000) : [] as $ids) {
			$this->db->query(
				'UPDATE ' .
					$this->own('customer') .
					' SET newsletter = 1 WHERE newsletter = 0 AND customer_id IN (' .
					implode(',', array_map('intval', $ids)) .
					') AND LOWER(TRIM(email)) IN (' .
					implode(',', $emails) .
					')'
			);
		}

		$out['stay'] = count($some) - $out['back'];
		$undo['rows'] = array_diff_key($undo['rows'], $some);
		$out['left'] = count($undo['rows']);
		$this->keep('undo', $out['left'] ? json_encode($undo) : '[]');

		return $out;
	}

	// The form in the storefront. The answer is the same for everyone, so nobody learns who is on the list.
	public function ask($email, $name, $ip) {
		$email = self::email($email);

		if ($email === '') {
			return false;
		}

		$mark = substr(hash_hmac('sha256', (string) $ip, (string) $this->setting('cron')), 0, 32);
		$hour = date('Y-m-d H:i:s', time() - 3600);

		if (
			(int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$this->table('subscriber') .
					" WHERE mark = '" .
					$mark .
					"' AND asked > '" .
					$hour .
					"'"
			)->row['n'] >= 5
		) {
			return true;
		}

		$guard = new Webguard_Mail_Studio_Guard($this->registry);

		// A copy of the store writes to nobody.
		if ($guard->look() !== null) {
			throw new \Exception('hold');
		}

		// A form in a shop is also there for who wants to flood mailboxes: so many in an hour from everywhere, and seldom
		// to somebody who unsubscribed.
		if (
			(int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' . $this->table('subscriber') . " WHERE asked > '" . $hour . "'"
			)->row['n'] >= 100
		) {
			throw new \Exception('many');
		}

		$old = $this->find($email);

		if (
			$old &&
			($old['status'] === 'active' ||
				($old['asked'] !== null &&
					strtotime($old['asked']) > time() - ($old['status'] === 'out' ? 7 : 1) * 86400))
		) {
			return true;
		}

		$language = (int) $this->config->get('config_language_id');
		$store = (int) $this->config->get('config_store_id');

		if ($old) {
			// Someone who had left stays out until they say yes themselves.
			$this->db->query(
				'UPDATE ' .
					$this->table('subscriber') .
					" SET asked = '" .
					date('Y-m-d H:i:s') .
					"', mark = '" .
					$mark .
					"', language_id = " .
					$language .
					', store_id = ' .
					$store .
					' WHERE subscriber_id = ' .
					(int) $old['subscriber_id']
			);
		} else {
			$this->insert($email, $name, 'pending', 'store', [
				'asked' => date('Y-m-d H:i:s'),
				'mark' => $mark,
				'language_id' => $language,
				'store_id' => $store
			]);
		}

		$row = $this->find($email);

		if ($row) {
			$about = $this->store($store);
			$words = $this->load->language(self::ROUTE);
			$link = $about['base'] . 'index.php?route=' . self::ROUTE . '/confirm&t=' . $row['token'];
			$post = new Webguard_Mail_Studio_Post($this->registry);
			$post->send(
				$about,
				$email,
				$about['name'] . ': ' . $words['mail_confirm_subject'],
				'',
				sprintf($words['mail_confirm_text'], $about['name'], $link),
				[]
			);
		}

		return true;
	}

	public function confirm($row) {
		$this->db->query(
			'UPDATE ' .
				$this->table('subscriber') .
				" SET status = 'active', confirmed = '" .
				date('Y-m-d H:i:s') .
				"', source = 'store', mark = '', reason = '' WHERE subscriber_id = " .
				(int) $row['subscriber_id'] .
				" AND status IN ('pending', 'out', 'none') AND asked > '" .
				date('Y-m-d H:i:s', time() - 604800) .
				"' AND (gone IS NULL OR asked > gone)"
		);

		// Somebody who was deleted once and now asks again in person.
		if ($this->db->countAffected()) {
			$this->db->query(
				'DELETE FROM ' . $this->table('never') . " WHERE mark = '" . $this->fingerprint($row['email']) . "'"
			);
			$guard = new Webguard_Mail_Studio_Guard($this->registry);
			$guard->wrote($row['email'], false);
		}
	}

	// Returns the customers whose newsletter was switched off. $many: for a long list, where each look through all
	// customers would take too long.
	public function leave($row, $reason = '', $write = true, $many = false) {
		// What the owner did is no longer only the owner's when the person says it too.
		$own = isset($row['reason']) && $row['reason'] === 'owner' && $reason !== 'owner';
		$set =
			$row['status'] === 'out' && $row['gone'] !== null && !$own ? '' : ", gone = '" . date('Y-m-d H:i:s') . "'";
		$this->db->query(
			'UPDATE ' .
				$this->table('subscriber') .
				" SET status = 'out', mark = ''" .
				$set .
				($reason !== '' || $own ? ", reason = '" . $this->db->escape(self::line($reason, 200)) . "'" : '') .
				' WHERE subscriber_id = ' .
				(int) $row['subscriber_id']
		);
		$known = new Webguard_Mail_Studio_Known($this->registry);
		$where =
			"newsletter = 1 AND LOWER(TRIM(email)) = '" .
			$this->db->escape($row['email']) .
			"'" .
			($many && $known->ready() ? ' AND customer_id IN (' . $known->ids('c', [$row['email']]) . ')' : '');
		$customers = [];

		foreach (
			$this->db->query('SELECT customer_id FROM ' . $this->own('customer') . ' WHERE ' . $where)->rows
			as $one
		) {
			$customers[] = (int) $one['customer_id'];
		}

		if ($customers) {
			$this->db->query(
				'UPDATE ' .
					$this->own('customer') .
					' SET newsletter = 0 WHERE customer_id IN (' .
					implode(',', $customers) .
					')'
			);
		}

		$this->db->query(
			'UPDATE ' .
				$this->table('run') .
				" SET status = 'stopped', reason = 'out', changed = " .
				time() .
				' WHERE subscriber_id = ' .
				(int) $row['subscriber_id'] .
				" AND status = 'wait'"
		);

		if ($write) {
			$guard = new Webguard_Mail_Studio_Guard($this->registry);
			$guard->wrote($row['email'], true);
		}

		return $customers;
	}

	// Everything Mail keeps about a person. OpenCart's own customer, orders and used coupons are not touched.
	public function forget($row) {
		$id = (int) $row['subscriber_id'];
		$this->db->query(
			'REPLACE INTO ' .
				$this->table('never') .
				" SET mark = '" .
				$this->fingerprint($row['email']) .
				"', at = " .
				time()
		);
		$guard = new Webguard_Mail_Studio_Guard($this->registry);
		$guard->wrote($row['email'], true);
		$codes = [];

		foreach (
			$this->db->query(
				'SELECT coupon FROM ' . $this->table('run') . ' WHERE subscriber_id = ' . $id . " AND coupon <> ''"
			)->rows
			as $one
		) {
			$codes[] = "'" . $this->db->escape($one['coupon']) . "'";
		}

		if ($codes) {
			$this->db->query(
				'DELETE FROM ' .
					$this->own('coupon') .
					' WHERE `code` IN (' .
					implode(',', $codes) .
					') AND coupon_id NOT IN (SELECT coupon_id FROM ' .
					$this->own('coupon_history') .
					')'
			);
		}

		foreach (['send', 'run', 'subscriber'] as $name) {
			$this->db->query('DELETE FROM ' . $this->table($name) . ' WHERE subscriber_id = ' . $id);
		}
	}
}
