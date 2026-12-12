<?php
/**
 * WebGuard Sales & Profit: its admin page and the WebGuard section of the menu.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardReportStudio extends Controller {
	const VERSION = '1.1.0';
	const ROUTE = 'extension/module/webguard_report_studio';
	const CODE = 'module_webguard_report_studio';
	const EVENT = 'webguard_report_studio_menu';
	const COST_EVENT = 'webguard_report_studio_cost';

	// Reading a source needs the same permission as OpenCart's own page with that data.
	private $needs = ['orders' => 'sale/order', 'products' => 'catalog/product', 'customers' => 'customer/customer'];

	private $studio;

	private function studio() {
		if (!$this->studio) {
			$this->studio = new Webguard_Report_Studio($this->registry);
		}

		return $this->studio;
	}

	private function costBook() {
		return new Webguard_Report_Costs($this->registry, $this->studio()->facts());
	}

	private function digest() {
		return new Webguard_Report_Digest($this->registry, $this->studio());
	}

	private function mayCost() {
		return $this->user->hasPermission('access', 'sale/order') &&
			$this->user->hasPermission('access', 'catalog/product');
	}

	// Own tables, events and settings. Safe to repeat, and an older version is brought up to date without loss.
	private function setup() {
		$this->studio()->facts()->tables();
		$this->load->model('setting/event');

		foreach ([self::EVENT, self::COST_EVENT] as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}

		// After the menus of the other tools, so that the order is the one of this section.
		$this->model_setting_event->addEvent(
			self::EVENT,
			'admin/view/common/column_left/before',
			self::ROUTE . '/menu',
			1,
			1000
		);
		$this->model_setting_event->addEvent(
			self::COST_EVENT,
			'admin/view/catalog/product_form/after',
			self::ROUTE . '/productForm'
		);
		$this->model_setting_event->addEvent(
			self::COST_EVENT,
			'admin/model/catalog/product/addProduct/after',
			self::ROUTE . '/productSaved'
		);
		$this->model_setting_event->addEvent(
			self::COST_EVENT,
			'admin/model/catalog/product/editProduct/after',
			self::ROUTE . '/productSaved'
		);
		$this->load->model('setting/setting');

		// After an uninstall the settings come back as they were.
		if (!$this->model_setting_setting->getSetting(self::CODE)) {
			$old = [];

			foreach ($this->studio()->facts()->keep('settings') as $name => $value) {
				if (strpos($name, self::CODE . '_') === 0 && is_string($value)) {
					$old[substr($name, strlen(self::CODE) + 1)] = $value;
				}
			}

			$this->keep($old);
		}

		$this->keep(['version' => self::VERSION]);
		$this->studio()->facts()->again();
	}

	// Writes some of the settings and leaves the others as they are.
	private function keep($values) {
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting(self::CODE) + [
			self::CODE . '_status' => '1',
			self::CODE . '_cron' => bin2hex(random_bytes(16))
		];

		foreach ($values as $name => $value) {
			$settings[self::CODE . '_' . $name] = $value;
			$this->config->set(self::CODE . '_' . $name, $value);
		}

		$this->model_setting_setting->editSetting(self::CODE, $settings);
		$this->studio()->facts()->keep('settings', $settings);
	}

	private function upToDate() {
		if ((string) $this->config->get(self::CODE . '_version') !== self::VERSION) {
			$this->setup();
		}
	}

	private function token() {
		return 'user_token=' . $this->session->data['user_token'];
	}

	private function address($route, $more = '') {
		return str_replace('&amp;', '&', $this->url->link($route, $this->token() . $more, true));
	}

	private function frame(&$data, $title) {
		$this->document->setTitle($title);
		$this->document->addStyle('view/stylesheet/webguard_report_studio.css');
		$data['version'] = self::VERSION;
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
	}

	public function index() {
		$data = $this->load->language(self::ROUTE);
		$this->document->addScript('view/javascript/webguard_report_studio.js');
		$this->document->addScript('view/javascript/webguard_report_profit.js');
		$broken = Webguard_Report_Studio::careful(function () {
			Webguard_Report_Studio::clock($this->db);
			$this->studio()->facts()->tables();
			$this->upToDate();
		});

		$columns = [];
		$stores = (int) $this->db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'store`')->row['n'] + 1;

		foreach (Webguard_Report_Studio::groups() as $source => $groups) {
			foreach ($groups as $by) {
				if ($by === 'store' && $stores < 2) {
					continue;
				}

				$columns[$source][$by] = Webguard_Report_Studio::columns($source, $by);

				if (!$this->mayCost()) {
					$columns[$source][$by] = array_diff_key(
						$columns[$source][$by],
						array_flip(Webguard_Report_Studio::secret())
					);
				}
			}
		}

		$allowed = [];

		foreach ($this->needs as $source => $route) {
			if ($this->user->hasPermission('access', $route)) {
				$allowed[] = $source;
			}
		}

		$statuses = [];
		$roles = [];
		Webguard_Report_Studio::careful(function () use (&$roles) {
			$roles = $this->rolesOf();
		});

		// The same statuses as under Settings, also one that is no longer in the store, so that a list of orders misses none.
		Webguard_Report_Studio::careful(function () use (&$statuses) {
			foreach ($this->statusesNow() as $status) {
				$statuses[] = ['id' => (int) $status['id'], 'name' => $status['name']];
			}
		});

		$text = [];

		foreach ($data as $key => $value) {
			if (
				strpos($key, 'js_') === 0 ||
				(strpos($key, 'column_') === 0 && $key !== 'column_left') ||
				strpos($key, 'by_') === 0 ||
				strpos($key, 'source_') === 0 ||
				strpos($key, 'period_') === 0 ||
				strpos($key, 'ready_') === 0 ||
				strpos($key, 'note_') === 0 ||
				strpos($key, 'key_') === 0 ||
				strpos($key, 'explain_') === 0 ||
				strpos($key, 'about_') === 0 ||
				strpos($key, 'maybe') === 0
			) {
				$text[$key] = $value;
			}
		}

		$urls = [];

		foreach (
			[
				'overview',
				'peek',
				'preview',
				'download',
				'reports',
				'save',
				'remove',
				'sendNow',
				'notes',
				'wipe',
				'prepare',
				'profit',
				'product',
				'customer',
				'stock',
				'costs',
				'costSave',
				'costRead',
				'costSaveMany',
				'costUndo',
				'costRemove',
				'costOthers',
				'counted',
				'sentView',
				'partly',
				'refundSave',
				'settings',
				'settingsSave',
				'feeSave',
				'digests',
				'digestSave',
				'digestRemove',
				'digestSend',
				'digestView',
				'calendar'
			]
			as $action
		) {
			$urls[$action] = $this->address(self::ROUTE . '/' . $action);
		}
		$urls['supportPack'] = $this->address(self::ROUTE . '/supportPack');

		$data['setup'] = json_encode(
			[
				'urls' => $urls,
				'help' => $this->helpFacts(),
				'now' => date('Y-m-d H:i:s'),
				'tools' => Webguard_Tools::of($this->registry),
				'text' => $text,
				'columns' => $columns,
				'allowed' => $allowed,
				'statuses' => $statuses,
				'periods' => Webguard_Report_Studio::periods(),
				'canChange' => $this->user->hasPermission('modify', self::ROUTE),
				'cron' => $this->user->hasPermission('modify', self::ROUTE)
					? (defined('HTTPS_CATALOG') ? HTTPS_CATALOG : HTTP_CATALOG) .
						'index.php?route=' .
						self::ROUTE .
						'&key=' .
						$this->config->get(self::CODE . '_cron')
					: '',
				'symbol' => [
					html_entity_decode(
						(string) $this->currency->getSymbolLeft($this->config->get('config_currency')),
						ENT_QUOTES,
						'UTF-8'
					),
					html_entity_decode(
						(string) $this->currency->getSymbolRight($this->config->get('config_currency')),
						ENT_QUOTES,
						'UTF-8'
					)
				],
				'broken' => $broken === '' ? '' : $this->language->get('error_table'),
				'today' => date('Y-m-d'),
				'currency' => (string) $this->config->get('config_currency'),
				'roles' => $roles,
				'stores' => $stores,
				'may' => [
					'orders' => $this->user->hasPermission('access', 'sale/order'),
					'products' => $this->user->hasPermission('access', 'catalog/product'),
					'customers' => $this->user->hasPermission('access', 'customer/customer'),
					'cost' => $this->mayCost(),
					'changeCost' =>
						$this->mayCost() &&
						$this->user->hasPermission('modify', self::ROUTE) &&
						$this->user->hasPermission('modify', 'catalog/product'),
					'changeOrder' =>
						$this->user->hasPermission('modify', self::ROUTE) &&
						$this->user->hasPermission('modify', 'sale/order')
				],
				'parts' => Webguard_Report_Digest::parts(),
				'email' => $this->ownEmail()
			],
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
		);

		$data['hub'] = $this->url->link(self::ROUTE . '/hub', $this->token(), true);
		$data['self'] = $this->url->link(self::ROUTE, $this->token(), true);
		$data['foot'] = sprintf(
			$this->language->get($stores > 1 ? 'text_foot_stores' : 'text_foot'),
			$this->config->get('config_currency'),
			Webguard_Report_Studio::zone(),
			$stores
		);
		$this->frame($data, $data['text_name']);
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	// What each status is taken for, as lists of ids.
	private function rolesOf() {
		$out = ['sale' => [], 'refund' => []];

		foreach ($this->studio()->facts()->roles() as $id => $role) {
			if ($role !== 'out') {
				$out[$role === 'refund' ? 'refund' : 'sale'][] = (int) $id;
			}
		}

		return $out;
	}

	private function ownEmail() {
		$row = $this->db->query(
			'SELECT email FROM `' . DB_PREFIX . 'user` WHERE user_id = ' . (int) $this->user->getId()
		)->row;

		return $row ? (string) $row['email'] : '';
	}

	// WebGuard Home.
	public function hub() {
		$data = $this->load->language(self::ROUTE);
		Webguard_Report_Studio::careful(function () {
			$this->upToDate();
		});
		$text = [];

		foreach ($data as $key => $value) {
			if (strpos($key, 'js_') === 0 || strpos($key, 'home_') === 0 || strpos($key, 'maybe') === 0) {
				$text[$key] = $value;
			}
		}

		$home = $this->homeOf();
		$tools = $home->tools();

		foreach ($tools as &$tool) {
			$tool['href'] = $tool['may'] ? $this->address('extension/module/' . $tool['code']) : '';
		}

		unset($tool);
		$kept = [];

		foreach ($home->kept() as $code => $name) {
			$kept[] = ['code' => $code, 'name' => $name, 'href' => $this->address('extension/module/' . $code)];
		}

		$urls = [];

		foreach (['home', 'find', 'counted', 'prepare', 'supportPack'] as $action) {
			$urls[$action] = $this->address(self::ROUTE . '/' . $action);
		}

		$data['self'] = $this->address(self::ROUTE);

		$currency = $this->config->get('config_currency');
		$data['setup'] = json_encode(
			[
				'urls' => $urls,
				'help' => $this->helpFacts(),
				'text' => $text,
				'tools' => array_values($tools),
				'kept' => $kept,
				'places' => $home->places($text),
				'sales' => $this->user->hasPermission('access', 'sale/order'),
				'cost' => $this->mayCost(),
				'user' => (int) $this->user->getId(),
				'symbol' => [
					html_entity_decode((string) $this->currency->getSymbolLeft($currency), ENT_QUOTES, 'UTF-8'),
					html_entity_decode((string) $this->currency->getSymbolRight($currency), ENT_QUOTES, 'UTF-8')
				]
			],
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
		);
		$this->document->addScript('view/javascript/webguard_home_kit.js');
		$this->document->addScript('view/javascript/webguard_home.js');
		$this->frame($data, $data['hub_title']);
		$this->response->setOutput($this->load->view('extension/module/webguard_report_studio_hub', $data));
	}

	private function homeOf() {
		$this->load->language(self::ROUTE);

		return new Webguard_Home($this->registry, $this->language, function ($value) {
			return $this->money($value);
		});
	}

	// One part of Home at a time: sales, look (what needs a person and the six tools) or story.
	public function home() {
		$this->serve(
			false,
			[],
			function ($in) {
				$part = $this->word($in, 'part', 8);
				$home = $this->homeOf();

				if ($part === 'sales') {
					return $this->homeSales($home, !empty($in['quick']));
				}

				if ($part === 'story') {
					$story = $home->story($this->studio(), isset($in['days']) && $in['days'] === 7 ? 7 : 30);

					foreach ($story['events'] as &$event) {
						$event['href'] =
							$this->address('extension/module/' . Webguard_Home::code($event['tool'])) .
							'#' .
							$event['hash'];
						unset($event['hash']);
					}

					unset($event);

					return $story;
				}

				$look = $home->look($this->studio(), $this->mayCost(), !empty($in['quick']));

				foreach ($look['needs'] as &$need) {
					$need['href'] =
						$this->address($need['route'], $need['query']) .
						($need['hash'] === '' ? '' : '#' . $need['hash']);
					unset($need['route'], $need['query'], $need['hash'], $need['rank']);
				}

				unset($need);

				foreach ($look['areas'] as &$area) {
					$area['href'] = in_array($area['state'], ['away', 'closed'], true)
						? ''
						: $this->address('extension/module/' . Webguard_Home::code($area['tool'])) .
							($area['hash'] === '' ? '' : '#' . $area['hash']);
					unset($area['hash']);
				}

				unset($area);

				foreach ($look['start'] as &$step) {
					$step['href'] = $this->address($step['route']) . '#' . $step['hash'];
					unset($step['route'], $step['hash']);
				}

				unset($step);

				return $look;
			},
			false
		);
	}

	// The same figures as in Reports. While there is much to read it says how much.
	private function homeSales($home, $quick) {
		if (!$this->user->hasPermission('access', 'sale/order')) {
			return ['sales' => null];
		}

		$facts = $this->studio()->facts();
		$known = false;

		if ($quick) {
			Webguard_Report_Studio::careful(function () use ($home, $facts, &$known) {
				$known = $home->newest($facts);
			});
		}

		$wait = $known ? null : $facts->fresh();

		if ($wait) {
			return ['building' => ['left' => $wait[0]]];
		}

		$sales = $home->sales($this->studio(), $this->mayCost());

		foreach (['today', 'week', 'month'] as $key) {
			$one = $sales[$key];
			$one['text'] = $this->money($one['net']);
			$one['was']['text'] = $this->money($one['was']['net']);
			$one['maybe'] = $this->maybe($one['maybe']);

			if ($one['profit']) {
				$value = $one['profit']['value'];
				$one['profit']['text'] = $value === null ? '' : $this->money($value);
				$one['profit']['maybe'] = $value === null ? [] : $this->maybe($one['profit']['maybe']);
				$one['profit']['known'] = $this->percent($one['profit']['known']);
			}

			foreach ($one['line'] as $i => $point) {
				$one['line'][$i]['nowText'] = $point['now'] === null ? '' : $this->money($point['now']);
				$one['line'][$i]['beforeText'] = $this->money($point['before']);
			}

			$sales[$key] = $one;
		}

		return ['sales' => $sales, 'whole' => !$known, 'at' => date('H:i')];
	}

	// Orders by number, products by name or model, customers by name or email. Only what this person may open.
	public function find() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		$text = isset($in['text']) && is_string($in['text']) ? mb_substr(trim($in['text']), 0, 60, 'UTF-8') : '';
		$hits = [];
		$more = $newest = false;
		$p = DB_PREFIX;

		if ($text !== '') {
			$like = "'%" . $this->db->escape(addcslashes($text, '\\%_')) . "%'";
			$stored =
				"'%" . $this->db->escape(addcslashes(htmlspecialchars($text, ENT_COMPAT, 'UTF-8'), '\\%_')) . "%'";

			if (preg_match('/^#?(\d{1,9})$/D', $text, $m) && $this->user->hasPermission('access', 'sale/order')) {
				foreach (
					$this->db->query(
						"SELECT order_id, firstname, lastname FROM `{$p}order` WHERE order_id = " .
							(int) $m[1] .
							' AND order_status_id > 0'
					)->rows
					as $row
				) {
					$hits[] = [
						'kind' => 'order',
						'name' =>
							'#' .
							$row['order_id'] .
							' ' .
							Webguard_Report_Studio::clean($row['firstname'] . ' ' . $row['lastname']),
						'href' => $this->address('sale/order/info', '&order_id=' . (int) $row['order_id'])
					];
				}
			}

			if (mb_strlen($text, 'UTF-8') > 2 && $this->user->hasPermission('access', 'sale/order')) {
				// The newest orders are the ones that are looked for, and that is said.
				$last = (int) $this->db->query("SELECT COALESCE(MAX(order_id), 0) AS m FROM `{$p}order`")->row['m'];
				$newest = $last > 5000;

				foreach (
					$this->db->query(
						"SELECT order_id, firstname, lastname, date_added FROM `{$p}order` WHERE order_id > " .
							($last - 5000) .
							" AND order_status_id > 0 AND (CONCAT(firstname, ' ', lastname) LIKE " .
							$stored .
							' OR email LIKE ' .
							$like .
							') ORDER BY order_id DESC LIMIT 4'
					)->rows
					as $i => $row
				) {
					if ($i > 2) {
						$more = true;
						break;
					}

					$hits[] = [
						'kind' => 'order',
						'name' =>
							'#' .
							$row['order_id'] .
							' ' .
							Webguard_Report_Studio::clean($row['firstname'] . ' ' . $row['lastname']) .
							', ' .
							substr($row['date_added'], 0, 10),
						'href' => $this->address('sale/order/info', '&order_id=' . (int) $row['order_id'])
					];
				}
			}

			if ($this->user->hasPermission('access', 'catalog/product')) {
				foreach (
					$this->db->query(
						"SELECT p.product_id, d.name FROM `{$p}product` p JOIN `{$p}product_description` d ON (d.product_id = p.product_id AND d.language_id = " .
							(int) $this->config->get('config_language_id') .
							') WHERE d.name LIKE ' .
							$stored .
							' OR p.model LIKE ' .
							$like .
							' ORDER BY d.name LIMIT 6'
					)->rows
					as $i => $row
				) {
					if ($i > 4) {
						$more = true;
						break;
					}

					$hits[] = [
						'kind' => 'product',
						'name' => Webguard_Report_Studio::clean($row['name']),
						'href' => $this->address('catalog/product/edit', '&product_id=' . (int) $row['product_id'])
					];
				}
			}

			if ($this->user->hasPermission('access', 'customer/customer')) {
				foreach (
					$this->db->query(
						"SELECT customer_id, firstname, lastname FROM `{$p}customer` WHERE CONCAT(firstname, ' ', lastname) LIKE " .
							$stored .
							' OR email LIKE ' .
							$like .
							' ORDER BY firstname LIMIT 6'
					)->rows
					as $i => $row
				) {
					if ($i > 4) {
						$more = true;
						break;
					}

					$hits[] = [
						'kind' => 'customer',
						'name' => Webguard_Report_Studio::clean($row['firstname'] . ' ' . $row['lastname']),
						'href' => $this->address('customer/customer/edit', '&customer_id=' . (int) $row['customer_id'])
					];
				}
			}
		}

		$this->answer(['hits' => $hits, 'more' => $more, 'newest' => $newest]);
	}

	// The tools in the menu: the six in their order, then older ones nothing else replaces.
	private function tools() {
		$home = new Webguard_Home($this->registry);
		$out = [];

		foreach ($home->tools() as $tool) {
			if ($tool['may']) {
				$out[$tool['code']] = $tool['name'];
			}
		}

		return $out + $home->kept();
	}

	// ---- answers for the page ----

	private function answer($data) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function problem($key) {
		$this->answer(['error' => $this->language->get($key)]);

		return false;
	}

	public function supportPack() {
		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');

			return;
		}

		$db = $this->db;
		Webguard_Tools::pack($this->registry, self::ROUTE, $this->helpFacts(), 'webguard_report', [
			'counts' => function () use ($db) {
				return Webguard_Report_Studio::supportCounts($db);
			}
		]);
	}

	// The sent JSON, or false when the request is not allowed.
	private function input($change, $limit = 65536) {
		$this->load->language(self::ROUTE);

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			return $this->problem('error_request');
		}

		if (!$this->user->hasPermission($change ? 'modify' : 'access', self::ROUTE)) {
			return $this->problem('error_permission');
		}

		$in = json_decode((string) file_get_contents('php://input', false, null, 0, $limit), true);

		return is_array($in) ? $in : $this->problem('error_request');
	}

	// Answers one call. Nothing that goes wrong inside is shown to the person or stops the store.
	private function serve($change, $routes, $work, $facts = true, $limit = 65536) {
		$in = $this->input($change, $limit);

		if ($in === false) {
			return;
		}

		foreach ($routes as $one) {
			[$kind, $route] = explode(':', $one);

			if (!$this->user->hasPermission($kind, $route)) {
				return $this->problem($kind === 'modify' ? 'error_permission' : 'error_source');
			}
		}

		$before = null;
		$before = set_error_handler(function ($level, $message, $file = '', $line = 0) use (&$before) {
			if (error_reporting() & $level && in_array($level, [E_WARNING, E_USER_WARNING], true)) {
				throw new Exception($message);
			}

			return $before ? call_user_func($before, $level, $message, $file, $line) : false;
		});

		try {
			Webguard_Report_Studio::clock($this->db);
			$this->upToDate();
			$wait = $facts ? $this->studio()->facts()->fresh() : null;
			$answer = $wait ? ['building' => ['left' => $wait[0]]] : $work($in);
			restore_error_handler();

			return is_string($answer) ? $this->problem($answer) : $this->answer($answer);
		} catch (\Throwable $problem) {
			restore_error_handler();
			$this->log->write('Report Studio: ' . $problem->getMessage());

			return $this->problem('error_table');
		}
	}

	private function word($in, $key, $length = 100) {
		return isset($in[$key]) && is_scalar($in[$key])
			? mb_substr(
				trim((string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string) $in[$key])),
				0,
				$length,
				'UTF-8'
			)
			: '';
	}

	// The chosen days and the days they are compared with, '' for none.
	private function dates($in) {
		$today = date('Y-m-d');
		$period = $this->word($in, 'period', 12);

		if ($period === '') {
			$days = isset($in['days']) && in_array($in['days'], [7, 30, 90, 365], true) ? $in['days'] : 30;
			$from = date('Y-m-d', strtotime($today . ' -' . ($days - 1) . ' days'));
			$to = $today;
		} elseif (in_array($period, ['this_month', 'last_month', 'this_year', 'last_year'], true)) {
			[$from, $to] = Webguard_Report_Studio::span(['period' => $period], $today);
		} elseif ($period === 'all') {
			$from = $this->studio()->firstDay();
			$to = $today;
		} else {
			$from = Webguard_Report_Studio::day($this->word($in, 'from', 10));
			$to = Webguard_Report_Studio::day($this->word($in, 'to', 10));
			$from = $from === '' ? ($to === '' ? date('Y-m-d', strtotime($today . ' -29 days')) : $to) : $from;
			$to = $to === '' ? $from : $to;

			if (strcmp($from, $to) > 0) {
				[$from, $to] = [$to, $from];
			}
		}

		$compare = $this->word($in, 'compare', 8);
		$cfrom = $cto = '';

		if ($period === 'all' || $compare === 'none') {
			return [$from, $to, '', ''];
		}

		if ($compare === 'custom') {
			$cfrom = Webguard_Report_Studio::day($this->word($in, 'cfrom', 10));
			$cto = Webguard_Report_Studio::day($this->word($in, 'cto', 10));
			$cto = $cto === '' ? $cfrom : $cto;
			$cfrom = $cfrom === '' ? $cto : $cfrom;

			if (strcmp($cfrom, $cto) > 0) {
				[$cfrom, $cto] = [$cto, $cfrom];
			}
		} else {
			[$cfrom, $cto] = Webguard_Report_Studio::before($from, $to, $period, $compare);
		}

		return [$from, $to, $cfrom, $cto];
	}

	private function range($d) {
		return ['from' => $d[0], 'to' => $d[1], 'cfrom' => $d[2], 'cto' => $d[3]];
	}

	// One number next to the one before.
	private function tile($id, $now, $was, $type, $extra = []) {
		$show = function ($value) use ($type) {
			return $value === null
				? ''
				: ($type === 'money'
					? $this->money($value)
					: ($type === 'percent'
						? $this->percent($value)
						: number_format($value)));
		};

		return [
			'id' => $id,
			'value' => $now,
			'now' => $show($now),
			'was' => $show($was),
			'change' =>
				$type !== 'percent' && $now !== null && $was !== null && $was > 0
					? (int) round((($now - $was) / $was) * 100)
					: null
		] + $extra;
	}

	private function percent($value) {
		if ($value === null) {
			return '';
		}

		$text = number_format($value, 1);

		return ($text === '0.0' || $text === '-0.0' ? '0' : ($text === '100.0' ? '100' : $text)) . '%';
	}

	// What is taken for granted, with its money written out.
	private function maybe($list) {
		$out = [];

		foreach ($list as $id => $n) {
			$out[] = [
				'id' => $id,
				'n' => $n,
				'text' => in_array($id, ['auto', 'late', 'fees'], true) ? $this->money($n) : number_format($n)
			];
		}

		return $out;
	}

	private function profitTile($is, $was, $d) {
		$extra = [
			'exact' => $is['exact'],
			'known' => $this->percent($is['known']),
			'margin' => $this->percent($is['margin']),
			'nofee' => !empty($is['nofee']),
			'none' => !$is['exact'] && $is['knet'] <= 0,
			'products' => $is['exact'] ? 0 : $this->costBook()->unknownCount($d[0], $d[1])
		];

		return $this->tile(
			'profit',
			$is['profit'],
			$was && $is['exact'] && $was['exact'] ? $was['profit'] : null,
			'money',
			$extra
		);
	}

	// A line over time with its comparison laid under it, day by day.
	private function seriesOf($d, $pick = []) {
		$now = $this->studio()->series($d[0], $d[1], $pick);
		$was = $d[2] === '' ? null : $this->studio()->series($d[2], $d[3], $pick);
		$out = [];

		foreach ($now['points'] as $i => $point) {
			$old = $was && $was['unit'] === $now['unit'] && isset($was['points'][$i]) ? $was['points'][$i] : null;
			$point['text'] = $this->money($point['value']);
			$point['before'] = $old ? $old['value'] : 0;
			$point['before_text'] = $old ? $this->money($old['value']) : '';
			$point['day_before'] = $old ? $old['day'] : '';
			$out[] = $point;
		}

		return [
			'unit' => $now['unit'],
			'days' => $out,
			'uneven' => $was && $was['unit'] === $now['unit'] ? count($was['points']) - count($now['points']) : 0
		];
	}

	private function mayRead($definition) {
		foreach (Webguard_Report_Studio::routes($definition) as $route) {
			if (!$this->user->hasPermission('access', $route)) {
				return false;
			}
		}

		return true;
	}

	// What a person sees as column heads, also used for files.
	public function heads($definition) {
		$out = [$this->language->get('by_' . $definition['by'])];

		foreach ($definition['columns'] as $id) {
			$out[] = $this->language->get('column_' . $id);
		}

		return $out;
	}

	private function money($value) {
		return Webguard_Report_Studio::money($this->currency, $this->config->get('config_currency'), $value);
	}

	// Small pictures of products, by product id.
	private function pictures($rows) {
		$ids = [];

		foreach ($rows as $row) {
			if (!empty($row['pid'])) {
				$ids[] = (int) $row['pid'];
			}
		}

		$out = [];

		if ($ids) {
			$this->load->model('tool/image');

			foreach (
				$this->db->query(
					'SELECT product_id, image FROM `' .
						DB_PREFIX .
						'product` WHERE product_id IN (' .
						implode(',', array_unique($ids)) .
						')'
				)->rows
				as $row
			) {
				$name = html_entity_decode((string) $row['image'], ENT_QUOTES, 'UTF-8');

				if ($name !== '' && is_file(DIR_IMAGE . $name)) {
					$out[(int) $row['product_id']] = html_entity_decode(
						(string) $this->model_tool_image->resize($row['image'], 80, 80),
						ENT_QUOTES,
						'UTF-8'
					);
				}
			}
		}

		return $out;
	}

	// Reads orders that are new or changed. Asked again and again while there is much to read.
	public function prepare() {
		$this->serve(
			false,
			[],
			function ($in) {
				$facts = $this->studio()->facts();
				$wait = $facts->fresh(1.2, 1);

				if ($wait) {
					return ['building' => ['left' => $wait[0]]];
				}

				// Now and then, or when asked for, the order lines are compared as well.
				if (!empty($in['look']) && !$facts->look($in['look'] === 'now')) {
					return ['looking' => true];
				}

				return ['ready' => true, 'changed' => (bool) $facts->stale()];
			},
			false
		);
	}

	// The first tab: some days next to the days they are compared with.
	public function overview() {
		$this->serve(false, ['access:sale/order'], function ($in) {
			$d = $this->dates($in);
			$studio = $this->studio();
			$is = $studio->sums($d[0], $d[1]);
			$was = $d[2] === '' ? null : $studio->sums($d[2], $d[3]);
			$of = function ($key) use ($was) {
				return $was ? $was[$key] : null;
			};
			$tiles = [$this->tile('net', $is['net'], $of('net'), 'money')];
			$tiles[] = $this->mayCost()
				? $this->profitTile($is, $was, $d)
				: $this->tile('items', $is['items'], $of('items'), 'number');
			$tiles[] = $this->tile('orders', $is['orders'], $of('orders'), 'number', ['refunded' => $is['refunded']]);
			$tiles[] = $this->tile(
				'average',
				$is['orders'] ? $is['average'] : null,
				$was && $was['orders'] ? $was['average'] : null,
				'money'
			);
			$tiles[0]['maybe'] = $tiles[3]['maybe'] = $this->maybe($studio->maybe($is, $d[0], $d[1], ['net']));

			if ($this->mayCost()) {
				$tiles[1]['maybe'] = $this->maybe($studio->maybe($is, $d[0], $d[1], ['net', 'profit']));
			}

			$line = $this->seriesOf($d);

			if (!$this->mayCost()) {
				foreach ($line['days'] as &$day) {
					unset($day['profit'], $day['missing']);
				}

				unset($day);
			}

			$last = $studio->lastOrders();

			foreach ($last as &$order) {
				$order['total'] = $this->money($order['total']);
				$order['href'] = $this->address('sale/order/info', '&order_id=' . $order['id']);
			}

			unset($order);
			$result = $studio->run(
				[
					'source' => 'orders',
					'by' => 'product',
					'period' => 'custom',
					'from' => $d[0],
					'to' => $d[1],
					'columns' => ['net', 'items'],
					'sort' => 'net',
					'down' => true
				],
				6,
				0,
				false
			);
			$pictures = $this->pictures($result['rows']);
			$top = [];

			foreach ($result['rows'] as $row) {
				$top[] = [
					'pid' => (int) $row['pid'],
					'label' => $row['label'],
					'value' => $row['net'],
					'text' => $this->money($row['net']),
					'picture' => isset($pictures[(int) $row['pid']]) ? $pictures[(int) $row['pid']] : '',
					'items' => $row['items']
				];
			}

			return [
				'range' => $this->range($d),
				'tiles' => $tiles,
				'unit' => $line['unit'],
				'days' => $line['days'],
				'uneven' => $line['uneven'],
				'times' => $studio->times($d[0], $d[1]),
				'last' => $last,
				'top' => $top
			];
		});
	}

	// How a figure is counted: the rules, the sum line by line, and the way from the total of the store's dashboard.
	public function counted() {
		$this->serve(false, ['access:sale/order'], function ($in) {
			$d = $this->dates($in);
			$studio = $this->studio();
			$figure = $this->word($in, 'figure', 8);
			$figure = in_array($figure, ['net', 'profit', 'margin', 'cost', 'orders', 'average', 'items'], true)
				? $figure
				: 'net';

			if (in_array($figure, ['profit', 'margin', 'cost'], true) && !$this->mayCost()) {
				return 'error_source';
			}

			// A customer's page has the sums of that customer. Other picks have the rules only.
			$pick = Webguard_Report_Studio::normal(['pick' => isset($in['pick']) ? $in['pick'] : null])['pick'];

			if ($pick && $pick['by'] === 'customer' && !$this->user->hasPermission('access', 'customer/customer')) {
				return 'error_source';
			}

			$roles = [];

			foreach ($this->statusesNow() as $status) {
				$roles[$status['role']][] = $status['name'];
			}

			$out = [
				'figure' => $figure,
				'range' => $this->range($d),
				'roles' => $roles,
				'zone' => Webguard_Report_Studio::zone(),
				'stores' => (int) $this->db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'store`')->row['n'] + 1,
				'shipmode' => $studio->facts()->shipMode(),
				'lines' => [],
				'bridge' => []
			];

			if ($pick && $pick['by'] !== 'customer') {
				return $out;
			}

			$is = $studio->sums($d[0], $d[1], $pick);
			$all = $studio->dashboard($d[0], $d[1], $pick);
			$net = [
				['tax', -$is['tax']],
				['shipping', -$is['shipping']],
				['other', -$is['other']],
				['sold', -$is['sold']],
				['paid', $is['paid']],
				['rest', -$is['rest']],
				['part', -$is['part']]
			];

			if ($figure === 'net') {
				$out['lines'] = $this->sumLines(
					array_merge([['counted', $is['total'] - $is['refunds'], $is['orders']]], $net),
					['net', $is['net']]
				);
			} elseif ($figure === 'orders') {
				$out['numbers'] = [
					['all', number_format($all['n'])],
					['left', '-' . number_format($all['outn'])],
					['refunded', '-' . number_format($is['refunded'])],
					['orders', number_format($is['orders'])]
				];
			} elseif ($figure === 'average') {
				$out['numbers'] = [
					['net', $this->money($is['net'])],
					['orders', number_format($is['orders'])],
					['average', $this->money($is['average'])]
				];
			} elseif ($figure !== 'items' && ($is['exact'] || $is['knet'] > 0)) {
				$out['lines'] = $this->sumLines(
					[
						['net', $is['net']],
						['unknown', $is['knet'] - $is['net']],
						['cost', -$is['cost']],
						['fees', -$is['fees']],
						['shipresult', $is['shipresult']],
						['otherresult', $is['otherresult']]
					],
					['profit', $is['profit']]
				);
				$out['known'] = $is['exact'] ? '' : $this->percent($is['known']);
				$out['margin'] = $this->percent($is['margin']);
				$out['knet'] = $this->money($is['knet']);
			} elseif ($figure !== 'items') {
				$out['unknown'] = true;
			}

			if ($figure === 'net' || $figure === 'orders') {
				$out['bridge'] = $this->sumLines(
					array_merge(
						[
							['dashboard', $all['total'], $all['n']],
							['left', -$all['outsum'], $all['outn']],
							['refunds', -$is['refunds'], $is['refunded']]
						],
						$net
					),
					['net', $is['net']]
				);
			}

			return $out;
		});
	}

	// Lines that end at their result to the cent. What rounding leaves stands in a line of its own.
	private function sumLines($lines, $end) {
		$places = (int) $this->currency->getDecimalPlace($this->config->get('config_currency'));
		$out = [];
		$sum = 0;

		foreach ($lines as $i => $line) {
			$value = round($line[1], $places);
			$sum += $value;

			if ($i === 0 || abs($value) > 0) {
				$out[] = [
					'id' => $line[0],
					'text' => ($i && $value > 0 ? '+' : '') . $this->money($value),
					'n' => isset($line[2]) ? $line[2] : null,
					'value' => $value
				];
			}
		}

		$left = round(round($end[1], $places) - $sum, $places);

		if (abs($left) > 0) {
			$out[] = [
				'id' => 'rounding',
				'text' => ($left > 0 ? '+' : '') . $this->money($left),
				'n' => null,
				'value' => $left
			];
		}

		$out[] = [
			'id' => $end[0],
			'text' => $this->money($end[1]),
			'n' => null,
			'value' => round($end[1], $places),
			'end' => true
		];

		return $out;
	}

	// From what customers paid to what is left.
	public function profit() {
		$this->serve(false, ['access:sale/order', 'access:catalog/product'], function ($in) {
			$d = $this->dates($in);
			$studio = $this->studio();
			$is = $studio->sums($d[0], $d[1]);
			$was = $d[2] === '' ? null : $studio->sums($d[2], $d[3]);
			$steps = [];
			$both = $was && $is['exact'] && $was['exact'];
			$step = function ($id, $kind, $key, $sign = 1) use (&$steps, $is, $was, $both) {
				$value = is_callable($key) ? $key($is) : $sign * $is[$key];
				$old = $was ? (is_callable($key) ? $key($was) : $sign * $was[$key]) : null;

				// Two partial figures are not compared.
				if (!$both && in_array($id, ['unknown', 'cost', 'fees', 'shipresult', 'otherresult', 'profit'], true)) {
					$old = null;
				}

				$steps[] = [
					'id' => $id,
					'kind' => $kind,
					'value' => round($value, 4) + 0,
					'text' => ($kind === 'step' && $value > 0 ? '+' : '') . $this->money($value),
					'was' => $old === null ? '' : $this->money($old)
				];
			};
			$step('before', 'sum', function ($x) {
				return $x['total'] + $x['discount'];
			});
			$step('discount', 'step', 'discount', -1);
			$step('total', 'sum', 'total');
			$step('refunds', 'step', 'refunds', -1);

			if (abs($is['part']) >= 0.005) {
				$step('part', 'step', 'part', -1);
			}

			$step('tax', 'step', 'tax', -1);
			$step('shipping', 'step', 'shipping', -1);

			foreach (['other' => -1, 'sold' => -1, 'paid' => 1, 'rest' => -1] as $id => $sign) {
				if (abs($is[$id]) >= 0.005) {
					$step($id, 'step', $id, $sign);
				}
			}

			$step('net', 'sum', 'net');

			if (!$is['exact']) {
				$step('unknown', 'step', function ($x) {
					return $x['knet'] - $x['net'];
				});
			}

			if ($is['exact'] || $is['knet'] > 0) {
				$step('cost', 'step', 'cost', -1);
				$step('fees', 'step', 'fees', -1);

				if (abs($is['shipresult']) >= 0.005) {
					$step('shipresult', 'step', 'shipresult');
				}

				if (abs($is['otherresult']) >= 0.005) {
					$step('otherresult', 'step', 'otherresult');
				}

				$step('profit', 'end', 'profit');
			}

			$tiles = [
				$this->tile('net', $is['net'], $was ? $was['net'] : null, 'money'),
				$this->profitTile($is, $was, $d),
				$this->tile(
					'margin',
					$is['margin'],
					$was && $is['exact'] && $was['exact'] ? $was['margin'] : null,
					'percent',
					['exact' => $is['exact']]
				),
				$this->tile('cost', $is['cost'], $was && $is['exact'] && $was['exact'] ? $was['cost'] : null, 'money', [
					'exact' => $is['exact']
				])
			];
			$open = array_filter($studio->partly($d[0], $d[1], 5000), function ($x) {
				return $x['amount'] === null;
			});
			$parts = count(
				array_filter($open, function ($x) {
					return $x['part'];
				})
			);
			$weak = $studio->weak($d[0], $d[1]);
			$pictures = $this->pictures(array_merge($weak['loss'], $weak['little']));

			foreach (['loss', 'little'] as $list) {
				foreach ($weak[$list] as &$row) {
					$row = [
						'pid' => (int) $row['pid'],
						'label' => $row['label'],
						'net' => $this->money($row['net']),
						'profit' => $this->money($row['profit']),
						'margin' => $this->percent($row['margin']),
						'known' => $row['known'] < 100 ? $this->percent($row['known']) : '',
						'items' => $row['items'],
						'picture' => isset($pictures[(int) $row['pid']]) ? $pictures[(int) $row['pid']] : ''
					];
				}

				unset($row);
			}

			$tiles[0]['maybe'] = $this->maybe($studio->maybe($is, $d[0], $d[1], ['net']));
			$tiles[1]['maybe'] = $tiles[2]['maybe'] = $this->maybe(
				$studio->maybe($is, $d[0], $d[1], ['net', 'profit'])
			);
			$tiles[3]['maybe'] = array_values(
				array_filter($tiles[1]['maybe'], function ($m) {
					return $m['id'] === 'late';
				})
			);

			return [
				'range' => $this->range($d),
				'tiles' => $tiles,
				'steps' => $steps,
				'exact' => $is['exact'],
				'known' => $this->percent($is['known']),
				'none' => !$is['exact'] && $is['knet'] <= 0,
				'empty' => !$is['orders'] && !$is['refunded'],
				'maybe' => $this->maybe($studio->maybe($is, $d[0], $d[1], ['net', 'profit'])),
				'missing' => $is['exact'] ? 0 : $this->costBook()->unknownCount($d[0], $d[1]),
				'feeless' => $studio->feeless($d[0], $d[1]),
				'partly' => $parts,
				'returned' => count($open) - $parts,
				'stray' => $is['exact'] ? 0 : $this->costBook()->strayCount($d[0], $d[1]),
				'shipmode' => $studio->facts()->shipMode(),
				'weak' => $weak
			];
		});
	}

	// The page of one product.
	public function product() {
		$this->serve(false, ['access:sale/order', 'access:catalog/product'], function ($in) {
			$studio = $this->studio();
			$pid = isset($in['id']) && is_scalar($in['id']) ? (int) $in['id'] : 0;
			$product = $pid > 0 ? $studio->product($pid) : null;

			if (!$product) {
				return 'error_product';
			}

			$d = $this->dates($in);
			$is = $studio->productSums($pid, $d[0], $d[1]);
			$was = $d[2] === '' ? null : $studio->productSums($pid, $d[2], $d[3]);
			$pick = ['by' => 'product', 'id' => (string) $pid, 'name' => $product['name']];
			$line = $this->seriesOf($d, $pick);
			$buyers = [];

			foreach (
				$this->user->hasPermission('access', 'customer/customer')
					? $studio->run(
						[
							'source' => 'orders',
							'by' => 'customer',
							'period' => 'custom',
							'from' => $d[0],
							'to' => $d[1],
							'columns' => ['orders', 'last'],
							'sort' => 'orders',
							'down' => true,
							'pick' => $pick
						],
						8,
						0,
						false
					)['rows']
					: []
				as $row
			) {
				$buyers[] = [
					'id' => $row['gid'],
					'name' => $row['label'],
					'n' => $row['orders'],
					'last' => $row['last']
				];
			}

			$together = $studio->together($pid, $d[0], $d[1]);
			$pictures = $this->pictures(array_merge($together, [['pid' => $pid]]));

			foreach ($together as &$row) {
				$row['picture'] = isset($pictures[$row['pid']]) ? $pictures[$row['pid']] : '';
			}

			unset($row);
			$stock = null;

			foreach ($product['here'] && $product['counts'] ? $studio->stock(30, 100000) : [] as $row) {
				if ($row['pid'] === $pid) {
					$stock = $row;
				}
			}

			$cost = $this->costBook()->current($pid);
			$product['price'] = $product['price'] === null ? '' : $this->money($product['price']);
			$product['picture'] = isset($pictures[$pid]) ? $pictures[$pid] : '';
			$product['edit'] = $product['here'] ? $this->address('catalog/product/edit', '&product_id=' . $pid) : '';

			return [
				'range' => $this->range($d),
				'product' => $product,
				'pick' => $pick,
				'tiles' => [
					$this->tile('net', $is['net'], $was ? $was['net'] : null, 'money'),
					$this->profitTile($is, $was, $d),
					$this->tile('items', $is['items'], $was ? $was['items'] : null, 'number'),
					$this->tile('orders', $is['orders'], $was ? $was['orders'] : null, 'number')
				],
				'maybe' => $this->maybe(
					$studio->maybe(
						[
							'late' => $is['late'],
							'exact' => $is['exact'],
							'knet' => $is['knet'],
							'orders' => $is['orders']
						] + $studio->sums($d[0], $d[1], $pick),
						$d[0],
						$d[1],
						['net', 'profit', 'line'],
						$pick
					)
				),
				'margin' => $is['exact'] ? $this->percent($is['margin']) : '',
				'unit' => $line['unit'],
				'days' => $line['days'],
				'uneven' => $line['uneven'],
				'buyers' => $buyers,
				'buyerCount' => $is['buyers'],
				'mayBuyers' => $this->user->hasPermission('access', 'customer/customer'),
				'together' => $together,
				'forecast' => $stock,
				'cost' => $cost,
				'costText' => $cost === null ? '' : $this->money($cost),
				'history' => $this->historyOf($pid)
			];
		});
	}

	// The page of one customer, with or without an account.
	public function customer() {
		$this->serve(false, ['access:sale/order', 'access:customer/customer'], function ($in) {
			$studio = $this->studio();
			$buyer = mb_strtolower($this->word($in, 'id', 96), 'UTF-8');
			$customer = $buyer === '' ? null : $studio->customer($buyer);

			if (!$customer) {
				return 'error_customer';
			}

			$d = $this->dates($in);
			$pick = ['by' => 'customer', 'id' => $buyer, 'name' => $customer['name']];
			$is = $studio->sums($d[0], $d[1], $pick);
			$was = $d[2] === '' ? null : $studio->sums($d[2], $d[3], $pick);
			$all = $studio->sums('', '', $pick);
			$tiles = [$this->tile('net', $is['net'], $was ? $was['net'] : null, 'money')];

			if ($this->mayCost()) {
				$tiles[] = $this->profitTile($is, $was, $d);
			}

			$tiles[] = $this->tile('orders', $is['orders'], $was ? $was['orders'] : null, 'number');
			$tiles[] = $this->tile(
				'average',
				$is['orders'] ? $is['average'] : null,
				$was && $was['orders'] ? $was['average'] : null,
				'money'
			);
			$usual = [];
			$result = $studio->run(
				[
					'source' => 'orders',
					'by' => 'product',
					'period' => 'all',
					'columns' => ['items', 'net', 'orders', 'last'],
					'sort' => 'items',
					'down' => true,
					'pick' => $pick
				],
				10,
				0,
				false
			);
			$pictures = $this->pictures($result['rows']);

			foreach ($result['rows'] as $row) {
				$usual[] = [
					'pid' => (int) $row['pid'],
					'name' => $row['label'],
					'items' => $row['items'],
					'orders' => $row['orders'],
					'net' => $this->money($row['net']),
					'last' => $row['last'],
					'picture' => isset($pictures[(int) $row['pid']]) ? $pictures[(int) $row['pid']] : ''
				];
			}

			$orders = $studio->lastOrders("o.buyer = '" . $this->db->escape($buyer) . "'", 10);

			foreach ($orders as &$order) {
				$order['total'] = $this->money($order['total']);
				$order['href'] = $this->address('sale/order/info', '&order_id=' . $order['id']);
			}

			unset($order);
			$line = $this->seriesOf($d, $pick);

			foreach ($line['days'] as &$day) {
				unset($day['profit'], $day['missing']);
			}

			unset($day);
			$customer['edit'] = $customer['account']
				? $this->address('customer/customer/edit', '&customer_id=' . $customer['account'])
				: '';

			return [
				'maybe' => $this->maybe(
					$studio->maybe($is, $d[0], $d[1], $this->mayCost() ? ['net', 'profit'] : ['net'], $pick)
				),
				'range' => $this->range($d),
				'customer' => $customer,
				'pick' => $pick,
				'tiles' => $tiles,
				'all' => [
					'orders' => $all['orders'],
					'net' => $this->money($all['net']),
					'refunded' => $all['refunded'],
					'profit' =>
						$this->mayCost() && ($all['exact'] || $all['knet'] > 0) ? $this->money($all['profit']) : '',
					'known' => $all['exact'] ? '' : $this->percent($all['known'])
				],
				'unit' => $line['unit'],
				'days' => $line['days'],
				'uneven' => $line['uneven'],
				'usual' => $usual,
				'orders' => $orders
			];
		});
	}

	public function stock() {
		$this->serve(false, ['access:sale/order', 'access:catalog/product'], function ($in) {
			$days = isset($in['pace']) && $in['pace'] === 90 ? 90 : 30;
			$rows = $this->studio()->stock($days, 100000);
			$count = ['soon' => 0, 'out' => 0, 'all' => count($rows)];

			foreach ($rows as $row) {
				$count['out'] += $row['stock'] <= 0 ? 1 : 0;
				$count['soon'] += $row['stock'] > 0 && $row['stock'] < $row['items'] ? 1 : 0;
			}

			// Sold out first, then what has least in stock for what was sold.
			$rows = array_slice($rows, 0, 1000);
			$pictures = $this->pictures($rows);

			foreach ($rows as &$row) {
				$row['picture'] = isset($pictures[$row['pid']]) ? $pictures[$row['pid']] : '';
			}

			unset($row);

			return ['pace' => $days, 'count' => $count, 'rows' => $rows];
		});
	}

	// The list of costs.
	public function costs() {
		$this->serve(false, ['access:sale/order', 'access:catalog/product'], function ($in) {
			return $this->costsList($in);
		});
	}

	private function costsList($in) {
		$page = isset($in['page']) && is_int($in['page']) ? max(0, min(100000, $in['page'])) : 0;
		$only = $this->word($in, 'only', 8);
		$d = $this->dates($in);
		$out = $this->costBook()->rows(
			$this->word($in, 'find', 60),
			in_array($only, ['missing', 'sold', 'period'], true) ? $only : '',
			$page * 50,
			50,
			$d
		);
		$out['range'] = $this->range($d);
		$pictures = $this->pictures($out['rows']);

		foreach ($out['rows'] as &$row) {
			$row['priceText'] = $row['price'] === null ? '' : $this->money($row['price']);
			$row['netText'] = $this->money($row['net']);
			$row['marginText'] = $this->percent($row['margin']);
			$row['picture'] = isset($pictures[$row['pid']]) ? $pictures[$row['pid']] : '';
		}

		unset($row);

		if ($page === 0) {
			$is = $this->studio()->sums(date('Y-m-d', strtotime('-89 days')), date('Y-m-d'));
			$out['known'] = $this->percent($is['known']);
			$out['exact'] = $is['exact'];
			$out['sold'] = $is['orders'] > 0;
			$out['last'] = $this->costBook()->lastChange();
			$out['others'] = $this->costBook()->otherCount();
		}

		return $out + ['page' => $page];
	}

	// The first lines of several reports at once, for the cards.
	public function peek() {
		$this->serve(false, [], function ($in) {
			$out = [];

			foreach (
				isset($in['reports']) && is_array($in['reports']) ? array_slice($in['reports'], 0, 12) : []
				as $one
			) {
				$definition = Webguard_Report_Studio::normal($one);

				if (!$this->mayRead($definition)) {
					$out[] = null;

					continue;
				}

				$result = $this->studio()->run($definition, 12);
				$id = $result['definition']['columns'][0];
				$type = $result['types'][$id];
				$lines = [];

				foreach ($result['rows'] as $row) {
					$lines[] = [
						$row['label'],
						$row[$id] === null
							? ''
							: ($type === 'money'
								? $this->money($row[$id])
								: ($type === 'percent'
									? $this->percent($row[$id])
									: (string) $row[$id])),
						in_array($type, ['money', 'number', 'percent'], true) ? $row[$id] : null
					];
				}

				$out[] = ['count' => $result['count'], 'lines' => $lines];
			}

			return ['reports' => $out];
		});
	}

	public function preview() {
		$this->serve(false, [], function ($in) {
			$definition = Webguard_Report_Studio::normal($in);

			if (!$this->mayRead($definition)) {
				return 'error_source';
			}

			$result = $this->studio()->run(
				$definition,
				in_array($definition['by'], ['day', 'week', 'month'], true) ? 400 : 100
			);
			$format = function ($id, $value) use ($result) {
				if ($value === null) {
					return '';
				}

				$type = $result['types'][$id];

				return $type === 'money'
					? $this->money($value)
					: ($type === 'percent'
						? $this->percent($value)
						: (is_int($value)
							? number_format($value)
							: $value));
			};
			$rows = $values = $ids = [];

			foreach ($result['rows'] as $row) {
				$line = [$row['label']];
				$raw = [];
				$ids[] = (string) $row['gid'];

				foreach ($result['definition']['columns'] as $id) {
					$line[] = $format($id, $row[$id]);
					$raw[] = in_array($result['types'][$id], ['number', 'money', 'percent'], true) ? $row[$id] : null;
				}

				$rows[] = $line;
				$values[] = $raw;
			}

			$totals = [];

			foreach ($result['totals'] as $id => $value) {
				$totals[] = $format($id, $value);
			}

			[$from, $to] = Webguard_Report_Studio::span($result['definition'], date('Y-m-d'));
			$before =
				$result['definition']['compare'] === ''
					? ['', '']
					: Webguard_Report_Studio::before(
						$from,
						$to,
						$result['definition']['period'],
						$result['definition']['compare']
					);

			$maybe = $this->studio()->maybeIn($result);

			return [
				'definition' => $result['definition'],
				'maybe' => $this->maybe(
					$maybe['columns']
						? array_intersect_key(
							$maybe['why'],
							array_flip(call_user_func_array('array_merge', array_values($maybe['columns'])))
						)
						: []
				),
				'maybeColumns' => array_keys($maybe['columns']),
				'range' => $this->range(
					$from !== '' && $to !== '' ? [$from, $to, $before[0], $before[1]] : ['', '', '', '']
				),
				'rows' => $rows,
				'values' => $values,
				'ids' => $ids,
				'order' => $this->user->hasPermission('access', 'sale/order')
					? $this->address('sale/order/info', '&order_id=')
					: '',
				'pictures' => $this->rowPictures($result['rows']),
				'totals' => $totals,
				'count' => $result['count']
			];
		});
	}

	private function rowPictures($rows) {
		$pictures = $this->pictures($rows);

		if (!$pictures) {
			return [];
		}

		return array_map(function ($row) use ($pictures) {
			return isset($row['pid'], $pictures[(int) $row['pid']]) ? $pictures[(int) $row['pid']] : '';
		}, $rows);
	}

	public function download() {
		$this->load->language(self::ROUTE);

		$post = $this->request->post;
		$json =
			isset($post['definition']) && is_string($post['definition'])
				? base64_decode(strtr($post['definition'], '-_', '+/'))
				: '';
		$in = json_decode((string) $json, true);
		$definition = Webguard_Report_Studio::normal($in);

		if (
			$this->request->server['REQUEST_METHOD'] !== 'POST' ||
			!is_array($in) ||
			!$this->user->hasPermission('access', self::ROUTE) ||
			!$this->mayRead($definition)
		) {
			$this->response->redirect($this->address(self::ROUTE));

			return;
		}

		$format = isset($post['format']) && $post['format'] === 'csv' ? 'csv' : 'xlsx';
		$this->upToDate();

		for ($i = 0; $i < 15 && $this->studio()->facts()->fresh(2) !== null; $i++);

		$result = $this->studio()->run($definition, Webguard_Report_Studio::MAX_ROWS);
		$path = tempnam(sys_get_temp_dir(), 'wgrs');
		$this->studio()->$format($result, $this->heads($result['definition']), $path);
		$name = Webguard_Report_Studio::fileName(isset($post['name']) && is_string($post['name']) ? $post['name'] : '');

		while (ob_get_level()) {
			ob_end_clean();
		}

		header(
			'Content-Type: ' .
				($format === 'csv'
					? 'text/csv; charset=utf-8'
					: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
		);
		header(
			'Content-Disposition: attachment; filename="' .
				$name .
				($result['count'] > count($result['rows']) ? '-first-' . count($result['rows']) : '') .
				'.' .
				$format .
				'"'
		);
		header('Content-Length: ' . filesize($path));
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');
		readfile($path);
		unlink($path);
		exit();
	}

	public function reports() {
		if ($this->input(false) === false) {
			return;
		}

		$this->upToDate();

		$out = [];

		foreach ($this->db->query('SELECT * FROM ' . $this->studio()->table() . ' ORDER BY name')->rows as $row) {
			$definition = Webguard_Report_Studio::normal(json_decode($row['definition'], true));

			if ($this->mayRead($definition)) {
				$out[] = [
					'id' => (int) $row['report_id'],
					'name' => $row['name'],
					'definition' => $definition,
					'schedule' => $row['schedule'],
					'email' => $row['email'],
					'format' => $row['format'],
					'sent' => (string) $row['sent'],
					'problem' => $row['problem']
				];
			}
		}

		$this->answer(['reports' => $out]);
	}

	public function save() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$definition = Webguard_Report_Studio::normal(isset($in['definition']) ? $in['definition'] : []);

		if (!$this->mayRead($definition)) {
			return $this->problem('error_source');
		}

		$value = function ($key) use ($in) {
			return isset($in[$key]) && is_scalar($in[$key]) ? trim((string) $in[$key]) : '';
		};

		$name = mb_substr($value('name'), 0, 100, 'UTF-8');
		$schedule = in_array($value('schedule'), ['daily', 'weekly', 'monthly'], true) ? $value('schedule') : '';
		$email = $value('email');
		$id = (int) $value('id');
		$studio = $this->studio();

		if ($name === '') {
			return $this->problem('error_name');
		}

		if (
			($schedule !== '' || $email !== '') &&
			(!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 96)
		) {
			return $this->problem('error_email');
		}

		$old = $id ? $this->db->query('SELECT * FROM ' . $studio->table() . ' WHERE report_id = ' . $id)->row : [];

		if ($id && !$old) {
			return $this->problem('error_gone');
		}

		if ($old && !$this->mayRead(Webguard_Report_Studio::normal(json_decode($old['definition'], true)))) {
			return $this->problem('error_source');
		}

		$set =
			"name = '" .
			$this->db->escape($name) .
			"', definition = '" .
			$this->db->escape(json_encode($definition)) .
			"', schedule = '" .
			$schedule .
			"', email = '" .
			$this->db->escape($email) .
			"', format = '" .
			($value('format') === 'csv' ? 'csv' : 'xlsx') .
			"', user_id = " .
			(int) $this->user->getId();

		if ($id) {
			$this->db->query(
				'UPDATE ' . $studio->table() . ' SET ' . $set . ", tried = NULL, problem = '' WHERE report_id = " . $id
			);
		} else {
			$this->db->query(
				'INSERT INTO ' .
					$studio->table() .
					' SET ' .
					$set .
					", problem = '', date_added = '" .
					date('Y-m-d H:i:s') .
					"'"
			);
			$id = (int) $this->db->getLastId();
		}

		$this->answer(['id' => $id]);
	}

	// A saved report this person may work with, or false.
	private function saved($in) {
		$row = $this->db->query(
			'SELECT * FROM ' .
				$this->studio()->table() .
				' WHERE report_id = ' .
				(isset($in['id']) && is_scalar($in['id']) ? (int) $in['id'] : 0)
		)->row;

		if (!$row) {
			return $this->problem('error_gone');
		}

		return $this->mayRead(Webguard_Report_Studio::normal(json_decode($row['definition'], true)))
			? $row
			: $this->problem('error_source');
	}

	public function remove() {
		$in = $this->input(true);
		$row = $in === false ? false : $this->saved($in);

		if ($row) {
			$this->db->query(
				'DELETE FROM ' . $this->studio()->table() . ' WHERE report_id = ' . (int) $row['report_id']
			);
			$this->answer(['ok' => true]);
		}
	}

	public function sendNow() {
		$in = $this->input(true);
		$row = $in === false ? false : $this->saved($in);

		if (!$row) {
			return;
		}


		if ($row['email'] === '') {
			return $this->problem('error_email');
		}

		for ($i = 0; $i < 10 && $this->studio()->facts()->fresh(2) !== null; $i++);

		$error = $this->studio()->send($row, [$this, 'heads']);
		$this->answer($error === '' ? ['ok' => true] : ['error' => $this->language->get('error_send') . ' ' . $error]);
	}

	public function notes() {
		$routes = [];

		foreach ($this->needs as $route) {
			$routes[] = 'access:' . $route;
		}

		$this->serve(false, $routes, function () {

			$notes = $this->studio()->notes();

			foreach ($notes as &$note) {
				foreach (isset($note['money']) ? $note['money'] : [] as $money) {
					$note['values'][] = $this->money($money);
				}

				unset($note['money']);
			}

			unset($note);

			return ['notes' => $notes];
		});
	}

	// ---- costs ----

	// Costs another extension keeps with the products.
	public function costOthers() {
		$this->serve(
			false,
			['access:sale/order', 'access:catalog/product'],
			function () {
				return ['text' => $this->costBook()->otherList()];
			},
			false
		);
	}

	private function historyOf($pid) {
		$out = $this->costBook()->history($pid);

		foreach ($out as &$row) {
			$row['text'] = $this->money($row['cost']);
		}

		unset($row);

		return $out;
	}

	private function changeCost() {
		return ['access:sale/order', 'modify:catalog/product', 'access:catalog/product'];
	}

	// auto, start, a day, or '' when it is none of these.
	private function since($in) {
		$from = $this->word($in, 'from', 10);

		if ($from === 'auto' || $from === 'start') {
			return $from;
		}

		$day = Webguard_Report_Studio::day($from);

		return $day !== '' && strcmp($day, date('Y-m-d', strtotime('+1 year'))) <= 0 ? $day : '';
	}

	public function costSave() {
		$this->serve(
			true,
			$this->changeCost(),
			function ($in) {
				$pid = isset($in['pid']) && is_scalar($in['pid']) ? (int) $in['pid'] : 0;
				$raw = $this->word($in, 'cost', 24);
				$since = $this->since($in);

				if ($since === '') {
					return 'error_day';
				}

				if ($raw === '') {
					$this->costBook()->remove($pid, 'now', $this->productName($pid));
				} else {
					$cost = Webguard_Report_Costs::number($raw);

					if ($cost === null) {
						return 'error_cost';
					}

					if (!$this->costBook()->set([$pid => $cost[0]], $since, $this->productName($pid))) {
						return 'error_product';
					}
				}

				$this->studio()->facts()->fresh();
				$now = $this->costBook()->current($pid);

				return [
					'cost' => $now,
					'text' => $now === null ? '' : $this->money($now),
					'last' => $this->costBook()->lastChange(),
					'history' => $this->historyOf($pid)
				];
			},
			false
		);
	}

	public function costRemove() {
		$this->serve(
			true,
			$this->changeCost(),
			function ($in) {
				$pid = isset($in['pid']) && is_scalar($in['pid']) ? (int) $in['pid'] : 0;
				$from = $this->word($in, 'from', 10);

				if ($from !== '' && Webguard_Report_Studio::day($from) === '') {
					return 'error_day';
				}

				if (!$this->costBook()->remove($pid, $from, $this->productName($pid))) {
					return 'error_changed';
				}

				$this->studio()->facts()->fresh();

				return ['last' => $this->costBook()->lastChange(), 'history' => $this->historyOf($pid)];
			},
			false
		);
	}

	public function costRead() {
		$this->serve(
			false,
			['access:sale/order', 'access:catalog/product'],
			function ($in) {
				$by = $this->word($in, 'by', 5);
				$column = function ($key) use ($in) {
					return isset($in[$key]) && is_int($in[$key]) && $in[$key] >= 0 && $in[$key] < 60 ? $in[$key] : null;
				};
				$out = $this->costBook()->read(
					isset($in['text']) && is_string($in['text']) ? $in['text'] : '',
					in_array($by, ['sku', 'model', 'id'], true) ? $by : '',
					$column('codeColumn'),
					$column('costColumn')
				);

				foreach (['good', 'doubt'] as $list) {
					foreach ($out[$list] as &$row) {
						$row['text'] = $this->money($row['cost']);
						$row['oldText'] = $row['old'] === null ? '' : $this->money($row['old']);
					}

					unset($row);
				}

				return $out;
			},
			false,
			3000000
		);
	}

	// A list changes many products at once.
	public function costSaveMany() {
		$this->serve(
			true,
			$this->changeCost(),
			function ($in) {

				$since = $this->since($in);

				if ($since === '') {
					return 'error_day';
				}

				$costs = [];

				foreach (
					isset($in['rows']) && is_array($in['rows'])
						? array_slice($in['rows'], 0, Webguard_Report_Costs::LINES)
						: []
					as $row
				) {
					if (
						is_array($row) &&
						isset($row[0], $row[1]) &&
						is_numeric($row[0]) &&
						is_numeric($row[1]) &&
						$row[1] >= 0 &&
						$row[1] <= Webguard_Report_Costs::MOST &&
						(int) $row[0] > 0
					) {
						$costs[(int) $row[0]] = round((float) $row[1], 4);
					}
				}

				if (!$costs) {
					return 'error_none';
				}

				$label = $this->word($in, 'label', 80);
				$n = $this->costBook()->set($costs, $since, $label);

				return ['saved' => $n, 'last' => $this->costBook()->lastChange()];
			},
			false,
			1500000
		);
	}

	public function costUndo() {
		$this->serve(
			true,
			$this->changeCost(),
			function ($in) {
				$stays = $this->costBook()->undo(isset($in['id']) && is_scalar($in['id']) ? (int) $in['id'] : 0);

				if ($stays === false) {
					return 'error_undo';
				}

				$this->studio()->facts()->fresh();

				return ['last' => $this->costBook()->lastChange(), 'stays' => $stays];
			},
			false
		);
	}

	// Costs, refund amounts, saved reports, emails and the figures. Settings and fees stay.
	public function wipe() {
		$this->serve(
			true,
			$this->changeCost(),
			function ($in) {
				if (!isset($in['word']) || $in['word'] !== 'DELETE') {
					return 'error_word';
				}

				$facts = $this->studio()->facts();

				foreach (['', 'cost', 'digest', 'refund'] as $name) {
					$this->db->query('DELETE FROM ' . $facts->t($name));
				}

				$facts->drop();
				$facts->tables();

				return ['ok' => true];
			},
			false
		);
	}

	// ---- partly refunded orders ----

	public function partly() {
		$this->serve(false, ['access:sale/order'], function ($in) {
			$d = $this->dates($in);
			$rows = $this->studio()->partly($d[0], $d[1]);

			foreach ($rows as &$row) {
				$row['totalText'] = $this->money($row['total']);
				$row['goodsText'] = $this->money($row['goods']);
				$row['href'] = $this->address('sale/order/info', '&order_id=' . $row['id']);
			}

			unset($row);

			return ['rows' => $rows];
		});
	}

	public function refundSave() {
		$this->serve(true, ['modify:sale/order', 'access:sale/order'], function ($in) {
			$id = isset($in['id']) && is_scalar($in['id']) ? (int) $in['id'] : 0;
			$raw = $this->word($in, 'amount', 24);
			$facts = $this->studio()->facts();
			$order = $this->db->query(
				'SELECT goods - discount AS goods FROM ' . $facts->t('order') . ' WHERE order_id = ' . $id
			)->row;

			if (!$order) {
				return 'error_changed';
			}

			if ($raw === '') {
				$this->db->query('DELETE FROM ' . $facts->t('refund') . ' WHERE order_id = ' . $id);
			} else {
				$amount = Webguard_Report_Costs::number($raw);

				if ($amount === null || $amount[0] > (float) $order['goods'] + 0.00005) {
					return 'error_refund';
				}

				$this->db->query(
					'REPLACE INTO ' .
						$facts->t('refund') .
						' SET order_id = ' .
						$id .
						', amount = ' .
						Webguard_Report_Facts::number($amount[0]) .
						', user_id = ' .
						(int) $this->user->getId() .
						", changed = '" .
						date('Y-m-d H:i:s') .
						"'"
				);
			}

			$facts->againOrder($id);
			$facts->fresh();

			return ['ok' => true];
		});
	}

	// ---- what counts, fees and shipping ----

	public function settings() {
		$this->serve(false, ['access:sale/order'], function () {
			return $this->settingsNow();
		});
	}

	private function statusesNow() {
		$roles = $this->studio()->facts()->roles();
		$out = [];

		foreach (
			$this->db->query(
				'SELECT order_status_id, name FROM `' .
					DB_PREFIX .
					'order_status` WHERE language_id = ' .
					(int) $this->config->get('config_language_id') .
					' ORDER BY name'
			)->rows
			as $row
		) {
			$id = (int) $row['order_status_id'];
			$out[] = [
				'id' => $id,
				'name' => Webguard_Report_Studio::clean($row['name']),
				'role' => isset($roles[$id]) ? $roles[$id] : 'out'
			];
			unset($roles[$id]);
		}

		// Removed from the store, still in orders.
		foreach ($roles as $id => $role) {
			$out[] = ['id' => $id, 'name' => sprintf($this->language->get('text_gone_status'), $id), 'role' => $role];
		}

		return $out;
	}

	private function settingsNow() {
		$facts = $this->studio()->facts();
		$O = $facts->t('order');
		$statuses = $this->statusesNow();
		$pay = $ship = $lines = [];
		$rules = [];

		foreach ($this->db->query('SELECT * FROM ' . $facts->t('fee') . ' ORDER BY valid_from DESC')->rows as $row) {
			$rules[$row['kind']][mb_strtolower($row['code'], 'UTF-8')][] = [
				'from' => $row['valid_from'] === Webguard_Report_Facts::START ? '' : $row['valid_from'],
				'percent' => (float) $row['percent'],
				'fixed' => (float) $row['fixed']
			];
		}

		$year = date('Y-m-d', strtotime('-1 year'));
		$s = $facts->statuses(['sale', 'part']);
		$of = function ($kind, $code) use ($rules) {
			$code = mb_strtolower($code, 'UTF-8');

			return isset($rules[$kind][$code]) ? $rules[$kind][$code] : [];
		};

		foreach (
			$this->db->query(
				"SELECT pay AS code, MAX(payname) AS name, COUNT(*) AS n, SUM(total) AS total FROM {$O} WHERE status IN ({$s}) AND day >= '{$year}' GROUP BY pay ORDER BY n DESC LIMIT 40"
			)->rows
			as $row
		) {
			$pay[] = [
				'code' => $row['code'],
				'name' => Webguard_Report_Studio::clean($row['name']),
				'n' => (int) $row['n'],
				'total' => $this->money($row['total']),
				'rules' => $of('pay', $row['code'])
			];
		}

		foreach (
			$this->db->query(
				"SELECT ship AS code, MAX(shipname) AS name, COUNT(*) AS n, SUM(shipping) AS total FROM {$O} WHERE status IN ({$s}) AND day >= '{$year}' AND (ship <> '' OR shipping <> 0) GROUP BY ship ORDER BY n DESC LIMIT 60"
			)->rows
			as $row
		) {
			$ship[] = [
				'code' => $row['code'],
				'name' => Webguard_Report_Studio::clean($row['name']),
				'n' => (int) $row['n'],
				'total' => $this->money($row['total']),
				'rules' => $of('ship', $row['code'])
			];
		}

		$known = $facts->lineRoles();
		$core = [
			'sub_total',
			'total',
			'tax',
			'shipping',
			'coupon',
			'reward',
			'voucher',
			'credit',
			'handling',
			'low_order_fee'
		];

		foreach (
			$this->db->query(
				'SELECT code, MAX(title) AS title, COUNT(*) AS n, SUM(value) AS total FROM `' .
					DB_PREFIX .
					'order_total` WHERE order_id > ' .
					((int) $this->db->query("SELECT COALESCE(MAX(order_id), 0) AS m FROM {$O}")->row['m'] - 20000) .
					' GROUP BY code ORDER BY n DESC LIMIT 60'
			)->rows
			as $row
		) {
			$code = (string) $row['code'];
			$lines[] = [
				'code' => $code,
				'title' => Webguard_Report_Studio::clean(strip_tags($row['title'])),
				'n' => (int) $row['n'],
				'total' => $this->money($row['total']),
				'core' => in_array($code, $core, true),
				'role' => isset($known[$code]) ? $known[$code] : 'auto'
			];
		}

		$state = (string) $facts->state('cron');

		$size = 0;

		foreach (
			$this->db->query(
				"SHOW TABLE STATUS LIKE '" .
					$this->db->escape(addcslashes(DB_PREFIX . 'webguard_report', '\\_%')) .
					"%'"
			)->rows
			as $row
		) {
			$size += (int) $row['Data_length'] + (int) $row['Index_length'];
		}

		return [
			'size' =>
				$size < 1048576 ? max(1, (int) round($size / 1024)) . ' KB' : number_format($size / 1048576, 1) . ' MB',
			'statuses' => $statuses,
			'roles' => $this->rolesOf(),
			'byname' =>
				trim((string) $this->config->get(self::CODE . '_statuses')) === '' &&
				array_intersect(['refund', 'part'], $facts->roles()),
			'pay' => $pay,
			'ship' => $ship,
			'order' => $of('order', ''),
			'shipmode' => $facts->shipMode(),
			'lines' => $lines,
			'cronAt' => $state === '' ? '' : date('Y-m-d H:i', (int) $state)
		];
	}

	public function settingsSave() {
		$this->serve(
			true,
			['access:sale/order'],
			function ($in) {
				$facts = $this->studio()->facts();
				$new = [];

				if (isset($in['statuses']) && is_array($in['statuses'])) {
					$list = [];
					$known = $facts->roles();

					foreach ($in['statuses'] as $id => $role) {
						if (isset($known[(int) $id]) && in_array($role, ['sale', 'refund', 'part', 'out'], true)) {
							$list[(int) $id] = $role;
						}
					}

					if ($list && !in_array('sale', $list + $known, true)) {
						return 'error_no_sale';
					}

					$new['statuses'] = json_encode($list);
				}

				if (isset($in['shipmode']) && in_array($in['shipmode'], ['paid', 'order', 'method'], true)) {
					$new['shipmode'] = $in['shipmode'];
				}

				if (isset($in['lines']) && is_array($in['lines'])) {
					$list = [];

					foreach (array_slice($in['lines'], 0, 60, true) as $code => $role) {
						if (
							preg_match('/^[\w.\-]{1,32}$/D', (string) $code) &&
							in_array($role, ['tax', 'shipping', 'discount', 'paid', 'other'], true)
						) {
							$list[(string) $code] = $role;
						}
					}

					$new['lines'] = json_encode($list, JSON_FORCE_OBJECT);
				}

				if (!$new) {
					return 'error_request';
				}

				$this->keep($new);

				$facts->forget();

				// Which statuses count is asked anew with every report. The rest is worked out per order.
				if (isset($new['shipmode']) || isset($new['lines'])) {
					$facts->again();
				}

				return $this->settingsNow();
			},
			false
		);
	}

	public function feeSave() {
		$this->serve(
			true,
			['access:sale/order'],
			function ($in) {
				$facts = $this->studio()->facts();
				$kind = $this->word($in, 'kind', 8);
				$code = $this->word($in, 'code', 128);
				$from = $this->since($in);

				if (
					!in_array($kind, ['pay', 'ship', 'order'], true) ||
					(($kind === 'order') !== ($code === '') && $kind !== 'pay')
				) {
					return 'error_request';
				}

				if ($from === '' || $from === 'auto') {
					return 'error_day';
				}

				$day = $from === 'start' ? Webguard_Report_Facts::START : $from;
				$where = "kind = '" . $kind . "' AND code = '" . $this->db->escape($code) . "'";

				if (!empty($in['remove'])) {
					$this->db->query(
						'DELETE FROM ' . $facts->t('fee') . " WHERE {$where} AND valid_from = '" . $day . "'"
					);
				} else {
					$percent =
						$kind === 'pay'
							? Webguard_Report_Costs::number(
								$this->word($in, 'percent', 12) === '' ? '0' : $this->word($in, 'percent', 12)
							)
							: [0];
					$fixed = Webguard_Report_Costs::number(
						$this->word($in, 'fixed', 20) === '' ? '0' : $this->word($in, 'fixed', 20)
					);

					if ($percent === null || $fixed === null || $percent[0] > 100 || $fixed[0] > 1000000) {
						return 'error_fee';
					}

					// For all orders, also past ones, means no other amount stays.
					if ($from === 'start') {
						$this->db->query('DELETE FROM ' . $facts->t('fee') . " WHERE {$where}");
					}

					$this->db->query(
						'REPLACE INTO ' .
							$facts->t('fee') .
							" SET kind = '" .
							$kind .
							"', code = '" .
							$this->db->escape($code) .
							"', valid_from = '" .
							$day .
							"', percent = " .
							Webguard_Report_Facts::number($percent[0]) .
							', fixed = ' .
							Webguard_Report_Facts::number($fixed[0])
					);
				}

				$facts->again();

				return $this->settingsNow();
			},
			false
		);
	}

	// ---- emails with numbers ----

	private function digestRow($in) {
		$id = isset($in['id']) && is_scalar($in['id']) ? (int) $in['id'] : 0;

		return $this->db->query(
			'SELECT * FROM ' . $this->studio()->facts()->t('digest') . ' WHERE digest_id = ' . $id
		)->row;
	}

	private function parts($in) {
		return array_values(
			array_intersect(
				Webguard_Report_Digest::parts(),
				isset($in['parts']) && is_array($in['parts']) ? array_filter($in['parts'], 'is_string') : []
			)
		);
	}

	private function mayDigest($parts) {
		foreach (Webguard_Report_Digest::routes($parts) as $route) {
			if (!$this->user->hasPermission('access', $route)) {
				return false;
			}
		}

		return true;
	}

	public function digests() {
		$this->serve(
			false,
			['access:sale/order'],
			function () {
				$out = [];

				foreach (
					$this->db->query(
						'SELECT * FROM ' . $this->studio()->facts()->t('digest') . ' ORDER BY name, digest_id LIMIT 200'
					)->rows
					as $row
				) {
					$parts = Webguard_Report_Digest::chosen($row['parts']);

					if ($this->mayDigest($parts)) {
						$out[] = [
							'id' => (int) $row['digest_id'],
							'name' => Webguard_Report_Studio::clean($row['name']),
							'email' => $row['email'],
							'schedule' => $row['schedule'],
							'parts' => $parts,
							'sent' => (string) $row['sent'],
							'problem' => $row['problem'],
							'next' => $this->nextDay($row)
						];
					}
				}

				$state = (string) $this->studio()->facts()->state('cron');

				return [
					'digests' => $out,
					'cronAt' => $state === '' ? '' : date('Y-m-d H:i', (int) $state)
				];
			},
			false
		);
	}

	private function nextDay($row) {
		$since = Webguard_Report_Studio::dueSince($row['schedule'], time());

		if ($row['sent'] === null || strcmp($row['sent'], $since) < 0) {
			return date('Y-m-d');
		}

		$days = Webguard_Report_Digest::dates(
			$row['schedule'],
			date('Y-m-d', strtotime('+1 day')),
			date('Y-m-d', strtotime('+40 days'))
		);

		return $days ? $days[0] : '';
	}

	public function digestSave() {
		$this->serve(
			true,
			['access:sale/order'],
			function ($in) {
				$name = $this->word($in, 'name', 100);
				$email = $this->word($in, 'email', 97);
				$schedule = $this->word($in, 'schedule', 8);
				$parts = $this->parts($in);
				$id = isset($in['id']) && is_scalar($in['id']) ? (int) $in['id'] : 0;


				if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 96) {
					return 'error_email';
				}

				if (!in_array($schedule, ['daily', 'weekly', 'monthly'], true)) {
					return 'error_request';
				}

				if (!$parts || $parts === ['compare']) {
					return 'error_parts';
				}

				if (!$this->mayDigest($parts)) {
					return 'error_source';
				}

				$table = $this->studio()->facts()->t('digest');

				if ($id) {
					$old = $this->digestRow($in);

					if (!$old) {
						return 'error_changed';
					}

					if (!$this->mayDigest(Webguard_Report_Digest::chosen($old['parts']))) {
						return 'error_source';
					}
				}

				$set =
					"name = '" .
					$this->db->escape($name === '' ? $email : $name) .
					"', email = '" .
					$this->db->escape($email) .
					"', schedule = '" .
					$schedule .
					"', parts = '" .
					implode(',', $parts) .
					"', user_id = " .
					(int) $this->user->getId();

				if ($id) {
					$this->db->query("UPDATE {$table} SET {$set}, tried = NULL, problem = '' WHERE digest_id = {$id}");
				} else {
					// The first one goes out with the next day, week or month and not at once.
					$this->db->query(
						"INSERT INTO {$table} SET {$set}, sent = '" .
							date('Y-m-d H:i:s') .
							"', problem = '', date_added = '" .
							date('Y-m-d H:i:s') .
							"'"
					);
					$id = (int) $this->db->getLastId();
					$this->db->query("UPDATE {$table} SET sent = date_added WHERE digest_id = {$id}");
				}

				return ['id' => $id];
			},
			false
		);
	}

	public function digestRemove() {
		$this->serve(
			true,
			['access:sale/order'],
			function ($in) {
				$row = $this->digestRow($in);

				if (!$row) {
					return 'error_changed';
				}

				if (!$this->mayDigest(Webguard_Report_Digest::chosen($row['parts']))) {
					return 'error_source';
				}

				$this->db->query(
					'DELETE FROM ' .
						$this->studio()->facts()->t('digest') .
						' WHERE digest_id = ' .
						(int) $row['digest_id']
				);

				return ['ok' => true];
			},
			false
		);
	}

	// Sends one now, as a test. The plan stays as it is.
	public function digestSend() {
		$this->serve(true, ['access:sale/order'], function ($in) {
			$row = $this->digestRow($in);

			if (!$row) {
				return 'error_changed';
			}

			if (!$this->mayDigest(Webguard_Report_Digest::chosen($row['parts']))) {
				return 'error_source';
			}


			$kept = $row['sent'];
			$error = $this->digest()->send($row);

			if ($error === '' && $kept !== null) {
				$this->db->query(
					'UPDATE ' .
						$this->studio()->facts()->t('digest') .
						" SET sent = '" .
						$this->db->escape($kept) .
						"' WHERE digest_id = " .
						(int) $row['digest_id']
				);
			}

			return $error === ''
				? ['ok' => true, 'email' => $row['email']]
				: ['error' => $this->language->get('error_send') . ' ' . $error];
		});
	}

	// The email as it would go out now, to look at.
	public function digestView() {
		$this->serve(false, ['access:sale/order'], function ($in) {
			$parts = $this->parts($in);

			if (!$this->mayDigest($parts)) {
				return 'error_source';
			}

			$built = $this->digest()->build($this->word($in, 'schedule', 8), $parts, time());

			return ['subject' => $built['subject'], 'html' => $this->digest()->html($built)];
		});
	}

	// What went out on a day, with the numbers of that day.
	public function sentView() {
		$this->serve(false, ['access:sale/order'], function ($in) {
			$row = $this->db->query(
				'SELECT * FROM ' .
					$this->studio()->facts()->t('sent') .
					' WHERE sent_id = ' .
					(isset($in['id']) && is_scalar($in['id']) ? (int) $in['id'] : 0)
			)->row;
			$kept = $row ? json_decode((string) $row['content'], true) : null;

			if (!isset($kept['parts']) || !is_array($kept['parts'])) {
				return 'error_changed';
			}

			return $this->mayDigest($kept['parts'])
				? $this->digest()->sent($row) + ['at' => substr($row['at'], 0, 16), 'email' => $row['email']]
				: 'error_source';
		});
	}

	// Five weeks: what went out and what will.
	public function calendar() {
		$this->serve(
			false,
			['access:sale/order'],
			function ($in) {
				$today = date('Y-m-d');
				$at = isset($in['page']) && is_int($in['page']) ? max(-3, min(12, $in['page'])) : 0;
				$from = date('Y-m-d', strtotime('monday this week', strtotime($today)) + $at * 35 * 86400 + 43200);
				$from = date('Y-m-d', strtotime($from . ' -7 days'));
				$to = date('Y-m-d', strtotime($from . ' +34 days'));
				$facts = $this->studio()->facts();
				$plans = $names = $out = [];

				foreach ($this->db->query('SELECT * FROM ' . $facts->t('digest'))->rows as $row) {
					if ($this->mayDigest(Webguard_Report_Digest::chosen($row['parts']))) {
						$plans[] = ['kind' => 'digest', 'id' => (int) $row['digest_id']] + $row;
					}
				}

				foreach ($this->db->query('SELECT * FROM ' . $facts->t('') . " WHERE schedule <> ''")->rows as $row) {
					if ($this->mayRead(Webguard_Report_Studio::normal(json_decode($row['definition'], true)))) {
						$plans[] = ['kind' => 'report', 'id' => (int) $row['report_id']] + $row;
					}
				}

				foreach ($plans as $plan) {
					$names[$plan['kind'] . $plan['id']] = true;
					$since = Webguard_Report_Studio::dueSince($plan['schedule'], time());
					$done = $plan['sent'] !== null && strcmp($plan['sent'], $since) >= 0;

					// What is still due goes out with the next call, which is today.
					if (!$done && strcmp($today, $from) >= 0 && strcmp($today, $to) <= 0) {
						$out[] = [
							'day' => $today,
							'kind' => $plan['kind'],
							'id' => $plan['id'],
							'name' => Webguard_Report_Studio::clean($plan['name']),
							'email' => $plan['email'],
							'state' => 'due',
							'note' => $plan['problem']
						];
					}

					foreach (
						Webguard_Report_Digest::dates(
							$plan['schedule'],
							max($from, date('Y-m-d', strtotime($today . ' +1 day'))),
							$to
						)
						as $day
					) {
						$out[] = [
							'day' => $day,
							'kind' => $plan['kind'],
							'id' => $plan['id'],
							'name' => Webguard_Report_Studio::clean($plan['name']),
							'email' => $plan['email'],
							'state' => 'next',
							'note' => ''
						];
					}
				}

				foreach (
					$this->db->query(
						'SELECT * FROM ' .
							$facts->t('sent') .
							" WHERE at >= '{$from} 00:00:00' AND at < '" .
							date('Y-m-d', strtotime($to . ' +1 day')) .
							" 00:00:00' ORDER BY at LIMIT 400"
					)->rows
					as $row
				) {
					if (isset($names[$row['kind'] . (int) $row['ref']])) {
						$out[] = [
							'sent' => $row['content'] === '' ? 0 : (int) $row['sent_id'],
							'day' => substr($row['at'], 0, 10),
							'kind' => $row['kind'],
							'id' => (int) $row['ref'],
							'name' => Webguard_Report_Studio::clean($row['name']),
							'email' => $row['email'],
							'state' => $row['problem'] === '' ? 'sent' : 'failed',
							'note' => $row['problem'] === '' ? substr($row['at'], 11, 5) : $row['problem']
						];
					}
				}

				return [
					'from' => $from,
					'to' => $to,
					'today' => $today,
					'entries' => $out,
				];
			},
			false
		);
	}

	// ---- installing ----

	private function fromList($action) {
		return isset($this->request->get['route']) &&
			$this->request->get['route'] === 'extension/extension/module/' . $action &&
			$this->user->hasPermission('modify', 'extension/extension/module');
	}

	public function install() {
		if (!$this->fromList('install')) {
			return;
		}

		$this->setup();
	}

	public function uninstall() {
		if (!$this->fromList('uninstall')) {
			return;
		}

		// What was typed or set by hand stays for the next install.
		$this->studio()->facts()->drop();
		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting(self::CODE);
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode(self::EVENT);
		$this->model_setting_event->deleteEventByCode(self::COST_EVENT);
	}

	// ---- the cost on OpenCart's own product page ----

	// Puts one field under the price. Where the page looks different nothing is added.
	public function productForm(&$route = '', &$data = [], &$output = '') {
		if (
			!is_string($output) ||
			$output === '' ||
			!$this->user->hasPermission('modify', self::ROUTE) ||
			!$this->user->hasPermission('modify', 'catalog/product') ||
			!$this->mayCost()
		) {
			return;
		}

		Webguard_Report_Studio::careful(function () use (&$output) {
			$price = strpos($output, 'id="input-price"');
			$next = $price === false ? false : strpos($output, '<div class="form-group', $price);

			if ($next === false || strpos($output, 'input-webguard-cost') !== false) {
				return;
			}

			$language = new Language('en-gb');
			$language->load(self::ROUTE);
			$pid = isset($this->request->get['product_id']) ? (int) $this->request->get['product_id'] : 0;
			$cost =
				isset($this->request->post['webguard_cost']) && is_string($this->request->post['webguard_cost'])
					? $this->request->post['webguard_cost']
					: ($pid
						? $this->costBook()->current($pid)
						: null);
			$cost = $cost === null ? '' : (is_float($cost) ? rtrim(rtrim(sprintf('%.4F', $cost), '0'), '.') : $cost);
			$e = function ($text) {
				return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
			};
			$field =
				'<div class="form-group"><label class="col-sm-2 control-label" for="input-webguard-cost">' .
				$e($language->get('form_cost')) .
				'</label><div class="col-sm-10"><input type="text" inputmode="decimal" name="webguard_cost" value="' .
				$e($cost) .
				'" id="input-webguard-cost" class="form-control" maxlength="20" oninput="$(this).closest(\'.form-group\').toggleClass(\'has-error\', this.value !== \'\' &amp;&amp; !/^\d{1,8}([.,]\d{1,4})?$/.test(this.value))"><span class="help-block">' .
				$e($language->get('form_cost_help')) .
				'</span></div></div>';
			$output = substr($output, 0, $next) . $field . substr($output, $next);
		});
	}

	public function productSaved(&$route = '', &$args = [], &$output = null) {
		if (
			!is_array($args) ||
			!$args ||
			!$this->user->hasPermission('modify', self::ROUTE) ||
			!$this->user->hasPermission('modify', 'catalog/product') ||
			!$this->mayCost()
		) {
			return;
		}

		$zone = date_default_timezone_get();
		Webguard_Report_Studio::careful(function () use ($args, $output) {
			Webguard_Report_Studio::clock($this->db);
			$data = count($args) > 1 ? $args[1] : $args[0];
			$pid = count($args) > 1 ? (int) $args[0] : (int) $output;

			if ($pid <= 0 || !is_array($data) || !isset($data['webguard_cost']) || !is_string($data['webguard_cost'])) {
				return;
			}

			$cost = Webguard_Report_Costs::number($data['webguard_cost']);
			$now = $this->costBook()->current($pid);

			if ($cost !== null && ($now === null || abs($now - $cost[0]) > 0.00004)) {
				$this->costBook()->set(
					[$pid => $cost[0]],
					'auto',
					Webguard_Report_Studio::clean($this->productName($pid))
				);
			}
		});
		date_default_timezone_set($zone);
	}

	private function productName($pid) {
		$product = $this->studio()->product($pid);

		return $product ? $product['name'] : '#' . (int) $pid;
	}

	// Puts the WebGuard section into the menu on the left: each tool once, under one word, in one order.
	public function menu(&$route = '', &$data = [], &$code = '') {
		if (
			!isset($data['menus']) ||
			!is_array($data['menus']) ||
			empty($this->session->data['user_token']) ||
			!$this->user->hasPermission('access', self::ROUTE)
		) {
			return;
		}

		$tools = ['webguard_report_studio' => Webguard_Home::six()['reports']];

		try {
			$tools = $this->tools();
		} catch (\Throwable $problem) {
			// The menu stands without them.
		}

		$children = [
			['name' => 'Home', 'href' => $this->url->link(self::ROUTE . '/hub', $this->token(), true), 'children' => []]
		];

		foreach ($tools as $tool => $name) {
			$children[] = [
				'name' => $name,
				'href' => $this->url->link('extension/module/' . $tool, $this->token(), true),
				'children' => []
			];
		}

		$at = null;

		foreach ($data['menus'] as $i => $menu) {
			$ours = isset($menu['id']) && $menu['id'] === 'menu-webguard';

			if (self::leads($menu)) {
				unset($data['menus'][$i]);

				continue;
			}

			if (!isset($menu['children']) || !is_array($menu['children'])) {
				continue;
			}

			$left = [];

			foreach ($menu['children'] as $child) {
				if (!self::leads($child)) {
					$left[] = $child;
				}
			}

			// A menu that held nothing else goes as well. There is one section, also where another tool made a second.
			if ((!$left && $menu['children'] && empty($menu['href']) && !$ours) || ($ours && $at !== null)) {
				if ($ours) {
					$data['menus'][$at]['children'] = array_merge($data['menus'][$at]['children'], $left);
				}

				unset($data['menus'][$i]);

				continue;
			}

			$data['menus'][$i]['children'] = $left;
			$at = $ours ? $i : $at;
		}

		if ($at === null) {
			$data['menus'][] = [
				'id' => 'menu-webguard',
				'icon' => 'fa-shield',
				'name' => 'WebGuard',
				'href' => '',
				'children' => $children
			];
		} else {
			$data['menus'][$at]['children'] = array_merge($children, $data['menus'][$at]['children']);
		}

		$data['menus'] = array_values($data['menus']);
	}

	// Whether an entry leads to one of our tools, in any version.
	private static function leads($entry) {
		if (
			empty($entry['href']) ||
			!preg_match('~route=extension(?:/|%2F)module(?:/|%2F)(webguard_\w+)~i', (string) $entry['href'], $m)
		) {
			return false;
		}

		foreach (array_keys(Webguard_Home::six()) as $tool) {
			if (Webguard_Home::code($tool) === $m[1]) {
				return true;
			}
		}

		return array_key_exists($m[1], Webguard_Home::older());
	}

	// What the Help window takes along. Nothing about customers or orders.
	private function helpFacts() {
		return [
			'product' => 'sales-profit',
			'name' => 'WebGuard Sales & Profit',
			'version' => self::VERSION,
			'opencart' => defined('VERSION') ? VERSION : '',
			'php' => PHP_VERSION,
			'site' => defined('HTTP_CATALOG') ? HTTP_CATALOG : '',
		];
	}
}
