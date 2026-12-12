<?php
/**
 * Mail Studio in the storefront: the sign-up block, the pages behind the links in an email, and sending in small portions.
 * Nothing here can break a page of the store: what goes wrong is caught, and nothing is printed.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardMailStudio extends Controller {
	private function studio() {
		return new Webguard_Mail_Studio($this->registry);
	}

	private function get($key) {
		return isset($this->request->get[$key]) && is_string($this->request->get[$key])
			? $this->request->get[$key]
			: '';
	}

	private function post($key) {
		return isset($this->request->post[$key]) && is_string($this->request->post[$key])
			? html_entity_decode($this->request->post[$key], ENT_QUOTES, 'UTF-8')
			: '';
	}

	private function method() {
		return isset($this->request->server['REQUEST_METHOD']) ? $this->request->server['REQUEST_METHOD'] : '';
	}

	// The address the hosting account calls.
	public function index() {
		$studio = $this->studio();
		$own = (string) $studio->setting('cron');
		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->addHeader('Cache-Control: no-store');

		if (strlen($own) !== 32 || !hash_equals($own, $this->get('key'))) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			$this->response->setOutput('Not found');

			return;
		}

		try {
			$done = Webguard_Mail_Studio::quietly(function () {
				$post = new Webguard_Mail_Studio_Post($this->registry);

				return $post->work(25, 'cron');
			});
			$this->response->setOutput(
				$done['busy']
					? 'Busy'
					: ($done['hold'] !== ''
						? 'On hold. Open Email in the admin.'
						: (isset($done['reading'])
							? 'Reading the store, ' . $done['reading'] . '%'
							: 'Sent ' . $done['sent'] . ', failed ' . $done['failed']))
			);
		} catch (\Throwable $problem) {
			$this->response->setOutput('Email could not work. Open its page in the admin.');
		}
	}

	// Before the first controller of a request. It takes itself off, so it runs once. A portion goes out after the page
	// was sent, and only where PHP can end a page first. Elsewhere the hosting account does it.
	public function note(&$route = '', &$data = []) {
		$this->event->unregister('controller/*/before', 'extension/module/webguard_mail_studio/note');

		try {
			$end = function_exists('fastcgi_finish_request')
				? 'fastcgi_finish_request'
				: (function_exists('litespeed_finish_request')
					? 'litespeed_finish_request'
					: '');

			if (
				$end === '' ||
				!class_exists('Webguard_Mail_Studio') ||
				!$this->config->get('module_webguard_mail_studio_status') ||
				!$this->config->get('module_webguard_mail_studio_traffic')
			) {
				return;
			}

			$registry = $this->registry;
			register_shutdown_function(function () use ($registry, $end) {
				set_error_handler(function () {
					return true;
				});

				try {
					$studio = new Webguard_Mail_Studio($registry);
					$end();

					if ($studio->due('shop', 120)) {
						$post = new Webguard_Mail_Studio_Post($registry);
						$post->work(8, 'shop');
					}
				} catch (\Throwable $problem) {
					// The page is long out.
				}

				restore_error_handler();
			});
		} catch (\Throwable $problem) {
			// The page goes on.
		}
	}

	// Puts the block above the footer.
	public function block(&$route = '', &$data = [], &$output = '') {
		try {
			$studio = $this->studio();

			if (!$studio->setting('status') || !$studio->setting('block') || !is_string($output)) {
				return;
			}

			$position = stripos($output, '<footer');

			if ($position === false) {
				return;
			}

			$language = new Language(
				!empty($this->session->data['language'])
					? $this->session->data['language']
					: $this->config->get('config_language')
			);
			$language->load(Webguard_Mail_Studio::ROUTE);
			$color = (string) $studio->setting('color');
			$color = preg_match('/^#[0-9a-f]{6}$/iD', $color) ? $color : '#1d6a3f';
			$light =
				hexdec(substr($color, 1, 2)) * 0.299 +
					hexdec(substr($color, 3, 2)) * 0.587 +
					hexdec(substr($color, 5, 2)) * 0.114 >
				160;
			$view = [
				'title' => htmlspecialchars((string) $studio->setting('title'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
				'text' => htmlspecialchars((string) $studio->setting('text'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
				'button' => htmlspecialchars((string) $studio->setting('button'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
				'color' => $color,
				'ink' => $light ? '#111111' : '#ffffff',
				'email' => $language->get('text_email'),
				'action' => $this->url->link(Webguard_Mail_Studio::ROUTE . '/subscribe', '', true),
				'page' => ''
			];
			$output =
				substr($output, 0, $position) .
				$this->load->view('extension/module/webguard_mail_studio', $view) .
				substr($output, $position);
		} catch (\Throwable $problem) {
			// The page stays as it was.
		}
	}

	private function page($title, $text, $action = '', $button = '', $reasons = []) {
		$this->load->language(Webguard_Mail_Studio::ROUTE);
		$title = $this->language->get($title);
		$this->document->setTitle($title);
		$this->document->addLink($this->url->link('common/home', '', true), 'canonical');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->addHeader('Referrer-Policy: no-referrer');
		$this->response->addHeader('Cache-Control: no-store');
		$data = [
			'page' => $title,
			'text' => $this->language->get($text),
			'action' => $action,
			'button' => $button !== '' ? $this->language->get($button) : '',
			'title' => '',
			'color' => '',
			'reason' => $this->language->get('text_reason'),
			'reasons' => []
		];

		foreach ($reasons as $reason) {
			$data['reasons'][$reason] = $this->language->get('reason_' . $reason);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/webguard_mail_studio', $data));
	}

	public function subscribe() {
		if ($this->method() !== 'POST') {
			$this->response->redirect($this->url->link('common/home', '', true));

			return;
		}

		try {
			// A person does not see this field. A program fills it in.
			$ok =
				$this->post('website') !== '' ||
				Webguard_Mail_Studio::quietly(function () {
					return $this->studio()->ask(
						$this->post('email'),
						$this->post('name'),
						isset($this->request->server['REMOTE_ADDR']) ? $this->request->server['REMOTE_ADDR'] : ''
					);
				});
			$this->page($ok ? 'text_look' : 'text_wrong', $ok ? 'text_look_text' : 'text_wrong_text');
		} catch (\Throwable $problem) {
			$this->page('text_wrong', 'error_busy');
		}
	}

	// A link alone changes nothing, because mail programs open links on their own. The person presses a button.
	// A mail program that offers its own button sends what the button here sends.
	private function decide($what, $words, $reasons) {
		try {
			$state = Webguard_Mail_Studio::quietly(function () use ($what, $reasons) {
				$row = $this->studio()->byToken($this->get('t'));

				if (!$row || $this->method() !== 'POST') {
					return $row ? 'ask' : 'old';
				}

				if ($what === 'leave') {
					$reason = $this->post('reason');
					$this->studio()->leave($row, in_array($reason, $reasons, true) ? $reason : '');

					return 'done';
				}

				$this->studio()->confirm($row);
				$row = $this->studio()->byToken($this->get('t'));

				// An old link does not bring back somebody who left.
				return $row && $row['status'] === 'active' ? 'done' : 'old';
			});
		} catch (\Throwable $problem) {
			$state = 'busy';
		}

		if ($state === 'ask') {
			$this->page(
				$words[0],
				$words[0] . '_text',
				$this->url->link(Webguard_Mail_Studio::ROUTE . '/' . $what, 't=' . $this->get('t'), true),
				$words[1],
				$reasons
			);
		} else {
			$this->page(
				$state === 'old' ? 'text_old' : $words[$state === 'done' ? 2 : 0],
				$state === 'old' ? 'text_old_text' : ($state === 'done' ? $words[2] . '_text' : 'error_busy')
			);
		}
	}

	public function confirm() {
		$this->decide('confirm', ['text_confirm', 'button_confirm', 'text_confirmed'], []);
	}

	public function leave() {
		$this->decide('leave', ['text_leave', 'button_leave', 'text_left'], ['many', 'bored', 'never', 'other']);
	}

	// The way back to the cart. It signs nobody in and puts nothing anywhere.
	public function back() {
		if (!$this->customer->isLogged()) {
			$this->session->data['redirect'] = $this->url->link('checkout/cart', '', true);
			$this->response->redirect($this->url->link('account/login', '', true));
		}

		$this->response->redirect($this->url->link('checkout/cart', '', true));
	}

	// Emails of version 0.1 carried these two. Nothing is counted any more, and the links still lead where they led.
	public function open() {
		$this->response->addHeader('Content-Type: image/gif');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
	}

	public function click() {
		$to = '';

		try {
			$token = $this->get('t');
			$row = !preg_match('/^[a-f0-9]{32}$/D', $token)
				? []
				: Webguard_Mail_Studio::quietly(function () use ($token) {
					return $this->db->query(
						'SELECT c.body FROM ' .
							$this->studio()->table('send') .
							' s JOIN ' .
							$this->studio()->table('campaign') .
							" c ON (c.campaign_id = s.campaign_id) WHERE s.token = '" .
							$token .
							"' AND s.status = 'sent'"
					)->row;
				});

			if ($row) {
				$letter = new Webguard_Mail_Studio_Letter($this->registry);
				$links = $letter->links(Webguard_Mail_Studio_Letter::normal(json_decode($row['body'], true)));
				$n = (int) $this->get('n');
				$to = isset($links[$n]) ? $links[$n] : '';
			}
		} catch (\Throwable $problem) {
			$to = '';
		}

		$this->response->redirect($to !== '' ? $to : $this->url->link('common/home', '', true));
	}
}
