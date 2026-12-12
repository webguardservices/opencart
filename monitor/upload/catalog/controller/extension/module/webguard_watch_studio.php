<?php
/**
 * Watch Studio in the storefront: counts each request once, looks for the signs of a break-in, notes pages that are not
 * there and redirects visitors, and the address a hosting account may call.
 * Nothing here can break a page: it catches everything and prints nothing.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardWatchStudio extends Controller {
	// Before the first controller of a request. It takes itself off, so it runs once.
	public function note(&$route = '', &$data = []) {
		$this->event->unregister('controller/*/before', 'extension/module/webguard_watch_studio/note');

		try {
			if (class_exists('Webguard_Watch_Studio')) {
				Webguard_Watch_Studio::quietly(function () {
					$watch = new Webguard_Watch_Studio($this->registry);
					$watch->begin();
					$guard = new Webguard_Watch_Studio_Guard($this->registry);
					$guard->watch('catalog');
				});
			}
		} catch (\Throwable $problem) {
			// The page goes on.
		}
	}

	// Before the page "not found" is made.
	public function lost(&$route = '', &$data = []) {
		$method = isset($this->request->server['REQUEST_METHOD']) ? $this->request->server['REQUEST_METHOD'] : '';

		if ($method !== 'GET' && $method !== 'HEAD') {
			return;
		}

		$target = '';

		try {
			$target = Webguard_Watch_Studio::quietly(function () use ($method) {
				$watch = new Webguard_Watch_Studio($this->registry);

				if (!$watch->setting('status') || !$watch->part('lost') || $watch->active('log')) {
					return '';
				}

				$pages = new Webguard_Watch_Studio_Pages($this->registry);
				$path = $pages->asked();
				$target = $pages->redirect($path);

				if ($target === '' && $method === 'GET') {
					$pages->lost(
						$path,
						isset($this->request->server['HTTP_REFERER']) &&
						is_string($this->request->server['HTTP_REFERER'])
							? html_entity_decode($this->request->server['HTTP_REFERER'], ENT_QUOTES, 'UTF-8')
							: ''
					);
				}

				return $target;
			});
		} catch (\Throwable $problem) {
			return;
		}

		if ($target !== '') {
			$this->response->redirect($target, 301);
		}
	}

	// A few lines of script that report an error of the page itself. Nothing else is read from the browser.
	public function script(&$route = '', &$data = [], &$output = '') {
		try {
			$watch = new Webguard_Watch_Studio($this->registry);

			if (
				!is_string($output) ||
				!$watch->setting('status') ||
				!$watch->part('browser', false) ||
				$watch->active('log')
			) {
				return;
			}

			$position = stripos($output, '</head>');

			if ($position === false) {
				return;
			}

			$url = json_encode(
				str_replace('&amp;', '&', $this->url->link(Webguard_Watch_Studio::ROUTE . '/browser', '', true)),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			);
			$script =
				'<script>(function(){var n=0;window.addEventListener("error",function(e){if(!e.message||n++>4)return;try{navigator.sendBeacon(' .
				$url .
				',JSON.stringify({text:String(e.message),file:String(e.filename||""),line:e.lineno||0,page:location.pathname}))}catch(x){}})})();</script>';
			$output = substr($output, 0, $position) . $script . substr($output, $position);
		} catch (\Throwable $problem) {
			// The page goes on.
		}
	}

	public function browser() {
		try {
			$watch = new Webguard_Watch_Studio($this->registry);
			// Only a page of this store reports here. Other websites cannot make a visitor's browser do it.
			$plain = function ($host) {
				return preg_replace('/^www\./', '', strtolower((string) $host));
			};
			$origin =
				isset($this->request->server['HTTP_ORIGIN']) && is_string($this->request->server['HTTP_ORIGIN'])
					? $this->request->server['HTTP_ORIGIN']
					: '';

			if (
				$origin !== '' &&
				$plain(parse_url($origin, PHP_URL_HOST)) !== $plain(parse_url($watch->base(), PHP_URL_HOST))
			) {
				throw new \Exception('Another website');
			}

			$length = isset($this->request->server['CONTENT_LENGTH'])
				? (int) $this->request->server['CONTENT_LENGTH']
				: 0;

			if (
				$this->request->server['REQUEST_METHOD'] === 'POST' &&
				$watch->setting('status') &&
				$watch->part('browser', false) &&
				$length > 0 &&
				$length <= 4096
			) {
				$in = json_decode((string) file_get_contents('php://input', false, null, 0, 4096), true);

				if (is_array($in)) {
					Webguard_Watch_Studio::quietly(function () use ($in) {
						$pages = new Webguard_Watch_Studio_Pages($this->registry);
						$pages->browser($in);
					});
				}
			}
		} catch (\Throwable $problem) {
			// Nothing to tell the visitor.
		}

		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 204 No Content');
		$this->response->setOutput('');
	}

	// The address in an email that mutes one thing for a week. Opening it changes nothing, its button does.
	public function mute() {
		$get = function ($key) {
			return isset($this->request->get[$key]) && is_string($this->request->get[$key])
				? $this->request->get[$key]
				: '';
		};
		$watch = new Webguard_Watch_Studio($this->registry);
		$topic = $get('topic');
		$day = $get('day');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->addHeader('Referrer-Policy: no-referrer');
		$this->response->addHeader('X-Frame-Options: DENY');

		if (
			strlen((string) $watch->setting('cron')) !== 32 ||
			!in_array($topic, Webguard_Watch_Studio::alerts(), true) ||
			!preg_match('/^\d{8}$/D', $day) ||
			$day < date('Ymd') ||
			!hash_equals($watch->sign($topic, $day), $get('sign'))
		) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			$this->response->setOutput('Not found');

			return;
		}

		$done = false;

		try {
			if ($this->request->server['REQUEST_METHOD'] === 'POST') {
				$watch->mute($topic, 'week', 0);
				$done = true;
			}
		} catch (\Throwable $problem) {
			$done = false;
		}

		$text = $done
			? 'Muted for 7 days. It can be changed in your admin under Monitor.'
			: 'No emails about ' . Webguard_Watch_Studio::label($topic) . ' for 7 days?';
		$this->response->setOutput(
			'<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Monitor</title><style>body{font:17px/1.5 system-ui,sans-serif;max-width:440px;margin:12vh auto;padding:0 20px;color:#1b2620}button{font:inherit;font-weight:600;padding:10px 20px;border:0;border-radius:8px;background:#1d6a3f;color:#fff}</style></head><body><p>' .
				$text .
				'</p>' .
				($done ? '' : '<form method="post"><button type="submit">Mute for 7 days</button></form>') .
				'</body></html>'
		);
	}

	public function index() {
		$key =
			isset($this->request->get['key']) && is_string($this->request->get['key'])
				? $this->request->get['key']
				: '';
		$watch = new Webguard_Watch_Studio($this->registry);
		$own = (string) $watch->setting('cron');
		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->addHeader('Cache-Control: no-store');

		if (strlen($own) !== 32 || !hash_equals($own, $key)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			$this->response->setOutput('Not found');

			return;
		}

		if (!$watch->setting('status')) {
			$this->response->setOutput('Switched off');

			return;
		}

		try {
			$this->response->setOutput(
				Webguard_Watch_Studio::quietly(function () use ($watch) {
					$errors = new Webguard_Watch_Studio_Errors($this->registry);
					$errors->collect(5);
					$new = $watch->check();
					$guard = new Webguard_Watch_Studio_Guard($this->registry);
					$guard->slice(2.0);
					$done = $errors->tidy();

					return 'New alerts: ' . $new . "\nPacked " . $done['packed'] . ', removed ' . $done['removed'];
				})
			);
		} catch (\Throwable $problem) {
			$this->response->setOutput('Monitor could not work. Open its page in the admin.');
		}
	}
}
