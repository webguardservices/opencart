<?php
/**
 * Health Studio: its admin page.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardHealthStudio extends Controller {
	const VERSION = '1.1.0';
	const ROUTE = 'extension/module/webguard_health_studio';
	const CODE = 'module_webguard_health_studio';
	const EVENT = 'webguard_health_studio_';

	// The three tools this one takes in. They stay installed and leave the menu.
	private $older = ['webguard_store_checkup', 'webguard_catalog_check', 'webguard_image_check'];

	private function health() {
		return new Webguard_Health_Studio($this->registry);
	}

	private function token() {
		return 'user_token=' . $this->session->data['user_token'];
	}

	private function address($route, $more = '') {
		return str_replace('&amp;', '&', $this->url->link($route, $this->token() . $more, true));
	}

	// Whether the person may see what a check is about.
	private function may() {
		$user = $this->user;

		return function ($code) use ($user) {
			$all = Webguard_Health_Studio::all();

			return isset($all[$code]) && $user->hasPermission('access', $all[$code][4]);
		};
	}

	private function mayFix($change) {
		return $this->user->hasPermission('access', 'catalog/product') &&
			(!$change ||
				($this->user->hasPermission('modify', self::ROUTE) &&
					$this->user->hasPermission('modify', 'catalog/product')));
	}

	public function index() {
		$data = $this->load->language(self::ROUTE);
		$health = $this->health();
		$urls = [];
		$edit = [];
		$checks = [];

		foreach (
			[
				'overview',
				'start',
				'step',
				'stop',
				'recheck',
				'support',
				'bulkPreview',
				'items',
				'thumbs',
				'hide',
				'could',
				'history',
				'counts',
				'weekly',
				'connectState',
				'connect',
				'connectPoll',
				'connectSend',
				'disconnect',
				'wipe',
				'pictures',
				'lighter',
				'lighterPreview',
				'lighterStep',
				'lighterSwitch',
				'lighterRemove',
				'one',
				'categories',
				'save',
				'bulk',
				'changes',
				'undo',
				'csv'
			]
			as $action
		) {
			$urls[$action] = $this->address(self::ROUTE . '/' . $action);
		}
		$urls['supportPack'] = $this->address(self::ROUTE . '/supportPack');

		foreach (
			[
				'product' => 'catalog/product/edit',
				'category' => 'catalog/category/edit',
				'information' => 'catalog/information/edit',
				'manufacturer' => 'catalog/manufacturer/edit',
				'banner' => 'design/banner/edit',
				'option' => 'catalog/option/edit',
				'order' => 'sale/order/info',
				'currency' => 'localisation/currency/edit',
				'tax_class' => 'localisation/tax_class/edit',
				'user' => 'user/user/edit',
				'order_status' => 'localisation/order_status/edit',
				'stock_status' => 'localisation/stock_status/edit'
			]
			as $kind => $route
		) {
			if ($this->user->hasPermission('access', substr($route, 0, strrpos($route, '/')))) {
				$edit[$kind] = $this->address($route);
			}
		}

		$types = ['payment' => '&type=payment', 'shipping' => '&type=shipping', 'total' => '&type=total'];

		foreach ($types as $kind => $more) {
			$edit[$kind] = $this->address('marketplace/extension', $more);
		}

		$edit['setting'] = $this->address('setting/setting');

		foreach (Webguard_Health_Studio::all() as $code => $check) {
			$checks[$code] = [
				'area' => $check[0],
				'level' => $check[1],
				'part' => $check[3],
				'effect' => Webguard_Health_Studio::effect($code),
				'noun' => Webguard_Health_Studio::noun($code),
				'could' => in_array($code, Webguard_Health_Studio::unsure(), true),
				'security' => in_array($code, Webguard_Health_Studio::security(), true),
				'technical' => in_array($code, Webguard_Health_Studio::technical(), true),
				'open' =>
					$check[5] !== '' && $this->user->hasPermission('access', $check[5])
						? $this->address($check[5], $check[6])
						: ''
			];
		}

		Webguard_Health_Studio::quiet(function () use ($health) {
			$health->remember('admin', basename(rtrim(str_replace('\\', '/', DIR_APPLICATION), '/')));
			$health->remember(
				'https',
				!empty($this->request->server['HTTPS']) &&
				strtolower((string) $this->request->server['HTTPS']) !== 'off'
					? '1'
					: '0'
			);
		});
		$data['setup'] = json_encode(
			[
				'urls' => $urls,
				'help' => $this->helpFacts(),
				'now' => date('Y-m-d H:i:s'),
				'tools' => Webguard_Health_Studio_Tools::of($this->registry),
				'text' => $data,
				'canChange' => $this->user->hasPermission('modify', self::ROUTE),
				'mayFix' => $this->mayFix(true),
				'maySee' => $this->mayFix(false),
				'symbol' => ['', ''],
				'checks' => $checks,
				'shows' => $health->showsCould(),
				'maySold' => $this->user->hasPermission('access', 'sale/order'),
				'edit' => $edit,
				'base' => $health->base(),
				'pages' => $this->samples($health->base()),
				'weekly' => $this->weeklyState($health),
				'connect' => (new Webguard_Health_Studio_Connect($this->registry))->state(),
				'image' => $health->base() . 'image/'
			],
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
		);
		$this->document->setTitle($data['text_name']);
		$this->document->addStyle('view/stylesheet/webguard_health_studio.css');
		$this->document->addScript('view/javascript/webguard_health_studio_kit.js');
		$this->document->addScript('view/javascript/webguard_health_studio.js');
		// Where an older tool went is said only where one is installed.
		$data['older'] = (bool) $this->db->query(
			'SELECT extension_id FROM `' .
				DB_PREFIX .
				"extension` WHERE `type` = 'module' AND `code` IN ('webguard_store_checkup', 'webguard_catalog_check', 'webguard_image_check') LIMIT 1"
		)->num_rows;
		$data['version'] = self::VERSION;
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	// One page of each kind for the look at pictures on a page.
	private function samples($base) {
		$p = DB_PREFIX;
		$out = ['home' => $base];
		$sources = [
			'product' => [
				'product_id',
				"SELECT p.product_id AS id FROM `{$p}product` p JOIN `{$p}product_to_store` s ON (s.product_id = p.product_id AND s.store_id = 0) WHERE p.status = 1 AND p.date_available <= NOW() ORDER BY p.viewed DESC, p.product_id LIMIT 1",
				'product/product'
			],
			'category' => [
				'path',
				"SELECT c.category_id AS id FROM `{$p}category` c JOIN `{$p}category_to_store` s ON (s.category_id = c.category_id AND s.store_id = 0) WHERE c.status = 1 ORDER BY c.parent_id, c.sort_order, c.category_id LIMIT 1",
				'product/category'
			],
			'information' => [
				'information_id',
				"SELECT i.information_id AS id FROM `{$p}information` i JOIN `{$p}information_to_store` s ON (s.information_id = i.information_id AND s.store_id = 0) WHERE i.status = 1 ORDER BY i.sort_order LIMIT 1",
				'information/information'
			]
		];

		foreach ($sources as $name => $source) {
			try {
				$row = $this->db->query($source[1])->row;

				if ($row) {
					$out[$name] = $base . 'index.php?route=' . $source[2] . '&' . $source[0] . '=' . (int) $row['id'];
				}
			} catch (\Throwable $problem) {
				continue;
			}
		}

		return $out;
	}

	private function weeklyState($health) {
		$out = [
			'on' => (bool) $health->setting('weekly'),
			'digest' => (bool) $health->setting('digest'),
			'email' => (string) $health->setting('email'),
			'store' => (string) $this->config->get('config_email'),
			'next' => '',
			'mailed' => '',
			'problem' => ''
		];

		try {
			$this->calm(function () use ($health, &$out) {
				foreach (['next', 'mailed', 'problem'] as $name) {
					$out[$name] = $health->state($name);
				}
			});
		} catch (\Throwable $problem) {
			$out['next'] = '';
		}

		return $out;
	}

	private function answer($data) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function problem($key) {
		$this->answer(['error' => $this->language->get($key)]);

		return false;
	}

	private function input($change) {
		$this->load->language(self::ROUTE);

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			return $this->problem('error_request');
		}

		if (!$this->user->hasPermission($change ? 'modify' : 'access', self::ROUTE)) {
			return $this->problem('error_permission');
		}

		$in = json_decode((string) file_get_contents('php://input', false, null, 0, 262144), true);

		return is_array($in) ? $in : $this->problem('error_request');
	}

	private function text($in, $key, $limit = 300) {
		return isset($in[$key]) && is_scalar($in[$key])
			? mb_substr(Webguard_Health_Studio::utf8(trim((string) $in[$key])), 0, $limit, 'UTF-8')
			: '';
	}

	private function number($in, $key, $max = 1000000000) {
		return isset($in[$key]) && is_numeric($in[$key]) ? max(0, min($max, (int) $in[$key])) : 0;
	}

	// Answers with what $do returns. A store whose tables are broken gets a sentence instead of an error page.
	private function reply($do) {
		try {
			$out = $this->calm(function () use ($do) {
				return $do($this->health());
			});

			if ($out !== null) {
				$this->answer($out);
			}
		} catch (\Throwable $problem) {
			$this->problem('error_tables');
		}
	}

	// The database's own complaint about a missing table is not printed into an answer. It comes as an exception too.
	private function calm($do) {
		$previous = null;
		$previous = set_error_handler(function ($level, $message, $file = '', $line = 0) use (&$previous) {
			if (strpos($message, 'mysqli') === 0) {
				return true;
			}

			return $previous ? call_user_func($previous, $level, $message, $file, $line) : false;
		});

		try {
			return $do();
		} finally {
			restore_error_handler();
		}
	}

	// ---- looking ----

	public function overview() {
		if ($this->input(false) !== false) {
			$this->reply(function ($health) {
				return $health->overview($this->may());
			});
		}
	}

	public function start() {
		if ($this->input(false) !== false) {
			$this->reply(function ($health) {
				return ['run' => $health->begin('hand'), 'share' => 0];
			});
		}
	}

	public function step() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($health) use ($in) {
				$out = $health->step($this->number($in, 'run'), 0.8);

				if (!empty($out['stale'])) {
					$this->problem('error_run');

					return null;
				}

				return $out;
			});
		}
	}

	public function stop() {
		if ($this->input(false) !== false) {
			$this->reply(function ($health) {
				$health->stop();

				return ['ok' => true];
			});
		}
	}

	// One check, or one thing of it, again.
	public function recheck() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		$code = $this->text($in, 'code', 24);
		$mark = $this->text($in, 'mark', 32);
		$after = $this->text($in, 'after', 32);
		$may = $this->may();

		if (!$may($code)) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($health) use ($code, $mark, $after) {
			return $health->recheck(
				$code,
				preg_match('/^[0-9a-f]{32}$/D', $mark) ? $mark : '',
				preg_match('/^[0-9a-f]{32}$/D', $after) ? $after : '',
				1.5
			);
		});
	}

	public function support() {
		if ($this->input(false) === false) {
			return;
		}

		if (!$this->user->hasPermission('access', 'marketplace/extension')) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($health) {
			return [
				'text' => 'WebGuard Store Check ' . self::VERSION . "\n" . $health->support(),
				'size' => $health->size()
			];
		});
	}

	public function items() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		$code = $this->text($in, 'code', 24);
		$may = $this->may();

		if (!$may($code)) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($health) use ($in, $code) {
			return $health->items(
				$code,
				$this->text($in, 'what', 8),
				!empty($in['off']),
				$this->text($in, 'find', 100),
				$this->number($in, 'page', 100000),
				min(500, max(1, $this->number($in, 'limit') ?: 50))
			);
		});
	}

	// Small pictures of what a check found.
	public function thumbs() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		$may = $this->may();
		$asked = [];

		foreach (isset($in['codes']) && is_array($in['codes']) ? array_slice($in['codes'], 0, 40) : [] as $code) {
			if (is_string($code) && $may($code)) {
				$asked[] = $code;
			}
		}

		$marks = [];

		foreach (isset($in['marks']) && is_array($in['marks']) ? array_slice($in['marks'], 0, 100) : [] as $mark) {
			if (is_string($mark) && preg_match('/^[0-9a-f]{32}$/D', $mark)) {
				$marks[] = $mark;
			}
		}

		$this->reply(function ($health) use ($asked, $marks) {
			$until = microtime(true) + 1.2;
			$out = [];

			foreach ($asked as $code) {
				if ($out && microtime(true) > $until) {
					break;
				}

				$out[$code] = $health->thumbs($code, $marks, max(0.1, $until - microtime(true)));
			}

			return ['thumbs' => (object) $out];
		});
	}

	// One list, or all findings, as a file Excel reads. No cell can run as a formula.
	public function csv() {
		$this->load->language(self::ROUTE);
		$code =
			isset($this->request->get['code']) && is_string($this->request->get['code'])
				? $this->request->get['code']
				: '';
		$all = Webguard_Health_Studio::all();
		$may = $this->may();

		if (!$this->user->hasPermission('access', self::ROUTE) || ($code !== '' && !$may($code))) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($health) use ($code, $all, $may) {
			$lines = [['Finding', 'Name', 'Details', 'ID', 'Found first', 'Checked', 'State']];
			$codes = $code !== '' ? [$code] : array_keys($all);
			$n = 0;
			$run = $health->current();
			$hidden = $health->hidden($run);
			$counts = [];

			foreach (
				$this->db->query(
					'SELECT code, failed, checked FROM ' . $health->table('count') . ' WHERE run_id = ' . $run
				)->rows
				as $row
			) {
				$counts[$row['code']] = $row;
			}

			foreach ($codes as $one) {
				if (!$may($one)) {
					continue;
				}

				$could = in_array($one, Webguard_Health_Studio::unsure(), true);

				if ($could && $code === '' && !$health->showsCould()) {
					continue;
				}

				$title = explode('|', $this->language->get('js_c_' . $one));
				$state = !empty($counts[$one]['failed'])
					? 'js_csv_failed'
					: (isset($hidden['all'][$one])
						? 'js_csv_ignored'
						: ($could
							? 'js_could'
							: 'js_csv_read'));

				for ($page = 0; $n < 50000; $page++) {
					$rows = $health->items($one, 'now', false, '', $page, 500);

					foreach ($rows['rows'] as $row) {
						$lines[] = [
							$title[0],
							$row['name'],
							$row['note'],
							(int) $row['id'] ? (int) $row['id'] : '',
							$row['since'],
							isset($counts[$one]) ? $counts[$one]['checked'] : '',
							$this->language->get($state)
						];
						$n++;
					}

					if (count($rows['rows']) < 500) {
						break;
					}
				}
			}

			if ($n >= 50000) {
				$lines[] = [$this->language->get('js_csv_cut'), '', '', '', '', '', ''];
			}

			$out = "\xEF\xBB\xBF";

			foreach ($lines as $line) {
				foreach ($line as &$cell) {
					$cell = (string) $cell;

					if ($cell !== '' && strpos("=+-@\t\r", $cell[0]) !== false && !is_numeric($cell)) {
						$cell = "'" . $cell;
					}

					$cell = '"' . str_replace('"', '""', $cell) . '"';
				}

				unset($cell);
				$out .= implode(',', $line) . "\r\n";
			}

			$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
			$this->response->addHeader(
				'Content-Disposition: attachment; filename="health-' .
					($code !== '' ? $code . '-' : '') .
					date('Y-m-d') .
					'.csv"'
			);
			$this->response->addHeader('Cache-Control: no-store');
			$this->response->addHeader('X-Content-Type-Options: nosniff');
			$this->response->setOutput($out);

			return null;
		});
	}

	public function hide() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$code = $this->text($in, 'code', 24);
		$mark = $this->text($in, 'mark', 32);
		$may = $this->may();

		if (!$may($code)) {
			$this->problem('error_permission');

			return;
		}

		if ($mark !== '' && !preg_match('/^[0-9a-f]{32}$/D', $mark)) {
			$this->problem('error_request');

			return;
		}

		$reason = $this->text($in, 'reason', 200);
		$until = in_array($this->text($in, 'until', 10), ['30', '90', '365'], true)
			? "'" . date('Y-m-d', time() + 86400 * (int) $this->text($in, 'until', 10)) . "'"
			: 'NULL';
		$change = $this->text($in, 'until', 10) === 'change';

		$this->reply(function ($health) use ($in, $code, $mark, $reason, $until, $change) {
			$seen = '';

			if ($change) {
				$row =
					$mark !== ''
						? $this->db->query(
							'SELECT MD5(note) AS v FROM ' .
								$health->table('item') .
								' WHERE run_id = ' .
								$health->current() .
								" AND code = '" .
								$this->db->escape($code) .
								"' AND mark = '" .
								$mark .
								"'"
						)->row
						: $this->db->query(
							'SELECT n AS v FROM ' .
								$health->table('count') .
								' WHERE run_id = ' .
								$health->current() .
								" AND code = '" .
								$this->db->escape($code) .
								"'"
						)->row;
				$seen = $row ? (string) $row['v'] : '';
			}

			if (!empty($in['show'])) {
				$this->db->query(
					'DELETE FROM ' .
						$health->table('hide') .
						" WHERE code = '" .
						$this->db->escape($code) .
						"'" .
						($mark !== '' || empty($in['all']) ? " AND mark = '" . $mark . "'" : '')
				);
			} elseif ((int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $health->table('hide'))->row['n'] < 50000) {
				$this->db->query(
					'REPLACE INTO ' .
						$health->table('hide') .
						" SET code = '" .
						$this->db->escape($code) .
						"', mark = '" .
						$mark .
						"', reason = '" .
						$this->db->escape($reason) .
						"', until = " .
						$until .
						", seen = '" .
						$this->db->escape($seen) .
						"', user_id = " .
						(int) $this->user->getId() .
						", made = '" .
						date('Y-m-d H:i:s') .
						"'"
				);
			}

			return ['ok' => true];
		});
	}

	// Whether what could be is shown.
	public function could() {
		$in = $this->input(true);

		if ($in !== false) {
			$this->reply(function ($health) use ($in) {
				$this->store(['could' => !empty($in['on']) ? '1' : '0']);

				return ['shows' => $health->showsCould()];
			});
		}
	}

	// ---- since last time ----

	public function history() {
		if ($this->input(false) !== false) {
			$this->reply(function ($health) {
				return $health->history($this->may()) + ['weekly' => $this->weeklyState($health)];
			});
		}
	}

	public function counts() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($health) use ($in) {
				return ['counts' => $health->runCounts($this->number($in, 'run'), $this->may())];
			});
		}
	}

	private function store($values) {
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting(self::CODE);

		foreach ($values as $key => $value) {
			$settings[self::CODE . '_' . $key] = $value;
			$this->config->set(self::CODE . '_' . $key, $value);
		}

		$this->model_setting_setting->editSetting(self::CODE, $settings);

		// OpenCart takes the settings away when a module is uninstalled. The address comes back from here.
		foreach (['email', 'could'] as $key) {
			if (isset($values[$key])) {
				$this->health()->remember($key, $values[$key]);
			}
		}
	}

	// An event is in the store only while it is needed.
	private function event($name, $on) {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode(self::EVENT . $name);

		if ($on) {
			$this->model_setting_event->addEvent(
				self::EVENT . $name,
				$name === 'note' ? 'catalog/controller/*/before' : 'catalog/model/tool/image/resize/after',
				self::ROUTE . '/' . $name,
				1,
				99
			);
		}
	}

	public function weekly() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$on = !empty($in['on']);
		$digest = !empty($in['digest']);
		$email = $this->text($in, 'email', 96);

		if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$this->problem('error_email');

			return;
		}

		$this->reply(function ($health) use ($on, $digest, $email) {
			$was = (bool) $health->setting('weekly');
			$this->store(['weekly' => $on ? '1' : '0', 'digest' => $on && $digest ? '1' : '0', 'email' => $email]);
			$this->event('note', $on);

			if ($on && !$was) {
				$health->remember('next', date('Y-m-d H:i:s'));
			}

			return ['weekly' => $this->weeklyState($health)];
		});
	}

	// ---- the connection to a WebGuard account ----

	private function link() {
		return new Webguard_Health_Studio_Connect($this->registry);
	}

	private function forget($keys) {
		$values = [];

		foreach ($keys as $key) {
			$values['connect_' . $key] = '';
		}

		$this->store($values);
	}

	public function connectState() {
		if ($this->input(false) !== false) {
			$this->answer(['connect' => $this->link()->state()]);
		}
	}

	// The owner pressed Connect. The answer holds the address where they approve it.
	public function connect() {
		if ($this->input(true) === false) {
			return;
		}

		$out = $this->link()->start($this->health()->base(), self::VERSION);

		if (!isset($out['save'])) {
			$this->answer(['error' => $out['error'] !== '' ? $out['error'] : $this->language->get('error_connect')]);

			return;
		}

		$save = [];

		foreach ($out['save'] as $key => $value) {
			$save['connect_' . $key] = $value;
		}

		$this->store($save + ['connect_problem' => '']);
		$this->answer(['approve' => $out['approve'], 'connect' => $this->link()->state()]);
	}

	public function connectPoll() {
		if ($this->input(true) === false) {
			return;
		}

		$out = $this->link()->poll();

		if ($out['status'] === 'connected') {
			$this->store(['connect_key' => $out['key'], 'connect_since' => $this->link()->now(), 'connect_sent' => '']);
			$this->forget(['pair_id', 'pair_secret', 'pair_code', 'pair_until']);
			$this->sendSummary();
		} elseif ($out['status'] === 'expired') {
			$this->forget(['pair_id', 'pair_secret', 'pair_code', 'pair_until']);
		}

		$this->answer(['status' => $out['status'], 'connect' => $this->link()->state()]);
	}

	// Once a day when the page opens, and when the owner presses Send now.
	public function connectSend() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		if (!empty($in['auto']) && !$this->link()->due()) {
			$this->answer(['connect' => $this->link()->state()]);

			return;
		}

		$error = $this->sendSummary();
		$this->answer(($error !== '' ? ['error' => $error] : []) + ['connect' => $this->link()->state()]);
	}

	public function disconnect() {
		if ($this->input(true) === false) {
			return;
		}

		$status = $this->link()->disconnect();
		$this->forget(['key', 'since', 'sent', 'problem', 'pair_id', 'pair_secret', 'pair_code', 'pair_until']);
		$this->answer([
			'gone' => $status === 200 || $status === 401,
			'connect' => $this->link()->state()
		]);
	}

	// The findings as the person who is signed in sees them. What could be is never sent.
	private function sendSummary() {
		$this->load->language(self::ROUTE);
		$health = $this->health();
		$view = $health->overview($this->may());

		if (empty($view['run'])) {
			return '';
		}

		$level = ['stop' => 'problem', 'cost' => 'attention', 'look' => 'info'];
		$findings = [];

		foreach (array_slice($view['findings'], 0, 80) as $one) {
			$words = explode('|', $this->language->get('js_c_' . $one['code']));
			$noun = explode('|', $this->language->get('js_n_' . Webguard_Health_Studio::noun($one['code'])));
			$count = str_replace('{n}', (string) $one['n'], $one['n'] === 1 ? $noun[0] : (isset($noun[1]) ? $noun[1] : $noun[0]));
			$findings[] = [
				'key' => $one['code'],
				'level' => $level[Webguard_Health_Studio::effect($one['code'])],
				'title' => $words[0],
				'text' => trim((isset($words[1]) ? $words[1] . ' ' : '') . $count . '.')
			];
		}

		$at = !empty($view['run']['finished']) ? $view['run']['finished'] : $view['run']['started'];
		$out = $this->link()->send($findings, self::VERSION, $this->link()->utc($at));

		if ($out['status'] === 401) {
			$this->forget(['key', 'since', 'sent']);
			$this->store(['connect_problem' => $this->language->get('error_connect_gone')]);

			return $this->language->get('error_connect_gone');
		}

		if ($out['status'] !== 200 && $out['status'] !== 429) {
			$problem = $out['error'] !== '' ? $out['error'] : $this->language->get('error_connect');
			$this->store(['connect_problem' => $problem]);

			return $problem;
		}

		$this->store(['connect_sent' => $this->link()->now(), 'connect_problem' => '']);

		return '';
	}

	// ---- pictures ----

	public function pictures() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		if (!$this->user->hasPermission('access', 'catalog/product')) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($health) use ($in) {
			$out = $health
				->pictures()
				->listing(
					$this->text($in, 'sort', 8),
					$this->text($in, 'find', 100),
					$this->number($in, 'page', 100000)
				);

			foreach ($out['rows'] as &$row) {
				$row['thumb'] =
					(int) $row['exact'] && in_array($row['kind'], ['jpg', 'png', 'gif', 'webp'], true)
						? $health->pictures()->thumb($row['path'])
						: '';
			}

			unset($row);

			return $out;
		});
	}

	private function mayPictures() {
		if ($this->user->hasPermission('access', 'catalog/product')) {
			return true;
		}

		return $this->problem('error_permission');
	}

	public function lighter() {
		if ($this->input(false) !== false && $this->mayPictures()) {
			$this->reply(function ($health) {
				return $health->pictures()->lighter();
			});
		}
	}

	public function lighterPreview() {
		$in = $this->input(false);

		if ($in !== false && $this->mayPictures()) {
			$this->reply(function ($health) use ($in) {
				return ['preview' => $health->pictures()->preview($this->number($in, 'number', 10000))];
			});
		}
	}

	private function mayCopy() {
		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			return $this->problem('error_permission');
		}

		return true;
	}

	public function lighterStep() {
		$in = $this->input(true);

		if ($in !== false && $this->mayCopy()) {
			$this->reply(function ($health) use ($in) {
				$after = $this->text($in, 'after', 32);

				if (!Webguard_Health_Studio_Pictures::canCopy()) {
					$this->problem('error_gd');

					return null;
				}

				return $health->pictures()->makeLighter(preg_match('/^[0-9a-f]{32}$/D', $after) ? $after : '', 2) + [
					'lighter' => $health->pictures()->lighter()
				];
			});
		}
	}

	public function lighterSwitch() {
		$in = $this->input(true);

		if ($in !== false && $this->mayCopy()) {
			$this->reply(function ($health) use ($in) {
				$this->store(['lighter' => !empty($in['on']) ? '1' : '0']);
				$this->event('picture', !empty($in['on']));

				return $health->pictures()->lighter();
			});
		}
	}

	public function lighterRemove() {
		if ($this->input(true) !== false && $this->mayCopy()) {
			$this->reply(function ($health) {
				$this->store(['lighter' => '0']);
				$this->event('picture', false);

				return $health->pictures()->removeLighter(2) + ['lighter' => $health->pictures()->lighter()];
			});
		}
	}

	// ---- fixing ----

	private function fixInput($change) {
		$in = $this->input($change);

		if ($in !== false && !$this->mayFix($change)) {
			return $this->problem('error_permission');
		}

		return $in;
	}

	public function one() {
		$in = $this->fixInput(false);

		if ($in !== false) {
			$this->reply(function ($health) use ($in) {
				$id = $this->number($in, 'id');

				return [
					'product' => $health->fix()->one($id, $this->address('catalog/product/edit', '&product_id=' . $id))
				];
			});
		}
	}

	public function categories() {
		if ($this->fixInput(false) !== false) {
			$this->reply(function ($health) {
				return ['categories' => $health->fix()->categories()];
			});
		}
	}

	public function save() {
		$in = $this->fixInput(true);

		if ($in === false) {
			return;
		}

		if (empty($in['now']) || !is_array($in['now'])) {
			$this->problem('error_request');

			return;
		}

		$this->reply(function ($health) use ($in) {
			$batch = bin2hex(random_bytes(8));
			$id = $this->number($in, 'id');
			$done = $health
				->fix()
				->save($id, isset($in['was']) && is_array($in['was']) ? $in['was'] : null, $in['now'], $batch);

			if (in_array($done, ['stale', 'wrong', 'gone'], true)) {
				$this->problem('error_' . $done);

				return null;
			}

			return [
				'changed' => $done === 'changed',
				'batch' => $batch,
				'product' => $health->fix()->one($id, $this->address('catalog/product/edit', '&product_id=' . $id))
			];
		});
	}

	// What it would change, before anything is changed.
	public function bulkPreview() {
		$this->many(false);
	}

	public function bulk() {
		$this->many(true);
	}

	private function many($write) {
		$in = $this->fixInput($write);

		if ($in === false) {
			return;
		}

		$ids = [];

		foreach (isset($in['ids']) && is_array($in['ids']) ? array_slice($in['ids'], 0, 100) : [] as $id) {
			if (is_numeric($id) && (int) $id > 0) {
				$ids[(int) $id] = (int) $id;
			}
		}

		$batch = $this->text($in, 'batch', 16);
		$value = isset($in['value']) && is_scalar($in['value']) ? $in['value'] : '';

		if (!$ids) {
			$this->problem('error_request');

			return;
		}

		$this->reply(function ($health) use ($in, $ids, $batch, $value, $write) {
			if (!$write) {
				return $health
					->fix()
					->preview(
						array_values($ids),
						$this->text($in, 'field', 20),
						is_bool($value) ? '' : (string) $value
					);
			}

			$batch = preg_match('/^[0-9a-f]{16}$/D', $batch) ? $batch : bin2hex(random_bytes(8));
			$out = $health
				->fix()
				->bulk(
					array_values($ids),
					$this->text($in, 'field', 20),
					is_bool($value) ? '' : (string) $value,
					$batch
				);

			if ($out['wrong']) {
				$this->problem('error_wrong');

				return null;
			}

			return $out + ['batch' => $batch];
		});
	}

	public function changes() {
		if ($this->fixInput(false) !== false) {
			$this->reply(function ($health) {
				return ['rows' => $health->fix()->changes()];
			});
		}
	}

	public function undo() {
		$in = $this->fixInput(true);

		if ($in !== false) {
			$this->reply(function ($health) use ($in) {
				return $health->fix()->undo($this->text($in, 'batch', 16));
			});
		}
	}

	// Everything noticed. Settings, key and the lighter copies stay.
	public function wipe() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		if ($this->text($in, 'word', 10) !== 'DELETE') {
			$this->problem('error_word');

			return;
		}

		$this->reply(function ($health) {
			$health->wipe();

			return ['ok' => true];
		});
	}

	// ---- installing ----

	private function fromList($action) {
		return isset($this->request->get['route']) &&
			$this->request->get['route'] === 'extension/extension/module/' . $action &&
			$this->user->hasPermission('modify', 'extension/extension/module');
	}

	// Safe to repeat. What the owner set and what was found stays.
	public function install() {
		if (!$this->fromList('install')) {
			return;
		}

		$h = $this->health();
		$end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('run') .
				' (run_id INT NOT NULL AUTO_INCREMENT, started DATETIME NOT NULL, finished DATETIME NULL, how VARCHAR(8) NOT NULL, products INT NOT NULL, pictures INT NOT NULL, stops INT NOT NULL, costs INT NOT NULL, looks INT NOT NULL, fresh INT NOT NULL, gone INT NOT NULL, PRIMARY KEY (run_id))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('count') .
				' (run_id INT NOT NULL, code VARCHAR(24) NOT NULL, n INT NOT NULL, fresh INT NOT NULL, gone INT NOT NULL, off INT NOT NULL, failed TINYINT NOT NULL, checked DATETIME NOT NULL, PRIMARY KEY (run_id, code))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('item') .
				' (run_id INT NOT NULL, code VARCHAR(24) NOT NULL, mark CHAR(32) CHARACTER SET ascii NOT NULL, kind VARCHAR(14) NOT NULL, id INT NOT NULL, ref VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, note VARCHAR(255) NOT NULL, off TINYINT NOT NULL, state VARCHAR(5) NOT NULL, since DATETIME NOT NULL, sold INT NOT NULL, PRIMARY KEY (run_id, code, mark), KEY thing (run_id, kind, id))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('file') .
				' (run_id INT NOT NULL, mark CHAR(32) CHARACTER SET ascii NOT NULL, low CHAR(32) CHARACTER SET ascii NOT NULL, path VARCHAR(255) NOT NULL, exact TINYINT NOT NULL, bytes BIGINT NOT NULL, w INT NOT NULL, h INT NOT NULL, kind VARCHAR(5) NOT NULL, hash CHAR(32) CHARACTER SET ascii NOT NULL, made INT NOT NULL, PRIMARY KEY (run_id, mark), KEY low (run_id, low), KEY bytes (run_id, bytes), KEY hash (run_id, hash))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('use') .
				' (run_id INT NOT NULL, mark CHAR(32) CHARACTER SET ascii NOT NULL, exact CHAR(32) CHARACTER SET ascii NOT NULL, kind VARCHAR(14) NOT NULL, id INT NOT NULL, path VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, off TINYINT NOT NULL, full TINYINT NOT NULL, PRIMARY KEY (run_id, mark, kind, id), KEY exact (run_id, exact))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('hide') .
				' (code VARCHAR(24) NOT NULL, mark CHAR(32) CHARACTER SET ascii NOT NULL, reason VARCHAR(255) NOT NULL, until DATE NULL, seen VARCHAR(32) NOT NULL, user_id INT NOT NULL, made DATETIME NOT NULL, PRIMARY KEY (code, mark))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('change') .
				' (change_id INT NOT NULL AUTO_INCREMENT, batch CHAR(16) NOT NULL, product_id INT NOT NULL, before_text TEXT NOT NULL, after_text TEXT NOT NULL, user_id INT NOT NULL, made DATETIME NOT NULL, undone TINYINT NOT NULL, PRIMARY KEY (change_id), KEY batch (batch))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('copy') .
				' (file CHAR(32) CHARACTER SET ascii NOT NULL, mark CHAR(32) CHARACTER SET ascii NOT NULL, path VARCHAR(500) NOT NULL, kind VARCHAR(5) NOT NULL, was INT NOT NULL, is_ INT NOT NULL, made DATETIME NOT NULL, PRIMARY KEY (file))' .
				$end
		);
		$this->db->query(
			'CREATE TABLE IF NOT EXISTS ' .
				$h->table('state') .
				' (name VARCHAR(16) NOT NULL, value MEDIUMTEXT NOT NULL, PRIMARY KEY (name))' .
				$end
		);
		$this->load->model('setting/setting');
		$old = $this->model_setting_setting->getSetting(self::CODE);
		$settings = [];

		foreach (
			[
				'status' => '1',
				'weekly' => '0',
				'digest' => '0',
				'email' => '',
				'lighter' => '0',
				'could' => '1'
			]
			as $key => $value
		) {
			$settings[$key] =
				isset($old[self::CODE . '_' . $key]) && $key !== 'status' ? $old[self::CODE . '_' . $key] : $value;

			$kept =
				in_array($key, ['key', 'email', 'could'], true) && !isset($old[self::CODE . '_' . $key])
					? $h->state($key)
					: '';
			$settings[$key] = $kept !== '' ? $kept : $settings[$key];
		}

		$this->store($settings);
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode(self::EVENT . 'menu');
		// After the others, so that their entries are there to be put in order.
		$this->model_setting_event->addEvent(
			self::EVENT . 'menu',
			'admin/view/common/column_left/before',
			self::ROUTE . '/menu',
			1,
			99
		);
		$this->event('note', $settings['weekly'] === '1');
		$this->event('picture', $settings['lighter'] === '1');
	}

	// What was found, what was changed and the key stay. Pages go back to OpenCart's own pictures.
	public function uninstall() {
		if (!$this->fromList('uninstall')) {
			return;
		}

		$this->load->model('setting/event');

		foreach (['menu', 'note', 'picture'] as $name) {
			$this->model_setting_event->deleteEventByCode(self::EVENT . $name);
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting(self::CODE);
		Webguard_Health_Studio::quiet(function () {
			$this->health()->pictures()->removeLighter(15);
		});
	}

	// The menu entry, and the three older tools out of the menu.
	public function menu(&$route = '', &$data = [], &$code = '') {
		if (
			!isset($data['menus']) ||
			!is_array($data['menus']) ||
			empty($this->session->data['user_token']) ||
			!$this->user->hasPermission('access', self::ROUTE)
		) {
			return;
		}

		$entry = [
			'name' => 'Store Check',
			'href' => $this->url->link(self::ROUTE, $this->token(), true),
			'children' => []
		];
		$at = null;

		foreach ($data['menus'] as $i => $menu) {
			if ($this->isOlder($menu)) {
				unset($data['menus'][$i]);

				continue;
			}

			if (isset($menu['children']) && is_array($menu['children'])) {
				$left = [];

				foreach ($menu['children'] as $child) {
					if (!$this->isOlder($child) && !(isset($child['href']) && $child['href'] === $entry['href'])) {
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

	private function isOlder($entry) {
		$href = isset($entry['href']) && is_string($entry['href']) ? $entry['href'] : '';

		foreach ($this->older as $code) {
			if (strpos($href, 'route=extension/module/' . $code . '&') !== false) {
				return true;
			}
		}

		return false;
	}

	// What the Help window takes along. Nothing about customers or orders.
	// A file with the store's setup and this tool's settings, for who helps. Nothing is sent.
	public function supportPack() {
		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');

			return;
		}

		Webguard_Health_Studio_Tools::pack($this->registry, self::ROUTE, $this->helpFacts(), 'webguard_health_', [
			'storeCheck' => function () {
				return explode("\n", $this->health()->support());
			}
		]);
	}

	private function helpFacts() {
		return [
			'product' => 'store-check',
			'name' => 'WebGuard Store Check',
			'version' => self::VERSION,
			'opencart' => defined('VERSION') ? VERSION : '',
			'php' => PHP_VERSION,
			'site' => defined('HTTP_CATALOG') ? HTTP_CATALOG : '',
		];
	}
}
