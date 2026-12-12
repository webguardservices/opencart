<?php
/**
 * Health Studio: the checks of settings, categories and products. Reads only.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Health_Studio_Checks {
	const LIST_LIMIT = 500;
	const SESSIONS = 50000;
	const LOG_BYTES = 262144;
	const RATE_DAYS = 30;
	const CATEGORIES = 20000;
	// What OpenCart's own code does with the order status of these is known.
	const OWN_PAYMENT = ['bank_transfer', 'cheque', 'cod', 'free_checkout'];
	// The PHP releases that hold the security fixes of October 21 and November 19, 2026.
	const PHP_FIXED = ['8.2' => '8.2.36', '8.3' => '8.3.37', '8.4' => '8.4.28', '8.5' => '8.5.13'];

	private $registry;
	private $h;
	private $work;
	private $languages;
	private $taxes;
	private $weights;
	private $windows = [];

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

	private function number($sql) {
		$row = $this->db->query($sql)->row;

		return $row ? (int) current($row) : 0;
	}

	// A check that breaks is named as not made. The others go on.
	private function look($codes, $do) {
		try {
			return $do();
		} catch (\Throwable $problem) {
			foreach ((array) $codes as $code) {
				$this->work['failed'][$code] = 1;
			}

			return null;
		}
	}

	private function say($code, $name = '', $note = '', $id = 0, $ref = '', $kind = 'setting') {
		$this->h->found($code, $kind, $id, $ref, $name, $note);
	}

	private static function human($code) {
		return ucfirst(str_replace('_', ' ', (string) $code));
	}

	// Dates OpenCart writes as 0000-00-00. Some stores refuse a comparison with that date itself.
	private static function running($a) {
		return '(' .
			$a .
			".date_start < '1000-01-01' OR " .
			$a .
			'.date_start < NOW()) AND (' .
			$a .
			".date_end < '1000-01-01' OR " .
			$a .
			'.date_end > NOW())';
	}

	// ---- the store ----

	// Piece by piece, so that a step stays short. $only: the pieces that tell one check.
	public function shop(&$work, $until = null, $only = '') {
		$this->work = &$work;
		$this->h->forget();
		$pieces = $this->pieces();

		for ($i = isset($work['more']['i']) ? (int) $work['more']['i'] : 0; isset($pieces[$i]); $i++) {
			if ($only !== '' && !in_array($only, $pieces[$i][0], true)) {
				continue;
			}

			$this->look($pieces[$i][0], $pieces[$i][1]);

			if ($until !== null && microtime(true) > $until && isset($pieces[$i + 1])) {
				$work['more']['i'] = $i + 1;

				return false;
			}
		}

		return true;
	}

	private function pieces() {
		$h = $this->h;
		$root = $h->root();

		return [
			[
				['maintenance'],
				function () use ($h) {
					if ($h->s('config_maintenance')) {
						$this->say('maintenance', '', 'Maintenance mode: on');
					}
				}
			],
			[
				[
					'pay_none',
					'ext_broken',
					'ship_none',
					'ship_free',
					'pay_status',
					'pay_status_o',
					'total_off',
					'coupon_off'
				],
				function () {
					$this->checkout();
				}
			],
			[
				['pay_fails', 'orders_missing'],
				function () {
					$this->orders();
				}
			],
			[
				['pay_zone', 'ship_zone'],
				function () {
					$this->places();
				}
			],
			[
				['currency_bad', 'currency_value', 'currency_old'],
				function () {
					$this->currencies();
				}
			],
			[
				['language_bad'],
				function () use ($h) {
					if (!isset($h->languages()[$h->mainLanguage()])) {
						$this->say('language_bad', '', 'Main language: ' . $h->s('config_language'));
					}
				}
			],
			[
				['status_gone', 'group_gone'],
				function () use ($h) {
					$known = [];

					foreach ($this->rows('SELECT DISTINCT order_status_id FROM ' . $this->t('order_status')) as $row) {
						$known[(int) $row['order_status_id']] = true;
					}

					if (!isset($known[(int) $h->s('config_order_status_id')])) {
						$this->say(
							'status_gone',
							'New orders',
							'Status number ' . (int) $h->s('config_order_status_id') . ' is not there',
							1
						);
					}

					foreach (
						['config_processing_status' => 'Being worked on', 'config_complete_status' => 'Completed']
						as $key => $name
					) {
						$list = $h->s($key, []);

						if (
							!is_array($list) ||
							!array_filter($list, function ($id) use ($known) {
								return isset($known[(int) $id]);
							})
						) {
							$this->say(
								'status_gone',
								$name,
								'No status chosen that is there',
								$key === 'config_complete_status' ? 3 : 2
							);
						}
					}

					if (
						!$this->number(
							'SELECT COUNT(*) FROM ' .
								$this->t('customer_group') .
								' WHERE customer_group_id = ' .
								(int) $h->s('config_customer_group_id')
						)
					) {
						$this->say(
							'group_gone',
							'',
							'Customer group number ' . (int) $h->s('config_customer_group_id')
						);
					}
				}
			],
			[
				['mail_none', 'mail_smtp', 'mail_off', 'sender_invalid', 'sender_mailbox', 'alert_off'],
				function () {
					$this->mail();
				}
			],
			[
				['terms_broken', 'terms_none', 'info_empty', 'info_lang'],
				function () {
					$this->information();
				}
			],
			[
				['tax_empty'],
				function () {
					$taxes = $this->taxes();

					foreach (
						$this->rows(
							'SELECT tax_class_id, COUNT(*) AS n FROM ' .
								$this->t('product') .
								' WHERE status = 1 AND tax_class_id > 0 GROUP BY tax_class_id'
						)
						as $row
					) {
						$id = (int) $row['tax_class_id'];

						if (isset($taxes[$id]) && !$taxes[$id][1]) {
							$this->say(
								'tax_empty',
								$taxes[$id][0],
								(int) $row['n'] . ((int) $row['n'] === 1 ? ' product' : ' products'),
								$id,
								'',
								'tax_class'
							);
						}
					}
				}
			],
			[
				['names'],
				function () {
					$this->names();
				}
			],
			[
				[
					'https_off',
					'https_half',
					'install_folder',
					'storage_public',
					'error_display',
					'admin_name',
					'php_old',
					'php_behind'
				],
				function () use ($root) {
					$this->security($root);
				}
			],
			[
				['leftovers', 'leftovers_name'],
				function () use ($root) {
					$this->leftovers($root);
				}
			],
			[
				['sessions'],
				function () {
					if (
						$this->rows("SHOW TABLES LIKE '" . $this->db->escape(addcslashes(DB_PREFIX, '_%')) . "session'")
					) {
						$n = $this->number('SELECT COUNT(*) FROM ' . $this->t('session'));

						if ($n > self::SESSIONS) {
							$this->say('sessions', '', number_format($n) . ' sessions');
						}
					}
				}
			],
			[
				['seo_off', 'title_default', 'desc_default', 'robots_block', 'sitemap_off'],
				function () use ($root) {
					$this->search($root);
				}
			],
			[
				['contact', 'logo', 'icon'],
				function () {
					$this->details();
				}
			],
			[
				['errors_log'],
				function () use ($h) {
					[$n, $last, $least] = $this->recentErrors(time());

					// With the log switched off an empty log says nothing.
					if ($n === null || !$h->s('config_error_log')) {
						$this->work['failed']['errors_log'] = 1;
					} elseif ($n) {
						$this->say(
							'errors_log',
							'',
							($least ? 'At least ' : '') .
								$n .
								($n === 1 ? ' entry' : ' entries') .
								' in 24 hours. The last one: ' .
								$last
						);
					}
				}
			]
		];
	}

	// What is installed and switched on. $type: payment, shipping or total.
	private function switchedOn($type) {
		$out = [];

		foreach (
			$this->rows('SELECT DISTINCT code FROM ' . $this->t('extension') . " WHERE type = '" . $type . "'")
			as $row
		) {
			if ($this->h->s($type . '_' . $row['code'] . '_status')) {
				$out[] = $row['code'];
			}
		}

		return $out;
	}

	private function there($type, $code) {
		return is_file($this->h->catalogFolder() . 'model/extension/' . $type . '/' . basename($code) . '.php');
	}

	private function needsShipping() {
		return (bool) $this->number(
			'SELECT COUNT(*) FROM (SELECT 1 FROM ' .
				$this->t('product') .
				' p JOIN ' .
				$this->t('product_to_store') .
				' s ON (s.product_id = p.product_id AND s.store_id = 0) WHERE p.status = 1 AND p.shipping = 1 LIMIT 1) x'
		);
	}

	// Whether anything in the main store has a price, its own or through an option.
	private function hasPrices() {
		foreach (['', 'product_special', 'product_discount', 'product_option_value'] as $table) {
			$price = $table === '' ? 'p.price > 0' : 'x.price > 0';

			if (
				$this->number(
					'SELECT COUNT(*) FROM (SELECT 1 FROM ' .
						$this->t('product') .
						' p JOIN ' .
						$this->t('product_to_store') .
						' s ON (s.product_id = p.product_id AND s.store_id = 0)' .
						($table !== '' ? ' JOIN ' . $this->t($table) . ' x ON (x.product_id = p.product_id)' : '') .
						' WHERE p.status = 1 AND ' .
						$price .
						' LIMIT 1) y'
				)
			) {
				return true;
			}
		}

		return false;
	}

	private function checkout() {
		$h = $this->h;
		$on = [];

		// Switched on is what the settings say. A file that is not there is told apart from it.
		foreach (['payment', 'shipping', 'total'] as $type) {
			$on[$type] = $this->switchedOn($type);

			foreach ($on[$type] as $code) {
				if (!$this->there($type, $code)) {
					$this->say('ext_broken', self::human($code), ucfirst($type), 0, $type . '/' . $code, 'extension');
				}
			}
		}

		// Free checkout is enough where nothing has a price.
		if (!array_diff($on['payment'], ['free_checkout']) && (!$on['payment'] || $this->hasPrices())) {
			$this->say('pay_none', '', $on['payment'] ? 'Switched on: Free checkout only' : 'Switched on: none');
		}

		$shipping = $this->needsShipping();

		if ($shipping && !$on['shipping']) {
			$this->say('ship_none', '', 'Switched on: none');
		}

		if ($shipping && $on['shipping'] === ['free'] && (float) $h->s('shipping_free_total') > 0) {
			$this->say('ship_free', '', 'Free shipping, from a sub-total of ' . (float) $h->s('shipping_free_total'));
		}

		$known = [];

		foreach ($this->rows('SELECT DISTINCT order_status_id FROM ' . $this->t('order_status')) as $row) {
			$known[(int) $row['order_status_id']] = true;
		}

		foreach ($on['payment'] as $code) {
			$key = 'payment_' . $code . '_order_status_id';

			if ($h->hasSetting($key) && !is_array($h->s($key)) && !isset($known[(int) $h->s($key)])) {
				$this->say(
					in_array($code, self::OWN_PAYMENT, true) ? 'pay_status' : 'pay_status_o',
					self::human($code),
					'Order status: ' .
						((int) $h->s($key) ? 'number ' . (int) $h->s($key) . ', not in the list' : 'none'),
					0,
					$code,
					'extension'
				);
			}
		}

		$taxed = false;

		foreach ($this->taxes() as $tax) {
			$taxed = $taxed || $tax[1];
		}

		$taxed =
			$taxed &&
			$this->number(
				'SELECT COUNT(*) FROM (SELECT 1 FROM ' .
					$this->t('product') .
					' WHERE status = 1 AND tax_class_id > 0 LIMIT 1) x'
			);

		foreach (
			['sub_total' => true, 'total' => true, 'shipping' => $shipping && $on['shipping'], 'tax' => $taxed]
			as $code => $needed
		) {
			if ($needed && !in_array($code, $on['total'], true)) {
				$this->say('total_off', self::human($code), 'Switched off', 0, $code, 'extension');
			}
		}

		if (!in_array('coupon', $on['total'], true)) {
			$n = $this->number(
				'SELECT COUNT(*) FROM ' .
					$this->t('coupon') .
					" WHERE status = 1 AND (date_start < '1000-01-01' OR date_start <= CURDATE()) AND (date_end < '1000-01-01' OR date_end >= CURDATE())"
			);

			if ($n) {
				$this->say('coupon_off', '', 'Coupons that are on and valid by their dates: ' . $n);
			}
		}
	}

	// tax class => array(title, whether it can ever charge anything)
	private function taxes() {
		if ($this->taxes === null) {
			$this->taxes = [];

			foreach ($this->rows('SELECT tax_class_id, title FROM ' . $this->t('tax_class')) as $row) {
				$this->taxes[(int) $row['tax_class_id']] = [Webguard_Health_Studio::text($row['title']), false];
			}

			foreach (
				$this->rows(
					'SELECT DISTINCT r.tax_class_id FROM ' .
						$this->t('tax_rule') .
						' r JOIN ' .
						$this->t('tax_rate') .
						' t ON (t.tax_rate_id = r.tax_rate_id AND t.rate > 0) JOIN ' .
						$this->t('tax_rate_to_customer_group') .
						' g ON (g.tax_rate_id = t.tax_rate_id) JOIN ' .
						$this->t('zone_to_geo_zone') .
						' z ON (z.geo_zone_id = t.geo_zone_id)'
				)
				as $row
			) {
				if (isset($this->taxes[(int) $row['tax_class_id']])) {
					$this->taxes[(int) $row['tax_class_id']][1] = true;
				}
			}
		}

		return $this->taxes;
	}

	private function orders() {
		$top = $this->number('SELECT MAX(order_id) FROM ' . $this->t('order'));

		// Orders begun and never finished, unless the same person ordered after all.
		$rows = $this->rows(
			'SELECT order_id, email, payment_code, payment_method, order_status_id, total, currency_code, currency_value, date_added FROM ' .
				$this->t('order') .
				' WHERE order_id > ' .
				max(0, $top - 5000) .
				" AND date_added >= '" .
				date('Y-m-d H:i:s', time() - 30 * 86400) .
				"' ORDER BY order_id"
		);
		$done = [];

		foreach ($rows as $row) {
			if ((int) $row['order_status_id'] > 0) {
				$done[strtolower($row['email'])] = (int) $row['order_id'];
			}
		}

		$open = [];
		$by = [];
		$late = date('Y-m-d H:i:s', time() - 7200);
		$finished = 0;

		foreach ($rows as $row) {
			$code = strtok((string) $row['payment_code'], '.');
			$by[$code] = isset($by[$code])
				? $by[$code]
				: [0, 0, Webguard_Health_Studio::text(strip_tags($row['payment_method']))];

			if ((int) $row['order_status_id'] > 0) {
				$by[$code][1]++;
				$finished++;
			} elseif (
				$row['date_added'] < $late &&
				!(isset($done[strtolower($row['email'])]) && $done[strtolower($row['email'])] > (int) $row['order_id'])
			) {
				$by[$code][0]++;
				$open[] = $row;
			}
		}

		if (count($open) >= 3 && count($open) * 3 >= $finished) {
			foreach (array_slice(array_reverse($open), 0, self::LIST_LIMIT) as $row) {
				$this->say(
					'orders_missing',
					'Order ' . (int) $row['order_id'],
					substr($row['date_added'], 0, 16) .
						', ' .
						number_format((float) $row['total'] * (float) $row['currency_value'], 2) .
						' ' .
						$row['currency_code'] .
						', ' .
						Webguard_Health_Studio::text(strip_tags($row['payment_method'])),
					(int) $row['order_id'],
					'',
					'order'
				);
			}
		}

		$on = $this->switchedOn('payment');

		foreach ($by as $code => $n) {
			if ($n[0] >= 5 && !$n[1] && in_array($code, $on, true)) {
				$this->say(
					'pay_fails',
					$n[2] !== '' ? $n[2] : self::human($code),
					$n[0] . ' orders without a status in 30 days, none with one',
					0,
					$code,
					'extension'
				);
			}
		}
	}

	private function places() {
		$h = $this->h;
		$top = $this->number('SELECT MAX(order_id) FROM ' . $this->t('order'));

		// Places customers ordered from lately, and in a store without orders its own place.
		foreach (['payment' => 'pay_zone', 'shipping' => 'ship_zone'] as $type => $code) {
			if ($type === 'shipping' && !$this->needsShipping()) {
				continue;
			}

			$reach = $this->reach($type);

			if ($reach === null) {
				continue;
			}

			$places = $this->rows(
				'SELECT o.' .
					$type .
					'_country_id AS country, o.' .
					$type .
					'_zone_id AS zone, COUNT(*) AS n FROM ' .
					$this->t('order') .
					' o JOIN ' .
					$this->t('country') .
					' c ON (c.country_id = o.' .
					$type .
					'_country_id AND c.status = 1) WHERE o.order_id > ' .
					max(0, $top - 5000) .
					" AND o.date_added >= '" .
					date('Y-m-d', time() - 180 * 86400) .
					"' AND o." .
					$type .
					'_country_id > 0 GROUP BY o.' .
					$type .
					'_country_id, o.' .
					$type .
					'_zone_id HAVING COUNT(*) >= 2 ORDER BY n DESC LIMIT ' .
					self::LIST_LIMIT
			);

			if (!$top) {
				$places = [
					['country' => (int) $h->s('config_country_id'), 'zone' => (int) $h->s('config_zone_id'), 'n' => 0]
				];
			}

			foreach ($places as $place) {
				$c = (int) $place['country'];
				$z = (int) $place['zone'];

				if (isset($reach[$c][0]) || isset($reach[$c][$z])) {
					continue;
				}

				$name = $this->db->query(
					'SELECT c.name AS country, z.name AS zone FROM ' .
						$this->t('country') .
						' c LEFT JOIN ' .
						$this->t('zone') .
						' z ON (z.zone_id = ' .
						$z .
						') WHERE c.country_id = ' .
						$c
				)->row;

				if ($name) {
					$this->say(
						$code,
						Webguard_Health_Studio::text($name['country']) .
							($name['zone'] ? ', ' . Webguard_Health_Studio::text($name['zone']) : ''),
						(int) $place['n'] ? (int) $place['n'] . ' orders in 180 days' : 'The place of your store',
						$c * 100000 + $z,
						'',
						'place'
					);
				}
			}
		}
	}

	// country => zones a customer can pay or be sent to. Null when some method is not limited, or nothing is on at all.
	private function reach($type) {
		$zones = [];
		$any = false;

		foreach ($this->switchedOn($type) as $code) {
			if (!$this->there($type, $code) || ($type === 'payment' && $code === 'free_checkout')) {
				continue;
			}

			$any = true;

			if ($type === 'shipping' && $code === 'weight') {
				foreach ($this->rows('SELECT geo_zone_id FROM ' . $this->t('geo_zone')) as $row) {
					if ($this->h->s('shipping_weight_' . $row['geo_zone_id'] . '_status')) {
						$zones[] = (int) $row['geo_zone_id'];
					}
				}

				continue;
			}

			$geo = (int) $this->h->s($type . '_' . $code . '_geo_zone_id', 0);

			if (!$geo) {
				return null;
			}

			$zones[] = $geo;
		}

		if (!$any) {
			return null;
		}

		$out = [];

		foreach (
			$zones
				? $this->rows(
					'SELECT country_id, zone_id FROM ' .
						$this->t('zone_to_geo_zone') .
						' WHERE geo_zone_id IN (' .
						implode(',', $zones) .
						') LIMIT 20000'
				)
				: []
			as $row
		) {
			$out[(int) $row['country_id']][(int) $row['zone_id']] = true;
		}

		return $out;
	}

	private function currencies() {
		$main = (string) $this->h->s('config_currency');
		$found = false;

		foreach (
			$this->rows('SELECT currency_id, title, code, value, status, date_modified FROM ' . $this->t('currency'))
			as $row
		) {
			$name = Webguard_Health_Studio::text($row['title']);

			if ($row['code'] === $main) {
				$found = true;

				if (abs((float) $row['value'] - 1) > 0.000001) {
					$this->say(
						'currency_value',
						$name,
						'The main currency counts ' . (float) $row['value'] . ' instead of 1',
						(int) $row['currency_id'],
						'',
						'currency'
					);
				}
			} elseif ((int) $row['status']) {
				if ((float) $row['value'] <= 0) {
					$this->say(
						'currency_value',
						$name,
						'The rate is ' . (float) $row['value'],
						(int) $row['currency_id'],
						'',
						'currency'
					);
				} elseif (
					strcmp((string) $row['date_modified'], date('Y-m-d H:i:s', time() - self::RATE_DAYS * 86400)) < 0
				) {
					$this->say(
						'currency_old',
						$name,
						substr((string) $row['date_modified'], 0, 4) < '1000'
							? 'Never updated'
							: 'Last updated ' . substr($row['date_modified'], 0, 10),
						(int) $row['currency_id'],
						'',
						'currency'
					);
				}
			}
		}

		if (!$found) {
			$this->say('currency_bad', '', 'Main currency: ' . $main);
		}
	}

	private function mail() {
		$h = $this->h;
		$engine = (string) $h->s('config_mail_engine');
		$host = strtolower(trim((string) $h->s('config_mail_smtp_hostname')));
		$from = trim(Webguard_Health_Studio::text($h->s('config_email')));

		if ($engine === '' || !is_file(DIR_SYSTEM . 'library/mail/' . basename($engine) . '.php')) {
			$this->say('mail_none', '', 'Mail engine: ' . ($engine !== '' ? $engine : 'none'));
		} elseif ($engine === 'smtp' && ($host === '' || trim((string) $h->s('config_mail_smtp_port')) === '')) {
			$this->say(
				'mail_smtp',
				'',
				'Server: ' .
					($host !== '' ? $host : 'empty') .
					', port: ' .
					(trim((string) $h->s('config_mail_smtp_port')) !== '' ? $h->s('config_mail_smtp_port') : 'empty')
			);
		} elseif ($engine === 'mail' && !function_exists('mail')) {
			$this->say('mail_off', '', 'Mail engine: mail, PHP function mail: off');
		}

		// Also one in other letters, or of a computer in the house, is written as one.
		if (!preg_match('/^[^@\s,;<>]+@[^@\s,;<>]+$/u', $from)) {
			$this->say('sender_invalid', '', 'Sends as: ' . ($from !== '' ? $from : 'empty'));
		} else {
			$company = self::mailboxCompany(strtolower(substr($from, strrpos($from, '@') + 1)));

			if (
				$company !== '' &&
				in_array($engine, ['mail', 'smtp'], true) &&
				!($engine === 'smtp' && self::serverOf($host, $company))
			) {
				$this->say(
					'sender_mailbox',
					'',
					'Sends as ' .
						$from .
						', ' .
						($engine === 'smtp' ? 'server ' . ($host !== '' ? $host : 'empty') : 'engine mail')
				);
			}
		}

		$alerts = $h->s('config_mail_alert', []);

		if (!is_array($alerts) || !in_array('order', $alerts, true)) {
			$this->say('alert_off', '', 'Alert for new orders: off');
		}
	}

	public static function mailboxCompany($domain) {
		$companies = [
			'gmail.com' => 'gmail',
			'googlemail.com' => 'gmail',
			'yahoo.com' => 'yahoo',
			'ymail.com' => 'yahoo',
			'outlook.com' => 'outlook',
			'hotmail.com' => 'outlook',
			'live.com' => 'outlook',
			'msn.com' => 'outlook',
			'icloud.com' => 'icloud',
			'me.com' => 'icloud',
			'aol.com' => 'aol',
			'gmx.com' => 'gmx',
			'gmx.net' => 'gmx',
			'gmx.de' => 'gmx',
			'web.de' => 'gmx',
			'proton.me' => 'proton',
			'protonmail.com' => 'proton',
			'yandex.ru' => 'yandex',
			'yandex.com' => 'yandex',
			'mail.ru' => 'mailru'
		];

		return isset($companies[$domain]) ? $companies[$domain] : '';
	}

	public static function serverOf($host, $company) {
		$marks = [
			'gmail' => ['gmail.', 'google.', 'googlemail.'],
			'yahoo' => ['yahoo.'],
			'outlook' => ['outlook.', 'office365.', 'hotmail.', 'live.'],
			'icloud' => ['me.com', 'icloud.'],
			'aol' => ['aol.'],
			'gmx' => ['gmx.', 'web.de'],
			'proton' => ['proton'],
			'yandex' => ['yandex.'],
			'mailru' => ['mail.ru']
		];

		foreach ($marks[$company] as $mark) {
			if (strpos(strtolower($host), $mark) !== false) {
				return true;
			}
		}

		return false;
	}

	// Nothing to read and nothing to see.
	public static function bare($html) {
		$html = Webguard_Health_Studio::text($html);

		if (preg_match('/<(img|iframe|video|audio|object|embed|form|input|script|svg|picture)\b/i', $html)) {
			return false;
		}

		return trim(str_replace(["\xC2\xA0", '&nbsp;', "\xE2\x80\x8B"], ' ', strip_tags($html))) === '';
	}

	private function information() {
		$h = $this->h;
		$languages = $h->languages();
		$main = $h->mainLanguage();
		$shown = $h->shownLanguage();
		$texts = [];
		$read = 0;

		foreach (
			$this->rows(
				'SELECT i.information_id AS id, d.language_id AS lang, d.title, LEFT(d.description, 20000) AS body FROM ' .
					$this->t('information') .
					' i LEFT JOIN ' .
					$this->t('information_description') .
					' d ON (d.information_id = i.information_id) WHERE i.status = 1 LIMIT 5000'
			)
			as $row
		) {
			$texts[(int) $row['id']][(int) $row['lang']] = $row;
			$read++;
		}

		// What was not read to its end cannot be said to lack anything.
		if ($read >= 5000) {
			throw new Exception('too many');
		}

		$inStore = [];

		foreach (
			$this->rows('SELECT information_id FROM ' . $this->t('information_to_store') . ' WHERE store_id = 0')
			as $row
		) {
			$inStore[(int) $row['information_id']] = true;
		}

		foreach ($texts as $id => $by) {
			$name = isset($by[$shown]) ? Webguard_Health_Studio::text($by[$shown]['title']) : '';

			foreach ($by as $row) {
				$name = $name === '' ? Webguard_Health_Studio::text($row['title']) : $name;
			}

			$empty = [];
			$missing = [];

			foreach ($languages as $lang => $language) {
				if (!isset($by[$lang]) || trim(Webguard_Health_Studio::text($by[$lang]['title'])) === '') {
					$missing[] = $language[0];
				} elseif (self::bare($by[$lang]['body'])) {
					$empty[] = $language[0];
				}
			}

			$one = count($languages) === 1;

			if ($empty && isset($inStore[$id])) {
				$this->say('info_empty', $name, $one ? 'Text: empty' : implode(', ', $empty), $id, '', 'information');
			}

			if ($missing && isset($inStore[$id])) {
				$this->say('info_lang', $name, implode(', ', $missing), $id, '', 'information');
			}
		}

		foreach (
			[
				'config_checkout_id' => 'Terms at checkout',
				'config_account_id' => 'Terms for a new account',
				'config_return_id' => 'Terms for returns'
			]
			as $key => $name
		) {
			$id = (int) $h->s($key);

			if (!$id) {
				if ($key === 'config_checkout_id') {
					$this->say('terms_none', '', 'Terms at checkout: none');
				}
			} elseif (!isset($texts[$id][$main]) || !isset($inStore[$id]) || self::bare($texts[$id][$main]['body'])) {
				$this->say(
					'terms_broken',
					$name,
					!isset($texts[$id])
						? 'The page is switched off or deleted'
						: (!isset($inStore[$id])
							? 'The page is not in the main store'
							: 'The page has no text in the main language'),
					$id,
					$key
				);
			}
		}
	}

	// Words of the checkout that are missing in a language shoppers can choose.
	private function names() {
		$languages = $this->h->languages();
		$p = DB_PREFIX;

		foreach ($languages as $lang => $language) {
			$note = count($languages) > 1 ? $language[0] : '';
			$sources = [
				'option' => [
					"SELECT k.option_id AS id, (SELECT x.name FROM `{$p}option_description` x WHERE x.option_id = k.option_id AND x.name <> '' LIMIT 1) AS name FROM `{$p}option` k LEFT JOIN `{$p}option_description` d ON (d.option_id = k.option_id AND d.language_id = {$lang}) WHERE (d.option_id IS NULL OR d.name = '') AND EXISTS (SELECT 1 FROM `{$p}product_option` o JOIN `{$p}product` p ON (p.product_id = o.product_id AND p.status = 1) WHERE o.option_id = k.option_id)",
					'Option'
				],
				'option_value' => [
					"SELECT k.option_id AS id, k.option_value_id AS ref, (SELECT x.name FROM `{$p}option_value_description` x WHERE x.option_value_id = k.option_value_id AND x.name <> '' LIMIT 1) AS name FROM `{$p}option_value` k LEFT JOIN `{$p}option_value_description` d ON (d.option_value_id = k.option_value_id AND d.language_id = {$lang}) WHERE (d.option_value_id IS NULL OR d.name = '') AND EXISTS (SELECT 1 FROM `{$p}product_option_value` v JOIN `{$p}product` p ON (p.product_id = v.product_id AND p.status = 1) WHERE v.option_value_id = k.option_value_id)",
					'Option value'
				],
				'order_status' => [
					"SELECT o.order_status_id AS id, MAX(o.name) AS name FROM `{$p}order_status` o GROUP BY o.order_status_id HAVING COALESCE(SUM(o.language_id = {$lang} AND o.name <> ''), 0) = 0",
					'Order status'
				],
				'stock_status' => [
					"SELECT o.stock_status_id AS id, MAX(o.name) AS name FROM `{$p}stock_status` o GROUP BY o.stock_status_id HAVING COALESCE(SUM(o.language_id = {$lang} AND o.name <> ''), 0) = 0",
					'Stock status'
				]
			];

			foreach ($sources as $kind => $source) {
				foreach ($this->rows($source[0] . ' LIMIT ' . self::LIST_LIMIT) as $row) {
					$name = Webguard_Health_Studio::text($row['name']);
					$this->say(
						'names',
						$name !== '' ? $name : $source[1] . ' ' . (int) $row['id'],
						$source[1] . ($note !== '' ? ', ' . $note : ''),
						(int) $row['id'],
						$lang . (isset($row['ref']) ? '/' . $row['ref'] : ''),
						$kind === 'option_value' ? 'option' : $kind
					);
				}
			}
		}
	}

	private function security($root) {
		$h = $this->h;
		$text = '';

		if ($root !== '' && is_file($root . '/config.php') && is_readable($root . '/config.php')) {
			$text = (string) self::fileText($root . '/config.php', 0, 65536);
		}

		$addresses = self::addressesFrom($text);

		if ($addresses === null) {
			$this->work['failed']['https_off'] = $this->work['failed']['https_half'] = 1;
		} else {
			$secure =
				(stripos($addresses[0], 'https://') === 0 ? 1 : 0) + (stripos($addresses[1], 'https://') === 0 ? 1 : 0);
			$seen = $h->state('https') === '1';

			if ($secure < 2) {
				$this->say(
					$secure || $seen ? 'https_half' : 'https_off',
					'',
					implode(' and ', array_unique($addresses)) . ($seen ? ', this admin was opened with https' : '')
				);
			}
		}

		if ($root === '') {
			$this->work['failed']['install_folder'] = $this->work['failed']['storage_public'] = 1;
		} elseif (is_file($root . '/install/index.php')) {
			$text = self::fileText($root . '/install/index.php', 0, 65536);

			if ($text === null) {
				$this->work['failed']['install_folder'] = 1;
			} elseif (stripos($text, 'opencart') !== false) {
				$this->say('install_folder', '', 'File: install/index.php');
			}
		}

		if ($h->s('config_error_display')) {
			$this->say('error_display', '', 'Display errors: yes');
		}

		foreach (
			$this->rows(
				'SELECT user_id, username FROM ' . $this->t('user') . " WHERE LOWER(username) = 'admin' AND status = 1"
			)
			as $row
		) {
			$this->say('admin_name', $row['username'], 'Status: on', (int) $row['user_id'], '', 'user');
		}

		$storage = rtrim(str_replace('\\', '/', (string) realpath(DIR_STORAGE)), '/');

		if ($storage !== '' && $root !== '' && stripos($storage . '/', $root . '/') === 0) {
			$this->say('storage_public', '', substr($storage, strlen($root)));
		}

		[$code, $words] = self::php(
			PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			date('Y-m-d'),
			PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION
		);

		if ($code !== '') {
			$this->say($code, '', 'PHP ' . $words);
		}
	}

	// Null when it is there and cannot be read.
	public static function fileText($file, $from, $length) {
		$text = Webguard_Health_Studio::quiet(function () use ($file, $from, $length) {
			return is_readable($file) ? file_get_contents($file, false, null, $from, $length) : false;
		});

		return is_string($text) ? $text : null;
	}

	private static function namesIn($folder) {
		$names = Webguard_Health_Studio::quiet(function () use ($folder) {
			return is_dir($folder) && is_readable($folder) ? scandir($folder) : false;
		});

		return is_array($names) ? $names : null;
	}

	private function leftovers($root) {
		$admin = $this->h->state('admin');

		foreach (array_unique(array_filter([$root, $admin !== '' ? $root . '/' . basename($admin) : ''])) as $folder) {
			$names = self::namesIn($folder);

			if ($names === null) {
				$this->work['failed']['leftovers'] = 1;

				return;
			}

			foreach ($names as $name) {
				if (!self::isLeftover($name) || !is_file($folder . '/' . $name)) {
					continue;
				}

				$code = 'leftovers_name';
				$holds = '';

				if (!preg_match('/\.(gz|zip|bz2|xz)$/i', $name)) {
					$code = 'leftovers';
					$text = self::fileText($folder . '/' . $name, 0, 262144);

					if ($text === null) {
						$this->work['failed']['leftovers'] = 1;

						continue;
					}

					$holds = self::holds($text);

					if ($holds === '') {
						continue;
					}
				}

				$this->say(
					$code,
					Webguard_Health_Studio::utf8($name),
					implode(
						', ',
						array_filter([
							$folder === $root ? '' : 'In ' . basename($folder),
							$holds !== '' ? 'Read in it: ' . $holds : ''
						])
					),
					0,
					substr($folder, strlen($root)) . '/' . $name,
					'file'
				);
			}
		}
	}

	// What in a file tells that it is a copy of the configuration or of the database.
	public static function holds($text) {
		foreach (['DB_PASSWORD', 'CREATE TABLE', 'INSERT INTO'] as $word) {
			if (stripos($text, $word) !== false) {
				return $word;
			}
		}

		return '';
	}

	// The two addresses the storefront builds its links from. A line that was commented out does not count.
	// Null where they stand there more than once or are put together by the program.
	public static function addressesFrom($text) {
		$out = [];

		foreach (['HTTP_SERVER', 'HTTPS_SERVER'] as $name) {
			if (
				preg_match_all(
					'/^[ \t]*define\s*\(\s*[\'"]' . $name . '[\'"]\s*,\s*(.*)$/m',
					(string) $text,
					$found
				) !== 1 ||
				!preg_match('/^([\'"])([^\'"$]+)\1\s*\)\s*;/', $found[1][0], $match)
			) {
				return null;
			}

			$out[] = $match[2];
		}

		return $out;
	}

	// What can be said about a PHP from its number alone. A host may add fixes without changing the number.
	public static function php($line, $today, $release) {
		$ends = ['8.2' => '2026-12-31', '8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31'];

		if (version_compare($line, '8.2', '<') || (isset($ends[$line]) && $today > $ends[$line])) {
			return ['php_old', $line];
		}

		if (
			$release !== '' &&
			isset(self::PHP_FIXED[$line]) &&
			version_compare($release, self::PHP_FIXED[$line], '<')
		) {
			return ['php_behind', $release . ', fixed in ' . self::PHP_FIXED[$line]];
		}

		return ['', ''];
	}

	// A copy of a configuration file the server hands out as text, or a database file.
	public static function isLeftover($name) {
		$name = strtolower((string) $name);

		if (preg_match('/^\.?config[.\-_~]/', $name)) {
			return substr($name, -4) !== '.php';
		}

		return (bool) preg_match('/\.sql(\.(gz|zip|bz2|xz))?$/', $name);
	}

	private function search($root) {
		$h = $this->h;

		if (!$h->s('config_seo_url')) {
			$this->say('seo_off', '', 'Use SEO URLs: no');
		}

		$title = trim(Webguard_Health_Studio::text($h->s('config_meta_title')));

		if ($title === '' || strcasecmp($title, 'Your Store') === 0) {
			$this->say('title_default', '', 'Title: ' . ($title !== '' ? $title : 'empty'));
		}

		$description = trim(Webguard_Health_Studio::text($h->s('config_meta_description')));

		if ($description === '' || strcasecmp($description, 'My Store') === 0) {
			$this->say('desc_default', '', 'Description: ' . ($description !== '' ? $description : 'empty'));
		}

		$rules =
			$root !== '' && is_file($root . '/robots.txt')
				? self::fileText($root . '/robots.txt', 0, 65536)
				: ($root === ''
					? null
					: '');
		$names = $root !== '' ? self::namesIn($root) : null;

		// In a folder of a website no search engine looks for it.
		$path = (string) parse_url($h->base(), PHP_URL_PATH);

		if ($rules === null || ($path !== '' && $path !== '/')) {
			$this->work['failed']['robots_block'] = 1;
		} elseif (self::robotsBlocksAll($rules)) {
			$this->say('robots_block', '', 'robots.txt closes / and what is below it');
		}

		if (!self::hasSitemap($h->hasSitemap(), (string) $rules, (array) $names)) {
			// A list may be named in what could not be read.
			if ($rules === null || $names === null) {
				$this->work['failed']['sitemap_off'] = 1;
			} else {
				$this->say('sitemap_off', '', 'No sitemap in OpenCart, in robots.txt or in the store folder');
			}
		}
	}

	public static function hasSitemap($feed, $robots, $names) {
		if ($feed || preg_match('/^[ \t]*sitemap[ \t]*:[ \t]*(\S+)/mi', (string) $robots)) {
			return true;
		}

		foreach ($names as $name) {
			if (preg_match('/^sitemap[a-z0-9_\-]*\.xml(\.gz)?$/i', (string) $name)) {
				return true;
			}
		}

		return false;
	}

	// Whether robots.txt shuts search engines out of the whole store. The longest fitting rule decides.
	public static function robotsBlocksAll($text) {
		$groups = [];
		$agents = [];
		$rules = false;

		foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
			$line = trim(preg_replace('/#.*$/', '', $line));

			if ($line === '' || strpos($line, ':') === false) {
				continue;
			}

			[$field, $value] = array_map('trim', explode(':', $line, 2));
			$field = strtolower($field);

			if ($field === 'user-agent') {
				if ($rules) {
					$agents = [];
					$rules = false;
				}

				$agents[] = strtolower($value);
			} elseif ($field === 'disallow' || $field === 'allow') {
				$rules = true;

				foreach ($agents as $agent) {
					$groups[$agent][] = [$field === 'allow', $value];
				}
			}
		}

		$group = isset($groups['googlebot']) ? $groups['googlebot'] : (isset($groups['*']) ? $groups['*'] : []);

		// What is opened again somewhere is not closed as a whole.
		foreach ($group as $rule) {
			if ($rule[0] && $rule[1] !== '') {
				return false;
			}
		}

		return self::closed($group, '/') && self::closed($group, '/a-page-of-the-store');
	}

	private static function closed($rules, $path) {
		$allow = -1;
		$disallow = -1;

		foreach ($rules as $rule) {
			[$open, $pattern] = $rule;

			if ($pattern === '') {
				continue;
			}

			$ends = substr($pattern, -1) === '$';
			$body = $ends ? substr($pattern, 0, -1) : $pattern;

			if (
				preg_match(
					'/^' . str_replace('\\*', '.*', preg_quote($body, '/')) . ($ends ? '$' : '') . '/',
					$path
				) !== 1
			) {
				continue;
			}

			if ($open) {
				$allow = max($allow, strlen($pattern));
			} else {
				$disallow = max($disallow, strlen($pattern));
			}
		}

		return $disallow > $allow;
	}

	private function details() {
		$h = $this->h;
		$i = 0;

		foreach (
			[
				'config_name' => 'Your Store',
				'config_owner' => 'Your Name',
				'config_address' => 'Address 1',
				'config_telephone' => '123456789'
			]
			as $key => $value
		) {
			$i++;

			if (strcasecmp(trim(Webguard_Health_Studio::text($h->s($key))), $value) === 0) {
				$names = [1 => 'Store name', 2 => 'Store owner', 3 => 'Address', 4 => 'Telephone'];
				$this->say('contact', $value, $names[$i], $i);
			}
		}

		foreach (['config_logo' => 'logo', 'config_icon' => 'icon'] as $key => $code) {
			if ($h->pictures()->shut((string) $h->s($key))) {
				$this->work['failed'][$code] = 1;

				continue;
			}

			$picture = Webguard_Health_Studio::text($h->s($key));

			if ($picture === '' || strpos($picture, '..') !== false || !is_file(DIR_IMAGE . $picture)) {
				$this->say($code, '', $picture === '' ? 'Nothing chosen' : $picture . ' is not there');
			}
		}
	}

	// How many in 24 hours, and the last one. Null when the file cannot be read.
	private function recentErrors($now) {
		$name = basename(str_replace('\\', '/', (string) $this->h->s('config_error_filename')));
		$path = DIR_LOGS . ($name !== '' && $name !== '.' && $name !== '..' ? $name : 'error.log');

		if (!is_file($path)) {
			return [0, '', false];
		}

		$size = (int) filesize($path);
		$text = self::fileText($path, max(0, $size - self::LOG_BYTES), self::LOG_BYTES);

		if ($text === null) {
			return [null, '', false];
		}

		$count = 0;
		$last = '';
		$least = false;

		if (
			preg_match_all('/^(\d{4}-\d{2}-\d{2} \d{1,2}:\d{2}:\d{2}) - ([^\r\n]*)/m', $text, $matches, PREG_SET_ORDER)
		) {
			foreach ($matches as $i => $match) {
				$time = strtotime($match[1]);
				// What stands before the part that was read may be of the same day.
				$least = $least || (!$i && $size > self::LOG_BYTES && $time >= $now - 86400);

				if ($time && $time >= $now - 86400) {
					$count++;
					$last = $match[2];
				}
			}
		}

		// Only the words of it. The place in the code says nothing to the owner, and a path may be private.
		$last = preg_replace('/ in \S*[\/\\\\].*$/s', '', Webguard_Health_Studio::utf8($last));

		return [$count, mb_substr(trim((string) $last), 0, 120, 'UTF-8'), $least];
	}

	// ---- categories ----

	public function categories(&$work) {
		$this->work = &$work;
		$h = $this->h;
		$shown = $h->shownLanguage();
		$all = [];

		foreach (
			$this->rows(
				'SELECT category_id, parent_id, status FROM ' . $this->t('category') . ' LIMIT ' . self::CATEGORIES
			)
			as $row
		) {
			$all[(int) $row['category_id']] = [
				'parent' => (int) $row['parent_id'],
				'on' => (int) $row['status'],
				'name' => '',
				'langs' => []
			];
		}

		$named = 0;

		foreach (
			$this->rows(
				'SELECT category_id, language_id, name FROM ' . $this->t('category_description') . ' LIMIT 100000'
			)
			as $row
		) {
			$named++;
			$id = (int) $row['category_id'];
			$name = trim(Webguard_Health_Studio::text($row['name']));

			if (isset($all[$id]) && $name !== '') {
				$all[$id]['langs'][(int) $row['language_id']] = true;

				if ($all[$id]['name'] === '' || (int) $row['language_id'] === $shown) {
					$all[$id]['name'] = $name;
				}
			}
		}

		// Categories that were not read cannot be told from those that are not there.
		if (count($all) >= self::CATEGORIES || $named >= 100000) {
			throw new Exception('too many');
		}

		$full = [];

		// Their own products also where the table of paths does not know them.
		foreach (
			$this->rows(
				'SELECT DISTINCT pc.category_id AS id FROM ' .
					$this->t('product_to_category') .
					' pc JOIN ' .
					$this->t('product') .
					' p ON (p.product_id = pc.product_id AND p.status = 1 AND p.date_available <= NOW()) JOIN ' .
					$this->t('product_to_store') .
					' s ON (s.product_id = p.product_id)'
			)
			as $row
		) {
			$full[(int) $row['id']] = true;
		}

		foreach (
			$this->rows(
				'SELECT DISTINCT c.path_id AS id FROM ' .
					$this->t('category_path') .
					' c JOIN ' .
					$this->t('product_to_category') .
					' pc ON (pc.category_id = c.category_id) JOIN ' .
					$this->t('product') .
					' p ON (p.product_id = pc.product_id AND p.status = 1 AND p.date_available <= NOW()) JOIN ' .
					$this->t('product_to_store') .
					' s ON (s.product_id = p.product_id)'
			)
			as $row
		) {
			$full[(int) $row['id']] = true;
		}

		$stores = [];

		foreach ($this->rows('SELECT DISTINCT category_id FROM ' . $this->t('category_to_store')) as $row) {
			$stores[(int) $row['category_id']] = true;
		}

		$languages = $h->languages();

		foreach ($all as $id => $c) {
			if (!$c['on']) {
				continue;
			}

			$name = $c['name'] !== '' ? $c['name'] : 'Category ' . $id;

			// The way up. Broken where a parent is gone, or goes round in a circle.
			$at = $c['parent'];
			$seen = [$id => true];
			$off = '';

			while ($at) {
				if (!isset($all[$at]) || isset($seen[$at])) {
					$this->say('c_lost', $name, 'Above it: category number ' . $c['parent'], $id, '', 'category');
					$off = '';

					break;
				}

				if (!$all[$at]['on']) {
					$off = $all[$at]['name'] !== '' ? $all[$at]['name'] : 'Category ' . $at;
				}

				$seen[$at] = true;
				$at = $all[$at]['parent'];
			}

			if ($off !== '') {
				$this->say('c_parent', $name, $off, $id, '', 'category');
			}

			if (!isset($stores[$id])) {
				$this->say('c_store', $name, 'Stores: none', $id, '', 'category');
			}

			$missing = [];

			foreach ($languages as $lang => $language) {
				if (!isset($c['langs'][$lang])) {
					$missing[] = $language[0];
				}
			}

			if ($missing) {
				$this->say('c_lang', $name, implode(', ', $missing), $id, '', 'category');
			}

			// Where nobody gets to, an empty page is seen by nobody.
			if (!isset($full[$id]) && $off === '') {
				$this->say('c_empty', $name, 'Products shown: 0', $id, '', 'category');
			}
		}
	}

	// ---- products ----

	public function productRows($where) {
		return $this->rows(
			'SELECT p.product_id, p.model, p.sku, p.quantity, p.subtract, p.minimum, p.price, p.status, p.image, p.shipping, p.weight, p.tax_class_id, p.date_available FROM ' .
				$this->t('product') .
				' p WHERE ' .
				$where
		);
	}

	// What rests on other tables is read first, for all products of the portion together.
	public function products($rows, &$work) {
		$this->work = &$work;
		$h = $this->h;
		$ids = [];

		foreach ($rows as $row) {
			$ids[] = (int) $row['product_id'];
		}

		$in = implode(',', $ids);
		$p = DB_PREFIX;

		if ($this->languages === null) {
			$this->languages = $h->languages();
		}

		$main = $h->mainLanguage();
		$shown = $h->shownLanguage();
		$day = $this->db->query('SELECT CURDATE() AS d')->row;
		$today = $day['d'];
		$blockSold = !$h->s('config_stock_checkout');

		// Without a main language nothing can be read for it.
		if (!$main) {
			foreach (['p_nameless', 'p_lang', 'p_text', 'p_opt_none', 'p_opt_out', 'p_opt_some', 'p_url'] as $code) {
				$work['failed'][$code] = 1;
			}
		}

		$names = [];
		$texts = $this->look(['p_nameless', 'p_lang', 'p_text'], function () use ($in, &$names, $shown) {
			$out = [];

			foreach (
				$this->rows(
					"SELECT product_id, language_id, name, IF(CHAR_LENGTH(description) < 400, description, 'long') AS body FROM " .
						$this->t('product_description') .
						' WHERE product_id IN (' .
						$in .
						')'
				)
				as $row
			) {
				$id = (int) $row['product_id'];
				$name = trim(Webguard_Health_Studio::text($row['name']));
				$out[$id][(int) $row['language_id']] = [$name, $row['body']];

				if ($name !== '' && (!isset($names[$id]) || (int) $row['language_id'] === $shown)) {
					$names[$id] = $name;
				}
			}

			return $out;
		});
		$stores = $this->look('p_store', function () use ($in) {
			$out = [];

			foreach (
				$this->rows(
					'SELECT product_id AS id, MAX(store_id = 0) AS main FROM ' .
						$this->t('product_to_store') .
						' WHERE product_id IN (' .
						$in .
						') GROUP BY product_id'
				)
				as $row
			) {
				$out[(int) $row['id']] = (int) $row['main'];
			}

			return $out;
		});
		$categories = $this->look(['p_category', 'p_cat_off'], function () use ($in) {
			$out = [];

			foreach (
				$this->rows(
					'SELECT pc.product_id, MAX(COALESCE(c.status, 0)) AS on_, COUNT(*) AS n FROM ' .
						$this->t('product_to_category') .
						' pc LEFT JOIN ' .
						$this->t('category') .
						' c ON (c.category_id = pc.category_id) WHERE pc.product_id IN (' .
						$in .
						') GROUP BY pc.product_id'
				)
				as $row
			) {
				$out[(int) $row['product_id']] = [
					(int) $row['on_'],
					'Categories, all switched off or not there: ' . (int) $row['n']
				];
			}

			return $out;
		});
		// Both from one reading: what an option adds to price and weight, and the values the product page would offer.
		$both = $this->look(['p_opt_none', 'p_opt_out', 'p_opt_some', 'p_price', 'p_weight'], function () use (
			$ids,
			$main
		) {
			return $this->window('values', $ids, function ($span) use ($main) {
				return $this->values($span, $main);
			});
		});
		$extra = is_array($both) ? $both[0] : null;
		$options = is_array($both)
			? $this->look(['p_opt_none', 'p_opt_out', 'p_opt_some'], function () use ($ids, $main, $both) {
				return $this->window('options', $ids, function ($span) use ($main, $both) {
					return $this->options($span, $main, $both[1]);
				});
			})
			: null;
		$specials = $this->look(['p_special', 'p_special_zero', 'p_special_over'], function () use ($in) {
			$out = [];

			foreach (
				$this->rows(
					'SELECT s.product_id, s.price, s.date_start, s.date_end, (' .
						self::running('s') .
						") AS runs, (s.date_end >= '1000-01-01' AND s.date_end <= NOW()) AS ended FROM " .
						$this->t('product_special') .
						' s WHERE s.product_id IN (' .
						$in .
						')'
				)
				as $row
			) {
				$out[(int) $row['product_id']][] = $row;
			}

			return $out;
		});
		$discounts = $this->look('p_discount', function () use ($in) {
			$out = [];

			foreach (
				$this->rows(
					'SELECT d.product_id, d.price, d.quantity FROM ' .
						$this->t('product_discount') .
						' d JOIN ' .
						$this->t('product') .
						' p ON (p.product_id = d.product_id AND d.price >= p.price AND p.price > 0) WHERE d.product_id IN (' .
						$in .
						') AND ' .
						self::running('d') .
						' ORDER BY d.quantity DESC, d.price'
				)
				as $row
			) {
				$out[(int) $row['product_id']] = $row;
			}

			return $out;
		});
		$downloads = $this->look('p_download', function () use ($in) {
			$out = [];

			if (!is_dir(DIR_DOWNLOAD) || !is_readable(DIR_DOWNLOAD)) {
				throw new Exception('closed');
			}

			foreach (
				$this->rows(
					'SELECT pd.product_id, d.filename, d.mask FROM ' .
						$this->t('product_to_download') .
						' pd LEFT JOIN ' .
						$this->t('download') .
						' d ON (d.download_id = pd.download_id) WHERE pd.product_id IN (' .
						$in .
						')'
				)
				as $row
			) {
				$file = (string) $row['filename'];

				if (
					$file === '' ||
					strpos($file, '..') !== false ||
					strpos($file, "\0") !== false ||
					!is_file(DIR_DOWNLOAD . $file)
				) {
					$out[(int) $row['product_id']] = $row['mask']
						? Webguard_Health_Studio::text($row['mask'])
						: ($file !== ''
							? Webguard_Health_Studio::utf8($file)
							: 'No file');
				}
			}

			return $out;
		});
		$sold = $this->look('p_out_sells', function () use ($h) {
			return $h->sold();
		});
		$urls = $h->s('config_seo_url')
			? $this->look('p_url', function () use ($ids, $main) {
				$some = [];

				foreach ($ids as $id) {
					$some[] = "'product_id=" . $id . "'";
				}

				$out = [];

				foreach (
					$this->rows(
						'SELECT query FROM ' .
							$this->t('seo_url') .
							' WHERE store_id = 0 AND language_id = ' .
							$main .
							" AND keyword <> '' AND query IN (" .
							implode(',', $some) .
							')'
					)
					as $row
				) {
					$out[(int) substr($row['query'], 11)] = true;
				}

				return $out;
			})
			: null;
		$taxes = $this->look('p_tax', function () {
			return $this->taxes();
		});
		$byWeight = $this->weightCounts();

		foreach ($rows as $row) {
			$id = (int) $row['product_id'];
			$off = !(int) $row['status'];
			$name = isset($names[$id]) ? $names[$id] : Webguard_Health_Studio::text($row['model']);
			$name = $name !== '' ? $name : 'Product ' . $id;
			$pieces = is_array($sold) && isset($sold[$id]) ? $sold[$id][0] : 0;
			$say = function ($code, $note = '') use ($h, $id, $name, $off, $pieces) {
				$h->found($code, 'product', $id, '', $name, $note, $off, $pieces);
			};

			if (is_array($texts)) {
				$have = isset($texts[$id]) ? $texts[$id] : [];
				$missing = [];

				foreach ($this->languages as $lang => $language) {
					if (!isset($have[$lang]) || $have[$lang][0] === '') {
						$missing[$lang] = $language[0];
					}
				}

				if (isset($missing[$main])) {
					$say('p_nameless', 'Name in ' . $missing[$main] . ': empty');
				} elseif ($missing) {
					$say('p_lang', implode(', ', $missing));
				}

				if (isset($have[$main]) && self::bare($have[$main][1])) {
					$say('p_text', 'Description: empty');
				}
			}

			if (is_array($stores) && !isset($stores[$id])) {
				$say('p_store', 'Stores: none');
			}

			if (is_array($categories)) {
				if (!isset($categories[$id])) {
					$say('p_category', 'Categories: none');
				} elseif (!$categories[$id][0]) {
					$say('p_cat_off', $categories[$id][1]);
				}
			}

			// Stock. Without selling what is not there, OpenCart stops the cart whatever "subtract" says.
			$quantity = (int) $row['quantity'];

			if ($quantity <= 0) {
				if ($blockSold) {
					$say(
						is_array($sold) && isset($sold[$id]) && $sold[$id][1] ? 'p_out_sells' : 'p_sold_out',
						'Quantity: ' . $quantity
					);
				} elseif ((int) $row['subtract']) {
					$say('p_backorder', 'Quantity: ' . $quantity);
				}
			} elseif ($blockSold && (int) $row['minimum'] > $quantity) {
				$say('p_min', 'At least ' . (int) $row['minimum'] . ', quantity: ' . $quantity);
			}

			if (is_array($options) && isset($options[$id])) {
				foreach ($options[$id] as $code => $note) {
					$say($code, $note);
				}
			}

			$plus = is_array($extra) && isset($extra[$id]) ? $extra[$id] : [0, 0];
			$price = (float) $row['price'];

			if ($price <= 0 && is_array($extra) && !$plus[0]) {
				$say('p_price', 'Price: ' . self::money($price));
			}

			if (is_array($specials) && isset($specials[$id])) {
				$this->special($say, $specials[$id], $price);
			}

			if (is_array($discounts) && isset($discounts[$id])) {
				$say(
					'p_discount',
					'From ' .
						(int) $discounts[$id]['quantity'] .
						' pieces: ' .
						self::money($discounts[$id]['price']) .
						', normal price ' .
						self::money($price)
				);
			}

			if (is_array($downloads) && isset($downloads[$id])) {
				$say('p_download', $downloads[$id]);
			}

			$picture = Webguard_Health_Studio_Pictures::path($row['image']);

			if ($picture === '') {
				$say('p_image', 'Main picture: none');
			} elseif (!$h->pictures()->isThere($picture)) {
				if ($h->pictures()->shut($picture)) {
					$work['failed']['p_file'] = 1;
				} else {
					$say(
						'p_file',
						preg_match('~^(https?:)?//~i', $picture) ? 'An address, not a file: ' . $picture : $picture
					);
				}
			}

			if (
				(int) $row['shipping'] &&
				(float) $row['weight'] <= 0 &&
				$byWeight !== '' &&
				is_array($extra) &&
				!$plus[1]
			) {
				$say('p_weight', 'Weight: 0, switched on: ' . $byWeight);
			}

			if (is_array($taxes) && (int) $row['tax_class_id'] && !isset($taxes[(int) $row['tax_class_id']])) {
				$say('p_tax', 'Tax class number ' . (int) $row['tax_class_id']);
			}

			if (strcmp((string) $row['date_available'], $today) > 0) {
				$say('p_future', 'From ' . $row['date_available']);
			}

			// A product of another store only has its address there.
			if (is_array($urls) && !isset($urls[$id]) && (!is_array($stores) || !isset($stores[$id]) || $stores[$id])) {
				$say('p_url', 'Address in the main language: none');
			}
		}
	}

	private function special($say, $rows, $price) {
		$zero = false;
		$high = null;
		$over = null;
		$live = false;

		foreach ($rows as $row) {
			$ended = (int) $row['ended'];
			$live = $live || !$ended;

			if ($ended) {
				$over = $over === null || $row['date_end'] > $over ? $row['date_end'] : $over;
			} elseif ((float) $row['price'] <= 0) {
				// OpenCart takes a special price of 0 in the cart, when it runs.
				$zero = $zero || (int) $row['runs'];
			} elseif ($price > 0 && (float) $row['price'] >= $price) {
				$high = $high === null ? (float) $row['price'] : max($high, (float) $row['price']);
			}
		}

		if ($zero) {
			$say('p_special_zero', 'Special price: 0.00, normal price: ' . self::money($price));
		}

		if ($high !== null) {
			$say('p_special', 'Special price ' . self::money($high) . ', normal price ' . self::money($price));
		}

		if ($over !== null && !$live) {
			$say('p_special_over', 'Ended ' . $over);
		}
	}

	// The tables of options have no index on the product, so each reading goes through all of it. It is read for some
	// thousand products ahead, and kept as long as this request lasts.
	private function window($name, $ids, $read) {
		$from = min($ids);
		$to = max($ids);

		if (count($ids) > 1) {
			if (isset($this->windows[$name]) && $this->windows[$name][0] <= $from && $this->windows[$name][1] >= $to) {
				return $this->windows[$name][2];
			}

			$to = max(
				$to,
				$this->number(
					'SELECT MAX(id) FROM (SELECT product_id AS id FROM ' .
						$this->t('product') .
						' WHERE product_id >= ' .
						(int) $from .
						' ORDER BY product_id LIMIT 3000) x'
				)
			);
		}

		$out = $read('BETWEEN ' . (int) $from . ' AND ' . (int) $to);

		if (count($ids) > 1) {
			$this->windows[$name] = [$from, $to, $out];
		}

		return $out;
	}

	private static function money($value) {
		return number_format((float) $value, 2, '.', ' ');
	}

	// The name of a switched-on shipping method that works by weight.
	private function weightCounts() {
		if ($this->weights === null) {
			$this->weights = '';

			foreach ($this->switchedOn('shipping') as $code) {
				if (
					in_array(
						$code,
						[
							'weight',
							'auspost',
							'ec_ship',
							'fedex',
							'parcelforce_48',
							'royal_mail',
							'ups',
							'usps',
							'usps_oauth'
						],
						true
					)
				) {
					$this->weights = self::human($code);
				}
			}
		}

		return $this->weights;
	}

	private function values($span, $main) {
		$extra = [];
		$values = [];

		foreach (
			$this->rows(
				"SELECT v.product_id, v.product_option_id, v.quantity, v.subtract, v.price > 0 AND v.price_prefix <> '-' AS price, v.weight > 0 AND v.weight_prefix = '+' AS weight, o.option_value_id AS there, d.name FROM " .
					$this->t('product_option_value') .
					' v LEFT JOIN ' .
					$this->t('option_value') .
					' o ON (o.option_value_id = v.option_value_id) LEFT JOIN ' .
					$this->t('option_value_description') .
					' d ON (d.option_value_id = v.option_value_id AND d.language_id = ' .
					(int) $main .
					') WHERE v.product_id ' .
					$span
			)
			as $row
		) {
			$id = (int) $row['product_id'];
			$extra[$id] = [
				max((int) $row['price'], isset($extra[$id]) ? $extra[$id][0] : 0),
				max((int) $row['weight'], isset($extra[$id]) ? $extra[$id][1] : 0)
			];

			// What has no name is not offered.
			if ($row['there'] !== null && $row['name'] !== null) {
				$values[(int) $row['product_option_id']][] = [
					(int) $row['quantity'],
					(int) $row['subtract'],
					$row['name']
				];
			}
		}

		return [$extra, $values];
	}

	// What the product page itself would offer: values with a name, and with stock where stock is counted.
	private function options($span, $main, $values) {
		$out = [];

		foreach (
			$this->rows(
				'SELECT po.product_option_id, po.product_id, po.required, o.type, d.name FROM ' .
					$this->t('product_option') .
					' po JOIN ' .
					$this->t('option') .
					' o ON (o.option_id = po.option_id) JOIN ' .
					$this->t('option_description') .
					' d ON (d.option_id = po.option_id AND d.language_id = ' .
					(int) $main .
					') WHERE po.product_id ' .
					$span .
					" AND o.type IN ('select', 'radio', 'checkbox')"
			)
			as $row
		) {
			$id = (int) $row['product_id'];
			$name = Webguard_Health_Studio::text($row['name']);
			$list = isset($values[(int) $row['product_option_id']]) ? $values[(int) $row['product_option_id']] : [];
			$gone = [];

			foreach ($list as $value) {
				if ($value[1] && $value[0] <= 0) {
					$gone[] = Webguard_Health_Studio::text($value[2]);
				}
			}

			$code = '';

			if ((int) $row['required'] && !$list) {
				$code = 'p_opt_none';
			} elseif ((int) $row['required'] && count($gone) === count($list)) {
				$code = 'p_opt_out';
			} elseif ($gone) {
				$code = 'p_opt_some';
			}

			if ($code !== '') {
				$note =
					$code === 'p_opt_some'
						? $name .
							': ' .
							implode(', ', array_slice($gone, 0, 6)) .
							(count($gone) > 6 ? ' and ' . (count($gone) - 6) . ' more' : '')
						: $name;
				$out[$id][$code] = isset($out[$id][$code]) ? $out[$id][$code] . ', ' . $note : $note;
			}
		}

		return $out;
	}

	// The same model or SKU on several products. A switched-off product counts as the other one.
	// The whole store, so many products at a time.
	public function doublesPart(&$work, $until) {
		$this->work = &$work;

		for ($i = isset($work['more']['i']) ? (int) $work['more']['i'] : 0; $i < 2; $i++) {
			$ready = $this->look($i ? 'p_sku' : 'p_model', function () use ($i, &$work, $until) {
				do {
					$after = $this->doubleRows(
						$i ? 'p_sku' : 'p_model',
						$i ? 'sku' : 'model',
						(int) $work['after'],
						2000,
						null
					);
					$work['after'] = $after;
					$this->h->flush((int) $work['run']);
				} while ($after && microtime(true) < $until);

				return !$after;
			});

			// Null: it broke, and is named so.
			if ($ready === false) {
				$work['more']['i'] = $i;

				return false;
			}

			$work['after'] = 0;
			$work['more']['i'] = $i + 1;

			if (!$i && microtime(true) > $until - 0.4) {
				return false;
			}
		}

		return true;
	}

	// Puts down up to so many and returns the number to go on after, or 0.
	private function doubleRows($code, $field, $after, $limit, $value) {
		$shown = $this->h->shownLanguage();
		$rows = $this->rows(
			'SELECT p.product_id, p.' .
				$field .
				' AS v, p.status, d.name FROM ' .
				$this->t('product') .
				' p JOIN (SELECT ' .
				$field .
				' AS v FROM ' .
				$this->t('product') .
				' WHERE ' .
				$field .
				" <> ''" .
				($value !== null ? ' AND ' . $field . " = '" . $this->db->escape($value) . "'" : '') .
				' GROUP BY ' .
				$field .
				' HAVING COUNT(*) > 1) s ON (s.v = p.' .
				$field .
				') LEFT JOIN ' .
				$this->t('product_description') .
				' d ON (d.product_id = p.product_id AND d.language_id = ' .
				$shown .
				') WHERE p.product_id > ' .
				(int) $after .
				' ORDER BY p.product_id LIMIT ' .
				(int) $limit
		);
		$last = 0;

		foreach ($rows as $row) {
			$last = (int) $row['product_id'];
			$name = Webguard_Health_Studio::text($row['name']);
			$this->h->found(
				$code,
				'product',
				$last,
				'',
				$name !== '' ? $name : 'Product ' . $last,
				Webguard_Health_Studio::text($row['v']),
				!(int) $row['status']
			);
		}

		return count($rows) < $limit ? 0 : $last;
	}

	// One check alone, or one value.
	public function doubles(&$work, $only = null, $alone = '') {
		$this->work = &$work;

		foreach (['p_model' => 'model', 'p_sku' => 'sku'] as $code => $field) {
			if ($alone !== '' && $alone !== $code) {
				continue;
			}

			$this->look($code, function () use ($code, $field, $only, $alone) {
				$this->doubleRows($code, $field, 0, 50000, $only !== null ? $only[$field] : null);

				if ($alone === '') {
					$this->h->flush((int) $this->work['run']);
				}
			});
		}
	}

	// ---- one product again, after it was changed here ----

	public function again($id, $before) {
		$run = $this->h->current();

		if (!$run) {
			return;
		}

		$codes = $this->someAgain([(int) $id]);

		// The model and SKU of before and of now.
		$now = $this->db->query('SELECT model, sku FROM ' . $this->t('product') . ' WHERE product_id = ' . (int) $id)
			->row;

		if ($before && $now && ($before['model'] !== $now['model'] || $before['sku'] !== $now['sku'])) {
			$item = $this->h->table('item');
			$work = ['run' => $run, 'failed' => []];
			$this->db->query(
				'DELETE FROM ' .
					$item .
					' WHERE run_id = ' .
					$run .
					" AND kind = 'product' AND id = " .
					(int) $id .
					" AND code IN ('p_model', 'p_sku')"
			);

			foreach (['p_model' => 'model', 'p_sku' => 'sku'] as $code => $field) {
				if (
					$before[$field] !== '' &&
					$this->number(
						'SELECT COUNT(*) FROM ' .
							$this->t('product') .
							' WHERE ' .
							$field .
							" = '" .
							$this->db->escape($before[$field]) .
							"'"
					) < 2
				) {
					foreach (
						$this->rows(
							'SELECT product_id FROM ' .
								$this->t('product') .
								' WHERE ' .
								$field .
								" = '" .
								$this->db->escape($before[$field]) .
								"'"
						)
						as $row
					) {
						$this->db->query(
							'DELETE FROM ' .
								$item .
								' WHERE run_id = ' .
								$run .
								" AND code = '" .
								$code .
								"' AND kind = 'product' AND id = " .
								(int) $row['product_id']
						);
					}
				}
			}

			$this->doubles($work, $now);
		}

		$codes['p_model'] = $codes['p_sku'] = true;

		foreach (array_keys($codes) as $code) {
			$this->h->recount($run, $code);
		}
	}

	// Up to some hundred products again. Returns the checks whose numbers may have changed.
	public function someAgain($ids) {
		$run = $this->h->current();
		$item = $this->h->table('item');
		$in = implode(',', array_map('intval', $ids));
		$codes = "'" . implode("','", Webguard_Health_Studio::byPart('products')) . "'";
		$work = ['run' => $run, 'failed' => []];
		$touched = [];
		$old = [];

		foreach (
			$this->rows(
				'SELECT code, mark, id, name, note, off, sold, state, since FROM ' .
					$item .
					' WHERE run_id = ' .
					$run .
					" AND kind = 'product' AND id IN (" .
					$in .
					') AND code IN (' .
					$codes .
					')'
			)
			as $row
		) {
			$old[] = $row;
			$touched[$row['code']] = true;
		}

		$rows = $this->productRows('p.product_id IN (' . $in . ') ORDER BY p.product_id');
		$there = [];

		foreach ($rows as $row) {
			$there[(int) $row['product_id']] = true;
		}

		if ($rows) {
			$some = implode(',', array_keys($there));
			$this->db->query(
				'DELETE FROM ' .
					$item .
					' WHERE run_id = ' .
					$run .
					" AND kind = 'product' AND id IN (" .
					$some .
					') AND code IN (' .
					$codes .
					')'
			);
			$this->h->take();
			$this->products($rows, $work);
			$failed = array_keys($work['failed']);
			$found = [];

			foreach ($this->h->take() as $i) {
				if (!in_array($i[0], $failed, true)) {
					$found[] = $i;
					$touched[$i[0]] = true;
				}
			}

			$this->h->put($found);
			$this->h->flush($run);

			foreach ($old as $row) {
				if (!isset($there[(int) $row['id']])) {
					continue;
				}

				// What is right now is kept as gone. What could not be read stays as it was.
				$this->db->query(
					'INSERT IGNORE INTO ' .
						$item .
						' (run_id, code, mark, kind, id, ref, name, note, off, state, since, sold) VALUES (' .
						$run .
						", '" .
						$row['code'] .
						"', '" .
						$row['mark'] .
						"', 'product', " .
						(int) $row['id'] .
						", '', " .
						$this->h->quote($row['name']) .
						', ' .
						$this->h->quote($row['note']) .
						', ' .
						(int) $row['off'] .
						", '" .
						(in_array($row['code'], $failed, true) ? $row['state'] : 'gone') .
						"', '" .
						$row['since'] .
						"', " .
						(int) $row['sold'] .
						')'
				);

				if ($this->db->countAffected() || $row['state'] === 'gone') {
					continue;
				}

				$this->db->query(
					'UPDATE ' .
						$item .
						" SET state = '" .
						$row['state'] .
						"', since = '" .
						$row['since'] .
						"' WHERE run_id = " .
						$run .
						" AND code = '" .
						$row['code'] .
						"' AND mark = '" .
						$row['mark'] .
						"'"
				);
			}
		}

		$lost = array_diff(array_map('intval', $ids), array_keys($there));

		if ($lost) {
			$this->db->query(
				'UPDATE ' .
					$item .
					" SET state = 'gone', note = 'The product was deleted' WHERE run_id = " .
					$run .
					" AND kind = 'product' AND id IN (" .
					implode(',', $lost) .
					')'
			);
		}

		return $touched;
	}
}
