<?php
/**
 * Products Studio: its admin page.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardProductsStudio extends Controller {
	const VERSION = '1.1.0';
	const ROUTE = 'extension/module/webguard_products_studio';
	const CODE = 'module_webguard_products_studio';

	private $events = [
		'menu' => ['admin/view/common/column_left/before', 'menu'],
		'edit_b' => ['admin/model/catalog/product/editProduct/before', 'formBefore'],
		'edit_a' => ['admin/model/catalog/product/editProduct/after', 'formAfter'],
		'add' => ['admin/model/catalog/product/addProduct/after', 'formAdded'],
		'shop' => ['catalog/controller/*/before', 'note'],
		'order_b' => ['catalog/model/checkout/order/addOrderHistory/before', 'orderBefore'],
		'order_a' => ['catalog/model/checkout/order/addOrderHistory/after', 'orderAfter']
	];

	private function studio() {
		return new Webguard_Products_Studio_Batch($this->registry);
	}

	private function records() {
		return new Webguard_Products_Studio_Log($this->registry);
	}

	private function token() {
		return 'user_token=' . $this->session->data['user_token'];
	}

	private function address($route) {
		return str_replace('&amp;', '&', $this->url->link($route, $this->token(), true));
	}

	private function say() {
		$language = $this->language;

		return function ($key) use ($language) {
			return $language->get($key);
		};
	}

	private function me() {
		return [(int) $this->user->getId(), (string) $this->user->getUserName()];
	}

	private function mayChange() {
		return $this->user->hasPermission('modify', self::ROUTE) &&
			$this->user->hasPermission('modify', 'catalog/product');
	}

	public function index() {
		$data = $this->load->language(self::ROUTE);
		$studio = $this->studio();
		Webguard_Products_Studio::quietly(function () use ($studio) {
			$studio->upgrade();
		});
		$urls = [];

		foreach (
			[
				'start',
				'rows',
				'longText',
				'example',
				'counts',
				'saveView',
				'dropView',
				'begin',
				'add',
				'prepare',
				'review',
				'leave',
				'run',
				'stop',
				'finish',
				'drop',
				'history',
				'undo',
				'product',
				'feed',
				'plans',
				'clashes',
				'savePlan',
				'movePlan',
				'endPlan',
				'dropPlan',
				'planItems',
				'export',
				'batchFile',
				'tick',
				'saveSettings',
				'settings',
				'wipe'
			]
			as $action
		) {
			$urls[$action] = $this->address(self::ROUTE . '/' . $action);
		}
		$urls['supportPack'] = $this->address(self::ROUTE . '/supportPack');

		$data['reading'] = $this->user->hasPermission('access', 'catalog/product');
		$currency = (string) $this->config->get('config_currency');
		$data['setup'] = json_encode(
			[
				'urls' => $urls,
				'help' => $this->helpFacts(),
				'now' => date('Y-m-d H:i:s'),
				'tools' => Webguard_Products_Studio_Tools::of($this->registry),
				'text' => $data,
				'canChange' => $this->mayChange(),
				'canSet' => $this->user->hasPermission('modify', self::ROUTE),
				'reading' => $data['reading'],
				'symbol' => ['', ''],
				'currency' => $currency,
				'who' => (int) $this->user->getId(),
				'fields' => Webguard_Products_Studio::fields(),
				'lang' => (int) $this->config->get('config_language_id'),
				'group' => $studio->group(),
				'zone' => date_default_timezone_get(),
				'date' => $studio->format(),
				'edit' => $this->address('catalog/product/edit'),
				'add' => $this->user->hasPermission('modify', 'catalog/product')
					? $this->address('catalog/product/add')
					: ''
			],
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
		);
		$this->document->setTitle($data['text_name']);
		$this->document->addStyle('view/stylesheet/webguard_products_studio.css');
		$this->document->addScript('view/javascript/webguard_products_studio_kit.js');
		$this->document->addScript('view/javascript/webguard_products_studio_sheet.js');
		$this->document->addScript('view/javascript/webguard_products_studio.js');
		$data['version'] = self::VERSION;
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	// ---- asking and answering ----

	private function answer($data) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function problem($key) {
		$this->answer(['error' => $this->language->get($key), 'code' => $key]);

		return false;
	}

	// $change: the products are changed. $own: only something of this module.
	private function input($change = false, $own = false) {
		$this->load->language(self::ROUTE);

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			return $this->problem('error_request');
		}

		if (
			!$this->user->hasPermission('access', self::ROUTE) ||
			(!$own && !$this->user->hasPermission('access', 'catalog/product'))
		) {
			return $this->problem('error_permission');
		}

		if (($change && !$this->mayChange()) || ($own && !$this->user->hasPermission('modify', self::ROUTE))) {
			return $this->problem('error_permission');
		}

		$in = json_decode((string) file_get_contents('php://input', false, null, 0, 4194304), true);

		if (!is_array($in)) {
			return $this->problem('error_request');
		}

		$this->db->query('SET NAMES utf8mb4');

		return $in;
	}

	private function text($in, $key, $limit = 300) {
		return isset($in[$key]) && is_scalar($in[$key]) ? mb_substr(trim((string) $in[$key]), 0, $limit, 'UTF-8') : '';
	}

	private function int($in, $key) {
		return isset($in[$key]) && is_scalar($in[$key]) ? max(-2147483647, min(2147483647, (int) $in[$key])) : 0;
	}

	private function arr($in, $key) {
		return isset($in[$key]) && is_array($in[$key]) ? $in[$key] : [];
	}

	private function language($in, $key = 'lang') {
		$lang = $this->int($in, $key);

		return $this->studio()->fits('name', $lang) ? $lang : (int) $this->config->get('config_language_id');
	}

	private function group($in) {
		$group = $this->int($in, 'group');

		return $this->studio()->fits('special', $group) ? $group : $this->studio()->group();
	}

	// ---- the sheet ----

	public function start() {
		if ($this->input() === false) {
			return;
		}

		$studio = $this->studio();
		$lists = [];

		foreach (
			[
				'manufacturer_id',
				'tax_class_id',
				'stock_status_id',
				'weight_class_id',
				'categories',
				'store',
				'group',
				'language'
			]
			as $name
		) {
			$lists[$name] = [];

			foreach ($studio->names($name) as $id => $text) {
				$lists[$name][] = [(string) $id, $text];
			}
		}

		$views = [];

		foreach (
			$this->db->query(
				'SELECT view_id, name, definition FROM ' .
					$studio->table('view') .
					' WHERE user_id = ' .
					(int) $this->user->getId() .
					' ORDER BY name LIMIT 100'
			)->rows
			as $row
		) {
			$views[] = [
				'id' => (int) $row['view_id'],
				'name' => Webguard_Products_Studio::text($row['name']),
				'definition' => json_decode($row['definition'], true)
			];
		}

		$this->answer([
			'lists' => $lists,
			'views' => $views,
			'counts' => $studio->counts((int) $this->config->get('config_language_id')),
			'open' => $this->open()
		]);
	}

	// Sets that were stopped or cut off.
	private function open() {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT batch_id, title FROM ' .
					$this->studio()->table('change') .
					" WHERE state IN ('running', 'stopped') AND kind <> 'plan' ORDER BY batch_id DESC LIMIT 5"
			)->rows
			as $row
		) {
			$out[] = ['id' => (int) $row['batch_id'], 'title' => Webguard_Products_Studio::text($row['title'])];
		}

		return $out;
	}

	public function counts() {
		if ($this->input() !== false) {
			$this->answer([
				'counts' => $this->studio()->counts((int) $this->config->get('config_language_id')),
				'open' => $this->open()
			]);
		}
	}

	public function rows() {
		$in = $this->input();

		if ($in === false) {
			return;
		}

		$studio = $this->studio();
		$lang = $this->language($in);
		$filter = $this->arr($in, 'filter');
		$columns = array_slice($this->arr($in, 'columns'), 0, 60);
		$limit = $this->int($in, 'limit') > 0 ? min(200, $this->int($in, 'limit')) : 50;
		$out = [
			'rows' => $studio->rows(
				$filter,
				$this->text($in, 'sort', 20),
				!empty($in['down']),
				max(0, $this->int($in, 'offset')),
				$limit,
				$lang,
				$this->group($in),
				$columns,
				!empty($in['options'])
			)
		];

		if (!empty($in['count'])) {
			$out['count'] = $studio->count($filter, $lang);
		}

		foreach ($out['rows'] as $i => $row) {
			$out['rows'][$i]['image'] = $this->picture($row['image']);
		}

		if (in_array('lowest', $columns, true)) {
			$log = $this->records();
			$log->record(array_column($out['rows'], 'id'), 'outside', [0, ''], 0, true);

			foreach ($out['rows'] as $i => $row) {
				$out['rows'][$i]['lowest'] = $log->lowest($row['id'], time());
			}
		}

		$this->answer($out);
	}

	private $made = 0;

	// OpenCart's own small picture. A few new ones are made per request, the others come the next time.
	private function picture($image) {
		if ($image === '' || !mb_check_encoding($image, 'UTF-8')) {
			return '';
		}

		$image = html_entity_decode($image, ENT_QUOTES, 'UTF-8');
		$small =
			'cache/' .
			mb_substr($image, 0, (int) mb_strrpos($image, '.')) .
			'-40x40.' .
			pathinfo($image, PATHINFO_EXTENSION);

		if (!is_file(DIR_IMAGE . $small)) {
			if ($this->made++ >= 15 || !is_file(DIR_IMAGE . $image)) {
				return '';
			}

			try {
				$this->load->model('tool/image');

				return (string) $this->model_tool_image->resize($image, 40, 40);
			} catch (\Throwable $e) {
				return '';
			}
		}

		return ($this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG) .
			'image/' .
			str_replace('%2F', '/', rawurlencode($small));
	}

	// A long text in full.
	public function longText() {
		$in = $this->input();

		if ($in === false) {
			return;
		}

		$studio = $this->studio();
		$field = $this->text($in, 'field', 20);
		$lang = $this->int($in, 'lang');
		$id = $this->int($in, 'id');
		$known = $studio->fits($field, $lang) ? $studio->read([$id], [[$field, $lang]]) : [];

		if (!isset($known[$id][$field . '@' . $lang])) {
			$this->problem('e_nolang');

			return;
		}

		$this->answer(['text' => Webguard_Products_Studio::show($field, $known[$id][$field . '@' . $lang])]);
	}

	// A view with a name, or without one the sheet as this person left it.
	public function saveView() {
		$in = $this->input();

		if ($in === false) {
			return;
		}

		$name = $this->text($in, 'name', 60);
		$definition = json_encode($this->arr($in, 'definition'), JSON_INVALID_UTF8_SUBSTITUTE);
		$table = $this->studio()->table('view');
		$user = (int) $this->user->getId();

		if (strlen($definition) > 60000) {
			$this->problem('e_long');

			return;
		}

		if (
			!$this->db->query(
				'SELECT view_id FROM ' .
					$table .
					' WHERE user_id = ' .
					$user .
					" AND name = '" .
					$this->db->escape($name) .
					"'"
			)->row &&
			(int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $table . ' WHERE user_id = ' . $user)->row['n'] >= 50
		) {
			$this->problem('error_views');

			return;
		}

		$this->db->query(
			'INSERT INTO ' .
				$table .
				' SET user_id = ' .
				$user .
				", name = '" .
				$this->db->escape($name) .
				"', definition = '" .
				$this->db->escape($definition) .
				"' ON DUPLICATE KEY UPDATE definition = VALUES(definition)"
		);
		$row = $this->db->query(
			'SELECT view_id FROM ' .
				$table .
				' WHERE user_id = ' .
				$user .
				" AND name = '" .
				$this->db->escape($name) .
				"'"
		)->row;
		$this->answer(['id' => (int) $row['view_id']]);
	}

	public function dropView() {
		$in = $this->input();

		if ($in !== false) {
			$this->db->query(
				'DELETE FROM ' .
					$this->studio()->table('view') .
					' WHERE user_id = ' .
					(int) $this->user->getId() .
					' AND view_id = ' .
					$this->int($in, 'id') .
					" AND name <> ''"
			);
			$this->answer(['ok' => true]);
		}
	}

	// ---- a set of changes ----

	public function begin() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$studio = $this->studio();
		$kind = $this->text($in, 'kind', 10);
		$spec = [];
		$title = $this->language->get('title_' . ($kind === 'import' ? 'import' : 'edit'));

		if ($kind === 'many') {
			try {
				$spec = [
					'rules' => $studio->checkSpec($this->arr($in, 'rules')),
					'filter' => $this->arr($in, 'filter'),
					'lang' => $this->language($in)
				];
			} catch (InvalidArgumentException $e) {
				$this->problem($e->getMessage());

				return;
			}

			$title = $this->title($spec['rules']);
		} elseif ($kind === 'import') {
			$title .= $this->text($in, 'file', 80) === '' ? '' : ' ' . $this->text($in, 'file', 80);
		} elseif ($kind !== 'edit') {
			$this->problem('error_request');

			return;
		}

		$this->answer(['batch' => $studio->begin($kind, $title, $spec, $this->me())]);
	}

	// What a rule does, in words.
	private function title($r) {
		$money = function ($v) {
			return Webguard_Products_Studio_Money::show($v, 0);
		};
		$l = $this->language;
		$studio = $this->studio();

		switch ($r['op']) {
			case 'price':
			case 'special':
				return sprintf($l->get('title_' . $r['op'] . '_' . $r['how']), $money($r['value'])) .
					($r['end'] === 'cent' || $r['how'] === 'set' ? '' : ', ' . $l->get('title_end_' . $r['end']));
			case 'special_off':
			case 'special_dates':
				return $l->get('title_' . $r['op']);
			case 'quantity':
				return sprintf($l->get('title_quantity_' . $r['how']), $r['value']);
			case 'category':
				return sprintf(
					$l->get('title_category_' . $r['how']),
					$studio->words('categories', $r['value'], $this->say())
				);
			case 'text':
				return sprintf(
					$l->get('title_text_' . $r['how']),
					$l->get('field_' . $r['field']),
					$r['how'] === 'replace' ? $r['find'] : $r['with'],
					$r['with']
				);
			default:
				return $l->get('field_' . $r['field']) . ': ' . $studio->words($r['field'], $r['value'], $this->say());
		}
	}

	// Three real products, so that the rule is seen before it is used.
	public function example() {
		$in = $this->input();

		if ($in === false) {
			return;
		}

		$studio = $this->studio();

		try {
			$rules = $studio->checkSpec($this->arr($in, 'rules'));
		} catch (InvalidArgumentException $e) {
			$this->problem($e->getMessage());

			return;
		}

		$this->answer([
			'title' => $this->title($rules),
			'rows' => $studio->example($rules, $this->arr($in, 'filter'), $this->language($in), $this->say())
		]);
	}

	// The set, if it is this person's and still being put together.
	private function mine($in) {
		$batch = $this->studio()->get($this->int($in, 'batch'));

		if (
			!$batch ||
			((int) $batch['user_id'] !== (int) $this->user->getId() &&
				in_array($batch['state'], ['new', 'ready'], true))
		) {
			$this->problem('error_batch');

			return null;
		}

		return $batch;
	}

	public function add() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);

		if (!$batch) {
			return;
		}

		if ($batch['state'] !== 'new' || ($batch['kind'] !== 'edit' && $batch['kind'] !== 'import')) {
			$this->problem('error_batch');

			return;
		}

		if ($batch['kind'] === 'edit') {
			$this->studio()->addChanges($batch['batch_id'], $this->arr($in, 'changes'));
			$this->answer(['ok' => true]);

			return;
		}

		$by = in_array($this->text($in, 'by', 5), ['id', 'model', 'sku'], true) ? $this->text($in, 'by', 5) : 'model';
		$rows = [];

		foreach (array_slice($this->arr($in, 'rows'), 0, 500) as $row) {
			if (is_array($row) && isset($row[0], $row[1]) && is_scalar($row[0]) && is_scalar($row[1])) {
				$rows[] = array_values($row);
			}
		}

		$this->answer([
			'refused' => $this->studio()->addRows(
				$batch['batch_id'],
				$by,
				array_slice($this->arr($in, 'columns'), 0, 60),
				$rows
			)
		]);
	}

	public function prepare() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);

		if (!$batch) {
			return;
		}

		$row = $this->studio()->prepare($batch['batch_id']);
		$n = $this->db->query(
			'SELECT COUNT(*) AS n FROM ' .
				$this->studio()->table('item') .
				' WHERE batch_id = ' .
				(int) $row['batch_id']
		)->row;
		$this->answer([
			'state' => $row['state'],
			'found' => (int) $n['n'],
			'same' => (int) $row['same'],
			'place' => (int) $row['place']
		]);
	}

	public function review() {
		$in = $this->input();
		$batch = $in === false ? null : $this->mine($in);

		if (!$batch) {
			return;
		}

		$studio = $this->studio();
		$out = $studio->summary($batch['batch_id']);
		$out['list'] = $studio->items(
			$batch['batch_id'],
			$this->text($in, 'only', 10),
			$this->int($in, 'page'),
			$this->say(),
			$this->int($in, 'product')
		);

		if (!empty($in['around'])) {
			$out['around'] = $studio->around($batch['batch_id']);
		}

		$this->answer($out);
	}

	public function leave() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);

		if ($batch) {
			$this->answer([
				'done' => $this->studio()->leave(
					$batch['batch_id'],
					$this->int($in, 'item'),
					$this->text($in, 'what', 5)
				)
			]);
		}
	}

	public function run() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);

		if (!$batch) {
			return;
		}

		$studio = $this->studio();
		$problem =
			$batch['kind'] === 'plan'
				? 'error_batch'
				: $studio->run($batch['batch_id'], !empty($in['seen']), $this->me(), 200, !empty($in['again']));

		if ($problem !== '') {
			$this->problem($problem);

			return;
		}

		$out = $studio->summary($batch['batch_id']);

		// What is left goes on being counted, so that the bar is true.
		$this->answer($out);
	}

	public function stop() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);

		if ($batch) {
			if ($batch['kind'] !== 'plan') {
				$this->studio()->stop($batch['batch_id']);
			}

			$this->answer($this->studio()->summary($batch['batch_id']));
		}
	}

	// Ends a set that was stopped or cut off. The rest is left out.
	public function finish() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);

		if (!$batch) {
			return;
		}

		$problem = $batch['kind'] === 'plan' ? 'error_batch' : $this->studio()->finish($batch['batch_id'], $this->me());

		if ($problem !== '') {
			$this->problem($problem);

			return;
		}

		$this->answer($this->studio()->summary($batch['batch_id']));
	}

	public function drop() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);

		if ($batch) {
			$this->studio()->discard($batch['batch_id']);
			$this->answer(['ok' => true]);
		}
	}

	// ---- history ----

	public function history() {
		$in = $this->input();

		if ($in !== false) {
			$this->answer(
				$this->studio()->history(
					$this->text($in, 'find', 100),
					$this->text($in, 'kind', 10),
					$this->int($in, 'page')
				)
			);
		}
	}

	public function undo() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$studio = $this->studio();
		$batch = $studio->get($this->int($in, 'batch'));
		$new = $batch
			? $studio->undo(
				(int) $batch['batch_id'],
				$this->int($in, 'product'),
				$this->int($in, 'item'),
				$studio->undoTitle($batch, $this->language->get('title_undo'), $this->language->get('title_again')),
				$this->me()
			)
			: 0;

		if (!$new) {
			$this->problem('error_nothing');

			return;
		}

		$this->answer(['batch' => $new]);
	}

	public function product() {
		$in = $this->input();

		if ($in === false) {
			return;
		}

		$id = $this->int($in, 'id');
		$studio = $this->studio();
		$log = $this->records();
		$names = $studio->titles([$id]);

		if (!isset($names[$id])) {
			$this->problem('e_gone');

			return;
		}

		$log->record([$id], 'outside', [0, ''], 0);
		$days = in_array($this->int($in, 'days'), [30, 90, 365], true) ? $this->int($in, 'days') : 90;
		$groups = $studio->names('group');
		$now = time();
		$this->answer([
			'id' => $id,
			'name' => $names[$id][0],
			'model' => $names[$id][1],
			'lowest' => $log->lowest($id, $now),
			'series' => $log->series($id, $now, $days),
			'group' => isset($groups[$studio->group()]) ? $groups[$studio->group()] : '',
			'changes' => $studio->of($id, $this->say()),
			'feed' => $log->feed($id, '', 0),
			'round' => $studio->when($studio->state('round', '0'))
		]);
	}

	public function feed() {
		$in = $this->input();

		if ($in !== false) {
			$studio = $this->studio();
			$this->answer([
				'rows' => $this->records()->feed(0, $this->text($in, 'source', 8), max(0, $this->int($in, 'before'))),
				'began' => $studio->when($studio->state('began', '0')),
				'round' => $studio->when($studio->state('round', '0'))
			]);
		}
	}

	// ---- plans ----

	public function plans() {
		if ($this->input() !== false) {
			$this->answer([
				'plans' => $this->records()->plans(),
				'zone' => date_default_timezone_get(),
				'now' => date('Y-m-d H:i'),
				'clock' => $this->studio()->when(time()),
				'cron' => $this->cron()
			]);
		}
	}

	private function cron() {
		return $this->user->hasPermission('modify', self::ROUTE)
			? $this->studio()->base() . 'index.php?route=' . self::ROUTE . '&key=' . $this->studio()->setting('cron')
			: '';
	}

	// Checked start and end, or null after an answer was given.
	private function span($in) {
		$start = Webguard_Products_Studio_Log::moment($this->text($in, 'start', 16));
		$end =
			$this->text($in, 'end', 16) === '' ? 0 : Webguard_Products_Studio_Log::moment($this->text($in, 'end', 16));

		if (!$start || ($this->text($in, 'end', 16) !== '' && !$end)) {
			$this->problem('e_moment');

			return null;
		}

		if ($end && ($end <= $start || $end <= time())) {
			$this->problem('e_order');

			return null;
		}

		return [$start, $end];
	}

	public function clashes() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);
		$span = $batch ? $this->span($in) : null;

		if ($span) {
			$this->answer(['rows' => $this->records()->clashes($batch['batch_id'], $span[0], $span[1])]);
		}
	}

	public function savePlan() {
		$in = $this->input(true);
		$batch = $in === false ? null : $this->mine($in);

		if (!$batch) {
			return;
		}

		$studio = $this->studio();
		$sum = $studio->summary($batch['batch_id']);

		if (
			$batch['state'] !== 'ready' ||
			$batch['kind'] === 'undo' ||
			!$sum['sum']['waits'] ||
			$sum['sum']['prices'] !== $sum['sum']['n']
		) {
			$this->problem('error_planprice');

			return;
		}

		if ($sum['sum']['warn'] && empty($in['seen'])) {
			$this->problem('error_seen');

			return;
		}

		$span = $this->span($in);

		if (!$span) {
			return;
		}

		// A second click, or a second tab, finds nothing any more.
		$this->db->query(
			'UPDATE ' .
				$studio->table('change') .
				" SET state = 'planned' WHERE batch_id = " .
				(int) $batch['batch_id'] .
				" AND state = 'ready'"
		);

		if ($this->db->countAffected() !== 1) {
			$this->problem('error_batch');

			return;
		}

		$name = $this->text($in, 'name', 60);
		$plan = $this->records()->plan(
			$batch['batch_id'],
			$name === '' ? Webguard_Products_Studio::text($batch['title']) : $name,
			$span[0],
			$span[1],
			$this->me()
		);
		$studio->drop($batch['batch_id']);
		$this->answer(['plan' => $plan]);
	}

	public function movePlan() {
		$in = $this->input(true);
		$span = $in === false ? null : $this->span($in);

		if (!$span) {
			return;
		}

		$plan = $this->records()->getPlan($this->int($in, 'plan'));

		if (!$plan || $plan['state'] !== 'waits' || $this->text($in, 'name', 60) === '') {
			$this->problem('error_plan');

			return;
		}

		$this->records()->movePlan($plan['plan_id'], $this->text($in, 'name', 60), $span[0], $span[1]);
		$this->answer(['ok' => true]);
	}

	public function endPlan() {
		$in = $this->input(true);

		if ($in !== false) {
			$this->records()->endPlan($this->int($in, 'plan'));
			$this->answer(['more' => $this->records()->work(200, 1)]);
		}
	}

	public function dropPlan() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		if (!$this->records()->dropPlan($this->int($in, 'plan'))) {
			$this->problem('error_plan');

			return;
		}

		$this->answer(['ok' => true]);
	}

	public function planItems() {
		$in = $this->input();

		if ($in !== false) {
			$this->answer(['rows' => $this->records()->planItems($this->int($in, 'plan'), $this->int($in, 'page'))]);
		}
	}

	// Looks after plans and the comparison while the page is open.
	public function tick() {
		if ($this->input() !== false) {
			$this->answer([
				'more' => $this->records()->work(100, 300),
				'round' => $this->studio()->when($this->studio()->state('round', '0'))
			]);
		}
	}

	// ---- files ----

	public function export() {
		$in = $this->input();

		if ($in === false) {
			return;
		}

		$studio = $this->studio();
		$lang = $this->language($in);
		$mark = $this->text($in, 'mark', 1) === ',' ? ',' : ';';
		$filter = $this->arr($in, 'filter');
		$need = [];
		$heads = ['ID'];
		$languages = $studio->names('language');
		$groups = $studio->names('group');

		foreach (array_slice($this->arr($in, 'columns'), 0, 60) as $column) {
			$one = $studio->column($column);

			if ($one && strpos($one[0], 'option_') !== 0) {
				$f = Webguard_Products_Studio::field($one[0]);
				$need[$column] = $one;
				$of =
					$f['t'] === 'd' && count($languages) > 1
						? $languages[$one[1]]
						: ($f['t'] === 's' && count($groups) > 1
							? $groups[$one[1]]
							: '');
				$name = $this->language->get('field_' . $one[0]);

				foreach (
					$f['t'] === 's'
						? [
							$name,
							$this->language->get('field_special_start'),
							$this->language->get('field_special_end')
						]
						: [$name]
					as $head
				) {
					$heads[] = $head . ($of === '' ? '' : ' (' . $of . ')');
				}
			}
		}

		$after = max(0, $this->int($in, 'after'));
		$ids = [];

		foreach (
			$this->db->query(
				'SELECT p.product_id' .
					$studio->where($filter, $lang) .
					' AND p.product_id > ' .
					$after .
					' ORDER BY p.product_id LIMIT 500'
			)->rows
			as $row
		) {
			$ids[] = (int) $row['product_id'];
		}

		$values = $studio->read($ids, array_values($need));
		$out = $after ? '' : "\xEF\xBB\xBF" . Webguard_Products_Studio_Batch::line($heads, $mark);

		foreach ($ids as $id) {
			$line = [(string) $id];

			foreach ($need as $column => $one) {
				$raw = isset($values[$id][$column]) ? $values[$id][$column] : '';
				$f = Webguard_Products_Studio::field($one[0]);

				if ($f['t'] === 's') {
					$line = array_merge(
						$line,
						array_pad(explode('|', Webguard_Products_Studio::show('special', $raw)), 3, '')
					);
				} else {
					$line[] = $studio->plain($one[0], $raw);
				}
			}

			$out .= Webguard_Products_Studio_Batch::line($line, $mark);
		}

		$this->answer(['text' => $out, 'after' => count($ids) < 500 ? 0 : end($ids), 'n' => count($ids)]);
	}

	// A set of changes as a file.
	public function batchFile() {
		$in = $this->input();
		$batch = $in === false ? null : $this->mine($in);

		if (!$batch) {
			return;
		}

		$page = max(0, $this->int($in, 'page'));
		$list = $this->studio()->items($batch['batch_id'], '', $page, $this->say());
		$states = [
			0 => 'js_s_waits',
			1 => 'js_s_saved',
			2 => 'js_s_kept',
			3 => 'js_s_undone',
			4 => 'js_s_waits',
			5 => 'js_s_problem',
			7 => 'js_s_out'
		];
		$out = $page
			? ''
			: "\xEF\xBB\xBF" .
				Webguard_Products_Studio_Batch::line(
					[
						'ID',
						$this->language->get('field_name'),
						$this->language->get('field_model'),
						$this->language->get('js_field'),
						$this->language->get('js_before'),
						$this->language->get('js_after'),
						$this->language->get('js_state')
					],
					';'
				);

		foreach ($list['page'] === $page ? $list['rows'] : [] as $row) {
			$out .= Webguard_Products_Studio_Batch::line(
				[
					$row['id'],
					$row['name'],
					$row['model'],
					$this->language->get('field_' . $row['field']) .
					($row['lang'] === '' ? '' : ' (' . $row['lang'] . ')'),
					$row['old'],
					$row['new'],
					$this->language->get($states[$row['state']]) .
					($row['note'] === 'e_there'
						? '. ' . $this->language->get('js_could') . ' ' . $this->language->get('e_there')
						: ($row['note'] === ''
							? ''
							: '. ' . $this->language->get($row['note'])))
				],
				';'
			);
		}

		$this->answer(['text' => $out, 'more' => ($page + 1) * 100 < $list['count']]);
	}

	// ---- settings ----

	public function settings() {
		if ($this->input(false, true) === false) {
			return;
		}

		$studio = $this->studio();
		$size = [];

		foreach (['change', 'item', 'log', 'plan'] as $name) {
			$row = $this->db->query('SELECT COUNT(*) AS n FROM ' . $studio->table($name))->row;
			$size[$name] = (int) $row['n'];
		}

		$row = $this->db->query(
			"SELECT SUM(data_length + index_length) AS b FROM information_schema.tables WHERE table_schema = '" .
				$this->db->escape(DB_DATABASE) .
				"' AND table_name LIKE '" .
				$this->db->escape(addcslashes(DB_PREFIX, '%_\\')) .
				"webguard\\_products\\_%'"
		)->row;
		$this->answer([
			'days' => (int) $studio->setting('days', '365'),
			'floor' => $studio->setting('floor'),
			'fall' => (int) $studio->setting('fall', '50'),
			'tell' => $studio->setting('tell') === '1',
			'cron' => $this->cron(),
			'size' => $size,
			'bytes' => (int) $row['b'],
		]);
	}

	public function saveSettings() {
		$in = $this->input(false, true);

		if ($in === false) {
			return;
		}

		$floor = $this->text($in, 'floor', 20);

		if ($floor !== '') {
			$floor = Webguard_Products_Studio_Money::read($floor, 4);

			if (!is_string($floor) || $floor[0] === '-') {
				$this->problem($floor === false ? 'e_unclear' : 'e_number');

				return;
			}
		}

		$days = $this->int($in, 'days');
		$studio = $this->studio();
		$studio->keep('floor', $floor);
		$studio->keep('days', in_array($days, [90, 180, 365, 730], true) ? $days : 365);
		$studio->keep('fall', max(1, min(99, $this->int($in, 'fall'))));
		$studio->keep('tell', !empty($in['tell']) ? '1' : '0');
		$this->answer(['ok' => true]);
	}

	// History and log only. Plans and the products stay.
	public function wipe() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$this->problem('error_permission');

			return;
		}

		if ($this->text($in, 'word', 10) !== 'DELETE') {
			$this->problem('error_word');

			return;
		}

		$s = $this->studio();

		if (
			$this->db->query(
				'SELECT plan_id FROM ' . $s->table('plan') . " WHERE state IN ('starts', 'on', 'ends') LIMIT 1"
			)->row ||
			$this->db->query('SELECT batch_id FROM ' . $s->table('change') . " WHERE state = 'running' LIMIT 1")->row
		) {
			$this->problem('error_wipe');

			return;
		}

		foreach (['change', 'item', 'log', 'now', 'plan', 'planned'] as $name) {
			$this->db->query('DELETE FROM ' . $s->table($name));
		}

		$s->setState('began', time());
		$s->setState('place', 0);
		$s->setState('round', 0);
		$this->answer(['ok' => true]);
	}

	// ---- what the product form does ----

	private function form($id, $source) {
		if (Webguard_Products_Studio_Log::$quiet) {
			return;
		}

		Webguard_Products_Studio::quietly(function () use ($id, $source) {
			$this->records()->record([(int) $id], $source, $this->me(), 0);
		});
	}

	public function formBefore(&$route = '', &$args = []) {
		$this->form(isset($args[0]) ? $args[0] : 0, 'outside');
	}

	public function formAfter(&$route = '', &$args = [], &$output = null) {
		$this->form(isset($args[0]) ? $args[0] : 0, 'form');
	}

	public function formAdded(&$route = '', &$args = [], &$output = null) {
		$this->form(is_scalar($output) ? $output : 0, 'form');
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

		$s = $this->studio();
		$end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
		$tables = [
			'change' =>
				'batch_id INT NOT NULL AUTO_INCREMENT, kind VARCHAR(8) NOT NULL, title VARCHAR(200) NOT NULL, user_id INT NOT NULL, username VARCHAR(64) NOT NULL, made INT NOT NULL, state VARCHAR(8) NOT NULL, spec MEDIUMTEXT NOT NULL, place INT NOT NULL, total INT NOT NULL, same INT NOT NULL, ref INT NOT NULL, PRIMARY KEY (batch_id), KEY state (state, made)',
			'item' =>
				'item_id INT NOT NULL AUTO_INCREMENT, batch_id INT NOT NULL, product_id INT NOT NULL, field VARCHAR(20) NOT NULL, lang INT NOT NULL, old_text MEDIUMBLOB NOT NULL, new_text MEDIUMBLOB NOT NULL, now_text MEDIUMBLOB NOT NULL, flags INT NOT NULL, note VARCHAR(12) NOT NULL, state TINYINT NOT NULL, user_id INT NOT NULL, made INT NOT NULL, ref INT NOT NULL, delta INT NOT NULL, PRIMARY KEY (item_id), UNIQUE KEY one (batch_id, product_id, field, lang), KEY state (batch_id, state, item_id), KEY product (product_id, made)',
			'log' =>
				'log_id INT NOT NULL AUTO_INCREMENT, product_id INT NOT NULL, at INT NOT NULL, price DECIMAL(15,4) NOT NULL, offers TEXT NOT NULL, quantity INT NOT NULL, source VARCHAR(8) NOT NULL, user_id INT NOT NULL, username VARCHAR(64) NOT NULL, batch_id INT NOT NULL, prev INT NOT NULL DEFAULT 0, PRIMARY KEY (log_id), KEY product (product_id, at), KEY source (source, log_id)',
			'now' =>
				'product_id INT NOT NULL, price DECIMAL(15,4) NOT NULL, offers TEXT NOT NULL, quantity INT NOT NULL, looked INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id)',
			'plan' =>
				'plan_id INT NOT NULL AUTO_INCREMENT, name VARCHAR(200) NOT NULL, start_at INT NOT NULL, end_at INT NOT NULL, state VARCHAR(8) NOT NULL, user_id INT NOT NULL, username VARCHAR(64) NOT NULL, made INT NOT NULL, start_batch INT NOT NULL, end_batch INT NOT NULL, note VARCHAR(12) NOT NULL, PRIMARY KEY (plan_id), KEY state (state, start_at)',
			'planned' =>
				'plan_id INT NOT NULL, product_id INT NOT NULL, old_price DECIMAL(15,4) NOT NULL, new_price DECIMAL(15,4) NOT NULL, PRIMARY KEY (plan_id, product_id), KEY product (product_id)',
			'view' =>
				'view_id INT NOT NULL AUTO_INCREMENT, user_id INT NOT NULL, name VARCHAR(60) NOT NULL, definition MEDIUMTEXT NOT NULL, PRIMARY KEY (view_id), UNIQUE KEY one (user_id, name)',
			'state' => 'name VARCHAR(16) NOT NULL, value TEXT NOT NULL, PRIMARY KEY (name)'
		];

		foreach ($tables as $name => $columns) {
			$this->db->query('CREATE TABLE IF NOT EXISTS ' . $s->table($name) . ' (' . $columns . ')' . $end);
		}

		// The log has a gap when the module was away.
		$s->setState('began', time());
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting(self::CODE);

		foreach ($settings as $key => $value) {
			$this->config->set($key, $value);
		}

		$s->upgrade();

		// What was set before the module was uninstalled comes back.
		foreach (
			[
				'days' => '365',
				'fall' => '50',
				'floor' => '',
				'tell' => '0',
				'cron' => bin2hex(random_bytes(16))
			]
			as $key => $first
		) {
			if (!isset($settings[self::CODE . '_' . $key])) {
				$kept = $s->state('kept_' . $key, null);
				$settings[self::CODE . '_' . $key] = $kept === null || $kept === '' ? $first : $kept;
			}

			$s->setState('kept_' . $key, (string) $settings[self::CODE . '_' . $key]);
		}
		$settings[self::CODE . '_status'] = '1';
		$settings[self::CODE . '_next'] = '1';
		$this->model_setting_setting->editSetting(self::CODE, $settings);
		$this->load->model('setting/event');

		foreach ($this->events as $name => $event) {
			$this->model_setting_event->deleteEventByCode('webguard_products_studio_' . $name);
			$this->model_setting_event->addEvent(
				'webguard_products_studio_' . $name,
				$event[0],
				self::ROUTE . '/' . $event[1]
			);
		}
	}

	// Key, settings, history, price log, plans and views stay. The page says so.
	public function uninstall() {
		if (!$this->fromList('uninstall')) {
			return;
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting(self::CODE);
		$this->load->model('setting/event');

		foreach ($this->events as $name => $event) {
			$this->model_setting_event->deleteEventByCode('webguard_products_studio_' . $name);
		}
	}

	public function menu(&$route = '', &$data = [], &$code = '') {
		if (
			!isset($data['menus']) ||
			!is_array($data['menus']) ||
			empty($this->session->data['user_token']) ||
			!$this->user->hasPermission('access', self::ROUTE)
		) {
			return;
		}

		// Put over an older version: brought up to date with the next page.
		try {
			Webguard_Products_Studio::quietly(function () {
				$this->studio()->upgrade();
			});
		} catch (\Throwable $problem) {
			// The menu stands without it.
		}

		$entry = [
			'name' => 'Products',
			'href' => $this->url->link(self::ROUTE, $this->token(), true),
			'children' => []
		];

		foreach ($data['menus'] as $i => $menu) {
			if (isset($menu['id']) && $menu['id'] === 'menu-webguard') {
				foreach ($menu['children'] as $child) {
					if ($child['href'] === $entry['href']) {
						return;
					}
				}

				$data['menus'][$i]['children'][] = $entry;

				return;
			}
		}

		$data['menus'][] = [
			'id' => 'menu-webguard',
			'icon' => 'fa-shield',
			'name' => 'WebGuard',
			'href' => '',
			'children' => [$entry]
		];
	}

	// What the Help window takes along. Nothing about customers or orders.
	// A file with the store's setup and this tool's settings, for who helps. Nothing is sent.
	public function supportPack() {
		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');

			return;
		}

		Webguard_Products_Studio_Tools::pack($this->registry, self::ROUTE, $this->helpFacts(), 'webguard_products_');
	}

	private function helpFacts() {
		return [
			'product' => 'products',
			'name' => 'WebGuard Products',
			'version' => self::VERSION,
			'opencart' => defined('VERSION') ? VERSION : '',
			'php' => PHP_VERSION,
			'site' => defined('HTTP_CATALOG') ? HTTP_CATALOG : '',
		];
	}
}
