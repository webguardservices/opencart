<?php
/**
 * Mail Studio: can the store's email arrive? It took this over from Mail Check.
 * It reads the mail settings and asks the name service of this server about the domain the store sends from.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Delivery {
	private static $companies = [
		'gmail' => [['gmail.com', 'googlemail.com'], ['gmail.', 'google.', 'googlemail.']],
		'yahoo' => [
			[
				'yahoo.com',
				'yahoo.co.uk',
				'yahoo.fr',
				'yahoo.de',
				'yahoo.es',
				'yahoo.it',
				'yahoo.ca',
				'yahoo.com.au',
				'yahoo.co.in',
				'ymail.com',
				'rocketmail.com'
			],
			['yahoo.']
		],
		'outlook' => [
			['outlook.com', 'hotmail.com', 'hotmail.co.uk', 'hotmail.fr', 'live.com', 'live.co.uk', 'msn.com'],
			['outlook.', 'office365.', 'hotmail.', 'live.']
		],
		'icloud' => [['icloud.com', 'me.com', 'mac.com'], ['me.com', 'icloud.']],
		'aol' => [['aol.com'], ['aol.']],
		'gmx' => [['gmx.com', 'gmx.net', 'gmx.de', 'web.de'], ['gmx.', 'web.de']],
		'proton' => [['proton.me', 'protonmail.com'], ['proton']],
		'yandex' => [['yandex.ru', 'yandex.com', 'ya.ru'], ['yandex.']],
		'mailru' => [['mail.ru', 'inbox.ru', 'list.ru', 'bk.ru'], ['mail.ru']],
		'zoho' => [['zohomail.com'], ['zoho.']],
		'qq' => [['qq.com', '163.com', '126.com'], ['qq.com', '163.com', '126.com']]
	];

	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// The password is never read here, only whether there is one.
	public function settings() {
		$engine = (string) $this->config->get('config_mail_engine');
		$alerts = $this->config->get('config_mail_alert');

		return [
			'engine' => $engine !== '' ? $engine : 'mail',
			'from' => trim(Webguard_Mail_Studio::plain((string) $this->config->get('config_email'))),
			'name' => $this->core->store(0)['name'],
			'host' => strtolower((string) parse_url($this->core->base(), PHP_URL_HOST)),
			'smtp' => trim((string) $this->config->get('config_mail_smtp_hostname')),
			'port' => trim((string) $this->config->get('config_mail_smtp_port')),
			'user' => trim((string) $this->config->get('config_mail_smtp_username')) !== '',
			'password' => (string) $this->config->get('config_mail_smtp_password') !== '',
			'alerts' => is_array($alerts) ? $alerts : [],
			'mail' => function_exists('mail'),
			'address' => trim((string) $this->config->get('config_address')) !== ''
		];
	}

	public static function domain($address) {
		return filter_var($address, FILTER_VALIDATE_EMAIL)
			? strtolower(substr($address, strrpos($address, '@') + 1))
			: '';
	}

	public static function company($domain) {
		foreach (self::$companies as $company => $about) {
			if (in_array($domain, $about[0], true)) {
				return $company;
			}
		}

		return '';
	}

	public static function serverOf($host, $company) {
		$host = strtolower(preg_replace('#^[a-z]+://#i', '', $host));

		foreach (isset(self::$companies[$company]) ? self::$companies[$company][1] : [] as $mark) {
			if (strpos($host, $mark) !== false) {
				return true;
			}
		}

		return false;
	}

	// Only the name of the domain is asked for, and only of the name service this server uses anyway.
	public function lookup($domain) {
		$out = [
			'domain' => $domain,
			'at' => time(),
			'known' => false,
			'reserved' => false,
			'txt' => [],
			'dmarc' => [],
			'mx' => false,
			'there' => false
		];

		if ($domain === '' || !function_exists('dns_get_record')) {
			return $out;
		}

		$out['known'] = true;

		// These names are kept for tests and stand for nothing on the internet, so nobody is asked.
		if (preg_match('/(^|\.)(invalid|test|example|localhost)$/D', $domain)) {
			$out['reserved'] = true;

			return $out;
		}

		return Webguard_Mail_Studio::quietly(function () use ($domain, $out) {
			$out['txt'] = $this->texts($domain);
			$out['dmarc'] = [];
			$part = explode('.', $domain);

			// The rule of a domain above it also holds. Stops at the first one that is there.
			while (count($part) >= 2 && $out['dmarc'] !== null && !$out['dmarc']) {
				$out['dmarc'] = $this->texts('_dmarc.' . implode('.', $part));
				array_shift($part);
			}

			$mx = @dns_get_record($domain, DNS_MX);
			$out['mx'] = is_array($mx) ? count($mx) > 0 : null;
			$address = $out['mx'] ? [] : @dns_get_record($domain, DNS_A);
			// Null: not answered, which is something else than not there.
			$out['there'] =
				$out['mx'] || $out['txt'] || (is_array($address) && $address)
					? true
					: ($out['mx'] === null || $out['txt'] === null || !is_array($address)
						? null
						: false);

			return $out;
		});
	}

	// Null when the name service gave no answer.
	private function texts($name) {
		$out = [];
		$records = @dns_get_record($name, DNS_TXT);

		if (!is_array($records)) {
			return null;
		}

		foreach ($records as $record) {
			if (isset($record['txt'])) {
				$out[] = mb_substr(Webguard_Mail_Studio::text($record['txt']), 0, 1000, 'UTF-8');
			} elseif (isset($record['entries']) && is_array($record['entries'])) {
				$out[] = mb_substr(Webguard_Mail_Studio::text(implode('', $record['entries'])), 0, 1000, 'UTF-8');
			}
		}

		return array_slice($out, 0, 50);
	}

	// What the name service said, at most a day old. $look: 0 only what is known, 1 when it is old, 2 in any case.
	public function dns($look) {
		$settings = $this->settings();
		$domain = self::domain($settings['from']);
		$kept = $this->core->data('dns', []);
		$good = isset($kept['domain'], $kept['at'], $kept['reserved']) && $kept['domain'] === $domain;

		if ($domain === '' || self::company($domain) !== '') {
			return null;
		}

		if (
			$look === 2 ||
			($look === 1 && (!$good || time() - (int) $kept['at'] > 86400 || (int) $kept['at'] > time() + 3600))
		) {
			$kept = $this->lookup($domain);
			$this->core->keep('dns', $kept);
			$good = true;
		}

		return $good ? $kept : null;
	}

	private static function belongs($a, $b) {
		$a = preg_replace('/^www\./', '', strtolower($a));
		$b = preg_replace('/^www\./', '', strtolower($b));

		return $a === $b || substr($a, -strlen('.' . $b)) === '.' . $b || substr($b, -strlen('.' . $a)) === '.' . $a;
	}

	// Every finding as (key, level, values). Levels: bad, warn, could, unknown, good. What follows from a setting only perhaps
	// is 'could'. What was not answered is 'unknown' and never counts as missing.
	public static function judge($s, $dns) {
		$out = [];
		$add = function ($key, $level, $values = []) use (&$out) {
			$out[] = ['key' => $key, 'level' => $level, 'values' => $values];
		};
		$from = $s['from'];
		$domain = self::domain($from);

		if ($domain === '') {
			$add('sender_invalid', 'bad', [$from]);
			$add('dns_skipped', 'unknown');
		} else {
			$company = self::company($domain);
			$plain =
				$s['host'] === '' ||
				$s['host'] === 'localhost' ||
				strpos($s['host'], '.') === false ||
				filter_var($s['host'], FILTER_VALIDATE_IP);

			if ($company !== '') {
				if ($s['engine'] === 'smtp' && self::serverOf($s['smtp'], $company)) {
					$add('sender_mailbox_ok', 'good', [$from]);
				} else {
					$add('sender_mailbox', 'could', [$from]);
				}
			} elseif (!$plain && !self::belongs($domain, $s['host'])) {
				$add('sender_other', 'could', [$from, $s['host']]);
			} else {
				$add('sender_ok', 'good', [$from]);
			}

			if ($company !== '') {
				$add('dns_mailbox', 'unknown', [$domain]);
			} elseif ($dns === null || !$dns['known']) {
				$add($dns === null ? 'dns_not_yet' : 'dns_unavailable', 'unknown');
			} elseif (!empty($dns['reserved'])) {
				$add('domain_reserved', 'bad', [$domain]);
			} elseif ($dns['there'] === null) {
				$add('dns_silent', 'unknown', [$domain]);
			} elseif (!$dns['there']) {
				$add('domain_unknown', 'bad', [$domain]);
			} else {
				if ($dns['txt'] === null) {
					$add('spf_silent', 'unknown', [$domain]);
				} else {
					$spf = array_values(
						array_filter(array_map('trim', $dns['txt']), function ($text) {
							return (bool) preg_match('/^v=spf1(\s|$)/i', $text);
						})
					);

					if (!$spf) {
						$add('spf_missing', 'warn', [$domain]);
					} elseif (count($spf) > 1) {
						$add('spf_multiple', 'bad', [$domain, count($spf)]);
					} elseif (preg_match('/(^|\s)\+?all(\s|$)/i', $spf[0])) {
						$add('spf_open', 'bad', [$domain, $spf[0]]);
					} else {
						$add('spf_ok', 'good', [$domain, $spf[0]]);
					}
				}

				if ($dns['dmarc'] === null) {
					$add('dmarc_silent', 'unknown', [$domain]);
				} else {
					$dmarc = array_values(
						array_filter(array_map('trim', $dns['dmarc']), function ($text) {
							return (bool) preg_match('/^v=DMARC1(\s*;|\s|$)/i', $text);
						})
					);
					$add(
						$dmarc ? 'dmarc_ok' : 'dmarc_missing',
						$dmarc ? 'good' : 'warn',
						$dmarc ? [$domain, $dmarc[0]] : [$domain]
					);
				}

				$add(
					$dns['mx'] === null ? 'mx_silent' : ($dns['mx'] ? 'mx_ok' : 'mx_missing'),
					$dns['mx'] === null ? 'unknown' : ($dns['mx'] ? 'good' : 'warn'),
					[$domain]
				);
				$add('dkim', 'unknown', [$domain]);
			}
		}

		if ($s['engine'] === 'smtp') {
			if ($s['smtp'] === '' || $s['port'] === '') {
				$add('smtp_incomplete', 'bad');
			} elseif ($s['user'] && !$s['password']) {
				$add('smtp_no_password', 'could');
			} else {
				$add('smtp_ok', 'good');
			}
		} elseif ($s['engine'] === 'mail') {
			$add($s['mail'] ? 'engine_mail' : 'mail_disabled', $s['mail'] ? 'good' : 'bad');
		} else {
			$add('engine_other', 'unknown', [$s['engine']]);
		}

		$add(
			in_array('order', $s['alerts'], true) ? 'alert_on' : 'alert_off',
			in_array('order', $s['alerts'], true) ? 'good' : 'warn'
		);
		$add($s['address'] ? 'address_ok' : 'address_missing', $s['address'] ? 'good' : 'bad');
		$order = ['bad' => 0, 'warn' => 1, 'could' => 2, 'unknown' => 3, 'good' => 4];
		$at = 0;

		foreach ($out as &$one) {
			$one['at'] = $at++;
		}

		unset($one);
		usort($out, function ($a, $b) use ($order) {
			return $order[$a['level']] === $order[$b['level']]
				? $a['at'] - $b['at']
				: $order[$a['level']] - $order[$b['level']];
		});

		return $out;
	}

	public function findings($look) {
		return self::judge($this->settings(), $this->dns($look));
	}

	// What speaks against sending to a list right now.
	public function warnings() {
		$out = [];

		foreach ($this->findings(0) as $one) {
			if (in_array($one['level'], ['bad', 'warn', 'could'], true) && strpos($one['key'], 'alert_') !== 0) {
				$out[] = $one;
			}
		}

		return $out;
	}
}
