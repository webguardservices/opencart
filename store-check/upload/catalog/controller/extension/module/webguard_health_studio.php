<?php
/**
 * Health Studio in the storefront: a small piece of the weekly look after a page is sent, and lighter pictures.
 * Both are off at first. Nothing here can stop or change a page when something goes wrong.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardHealthStudio extends Controller {
	// Before the first controller of a request. It takes itself off, so it runs once.
	public function note(&$route = '', &$data = []) {
		$this->event->unregister('controller/*/before', 'extension/module/webguard_health_studio/note');

		if (PHP_SAPI === 'cli' || !class_exists('Webguard_Health_Studio')) {
			return;
		}

		$registry = $this->registry;

		register_shutdown_function(function () use ($registry) {
			set_error_handler(function () {
				return true;
			});

			try {
				// The shopper has the whole page before anything is looked at.
				if (function_exists('fastcgi_finish_request')) {
					fastcgi_finish_request();
				}

				$health = new Webguard_Health_Studio($registry);
				$health->traffic();
			} catch (\Throwable $problem) {
				// Looking must never get in the way of the store.
			}

			restore_error_handler();
		});
	}

	// After OpenCart has made its smaller copy of a picture.
	public function picture(&$route = '', &$args = [], &$output = null) {
		try {
			if (
				$this->config->get('module_webguard_health_studio_lighter') &&
				class_exists('Webguard_Health_Studio_Pictures')
			) {
				$accept = isset($this->request->server['HTTP_ACCEPT'])
					? (string) $this->request->server['HTTP_ACCEPT']
					: '';
				$better = Webguard_Health_Studio_Pictures::swap($args, $output, $accept);

				if ($better !== null) {
					$output = $better;
				}
			}
		} catch (\Throwable $problem) {
			// The page keeps the picture it had.
		}
	}
}
