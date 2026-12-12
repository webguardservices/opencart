<?php
/**
 * SEO Studio: its admin page.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardSeoStudio extends Controller {
	const VERSION = '1.1.0';
	const ROUTE = 'extension/module/webguard_seo_studio';
	const CODE = 'module_webguard_seo_studio';
	const EVENT = 'webguard_seo_studio_';

	// Reading or changing a page here needs the same right as OpenCart's own form for it.
	private $needs = [
		'product' => 'catalog/product',
		'category' => 'catalog/category',
		'information' => 'catalog/information',
		'manufacturer' => 'catalog/manufacturer',
		'other' => 'design/seo_url',
		'store' => 'setting/setting'
	];

	private function seo() {
		return new Webguard_Seo_Studio($this->registry);
	}

	private function token() {
		return 'user_token=' . $this->session->data['user_token'];
	}

	private function address($route, $more = '') {
		return str_replace('&amp;', '&', $this->url->link($route, $this->token() . $more, true));
	}

	// The kinds of page a person may read.
	private function see() {
		$out = ['home'];

		foreach ($this->needs as $type => $route) {
			if ($this->user->hasPermission('access', $route)) {
				$out[] = $type;
			}
		}

		return $out;
	}

	private function mayChange($type) {
		return isset($this->needs[$type]) &&
			$this->user->hasPermission('modify', self::ROUTE) &&
			$this->user->hasPermission('modify', $this->needs[$type]);
	}

	public function index() {
		$data = $this->load->language(self::ROUTE);
		$seo = $this->seo();
		$urls = [];
		$edit = [];
		$checks = [];
		$may = [];

		foreach (
			[
				'overview',
				'step',
				'items',
				'thumbs',
				'csv',
				'recheck',
				'hide',
				'runs',
				'wipe',
				'support',
				'reading',
				'sheet',
				'save',
				'body',
				'bodySave',
				'propose',
				'fillIn',
				'changes',
				'undo',
				'addresses',
				'redirects',
				'redirectAdd',
				'redirectRemove',
				'moved',
				'forget',
				'queue',
				'visitBegin',
				'visited',
				'visits',
				'tags',
				'tagSwitch',
				'languageProof',
				'sitemap',
				'sitemapSwitch',
			]
			as $action
		) {
			$urls[$action] = $this->address(self::ROUTE . '/' . $action);
		}
		$urls['supportPack'] = $this->address(self::ROUTE . '/supportPack');

		foreach (
			[
				'product' => 'catalog/product',
				'category' => 'catalog/category',
				'information' => 'catalog/information',
				'manufacturer' => 'catalog/manufacturer'
			]
			as $type => $route
		) {
			if ($this->user->hasPermission('access', $route)) {
				$edit[$type] = $this->address($route . '/edit');
			}
		}

		foreach ($this->needs as $type => $route) {
			$may[$type] = $this->mayChange($type);
		}

		foreach (Webguard_Seo_Studio::all() as $code => $check) {
			$checks[$code] = [
				'area' => $check[0],
				'level' => $check[1],
				'how' => $check[2],
				'bit' => $check[3],
				'noun' => Webguard_Seo_Studio::noun($code)
			];
		}

		$stores = [0 => ''];
		$languages = [];
		$main = 0;
		$ready = false;

		try {
			$this->calm(function () use ($seo, &$stores, &$languages, &$main, &$ready) {
				$stores = $seo->stores();
				$languages = $seo->languages();
				$main = $seo->main();
				$this->ready();
				$ready = true;
			});
		} catch (\Throwable $problem) {
			$ready = false;
		}

		$data['setup'] = json_encode(
			[
				'urls' => $urls,
				'help' => $this->helpFacts(),
				'now' => date('Y-m-d H:i:s'),
				'tools' => Webguard_Seo_Studio_Tools::of($this->registry),
				'text' => $data,
				'ready' => $ready,
				'canChange' => $this->user->hasPermission('modify', self::ROUTE),
				'may' => $may,
				'see' => $this->see(),
				'maySwitch' => $this->mayChange('store'),
				'symbol' => ['', ''],
				'checks' => $checks,
				'types' => Webguard_Seo_Studio::types(),
				'languages' => $languages,
				'stores' => $stores,
				'main' => $main,
				'base' => $seo->base(),
				'name' => Webguard_Seo_Studio::text($this->config->get('config_name')),
				'friendly' => (bool) $this->config->get('config_seo_url'),
				'settings' => $this->user->hasPermission('access', 'setting/setting')
					? $this->address('setting/setting')
					: '',
				'watch' => $this->user->hasPermission('access', 'extension/module/webguard_watch_studio')
					? $this->address('extension/module/webguard_watch_studio')
					: '',
				'edit' => $edit,
				'wide' => [
					'title' => Webguard_Seo_Studio_Width::TITLE,
					'description' => Webguard_Seo_Studio_Width::DESCRIPTION
				],
				'reading' => (bool) $seo->setting('reading')
			],
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
		);
		$this->document->setTitle($data['text_name']);
		$this->document->addStyle('view/stylesheet/webguard_seo_studio.css');
		$this->document->addScript('view/javascript/webguard_seo_studio_kit.js');
		$this->document->addScript('view/javascript/webguard_seo_studio.js');
		$this->document->addScript('view/javascript/webguard_seo_studio_sheet.js');
		$this->document->addScript('view/javascript/webguard_seo_studio_pages.js');
		// Where an older tool went is said only where one is installed.
		$data['older'] = (bool) $this->db->query(
			'SELECT extension_id FROM `' .
				DB_PREFIX .
				"extension` WHERE `type` = 'module' AND `code` IN ('webguard_seo_gaps') LIMIT 1"
		)->num_rows;
		$data['version'] = self::VERSION;
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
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

		if (!isset($this->request->server['REQUEST_METHOD']) || $this->request->server['REQUEST_METHOD'] !== 'POST') {
			return $this->problem('error_request');
		}

		if (!$this->user->hasPermission($change ? 'modify' : 'access', self::ROUTE)) {
			return $this->problem('error_permission');
		}

		$in = json_decode((string) file_get_contents('php://input', false, null, 0, 524288), true);

		return is_array($in) ? $in : $this->problem('error_request');
	}

	// Something that writes into the store: not while it only reads.
	private function writing() {
		$in = $this->input(true);

		if ($in === false) {
			return false;
		}

		if ($this->seo()->setting('reading')) {
			return $this->problem('error_reading');
		}

		return $in;
	}

	private function text($in, $key, $limit = 300) {
		return isset($in[$key]) && is_scalar($in[$key]) && !is_bool($in[$key])
			? mb_substr(trim(Webguard_Seo_Studio::utf8((string) $in[$key])), 0, $limit, 'UTF-8')
			: '';
	}

	private function number($in, $key, $max = 1000000000) {
		return isset($in[$key]) && is_numeric($in[$key]) ? max(0, min($max, (int) $in[$key])) : 0;
	}

	private function batch($in) {
		$batch = $this->text($in, 'batch', 16);

		return preg_match('/^[0-9a-f]{16}$/D', $batch) ? $batch : bin2hex(random_bytes(8));
	}

	// Tables of an older version are brought along at the first use after an update.
	private function ready() {
		$seo = $this->seo();

		try {
			$version = $seo->state('version');
		} catch (\Throwable $problem) {
			$version = '';
		}

		if ($version !== self::VERSION) {
			$seo->setup();
			$this->menuEvent();
		}
	}

	// Answers with what $do returns. A store whose tables are broken gets a sentence instead of an error page.
	private function reply($do) {
		try {
			$out = $this->calm(function () use ($do) {
				$this->ready();

				return $do($this->seo());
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
			$this->reply(function ($seo) {
				return $seo->overview($this->see()) + [
					'others' => $seo->others(),
					'reading' => (bool) $seo->setting('reading')
				];
			});
		}
	}

	// Looks through the store in portions. Two people pressing at once: the one who began last goes on, the other is told.
	public function step() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($seo) use ($in) {
				$type = $this->text($in, 'type', 12);

				if ($type === '') {
					return $seo->begin();
				}

				$out = $seo->step($this->text($in, 'run', 32), $type, $this->number($in, 'after', 2000000000));

				if (isset($out['stale'])) {
					$this->problem('error_run');

					return null;
				}

				return $out;
			});
		}
	}

	private function code($in) {
		$code = $this->text($in, 'code', 12);
		$all = Webguard_Seo_Studio::all();

		return isset($all[$code]) ? $code : '';
	}

	public function items() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($seo) use ($in) {
				return $seo->items(
					$this->code($in),
					$this->text($in, 'what', 8),
					!empty($in['off']),
					$this->text($in, 'find', 100),
					$this->number($in, 'page', 100000),
					min(500, max(1, $this->number($in, 'limit') ?: 50)),
					$this->see()
				);
			});
		}
	}

	// Small pictures of products, for the lists.
	public function thumbs() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		if (!$this->user->hasPermission('access', 'catalog/product')) {
			$this->answer(['thumbs' => (object) []]);

			return;
		}

		$ids = [];

		foreach (isset($in['ids']) && is_array($in['ids']) ? array_slice($in['ids'], 0, 60) : [] as $id) {
			if (is_numeric($id) && (int) $id > 0) {
				$ids[(int) $id] = (int) $id;
			}
		}

		$this->reply(function ($seo) use ($ids) {
			return ['thumbs' => (object) ($ids ? $seo->thumbs($ids) : [])];
		});
	}

	// One list, or all findings, as a file Excel reads. No cell can run as a formula.
	public function csv() {
		$this->load->language(self::ROUTE);
		$code =
			isset($this->request->get['code']) && is_string($this->request->get['code'])
				? $this->request->get['code']
				: '';
		$all = Webguard_Seo_Studio::all();

		if (!$this->user->hasPermission('access', self::ROUTE) || ($code !== '' && !isset($all[$code]))) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($seo) use ($code, $all) {
			$lines = [['Finding', 'Kind', 'ID', 'Name', 'Store', 'Language', 'Details', 'Read']];
			$looked = $seo->state('looked');
			$stores = $seo->stores();
			$languages = $seo->languages();
			$n = 0;

			foreach (
				$code !== ''
					? [$code]
					: array_keys(
						array_filter($all, function ($check) {
							return $check[1] > 0;
						})
					)
				as $one
			) {
				$title = explode('|', $this->language->get('js_c_' . $one));
				$title[0] .= $all[$one][1] === 4 ? '. ' . $this->language->get('js_could') : '';

				for ($page = 0; $n < 50000; $page++) {
					$rows = $seo->items($one, 'now', false, '', $page, 500, $this->see());

					foreach ($rows['rows'] as $row) {
						$lines[] = [
							$title[0],
							$this->language->get('js_type_' . $row['type']),
							(int) $row['id'] ?: '',
							$row['name'] !== '' ? $row['name'] : $row['ref'],
							$all[$one][2] === 'item' && isset($stores[(int) $row['store']])
								? $stores[(int) $row['store']]
								: '',
							isset($languages[(int) $row['lang']]) ? $languages[(int) $row['lang']]['name'] : '',
							$row['note'],
							$all[$one][2] === 'live' ? $row['since'] : $looked
						];
						$n++;
					}

					if (count($rows['rows']) < 500) {
						break;
					}
				}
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
				'Content-Disposition: attachment; filename="seo-' .
					($code !== '' ? str_replace('_', '-', $code) . '-' : '') .
					date('Y-m-d') .
					'.csv"'
			);
			$this->response->addHeader('Cache-Control: no-store');
			$this->response->addHeader('X-Content-Type-Options: nosniff');
			$this->response->setOutput($out);

			return null;
		});
	}

	// One thing again.
	public function recheck() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		$code = $this->code($in);
		$type = $this->text($in, 'type', 12);
		$all = Webguard_Seo_Studio::all();

		if ($code === '' || $all[$code][2] === 'live') {
			$this->problem('error_request');

			return;
		}

		if (!in_array($type, $this->see(), true)) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($seo) use ($in, $code, $type) {
			return [
				'state' => $seo->recheck(
					$code,
					$type,
					$this->number($in, 'id'),
					$this->number($in, 'lang'),
					$this->text($in, 'mark', 40)
				)
			];
		});
	}

	// Sets a thing or a whole check aside, with a reason and an end, and brings it back.
	public function hide() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$code = $this->code($in);
		$mark = $this->text($in, 'mark', 40);
		$all = Webguard_Seo_Studio::all();
		$page = preg_match('/^([a-z]+):(\d+):(\d+)$/D', $mark, $m) ? [$m[1], (int) $m[2], (int) $m[3]] : ['', 0, 0];

		if (
			$code === '' ||
			($mark !== '' &&
				($all[$code][2] === 'flag'
					? !in_array($page[0], Webguard_Seo_Studio::types(), true)
					: !preg_match('/^[0-9a-f]{32}$/D', $mark)))
		) {
			$this->problem('error_request');

			return;
		}

		$until = in_array($this->text($in, 'until', 10), ['30', '90'], true)
			? "'" . date('Y-m-d', time() + 86400 * (int) $this->text($in, 'until', 10)) . "'"
			: 'NULL';

		$this->reply(function ($seo) use ($in, $code, $mark, $page, $until) {
			if (!empty($in['show'])) {
				$this->db->query(
					'DELETE FROM ' .
						$seo->table('hide') .
						" WHERE code = '" .
						$code .
						"' AND mark = '" .
						$this->db->escape($mark) .
						"'"
				);
			} elseif ((int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $seo->table('hide'))->row['n'] < 20000) {
				$this->db->query(
					'REPLACE INTO ' .
						$seo->table('hide') .
						" SET code = '" .
						$code .
						"', mark = '" .
						$this->db->escape($mark) .
						"', type = '" .
						$this->db->escape($page[0]) .
						"', id = " .
						$page[1] .
						', lang = ' .
						$page[2] .
						", reason = '" .
						$this->db->escape($this->text($in, 'reason', 200)) .
						"', until = " .
						$until .
						', user_id = ' .
						(int) $this->user->getId() .
						", made = '" .
						date('Y-m-d H:i:s') .
						"'"
				);
			}

			return ['ok' => true];
		});
	}

	public function runs() {
		if ($this->input(false) !== false) {
			$this->reply(function ($seo) {
				return [
					'rows' => $this->db->query(
						'SELECT finished, pages, found, fresh, gone FROM ' .
							$seo->table('run') .
							' ORDER BY run_id DESC LIMIT 10'
					)->rows
				];
			});
		}
	}

	public function support() {
		if ($this->input(false) === false) {
			return;
		}

		$this->reply(function ($seo) {
			$o = $seo->overview($this->see());
			$on = [];

			foreach (Webguard_Seo_Studio_Tags::groups() as $group) {
				if ((int) $seo->setting('tag_' . $group)) {
					$on[] = $group;
				}
			}

			$lines = [
				'WebGuard SEO ' . self::VERSION,
				'OpenCart ' . VERSION . ', PHP ' . PHP_VERSION,
				'Last look ' .
				$o['looked'] .
				', pages ' .
				$o['pages'] .
				', opened ' .
				$o['live']['n'] .
				', not opened ' .
				$o['live']['failed'],
				'Stores ' .
				count($seo->stores()) .
				', languages ' .
				count($seo->languages()) .
				', friendly addresses ' .
				((int) $this->config->get('config_seo_url') ? 'on' : 'off'),
				'Written into pages: ' .
				($on ? implode(', ', $on) : 'nothing') .
				'. Sitemap ' .
				((int) $seo->setting('sitemap') ? 'on' : 'off') .
				'. Read only ' .
				($seo->setting('reading') ? 'on' : 'off'),
				'Could be other SEO extensions, by name: ' . (implode(', ', $seo->others()) ?: 'none')
			];

			foreach ($o['findings'] as $f) {
				$lines[] = $f['code'] . ' ' . $f['n'];
			}

			return ['text' => implode("\n", $lines), 'size' => $seo->size()];
		});
	}

	public function reading() {
		$in = $this->input(true);

		if ($in !== false) {
			$this->store(['reading' => !empty($in['on']) ? '1' : '0']);
			$this->answer(['reading' => !empty($in['on'])]);
		}
	}

	// ---- titles and texts ----

	private function seen($in) {
		$types =
			isset($in['types']) && is_array($in['types']) ? array_values(array_filter($in['types'], 'is_string')) : [];
		$types = array_intersect(Webguard_Seo_Studio::types(), $this->see(), $types ?: Webguard_Seo_Studio::types());

		return array_values($types);
	}

	public function sheet() {
		$in = $this->input(false);

		if ($in !== false) {
			$types = $this->seen($in);

			if (!$types) {
				$this->problem('error_permission');

				return;
			}

			$this->reply(function ($seo) use ($in, $types) {
				return $seo->texts()->sheet([
					'types' => $types,
					'lang' => $this->number($in, 'lang'),
					'store' => $this->number($in, 'store'),
					'state' => $this->text($in, 'state', 12),
					'find' => $this->text($in, 'find', 100),
					'page' => $this->number($in, 'page', 100000),
					'sort' => $this->text($in, 'sort', 8),
					'off' => !empty($in['off'])
				]);
			});
		}
	}

	// Writes the cells a person saw and left ticked. Each says what stood there when the person looked.
	public function save() {
		$in = $this->writing();

		if ($in === false) {
			return;
		}

		$rows = isset($in['rows']) && is_array($in['rows']) ? array_slice($in['rows'], 0, 100) : [];
		$this->reply(function ($seo) use ($in, $rows) {
			return $this->write($seo, $rows, $this->batch($in), !isset($in['redirect']) || !empty($in['redirect']), '');
		});
	}

	private function write($seo, $rows, $batch, $redirect, $how) {
		$out = ['batch' => $batch, 'rows' => [], 'changed' => 0, 'skipped' => 0, 'failed' => 0, 'redirects' => 0];
		$refs = [];

		foreach ($rows as $i => $row) {
			$type = is_array($row) ? $this->text($row, 'type', 12) : '';
			$field = is_array($row) ? $this->text($row, 'field', 20) : '';

			if (!is_array($row) || !$this->mayChange($type) || in_array($type, ['other', 'store'], true)) {
				$done = ['denied', ''];
			} else {
				$id = $this->number($row, 'id');
				$lang = $this->number($row, 'lang');
				$store = $this->number($row, 'store');
				$was = isset($row['was']) && is_string($row['was']) ? $row['was'] : null;
				$now =
					isset($row['now']) && is_scalar($row['now'])
						? trim(mb_substr(Webguard_Seo_Studio::utf8((string) $row['now']), 0, 1000, 'UTF-8'))
						: '';
				$mine = $how !== '' && empty($row['edited']) ? $how : '';

				if ($field === 'address') {
					$done = $seo->addresses()->change($type, $id, $lang, $store, $was, $now, $batch, $mine, $redirect);
					$refs[] = Webguard_Seo_Studio_Addresses::ref($type, $id);

					if ($done[0] === 'changed') {
						$out['redirects'] += $done[1] === 'added' ? 1 : 0;
						$seo->againKeyword($type, $id, $lang);
					}
				} else {
					$done = $seo->texts()->change($type, $id, $lang, $field, $was, $now, $batch, $mine);
				}
			}

			$out[$done[0] === 'changed' ? 'changed' : ($done[0] === 'same' ? 'skipped' : 'failed')]++;
			$out['rows'][] = ['r' => $done[0], 'more' => $done[1]];
		}

		$seo->againAddress($refs);

		return $out;
	}

	public function body() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		$type = $this->text($in, 'type', 12);

		if (!in_array($type, array_intersect(['product', 'category', 'information'], $this->see()), true)) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($seo) use ($in, $type) {
			$out = $seo->texts()->body($type, $this->number($in, 'id'), $this->number($in, 'lang'));

			if ($out === null) {
				$this->problem('error_gone');
			}

			return $out;
		});
	}

	public function bodySave() {
		$in = $this->writing();

		if ($in === false) {
			return;
		}

		$type = $this->text($in, 'type', 12);

		if (!in_array($type, ['product', 'category', 'information'], true) || !$this->mayChange($type)) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($seo) use ($in, $type) {
			$batch = $this->batch([]);
			$done = $seo
				->texts()
				->bodySave(
					$type,
					$this->number($in, 'id'),
					$this->number($in, 'lang'),
					$this->text($in, 'mark', 32),
					isset($in['changes']) && is_array($in['changes']) ? array_slice($in['changes'], 0, 200, true) : [],
					$batch
				);

			if (in_array($done, ['missing', 'stale', 'letters'], true)) {
				$this->problem(
					$done === 'stale' ? 'error_stale' : ($done === 'letters' ? 'error_letters' : 'error_gone')
				);

				return null;
			}

			return ['changed' => $done === 'changed', 'batch' => $batch];
		});
	}

	// Texts or addresses for many pages. Without "take" nothing is written. With it, each portion is made anew and written.
	public function propose() {
		$in = $this->input(false);

		if ($in === false) {
			return;
		}

		$take = !empty($in['take']);
		$field = $this->text($in, 'field', 20);

		if (!in_array($field, ['meta_title', 'meta_description', 'address'], true)) {
			$this->problem('error_request');

			return;
		}

		if ($take && ($in = $this->writing()) === false) {
			return;
		}

		$types = $this->seen($in);

		if ($take) {
			$types = array_values(array_filter($types, [$this, 'mayChange']));
		}

		if (!$types) {
			$this->problem('error_permission');

			return;
		}

		$pattern = $this->text($in, 'pattern', 300);

		if (
			$field !== 'address' &&
			($pattern === '' ||
				!preg_match('/\{(' . implode('|', Webguard_Seo_Studio_Texts::tokens()) . ')\}/', $pattern))
		) {
			$this->problem('error_pattern');

			return;
		}

		$this->reply(function ($seo) use ($in, $take, $field, $types, $pattern) {
			$make = function ($after) use ($seo, $in, $field, $types, $pattern) {
				return $field === 'address'
					? $seo
						->addresses()
						->propose(
							$after,
							50,
							$types,
							isset($in['store']) && is_numeric($in['store']) ? (int) $in['store'] : -1,
							$this->number($in, 'lang'),
							!empty($in['keep'])
						)
					: $seo->texts()->make(
						[
							'field' => $field,
							'pattern' => $pattern,
							'types' => $types,
							'lang' => $this->number($in, 'lang'),
							'again' => !empty($in['again'])
						],
						$after,
						50
					);
			};
			$out = $make($this->text($in, 'after', 40));

			// Pages there is nothing to make a text from are passed over, so that a preview shows as much as there is.
			for (
				$start = microtime(true);
				!$take && !$out['done'] && count($out['rows']) < 50 && microtime(true) - $start < 1.5;

			) {
				$next = $make($out['after']);
				$out = ['rows' => array_merge($out['rows'], $next['rows'])] + $next;
			}

			if (!$take) {
				return $out;
			}

			$rows = [];

			foreach ($out['rows'] as $row) {
				$rows[] = ['field' => $field, 'was' => $row['old'], 'now' => $row['text']] + $row;
			}

			$done = $this->write($seo, $rows, $this->batch($in), false, 'pattern');
			unset($done['rows']);

			return $done + ['after' => $out['after'], 'done' => $out['done'], 'count' => $out['count']];
		});
	}

	// Takes over the proposals the person saw and left ticked.
	public function fillIn() {
		$in = $this->writing();

		if ($in === false) {
			return;
		}

		$field = $this->text($in, 'field', 20);

		if (!in_array($field, ['meta_title', 'meta_description', 'address'], true)) {
			$this->problem('error_request');

			return;
		}

		$this->reply(function ($seo) use ($in, $field) {
			$rows = [];

			foreach (isset($in['rows']) && is_array($in['rows']) ? array_slice($in['rows'], 0, 100) : [] as $row) {
				if (is_array($row) && $this->text($row, 'text') !== '') {
					$rows[] =
						[
							'field' => $field,
							'was' => isset($row['old']) && is_string($row['old']) ? $row['old'] : '',
							'now' => $this->text($row, 'text')
						] + $row;
				}
			}

			return $this->write($seo, $rows, $this->batch($in), true, 'pattern');
		});
	}

	public function changes() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($seo) use ($in) {
				return $seo->texts()->changes($this->number($in, 'page', 10000));
			});
		}
	}

	public function undo() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$batch = $this->text($in, 'batch', 16);

		$this->reply(function ($seo) use ($in, $batch) {
			foreach ($seo->texts()->typesIn($batch) as $type) {
				if (!$this->mayChange($type)) {
					$this->problem('error_permission');

					return null;
				}
			}

			return $seo->texts()->undo($batch, $this->number($in, 'below', 2000000000));
		});
	}

	// ---- addresses ----

	public function addresses() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($seo) use ($in) {
				return $seo
					->addresses()
					->addresses(
						isset($in['store']) && is_numeric($in['store']) ? (int) $in['store'] : -1,
						$this->text($in, 'find', 100),
						$this->number($in, 'page', 100000),
						array_intersect(Webguard_Seo_Studio::types(), $this->see())
					);
			});
		}
	}

	public function redirects() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($seo) use ($in) {
				$out = $seo->addresses()->redirects($this->text($in, 'find', 100), $this->number($in, 'page', 100000));
				$see = $this->see();

				foreach ($out['rows'] as &$row) {
					$row['name'] = in_array($row['type'], $see, true) ? $row['name'] : '';
				}

				unset($row);

				return $out;
			});
		}
	}

	// Leads an address that is not in use any more to a page.
	public function redirectAdd() {
		$in = $this->writing();

		if ($in === false) {
			return;
		}

		$type = $this->text($in, 'type', 12);
		$ref = Webguard_Seo_Studio_Addresses::ref($type, $this->number($in, 'id'));

		if ($ref === '' || !$this->mayChange($type)) {
			$this->problem('error_permission');

			return;
		}

		$this->reply(function ($seo) use ($in, $ref) {
			$path = $this->text($in, 'path', 500);
			$base = rtrim($seo->base(), '/') . '/';
			$path = strpos($path, $base) === 0 ? substr($path, strlen($base)) : $path;
			$path = rawurldecode((string) preg_replace('~[?#].*$~s', '', $path));

			if (preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $path) || !mb_check_encoding($path, 'UTF-8')) {
				$this->problem('error_old_long');

				return null;
			}

			$done = $seo
				->addresses()
				->add($path, $ref, $this->number($in, 'lang') ?: $seo->main(), $this->number($in, 'store'));
			$seo->addresses()->event();

			if ($done !== 'added') {
				$this->problem('error_old_' . $done);

				return null;
			}

			$seo->againAddress([$ref]);

			return ['ok' => true];
		});
	}

	public function redirectRemove() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$this->reply(function ($seo) use ($in) {
			$row = $this->db->query(
				'SELECT query FROM ' . $seo->table('redirect') . ' WHERE redirect_id = ' . $this->number($in, 'id')
			)->row;
			[$type] = Webguard_Seo_Studio_Addresses::pageOf($row ? $row['query'] : '');

			if ($row && !$this->mayChange($type)) {
				$this->problem('error_permission');

				return null;
			}

			return ['ok' => $seo->addresses()->remove($this->number($in, 'id'))];
		});
	}

	// Addresses that were changed elsewhere: the old ones lead to their pages from now on.
	public function moved() {
		$in = $this->writing();

		if ($in === false) {
			return;
		}

		$this->reply(function ($seo) use ($in) {
			$mark = $this->text($in, 'mark', 32);
			$n = 0;
			$refs = [];

			foreach (
				$this->db->query(
					'SELECT type, ref, lang, store, note FROM ' .
						$seo->table('item') .
						" WHERE code = 'x_moved' AND state <> 'gone'" .
						($mark !== '' ? " AND mark = '" . $this->db->escape($mark) . "'" : '') .
						' LIMIT 100'
				)->rows
				as $row
			) {
				if ($this->mayChange($row['type'])) {
					$n +=
						$seo->addresses()->add($row['note'], $row['ref'], $row['lang'], $row['store']) === 'added'
							? 1
							: 0;
					$refs[] = $row['ref'];
				}
			}

			$seo->addresses()->event();
			$seo->againAddress($refs);

			return ['changed' => $n];
		});
	}

	// Deletes addresses of pages that are not there any more.
	public function forget() {
		$in = $this->writing();

		if ($in === false) {
			return;
		}

		$this->reply(function ($seo) use ($in) {
			$mark = $this->text($in, 'mark', 32);
			$batch = $this->batch($in);
			$n = 0;

			foreach (
				$this->db->query(
					'SELECT type, mark FROM ' .
						$seo->table('item') .
						" WHERE code = 'x_gone' AND state <> 'gone'" .
						($mark !== '' ? " AND mark = '" . $this->db->escape($mark) . "'" : '') .
						' LIMIT 100'
				)->rows
				as $row
			) {
				$n += $this->mayChange($row['type']) && $seo->addresses()->forget($row['mark'], $batch) ? 1 : 0;
			}

			return ['changed' => $n, 'batch' => $batch];
		});
	}

	// ---- pages read by the browser ----

	public function queue() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($seo) use ($in) {
				$one = $this->text($in, 'type', 12);

				// One page alone, for checking it again.
				if ($one !== '' && $one !== 'home') {
					$rows = [];

					foreach (in_array($one, $this->see(), true) ? $seo->queue(1000, [$one]) : [] as $row) {
						if ($row['type'] === $one && $row['id'] === $this->number($in, 'id')) {
							$rows[] = $row;
						}
					}

					return ['rows' => $rows];
				}

				return [
					'rows' =>
						$one === 'home'
							? array_slice($seo->queue(0, []), 0, 1)
							: $seo->queue(min(200, max(1, $this->number($in, 'each'))), $this->see())
				];
			});
		}
	}

	public function visitBegin() {
		if ($this->input(false) !== false) {
			$this->reply(function ($seo) {
				$seo->visitBegin();

				return ['ok' => true];
			});
		}
	}

	public function visited() {
		$in = $this->input(false);

		if ($in !== false) {
			$this->reply(function ($seo) use ($in) {
				return [
					'kept' => $seo->visited(
						isset($in['rows']) && is_array($in['rows']) ? array_slice($in['rows'], 0, 20) : [],
						$this->see()
					)
				];
			});
		}
	}

	public function visits() {
		if ($this->input(false) !== false) {
			$this->reply(function ($seo) {
				$begun = json_decode($seo->state('visit'), true);

				return [
					'rows' => $seo->visits($this->see()),
					'begun' =>
						is_array($begun) && isset($begun['time']) ? date('Y-m-d H:i:s', (int) $begun['time']) : ''
				];
			});
		}
	}

	// ---- what is written into pages ----

	// Which are on, the number for a preview, and the addresses to try for languages.
	public function tags() {
		if ($this->input(false) === false) {
			return;
		}

		$this->reply(function ($seo) {
			$on = [];

			foreach (Webguard_Seo_Studio_Tags::groups() as $group) {
				$on[$group] = (bool) (int) $seo->setting('tag_' . $group);
			}

			return [
				'on' => $on,
				'preview' => $this->previewKey($seo),
				'languages' => $this->languageState($seo),
				'others' => $seo->others(),
				'reading' => (bool) $seo->setting('reading'),
				'robots' => $this->robotsFile()
			];
		});
	}

	private function previewKey($seo) {
		// One number for all who look at the same time, or the one who opened the page last would stop the others.
		$known = json_decode($seo->state('preview'), true);
		$key =
			is_array($known) &&
			isset($known['key'], $known['until']) &&
			preg_match('/^[0-9a-f]{32}$/D', (string) $known['key']) &&
			(int) $known['until'] > time() + 300
				? $known['key']
				: bin2hex(random_bytes(16));

		if (!is_array($known) || !isset($known['key']) || $known['key'] !== $key) {
			$seo->remember('preview', json_encode(['key' => $key, 'until' => time() + 900]));
		}

		return str_replace('&amp;', '&', $seo->base() . 'index.php?route=' . self::ROUTE . '/preview&key=' . $key);
	}

	private function robotsFile() {
		$file = dirname(rtrim(DIR_CATALOG, '/')) . '/robots.txt';

		return is_file($file) && is_readable($file)
			? Webguard_Seo_Studio::utf8((string) file_get_contents($file, false, null, 0, 65536))
			: null;
	}

	// Whether the same page can be had in each language at an address of its own.
	private function languageState($seo) {
		$languages = $seo->languages();
		$stores = $seo->stores();

		if (count($languages) < 2) {
			return ['mode' => 'one'];
		}

		foreach ($languages as $language) {
			if (!Webguard_Seo_Studio_Tags::language($language['code'])) {
				return ['mode' => 'code', 'code' => $language['code'], 'ok' => false];
			}
		}

		if (count($stores) > 1) {
			$codes = array_column(
				$this->db->query('SELECT value FROM `' . DB_PREFIX . "setting` WHERE `key` = 'config_language'")->rows,
				'value'
			);

			return [
				'mode' => 'stores',
				'ok' => count($codes) === count($stores) && count(array_unique($codes)) === count($codes)
			];
		}

		$tries = [];

		foreach (Webguard_Seo_Studio::keys() as $type => $key) {
			$rows = $this->db->query(
				'SELECT query FROM `' .
					DB_PREFIX .
					"seo_url` WHERE store_id = 0 AND keyword <> '' AND query LIKE '" .
					str_replace('_', '\\_', $key) .
					"=%' GROUP BY query HAVING COUNT(DISTINCT language_id) >= " .
					count($languages) .
					' AND COUNT(DISTINCT keyword) >= ' .
					count($languages) .
					' ORDER BY query LIMIT 1'
			)->rows;

			foreach ($rows as $row) {
				foreach (
					$this->db->query(
						'SELECT language_id, keyword FROM `' .
							DB_PREFIX .
							"seo_url` WHERE store_id = 0 AND keyword <> '' AND query = '" .
							$this->db->escape($row['query']) .
							"'"
					)->rows
					as $one
				) {
					if (isset($languages[(int) $one['language_id']])) {
						$tries[] = [
							'url' => $seo->base() . rawurlencode(Webguard_Seo_Studio::text($one['keyword'])),
							'code' => $languages[(int) $one['language_id']]['code']
						];
					}
				}
			}
		}

		$proof = json_decode($seo->state('languages'), true);

		return [
			'mode' => 'own',
			'tries' => $tries,
			'ok' => is_array($proof) && !empty($proof['ok']) && time() - (int) $proof['time'] < 86400,
			'tried' => is_array($proof) ? date('Y-m-d H:i', (int) $proof['time']) : ''
		];
	}

	public function languageProof() {
		$in = $this->input(true);

		if ($in !== false) {
			$this->reply(function ($seo) use ($in) {
				$seo->remember('languages', json_encode(['ok' => !empty($in['ok']), 'time' => time()]));

				return ['ok' => true];
			});
		}
	}

	private function switching($on) {
		$in = $on ? $this->writing() : $this->input(true);

		if ($in === false) {
			return false;
		}

		return $this->mayChange('store') ? $in : $this->problem('error_permission');
	}

	public function tagSwitch() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		$group = $this->text($in, 'group', 12);
		$on = !empty($in['on']);

		if (!in_array($group, Webguard_Seo_Studio_Tags::groups(), true)) {
			$this->problem('error_request');

			return;
		}

		if ($this->switching($on) === false) {
			return;
		}

		$this->reply(function ($seo) use ($group, $on) {
			$values = ['tag_' . $group => $on ? '1' : '0'];

			if ($group === 'langs') {
				$state = $this->languageState($seo);

				if ($on && ($state['mode'] === 'one' || empty($state['ok']))) {
					$this->problem('error_languages');

					return null;
				}

				$values['langs_mode'] = $on ? $state['mode'] : '';
			}

			$this->store($values);
			$this->pageEvents();
			$seo->map()->forget();

			return ['on' => $on];
		});
	}

	// The events are in the store only while something is switched on.
	private function pageEvents() {
		$this->load->model('setting/event');
		$any = false;

		foreach (Webguard_Seo_Studio_Tags::groups() as $group) {
			$any = $any || (int) $this->config->get(self::CODE . '_tag_' . $group);
		}

		foreach (['write', 'view'] as $name) {
			$this->model_setting_event->deleteEventByCode(self::EVENT . $name);
		}

		if ($any) {
			foreach (
				[
					'catalog/controller/product/*/after',
					'catalog/controller/information/information/after',
					'catalog/controller/common/home/after'
				]
				as $trigger
			) {
				$this->model_setting_event->addEvent(self::EVENT . 'write', $trigger, self::ROUTE . '/write', 1, 900);
			}

			foreach (['catalog/view/product/*/before', 'catalog/view/information/information/before'] as $trigger) {
				$this->model_setting_event->addEvent(self::EVENT . 'view', $trigger, self::ROUTE . '/note', 1, 400);
			}
		}
	}

	// ---- sitemap ----

	public function sitemap() {
		if ($this->input(false) === false) {
			return;
		}

		$this->reply(function ($seo) {
			$stores = [];
			$kept = $seo->map()->kept();
			$urls = [0 => $seo->base()];

			foreach (
				$this->db->query('SELECT store_id, url, `ssl` FROM `' . DB_PREFIX . 'store` LIMIT 30')->rows
				as $row
			) {
				$urls[(int) $row['store_id']] = $row['ssl'] !== '' ? $row['ssl'] : $row['url'];
			}

			foreach ($seo->stores() as $id => $name) {
				if (!isset($urls[$id])) {
					continue;
				}

				$parts = [];

				foreach ($seo->map()->parts($id) as $part => $n) {
					$parts[] = [
						'part' => $part,
						'n' => $n,
						'size' => isset($kept[$id . '/' . $part]) ? $kept[$id . '/' . $part]['size'] : 0,
						'made' => isset($kept[$id . '/' . $part]) ? $kept[$id . '/' . $part]['made'] : ''
					];
				}

				$stores[] = [
					'id' => $id,
					'name' => $name,
					'url' => $urls[$id] . 'index.php?route=' . self::ROUTE . '/sitemap',
					'parts' => $parts
				];
			}

			return [
				'on' => (bool) (int) $seo->setting('sitemap'),
				'stores' => $stores,
				'robots' => $this->robotsFile(),
				'feed' => (bool) (int) $this->config->get('feed_google_sitemap_status'),
				'file' => is_file(dirname(rtrim(DIR_CATALOG, '/')) . '/sitemap.xml'),
				'preview' => $this->previewKey($seo),
				'hours' => Webguard_Seo_Studio_Map::HOURS
			];
		});
	}

	public function sitemapSwitch() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		// Refresh: what is kept is thrown away and made anew when it is asked for.
		$refresh = !empty($in['refresh']);
		$on = !empty($in['on']);

		if ($this->switching($on && !$refresh) === false) {
			return;
		}

		$this->reply(function ($seo) use ($refresh, $on) {
			$seo->map()->forget();

			if (!$refresh) {
				$this->store(['sitemap' => $on ? '1' : '0']);
			}

			return ['on' => (bool) (int) $seo->setting('sitemap')];
		});
	}

	// ---- settings ----

	private function store($values) {
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting(self::CODE);

		foreach ($values as $key => $value) {
			$settings[self::CODE . '_' . $key] = $value;
			$this->config->set(self::CODE . '_' . $key, $value);
		}

		$this->model_setting_setting->editSetting(self::CODE, $settings);
	}

	// Everything noticed, with changes and redirects. Texts in the store and settings stay.
	public function wipe() {
		$in = $this->input(true);

		if ($in === false) {
			return;
		}

		if (!$this->mayChange('store')) {
			$this->problem('error_permission');

			return;
		}

		if ($this->text($in, 'word', 10) !== 'DELETE') {
			$this->problem('error_word');

			return;
		}

		$this->reply(function ($seo) {
			foreach (
				['page', 'new', 'opage', 'item', 'inew', 'oitem', 'run', 'addr', 'visit', 'hide', 'change', 'redirect']
				as $name
			) {
				if (
					$this->db->query(
						"SHOW TABLES LIKE '" . str_replace('_', '\\_', trim($seo->table($name), '`')) . "'"
					)->rows
				) {
					$this->db->query('DELETE FROM ' . $seo->table($name));
				}
			}

			$this->db->query(
				'DELETE FROM ' .
					$seo->table('state') .
					" WHERE name IN ('again', 'at', 'looked', 'missed', 'run', 'trouble', 'visit')"
			);

			return ['ok' => true];
		});
	}

	// ---- installing ----

	private function fromList($action) {
		return isset($this->request->get['route']) &&
			$this->request->get['route'] === 'extension/extension/module/' . $action &&
			$this->user->hasPermission('modify', 'extension/extension/module');
	}

	private function menuEvent() {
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
	}

	// Safe to repeat. What the owner set and what was changed stays.
	public function install() {
		if (!$this->fromList('install')) {
			return;
		}

		$seo = $this->seo();
		$seo->setup();
		$this->load->model('setting/setting');
		$settings = ['status' => '1'];

		$this->store($settings);
		$this->menuEvent();
		$this->pageEvents();
		// Redirects of an earlier installation work again.
		$seo->addresses()->event();
	}

	// Texts and addresses stay in the store, and so do the redirects and the list of changes for a later installation.
	// Tags, redirects and the sitemap stop with the events.
	public function uninstall() {
		if (!$this->fromList('uninstall')) {
			return;
		}

		$seo = $this->seo();
		$this->load->model('setting/event');

		foreach (['menu', 'lead', 'write', 'view'] as $name) {
			$this->model_setting_event->deleteEventByCode(self::EVENT . $name);
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting(self::CODE);
		$seo->map()->forget();

		foreach (['page', 'new', 'opage', 'item', 'inew', 'oitem', 'run', 'addr', 'visit'] as $name) {
			$this->db->query('DROP TABLE IF EXISTS ' . $seo->table($name));
		}

		Webguard_Seo_Studio::quiet(function () use ($seo) {
			$this->db->query('DELETE FROM ' . $seo->table('state') . " WHERE name <> 'key'");
		});
	}

	// The menu entry, and SEO Gaps out of the menu.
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
			if ($this->user->hasPermission('modify', self::ROUTE)) {
				$this->calm(function () {
					$this->ready();
				});
			}
		} catch (\Throwable $problem) {
			// The menu stands without it.
		}

		$entry = ['name' => 'SEO', 'href' => $this->url->link(self::ROUTE, $this->token(), true), 'children' => []];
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
		return isset($entry['href']) &&
			is_string($entry['href']) &&
			strpos($entry['href'], 'route=extension/module/webguard_seo_gaps&') !== false;
	}

	// What the Help window takes along. Nothing about customers or orders.
	// A file with the store's setup and this tool's settings, for who helps. Nothing is sent.
	public function supportPack() {
		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');

			return;
		}

		Webguard_Seo_Studio_Tools::pack($this->registry, self::ROUTE, $this->helpFacts(), 'webguard_seo_');
	}

	private function helpFacts() {
		return [
			'product' => 'seo',
			'name' => 'WebGuard SEO',
			'version' => self::VERSION,
			'opencart' => defined('VERSION') ? VERSION : '',
			'php' => PHP_VERSION,
			'site' => defined('HTTP_CATALOG') ? HTTP_CATALOG : '',
		];
	}
}
