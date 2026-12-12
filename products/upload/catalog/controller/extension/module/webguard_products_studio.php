<?php
/**
 * Products Studio in the storefront: begins and ends planned prices, compares the catalog quietly, and notes stock that
 * orders took. It prints nothing and never stops a page.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardProductsStudio extends Controller {
	private function studio() {
		return class_exists('Webguard_Products_Studio_Log') ? new Webguard_Products_Studio_Log($this->registry) : null;
	}

	// Before the first controller of a request. It takes itself off, so it runs once.
	public function note(&$route = '', &$data = []) {
		$this->event->unregister('controller/*/before', 'extension/module/webguard_products_studio/note');

		$this->quietly(function ($studio) {
			if ($studio->claim(time())) {
				// The page goes out first.
				register_shutdown_function(function () use ($studio) {
					foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $end) {
						if (function_exists($end)) {
							$end();
							break;
						}
					}

					$studio->work();
				});
			}
		});
	}

	// A file that is missing is as quiet as a table that is missing.
	private function quietly($do) {
		set_error_handler(function () {
			return true;
		});

		try {
			$studio = $this->studio();

			if ($studio) {
				$do($studio);
			}
		} catch (\Throwable $e) {
			// The shop goes on.
		}

		restore_error_handler();
	}

	public function orderBefore(&$route = '', &$args = []) {
		$this->order($args, 'outside');
	}

	public function orderAfter(&$route = '', &$args = [], &$output = null) {
		$this->order($args, 'order');
	}

	private function order($args, $source) {
		$this->quietly(function ($studio) use ($args, $source) {
			$ids = [];

			foreach (
				$this->db->query(
					'SELECT DISTINCT product_id FROM `' .
						DB_PREFIX .
						'order_product` WHERE order_id = ' .
						(isset($args[0]) ? (int) $args[0] : 0) .
						' LIMIT 200'
				)->rows
				as $row
			) {
				$ids[] = (int) $row['product_id'];
			}

			$studio->record($ids, $source, [0, ''], 0);
		});
	}

	// The address a hosting account can call, so that plans begin on time without visitors.
	public function index() {
		$key =
			isset($this->request->get['key']) && is_string($this->request->get['key'])
				? $this->request->get['key']
				: '';
		$own = (string) $this->config->get('module_webguard_products_studio_cron');
		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->addHeader('Cache-Control: no-store');
		$studio = $this->studio();

		if (!$studio || strlen($own) !== 32 || !hash_equals($own, $key)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			$this->response->setOutput('Not found');

			return;
		}

		$end = microtime(true) + 20;

		while ($studio->work(200, 500) && microtime(true) < $end) {
			continue;
		}

		$this->response->setOutput('Done');
	}
}
