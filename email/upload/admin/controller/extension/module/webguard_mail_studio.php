<?php
/**
 * Mail Studio: its admin page.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardMailStudio extends Controller {
	const VERSION = '1.1.0';
	const ROUTE = 'extension/module/webguard_mail_studio';
	const CODE = 'module_webguard_mail_studio';
	const SHOWN = 50;

	private static $reads = [
		'now',
		'mails',
		'orders',
		'next',
		'stopped',
		'campaigns',
		'campaign',
		'render',
		'audience',
		'left',
		'flows',
		'flowPreview',
		'renderFlow',
		'people',
		'news',
		'person',
		'groups',
		'groupCount',
		'products',
		'choices',
		'delivery',
		'kept'
	];
	private static $changes = [
		'saveCampaign',
		'removeCampaign',
		'copyCampaign',
		'test',
		'start',
		'stop',
		'resend',
		'saveFlow',
		'flowStatus',
		'testFlow',
		'skip',
		'bring',
		'bringCustomers',
		'setSubscriber',
		'takeOut',
		'takeMany',
		'putBack',
		'hold',
		'saveGroup',
		'removeGroup',
		'saveSettings',
		'saveWords',
		'saveStates',
		'testDelivery',
		'work',
		'wipe'
	];

	private function studio() {
		return new Webguard_Mail_Studio($this->registry);
	}

	private function make($part) {
		$class = 'Webguard_Mail_Studio_' . $part;

		return new $class($this->registry);
	}

	private function token() {
		return 'user_token=' . $this->session->data['user_token'];
	}

	private function address($route, $more = '') {
		return str_replace('&amp;', '&', $this->url->link($route, $this->token() . $more, true));
	}

	private function may($route, $right = 'access') {
		return $this->user->hasPermission($right, $route);
	}

	private function installed() {
		return (bool) $this->db->query(
			'SELECT extension_id FROM `' .
				DB_PREFIX .
				"extension` WHERE type = 'module' AND `code` = 'webguard_mail_studio' LIMIT 1"
		)->num_rows;
	}

	// When the clock of the store is how far from the time of the world, from a year ago to a year ahead.
	private function zones() {
		$out = [];

		foreach (
			(new DateTimeZone(date_default_timezone_get()))->getTransitions(
				time() - 400 * 86400,
				time() + 400 * 86400
			) ?:
			[]
			as $one
		) {
			$out[] = [(int) $one['ts'], (int) $one['offset']];
		}

		return $out ?: [[0, (int) date('Z')]];
	}

	// Null when the copy of orders and customers is as the store is, else how far it is.
	private function reading($age = 0) {
		$share = $this->make('Known')->look(6, $age);

		return $share === null ? null : ['reading' => $share];
	}

	public function index() {
		$data = $this->load->language(self::ROUTE);
		$studio = $this->studio();
		$change = $this->may(self::ROUTE, 'modify');

		// Missing tables are made again, an older version is brought up to date.
		try {
			Webguard_Mail_Studio::quietly(function () use ($studio, $change) {
				$setup = $this->make('Setup');

				if (
					$change &&
					$this->installed() &&
					((string) $studio->setting('version') !== self::VERSION || !$setup->complete())
				) {
					$setup->run(true);
				}
			});
		} catch (\Throwable $problem) {
			// The page says itself that something is missing.
		}

		$urls = $settings = $places = $states = [];

		foreach (array_merge(self::$reads, self::$changes) as $action) {
			$urls[$action] = $this->address(self::ROUTE . '/' . $action);
		}
		$urls['supportPack'] = $this->address(self::ROUTE . '/supportPack');

		foreach (
			['block', 'title', 'text', 'button', 'color', 'portion', 'hour', 'traffic', 'gap', 'after', 'keep', 'owner']
			as $key
		) {
			$settings[$key] = (string) $studio->setting($key);
		}

		foreach (
			[
				'setting' => 'setting/setting',
				'events' => 'marketplace/extension',
				'customers' => 'customer/customer',
				'coupons' => 'marketing/coupon'
			]
			as $key => $route
		) {
			$places[$key] = $this->may($route) ? $this->address($route) : '';
		}

		$languages = array_values($studio->languages());
		$warning = '';

		try {
			$states = Webguard_Mail_Studio::quietly(function () use ($studio) {
				return $this->states($studio);
			});
		} catch (\Throwable $problem) {
			$warning = 'tables';
		}

		$hold = null;

		try {
			$hold = Webguard_Mail_Studio::quietly(function () {
				return $this->installed() ? $this->holdOut($this->make('Guard')->look()) : null;
			});
		} catch (\Throwable $problem) {
			$warning = 'tables';
		}

		$words = [];

		foreach ($languages as $language) {
			try {
				$words[$language['id']] = Webguard_Mail_Studio::quietly(function () use ($studio, $language) {
					return $studio->words($language['id']);
				});
			} catch (\Throwable $problem) {
				$words[$language['id']] = Webguard_Mail_Studio::wordDefaults();
			}
		}

		$setup = [
			'urls' => $urls,
			'help' => $this->helpFacts(),
			'now' => date('Y-m-d H:i:s'),
			'zones' => $this->zones(),
			'tools' => Webguard_Mail_Studio_Tools::of($this->registry),
			'text' => $data,
			'canChange' => $change,
			'symbol' => ['', ''],
			'settings' => $settings,
			'base' => $studio->base(),
			'store' => $studio->store(0)['name'],
			'languages' => $languages,
			'language' => $studio->language(0),
			'may' => [
				'orders' => $this->may('sale/order'),
				'people' => $this->may('customer/customer'),
				'coupons' => $this->may('marketing/coupon', 'modify'),
				'products' => $this->may('catalog/product')
			],
			'places' => $places,
			'order' => $this->may('sale/order') ? $this->address('sale/order/info') : '',
			'customer' => $this->may('customer/customer') ? $this->address('customer/customer/edit') : '',
			'export' => $this->address(self::ROUTE . '/export'),
			'email' => (string) $this->config->get('config_email'),
			'currency' => (string) $this->config->get('config_currency'),
			'reviews' => (bool) $this->config->get('config_review_status'),
			'states' => $states,
			'words' => (object) $words,
			'warning' => $warning,
			'hold' => $hold,
			'ends' => function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'),
			'cron' => $change
				? $studio->base() . 'index.php?route=' . self::ROUTE . '&key=' . $studio->setting('cron')
				: ''
		];
		$data['setup'] = json_encode(
			$setup,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
		);
		$this->document->setTitle($data['text_name']);
		$this->document->addStyle('view/stylesheet/webguard_mail_studio.css');
		$this->document->addScript('view/javascript/webguard_mail_studio_kit.js');
		$this->document->addScript('view/javascript/webguard_mail_studio_editor.js');
		$this->document->addScript('view/javascript/webguard_mail_studio.js');
		// Where an older tool went is said only where one is installed.
		$data['older'] = (bool) $this->db->query(
			'SELECT extension_id FROM `' .
				DB_PREFIX .
				"extension` WHERE `type` = 'module' AND `code` IN ('webguard_mail_check') LIMIT 1"
		)->num_rows;
		$data['version'] = self::VERSION;
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	private function states($studio) {
		$out = [];
		$is = $studio->states();

		foreach (
			$this->db->query(
				'SELECT order_status_id, name FROM `' .
					DB_PREFIX .
					'order_status` WHERE language_id = ' .
					(int) $this->config->get('config_language_id') .
					' ORDER BY name LIMIT 200'
			)->rows
			as $row
		) {
			$out[] = [
				'id' => (int) $row['order_status_id'],
				'name' => Webguard_Mail_Studio::plain($row['name']),
				'is' => isset($is[(int) $row['order_status_id']]) ? $is[(int) $row['order_status_id']] : ''
			];
		}

		return $out;
	}

	// ---- answers for the page ----

	private function answer($data) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
	}

	private function problem($key) {
		$this->answer(['error' => $this->language->get($key)]);

		return false;
	}

	// Every request of the page comes through here. $need: pages of OpenCart whose data it is about, 'page' or 'page:modify'.
	private function ask($change, $need, $do) {
		$this->load->language(self::ROUTE);

		if (!isset($this->request->server['REQUEST_METHOD']) || $this->request->server['REQUEST_METHOD'] !== 'POST') {
			return $this->problem('error_request');
		}

		$ok = $this->may(self::ROUTE) && (!$change || $this->may(self::ROUTE, 'modify'));

		foreach ($need as $one) {
			$part = explode(':', $one);
			$ok = $ok && $this->may($part[0], isset($part[1]) ? $part[1] : 'access');
		}

		if (!$ok) {
			return $this->problem('error_permission');
		}

		$in = json_decode((string) file_get_contents('php://input', false, null, 0, 2097152), true);

		if (!is_array($in)) {
			return $this->problem('error_request');
		}

		try {
			$out = Webguard_Mail_Studio::quietly(function () use ($do, $in) {
				return $do($in);
			});
		} catch (\Throwable $problem) {
			if ($problem->getMessage() === 'reading') {
				$this->answer(['reading' => 0]);

				return false;
			}

			return $this->problem('error_tables');
		}

		if (is_string($out)) {
			return $this->problem($out);
		}

		$this->answer(is_array($out) ? $out : ['ok' => true]);
	}

	private static function text($in, $key, $limit) {
		return isset($in[$key]) && is_scalar($in[$key])
			? mb_substr(trim(Webguard_Mail_Studio::text($in[$key])), 0, $limit, 'UTF-8')
			: '';
	}

	private static function number($in, $key, $low = 0, $high = 2147483647, $else = 0) {
		return isset($in[$key]) && is_scalar($in[$key]) && is_numeric($in[$key])
			? (int) max($low, min($high, (float) $in[$key]))
			: $else;
	}

	private static function days($in) {
		$days = self::number($in, 'days');

		return in_array($days, [1, 7, 30, 90], true) ? $days : 30;
	}

	private function customers() {
		return ['customer/customer'];
	}

	// ---- now ----

	public function now() {
		$this->ask(false, [], function ($in) {
			$days = self::days($in);
			$report = $this->make('Report');
			$flows = $this->make('Flows');
			$delivery = $this->make('Delivery');
			$letter = $this->make('Letter');
			$studio = $this->studio();
			$people = ['active' => 0, 'pending' => 0, 'out' => 0, 'bad' => 0];

			foreach (
				$this->db->query(
					'SELECT status, COUNT(*) AS n, SUM(bad) AS bad FROM ' .
						$studio->table('subscriber') .
						" WHERE status <> 'none' GROUP BY status"
				)->rows
				as $row
			) {
				$people[$row['status']] = (int) $row['n'];
				$people['bad'] += (int) $row['bad'];
			}

			$since = date('Y-m-d H:i:s', time() - $days * 86400);
			$people['fresh'] = (int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$studio->table('subscriber') .
					" WHERE status = 'active' AND confirmed >= '" .
					$since .
					"'"
			)->row['n'];
			$people['left'] = (int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$studio->table('subscriber') .
					" WHERE status = 'out' AND gone >= '" .
					$since .
					"'"
			)->row['n'];
			$hold = $this->make('Guard')->look();
			$out = [
				'problems' => $report->problems($flows, $delivery, $hold),
				'could' => $report->could($flows, $delivery),
				'hold' => $this->holdOut($hold),
				'first' => !$this->db->query(
					'SELECT 1 AS yes FROM ' . $studio->table('send') . " WHERE test = 0 AND status <> 'waiting' LIMIT 1"
				)->num_rows,
				'counts' => $report->counts($days),
				'days' => $report->days($days),
				'people' => $people,
				'engine' => $delivery->settings()['engine'],
				'within' => $studio->within(),
				'checked' => time()
			];
			$out['next'] = $this->may('customer/customer') ? $report->next(8) : null;
			$out['ran'] = [
				'cron' => (int) $studio->state('ran_cron'),
				'shop' => (int) $studio->state('ran_shop'),
				'page' => (int) $studio->state('ran_page')
			];
			$out['money'] = null;

			// Only a time is known, so it can be left out, and it is not looked for while nothing was sent.
			if ($this->may('sale/order') && $studio->within()) {
				if ($out['counts']['sent'] && ($reading = $this->reading(60)) !== null) {
					return $reading;
				}

				$orders = $out['counts']['sent'] ? $report->orders($days) : [];
				$out['money'] = [
					'sum' => $letter->sum(Webguard_Mail_Studio_Report::sum($orders)),
					'orders' => count($orders)
				];
			}

			$out['on'] = [];

			foreach ($flows->all() as $flow) {
				if ($flow['status'] !== 'off') {
					$out['on'][] = ['kind' => $flow['kind'], 'status' => $flow['status']];
				}
			}

			$out['older'] = $this->make('Setup')->older();

			return $out;
		});
	}

	private function holdOut($hold) {
		if (!$hold) {
			return null;
		}

		$now = isset($hold['now']) ? $hold['now'] : [];
		$was = isset($hold['was']) && is_array($hold['was']) ? $hold['was'] : [];
		$changed = [];

		foreach (['address', 'database', 'server'] as $key) {
			if (isset($now[$key], $was[$key]) && $now[$key] !== $was[$key]) {
				$changed[] = [
					'what' => $key,
					'was' => $key === 'server' ? '' : $was[$key],
					'now' => $key === 'server' ? '' : $now[$key]
				];
			}
		}

		$report = $this->make('Report');

		return [
			'why' => $hold['why'],
			'at' => (int) $hold['at'],
			'last' => isset($hold['last']) ? (int) $hold['last'] : 0,
			'again' => isset($hold['again']) ? (int) $hold['again'] : 0,
			'changed' => $changed,
			'waits' => $report->waits()
		];
	}

	// What the owner says about a store or a database that is not as it was.
	public function hold() {
		$this->ask(true, $this->customers(), function ($in) {
			return $this->make('Guard')->answer(self::text($in, 'what', 8)) ? ['ok' => true] : 'error_request';
		});
	}

	private static function more($in, $flows) {
		$flow = isset($in['flow']) && is_string($in['flow']) ? $flows->flow($in['flow']) : null;

		return [
			'campaign' => self::number($in, 'campaign'),
			'flow' => $flow ? $flow['id'] : 0,
			'person' => self::number($in, 'person'),
			'step' => self::number($in, 'step', -1, 9, -1),
			'test' => !empty($in['test'])
		];
	}

	public function mails() {
		$this->ask(false, $this->customers(), function ($in) {
			return $this->make('Report')->mails(
				self::text($in, 'what', 10),
				empty($in['all']) ? self::days($in) : 0,
				self::more($in, $this->make('Flows')),
				self::number($in, 'page', 0, 100000),
				self::SHOWN
			);
		});
	}

	public function orders() {
		$this->ask(false, ['sale/order', 'customer/customer'], function ($in) {
			if (($reading = $this->reading(empty($in['page']) ? 0 : 300)) !== null) {
				return $reading;
			}

			$letter = $this->make('Letter');
			$flows = $this->make('Flows');
			$orders = $this->make('Report')->orders(empty($in['all']) ? self::days($in) : 365, self::more($in, $flows));
			$rows = array_slice($orders, self::number($in, 'page', 0, 100000) * self::SHOWN, self::SHOWN);

			foreach ($rows as &$row) {
				$flow = $row['flow'] ? $flows->byId($row['flow']) : null;
				$row['text'] = $letter->sum($row['total']);
				$row['flow'] = $flow ? $flow['kind'] : '';
			}

			unset($row);

			return [
				'rows' => $rows,
				'count' => count($orders),
				'sum' => $letter->sum(Webguard_Mail_Studio_Report::sum($orders)),
				'within' => $this->studio()->within()
			];
		});
	}

	public function next() {
		$this->ask(false, $this->customers(), function ($in) {
			$flow = $this->make('Flows')->flow(isset($in['flow']) ? $in['flow'] : '');

			return $this->make('Report')->next(
				self::SHOWN,
				self::number($in, 'page', 0, 100000),
				$flow ? $flow['id'] : 0
			);
		});
	}

	// The people behind a reason a flow ended early.
	public function stopped() {
		$this->ask(false, $this->customers(), function ($in) {
			$flow = $this->make('Flows')->flow(isset($in['kind']) ? $in['kind'] : '');

			return $flow
				? $this->make('Report')->stopped(
					$flow['id'],
					self::text($in, 'reason', 12),
					self::days($in),
					self::number($in, 'page', 0, 100000),
					self::SHOWN
				)
				: 'error_gone';
		});
	}

	// Takes one person out of a flow.
	public function skip() {
		$this->ask(true, $this->customers(), function ($in) {
			$this->make('Flows')->stop(['run_id' => self::number($in, 'id')], 'skipped');
		});
	}

	// The open page sends a portion too.
	public function work() {
		$this->ask(true, [], function ($in) {
			return $this->make('Post')->work(8, 'page');
		});
	}

	// ---- one-time emails ----

	public function campaigns() {
		$this->ask(false, [], function ($in) {
			return ['campaigns' => $this->make('Post')->all(), 'groups' => $this->make('Groups')->all()];
		});
	}

	private function row($in) {
		return $this->db->query(
			'SELECT * FROM ' . $this->studio()->table('campaign') . ' WHERE campaign_id = ' . self::number($in, 'id')
		)->row;
	}

	public function campaign() {
		$this->ask(false, [], function ($in) {
			$row = $this->row($in);

			return !$row
				? 'error_gone'
				: [
					'id' => (int) $row['campaign_id'],
					'name' => Webguard_Mail_Studio::unpack($row['name']),
					'subject' => Webguard_Mail_Studio::unpack($row['subject']),
					'preview' => Webguard_Mail_Studio::unpack($row['preview']),
					'status' => $row['status'],
					'why' => $row['why'],
					'rev' => (int) $row['rev'],
					'group' => (int) $row['group_id'],
					'body' => Webguard_Mail_Studio_Letter::normal(json_decode($row['body'], true)),
					'texts' => (object) Webguard_Mail_Studio_Post::texts($row['texts'])
				];
		});
	}

	public function saveCampaign() {
		$this->ask(true, [], function ($in) {
			$studio = $this->studio();
			$name = Webguard_Mail_Studio::line(self::text($in, 'name', 100), 100);
			$id = self::number($in, 'id');
			$group = self::number($in, 'group');

			if ($name === '') {
				return 'error_name';
			}

			if ($group && !$this->make('Groups')->group($group)) {
				return 'error_group';
			}

			$set =
				"name = '" .
				$this->db->escape(Webguard_Mail_Studio::pack($name)) .
				"', subject = '" .
				$this->db->escape(
					Webguard_Mail_Studio::pack(Webguard_Mail_Studio::line(self::text($in, 'subject', 150), 150))
				) .
				"', preview = '" .
				$this->db->escape(
					Webguard_Mail_Studio::pack(Webguard_Mail_Studio::line(self::text($in, 'preview', 150), 150))
				) .
				"', group_id = " .
				$group .
				", body = '" .
				$this->db->escape(
					json_encode(Webguard_Mail_Studio_Letter::normal(isset($in['body']) ? $in['body'] : []))
				) .
				"', texts = '" .
				$this->db->escape(
					json_encode((object) Webguard_Mail_Studio_Post::texts(isset($in['texts']) ? $in['texts'] : []))
				) .
				"', rev = rev + 1";

			if ($id) {
				$row = $this->row($in);

				if (!$row) {
					return 'error_gone';
				}

				// What people already got must stay what they got.
				if ($row['status'] !== 'draft') {
					return 'error_started';
				}

				$this->db->query(
					'UPDATE ' .
						$studio->table('campaign') .
						' SET ' .
						$set .
						", why = '' WHERE campaign_id = " .
						$id .
						" AND status = 'draft'" .
						(isset($in['rev']) ? ' AND rev = ' . self::number($in, 'rev') : '')
				);

				// A second window saved it meanwhile.
				if (!$this->db->countAffected()) {
					return 'error_changed';
				}
			} else {
				$this->db->query(
					'INSERT INTO ' .
						$studio->table('campaign') .
						' SET ' .
						$set .
						", status = 'draft', added = '" .
						date('Y-m-d H:i:s') .
						"'"
				);
				$id = (int) $this->db->getLastId();
			}

			return [
				'id' => $id,
				'rev' => (int) $this->db->query(
					'SELECT rev FROM ' . $studio->table('campaign') . ' WHERE campaign_id = ' . $id
				)->row['rev']
			];
		});
	}

	public function copyCampaign() {
		$this->ask(true, [], function ($in) {
			$row = $this->row($in);

			if (!$row) {
				return 'error_gone';
			}

			$this->db->query(
				'INSERT INTO ' .
					$this->studio()->table('campaign') .
					" SET name = '" .
					$this->db->escape(mb_substr($row['name'], 0, 90, 'UTF-8') . ' (2)') .
					"', subject = '" .
					$this->db->escape($row['subject']) .
					"', preview = '" .
					$this->db->escape($row['preview']) .
					"', body = '" .
					$this->db->escape($row['body']) .
					"', texts = '" .
					$this->db->escape((string) $row['texts']) .
					"', group_id = " .
					(int) $row['group_id'] .
					", status = 'draft', added = '" .
					date('Y-m-d H:i:s') .
					"'"
			);

			return ['id' => (int) $this->db->getLastId()];
		});
	}

	public function removeCampaign() {
		$this->ask(true, [], function ($in) {
			$row = $this->row($in);

			if (!$row) {
				return 'error_gone';
			}

			if ($row['status'] === 'waiting' || $row['status'] === 'sending') {
				return 'error_started';
			}

			$this->db->query(
				'DELETE FROM ' . $this->studio()->table('send') . ' WHERE campaign_id = ' . (int) $row['campaign_id']
			);
			$this->db->query(
				'DELETE FROM ' .
					$this->studio()->table('campaign') .
					' WHERE campaign_id = ' .
					(int) $row['campaign_id']
			);
		});
	}

	private function body($in, $kind = '') {
		return Webguard_Mail_Studio_Letter::normal(isset($in['body']) ? $in['body'] : [], $kind);
	}

	public function render() {
		$this->ask(false, [], function ($in) {
			$letter = $this->make('Letter');
			$about = $letter->about(['name' => 'Ann', 'language_id' => self::number($in, 'language')]);

			return [
				'html' => $letter->html($this->body($in), self::text($in, 'preview', 150), $about),
				'subject' => $letter->fill(self::text($in, 'subject', 150), $about)
			];
		});
	}

	// Words for what the mail server answered.
	private function failed($answer) {
		$this->answer([
			'error' =>
				$this->language->get('error_send') .
				' ' .
				$this->language->get('js_a_' . $answer['kind']) .
				($answer['text'] !== '' ? ' ' . $this->language->get('text_said') . ' ' . $answer['text'] : '')
		]);
	}

	private function waited($seconds) {
		$now = time();
		$last = isset($this->session->data['webguard_mail_sent'])
			? (int) $this->session->data['webguard_mail_sent']
			: 0;

		if ($now - $last < $seconds && $now >= $last) {
			return false;
		}

		$this->session->data['webguard_mail_sent'] = $now;

		return true;
	}

	public function test() {
		$failed = null;
		$this->ask(true, [], function ($in) use (&$failed) {
			$to = Webguard_Mail_Studio::email(self::text($in, 'email', 96));

			if ($to === '') {
				return 'error_email';
			}

			if (!$this->waited(2)) {
				return 'error_wait';
			}

			$letter = $this->make('Letter');
			$answer = $this->make('Post')->campaignMail(
				$to,
				self::text($in, 'subject', 150),
				self::text($in, 'preview', 150),
				$this->body($in),
				$letter->about(['name' => 'Ann', 'note' => 'Test.', 'language_id' => self::number($in, 'language')])
			);
			$failed = $answer['state'] === 'sent' ? null : $answer;
		});

		if ($failed) {
			$this->failed($failed);
		}
	}

	private function groupBody($in) {
		$id = self::number($in, 'group');
		$groups = $this->make('Groups');

		if (!$id) {
			return Webguard_Mail_Studio_Groups::normal([]);
		}

		$group = $groups->group($id);

		return $group ? $group['body'] : null;
	}

	private function allowed($body) {
		return !Webguard_Mail_Studio_Groups::needsOrders($body) || $this->may('sale/order');
	}

	// Who gets it, who is left out and why, one real example, and what speaks against sending.
	public function audience() {
		$this->ask(false, $this->customers(), function ($in) {
			$body = $this->groupBody($in);

			if ($body === null) {
				return 'error_group';
			}

			if (!$this->allowed($body)) {
				return 'error_permission';
			}

			if (($reading = $this->reading()) !== null) {
				return $reading;
			}

			$groups = $this->make('Groups');
			$out = $groups->audience($body);
			$first = $groups->people($body, 'go', 0, 5, $out['go']);
			$out['names'] = $first['rows'];
			$row = $this->row($in);
			$texts = $row ? Webguard_Mail_Studio_Post::texts($row['texts']) : [];
			$all = $this->studio()->languages();
			$main = $this->studio()->language(0);
			$languages = [];

			foreach ($out['languages'] as $id => $n) {
				$own =
					$id === $main ||
					(isset($texts[$id]) && $texts[$id]['subject'] !== '' && $texts[$id]['body']['blocks']);
				$languages[] = [
					'id' => $id,
					'name' => isset($all[$id]) ? $all[$id]['name'] : '',
					'n' => $n,
					'own' => (bool) $own
				];
			}

			$out['languages'] = $languages;
			$out['main'] = isset($all[$main]) ? $all[$main]['name'] : '';
			$out['portion'] = (int) $this->studio()->setting('portion');
			$out['warnings'] = $this->make('Delivery')->warnings();
			$out['hour'] = (int) $this->studio()->setting('hour');
			$out['from'] = $this->studio()->store(0)['email'];

			return $out;
		});
	}

	public function left() {
		$this->ask(false, $this->customers(), function ($in) {
			$body = $this->groupBody($in);

			if ($body === null) {
				return 'error_group';
			}

			if (($reading = $this->reading(empty($in['page']) ? 0 : 300)) !== null) {
				return $reading;
			}

			return $this->allowed($body)
				? $this->make('Groups')->people(
					$body,
					self::text($in, 'why', 10),
					self::number($in, 'page', 0, 100000),
					self::SHOWN
				)
				: 'error_permission';
		});
	}

	public function start() {
		$people = null;
		$this->ask(true, $this->customers(), function ($in) use (&$people) {
			$row = $this->row($in);
			$studio = $this->studio();

			if (!$row) {
				return 'error_gone';
			}

			if ($this->make('Guard')->look() !== null) {
				return 'error_hold';
			}

			$audience = ['go' => 0];
			$body = Webguard_Mail_Studio_Letter::normal(json_decode($row['body'], true));

			if ($row['subject'] === '' || !$body['blocks']) {
				return 'error_unfinished';
			}

			// Emails of this kind must say where the sender is.
			if ($studio->store(0)['address'] === '') {
				return 'error_address';
			}

			if (Webguard_Mail_Studio::email($studio->store(0)['email']) === '') {
				return 'error_sender';
			}

			if ($row['status'] === 'draft') {
				$group = $this->groupBody(['group' => $row['group_id']]);

				if ($group === null) {
					return 'error_group';
				}

				if (!$this->allowed($group)) {
					return 'error_permission';
				}

				if (($reading = $this->reading()) !== null) {
					return $reading;
				}

				$audience = $this->make('Groups')->audience($group);

				if (!$audience['go']) {
					return 'error_nobody';
				}

				// The number the person saw must still be the number it goes to.
				if (self::number($in, 'people') !== $audience['go']) {
					$people = $audience['go'];

					return 'error_nobody';
				}
			}

			// Ten minutes to stop it. One that was paused goes on at once.
			$when = self::number($in, 'at');
			$when = max($when, $row['status'] === 'draft' ? time() + Webguard_Mail_Studio::PREPARE : time());

			if ($when > time() + 366 * 86400) {
				return 'error_when';
			}

			if (!$this->make('Post')->start($row['campaign_id'], $when, $audience['go'])) {
				return 'error_started';
			}

			if ($row['why'] === 'many') {
				$this->db->query(
					'UPDATE ' .
						$studio->table('campaign') .
						" SET why = 'goon' WHERE campaign_id = " .
						(int) $row['campaign_id']
				);
			}

			return ['ok' => true, 'due' => $when, 'seconds' => $when - time()];
		});

		if ($people !== null) {
			$this->answer([
				'error' => sprintf($this->language->get('error_people'), number_format($people)),
				'people' => $people
			]);
		}
	}

	public function stop() {
		$this->ask(true, [], function ($in) {
			$row = $this->row($in);

			if (!$row) {
				return 'error_gone';
			}

			// One that has not begun goes back to a draft. One under way is paused.
			$this->db->query(
				'UPDATE ' .
					$this->studio()->table('campaign') .
					" SET status = IF(started IS NULL, 'draft', 'paused'), why = '' WHERE campaign_id = " .
					(int) $row['campaign_id'] .
					" AND status IN ('waiting', 'sending')"
			);
			$now = $this->row($in);
			$sent = (int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$this->studio()->table('send') .
					' WHERE campaign_id = ' .
					(int) $row['campaign_id'] .
					" AND status IN ('sent', 'going', 'unsure')"
			)->row['n'];

			return ['ok' => true, 'status' => $now ? $now['status'] : '', 'sent' => $sent];
		});
	}

	// Once more to somebody the mail server refused.
	public function resend() {
		$this->ask(true, $this->customers(), function ($in) {
			$studio = $this->studio();

			$row = $this->db->query(
				'SELECT * FROM ' .
					$studio->table('send') .
					' WHERE send_id = ' .
					self::number($in, 'id') .
					" AND status = 'failed' AND test = 0"
			)->row;

			if (!$row) {
				return 'error_gone';
			}

			if ($this->make('Guard')->look() !== null) {
				return 'error_hold';
			}

			$this->db->query(
				'UPDATE ' .
					$studio->table('subscriber') .
					" SET bad = 0, badtext = '' WHERE subscriber_id = " .
					(int) $row['subscriber_id']
			);
			$this->db->query(
				'UPDATE ' .
					$studio->table('send') .
					" SET status = 'waiting', tries = 0, next = 0, `at` = " .
					time() .
					' WHERE send_id = ' .
					(int) $row['send_id'] .
					" AND status = 'failed'"
			);

			if ((int) $row['campaign_id']) {
				$this->db->query(
					'UPDATE ' .
						$studio->table('campaign') .
						" SET status = 'sending', why = 'goon', due = '" .
						date('Y-m-d H:i:s') .
						"', goes = " .
						time() .
						' WHERE campaign_id = ' .
						(int) $row['campaign_id'] .
						" AND status = 'done'"
				);
			}
		});
	}

	// ---- flows ----

	private function flowOut($flow, $numbers) {
		$begin = Webguard_Mail_Studio_Flows::begin(
			$flow['kind'],
			$this->studio()->language(0),
			$this->studio()->base()
		);

		return [
			'kind' => $flow['kind'],
			'status' => $flow['status'],
			'since' => $flow['since'],
			'rev' => $flow['rev'],
			'body' => $flow['body'],
			'numbers' => $numbers,
			'more' => $begin['more'],
			'finished' => $this->make('Flows')->finished($flow)
		];
	}

	public function flows() {
		$this->ask(false, [], function ($in) {
			$days = self::days($in);
			$flows = $this->make('Flows');
			$studio = $this->studio();
			$n = [];

			foreach (
				$this->db->query(
					'SELECT flow_id, step, status, COUNT(*) AS n FROM ' .
						$studio->table('send') .
						' WHERE flow_id > 0 AND test = 0 AND `at` > ' .
						(time() - $days * 86400) .
						" AND status IN ('sent', 'failed', 'unsure') GROUP BY flow_id, step, status"
				)->rows
				as $row
			) {
				$n[(int) $row['flow_id']][(int) $row['step']][$row['status']] = (int) $row['n'];
			}

			$waiting = $steps = $stopped = [];

			foreach (
				$this->db->query(
					'SELECT flow_id, step, COUNT(*) AS n FROM ' .
						$studio->table('run') .
						" WHERE status = 'wait' GROUP BY flow_id, step"
				)->rows
				as $row
			) {
				$waiting[(int) $row['flow_id']] =
					(isset($waiting[(int) $row['flow_id']]) ? $waiting[(int) $row['flow_id']] : 0) + (int) $row['n'];
				$steps[(int) $row['flow_id']][(int) $row['step']] = (int) $row['n'];
			}

			foreach (
				$this->db->query(
					'SELECT r.flow_id, r.reason, COUNT(*) AS n FROM ' .
						$studio->table('run') .
						' r JOIN ' .
						$studio->table('subscriber') .
						" u ON (u.subscriber_id = r.subscriber_id) WHERE r.status = 'stopped' AND r.test = 0 AND r.changed > " .
						(time() - $days * 86400) .
						' GROUP BY r.flow_id, r.reason'
				)->rows
				as $row
			) {
				$stopped[(int) $row['flow_id']][$row['reason']] = (int) $row['n'];
			}

			$out = [];

			foreach (Webguard_Mail_Studio_Flows::kinds() as $kind) {
				$flow = $flows->flow($kind);

				if (!$flow) {
					continue;
				}

				$numbers = [
					'waiting' => isset($waiting[$flow['id']]) ? $waiting[$flow['id']] : 0,
					'stopped' => (object) (isset($stopped[$flow['id']]) ? $stopped[$flow['id']] : []),
					'sent' => 0,
					'failed' => 0,
					'unsure' => 0,
					'steps' => []
				];

				foreach ($flow['body']['steps'] as $i => $step) {
					$at = isset($n[$flow['id']][$i]) ? $n[$flow['id']][$i] : [];
					$numbers['steps'][] = [
						'sent' => isset($at['sent']) ? $at['sent'] : 0,
						'failed' => isset($at['failed']) ? $at['failed'] : 0,
						'unsure' => isset($at['unsure']) ? $at['unsure'] : 0,
						'waiting' => isset($steps[$flow['id']][$i]) ? $steps[$flow['id']][$i] : 0
					];
				}

				foreach (isset($n[$flow['id']]) ? $n[$flow['id']] : [] as $at) {
					$numbers['sent'] += isset($at['sent']) ? $at['sent'] : 0;
					$numbers['failed'] += isset($at['failed']) ? $at['failed'] : 0;
					$numbers['unsure'] += isset($at['unsure']) ? $at['unsure'] : 0;
				}

				$out[] = $this->flowOut($flow, $numbers);
			}

			return [
				'flows' => $out,
				'others' => $flows->others(),
				'hold' => $this->make('Guard')->hold() !== null,
				'gap' => (int) $studio->setting('gap'),
				'owner' => $this->make('Post')->owner()
			];
		});
	}

	// Coupons are OpenCart's own. Who may not change them there may not change them here.
	private function couponsChanged($old, $new) {
		foreach ($new['steps'] as $i => $step) {
			$was = isset($old['steps'][$i]) ? $old['steps'][$i]['coupon'] : null;

			if ($step['coupon']['on'] && $was !== $step['coupon']) {
				return true;
			}
		}

		return false;
	}

	public function saveFlow() {
		$this->ask(true, [], function ($in) {
			$flows = $this->make('Flows');
			$flow = $flows->flow(isset($in['kind']) ? $in['kind'] : '');

			if (!$flow) {
				return 'error_gone';
			}

			$body = Webguard_Mail_Studio_Flows::normal($flow['kind'], isset($in['body']) ? $in['body'] : []);

			if ($this->couponsChanged($flow['body'], $body)) {
				if (!$this->may('marketing/coupon', 'modify')) {
					return 'error_coupon';
				}

			}

			// A second window saved it meanwhile.
			if (!$flows->save($flow, $body, isset($in['rev']) ? self::number($in, 'rev') : -1)) {
				return 'error_changed';
			}

			return [
				'body' => $body,
				'rev' => $flows->flow($flow['kind'])['rev'],
				'finished' => $flows->finished($flows->flow($flow['kind']))
			];
		});
	}

	public function flowStatus() {
		$this->ask(true, $this->customers(), function ($in) {
			$flows = $this->make('Flows');
			$flow = $flows->flow(isset($in['kind']) ? $in['kind'] : '');
			$status = self::text($in, 'status', 8);
			$studio = $this->studio();

			if (!$flow || !in_array($status, ['off', 'test', 'on'], true)) {
				return 'error_request';
			}

			if ($status !== 'off') {
				if (!$flows->finished($flow)) {
					return 'error_flow_text';
				}

				if ($flow['kind'] === 'review' && !$this->config->get('config_review_status')) {
					return 'error_reviews';
				}

				if ($status === 'test' && $this->make('Post')->owner() === '') {
					return 'error_email';
				}
			}

			if ($status === 'on') {

				if ($this->make('Guard')->look() !== null) {
					return 'error_hold';
				}

				if ($studio->store(0)['address'] === '') {
					return 'error_address';
				}

				if (Webguard_Mail_Studio::email($studio->store(0)['email']) === '') {
					return 'error_sender';
				}

				// Another system that may write about the same carts: the owner says that it does not.
				if ($flow['kind'] === 'cart' && $flows->others() && !$flow['body']['other']) {
					return 'error_others';
				}

				foreach ($flow['body']['steps'] as $step) {
					if ($step['coupon']['on'] && !$this->may('marketing/coupon', 'modify')) {
						return 'error_coupon';
					}
				}
			}

			$flows->status($flow, $status);

			return ['status' => $status];
		});
	}

	// Who fits this flow from what happened in the last 30 days. $in['at']: where the portion begins.
	public function flowPreview() {
		$this->ask(false, ['customer/customer', 'sale/order'], function ($in) {
			$flows = $this->make('Flows');
			$flow = $flows->flow(isset($in['kind']) ? $in['kind'] : '');

			if (!$flow) {
				return 'error_gone';
			}

			if (($reading = $this->reading(empty($in['at']) && empty($in['quick']) ? 0 : 300)) !== null) {
				return $reading;
			}

			return $flows->preview($flow, self::number($in, 'at', 0, 20000));
		});
	}

	private function flowStep($in, $flows, &$flow, &$number) {
		$flow = $flows->flow(isset($in['kind']) ? $in['kind'] : '');
		$number = self::number($in, 'step', 0, 2);

		return $flow && isset($flow['body']['steps'][$number]);
	}

	private function mailOf($in, $flow) {
		$mail = isset($in['mail']) && is_array($in['mail']) ? $in['mail'] : [];

		return [
			'subject' => Webguard_Mail_Studio::line(self::text($mail, 'subject', 150), 150),
			'preview' => Webguard_Mail_Studio::line(self::text($mail, 'preview', 150), 150),
			'body' => Webguard_Mail_Studio_Letter::normal(isset($mail['body']) ? $mail['body'] : [], $flow['kind'])
		];
	}

	public function renderFlow() {
		$this->ask(false, [], function ($in) {
			$flows = $this->make('Flows');

			if (!$this->flowStep($in, $flows, $flow, $number)) {
				return 'error_gone';
			}

			$letter = $this->make('Letter');
			$mail = $this->mailOf($in, $flow);
			// The data of a customer. Without the right to see customers the preview shows made up data.
			$more =
				$this->may('customer/customer') && $this->may('sale/order')
					? $this->make('Post')->sample($flows, $flow)
					: ['name' => 'Ann', 'real' => '', 'why' => 'why_list'];
			$more['language_id'] = self::number($in, 'language');
			$about = $letter->about($more);
			$step = $flow['body']['steps'][$number];

			if (isset($in['coupon']) && is_array($in['coupon'])) {
				$made = Webguard_Mail_Studio_Flows::normal($flow['kind'], ['steps' => [['coupon' => $in['coupon']]]]);
				$step['coupon'] = $made['steps'][0]['coupon'];
			}

			$about['coupon'] = $flows->sampleCoupon($step, $letter, $about['store']);

			return [
				'html' => $letter->html($mail['body'], $mail['preview'], $about),
				'subject' => $letter->fill($mail['subject'], $about),
				'real' => isset($more['real']) ? $more['real'] : ''
			];
		});
	}

	// One example to the owner.
	public function testFlow() {
		$failed = null;
		$this->ask(true, ['customer/customer', 'sale/order'], function ($in) use (&$failed) {
			$flows = $this->make('Flows');

			if (!$this->flowStep($in, $flows, $flow, $number)) {
				return 'error_gone';
			}

			$to = Webguard_Mail_Studio::email(self::text($in, 'email', 96));
			$mail = isset($in['mail'])
				? $this->mailOf($in, $flow)
				: $flows->mail($flow['body']['steps'][$number], self::number($in, 'language'));

			if ($to === '') {
				return 'error_email';
			}

			if (!$mail || $mail['subject'] === '' || !$mail['body']['blocks']) {
				return 'error_unfinished';
			}

			// A customer's data goes to the owner only, so the address is one of the store or of a user of the admin.
			$own = [
				Webguard_Mail_Studio::low($this->make('Post')->owner()),
				Webguard_Mail_Studio::low($this->config->get('config_email'))
			];
			$user = $this->db->query(
				'SELECT email FROM `' . DB_PREFIX . 'user` WHERE user_id = ' . (int) $this->user->getId()
			)->row;
			$own[] = $user ? Webguard_Mail_Studio::low($user['email']) : '';

			if (!in_array(Webguard_Mail_Studio::low($to), $own, true)) {
				return 'error_own';
			}

			if (!$this->waited(2)) {
				return 'error_wait';
			}

			$answer = $this->make('Post')->example($flows, $flow, $number, $mail, $to);
			$failed = $answer['state'] === 'sent' ? null : $answer;
		});

		if ($failed) {
			$this->failed($failed);
		}
	}

	// ---- people ----

	private function wherePeople($in, $status) {
		$find = $this->db->escape(addcslashes(Webguard_Mail_Studio::pack(self::text($in, 'find', 96)), '\\%_'));
		$where =
			"status <> 'none'" .
			($status === 'bad' ? ' AND bad = 1' : ($status !== '' ? " AND status = '" . $status . "'" : '')) .
			($find !== ''
				? " AND (email LIKE '%" .
					$this->db->escape(addcslashes(Webguard_Mail_Studio::low(self::text($in, 'find', 96)), '\\%_')) .
					"%' OR name LIKE '%" .
					$find .
					"%')"
				: '');
		// The list behind a number of days.
		$since = self::number($in, 'since', 0, 3650);

		if ($since) {
			$where .=
				' AND ' .
				($status === 'out' ? 'gone' : 'confirmed') .
				" >= '" .
				date('Y-m-d H:i:s', time() - $since * 86400) .
				"'";
		}

		if (self::text($in, 'reason', 12) !== '') {
			$where .= " AND status = 'out' AND reason = '" . $this->db->escape(self::text($in, 'reason', 12)) . "'";
		}

		return $where;
	}

	public function people() {
		$this->ask(false, $this->customers(), function ($in) {
			$studio = $this->studio();
			$page = self::number($in, 'page', 0, 100000);
			$status = in_array(self::text($in, 'status', 10), ['active', 'pending', 'out', 'bad'], true)
				? self::text($in, 'status', 10)
				: '';
			$where = $this->wherePeople($in, $status);

			$rows = $this->db->query(
				'SELECT subscriber_id AS id, email, name, status, source, added, gone, bad, reason, note FROM ' .
					$studio->table('subscriber') .
					' WHERE ' .
					$where .
					' ORDER BY ' .
					($status === 'out' ? 'gone DESC, ' : '') .
					'subscriber_id DESC LIMIT ' .
					$page * self::SHOWN .
					', ' .
					self::SHOWN
			)->rows;

			foreach ($rows as &$row) {
				$row['id'] = (int) $row['id'];
				$row['bad'] = (bool) (int) $row['bad'];
				$row['name'] = Webguard_Mail_Studio::unpack($row['name']);
			}

			unset($row);
			$counts = ['' => 0, 'active' => 0, 'pending' => 0, 'out' => 0, 'bad' => 0];

			foreach (
				$this->db->query(
					'SELECT status, COUNT(*) AS n, SUM(bad) AS bad FROM ' .
						$studio->table('subscriber') .
						" WHERE status <> 'none' GROUP BY status"
				)->rows
				as $row
			) {
				$counts[$row['status']] = (int) $row['n'];
				$counts[''] += (int) $row['n'];
				$counts['bad'] += (int) $row['bad'];
			}

			$reasons = [];

			foreach (
				$this->db->query(
					'SELECT reason, COUNT(*) AS n FROM ' .
						$studio->table('subscriber') .
						" WHERE status = 'out' AND reason <> '' GROUP BY reason ORDER BY n DESC LIMIT 10"
				)->rows
				as $row
			) {
				$reasons[] = ['reason' => $row['reason'], 'n' => (int) $row['n']];
			}

			$undo = $studio->data('undo', []);

			return [
				'rows' => $rows,
				'count' => (int) $this->db->query(
					'SELECT COUNT(*) AS n FROM ' . $studio->table('subscriber') . ' WHERE ' . $where
				)->row['n'],
				'counts' => $counts,
				'reasons' => $reasons,
				'open' =>
					$status === 'out'
						? 0
						: (int) $this->db->query(
							'SELECT COUNT(*) AS n FROM ' .
								$studio->table('subscriber') .
								' WHERE ' .
								$where .
								" AND status <> 'out'"
						)->row['n'],
				'undo' => !empty($undo['rows']) && time() - (int) $undo['at'] < 86400 ? count($undo['rows']) : 0,
				'undoat' => isset($undo['at']) ? (int) $undo['at'] : 0
			];
		});
	}

	// Customers who ticked the newsletter and are not in the list.
	public function news() {
		$this->ask(false, $this->customers(), function ($in) {
			if (($reading = $this->reading()) !== null) {
				return $reading;
			}

			return [
				'newsletter' => (int) $this->db->query(
					'SELECT COUNT(DISTINCT k.mark) AS n FROM ' .
						$this->studio()->table('customer') .
						' k LEFT JOIN ' .
						$this->studio()->table('subscriber') .
						" s ON (s.hash = k.mark) WHERE k.news = 1 AND k.active = 1 AND (s.subscriber_id IS NULL OR s.status IN ('none', 'pending'))"
				)->row['n']
			];
		});
	}

	// One person: what they got, what is planned, and what is known.
	public function person() {
		$this->ask(false, $this->customers(), function ($in) {
			$studio = $this->studio();
			$row = $this->db->query(
				'SELECT * FROM ' . $studio->table('subscriber') . ' WHERE subscriber_id = ' . self::number($in, 'id')
			)->row;

			if (!$row) {
				return 'error_gone';
			}

			$flows = $this->make('Flows');
			$runs = [];

			foreach (
				$this->db->query(
					'SELECT * FROM ' .
						$studio->table('run') .
						' WHERE subscriber_id = ' .
						(int) $row['subscriber_id'] .
						' AND test = 0 ORDER BY run_id DESC LIMIT 30'
				)->rows
				as $run
			) {
				$flow = $flows->byId($run['flow_id']);

				if ($flow) {
					$runs[] = [
						'id' => (int) $run['run_id'],
						'kind' => $flow['kind'],
						'step' => (int) $run['step'],
						'status' => $run['status'],
						'reason' => $run['reason'],
						'due' => (int) $run['due'],
						'changed' => (int) $run['changed'],
						'order' => $this->may('sale/order') ? (int) $run['order_id'] : 0
					];
				}
			}

			$customers = [];

			$known = $this->make('Known');

			foreach (
				$this->db->query(
					'SELECT customer_id FROM `' .
						DB_PREFIX .
						'customer` WHERE ' .
						($known->ready() ? 'customer_id IN (' . $known->ids('c', [$row['email']]) . ') AND ' : '') .
						"LOWER(TRIM(email)) = '" .
						$this->db->escape($row['email']) .
						"' ORDER BY status DESC, customer_id LIMIT 10"
				)->rows
				as $one
			) {
				$customers[] = (int) $one['customer_id'];
			}

			return [
				'id' => (int) $row['subscriber_id'],
				'email' => $row['email'],
				'name' => Webguard_Mail_Studio::unpack($row['name']),
				'status' => $row['status'],
				'source' => $row['source'],
				'added' => $row['added'],
				'confirmed' => (string) $row['confirmed'],
				'gone' => (string) $row['gone'],
				'reason' => $row['reason'],
				'note' => Webguard_Mail_Studio::unpack($row['note']),
				'bad' => (bool) (int) $row['bad'],
				'badtext' => Webguard_Mail_Studio::text($row['badtext']),
				'runs' => $runs,
				'mails' => $this->make('Report')->mails('', 0, ['person' => (int) $row['subscriber_id']], 0, 50),
				'customers' => $customers
			];
		});
	}

	public function bring() {
		$this->ask(true, $this->customers(), function ($in) {
			$note = Webguard_Mail_Studio::line(self::text($in, 'note', 200), 200);

			if (empty($in['agreed'])) {
				return 'error_agreed';
			}

			if (mb_strlen($note, 'UTF-8') < 3) {
				return 'error_note';
			}

			$n = ['new' => 0, 'there' => 0, 'out' => 0, 'wrong' => 0];

			foreach (
				array_slice(
					preg_split(
						'/\R/',
						isset($in['list']) && is_string($in['list']) ? Webguard_Mail_Studio::text($in['list']) : ''
					),
					0,
					1000
				)
				as $line
			) {
				if (trim($line) !== '') {
					$part = preg_split('/[,;\t]/', $line, 2);
					$email = trim($part[0], " \t\"'");
					$n[
						$this->studio()->wrong($email)
							? 'wrong'
							: $this->studio()->bring(
								$email,
								isset($part[1]) ? Webguard_Mail_Studio::pack(trim($part[1], " \t\"'")) : '',
								'list',
								['note' => Webguard_Mail_Studio::pack($note)]
							)
					]++;
				}
			}

			return $n;
		});
	}

	private function undoOf($in) {
		$undo = empty($in['first']) ? $this->studio()->data('undo', []) : [];

		return [
			'at' => isset($undo['at']) ? (int) $undo['at'] : time(),
			'rows' => isset($undo['rows']) && is_array($undo['rows']) ? $undo['rows'] : [],
			'customers' => isset($undo['customers']) && is_array($undo['customers']) ? $undo['customers'] : []
		];
	}

	// Unsubscribes a pasted list. Who is not known here yet is kept as unsubscribed, so that no list brings them in later.
	public function takeOut() {
		$this->ask(true, ['customer/customer:modify'], function ($in) {
			$studio = $this->studio();
			$undo = $this->undoOf($in);
			$n = ['new' => 0, 'there' => 0, 'wrong' => 0];

			foreach (
				array_slice(
					preg_split(
						'/\R/',
						isset($in['list']) && is_string($in['list']) ? Webguard_Mail_Studio::text($in['list']) : ''
					),
					0,
					1000
				)
				as $line
			) {
				if (trim($line) !== '') {
					$part = preg_split('/[,;\t]/', $line, 2);
					$n[$studio->out(trim($part[0], " \t\"'"), $undo)]++;
				}
			}

			$studio->keep('undo', json_encode($undo));

			return $n;
		});
	}

	// Unsubscribes the chosen people, or a portion of all that were found.
	public function takeMany() {
		$this->ask(true, ['customer/customer:modify'], function ($in) {
			$studio = $this->studio();
			$undo = $this->undoOf($in);
			$ids = array_filter(self::ids($in, 500));
			$after = self::number($in, 'after');
			$status = in_array(self::text($in, 'status', 10), ['active', 'pending', 'bad'], true)
				? self::text($in, 'status', 10)
				: '';

			if (!$ids && empty($in['all'])) {
				return 'error_request';
			}

			$rows = $this->db->query(
				'SELECT * FROM ' .
					$studio->table('subscriber') .
					" WHERE status <> 'out' AND " .
					($ids
						? 'subscriber_id IN (' . implode(',', $ids) . ')'
						: $this->wherePeople($in, $status) . ' AND subscriber_id > ' . $after) .
					' ORDER BY subscriber_id LIMIT 500'
			)->rows;

			foreach ($rows as $row) {
				$studio->take($row, $undo);
				$after = (int) $row['subscriber_id'];
			}

			$studio->keep('undo', json_encode($undo));

			return ['n' => count($rows), 'next' => !$ids && count($rows) === 500 ? $after : 0];
		});
	}

	public function putBack() {
		$this->ask(true, ['customer/customer:modify'], function ($in) {
			$out = $this->studio()->putBack();

			return $out === null ? 'error_gone' : $out;
		});
	}

	// Customers who ticked the newsletter in the store, a portion at a time.
	public function bringCustomers() {
		$this->ask(true, $this->customers(), function ($in) {
			$n = ['new' => 0, 'there' => 0, 'out' => 0, 'wrong' => 0];
			$from = self::number($in, 'from');
			$rows = $this->db->query(
				'SELECT customer_id, email, firstname, language_id, store_id FROM `' .
					DB_PREFIX .
					'customer` WHERE newsletter = 1 AND status = 1 AND customer_id > ' .
					$from .
					' ORDER BY customer_id LIMIT 1000'
			)->rows;

			foreach ($rows as $row) {
				$n[
					$this->studio()->bring(
						$row['email'],
						Webguard_Mail_Studio::pack(Webguard_Mail_Studio::plain($row['firstname'])),
						'customers',
						['language_id' => (int) $row['language_id'], 'store_id' => (int) $row['store_id']]
					)
				]++;
				$from = (int) $row['customer_id'];
			}

			return $n + ['next' => count($rows) === 1000 ? $from : 0];
		});
	}

	// To unsubscribe somebody switches the newsletter of the customer off as well.
	public function setSubscriber() {
		$this->ask(true, ['customer/customer:modify'], function ($in) {
			$studio = $this->studio();
			$row = $this->db->query(
				'SELECT * FROM ' . $studio->table('subscriber') . ' WHERE subscriber_id = ' . self::number($in, 'id')
			)->row;
			$do = self::text($in, 'do', 10);

			if (!$row) {
				return 'error_gone';
			}

			if ($do === 'delete') {
				$studio->forget($row);
			} elseif ($do === 'good') {
				$this->db->query(
					'UPDATE ' .
						$studio->table('subscriber') .
						" SET bad = 0, badtext = '' WHERE subscriber_id = " .
						(int) $row['subscriber_id']
				);
			} elseif ($do === 'out') {
				$studio->leave($row, 'owner');
			} else {
				return 'error_request';
			}
		});
	}

	public function export() {
		$this->load->language(self::ROUTE);

		if (!$this->may(self::ROUTE, 'modify') || !$this->may('customer/customer')) {
			$this->response->redirect($this->address(self::ROUTE));

			return;
		}

		$out = "\xEF\xBB\xBF";
		$rows = [
			[
				'email' => 'Email',
				'name' => 'Name',
				'status' => 'Status',
				'source' => 'Source',
				'added' => 'Added',
				'note' => 'Note'
			]
		];

		try {
			$rows = Webguard_Mail_Studio::quietly(function () use ($rows) {
				return array_merge(
					$rows,
					$this->db->query(
						'SELECT email, name, status, source, added, note FROM ' .
							$this->studio()->table('subscriber') .
							" WHERE status <> 'none' ORDER BY email"
					)->rows
				);
			});
		} catch (\Throwable $problem) {
			// An empty file says the same.
		}

		foreach ($rows as $row) {
			$row['name'] = Webguard_Mail_Studio::unpack($row['name']);
			$row['note'] = Webguard_Mail_Studio::unpack($row['note']);
			$out .=
				implode(
					',',
					array_map(function ($v) {
						return '"' . str_replace('"', '""', (preg_match('/^\s*[=+\-@]/', $v) ? "'" : '') . $v) . '"';
					}, $row)
				) . "\r\n";
		}

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="subscribers-' . date('Y-m-d') . '.csv"');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput($out);
	}

	// ---- groups ----

	public function groups() {
		$this->ask(false, $this->customers(), function ($in) {
			$groups = $this->make('Groups');
			$out = [];

			foreach ($groups->all() as $group) {
				// Each is counted by its own question, so that many groups do not keep the page waiting.
				$group['may'] = $this->allowed($group['body']);
				$out[] = $group;
			}

			return ['groups' => $out];
		});
	}

	// Counted while the rules are being chosen.
	public function groupCount() {
		$this->ask(false, $this->customers(), function ($in) {
			$body = Webguard_Mail_Studio_Groups::normal(isset($in['body']) ? $in['body'] : []);

			if (!$this->allowed($body)) {
				return 'error_permission';
			}

			if (($reading = $this->reading(empty($in['quick']) && empty($in['page']) ? 0 : 60)) !== null) {
				return $reading;
			}

			$groups = $this->make('Groups');
			// Further pages of a list need no new count.
			$n =
				!empty($in['page']) && isset($in['in'], $in['go'])
					? ['in' => self::number($in, 'in'), 'go' => self::number($in, 'go')]
					: $groups->audience($body);

			if (!empty($in['short'])) {
				return ['in' => $n['in'], 'go' => $n['go']];
			}

			$go = self::text($in, 'only', 4) === 'go';
			$list = $groups->people(
				$body,
				$go ? 'go' : '',
				self::number($in, 'page', 0, 100000),
				self::SHOWN,
				$go ? $n['go'] : $n['in']
			);

			return ['in' => $n['in'], 'go' => $n['go'], 'rows' => $list['rows'], 'count' => $list['count']];
		});
	}

	public function saveGroup() {
		$this->ask(true, $this->customers(), function ($in) {
			$name = Webguard_Mail_Studio::line(self::text($in, 'name', 100), 100);
			$body = Webguard_Mail_Studio_Groups::normal(isset($in['body']) ? $in['body'] : []);
			$id = self::number($in, 'id');

			if ($name === '') {
				return 'error_group_name';
			}

			if (!$body['rules']) {
				return 'error_group_rules';
			}

			foreach ($body['rules'] as $rule) {
				if (isset($rule['ids']) && !$rule['ids']) {
					return 'error_group_rules';
				}
			}

			if (!$this->allowed($body)) {
				return 'error_permission';
			}

			$set =
				" SET name = '" .
				$this->db->escape(Webguard_Mail_Studio::pack($name)) .
				"', body = '" .
				$this->db->escape(json_encode($body)) .
				"'";

			if ($id) {
				$this->db->query('UPDATE ' . $this->studio()->table('group') . $set . ' WHERE group_id = ' . $id);
			} else {
				$this->db->query(
					'INSERT INTO ' . $this->studio()->table('group') . $set . ", added = '" . date('Y-m-d H:i:s') . "'"
				);
				$id = (int) $this->db->getLastId();
			}

			return ['id' => $id];
		});
	}

	public function removeGroup() {
		$this->ask(true, $this->customers(), function ($in) {
			$id = self::number($in, 'id');

			if (
				(int) $this->db->query(
					'SELECT COUNT(*) AS n FROM ' .
						$this->studio()->table('campaign') .
						' WHERE group_id = ' .
						$id .
						" AND status IN ('draft', 'waiting')"
				)->row['n']
			) {
				return 'error_group_used';
			}

			$this->db->query('DELETE FROM ' . $this->studio()->table('group') . ' WHERE group_id = ' . $id);
		});
	}

	private static function ids($in, $limit = 50) {
		$ids = [];

		foreach (isset($in['ids']) && is_array($in['ids']) ? array_slice($in['ids'], 0, $limit) : [] as $id) {
			$ids[] = is_scalar($id) ? (int) $id : 0;
		}

		return $ids;
	}

	public function products() {
		$this->ask(false, ['catalog/product'], function ($in) {
			$ids = self::ids($in);
			$like = $this->db->escape(
				addcslashes(htmlspecialchars(self::text($in, 'find', 60), ENT_COMPAT, 'UTF-8'), '\\%_')
			);
			$rows = $this->db->query(
				'SELECT p.product_id AS id, pd.name FROM `' .
					DB_PREFIX .
					'product` p JOIN `' .
					DB_PREFIX .
					'product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = ' .
					(int) $this->config->get('config_language_id') .
					') WHERE ' .
					($ids
						? 'p.product_id IN (' . implode(',', $ids) . ')'
						: "p.status = 1 AND pd.name LIKE '%" . $like . "%'") .
					' ORDER BY pd.name LIMIT ' .
					($ids ? 50 : 12)
			)->rows;

			return ['products' => $this->named($rows)];
		});
	}

	private function named($rows) {
		foreach ($rows as &$row) {
			$row['id'] = (int) $row['id'];
			$row['name'] = Webguard_Mail_Studio::plain($row['name']);
		}

		unset($row);

		return $rows;
	}

	// What a rule of a group can name.
	public function choices() {
		$this->ask(false, [], function ($in) {
			$what = self::text($in, 'what', 10);
			$ids = self::ids($in);
			$like = $this->db->escape(
				addcslashes(htmlspecialchars(self::text($in, 'find', 60), ENT_COMPAT, 'UTF-8'), '\\%_')
			);

			if ($what === 'category') {
				if (!$this->may('catalog/category')) {
					return 'error_permission';
				}

				return [
					'rows' => $this->named(
						$this->db->query(
							'SELECT c.category_id AS id, cd.name FROM `' .
								DB_PREFIX .
								'category` c JOIN `' .
								DB_PREFIX .
								'category_description` cd ON (cd.category_id = c.category_id AND cd.language_id = ' .
								(int) $this->config->get('config_language_id') .
								') WHERE ' .
								($ids
									? 'c.category_id IN (' . implode(',', $ids) . ')'
									: "cd.name LIKE '%" . $like . "%'") .
								' ORDER BY cd.name LIMIT ' .
								($ids ? 50 : 12)
						)->rows
					)
				];
			}

			if ($what === 'country') {
				return [
					'rows' => $this->named(
						$this->db->query(
							'SELECT country_id AS id, name FROM `' .
								DB_PREFIX .
								'country` WHERE ' .
								($ids
									? 'country_id IN (' . implode(',', $ids) . ')'
									: "status = 1 AND name LIKE '%" . $like . "%'") .
								' ORDER BY name LIMIT ' .
								($ids ? 50 : 12)
						)->rows
					)
				];
			}

			return 'error_request';
		});
	}

	// ---- delivery ----

	public function delivery() {
		$this->ask(false, [], function ($in) {
			$delivery = $this->make('Delivery');
			$studio = $this->studio();
			$post = $this->make('Post');
			// Asking the name service is for people who may change something here.
			$change = $this->may(self::ROUTE, 'modify');
			$s = $delivery->settings();
			$findings = $delivery->findings(!$change ? 0 : (empty($in['look']) ? 1 : 2));
			$dns = $studio->data('dns', []);
			$mail = $studio->data('mail', []);
			$place = $this->may('setting/setting');

			return [
				'findings' => $findings,
				'looked' =>
					isset($dns['at']) &&
					isset($dns['domain']) &&
					$dns['domain'] === Webguard_Mail_Studio_Delivery::domain($s['from'])
						? (int) $dns['at']
						: 0,
				'facts' => [
					'from' => $s['name'] . ' <' . $s['from'] . '>',
					'engine' => $s['engine'],
					'server' =>
						$place && $s['engine'] === 'smtp'
							? $s['smtp'] . ($s['port'] !== '' ? ', ' . $s['port'] : '')
							: '',
					'domain' => Webguard_Mail_Studio_Delivery::domain($s['from'])
				],
				'ran' => [
					'cron' => (int) $studio->state('ran_cron'),
					'shop' => (int) $studio->state('ran_shop'),
					'page' => (int) $studio->state('ran_page')
				],
				'room' => $post->room(),
				'hour' => (int) $studio->setting('hour'),
				'pause' => $post->pause(),
				'problem' => !empty($mail['kind'])
					? ['answer' => $mail['kind'], 'text' => (string) $mail['text'], 'at' => (int) $mail['at']]
					: null,
				'counts' => $this->make('Report')->counts(self::days($in)),
				'last' => $studio->data('tested', null),
				'to' => $post->owner()
			];
		});
	}

	// One plain email, sent the way the store sends to the list.
	public function testDelivery() {
		$failed = null;
		$this->ask(true, [], function ($in) use (&$failed) {
			$to = Webguard_Mail_Studio::email(self::text($in, 'email', 96));
			$studio = $this->studio();

			if ($to === '') {
				return 'error_email';
			}

			if (!$this->waited(20)) {
				return 'error_wait';
			}

			$store = $studio->store(0);
			$answer = $this->make('Post')->send(
				$store,
				$to,
				sprintf($this->language->get('mail_test_subject'), $store['name']),
				'',
				sprintf(
					$this->language->get('mail_test_text'),
					$store['name'],
					$studio->base(),
					gmdate('Y-m-d H:i') . ' UTC'
				),
				[]
			);
			$studio->keep('tested', [
				'at' => time(),
				'to' => $to,
				'state' => $answer['state'],
				'kind' => $answer['kind'],
				'text' => $answer['text']
			]);

			if ($answer['state'] === 'sent') {
				// It works again, so nothing has to wait.
				$mail = $studio->data('mail', []);

				if (!empty($mail['kind'])) {
					$studio->keep('mail', ['kind' => '', 'text' => '', 'at' => time(), 'failures' => 0, 'wait' => 0]);
				}

				return ['ok' => true, 'engine' => $this->make('Delivery')->settings()['engine']];
			}

			$failed = $answer;
		});

		if ($failed) {
			$this->failed($failed);
		}
	}

	// ---- settings ----

	public function saveSettings() {
		$this->ask(true, [], function ($in) {
			$studio = $this->studio();
			$new = [];

			foreach (['block', 'traffic'] as $key) {
				if (isset($in[$key])) {
					$new[$key] = empty($in[$key]) ? '0' : '1';
				}
			}

			foreach (['title' => 100, 'text' => 200, 'button' => 30] as $key => $limit) {
				if (isset($in[$key])) {
					$new[$key] = Webguard_Mail_Studio::line(self::text($in, $key, $limit), $limit);
				}
			}

			if (isset($in['color'])) {
				$color = self::text($in, 'color', 7);
				$new['color'] = preg_match('/^#[0-9a-f]{6}$/iD', $color) ? $color : '#1d6a3f';
			}

			foreach (
				[
					'portion' => [1, 500, 50],
					'hour' => [1, 10000, 200],
					'gap' => [0, 720, 24],
					'after' => [0, 60, 7],
					'keep' => [90, 3650, 365]
				]
				as $key => $limit
			) {
				if (isset($in[$key])) {
					$new[$key] = (string) self::number($in, $key, $limit[0], $limit[1], $limit[2]);
				}
			}

			if (isset($in['owner'])) {
				$new['owner'] = self::text($in, 'owner', 96);

				if ($new['owner'] !== '' && Webguard_Mail_Studio::email($new['owner']) === '') {
					return 'error_email';
				}
			}

			foreach ($new as $key => $value) {
				$studio->put($key, $value);
			}

			return ['ok' => true];
		});
	}

	// The words that stand in every email, in one language.
	public function saveWords() {
		$this->ask(true, [], function ($in) {
			$studio = $this->studio();
			$id = self::number($in, 'language');
			$all = $studio->data('words', []);

			if (!isset($studio->languages()[$id])) {
				return 'error_request';
			}

			$all[$id] = [];

			foreach (Webguard_Mail_Studio::wordDefaults() as $key => $value) {
				$text =
					isset($in['words']) &&
					is_array($in['words']) &&
					isset($in['words'][$key]) &&
					is_scalar($in['words'][$key])
						? Webguard_Mail_Studio::line($in['words'][$key], 200)
						: '';

				if ($text !== '' && $text !== $value) {
					$all[$id][$key] = $text;
				}
			}

			$studio->keep('words', json_encode((object) $all));

			return ['words' => $studio->words($id)];
		});
	}

	public function saveStates() {
		$this->ask(true, ['localisation/order_status'], function ($in) {
			$studio = $this->studio();
			$out = [];

			foreach ($studio->states() as $id => $is) {
				$new =
					isset($in['states']) && is_array($in['states']) && isset($in['states'][$id])
						? $in['states'][$id]
						: $is;
				$out[$id] = in_array($new, ['bought', 'stop'], true) ? $new : '';
			}

			$studio->keep('states', json_encode((object) $out));

			return ['states' => $this->states($studio)];
		});
	}

	public function kept() {
		$this->ask(false, [], function ($in) {
			return [
				'sizes' => $this->make('Report')->sizes(),
				'older' => $this->make('Setup')->older(),
				'places' => array_values(array_unique(array_column($this->make('Guard')->places(), 'address'))),
				'writes' => $this->make('Guard')->writes()
			];
		});
	}

	// Deletes what Mail keeps. The word has to be typed, because nothing brings it back.
	public function wipe() {
		$this->ask(true, ['customer/customer:modify'], function ($in) {
			if (self::text($in, 'word', 10) !== 'DELETE') {
				return 'error_word';
			}

			$this->make('Setup')->wipe();
		});
	}

	// ---- installing ----

	private function fromList($action) {
		return isset($this->request->get['route']) &&
			$this->request->get['route'] === 'extension/extension/module/' . $action &&
			$this->may('extension/extension/module', 'modify');
	}

	// Safe to repeat. What the owner set, the list and who unsubscribed stay.
	public function install() {
		if ($this->fromList('install')) {
			$this->make('Setup')->run();
		}
	}

	public function uninstall() {
		if ($this->fromList('uninstall')) {
			$this->make('Setup')->remove();
		}
	}

	private static function leads($entry, $code) {
		return isset($entry['href']) &&
			is_string($entry['href']) &&
			preg_match('~[?&;]route=extension/module/' . $code . '(&|$)~', $entry['href']) === 1;
	}

	// Into the WebGuard section, and Mail Check out of the menu. Mail Check itself stays installed.
	public function menu(&$route = '', &$data = [], &$code = '') {
		if (
			!isset($data['menus']) ||
			!is_array($data['menus']) ||
			empty($this->session->data['user_token']) ||
			!$this->may(self::ROUTE)
		) {
			return;
		}

		// Put over an older version: brought up to date with the next page.
		try {
			Webguard_Mail_Studio::quietly(function () {
				if (
					(string) $this->studio()->setting('version') !== self::VERSION &&
					$this->may(self::ROUTE, 'modify') &&
					$this->installed()
				) {
					$this->make('Setup')->run(true);
				}
			});
		} catch (\Throwable $problem) {
			// The menu stands without it.
		}

		$entry = ['name' => 'Email', 'href' => $this->url->link(self::ROUTE, $this->token(), true), 'children' => []];
		$at = null;

		foreach ($data['menus'] as $i => $menu) {
			if (self::leads($menu, 'webguard_mail_check')) {
				unset($data['menus'][$i]);

				continue;
			}

			if (isset($menu['children']) && is_array($menu['children'])) {
				$left = [];

				foreach ($menu['children'] as $child) {
					if (!self::leads($child, 'webguard_mail_check') && !self::leads($child, 'webguard_mail_studio')) {
						$left[] = $child;
					}
				}

				// A menu that held nothing else goes as well.
				if (
					!$left &&
					$menu['children'] &&
					empty($menu['href']) &&
					(!isset($menu['id']) || $menu['id'] !== 'menu-webguard')
				) {
					unset($data['menus'][$i]);

					continue;
				}

				$data['menus'][$i]['children'] = $left;
			}

			if (isset($menu['id']) && $menu['id'] === 'menu-webguard') {
				$at = $i;
			}
		}

		if ($at === null) {
			$data['menus'][] = [
				'id' => 'menu-webguard',
				'icon' => 'fa-shield',
				'name' => 'WebGuard',
				'href' => '',
				'children' => [$entry]
			];
		} else {
			$data['menus'][$at]['children'][] = $entry;
		}

		$data['menus'] = array_values($data['menus']);
	}

	// What the Help window takes along. Nothing about customers or orders.
	// A file with the store's setup and this tool's settings, for who helps. Nothing is sent.
	public function supportPack() {
		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');

			return;
		}

		Webguard_Mail_Studio_Tools::pack($this->registry, self::ROUTE, $this->helpFacts(), 'webguard_mail_');
	}

	private function helpFacts() {
		return [
			'product' => 'email',
			'name' => 'WebGuard Email',
			'version' => self::VERSION,
			'opencart' => defined('VERSION') ? VERSION : '',
			'php' => PHP_VERSION,
			'site' => defined('HTTP_CATALOG') ? HTTP_CATALOG : '',
		];
	}
}
