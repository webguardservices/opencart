<?php
/**
 * SEO Studio in the storefront: leads old addresses to their pages, writes tags the owner switched on, and gives the sitemap.
 * Nothing here can break a page: it catches everything and prints nothing. Each event is in the store only while it is needed.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardSeoStudio extends Controller {
	private static $seen = [];

	// Before the page "not found" is made.
	public function lead(&$route = '', &$data = []) {
		$method = isset($this->request->server['REQUEST_METHOD']) ? $this->request->server['REQUEST_METHOD'] : '';

		if (
			($method !== 'GET' && $method !== 'HEAD') ||
			!isset($this->request->get['_route_']) ||
			!is_string($this->request->get['_route_']) ||
			!class_exists('Webguard_Seo_Studio')
		) {
			return;
		}

		$target = Webguard_Seo_Studio::quiet(function () {
			$seo = new Webguard_Seo_Studio($this->registry);
			$path = $seo->addresses()->lead(html_entity_decode($this->request->get['_route_'], ENT_QUOTES, 'UTF-8'));

			if ($path === '') {
				return '';
			}

			$secure =
				isset($this->request->server['HTTPS']) &&
				$this->request->server['HTTPS'] &&
				$this->request->server['HTTPS'] !== 'off';
			$uri = isset($this->request->server['REQUEST_URI'])
				? html_entity_decode((string) $this->request->server['REQUEST_URI'], ENT_QUOTES, 'UTF-8')
				: '';
			$more = [];
			parse_str((string) parse_url('http://x' . $uri, PHP_URL_QUERY), $more);
			unset($more['_route_'], $more['route']);

			return rtrim((string) $this->config->get($secure ? 'config_ssl' : 'config_url'), '/') .
				'/' .
				implode('/', array_map('rawurlencode', explode('/', $path))) .
				($more ? '?' . http_build_query($more, '', '&') : '');
		});

		if (is_string($target) && $target !== '') {
			// A browser keeps a 301 for ever. Asked each time, an address that is put back later does not run in a circle.
			if (!headers_sent()) {
				header('Cache-Control: no-cache');
			}

			$this->response->redirect($target, 301);
		}
	}

	// What the page's template is given.
	public function note(&$route = '', &$data = [], &$code = '') {
		if (
			is_array($data) &&
			class_exists('Webguard_Seo_Studio') &&
			class_exists('Webguard_Seo_Studio_Tags') &&
			in_array($route, Webguard_Seo_Studio_Tags::pages(), true)
		) {
			self::$seen[$route] = array_intersect_key(
				$data,
				array_flip(['heading_title', 'breadcrumbs', 'price', 'special', 'popup', 'thumb', 'images'])
			);
		}
	}

	// After the whole page is made.
	public function write(&$route = '', &$data = [], &$output = null) {
		// Only whole pages that were asked for. What a form or a script of the theme asks for stays as it is.
		$method = isset($this->request->server['REQUEST_METHOD']) ? $this->request->server['REQUEST_METHOD'] : '';

		if (
			($method !== 'GET' && $method !== 'HEAD') ||
			!empty($this->request->server['HTTP_X_REQUESTED_WITH']) ||
			!class_exists('Webguard_Seo_Studio')
		) {
			return;
		}

		$page = Webguard_Seo_Studio::quiet(function () use ($route) {
			$html = $this->response->getOutput();
			$pages = Webguard_Seo_Studio_Tags::pages();
			$want = [];

			foreach (Webguard_Seo_Studio_Tags::groups() as $group) {
				if ((int) $this->config->get(Webguard_Seo_Studio::CODE . '_tag_' . $group)) {
					$want[] = $group;
				}
			}

			if (
				!$want ||
				!isset($pages[$route]) ||
				!is_string($html) ||
				strlen($html) > 4000000 ||
				!preg_match('/^(\xEF\xBB\xBF)?\s*</', $html) ||
				stripos($html, '</head>') === false
			) {
				return '';
			}

			$view = isset(self::$seen[$pages[$route]]) ? self::$seen[$pages[$route]] : null;

			// A product or category that is not there shows another page.
			if ($route !== 'common/home' && $view === null) {
				return '';
			}

			$tags = new Webguard_Seo_Studio_Tags($this->registry);
			[$lines] = $tags->build($route, $view, $html, $want);

			return $lines ? Webguard_Seo_Studio_Tags::put($html, $lines) : '';
		});

		if (is_string($page) && $page !== '') {
			$this->response->setOutput($page);
		}
	}

	private function lost() {
		$this->response->addHeader(
			(isset($this->request->server['SERVER_PROTOCOL'])
				? $this->request->server['SERVER_PROTOCOL']
				: 'HTTP/1.1') . ' 404 Not Found'
		);
		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->setOutput('Not found');
	}

	public function sitemap() {
		$name =
			isset($this->request->get['part']) && is_string($this->request->get['part'])
				? $this->request->get['part']
				: '';
		$text =
			class_exists('Webguard_Seo_Studio') && (int) $this->config->get(Webguard_Seo_Studio::CODE . '_sitemap')
				? Webguard_Seo_Studio::quiet(function () use ($name) {
					$seo = new Webguard_Seo_Studio($this->registry);

					return $seo->map()->give($name);
				})
				: null;

		if (!is_string($text)) {
			$this->lost();

			return;
		}

		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($text);
	}

	// What would stand in a page, and what the sitemap holds, before anything is switched on. Only with the number the admin page got.
	public function preview() {
		$key =
			isset($this->request->get['key']) && is_string($this->request->get['key'])
				? $this->request->get['key']
				: '';
		$out = class_exists('Webguard_Seo_Studio')
			? Webguard_Seo_Studio::quiet(function () use ($key) {
				$seo = new Webguard_Seo_Studio($this->registry);
				$known = json_decode($seo->state('preview'), true);

				if (
					!is_array($known) ||
					!isset($known['key'], $known['until']) ||
					strlen((string) $known['key']) !== 32 ||
					!hash_equals($known['key'], $key) ||
					(int) $known['until'] < time()
				) {
					return null;
				}

				if (isset($this->request->get['part']) && is_string($this->request->get['part'])) {
					$text = $seo
						->map()
						->give($this->request->get['part'] === 'index' ? '' : $this->request->get['part'], true);

					return $text === null
						? null
						: [
							'xml' => mb_substr($text, 0, 6000, 'UTF-8'),
							'size' => strlen($text),
							'urls' => substr_count($text, '<loc>') + 0
						];
				}

				return $this->look($known);
			})
			: null;

		if (!is_array($out)) {
			$this->lost();

			return;
		}

		// The page that was looked at is not shown. Its headers are not either.
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput(json_encode($out, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function look($known) {
		$types = [
			'home' => 'common/home',
			'product' => 'product/product',
			'category' => 'product/category',
			'information' => 'information/information',
			'manufacturer' => 'product/manufacturer/info',
			'search' => 'product/search'
		];
		$type =
			isset($this->request->get['type']) && is_string($this->request->get['type'])
				? $this->request->get['type']
				: '';
		$id =
			isset($this->request->get['id']) && is_scalar($this->request->get['id'])
				? max(0, (int) $this->request->get['id'])
				: 0;

		if (!isset($types[$type])) {
			return null;
		}

		$route = $types[$type];
		$pages = Webguard_Seo_Studio_Tags::pages();
		$keys = [
			'product' => 'product_id',
			'category' => 'path',
			'information' => 'information_id',
			'manufacturer' => 'manufacturer_id',
			'search' => 'search'
		];
		$this->request->get = isset($keys[$type])
			? ['route' => $route, $keys[$type] => $type === 'search' ? 'a' : (string) $id]
			: ['route' => $route];

		if (
			$pages[$route] !== '' &&
			!(int) $this->db->query(
				'SELECT COUNT(*) AS n FROM `' .
					DB_PREFIX .
					"event` WHERE code = 'webguard_seo_studio_view' AND status = 1"
			)->row['n']
		) {
			$this->event->register(
				'view/' . $pages[$route] . '/before',
				new Action(Webguard_Seo_Studio::ROUTE . '/note'),
				0
			);
		}

		$action = new Action($route);
		$action->execute($this->registry);
		$html = (string) $this->response->getOutput();
		$view = isset(self::$seen[$pages[$route]]) ? self::$seen[$pages[$route]] : null;

		if ($html === '' || ($route !== 'common/home' && $view === null)) {
			return ['gone' => true];
		}

		$tags = new Webguard_Seo_Studio_Tags($this->registry);
		[$lines, $reasons] = $tags->build($route, $view, $html, Webguard_Seo_Studio_Tags::groups());

		return ['lines' => $lines, 'reasons' => $reasons];
	}
}
