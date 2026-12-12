<?php
/**
 * Watch Studio: the bots it knows by name, what the owner asks of each, and the robots.txt made of that.
 * Nothing is written to robots.txt unless the owner presses the button, and only where that cannot harm a file made by
 * somebody else.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Watch_Studio_Bots {
	const BEGIN = '# Watch begin';
	const END = '# Watch end';

	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Watch_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public static function known() {
		return [
			'ai' => [
				'GPTBot',
				'ChatGPT-User',
				'OAI-SearchBot',
				'ClaudeBot',
				'Claude-User',
				'Claude-SearchBot',
				'PerplexityBot',
				'Perplexity-User',
				'CCBot',
				'Bytespider',
				'Amazonbot',
				'meta-externalagent',
				'cohere-ai',
				'Diffbot',
				'YouBot',
				'Applebot-Extended'
			],
			'search' => [
				'Googlebot',
				'bingbot',
				'DuckDuckBot',
				'YandexBot',
				'Baiduspider',
				'Applebot',
				'Storebot-Google',
				'AdsBot-Google',
				'GoogleOther',
				'Slurp',
				'SeznamBot',
				'PetalBot'
			],
			'bot' => [
				'AhrefsBot',
				'SemrushBot',
				'MJ12bot',
				'DotBot',
				'DataForSeoBot',
				'BLEXBot',
				'facebookexternalhit',
				'Twitterbot',
				'Pinterestbot',
				'LinkedInBot',
				'UptimeRobot',
				'Pingdom'
			],
			'tool' => [
				'curl',
				'Wget',
				'python-requests',
				'python-urllib',
				'aiohttp',
				'Go-http-client',
				'Java/',
				'okhttp',
				'libwww-perl',
				'node-fetch',
				'axios',
				'Scrapy',
				'HeadlessChrome',
				'sqlmap',
				'Nikto',
				'masscan',
				'zgrab'
			]
		];
	}

	public static function kind($name) {
		foreach (self::known() as $kind => $names) {
			foreach ($names as $one) {
				if (strcasecmp(rtrim($one, '/'), $name) === 0) {
					return $kind;
				}
			}
		}

		return 'bot';
	}

	// A bot that can be named in robots.txt. Plain programs have no name there.
	public static function named($name) {
		return is_string($name) &&
			preg_match('/^[A-Za-z][A-Za-z0-9_-]{1,39}$/D', $name) &&
			self::kind($name) !== 'tool' &&
			$name !== 'Other';
	}

	// ---- what the owner chose ----

	public function choices() {
		$kept = json_decode((string) $this->core->setting('choices'), true);
		$out = [];

		foreach (is_array($kept) ? $kept : [] as $name => $choice) {
			if (self::named((string) $name) && $choice === 'away') {
				$out[(string) $name] = 'away';
			}
		}

		ksort($out, SORT_STRING | SORT_FLAG_CASE);

		return $out;
	}

	public static function advice() {
		return [
			'filter' => ['/*?filter=', '/*&filter='],
			'sort' => ['/*?sort=', '/*&sort=', '/*?order=', '/*&order=', '/*?limit=', '/*&limit='],
			'search' => ['/*route=product/search', '/*?search=', '/*&search='],
			'cart' => ['/*route=checkout/', '/*route=account/', '/*route=product/compare']
		];
	}

	public function addresses() {
		$kept = json_decode((string) $this->core->setting('addresses'), true);
		$all = array_keys(self::advice());

		return is_array($kept) ? array_values(array_intersect($all, $kept)) : $all;
	}

	// ---- robots.txt ----

	public function text() {
		$lines = [self::BEGIN, '# Bots may ignore this.'];
		$away = array_keys($this->choices());

		if ($away) {
			foreach ($away as $name) {
				$lines[] = 'User-agent: ' . $name;
			}

			$lines[] = 'Disallow: /';
			$lines[] = '';
		}

		$paths = [];

		foreach (self::advice() as $id => $list) {
			if (in_array($id, $this->addresses(), true)) {
				$paths = array_merge($paths, $list);
			}
		}

		if ($paths) {
			$lines[] = 'User-agent: *';

			foreach ($paths as $path) {
				$lines[] = 'Disallow: ' . $path;
			}
		}

		$lines[] = self::END;

		return implode("\n", $lines) . "\n";
	}

	// The folder of the store. robots.txt counts only at the top of an address.
	public function path() {
		return rtrim(str_replace('\\', '/', dirname(rtrim(str_replace('\\', '/', DIR_SYSTEM), '/'))), '/') .
			'/robots.txt';
	}

	public function top() {
		return rtrim((string) parse_url($this->core->base(), PHP_URL_PATH), '/') === '';
	}

	private function read() {
		$path = $this->path();
		clearstatcache();

		if (!file_exists($path) && !is_link($path)) {
			return ['there' => false, 'text' => ''];
		}

		$text = is_file($path) && !is_link($path) && filesize($path) <= 512000 ? @file_get_contents($path) : false;

		return ['there' => true, 'text' => $text];
	}

	// What stands in the way of writing, or ''. It writes a new file, or between its own two lines, and nowhere else.
	public function state() {
		$now = $this->read();
		$undo = $this->core->data('robots', []);
		$mark = $now['there'] && is_string($now['text']) ? sha1($now['text']) : '';
		$part = $this->between($now['text']);
		$why = '';

		if (!$this->top()) {
			$why = 'folder';
		} elseif ($now['there'] && !is_string($now['text'])) {
			$why = 'unreadable';
		} elseif ($now['there'] && $part === null) {
			$why = 'foreign';
		} elseif ($now['there'] ? !is_writable($this->path()) : !is_writable(dirname($this->path()))) {
			$why = 'locked';
		}

		return [
			'text' => $this->text(),
			'there' => $now['there'],
			'why' => $why,
			'mark' => $mark,
			'written' => $part !== null && $now['there'] && $part === $this->text(),
			'undo' => isset($undo['after']) && $now['there'] && $undo['after'] === $mark ? (string) $undo['at'] : '',
			'file' => is_string($now['text'])
				? mb_substr(Webguard_Watch_Studio::text($now['text']), 0, 20000, 'UTF-8')
				: '',
			'stores' => (int) $this->db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'store`')->row['n'] + 1
		];
	}

	// The part between the two lines, both with it, or null where there is not exactly one.
	private function between($text) {
		if (!is_string($text) || substr_count($text, self::BEGIN) !== 1 || substr_count($text, self::END) !== 1) {
			return null;
		}

		return preg_match(
			'/^' . preg_quote(self::BEGIN, '/') . '\r?\n.*?^' . preg_quote(self::END, '/') . '[ \t]*(\r?\n|\z)/ms',
			$text,
			$m
		)
			? $m[0]
			: null;
	}

	private function put($text) {
		$path = $this->path();
		$part = $path . '.' . bin2hex(random_bytes(4)) . '.part';

		if (@file_put_contents($part, $text) !== strlen($text) || @file_get_contents($part) !== $text) {
			@unlink($part);

			return false;
		}

		@chmod($part, 0644);

		if (!@rename($part, $path)) {
			@unlink($part);

			return false;
		}

		clearstatcache();

		return @file_get_contents($path) === $text;
	}

	// $mark says which file the owner saw. Another one is left alone.
	public function write($mark) {
		$state = $this->state();

		if ($state['why'] !== '') {
			return 'error_robots';
		}

		if ($state['mark'] !== $mark) {
			return 'error_changed';
		}

		$now = $this->read();
		$new = $this->text();

		if ($now['there']) {
			$part = $this->between($now['text']);
			$at = strpos($now['text'], $part);
			$new = substr($now['text'], 0, $at) . $new . substr($now['text'], $at + strlen($part));
		}

		// The copy to go back to is kept before anything is written.
		$kept = $this->core->data('robots', []);
		$this->core->keep('robots', [
			'at' => date('Y-m-d H:i:s'),
			'there' => $now['there'],
			'before' => base64_encode((string) $now['text']),
			'after' => sha1($new)
		]);

		if (!$this->put($new)) {
			$this->core->keep('robots', $kept);

			return 'error_robots';
		}

		return '';
	}

	public function undo() {
		$kept = $this->core->data('robots', []);
		$state = $this->state();

		if ($state['undo'] === '' || !isset($kept['before'])) {
			return 'error_changed';
		}

		$before = (string) base64_decode($kept['before'], true);
		$done = $kept['there'] ? $this->put($before) : @unlink($this->path());

		if (!$done) {
			return 'error_robots';
		}

		$this->core->keep('robots', []);

		return '';
	}
}
