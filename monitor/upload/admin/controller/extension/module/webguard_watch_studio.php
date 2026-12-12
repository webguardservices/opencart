<?php
/**
 * Watch Studio: its admin page, its settings, and the places where the admin calls it.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardWatchStudio extends Controller {
	const VERSION = '1.1.0';
	const ROUTE = 'extension/module/webguard_watch_studio';
	const CODE = 'module_webguard_watch_studio';
	const SHOWN = 50;

	private function watch() {
		return new Webguard_Watch_Studio($this->registry);
	}

	private function guard() {
		return new Webguard_Watch_Studio_Guard($this->registry);
	}

	private function faults() {
		return new Webguard_Watch_Studio_Errors($this->registry);
	}

	private function pages() {
		return new Webguard_Watch_Studio_Pages($this->registry);
	}

	private function bots() {
		return new Webguard_Watch_Studio_Bots($this->registry);
	}

	private function setup() {
		return new Webguard_Watch_Studio_Setup($this->registry);
	}

	private function token() {
		return 'user_token=' . $this->session->data['user_token'];
	}

	private function address($route, $more = '') {
		return str_replace('&amp;', '&', $this->url->link($route, $this->token() . $more, true));
	}

	// Which of the owner's data this user may see.
	private function may() {
		return [
			'errors' => $this->user->hasPermission('access', 'tool/log'),
			'people' => $this->user->hasPermission('access', 'user/user'),
			'orders' => $this->user->hasPermission('access', 'sale/order')
		];
	}

	private static $reads = [
		'now',
		'line',
		'visitors',
		'robots',
		'errors',
		'collect',
		'log',
		'lost',
		'like',
		'security',
		'signs',
		'alerts',
		'step',
		'kept'
	];
	private static $changes = [
		'takeover',
		'mute',
		'quiet',
		'choose',
		'advise',
		'writeRobots',
		'undoRobots',
		'pack',
		'removePacked',
		'forgetBrowser',
		'redirect',
		'removeRedirect',
		'forget',
		'seen',
		'saveAlerts',
		'test',
		'save',
		'newCron',
		'wipe'
	];

	public function index() {
		$data = $this->load->language(self::ROUTE);
		$watch = $this->watch();
		$change = $this->user->hasPermission('modify', self::ROUTE);

		// Missing tables are made again, an older version is brought up to date.
		try {
			Webguard_Watch_Studio::quietly(function () use ($watch, $change) {
				if ($change && ((string) $watch->setting('version') !== self::VERSION || !$this->setup()->complete())) {
					$this->setup()->run(true);
				}
			});
		} catch (\Throwable $problem) {
			// The page says itself that something is missing.
		}

		$urls = [];

		foreach (array_merge(self::$reads, self::$changes) as $action) {
			$urls[$action] = $this->address(self::ROUTE . '/' . $action);
		}
		$urls['supportPack'] = $this->address(self::ROUTE . '/supportPack');

		$settings = [];

		foreach (
			[
				'status',
				'count',
				'lost',
				'browser',
				'numbers',
				'sessions',
				'actions',
				'files',
				'users',
				'errors',
				'could',
				'address',
				'keep',
				'tidy',
				'size',
				'keeplogs',
				'email',
				'digest',
				'hour',
				'weekday',
				'cap'
			]
			as $key
		) {
			$defaults = Webguard_Watch_Studio_Setup::defaults();
			$settings[$key] = (string) $watch->setting($key, $defaults[$key]);
		}

		$may = $this->may();
		$now = $this->guard()->address();
		$setup = [
			'urls' => $urls,
			'help' => $this->helpFacts(),
			'now' => date('Y-m-d H:i:s'),
			'tools' => Webguard_Watch_Studio_Tools::of($this->registry),
			'text' => $data,
			'canChange' => $change,
			'symbol' => ['', ''],
			'may' => $may,
			'settings' => $settings,
			'topics' => Webguard_Watch_Studio::topics(),
			'grades' => Webguard_Watch_Studio::grades(),
			'modes' => $watch->modes(),
			'own' => (string) $this->config->get('config_email'),
			'slow' => Webguard_Watch_Studio::SLOW,
			'base' => rtrim($watch->base(), '/'),
			'here' => $now['ip'],
			'places' => [
				'orders' => $this->user->hasPermission('access', 'sale/order') ? $this->address('sale/order') : '',
				'setting' => $this->user->hasPermission('access', 'setting/setting')
					? $this->address('setting/setting')
					: '',
				'users' => $may['people'] ? $this->address('user/user') : '',
				'extensions' => $this->user->hasPermission('access', 'marketplace/extension')
					? $this->address('marketplace/extension', '&type=module')
					: ''
			],
			'download' => $this->address(self::ROUTE . '/download'),
			'csv' => $this->address(self::ROUTE . '/csv'),
			'export' => $this->address(self::ROUTE . '/export'),
			'cron' => $change
				? $watch->base() . 'index.php?route=' . self::ROUTE . '&key=' . $watch->setting('cron')
				: ''
		];
		$data['setup'] = json_encode(
			$setup,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
		);
		$this->document->setTitle($data['text_name']);
		$this->document->addStyle('view/stylesheet/webguard_watch_studio.css');
		$this->document->addScript('view/javascript/webguard_watch_studio_kit.js');
		$this->document->addScript('view/javascript/webguard_watch_studio.js');
		$data['version'] = self::VERSION;
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	// ---- answers ----

	private function answer($data) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
	}

	private function problem($key) {
		$this->answer(['error' => $this->language->get($key)]);

		return false;
	}

	// Every request of the page comes through here. $need: a page of OpenCart whose data it is about.
	private function ask($change, $need, $do) {
		$this->load->language(self::ROUTE);
		$right = $change ? 'modify' : 'access';

		if (!isset($this->request->server['REQUEST_METHOD']) || $this->request->server['REQUEST_METHOD'] !== 'POST') {
			return $this->problem('error_request');
		}

		if (
			!$this->user->hasPermission('access', self::ROUTE) ||
			!$this->user->hasPermission($right, self::ROUTE) ||
			($need !== '' && !$this->user->hasPermission($right, $need))
		) {
			return $this->problem('error_permission');
		}

		$in = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);

		if (!is_array($in)) {
			return $this->problem('error_request');
		}

		try {
			$out = Webguard_Watch_Studio::quietly(function () use ($do, $in) {
				return $do($in);
			});
		} catch (\Throwable $problem) {
			return $this->problem('error_tables');
		}

		if (is_string($out)) {
			return $this->problem($out);
		}

		$this->answer((is_array($out) ? $out : ['ok' => true]) + ['at' => date('H:i')]);
	}

	private static function text($in, $key, $limit = 190) {
		return isset($in[$key]) && is_scalar($in[$key])
			? mb_substr(trim(Webguard_Watch_Studio::text((string) $in[$key])), 0, $limit, 'UTF-8')
			: '';
	}

	private static function number($in, $key, $low, $high, $else) {
		return isset($in[$key]) && is_scalar($in[$key]) && is_numeric($in[$key])
			? max($low, min($high, (int) $in[$key]))
			: $else;
	}

	private static function days($in) {
		return isset($in['days']) && in_array($in['days'], [1, 7, 30], true) ? $in['days'] : 7;
	}

	private static function id($in) {
		return self::number($in, 'id', 0, 2147483647, 0);
	}

	// ---- now ----

	public function now() {
		$this->ask(false, '', function ($in) {
			$may = $this->may();

			if ($may['errors']) {
				$this->faults()->collect(0.5);
			}

			return $this->watch()->now($may) + ['others' => $this->setup()->others()];
		});
	}

	public function line() {
		$this->ask(false, '', function ($in) {
			return $this->watch()->line(self::days($in), $this->may());
		});
	}

	// Takes over again what the older tools gathered since, and switches them off.
	public function takeover() {
		$this->ask(true, 'marketplace/event', function ($in) {
			$this->setup()->take();
		});
	}

	public function mute() {
		$this->ask(true, '', function ($in) {
			$topic = self::text($in, 'topic', 12);
			$how = self::text($in, 'how', 8);

			if (!Webguard_Watch_Studio::mutable($topic) || !in_array($how, ['grow', 'week', 'always', 'off'], true)) {
				return 'error_request';
			}

			$this->watch()->mute($topic, $how, self::number($in, 'number', 0, 1000000000, 0));
		});
	}

	// Planned work: two hours without emails about the store and its files.
	public function quiet() {
		$this->ask(true, '', function ($in) {
			$this->watch()->keep('quiet', !empty($in['on']) ? (string) (time() + 7200) : '0');

			return ['quiet' => $this->watch()->quiet() ? date('Y-m-d H:i:s', $this->watch()->quiet()) : ''];
		});
	}

	public function kept() {
		$this->ask(false, '', function ($in) {
			return ['sizes' => $this->watch()->sizes(), 'others' => $this->setup()->others()];
		});
	}

	// ---- visitors and bots ----

	public function visitors() {
		$this->ask(false, '', function ($in) {
			$choices = $this->bots()->choices();
			$kinds = [];

			foreach (array_keys($choices) as $name) {
				$kinds[$name] = Webguard_Watch_Studio_Bots::kind($name);
			}

			return $this->watch()->visitors(self::days($in)) + [
				'choices' => (object) $choices,
				'choiceKinds' => (object) $kinds
			];
		});
	}

	public function robots() {
		$this->ask(false, '', function ($in) {
			return $this->bots()->state() + [
				'addresses' => $this->bots()->addresses(),
				'choices' => (object) $this->bots()->choices()
			];
		});
	}

	// What the owner asks of one bot. A search engine needs a second yes.
	public function choose() {
		$this->ask(true, '', function ($in) {
			$name = self::text($in, 'name', 60);
			$choice = self::text($in, 'choice', 8);

			if (!Webguard_Watch_Studio_Bots::named($name) || ($choice !== 'away' && $choice !== 'allow')) {
				return 'error_request';
			}

			$choices = $this->bots()->choices();

			foreach (array_keys($choices) as $have) {
				if (strcasecmp($have, $name) === 0) {
					unset($choices[$have]);
				}
			}

			if ($choice === 'away') {
				if (
					Webguard_Watch_Studio_Bots::kind($name) === 'search' &&
					(!isset($in['sure']) || $in['sure'] !== true)
				) {
					return 'error_search';
				}

				if (count($choices) >= 100) {
					return 'error_many';
				}

				$choices[$name] = 'away';
			}

			$this->watch()->put('choices', json_encode((object) $choices));

			return $this->bots()->state() + ['choices' => (object) $this->bots()->choices()];
		});
	}

	public function advise() {
		$this->ask(true, '', function ($in) {
			$on =
				isset($in['on']) && is_array($in['on'])
					? array_values(
						array_intersect(
							array_keys(Webguard_Watch_Studio_Bots::advice()),
							array_filter($in['on'], 'is_string')
						)
					)
					: [];
			$this->watch()->put('addresses', json_encode($on));

			return $this->bots()->state();
		});
	}

	public function writeRobots() {
		$this->ask(true, 'setting/setting', function ($in) {
			$error = $this->bots()->write(self::text($in, 'mark', 40));

			return $error !== '' ? $error : $this->bots()->state();
		});
	}

	public function undoRobots() {
		$this->ask(true, 'setting/setting', function ($in) {
			$error = $this->bots()->undo();

			return $error !== '' ? $error : $this->bots()->state();
		});
	}

	// ---- errors ----

	public function errors() {
		$this->ask(false, 'tool/log', function ($in) {
			$errors = $this->faults();
			$done = $errors->collect(2);

			return [
				'log' => $errors->summary(self::days($in), $errors->visit($this->user->getId())),
				'left' => $done['left'],
				'files' => $errors->files(),
				'main' => $errors->main(),
				'packed' => $errors->packed(),
				'browser' => $this->db->query(
					'SELECT text, file, line, page, n, first, last FROM ' .
						$this->watch()->table('browser') .
						' ORDER BY last DESC LIMIT 200'
				)->rows,
				'reading' => (bool) $this->config->get('config_error_log')
			];
		});
	}

	// Takes in the next part of a large log, for at most two seconds.
	public function collect() {
		$this->ask(false, 'tool/log', function ($in) {
			return $this->faults()->collect(2);
		});
	}

	public function log() {
		$this->ask(false, 'tool/log', function ($in) {
			$log = $this->faults()->read(self::text($in, 'name'));

			return $log === null ? 'error_gone' : ['log' => $log];
		});
	}

	public function pack() {
		$this->ask(true, 'tool/log', function ($in) {
			return ($error = $this->faults()->pack(self::text($in, 'name'))) !== '' ? $error : true;
		});
	}

	public function removePacked() {
		$this->ask(true, 'tool/log', function ($in) {
			$path = $this->faults()->packedPath(self::text($in, 'name'));

			return $path !== '' && unlink($path) ? true : 'error_gone';
		});
	}

	public function forgetBrowser() {
		$this->ask(true, 'tool/log', function ($in) {
			$this->db->query('DELETE FROM ' . $this->watch()->table('browser'));
		});
	}

	// Logs can hold private things, so the files themselves need the right to change.
	public function download() {
		$name =
			isset($this->request->get['name']) && is_string($this->request->get['name'])
				? $this->request->get['name']
				: '';
		$path =
			$this->user->hasPermission('modify', self::ROUTE) && $this->user->hasPermission('modify', 'tool/log')
				? $this->faults()->packedPath($name)
				: '';

		if ($path === '') {
			$this->response->redirect($this->address(self::ROUTE));

			return;
		}

		while (ob_get_level()) {
			ob_end_clean();
		}

		header('Content-Type: application/gzip');
		header('Content-Disposition: attachment; filename="' . basename($path) . '"');
		header('Content-Length: ' . filesize($path));
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');
		readfile($path);
		exit();
	}

	private function file($type, $name, $text) {
		$this->response->addHeader('Content-Type: ' . $type . '; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="' . $name . '"');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->setOutput($text);
	}

	// The grouped errors as a CSV file. No cell can run as a formula.
	public function csv() {
		$this->load->language(self::ROUTE);

		if (!$this->user->hasPermission('access', self::ROUTE) || !$this->user->hasPermission('access', 'tool/log')) {
			$this->response->redirect($this->address(self::ROUTE));

			return;
		}

		$days =
			isset($this->request->get['days']) && in_array($this->request->get['days'], ['1', '7', '30'], true)
				? (int) $this->request->get['days']
				: 7;
		$lines = [['Times', 'Kind', 'What it says', 'File', 'Line', 'First', 'Last']];

		try {
			$log = $this->faults()->summary($days, 0);

			foreach ($log['groups'] as $g) {
				$lines[] = [
					$g['n'],
					$this->language->get('js_l_' . $g['level']),
					strtok($g['text'], "\n"),
					$g['file'],
					$g['line'] ? $g['line'] : '',
					$g['first'],
					$g['last']
				];
			}
		} catch (\Throwable $problem) {
			// An empty file says the same.
		}

		$out = '';

		foreach ($lines as $cells) {
			foreach ($cells as $i => $cell) {
				$cell = (string) $cell;

				if ($cell !== '' && strpos("=+-@\t\r", $cell[0]) !== false && !is_numeric($cell)) {
					$cell = "'" . $cell;
				}

				$cells[$i] = '"' . str_replace('"', '""', $cell) . '"';
			}

			$out .= implode(',', $cells) . "\r\n";
		}

		$this->file('text/csv', 'errors-' . date('Y-m-d') . '.csv', "\xEF\xBB\xBF" . $out);
	}

	// ---- lost pages ----

	public function lost() {
		$this->ask(false, '', function ($in) {
			return $this->pages()->lists(self::days($in), !empty($in['often']));
		});
	}

	public function like() {
		$this->ask(false, '', function ($in) {
			return [
				'like' => $this->watch()->part('could')
					? $this->pages()->like(Webguard_Watch_Studio_Pages::path(self::text($in, 'path')))
					: []
			];
		});
	}

	public function redirect() {
		$this->ask(true, '', function ($in) {
			return ($error = $this->pages()->set(self::text($in, 'path'), self::text($in, 'target', 300))) !== ''
				? $error
				: true;
		});
	}

	public function removeRedirect() {
		$this->ask(true, '', function ($in) {
			$this->db->query(
				'DELETE FROM ' . $this->watch()->table('redirect') . ' WHERE redirect_id = ' . self::id($in)
			);
		});
	}

	public function forget() {
		$this->ask(true, '', function ($in) {
			$this->db->query('DELETE FROM ' . $this->watch()->table('lost') . ' WHERE lost_id = ' . self::id($in));
		});
	}

	// ---- security ----

	public function security() {
		$this->ask(false, 'user/user', function ($in) {
			$guard = $this->guard();
			$proxy = $this->watch()->data('proxy', []);

			return [
				'open' => $guard->open(),
				'counts' => $guard->counts(),
				'people' => $guard->people(),
				'setup' => $guard->setup(),
				'refused' => $guard->refused(),
				'active' => $this->watch()->active('guard'),
				'proxy' =>
					$this->watch()->part('could') && $guard->unsure() && isset($proxy['source'])
						? Webguard_Watch_Studio_Guard::headerName((string) $proxy['source'])
						: '',
				'learned' => !empty($this->watch()->data('walk', [])['learned']),
				'now' => $guard->address()['ip']
			];
		});
	}

	public function signs() {
		$this->ask(false, 'user/user', function ($in) {
			$show = self::text($in, 'show', 12);
			$page = self::number($in, 'page', 1, 100000, 1);

			return [
				'rows' => $this->guard()->signs($show, ($page - 1) * self::SHOWN, self::SHOWN),
				'total' => $this->guard()->total($show),
				'size' => self::SHOWN
			];
		});
	}

	public function seen() {
		$this->ask(true, 'user/user', function ($in) {
			if (isset($in['undo']) && is_array($in['undo'])) {
				$this->guard()->unseen($in['undo']);

				return true;
			}

			$id = self::id($in);

			if (!$id && (!isset($in['all']) || $in['all'] !== true)) {
				return 'error_request';
			}

			return ['ids' => $this->guard()->seen($id)];
		});
	}

	// A slice of the look through the files, asked for by the open page while Watch still learns them.
	public function step() {
		$this->ask(false, 'user/user', function ($in) {
			$guard = $this->guard();

			if (!$this->watch()->setting('status')) {
				return ['learned' => false, 'seen' => 0];
			}

			$guard->asAdmin(self::ROUTE . '/step');
			$walk = $guard->slice(1.0, true);

			return [
				'learned' => !empty($walk['learned']),
				'phase' => isset($walk['phase']) ? $walk['phase'] : '',
				'pass' => isset($walk['pass']) ? (int) $walk['pass'] : 0,
				'seen' => isset($walk['seen']) ? (int) $walk['seen'] : 0
			];
		});
	}

	// Everything that was noticed, as a plain text file.
	public function export() {
		if (!$this->user->hasPermission('access', self::ROUTE) || !$this->user->hasPermission('access', 'user/user')) {
			$this->response->redirect($this->address(self::ROUTE));

			return;
		}

		$lines = [
			'Monitor ' . self::VERSION . ' on ' . $this->watch()->store() . ', written on ' . date('Y-m-d H:i'),
			''
		];

		try {
			foreach ($this->guard()->signs('', 0, 2000) as $row) {
				$lines[] = $row['when'] . "\t" . $row['hits'] . "\t" . $row['text'];
			}
		} catch (\Throwable $problem) {
			$lines[] = 'The list could not be read.';
		}

		$this->file('text/plain', 'monitor-' . date('Y-m-d') . '.txt', implode("\r\n", $lines) . "\r\n");
	}

	// ---- alerts and settings ----

	public function alerts() {
		$this->ask(false, '', function ($in) {
			$watch = $this->watch();
			$may = $this->may();
			$rows = [];

			foreach (
				$this->db->query(
					'SELECT kind, numbers, seen, mailed, last, ended FROM ' .
						$watch->table('alert') .
						' ORDER BY alert_id DESC LIMIT 60'
				)->rows
				as $row
			) {
				if (
					($row['kind'] !== 'orders' || $may['orders']) &&
					(($row['kind'] !== 'errors' && $row['kind'] !== 'fatal') || $may['errors'])
				) {
					$rows[] = [
						'topic' => $row['kind'],
						'text' => Webguard_Watch_Studio::sentence(
							$row['kind'],
							(array) json_decode($row['numbers'], true)
						),
						'when' => $row['seen'],
						'ended' => $row['ended'] === null ? '' : $row['last'],
						'open' => $row['ended'] === null,
						'mailed' => (bool) $row['mailed']
					];
				}
			}

			if ($may['people']) {
				foreach (
					$this->db->query(
						'SELECT * FROM ' . $watch->table('event') . ' WHERE alert = 1 ORDER BY last_seen DESC LIMIT 60'
					)->rows
					as $row
				) {
					$rows[] = [
						'topic' => Webguard_Watch_Studio::topic($row['kind']),
						'text' => Webguard_Watch_Studio_Guard::describe($row),
						'when' => $row['last_seen'],
						'ended' => '',
						'open' => false,
						'mailed' => (int) $row['told'] === 1
					];
				}
			}

			usort($rows, function ($a, $b) {
				return strcmp($b['when'], $a['when']);
			});
			$mail = $watch->data('mail', []);
			$how = (string) $watch->setting('digest');
			$next = '';

			if ($how === 'daily' || $how === 'weekly') {
				$last = $watch->digestTime(time());
				$next = date('Y-m-d H:i', strtotime($how === 'daily' ? '+1 day' : '+7 days', $last));
			}

			return [
				'rows' => array_slice($rows, 0, 60),
				'checked' => $watch->state('checked'),
				'problem' => isset($mail['error']) ? (string) $mail['error'] : '',
				'sent' => $watch->sentToday(),
				'cap' => $watch->cap(),
				'last' => !empty($mail['at']) ? date('Y-m-d H:i', (int) $mail['at']) : '',
				'next' => $next,
				'modes' => $watch->modes(),
				'quiet' => $watch->quiet() ? date('Y-m-d H:i:s', $watch->quiet()) : ''
			];
		});
	}

	// What the owner changed in Watch itself is written down too.
	private function changed($new) {
		$watch = $this->watch();
		$changed = [];

		foreach ($new as $key => $value) {
			if ((string) $this->config->get(self::CODE . '_' . $key) !== $value) {
				$changed[] = $key;
				$watch->put($key, $value);
			}
		}

		if (!$changed) {
			return;
		}

		$off = in_array('status', $changed, true) && $new['status'] === '0';
		$guard = $this->guard();
		$guard->asAdmin(self::ROUTE . '/save');
		$at = $guard->address();
		$who = $guard->who();
		$guard->note(
			$off ? 'guard_off' : 'guard_changed',
			($off ? 'guard_off' : 'guard_changed') . '|' . $who['id'] . '|' . date('YmdHis'),
			['detail' => ['changed' => $changed, 'remote' => $at['remote']]],
			$at,
			$who,
			!$off
		);

		// Switched off, nothing tells afterwards. So this one email goes out now.
		if ($off) {
			$watch->send($watch->store() . ': Monitor was switched off', $this->farewell('switched off'));
		}
	}

	private function farewell($what) {
		$watch = $this->watch();
		$guard = $this->guard();
		$guard->asAdmin(self::ROUTE);
		$at = $guard->address();
		$who = $guard->who();

		return [
			$watch->store() . ', ' . $watch->base(),
			'',
			'Monitor was ' .
			$what .
			' by ' .
			($who['name'] !== '' ? $who['name'] : 'someone unknown') .
			', from ' .
			$at['ip'] .
			', on ' .
			date('Y-m-d H:i') .
			'.',
			'',
			'From now on it notices nothing and writes no emails.'
		];
	}

	public function saveAlerts() {
		$this->ask(true, '', function ($in) {
			$email = self::text($in, 'email', 200);

			if ($email !== '' && (strlen($email) > 96 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
				return 'error_email';
			}

			$watch = $this->watch();
			$modes = $watch->modes();

			foreach ($modes as $topic => $mode) {
				$new = isset($in['modes'][$topic]) && is_array($in['modes']) ? $in['modes'][$topic] : $mode;
				$modes[$topic] = in_array($new, ['now', 'digest', 'page'], true) ? $new : $mode;
			}

			$digest = self::text($in, 'digest', 8);
			$digest = $digest === 'daily' || $digest === 'weekly' ? $digest : '';

			// The first one comes at the next time, not at once.
			if ($digest !== '' && $digest !== (string) $watch->setting('digest')) {
				$watch->keep('digest', (string) time());
			}

			$this->changed([
				'email' => $email,
				'modes' => json_encode($modes),
				'digest' => $digest,
				'hour' => (string) self::number($in, 'hour', 0, 23, 7),
				'weekday' => (string) self::number($in, 'weekday', 1, 7, 1),
				'cap' => (string) self::number($in, 'cap', 1, 20, 5)
			]);
		});
	}

	// One email to the address Watch writes to, so that the owner sees that it arrives.
	public function test() {
		$this->ask(true, '', function ($in) {
			$now = time();

			if (
				isset($this->session->data['webguard_watch_sent']) &&
				$now - (int) $this->session->data['webguard_watch_sent'] < 30
			) {
				return 'error_wait';
			}

			$this->session->data['webguard_watch_sent'] = $now;
			$watch = $this->watch();
			$failed = $watch->send($watch->store() . ': a test email from Monitor', [
				$watch->store() . ', ' . $watch->base(),
				'',
				'This test was asked for in the admin on ' .
				date('Y-m-d H:i') .
				'. Emails about the store arrive the same way.'
			]);

			return ['to' => $watch->to(), 'failed' => $failed];
		});
	}

	public function save() {
		$this->ask(true, '', function ($in) {
			$new = [];

			foreach (
				[
					'status',
					'count',
					'lost',
					'browser',
					'numbers',
					'sessions',
					'actions',
					'files',
					'users',
					'errors',
					'could',
					'tidy'
				]
				as $key
			) {
				$new[$key] = empty($in[$key]) ? '0' : '1';
			}

			$source = self::text($in, 'address', 12);
			$new['address'] = in_array($source, ['auto', 'remote', 'cloudflare', 'fastly', 'forwarded', 'real'], true)
				? $source
				: 'auto';
			$new['keep'] = (string) self::number($in, 'keep', 7, 365, 30);
			$new['size'] = (string) self::number($in, 'size', 1, 1000, 10);
			$new['keeplogs'] = (string) self::number($in, 'keeplogs', 7, 3650, 180);
			$this->changed($new);
		});
	}

	// Another address for the hosting account. The old one, and the mute links in emails that went out, stop working.
	public function newCron() {
		$this->ask(true, '', function ($in) {
			$this->watch()->put('cron', bin2hex(random_bytes(16)));

			return [
				'cron' =>
					$this->watch()->base() .
					'index.php?route=' .
					self::ROUTE .
					'&key=' .
					$this->watch()->setting('cron')
			];
		});
	}

	// Deletes what Watch has gathered. The word has to be typed, because nothing brings it back. An email tells who did it.
	public function wipe() {
		$this->ask(true, 'user/user', function ($in) {
			if (!$this->user->hasPermission('modify', 'tool/log')) {
				return 'error_permission';
			}

			if (self::text($in, 'word', 10) !== 'DELETE') {
				return 'error_word';
			}

			$this->setup()->wipe();
			$guard = $this->guard();
			$guard->asAdmin(self::ROUTE . '/wipe');
			$at = $guard->address();
			$guard->note(
				'guard_wiped',
				'guard_wiped|' . date('YmdHis'),
				['detail' => ['remote' => $at['remote']]],
				$at,
				$guard->who(),
				true
			);
		});
	}

	// ---- installing ----

	private function fromList($action) {
		return isset($this->request->get['route']) &&
			$this->request->get['route'] === 'extension/extension/module/' . $action &&
			$this->user->hasPermission('modify', 'extension/extension/module');
	}

	public function install() {
		if ($this->fromList('install')) {
			$this->setup()->run();
		}
	}

	// What it gathered and the settings stay. The last thing it tells: that it is gone, by whom and from where.
	public function uninstall() {
		if (!$this->fromList('uninstall')) {
			return;
		}

		$watch = $this->watch();

		try {
			if ($watch->setting('status') && $watch->setting('version') !== '') {
				$watch->send(
					$watch->store() . ': Monitor was uninstalled',
					array_merge($this->farewell('uninstalled'), ['What it had written down stays in the database.'])
				);
			}
		} catch (\Throwable $problem) {
			// It goes all the same.
		}

		$this->setup()->remove();
	}

	// ---- where the admin calls it ----

	// At every request of the admin, before the page's own code. It takes itself off the list, so it runs once.
	public function guardAdmin(&$route = '', &$data = []) {
		$this->event->unregister('controller/*/before', self::ROUTE . '/guardAdmin');

		try {
			if (class_exists('Webguard_Watch_Studio_Guard')) {
				Webguard_Watch_Studio::quietly(function () {
					$this->guard()->watch('admin');
				});
			}
		} catch (\Throwable $problem) {
			// The page goes on.
		}
	}

	public function loginAfter(&$route = '', &$data = [], &$output = '') {
		try {
			if (class_exists('Webguard_Watch_Studio_Guard')) {
				Webguard_Watch_Studio::quietly(function () {
					$this->guard()->loginAfter();
				});
			}
		} catch (\Throwable $problem) {
			// Never in the way of the sign-in page.
		}
	}

	private static function leads($href, $code) {
		return preg_match('~[?&;]route=extension/module/' . $code . '(&|$)~', (string) $href) === 1;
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

		$gone = [];

		try {
			$gone = Webguard_Watch_Studio::quietly(function () {
				// Put over an older version: brought up to date with the next page.
				if (
					(string) $this->watch()->setting('version') !== self::VERSION &&
					$this->user->hasPermission('modify', self::ROUTE)
				) {
					$this->setup()->run(true);
				}

				$gone = [];

				foreach ($this->setup()->others() as $other) {
					if (!$other['active']) {
						$gone[] = $other['code'];
					}
				}

				return $gone;
			});
		} catch (\Throwable $problem) {
			// The menu stands without it.
		}

		$entry = ['name' => 'Monitor', 'href' => $this->url->link(self::ROUTE, $this->token(), true), 'children' => []];
		$stands = false;

		foreach ($data['menus'] as $i => $menu) {
			if (
				!isset($menu['id'], $menu['children']) ||
				!is_array($menu['children']) ||
				($menu['id'] !== 'menu-webguard' && $menu['id'] !== 'menu-report')
			) {
				continue;
			}

			$children = [];

			foreach ($menu['children'] as $child) {
				$href = isset($child['href']) ? $child['href'] : '';

				foreach ($gone as $other) {
					if (self::leads($href, $other)) {
						continue 2;
					}
				}

				if ($menu['id'] === 'menu-webguard' && $href === $entry['href']) {
					if ($stands) {
						continue;
					}

					$child['name'] = $entry['name'];
					$stands = true;
				}

				$children[] = $child;
			}

			if ($menu['id'] === 'menu-webguard' && !$stands) {
				$children[] = $entry;
				$stands = true;
			}

			$data['menus'][$i]['children'] = $children;
		}

		// Store Guard and Error Log Summary stand alone where there is no Reports menu.
		foreach ($data['menus'] as $i => $menu) {
			foreach ($gone as $other) {
				if (isset($menu['href']) && self::leads($menu['href'], $other)) {
					unset($data['menus'][$i]);
				}
			}
		}

		$data['menus'] = array_values($data['menus']);

		if (!$stands) {
			$data['menus'][] = [
				'id' => 'menu-webguard',
				'icon' => 'fa-shield',
				'name' => 'WebGuard',
				'href' => '',
				'children' => [$entry]
			];
		}
	}

	// What the Help window takes along. Nothing about customers or orders.
	// A file with the store's setup and this tool's settings, for who helps. Nothing is sent.
	public function supportPack() {
		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');

			return;
		}

		Webguard_Watch_Studio_Tools::pack($this->registry, self::ROUTE, $this->helpFacts(), 'webguard_watch_');
	}

	private function helpFacts() {
		return [
			'product' => 'monitor',
			'name' => 'WebGuard Monitor',
			'version' => self::VERSION,
			'opencart' => defined('VERSION') ? VERSION : '',
			'php' => PHP_VERSION,
			'site' => defined('HTTP_CATALOG') ? HTTP_CATALOG : '',
		];
	}
}
