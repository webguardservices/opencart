<?php
/**
 * Mail Studio: emails that go out by themselves. Left cart, welcome, after a purchase, win back, review.
 * Every rule is read again at the moment before an email leaves.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Flows {
	const LATE = 172800; // an email that is later than this is not sent any more
	const LOOK = 259200; // how far back a flow looks for what began since it last ran
	const TESTS = 20; // emails of one test in a day

	private static $kinds = ['cart', 'welcome', 'after', 'back', 'review'];

	private $registry;
	private $core;
	private $flows = null;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public static function kinds() {
		return self::$kinds;
	}

	// ---- what a flow is made of ----

	public static function normal($kind, $in) {
		$in = is_array($in) ? $in : [];
		$number = function ($value, $low, $high, $else) {
			return is_scalar($value) && is_numeric($value) ? max($low, min($high, (int) $value)) : $else;
		};
		$get = function ($key) use ($in) {
			return isset($in[$key]) ? $in[$key] : null;
		};
		$out = [
			'who' => $get('who') === 'buyers' && $kind !== 'welcome' ? 'buyers' : 'news',
			'other' => !empty($in['other']),
			'again' => $number($get('again'), 1, 365, 7),
			'days' => $number($get('days'), 14, 1095, 90),
			'steps' => []
		];
		$steps = isset($in['steps']) && is_array($in['steps']) ? array_slice(array_values($in['steps']), 0, 3) : [];

		foreach ($steps as $i => $step) {
			$step = is_array($step) ? $step : [];
			$c = isset($step['coupon']) && is_array($step['coupon']) ? $step['coupon'] : [];
			$type = isset($c['type']) && $c['type'] === 'F' ? 'F' : 'P';
			$sum = isset($c['sum']) ? Webguard_Mail_Studio::money($c['sum']) : 10;
			$one = [
				'wait' => $number(
					isset($step['wait']) ? $step['wait'] : null,
					$kind === 'cart' && $i === 0 ? 30 : ($i === 0 ? 0 : 60),
					525600,
					$i === 0 ? 60 : 1440
				),
				'coupon' => [
					'on' => !empty($c['on']),
					'type' => $type,
					'sum' => round(max(0, min($type === 'P' ? 100 : 1000000, $sum)), 2),
					'days' => $number(isset($c['days']) ? $c['days'] : null, 1, 365, 14),
					'min' => round(
						max(0, min(1000000, isset($c['min']) ? Webguard_Mail_Studio::money($c['min']) : 0)),
						2
					)
				],
				'mail' => []
			];

			foreach (isset($step['mail']) && is_array($step['mail']) ? $step['mail'] : [] as $language => $mail) {
				if ((int) $language > 0 && is_array($mail) && count($one['mail']) < 60) {
					$one['mail'][(int) $language] = [
						'subject' => Webguard_Mail_Studio::line(isset($mail['subject']) ? $mail['subject'] : '', 150),
						'preview' => Webguard_Mail_Studio::line(isset($mail['preview']) ? $mail['preview'] : '', 150),
						'body' => Webguard_Mail_Studio_Letter::normal(isset($mail['body']) ? $mail['body'] : [], $kind)
					];
				}
			}

			$out['steps'][] = $one;
		}

		if (!$out['steps']) {
			$out['steps'][] = [
				'wait' => 60,
				'coupon' => ['on' => false, 'type' => 'P', 'sum' => 10, 'days' => 14, 'min' => 0],
				'mail' => []
			];
		}

		return $out;
	}

	// The texts a flow begins with, in English.
	public static function begin($kind, $language, $base) {
		$style = ['color' => '#1d6a3f', 'back' => '#eef1ed', 'logo' => true];
		$h = function ($text) {
			return ['type' => 'heading', 'text' => $text, 'align' => 'left'];
		};
		$p = function ($text) {
			return ['type' => 'text', 'text' => $text, 'align' => 'left'];
		};
		$coupon = ['type' => 'coupon'];
		$cart = ['type' => 'cart', 'price' => true];
		$back = function ($text) {
			return ['type' => 'button', 'text' => $text, 'to' => 'cart', 'link' => ''];
		};
		$shop = function ($text) use ($base) {
			return ['type' => 'button', 'text' => $text, 'link' => $base];
		};
		$all = [
			'cart' => [
				[
					60,
					'You left something in your cart',
					[
						$h('You left something in your cart'),
						$p("Hello {name},\n\nthese products are still in your cart at {store}."),
						$cart,
						$back('Back to the cart')
					]
				],
				[
					1440,
					'Still thinking about it?',
					[
						$h('Your cart from {store}'),
						$p(
							"Hello {name},\n\nyour products are still waiting. If something was not clear, just reply to this email."
						),
						$cart,
						$coupon,
						$back('Back to the cart')
					]
				],
				[
					4320,
					'Your cart is still here',
					[
						$h('Your cart is still here'),
						$p("Hello {name},\n\nthese products are still in your cart at {store}."),
						$cart,
						$coupon,
						$back('Back to the cart')
					]
				]
			],
			'welcome' => [
				[
					0,
					'Welcome to {store}',
					[
						$h('Welcome, {name}'),
						$p('Thank you for signing up. You will hear from us when there is something new.'),
						$coupon,
						$shop('Visit the store')
					]
				]
			],
			'after' => [
				[
					4320,
					'Thank you for your order',
					[
						$h('Thank you, {name}'),
						$p(
							'Thank you for ordering at {store}. If anything is not as it should be, just reply to this email.'
						),
						['type' => 'order', 'button' => ''],
						$coupon,
						$shop('Visit the store')
					]
				]
			],
			'back' => [
				[
					0,
					'It has been a while',
					[
						$h('It has been a while'),
						$p(
							"Hello {name},\n\nyour last order at {store} was a while ago. Have a look at what is there now."
						),
						$coupon,
						$shop('Visit the store')
					]
				]
			],
			'review' => [
				[
					20160,
					'How do you like it?',
					[
						$h('How do you like it?'),
						$p(
							"Hello {name},\n\nyou bought this at {store}. Other customers would like to read what you think of it."
						),
						['type' => 'order', 'button' => 'Write a review']
					]
				]
			]
		];
		$steps = [];

		foreach ($all[$kind] as $i => $one) {
			// The second and third email about a cart are there to be added, not to be there unasked.
			if ($kind === 'cart' && $i > 0) {
				continue;
			}

			$steps[] = [
				'wait' => $one[0],
				'coupon' => ['on' => false],
				'mail' => [
					$language => [
						'subject' => $one[1],
						'preview' => '',
						'body' => ['blocks' => $one[2], 'style' => $style]
					]
				]
			];
		}

		return [
			'body' => self::normal($kind, ['steps' => $steps]),
			'more' =>
				$kind === 'cart'
					? array_map(function ($one) use ($kind, $language, $style) {
						$made = Webguard_Mail_Studio_Flows::normal($kind, [
							'steps' => [
								[],
								[
									'wait' => $one[0],
									'mail' => [
										$language => [
											'subject' => $one[1],
											'preview' => '',
											'body' => ['blocks' => $one[2], 'style' => $style]
										]
									]
								]
							]
						]);

						return $made['steps'][1];
					}, array_slice($all['cart'], 1))
					: []
		];
	}

	public function all() {
		if ($this->flows === null) {
			$this->flows = [];

			foreach ($this->db->query('SELECT * FROM ' . $this->core->table('flow'))->rows as $row) {
				if (in_array($row['kind'], self::$kinds, true)) {
					$this->flows[$row['kind']] = [
						'id' => (int) $row['flow_id'],
						'kind' => $row['kind'],
						'status' => $row['status'],
						'since' => (int) $row['since'],
						'rev' => (int) $row['rev'],
						'body' => self::normal($row['kind'], json_decode($row['body'], true))
					];
				}
			}
		}

		return $this->flows;
	}

	public function flow($kind) {
		$all = $this->all();

		return is_string($kind) && isset($all[$kind]) ? $all[$kind] : null;
	}

	public function byId($id) {
		foreach ($this->all() as $flow) {
			if ($flow['id'] === (int) $id) {
				return $flow;
			}
		}

		return null;
	}

	// $rev: the one the page has seen, so that a second window does not write over the first. -1: whatever it is.
	public function save($flow, $body, $rev = -1) {
		$this->db->query(
			'UPDATE ' .
				$this->core->table('flow') .
				" SET body = '" .
				$this->db->escape(json_encode(self::normal($flow['kind'], $body))) .
				"', rev = rev + 1, changed = " .
				time() .
				' WHERE flow_id = ' .
				$flow['id'] .
				($rev >= 0 ? ' AND rev = ' . (int) $rev : '')
		);
		$this->flows = null;

		return $this->db->countAffected() > 0;
	}

	// Switching on begins at this moment: what happened before stays without an email.
	public function status($flow, $status) {
		$this->db->query(
			'UPDATE ' .
				$this->core->table('run') .
				" SET status = 'stopped', reason = 'off', changed = " .
				time() .
				' WHERE flow_id = ' .
				$flow['id'] .
				" AND status = 'wait'" .
				($status === $flow['status'] ? ' AND 0' : '')
		);

		if ($status === 'on') {
			$this->db->query(
				'DELETE FROM ' . $this->core->table('send') . ' WHERE flow_id = ' . $flow['id'] . ' AND test = 1'
			);
			$this->db->query(
				'DELETE FROM ' . $this->core->table('run') . ' WHERE flow_id = ' . $flow['id'] . ' AND test = 1'
			);
		}

		$this->db->query(
			'UPDATE ' .
				$this->core->table('flow') .
				" SET status = '" .
				$this->db->escape($status) .
				"', since = " .
				time() .
				' WHERE flow_id = ' .
				$flow['id'] .
				" AND status <> '" .
				$this->db->escape($status) .
				"'"
		);
		$this->flows = null;
	}

	// The text of a step for a language, or the text in the language of the store. The whole email is in the language of
	// its text: the words at the end and the names of products as well.
	public function mail($step, $language, $store = 0) {
		foreach (
			array_merge(
				[$language, $this->core->language(0, $store), $this->core->language(0)],
				array_keys($step['mail'])
			)
			as $id
		) {
			if (
				isset($step['mail'][$id]) &&
				$step['mail'][$id]['subject'] !== '' &&
				$step['mail'][$id]['body']['blocks']
			) {
				return $step['mail'][$id] + ['language' => (int) $id];
			}
		}

		return null;
	}

	// The text for one person. A customer's own choice of language comes before the one of the order.
	public function mailFor($flow, $step, $one, $f) {
		$language = $one['language_id'];

		foreach (isset($f['customer'][$one['email']]) ? $f['customer'][$one['email']] : [] as $c) {
			if ((int) $c['customer_id'] === $one['customer_id']) {
				$language = (int) $c['language_id'];
			}
		}

		return $this->mail($step, $this->core->language($language, $one['store_id']), $one['store_id']);
	}

	public function finished($flow) {
		foreach ($flow['body']['steps'] as $step) {
			if (!$this->mail($step, 0)) {
				return false;
			}
		}

		return true;
	}

	// ---- other systems ----

	// What else in this store may write to people about their carts. Read from the names of what is installed.
	public function others() {
		$out = [];
		$like =
			'/abandon|(left|lost|saved|forgotten)[_ -]?cart|cart[_ -]?(remind|recover|rescue|save)|(recover|remind|rescue)[a-z_ -]*cart|klaviyo|omnisend|mailchimp|sendinblue|brevo|getresponse|mailerlite|activecampaign|retainful|sendpulse|unisender|esputnik/i';
		$look = [
			['SELECT `code` AS name FROM ' . $this->core->own('extension') . ' LIMIT 2000', 'extension'],
			[
				"SELECT CONCAT(`code`, ' ', action) AS name FROM " .
				$this->core->own('event') .
				' WHERE status = 1 LIMIT 2000',
				'event'
			],
			['SELECT name FROM ' . $this->core->own('modification') . ' WHERE status = 1 LIMIT 2000', 'modification']
		];

		foreach ($look as $one) {
			try {
				foreach ($this->db->query($one[0])->rows as $row) {
					$name = Webguard_Mail_Studio::line($row['name'], 100);

					if (preg_match($like, $name) && stripos($name, 'webguard') === false) {
						$out[strtolower($name)] = ['name' => $name, 'where' => $one[1]];
					}
				}
			} catch (\Throwable $problem) {
				// That list is not there in this store.
			}
		}

		return array_slice(array_values($out), 0, 20);
	}

	// ---- facts ----

	private function quoted($list) {
		$out = [];

		foreach ($list as $value) {
			$out[] = "'" . $this->db->escape($value) . "'";
		}

		return implode(',', $out);
	}

	// Everything the rules ask about these addresses, read at once and fresh.
	public function facts($emails) {
		$out = ['sub' => [], 'customer' => [], 'order' => [], 'never' => [], 'last' => []];
		$emails = array_values(array_unique(array_filter($emails, 'strlen')));

		if (!$emails) {
			return $out;
		}

		$in = $this->quoted($emails);
		$known = new Webguard_Mail_Studio_Known($this->registry);

		// Without it nobody would be found who bought or said no, so it is not done at all.
		if (!$known->ready()) {
			throw new \Exception('reading');
		}

		foreach (
			$this->db->query('SELECT * FROM ' . $this->core->table('subscriber') . ' WHERE email IN (' . $in . ')')
				->rows
			as $row
		) {
			$out['sub'][$row['email']] = $row;
		}

		foreach (
			$this->db->query(
				'SELECT customer_id, email, firstname, status, newsletter, store_id, language_id, customer_group_id FROM ' .
					$this->core->own('customer') .
					' WHERE customer_id IN (' .
					$known->ids('c', $emails) .
					') ORDER BY customer_id DESC'
			)->rows
			as $row
		) {
			$out['customer'][Webguard_Mail_Studio::low($row['email'])][] = $row;
		}

		foreach (
			$this->db->query(
				'SELECT order_id, email, customer_id, firstname, store_id, language_id, customer_group_id, order_status_id, total, TIMESTAMPDIFF(SECOND, date_added, NOW()) AS age FROM ' .
					$this->core->own('order') .
					' WHERE order_status_id > 0 AND order_id IN (' .
					$known->ids('o', $emails) .
					') ORDER BY order_id DESC LIMIT 20000'
			)->rows
			as $row
		) {
			$out['order'][Webguard_Mail_Studio::low($row['email'])][] = $row;
		}

		$marks = [];

		foreach ($emails as $email) {
			$marks[$this->core->fingerprint($email)] = $email;
		}

		foreach (
			$this->db->query(
				'SELECT mark FROM ' .
					$this->core->table('never') .
					' WHERE mark IN (' .
					$this->quoted(array_keys($marks)) .
					')'
			)->rows
			as $row
		) {
			$out['never'][$marks[$row['mark']]] = true;
		}

		foreach (
			$this->db->query(
				'SELECT email, MAX(`at`) AS last FROM ' .
					$this->core->table('send') .
					" WHERE test = 0 AND status IN ('sent', 'going', 'unsure') AND email IN (" .
					$in .
					') GROUP BY email'
			)->rows
			as $row
		) {
			$out['last'][$row['email']] = (int) $row['last'];
		}

		return $out;
	}

	// What is in the cart of a customer, and whether it can be bought now.
	public function cart($customer, $store) {
		$out = ['rows' => 0, 'items' => [], 'age' => null, 'top' => 0];
		$sold = (bool) $this->config->get('config_stock_checkout');

		foreach (
			$this->db->query(
				'SELECT c.cart_id, c.product_id, c.quantity, c.`option`, TIMESTAMPDIFF(SECOND, c.date_added, NOW()) AS age, p.status, p.subtract, p.quantity AS stock, (p.date_available <= NOW()) AS begun, ts.product_id AS here FROM ' .
					$this->core->own('cart') .
					' c LEFT JOIN ' .
					$this->core->own('product') .
					' p ON (p.product_id = c.product_id) LEFT JOIN ' .
					$this->core->own('product_to_store') .
					' ts ON (ts.product_id = c.product_id AND ts.store_id = ' .
					(int) $store .
					') WHERE c.api_id = 0 AND c.customer_id = ' .
					(int) $customer .
					' AND c.quantity > 0 ORDER BY c.cart_id DESC LIMIT 100'
			)->rows
			as $row
		) {
			$out['rows']++;
			$out['age'] = $out['age'] === null ? (int) $row['age'] : min($out['age'], (int) $row['age']);
			$out['top'] = max($out['top'], (int) $row['cart_id']);
			$options = json_decode((string) $row['option'], true);
			$ok =
				$row['status'] &&
				$row['begun'] &&
				$row['here'] !== null &&
				($sold || !$row['subtract'] || (int) $row['stock'] > 0);

			if ($ok && !$sold && is_array($options) && $options) {
				$values = [];

				foreach ($options as $option => $value) {
					foreach (is_array($value) ? $value : [$value] as $v) {
						if (is_scalar($v) && ctype_digit((string) $v)) {
							$values[] =
								'(product_option_id = ' .
								(int) $option .
								' AND product_option_value_id = ' .
								(int) $v .
								')';
						}
					}
				}

				$ok =
					!$values ||
					!$this->db->query(
						'SELECT product_option_value_id FROM ' .
							$this->core->own('product_option_value') .
							' WHERE product_id = ' .
							(int) $row['product_id'] .
							' AND subtract = 1 AND quantity <= 0 AND (' .
							implode(' OR ', $values) .
							') LIMIT 1'
					)->num_rows;
			}

			if ($ok) {
				$out['items'][] = [
					'id' => (int) $row['product_id'],
					'times' => (int) $row['quantity'],
					'options' => is_array($options) && (bool) $options
				];
			}
		}

		return $out;
	}

	// The products of an order that are still sold. For a review also without those this customer already reviewed.
	private function bought($order, $customer, $store, $review) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT op.product_id, SUM(op.quantity) AS n FROM ' .
					$this->core->own('order_product') .
					' op JOIN ' .
					$this->core->own('product') .
					' p ON (p.product_id = op.product_id AND p.status = 1) JOIN ' .
					$this->core->own('product_to_store') .
					' ts ON (ts.product_id = op.product_id AND ts.store_id = ' .
					(int) $store .
					')' .
					($review && (int) $customer
						? ' LEFT JOIN ' .
							$this->core->own('review') .
							' r ON (r.product_id = op.product_id AND r.customer_id = ' .
							(int) $customer .
							')'
						: '') .
					' WHERE op.order_id = ' .
					(int) $order .
					($review && (int) $customer ? ' AND r.review_id IS NULL' : '') .
					' GROUP BY op.product_id LIMIT 12'
			)->rows
			as $row
		) {
			$out[] = ['id' => (int) $row['product_id'], 'times' => (int) $row['n'], 'options' => false];
		}

		return $out;
	}

	// ---- who comes in ----

	// People a flow is about, with the moment it began for them between $from and $to seconds ago. The newest first.
	// $copy: the copy of the orders says where to look, for a large store and a long time.
	public function candidates($flow, $from, $to, $limit, $copy = false) {
		$from = (int) $from;
		$to = (int) $to;
		$limit = (int) $limit;
		$kind = $flow['kind'];
		$out = [];

		if ($kind === 'cart') {
			$rows = $this->db->query(
				'SELECT c.customer_id, MAX(c.cart_id) AS top, MIN(TIMESTAMPDIFF(SECOND, c.date_added, NOW())) AS age FROM ' .
					$this->core->own('cart') .
					' c WHERE c.api_id = 0 AND c.customer_id > 0 GROUP BY c.customer_id HAVING age BETWEEN ' .
					$to .
					' AND ' .
					$from .
					' ORDER BY age LIMIT ' .
					$limit
			)->rows;
			$ids = [];

			foreach ($rows as $row) {
				$ids[(int) $row['customer_id']] = $row;
			}

			if ($ids) {
				foreach (
					$this->db->query(
						'SELECT customer_id, email, firstname, store_id, language_id, customer_group_id FROM ' .
							$this->core->own('customer') .
							' WHERE customer_id IN (' .
							implode(',', array_keys($ids)) .
							')'
					)->rows
					as $c
				) {
					$one = $ids[(int) $c['customer_id']];
					$out[] = [
						'email' => $c['email'],
						'name' => $c['firstname'],
						'customer_id' => (int) $c['customer_id'],
						'order_id' => 0,
						'store_id' => (int) $c['store_id'],
						'language_id' => (int) $c['language_id'],
						'group' => (int) $c['customer_group_id'],
						'ref' => 'c' . $one['top'],
						'age' => (int) $one['age']
					];
				}
			}
		} elseif ($kind === 'welcome') {
			foreach (
				$this->db->query(
					'SELECT email, name, store_id, language_id, confirmed FROM ' .
						$this->core->table('subscriber') .
						" WHERE status = 'active' AND source = 'store' AND confirmed BETWEEN '" .
						date('Y-m-d H:i:s', time() - $from) .
						"' AND '" .
						date('Y-m-d H:i:s', time() - $to) .
						"' ORDER BY confirmed DESC LIMIT " .
						$limit
				)->rows
				as $row
			) {
				$out[] = [
					'email' => $row['email'],
					'name' => Webguard_Mail_Studio::unpack($row['name']),
					'customer_id' => 0,
					'order_id' => 0,
					'store_id' => (int) $row['store_id'],
					'language_id' => (int) $row['language_id'],
					'group' => 0,
					'ref' => 'w',
					'age' => time() - strtotime($row['confirmed'])
				];
			}

			foreach (
				$this->db->query(
					'SELECT customer_id, email, firstname, store_id, language_id, customer_group_id, TIMESTAMPDIFF(SECOND, date_added, NOW()) AS age FROM ' .
						$this->core->own('customer') .
						' WHERE newsletter = 1 AND status = 1 AND TIMESTAMPDIFF(SECOND, date_added, NOW()) BETWEEN ' .
						$to .
						' AND ' .
						$from .
						' ORDER BY customer_id DESC LIMIT ' .
						$limit
				)->rows
				as $row
			) {
				$out[] = [
					'email' => $row['email'],
					'name' => $row['firstname'],
					'customer_id' => (int) $row['customer_id'],
					'order_id' => 0,
					'store_id' => (int) $row['store_id'],
					'language_id' => (int) $row['language_id'],
					'group' => (int) $row['customer_group_id'],
					'ref' => 'w',
					'age' => (int) $row['age']
				];
			}
		} else {
			$shift = $kind === 'back' ? $flow['body']['days'] * 86400 : 0;
			$where =
				' WHERE o.order_status_id IN (' .
				$this->core->stateIds('bought') .
				') AND o.date_added BETWEEN DATE_SUB(NOW(), INTERVAL ' .
				($from + $shift) .
				' SECOND) AND DATE_SUB(NOW(), INTERVAL ' .
				($to + $shift) .
				' SECOND)';
			$sql =
				'SELECT o.order_id, o.email, o.firstname, o.customer_id, o.store_id, o.language_id, o.customer_group_id, TIMESTAMPDIFF(SECOND, o.date_added, NOW()) AS age FROM ' .
				($copy
					? $this->core->table('order') .
						' k JOIN ' .
						$this->core->own('order') .
						' o ON (o.order_id = k.order_id)' .
						$where .
						' AND k.at BETWEEN DATE_SUB(NOW(), INTERVAL ' .
						($from + $shift) .
						' SECOND) AND DATE_SUB(NOW(), INTERVAL ' .
						($to + $shift) .
						' SECOND)'
					: $this->core->own('order') . ' o' . $where) .
				' ORDER BY o.order_id DESC LIMIT ' .
				$limit;

			foreach ($this->db->query($sql)->rows as $row) {
				$out[] = [
					'email' => $row['email'],
					'name' => $row['firstname'],
					'customer_id' => (int) $row['customer_id'],
					'order_id' => (int) $row['order_id'],
					'store_id' => (int) $row['store_id'],
					'language_id' => (int) $row['language_id'],
					'group' => (int) $row['customer_group_id'],
					'ref' => ($kind === 'back' ? 'b' : 'o') . $row['order_id'],
					'age' => (int) $row['age'] - $shift
				];
			}
		}

		// One address is one person, whatever the case of its letters and however many accounts it has.
		$one = [];

		foreach ($out as $row) {
			$row['email'] = Webguard_Mail_Studio::low($row['email']);
			$row['name'] = Webguard_Mail_Studio::line(Webguard_Mail_Studio::plain($row['name']), 64);
			$key = $kind === 'after' || $kind === 'review' ? $row['email'] . '|' . $row['ref'] : $row['email'];

			if ($row['email'] !== '' && (!isset($one[$key]) || $one[$key]['age'] > $row['age'])) {
				$one[$key] = $row;
			}
		}

		usort($one, function ($a, $b) {
			return $a['age'] - $b['age'];
		});

		return array_values($one);
	}

	// ---- the rules ----

	private function subscribed($email, $f) {
		$sub = isset($f['sub'][$email]) ? $f['sub'][$email] : null;
		$ticked = false;

		foreach (isset($f['customer'][$email]) ? $f['customer'][$email] : [] as $c) {
			$ticked = $ticked || ($c['newsletter'] && $c['status']);
		}

		if ($sub && $sub['status'] === 'active') {
			return $sub['source'] !== 'customers' || $ticked;
		}

		return $ticked && (!$sub || $sub['status'] !== 'out');
	}

	private function state($order, $states) {
		return isset($states[(int) $order['order_status_id']]) ? $states[(int) $order['order_status_id']] : '';
	}

	// Why this person gets no email of this flow, or ''. $began: seconds since it began for this person.
	public function why($flow, $one, $f, $past = false) {
		$email = $one['email'];
		$kind = $flow['kind'];
		$sub = isset($f['sub'][$email]) ? $f['sub'][$email] : null;
		$states = $this->core->states();
		$customers = isset($f['customer'][$email]) ? $f['customer'][$email] : [];
		$orders = isset($f['order'][$email]) ? $f['order'][$email] : [];

		if (($sub && $sub['status'] === 'out') || isset($f['never'][$email])) {
			return 'out';
		}

		if ($this->core->wrong($email)) {
			return 'wrong';
		}

		if ($sub && $sub['bad']) {
			return 'bad';
		}

		// A customer who was deleted, switched off, or goes by another address now.
		if ($one['customer_id']) {
			$there = false;

			foreach ($customers as $c) {
				$there = $there || ((int) $c['customer_id'] === $one['customer_id'] && $c['status']);
			}

			if (!$there) {
				return 'gone';
			}
		} elseif ($customers && !array_filter(array_column($customers, 'status'))) {
			return 'gone';
		}

		$bought = false;

		foreach ($orders as $o) {
			$bought = $bought || $this->state($o, $states) === 'bought';
		}

		// The order this is about has to count still.
		if ($kind === 'after' || $kind === 'review') {
			$still = false;

			foreach ($orders as $o) {
				$still =
					$still || ((int) $o['order_id'] === $one['order_id'] && $this->state($o, $states) === 'bought');
			}

			if (!$still) {
				return 'state';
			}
		}

		if (!$this->subscribed($email, $f) && !($flow['body']['who'] === 'buyers' && $bought)) {
			return 'consent';
		}

		// A failed, canceled or fraud order ends mail, unless this person signed up in the store or was added by the owner.
		if (
			$orders &&
			$this->state($orders[0], $states) === 'stop' &&
			!($sub && $sub['status'] === 'active' && $sub['source'] !== 'customers')
		) {
			return 'order';
		}

		if ($kind === 'cart') {
			$cart = $this->cart($one['customer_id'], $one['store_id']);

			if (!$cart['rows']) {
				return 'empty';
			}

			// Bought meanwhile, also as a guest with the same address.
			foreach ($orders as $o) {
				if ((int) $o['age'] <= $cart['age'] && $this->state($o, $states) !== 'stop') {
					return 'bought';
				}
			}

			if (!$cart['items']) {
				return 'product';
			}
		} elseif ($kind === 'back') {
			foreach ($orders as $o) {
				if ((int) $o['order_id'] > $one['order_id'] && $this->state($o, $states) !== 'stop') {
					// For what would have been, an order after the email does not count.
					if (!$past || (int) $o['age'] > $one['age']) {
						return 'bought';
					}
				}
			}
		} elseif ($kind === 'after' || $kind === 'review') {
			if ($kind === 'review') {
				if (!$this->config->get('config_review_status')) {
					return 'reviews';
				}

				if (!$this->bought($one['order_id'], $one['customer_id'], $one['store_id'], true)) {
					return $this->bought($one['order_id'], 0, $one['store_id'], false) ? 'reviewed' : 'product';
				}
			} elseif (!$this->bought($one['order_id'], 0, $one['store_id'], false)) {
				return 'product';
			}
		}

		return '';
	}

	// ---- running ----

	// Takes in what began since the last time. Returns how many came in.
	public function enter() {
		$n = 0;

		foreach ($this->all() as $flow) {
			if (
				($flow['status'] !== 'on' && $flow['status'] !== 'test') ||
				($flow['kind'] === 'review' && !$this->config->get('config_review_status'))
			) {
				continue;
			}

			$test = $flow['status'] === 'test';
			$since = max(0, time() - $flow['since']);
			$rows = $this->candidates($flow, min(self::LOOK, $since), 0, 500);
			$f = $this->facts(array_column($rows, 'email'));
			$table = $this->core->table('run');

			$known = [];
			$ids = [];

			foreach ($f['sub'] as $sub) {
				$ids[] = (int) $sub['subscriber_id'];
			}

			foreach (
				$ids
					? $this->db->query(
						'SELECT subscriber_id, ref, status, began FROM ' .
							$table .
							' WHERE flow_id = ' .
							$flow['id'] .
							' AND test = ' .
							(int) $test .
							' AND subscriber_id IN (' .
							implode(',', $ids) .
							') ORDER BY run_id'
					)->rows
					: []
				as $row
			) {
				$known[(int) $row['subscriber_id']]['last'] = $row;
				$known[(int) $row['subscriber_id']]['refs'][$row['ref']] = true;
			}

			// One cart is mailed to one address, also when its owner goes by another one now.
			$carts = [];

			if ($flow['kind'] === 'cart' && $rows) {
				$refs = [];

				foreach ($rows as $one) {
					$refs[] = ($test ? 't' : '') . $one['ref'];
				}

				foreach (
					$this->db->query(
						'SELECT ref FROM ' .
							$table .
							' WHERE flow_id = ' .
							$flow['id'] .
							' AND ref IN (' .
							$this->quoted($refs) .
							')'
					)->rows
					as $row
				) {
					$carts[$row['ref']] = true;
				}
			}

			foreach ($rows as $one) {
				$ref = ($test ? 't' : '') . $one['ref'];

				if (isset($carts[$ref])) {
					continue;
				}

				$person = isset($f['sub'][$one['email']]) ? $f['sub'][$one['email']] : null;
				$had =
					$person && isset($known[(int) $person['subscriber_id']])
						? $known[(int) $person['subscriber_id']]
						: null;

				if ($had) {
					$ago = time() - (int) $had['last']['began'];

					// Not two at a time, and not about a cart this person was already written about.
					if (
						isset($had['refs'][$ref]) ||
						$had['last']['status'] === 'wait' ||
						$flow['kind'] === 'welcome' ||
						($flow['kind'] === 'cart' && ($ago < $flow['body']['again'] * 86400 || $one['age'] >= $ago)) ||
						($flow['kind'] === 'back' && $ago < 30 * 86400)
					) {
						continue;
					}
				}

				if ($this->why($flow, $one, $f) !== '') {
					continue;
				}

				$person = $person
					? $person
					: $this->core->known($one['email'], $one['name'], $one['language_id'], $one['store_id']);

				if (!$person) {
					continue;
				}

				$id = (int) $person['subscriber_id'];
				// The next one of the same address in this round finds it here.
				$f['sub'][$one['email']] = $person;
				$known[$id] = ['last' => ['began' => time(), 'status' => 'wait'], 'refs' => [$ref => true]];
				$due = time() - $one['age'] + $flow['body']['steps'][0]['wait'] * 60;
				$this->db->query(
					'INSERT IGNORE INTO ' .
						$table .
						' SET flow_id = ' .
						$flow['id'] .
						', subscriber_id = ' .
						$id .
						", ref = '" .
						$this->db->escape($ref) .
						"', test = " .
						(int) $test .
						', customer_id = ' .
						$one['customer_id'] .
						', order_id = ' .
						$one['order_id'] .
						', store_id = ' .
						$one['store_id'] .
						', language_id = ' .
						$one['language_id'] .
						', step = 0, due = ' .
						max(time(), $due) .
						", status = 'wait', reason = '', began = " .
						time() .
						', changed = ' .
						time() .
						", coupon = ''"
				);
				$n += $this->db->countAffected() > 0 ? 1 : 0;
			}
		}

		return $n;
	}

	public function stop($run, $reason) {
		$this->db->query(
			'UPDATE ' .
				$this->core->table('run') .
				" SET status = 'stopped', reason = '" .
				$this->db->escape($reason) .
				"', changed = " .
				time() .
				' WHERE run_id = ' .
				(int) $run['run_id'] .
				" AND status = 'wait'"
		);
	}

	public function later($run, $due) {
		$this->db->query(
			'UPDATE ' .
				$this->core->table('run') .
				' SET due = ' .
				(int) $due .
				', changed = ' .
				time() .
				' WHERE run_id = ' .
				(int) $run['run_id'] .
				" AND status = 'wait' AND step = " .
				(int) $run['step']
		);
	}

	public function advance($run, $flow) {
		$next = (int) $run['step'] + 1;
		$more = isset($flow['body']['steps'][$next]);
		$this->db->query(
			'UPDATE ' .
				$this->core->table('run') .
				' SET step = ' .
				$next .
				', due = ' .
				(time() + ($more ? $flow['body']['steps'][$next]['wait'] * 60 : 0)) .
				", status = '" .
				($more ? 'wait' : 'done') .
				"', changed = " .
				time() .
				' WHERE run_id = ' .
				(int) $run['run_id'] .
				' AND step = ' .
				(int) $run['step'] .
				" AND status = 'wait'"
		);
	}

	// The person of a run as the rules see them.
	public function one($run, $person) {
		return [
			'email' => $person['email'],
			'name' => Webguard_Mail_Studio::unpack($person['name']),
			'customer_id' => (int) $run['customer_id'],
			'order_id' => (int) $run['order_id'],
			'store_id' => (int) $run['store_id'],
			'language_id' => (int) $run['language_id'],
			'group' => 0,
			'ref' => (string) $run['ref'],
			'age' => time() - (int) $run['began']
		];
	}

	// What stands in the email for this person.
	public function letterAbout($flow, $one, $f, $token) {
		$more = [
			'name' => $one['name'],
			'token' => $token,
			'store_id' => $one['store_id'],
			'language_id' => $one['language_id'],
			'customer' => $one['customer_id'],
			'review' => $flow['kind'] === 'review'
		];

		foreach (isset($f['customer'][$one['email']]) ? $f['customer'][$one['email']] : [] as $c) {
			if ((int) $c['customer_id'] === $one['customer_id']) {
				$more['name'] = Webguard_Mail_Studio::plain($c['firstname']);
				$more['group'] = (int) $c['customer_group_id'];
				$more['language_id'] = (int) $c['language_id'];
			}
		}

		if ($flow['kind'] === 'cart') {
			$cart = $this->cart($one['customer_id'], $one['store_id']);
			$more['cart'] = $cart['items'];
			$more['why'] = 'why_cart';
		} elseif ($flow['kind'] === 'after' || $flow['kind'] === 'review') {
			$more['order'] = $this->bought(
				$one['order_id'],
				$one['customer_id'],
				$one['store_id'],
				$flow['kind'] === 'review'
			);
			$more['why'] = 'why_order';
		} elseif ($flow['kind'] === 'back') {
			$more['why'] = 'why_customer';
		}

		// The name on the order this is about, where one address is used by more than one person.
		if ($one['order_id']) {
			foreach (isset($f['order'][$one['email']]) ? $f['order'][$one['email']] : [] as $o) {
				if ((int) $o['order_id'] === $one['order_id'] && !$one['customer_id']) {
					$more['name'] = Webguard_Mail_Studio::plain($o['firstname']);
				}
			}
		}

		if ($more['name'] === '') {
			foreach (isset($f['order'][$one['email']]) ? $f['order'][$one['email']] : [] as $o) {
				$more['name'] = Webguard_Mail_Studio::plain($o['firstname']);
				break;
			}
		}

		return $more;
	}

	// ---- coupons ----

	private function couponWhat($c, $letter, $store) {
		return $c['type'] === 'P'
			? rtrim(rtrim(number_format($c['sum'], 2, '.', ''), '0'), '.') . '%'
			: $letter->sum($c['sum'], $store['currency']);
	}

	// A coupon that is only shown, for previews and tests.
	public function sampleCoupon($step, $letter, $store) {
		return $step['coupon']['on']
			? [
				'code' => 'EXAMPLE',
				'what' => $this->couponWhat($step['coupon'], $letter, $store),
				'until' => date('Y-m-d', time() + $step['coupon']['days'] * 86400)
			]
			: null;
	}

	// One coupon for one person, for one use. The second email of a run names the same one while it is good.
	public function coupon($flow, $run, $step, $letter, $store) {
		$c = $step['coupon'];

		if (!$c['on'] || $c['sum'] <= 0) {
			return null;
		}

		$table = $this->core->own('coupon');

		if ((string) $run['coupon'] !== '') {
			$old = $this->db->query(
				'SELECT c.`code`, c.date_end, c.type, c.discount, (SELECT COUNT(*) FROM ' .
					$this->core->own('coupon_history') .
					' h WHERE h.coupon_id = c.coupon_id) AS used FROM ' .
					$table .
					" c WHERE c.`code` = '" .
					$this->db->escape($run['coupon']) .
					"' AND c.status = 1 AND c.date_end > CURDATE()"
			)->row;

			// Who has used it gets no second one for the same cart.
			if ($old && (int) $old['used']) {
				return null;
			}

			if ($old) {
				return [
					'code' => $old['code'],
					'what' => $this->couponWhat(
						['type' => $old['type'], 'sum' => (float) $old['discount']],
						$letter,
						$store
					),
					'until' => date('Y-m-d', strtotime($old['date_end']) - 43200)
				];
			}
		}

		// One that this person has from this flow and did not use is named again, so that nobody collects them.
		$have = $this->db->query(
			'SELECT c.`code`, c.date_end, c.type, c.discount FROM ' .
				$this->core->table('run') .
				' r JOIN ' .
				$table .
				' c ON (c.`code` = CONVERT(r.coupon USING utf8)) WHERE r.subscriber_id = ' .
				(int) $run['subscriber_id'] .
				' AND r.flow_id = ' .
				(int) $flow['id'] .
				" AND r.coupon <> '' AND c.status = 1 AND c.type = '" .
				$c['type'] .
				"' AND c.discount = " .
				number_format($c['sum'], 4, '.', '') .
				' AND c.total = ' .
				number_format($c['min'], 4, '.', '') .
				' AND c.date_end > DATE_ADD(CURDATE(), INTERVAL 2 DAY) AND NOT EXISTS (SELECT 1 FROM ' .
				$this->core->own('coupon_history') .
				' h WHERE h.coupon_id = c.coupon_id) ORDER BY c.date_end DESC LIMIT 1'
		)->row;

		if ($have) {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('run') .
					" SET coupon = '" .
					$this->db->escape($have['code']) .
					"' WHERE run_id = " .
					(int) $run['run_id']
			);

			return [
				'code' => $have['code'],
				'what' => $this->couponWhat($c, $letter, $store),
				'until' => date('Y-m-d', strtotime($have['date_end']) - 43200)
			];
		}

		$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

		for ($try = 0; $try < 5; $try++) {
			$code = '';

			for ($i = 0; $i < 12; $i++) {
				$code .= $letters[random_int(0, strlen($letters) - 1)];
			}

			if (
				!$this->db->query('SELECT coupon_id FROM ' . $table . " WHERE `code` = '" . $code . "' LIMIT 1")
					->num_rows
			) {
				break;
			}
		}

		// OpenCart ends a coupon at the beginning of its last day, so that day is the one after.
		$this->db->query(
			'INSERT INTO ' .
				$table .
				" SET name = '" .
				$this->db->escape('Mail, ' . $flow['kind']) .
				"', `code` = '" .
				$code .
				"', type = '" .
				$c['type'] .
				"', discount = " .
				number_format($c['sum'], 4, '.', '') .
				', logged = 0, shipping = 0, total = ' .
				number_format($c['min'], 4, '.', '') .
				', date_start = CURDATE(), date_end = DATE_ADD(CURDATE(), INTERVAL ' .
				($c['days'] + 1) .
				' DAY), uses_total = 1, uses_customer = 1, status = 1, date_added = NOW()'
		);
		$this->db->query(
			'UPDATE ' .
				$this->core->table('run') .
				" SET coupon = '" .
				$code .
				"' WHERE run_id = " .
				(int) $run['run_id']
		);
		$until = $this->db->query('SELECT DATE_ADD(CURDATE(), INTERVAL ' . (int) $c['days'] . ' DAY) AS d')->row['d'];

		return ['code' => $code, 'what' => $this->couponWhat($c, $letter, $store), 'until' => $until];
	}

	// ---- what would have been ----

	// Who fits this flow from what happened in the last 30 days, by the rules and the store of now. In portions.
	public function preview($flow, $at = 0) {
		$wait = $flow['body']['steps'][0]['wait'] * 60;
		$all = $this->candidates($flow, 30 * 86400 + $wait, $wait, 20001, true);
		$more = count($all) > 20000;
		$rows = array_slice($all, $at, 500);
		$f = $this->facts(array_column($rows, 'email'));
		$out = [
			'rows' => [],
			'go' => 0,
			'left' => [],
			'more' => $more,
			'all' => min(20000, count($all)),
			'next' => $at + 500 < min(20000, count($all)) ? $at + 500 : 0,
			'at' => time()
		];
		$had = [];

		// A welcome is sent once.
		foreach (
			$flow['kind'] === 'welcome' && $rows
				? $this->db->query(
					'SELECT DISTINCT email FROM ' .
						$this->core->table('send') .
						' WHERE flow_id = ' .
						$flow['id'] .
						' AND test = 0 AND email IN (' .
						$this->quoted(array_column($rows, 'email')) .
						')'
				)->rows
				: []
			as $row
		) {
			$had[$row['email']] = true;
		}

		foreach ($rows as $one) {
			$why = isset($had[$one['email']]) ? 'had' : $this->why($flow, $one, $f, true);

			if ($why === '') {
				$out['go']++;
			} else {
				$out['left'][$why] = (isset($out['left'][$why]) ? $out['left'][$why] : 0) + 1;
			}

			$out['rows'][] = [
				'email' => $one['email'],
				'name' => $one['name'],
				'when' => time() - $one['age'] + $wait,
				'why' => $why,
				'order' => $one['order_id']
			];
		}

		return $out;
	}
}
