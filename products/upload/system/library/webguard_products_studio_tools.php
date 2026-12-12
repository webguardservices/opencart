<?php
// Which WebGuard tools are installed and may be opened by who is signed in, with their addresses.
class Webguard_Products_Studio_Tools {
	public static function all() {
		return [
			'reports' => ['webguard_report_studio', ''],
			'mail' => ['webguard_mail_studio', ''],
			'seo' => ['webguard_seo_studio', ''],
			'watch' => ['webguard_watch_studio', ''],
			'health' => ['webguard_health_studio', ''],
			'products' => ['webguard_products_studio', 'catalog/product']
		];
	}

	public static function of($registry) {
		$out = [];

		try {
			$user = $registry->get('user');
			$token = $registry->get('session')->data['user_token'];
			$names = [];

			foreach (self::all() as $tool) {
				$names[] = "'" . $tool[0] . "'";
			}

			$have = [];

			foreach (
				$registry
					->get('db')
					->query(
						'SELECT `code` FROM `' .
							DB_PREFIX .
							"extension` WHERE `type` = 'module' AND `code` IN (" .
							implode(', ', $names) .
							')'
					)->rows
				as $row
			) {
				$have[$row['code']] = true;
			}

			foreach (self::all() as $name => $tool) {
				$route = 'extension/module/' . $tool[0];

				if (
					isset($have[$tool[0]]) &&
					is_file(DIR_APPLICATION . 'controller/' . $route . '.php') &&
					$user->hasPermission('access', $route) &&
					($tool[1] === '' || $user->hasPermission('access', $tool[1]))
				) {
					$out[$name] = self::address($registry, $route, $token);

					if ($name === 'reports') {
						$out['home'] = self::address($registry, $route . '/hub', $token);
					}
				}
			}
		} catch (\Throwable $problem) {
			return [];
		}

		return $out;
	}

	// The support pack: a file the owner saves and may send to who helps. It holds the store's setup, the
	// extensions, this tool's settings and the size of its tables. No customers, orders, addresses, keys or
	// passwords. $tables is the start of the tool's own table names, $more what only this tool knows.
	public static function pack($registry, $route, $facts, $tables, $more = []) {
		$request = $registry->get('request');
		$response = $registry->get('response');
		$user = $registry->get('user');

		if ($request->server['REQUEST_METHOD'] !== 'POST') {
			$response->addHeader('Allow: POST');
			$response->addHeader($request->server['SERVER_PROTOCOL'] . ' 405 Method Not Allowed');
			$response->setOutput('Use POST.');

			return;
		}

		if (!$user->hasPermission('access', $route) || !$user->hasPermission('modify', $route)) {
			$response->addHeader($request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');
			$response->setOutput('No permission.');

			return;
		}

		$db = $registry->get('db');
		$config = $registry->get('config');
		$pack = [
			'tool' => isset($facts['name']) ? $facts['name'] : '',
			'version' => isset($facts['version']) ? $facts['version'] : '',
			'made' => gmdate('c'),
			'note' => 'No customers, orders, addresses, keys or passwords are in this file.'
		];

		$parts = [];

		foreach (['server', 'store', 'extensions', 'settings', 'tables'] as $name) {
			$parts[$name] = function () use ($name, $db, $config, $route, $tables) {
				return self::$name($db, $config, $route, $tables);
			};
		}

		foreach ($parts + $more as $name => $part) {
			try {
				$pack[$name] = is_callable($part) ? $part() : $part;
			} catch (\Throwable $problem) {
				$pack[$name] = 'could not be read';
			}
		}

		self::download($response, $pack, isset($facts['product']) ? $facts['product'] : 'tool');
	}

	private static function server($db) {
		$row = $db->query('SELECT VERSION() AS v, TIMEDIFF(NOW(), UTC_TIMESTAMP()) AS t')->row;
		$have = [];

		foreach (['curl', 'gd', 'mbstring', 'openssl', 'zip', 'zlib', 'intl', 'json'] as $name) {
			$have[$name] = extension_loaded($name);
		}

		return [
			'opencart' => defined('VERSION') ? VERSION : '',
			'php' => PHP_VERSION,
			'database' => $row['v'],
			'databaseClock' => $row['t'],
			'phpClock' => (new \DateTime())->format('P'),
			'memory' => ini_get('memory_limit'),
			'timeLimit' => ini_get('max_execution_time'),
			'upload' => ini_get('upload_max_filesize'),
			'phpParts' => $have
		];
	}

	private static function store($db, $config) {
		$languages = [];

		foreach ($db->query('SELECT code FROM `' . DB_PREFIX . 'language` WHERE status = 1')->rows as $row) {
			$languages[] = $row['code'];
		}

		return [
			'theme' => (string) $config->get('config_theme'),
			'languages' => $languages,
			'currency' => (string) $config->get('config_currency'),
			'stores' => 1 + (int) $db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'store`')->row['n'],
			'products' => (int) $db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'product`')->row['n'],
			'orders' => (int) $db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'order`')->row['n']
		];
	}

	private static function extensions($db, $config) {
		$out = [];

		foreach ($db->query('SELECT type, code FROM `' . DB_PREFIX . 'extension` ORDER BY type, code')->rows as $row) {
			$status = $config->get($row['type'] . '_' . $row['code'] . '_status');
			$out[$row['type']][] = $row['code'] . ($status === null ? '' : ($status ? ' (on)' : ' (off)'));
		}

		return $out;
	}

	private static function settings($db, $config, $route) {
		$code = 'module_' . basename($route);
		$out = [];

		foreach (
			$db->query("SELECT `key`, value FROM `" . DB_PREFIX . "setting` WHERE code = '" . $db->escape($code) . "' ORDER BY `key`")->rows
			as $row
		) {
			$name = substr($row['key'], strlen($code) + 1);
			$value = (string) $row['value'];
			// Anything that may open a door or name a person shows only whether it is set.
			$out[$name] =
				preg_match('/key|cron|token|pass|secret|mail|address|phone|name|title|text|from|to$/', $name) ||
				strlen($value) > 80
					? ($value === '' ? '' : '(set)')
					: $value;
		}

		return $out;
	}

	private static function tables($db, $config, $route, $tables) {
		$out = [];

		foreach (
			$db->query(
				"SELECT table_name AS t, table_rows AS n, data_length + index_length AS b FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE '" .
					$db->escape(str_replace('_', '\\_', DB_PREFIX . $tables)) .
					"%' ORDER BY table_name"
			)->rows
			as $row
		) {
			// table_rows is close, not exact, for most tables.
			$out[substr($row['t'], strlen(DB_PREFIX))] = ['rowsAbout' => (int) $row['n'], 'bytes' => (int) $row['b']];
		}

		return $out;
	}

	private static function download($response, $pack, $product) {
		$json = json_encode($pack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		while (ob_get_level()) {
			ob_end_clean();
		}

		$response->setCompression(0);
		$response->addHeader('Content-Type: application/json; charset=utf-8');
		$response->addHeader(
			'Content-Disposition: attachment; filename="webguard-' .
				preg_replace('/[^a-z0-9-]/', '', $product) .
				'-support-' .
				gmdate('Ymd-His') .
				'.json"'
		);
		$response->addHeader('Cache-Control: no-store');
		$response->addHeader('X-Content-Type-Options: nosniff');
		$response->setOutput($json);
	}

	private static function address($registry, $route, $token) {
		return html_entity_decode(
			$registry->get('url')->link($route, 'user_token=' . $token, true),
			ENT_QUOTES,
			'UTF-8'
		);
	}
}
