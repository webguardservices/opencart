<?php
/**
 * Health Studio: the connection to a WebGuard account, which only the store owner switches on.
 * Until then nothing is sent anywhere. Once connected, a summary of the findings goes out once a day:
 * the code, level, title and count of each finding, and the version. Never customers, orders or addresses.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Health_Studio_Connect {
	const SITE = 'https://webguardservices.com';
	const PRODUCT = 'store-check';
	const DAY = 82800;

	private $registry;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	// The website. A different one only for tests, set in the store's config.php.
	public static function site() {
		return defined('WEBGUARD_CONNECT_URL') ? rtrim(WEBGUARD_CONNECT_URL, '/') : self::SITE;
	}

	// The database's clock, as everywhere in this tool. $seconds moves it.
	public function now($seconds = 0) {
		return $this->registry
			->get('db')
			->query('SELECT DATE_FORMAT(NOW() + INTERVAL ' . (int) $seconds . " SECOND, '%Y-%m-%d %H:%i:%s') AS t")->row['t'];
	}

	// A time of the database as UTC for the website.
	public function utc($at) {
		$row = $this->registry
			->get('db')
			->query(
				"SELECT DATE_FORMAT('" .
					$this->registry->get('db')->escape($at) .
					"' - INTERVAL TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) SECOND, '%Y-%m-%dT%H:%i:%sZ') AS t"
			)->row;

		return $row && $row['t'] ? $row['t'] : '';
	}

	private function setting($key) {
		$value = $this->registry->get('config')->get(Webguard_Health_Studio::CODE . '_connect_' . $key);

		return $value === null ? '' : (string) $value;
	}

	public function state() {
		$waiting = $this->setting('pair_id') !== '' && $this->setting('pair_until') > $this->now();

		return [
			'connected' => $this->setting('key') !== '',
			'waiting' => $waiting,
			'code' => $waiting ? $this->setting('pair_code') : '',
			'since' => $this->setting('since'),
			'sent' => $this->setting('sent'),
			'problem' => $this->setting('problem'),
			'site' => self::site()
		];
	}

	// Asks the website for a pairing. The owner approves it there.
	public function start($store, $version) {
		list($status, $out) = $this->call('POST', '/api/stores/pair', [
			'store' => $store,
			'product' => self::PRODUCT,
			'version' => $version
		]);

		// Only a page of the WebGuard website is opened for the owner.
		$approve = isset($out['approve']) ? (string) $out['approve'] : '';

		if (
			$status !== 200 ||
			empty($out['id']) ||
			empty($out['poll']) ||
			empty($out['code']) ||
			strpos($approve, self::site() . '/connect/store#') !== 0
		) {
			return ['error' => isset($out['error']) ? (string) $out['error'] : ''];
		}

		return [
			'save' => [
				'pair_id' => (string) $out['id'],
				'pair_secret' => (string) $out['poll'],
				'pair_code' => (string) $out['code'],
				'pair_until' => $this->now(60 * (int) $out['minutes'])
			],
			'approve' => $approve
		];
	}

	// Whether the owner approved. Gives the store key once.
	public function poll() {
		if ($this->setting('pair_id') === '') {
			return ['status' => 'none'];
		}

		list($status, $out) = $this->call('POST', '/api/stores/pair/poll', [
			'id' => $this->setting('pair_id'),
			'poll' => $this->setting('pair_secret')
		]);

		if ($status === 200 && isset($out['status']) && $out['status'] === 'connected' && !empty($out['key'])) {
			return ['status' => 'connected', 'key' => (string) $out['key']];
		}

		// Busy or out of reach for a moment: still waiting. The pairing itself ends after 15 minutes.
		if (($status === 200 && isset($out['status']) && $out['status'] === 'pending') || $status === 429 || $status === 0 || $status >= 500) {
			return ['status' => 'pending'];
		}

		return ['status' => 'expired'];
	}

	// One summary. $findings as Health Studio lists them for the person who is signed in.
	public function send($findings, $version, $at) {
		list($status, $out) = $this->call(
			'POST',
			'/api/stores/connection',
			['report' => ['v' => 1, 'product' => self::PRODUCT, 'version' => $version, 'at' => $at, 'findings' => $findings]],
			$this->setting('key')
		);

		return ['status' => $status, 'error' => isset($out['error']) ? (string) $out['error'] : ''];
	}

	public function disconnect() {
		list($status) = $this->call('DELETE', '/api/stores/connection', null, $this->setting('key'));

		return $status;
	}

	public function due() {
		return $this->setting('key') !== '' && $this->setting('sent') < $this->now(-self::DAY);
	}

	private function call($method, $path, $body, $key = '') {
		$headers = ['Accept: application/json', 'User-Agent: WebGuard-Store-Check'];

		if ($body !== null) {
			$headers[] = 'Content-Type: application/json';
		}

		if ($key !== '') {
			$headers[] = 'Authorization: Bearer ' . $key;
		}

		$json = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		$url = self::site() . $path;

		if (function_exists('curl_init')) {
			$curl = curl_init($url);
			curl_setopt_array($curl, [
				CURLOPT_CUSTOMREQUEST => $method,
				CURLOPT_HTTPHEADER => $headers,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 5,
				CURLOPT_TIMEOUT => 15,
				CURLOPT_FOLLOWLOCATION => false
			]);

			if ($body !== null) {
				curl_setopt($curl, CURLOPT_POSTFIELDS, $json);
			}

			$text = curl_exec($curl);
			$status = $text === false ? 0 : (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
			// Closing by hand is needed before PHP 8.0 and out of date from 8.5.
			if (PHP_VERSION_ID < 80000) {
				curl_close($curl);
			}
		} else {
			$context = stream_context_create([
				'http' => [
					'method' => $method,
					'header' => implode("\r\n", $headers),
					'content' => $json,
					'timeout' => 15,
					'ignore_errors' => true,
					'follow_location' => 0
				]
			]);
			$text = @file_get_contents($url, false, $context);
			$status = 0;
			// PHP 8.4 and later give the headers by a function. Before, only by a variable that 8.5 marks as out of date.
			$vars = get_defined_vars();
			$head = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : (isset($vars['http_response_header']) ? $vars['http_response_header'] : null);

			if (isset($head[0]) && preg_match('/\s(\d{3})\s?/', $head[0], $m)) {
				$status = (int) $m[1];
			}
		}

		$out = is_string($text) ? json_decode($text, true) : null;

		return [$status, is_array($out) ? $out : []];
	}
}
