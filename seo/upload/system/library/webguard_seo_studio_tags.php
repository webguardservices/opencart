<?php
/**
 * SEO Studio: what can be written into a shop page, made from the page itself. Nothing that is there already is written again,
 * and nothing is written that the page does not show.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Seo_Studio_Tags {
	private $registry;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public static function groups() {
		return ['product', 'crumbs', 'shop', 'share', 'main', 'langs', 'robots'];
	}

	// The pages that may carry something, with the template each is made of.
	public static function pages() {
		return [
			'product/product' => 'product/product',
			'product/category' => 'product/category',
			'product/manufacturer/info' => 'product/manufacturer_info',
			'product/search' => 'product/search',
			'product/special' => 'product/special',
			'information/information' => 'information/information',
			'common/home' => ''
		];
	}

	// ---- what a page has ----

	// Takes a page apart without rules that could give up on a large one: what is left without comments and scripts, the product
	// data as it stands, and where the head ends in the page itself.
	private static function apart($html) {
		$rest = '';
		$low = strtolower($html);
		$codes = [];
		$head = -1;
		$at = 0;
		$length = strlen($html);
		$marks = [
			'<!--' => '-->',
			'<script' => '</script',
			'<style' => '</style',
			'<template' => '</template',
			'</head>' => ''
		];
		$next = [];

		while ($at < $length) {
			$first = null;

			foreach ($marks as $open => $close) {
				if (!isset($next[$open]) || ($next[$open] !== false && $next[$open] < $at)) {
					$next[$open] = strpos($low, $open, $at);
				}

				if ($next[$open] !== false && ($first === null || $next[$open] < $next[$first])) {
					$first = $open;
				}
			}

			if ($first === null) {
				$rest .= substr($html, $at);

				break;
			}

			$start = $next[$first];
			$rest .= substr($html, $at, $start - $at);

			if ($first === '</head>') {
				$head = $head < 0 ? $start : $head;
				$rest .= '</head>';
				$at = $start + 7;

				continue;
			}

			$end = strpos($low, $marks[$first], $start);

			if ($end === false) {
				break;
			}

			if ($first === '<script') {
				$open = strpos($html, '>', $start);

				if (
					$open !== false &&
					$open < $end &&
					strpos(substr($low, $start, $open - $start), 'application/ld+json') !== false
				) {
					$codes[] = substr($html, $open + 1, $end - $open - 1);
				}
			}

			$close = strpos($html, '>', $end + strlen($marks[$first]) - 1);
			$at = $close === false ? $length : $close + 1;
		}

		return [$rest, $codes, $head];
	}

	// The same page is asked for twice, once to see what is there and once to put something in.
	private static $read = ['', []];

	public static function found($html) {
		if ($html === '' || self::$read[0] !== $html) {
			self::$read = [$html, self::find($html)];
		}

		return self::$read[1];
	}

	private static function find($html) {
		[$html, $codes, $headAt] = self::apart($html);
		$out = [
			'types' => [],
			'names' => [],
			'main' => 0,
			'langs' => 0,
			'broken' => 0,
			'head' => $headAt,
			'href' => ''
		];

		foreach ($codes as $code) {
			$data = json_decode(trim($code), true);

			if (is_array($data)) {
				self::types($data, $out['types'], 0);
			} else {
				$out['broken']++;

				// What it was meant to be still counts.
				if (preg_match_all('/"@type"\s*:\s*"([A-Za-z]+)"/', $code, $types)) {
					foreach ($types[1] as $type) {
						$out['types'][$type] = true;
					}
				}
			}
		}

		if (preg_match_all('~\bitemtype\s*=\s*["\']?https?://schema\.org/([A-Za-z]+)~i', $html, $types)) {
			foreach ($types[1] as $type) {
				$out['types'][$type] = true;
			}
		}

		$end = stripos($html, '</head>');
		$head = $end === false ? $html : substr($html, 0, $end);

		if (preg_match_all('~<meta\b[^>]*>~i', $head, $metas)) {
			foreach ($metas[0] as $meta) {
				if (preg_match('~\b(?:property|name)\s*=\s*["\']?([a-z0-9:_.-]+)~i', $meta, $m)) {
					$out['names'][strtolower($m[1])] = true;
				}
			}
		}

		if (preg_match_all('~<link\b[^>]*>~i', $head, $links)) {
			foreach ($links[0] as $link) {
				if (preg_match('~\brel\s*=\s*["\']?canonical\b~i', $link)) {
					$out['main']++;
					$out['href'] =
						$out['href'] === '' && preg_match('~\bhref\s*=\s*["\']([^"\']+)~i', $link, $m)
							? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')
							: $out['href'];
				}

				$out['langs'] += preg_match('~\bhreflang\s*=~i', $link) ? 1 : 0;
			}
		}

		return $out;
	}

	private static function types($data, &$out, $deep) {
		if ($deep > 12 || count($out) > 200) {
			return;
		}

		foreach ($data as $key => $value) {
			if ($key === '@type') {
				foreach ((array) $value as $type) {
					if (is_string($type)) {
						$out[preg_replace('~^.*[/#]~', '', $type)] = true;
					}
				}
			} elseif (is_array($value)) {
				self::types($value, $out, $deep + 1);
			}
		}
	}

	// ---- what would be written ----

	// $view is what the page's template was given, null for the home page. Returns array(lines, reasons), by group.
	public function build($route, $view, $html, $want) {
		$found = self::found($html);
		$lines = [];
		$reasons = [];

		if ($found['head'] < 0) {
			return [$lines, $reasons];
		}

		foreach (self::groups() as $group) {
			if (!in_array($group, $want, true)) {
				continue;
			}

			$out = $this->$group($route, $view, $html, $found);

			if (is_array($out) && $out) {
				$lines[$group] = $out;
			} elseif (is_string($out) && $out !== '') {
				$reasons[$group] = $out;
			}
		}

		return [$lines, $reasons];
	}

	public static function put($html, $lines) {
		$found = self::found($html);
		$out = '';

		foreach ($lines as $some) {
			$out .= implode("\n", $some) . "\n";
		}

		return $found['head'] < 0 || $out === ''
			? $html
			: substr($html, 0, $found['head']) . $out . substr($html, $found['head']);
	}

	private static function clean($text, $length = 5000) {
		$text = Webguard_Seo_Studio::plain(Webguard_Seo_Studio::text((string) $text));

		return mb_substr($text, 0, $length, 'UTF-8');
	}

	// A name as the page shows it: signs that were written as HTML stay signs, real tags around it go.
	private static function label($text, $length) {
		$text = html_entity_decode(strip_tags(Webguard_Seo_Studio::utf8((string) $text)), ENT_QUOTES, 'UTF-8');

		return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, $length, 'UTF-8');
	}

	private static function attribute($text) {
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}

	private static function json($data) {
		return '<script type="application/ld+json" data-webguard="seo">' .
			json_encode(
				$data,
				JSON_HEX_TAG |
					JSON_HEX_AMP |
					JSON_UNESCAPED_UNICODE |
					JSON_UNESCAPED_SLASHES |
					JSON_INVALID_UTF8_SUBSTITUTE
			) .
			'</script>';
	}

	private static function url($link) {
		return str_replace('&amp;', '&', (string) $link);
	}

	private function server() {
		$secure =
			isset($this->request->server['HTTPS']) &&
			$this->request->server['HTTPS'] &&
			$this->request->server['HTTPS'] !== 'off';

		return (string) $this->config->get($secure ? 'config_ssl' : 'config_url');
	}

	private function id($route) {
		$keys = [
			'product/product' => 'product_id',
			'product/manufacturer/info' => 'manufacturer_id',
			'information/information' => 'information_id'
		];

		if ($route === 'product/category') {
			$path =
				isset($this->request->get['path']) && is_string($this->request->get['path'])
					? explode('_', $this->request->get['path'])
					: [0];

			return (int) end($path);
		}

		return isset($keys[$route], $this->request->get[$keys[$route]]) && is_scalar($this->request->get[$keys[$route]])
			? (int) $this->request->get[$keys[$route]]
			: 0;
	}

	private static function typeOf($route) {
		$types = [
			'product/product' => 'product',
			'product/category' => 'category',
			'product/manufacturer/info' => 'manufacturer',
			'information/information' => 'information',
			'common/home' => 'home'
		];

		return isset($types[$route]) ? $types[$route] : '';
	}

	// The one address of this page, as OpenCart itself gives it.
	private function self($route) {
		$id = $this->id($route);
		$page =
			isset($this->request->get['page']) &&
			is_scalar($this->request->get['page']) &&
			(int) $this->request->get['page'] > 1
				? '&page=' . (int) $this->request->get['page']
				: '';

		if ($route === 'common/home') {
			return $this->server();
		}

		if ($route === 'product/product') {
			return self::url($this->url->link($route, 'product_id=' . $id));
		}

		if ($route === 'product/category') {
			return self::url($this->url->link($route, 'path=' . $id . $page));
		}

		if ($route === 'product/manufacturer/info') {
			return self::url($this->url->link($route, 'manufacturer_id=' . $id . $page));
		}

		if ($route === 'information/information') {
			return self::url($this->url->link($route, 'information_id=' . $id));
		}

		return $route === 'product/special' ? self::url($this->url->link($route, ltrim($page, '&'))) : '';
	}

	// The one in the page counts when there is one.
	private function mainOf($route, $found) {
		return $found['href'] !== '' ? $found['href'] : $this->self($route);
	}

	// ---- product ----

	private function product($route, $view, $html, $found) {
		if ($route !== 'product/product' || !is_array($view)) {
			return '';
		}

		if (isset($found['types']['Product']) || isset($found['types']['ProductGroup'])) {
			return 'has';
		}

		$this->load->model('catalog/product');
		$info = $this->model_catalog_product->getProduct($this->id($route));

		if (!$info) {
			return '';
		}

		$name = self::label(isset($view['heading_title']) ? $view['heading_title'] : $info['name'], 500);

		if ($name === '') {
			return '';
		}

		$data = [
			'@context' => 'https://schema.org',
			'@type' => 'Product',
			'name' => $name,
			'url' => $this->mainOf($route, $found)
		];
		$images = [];

		foreach (
			array_merge(
				[['popup' => isset($view['popup']) ? $view['popup'] : '']],
				isset($view['images']) && is_array($view['images']) ? $view['images'] : []
			)
			as $image
		) {
			if (is_array($image) && !empty($image['popup']) && is_string($image['popup']) && count($images) < 10) {
				$images[] = self::url($image['popup']);
			}
		}

		if ($images) {
			$data['image'] = array_values(array_unique($images));
		}

		$text = self::clean($info['description']);

		if ($text === '') {
			$text = self::clean($info['meta_description']);
		}

		if ($text !== '') {
			$data['description'] = $text;
		}

		$sku = self::label($info['sku'] !== '' && $info['sku'] !== null ? $info['sku'] : $info['model'], 100);

		// Google takes no number with a space in it.
		if ($sku !== '' && !preg_match('/\s/u', $sku)) {
			$data['sku'] = $sku;
		}

		if (trim((string) $info['mpn']) !== '') {
			$data['mpn'] = self::label($info['mpn'], 100);
		}

		foreach (['ean', 'upc', 'jan', 'isbn'] as $column) {
			if (Webguard_Seo_Studio::gtin($info[$column])) {
				$data['gtin'] = preg_replace('/[\s-]/', '', $info[$column]);

				break;
			}
		}

		if (trim((string) $info['manufacturer']) !== '') {
			$data['brand'] = ['@type' => 'Brand', 'name' => self::label($info['manufacturer'], 200)];
		}

		$offer = $this->offer($info, $view, $data['url']);

		if (is_array($offer)) {
			$data['offers'] = $offer;
		}

		$rating = $this->rating($info);

		if ($rating) {
			$data['aggregateRating'] = $rating;
		}

		// Search engines take a product only with a price or with reviews.
		if (!is_array($offer) && !$rating) {
			return $offer;
		}

		return [self::json($data)];
	}

	// The price as the page shows it. When another extension shows a different one, none is written.
	private function offer($info, $view, $url) {
		$shown =
			isset($view['special']) && $view['special']
				? $view['special']
				: (isset($view['price'])
					? $view['price']
					: '');
		$special = isset($view['special']) && $view['special'] && $info['special'] !== null;

		if (!is_string($shown) || $shown === '') {
			return 'noprice';
		}

		$currency = isset($this->session->data['currency'])
			? $this->session->data['currency']
			: $this->config->get('config_currency');
		$price = $this->tax->calculate(
			$special ? $info['special'] : $info['price'],
			$info['tax_class_id'],
			$this->config->get('config_tax')
		);

		if ($this->currency->format($price, $currency) !== $shown) {
			return 'price';
		}

		$amount = (float) $this->currency->format($price, $currency, '', false);

		if ($amount <= 0) {
			return 'noprice';
		}

		$offer = [
			'@type' => 'Offer',
			'url' => $url,
			'priceCurrency' => (string) $currency,
			'price' => number_format(
				$amount,
				max(0, min(4, (int) $this->currency->getDecimalPlace($currency))),
				'.',
				''
			),
			'availability' =>
				'https://schema.org/' .
				((int) $info['quantity'] > 0
					? 'InStock'
					: ((int) $this->config->get('config_stock_checkout')
						? 'BackOrder'
						: 'OutOfStock'))
		];

		if ($special) {
			$row = $this->db->query(
				'SELECT price, date_end FROM `' .
					DB_PREFIX .
					'product_special` WHERE product_id = ' .
					(int) $info['product_id'] .
					' AND customer_group_id = ' .
					(int) $this->config->get('config_customer_group_id') .
					" AND ((date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())) ORDER BY priority ASC, price ASC LIMIT 1"
			)->row;

			// OpenCart ends a special price when its last day begins.
			if (
				$row &&
				(float) $row['price'] === (float) $info['special'] &&
				preg_match('/^[1-9]\d{3}-\d\d-\d\d$/D', (string) $row['date_end'])
			) {
				$offer['priceValidUntil'] = date('Y-m-d', strtotime($row['date_end'] . ' -1 day'));
			}
		}

		return $offer;
	}

	// Only reviews that customers wrote and the store has let through.
	private function rating($info) {
		if (!$this->config->get('config_review_status')) {
			return [];
		}

		$row = $this->db->query(
			'SELECT COUNT(*) AS n, AVG(rating) AS average FROM `' .
				DB_PREFIX .
				'review` WHERE product_id = ' .
				(int) $info['product_id'] .
				' AND status = 1 AND rating BETWEEN 1 AND 5 AND (date_added IS NULL OR date_added <= NOW())'
		)->row;

		return $row && (int) $row['n'] > 0
			? [
				'@type' => 'AggregateRating',
				'ratingValue' => number_format((float) $row['average'], 1, '.', ''),
				'reviewCount' => (int) $row['n'],
				'bestRating' => 5,
				'worstRating' => 1
			]
			: [];
	}

	// ---- the way to the page ----

	private function crumbs($route, $view, $html, $found) {
		if (
			!is_array($view) ||
			$route === 'product/search' ||
			empty($view['breadcrumbs']) ||
			!is_array($view['breadcrumbs'])
		) {
			return '';
		}

		if (isset($found['types']['BreadcrumbList'])) {
			return 'has';
		}

		$items = [];

		foreach ($view['breadcrumbs'] as $crumb) {
			if (!is_array($crumb) || empty($crumb['href']) || !is_string($crumb['href'])) {
				continue;
			}

			$name = self::label(isset($crumb['text']) ? $crumb['text'] : '', 300);
			$name = $name === '' && !$items ? self::label($this->config->get('config_name'), 300) : $name;

			if ($name !== '') {
				$items[] = [
					'@type' => 'ListItem',
					'position' => count($items) + 1,
					'name' => $name,
					'item' => count($items) ? self::url($crumb['href']) : $this->server()
				];
			}
		}

		return count($items) > 1
			? [
				self::json([
					'@context' => 'https://schema.org',
					'@type' => 'BreadcrumbList',
					'itemListElement' => $items
				])
			]
			: '';
	}

	// ---- the store ----

	private function shop($route, $view, $html, $found) {
		if ($route !== 'common/home') {
			return '';
		}

		foreach (self::shops() as $type) {
			if (isset($found['types'][$type])) {
				return 'has';
			}
		}

		$name = self::label($this->config->get('config_name'), 200);

		if ($name === '') {
			return '';
		}

		$data = [
			'@context' => 'https://schema.org',
			'@type' => 'OnlineStore',
			'name' => $name,
			'url' => $this->server()
		];
		$logo = $this->logo();

		// Google takes a logo of 112 by 112 pixels or more.
		if ($logo !== '') {
			$size = getimagesize(DIR_IMAGE . (string) $this->config->get('config_logo'));

			if (is_array($size) && $size[0] >= 112 && $size[1] >= 112) {
				$data['logo'] = $logo;
			}
		}

		$phone = self::label($this->config->get('config_telephone'), 60);

		// Without the code of the country it is no number for everyone.
		if (preg_match('/^\+[1-9][\d\s().-]{6,}$/D', $phone)) {
			$data['telephone'] = $phone;
		}

		return [self::json($data)];
	}

	// The kinds of data about a store that Google reads as one.
	public static function shops() {
		return ['Organization', 'OnlineStore', 'Store', 'LocalBusiness', 'OnlineBusiness'];
	}

	private function logo() {
		$logo = (string) $this->config->get('config_logo');

		return $logo !== '' && is_file(DIR_IMAGE . $logo)
			? $this->server() . 'image/' . implode('/', array_map('rawurlencode', explode('/', $logo)))
			: '';
	}

	// ---- share ----

	private function share($route, $view, $html, $found) {
		if ($route === 'product/search' || $route === 'product/special') {
			return '';
		}

		$title = self::label($this->document->getTitle(), 300);

		if ($title === '') {
			return '';
		}

		$image =
			$route === 'product/product' && !empty($view['popup']) && is_string($view['popup'])
				? self::url($view['popup'])
				: ($route === 'product/category' && !empty($view['thumb']) && is_string($view['thumb'])
					? self::url($view['thumb'])
					: $this->logo());
		$tags = [
			'og:type' => $route === 'product/product' ? 'product' : 'website',
			'og:title' => $title,
			'og:description' => self::label($this->document->getDescription(), 500),
			'og:url' => $this->mainOf($route, $found),
			'og:image' => $image,
			'og:site_name' => self::label($this->config->get('config_name'), 200)
		];
		$out = [];

		// A page that has share tags of its own keeps them as they are.
		if (isset($found['names']['og:title']) || isset($found['names']['og:image'])) {
			return 'has';
		}

		foreach ($tags as $name => $value) {
			if ($value !== '' && !isset($found['names'][$name])) {
				$out[] =
					'<meta property="' . $name . '" content="' . self::attribute($value) . '" data-webguard="seo" />';
			}
		}

		if (!isset($found['names']['twitter:card'])) {
			$out[] =
				'<meta name="twitter:card" content="' .
				($route === 'product/product' && $image !== '' ? 'summary_large_image' : 'summary') .
				'" data-webguard="seo" />';
		}

		return $out;
	}

	// ---- main address ----

	private function main($route, $view, $html, $found) {
		if ($found['main'] > 0) {
			return 'has';
		}

		$url = $this->self($route);

		return $url === '' || ($route !== 'common/home' && !is_array($view))
			? ''
			: ['<link href="' . self::attribute($url) . '" rel="canonical" data-webguard="seo" />'];
	}

	// ---- languages ----

	private function langs($route, $view, $html, $found) {
		$type = self::typeOf($route);

		if ($type === '' || ($route !== 'common/home' && !is_array($view))) {
			return '';
		}

		if ($found['langs'] > 0) {
			return 'has';
		}

		// Another page of a list, or a sorted one, is not the same in the other language.
		foreach (['page', 'sort', 'order', 'limit', 'filter'] as $key) {
			if (isset($this->request->get[$key])) {
				return '';
			}
		}

		$out = [];

		foreach ($this->alternates($type, $this->id($route)) as $code => $url) {
			$out[] =
				'<link href="' .
				self::attribute($url) .
				'" rel="alternate" hreflang="' .
				self::attribute($code) .
				'" data-webguard="seo" />';
		}

		return $out;
	}

	// The same page in other languages, where each language has been seen to answer at an address of its own.
	public function alternates($type, $id) {
		$mode = (string) $this->config->get(Webguard_Seo_Studio::CODE . '_langs_mode');
		$out =
			$mode === 'own'
				? $this->ownLanguages($type, $id)
				: ($mode === 'stores'
					? $this->storeLanguages($type, $id)
					: []);

		// A code Google does not know makes none of them right.
		foreach (array_keys($out) as $code) {
			if (!self::language($code)) {
				return [];
			}
		}

		if (count($out) < 2) {
			return [];
		}

		$main = (string) $this->config->get('config_language');

		return $out + ['x-default' => isset($out[$main]) ? $out[$main] : reset($out)];
	}

	// Whether a code may stand in a language mark: a language of ISO 639-1, with a country of two letters or a script.
	public static function language($code) {
		$known =
			'aa ab ae af ak am an ar as av ay az ba be bg bh bi bm bn bo br bs ca ce ch co cr cs cu cv cy da de dv dz ee el en eo es et eu fa ff fi fj fo fr fy ga gd gl gn gu gv ha he hi ho hr ht hu hy hz ia id ie ig ii ik io is it iu ja jv ka kg ki kj kk kl km kn ko kr ks ku kv kw ky la lb lg li ln lo lt lu lv mg mh mi mk ml mn mr ms mt my na nb nd ne ng nl nn no nr nv ny oc oj om or os pa pi pl ps pt qu rm rn ro ru rw sa sc sd se sg si sk sl sm sn so sq sr ss st su sv sw ta te tg th ti tk tl tn to tr ts tt tw ty ug uk ur uz ve vi vo wa wo xh yi yo za zh zu';

		return preg_match('/^([a-z]{2})(-[a-z]{4})?(-([a-z]{2}))?$/Di', (string) $code, $m) &&
			strpos(' ' . $known . ' ', ' ' . strtolower($m[1]) . ' ') !== false &&
			(!isset($m[4]) || !in_array(strtolower($m[4]), ['eu', 'un', 'uk'], true));
	}

	private function ownLanguages($type, $id) {
		$out = [];

		if ($type === 'home' || !(int) $this->config->get('config_seo_url')) {
			return $out;
		}

		$keys = Webguard_Seo_Studio::keys();

		foreach (
			$this->db->query(
				'SELECT l.code, s.keyword FROM `' .
					DB_PREFIX .
					'seo_url` s JOIN `' .
					DB_PREFIX .
					"language` l ON (l.language_id = s.language_id AND l.status = 1) WHERE s.query = '" .
					$keys[$type] .
					'=' .
					(int) $id .
					"' AND s.store_id = " .
					(int) $this->config->get('config_store_id') .
					" AND s.keyword <> '' LIMIT 50"
			)->rows
			as $row
		) {
			$out[$row['code']] = $this->server() . rawurlencode(Webguard_Seo_Studio::text($row['keyword']));
		}

		return $out;
	}

	private function storeLanguages($type, $id) {
		$p = DB_PREFIX;
		$keys = Webguard_Seo_Studio::keys();
		$stores = [0 => defined('HTTPS_CATALOG') ? HTTPS_CATALOG : HTTPS_SERVER];
		$out = [];

		foreach (
			$this->db->query("SELECT store_id, url, `ssl` FROM `{$p}store` ORDER BY store_id LIMIT 30")->rows
			as $row
		) {
			$stores[(int) $row['store_id']] = $row['ssl'] !== '' ? $row['ssl'] : $row['url'];
		}

		$values = [];

		foreach (
			$this->db->query(
				"SELECT store_id, `key`, value FROM `{$p}setting` WHERE `key` IN ('config_language', 'config_seo_url')"
			)->rows
			as $row
		) {
			$values[$row['key']][(int) $row['store_id']] = $row['value'];
		}

		foreach ($stores as $store => $base) {
			$code = isset($values['config_language'][$store]) ? $values['config_language'][$store] : '';

			// Two stores in one language cannot be told apart by it.
			if ($code === '' || isset($out[$code])) {
				return [];
			}

			if ($type === 'home') {
				$out[$code] = $base;

				continue;
			}

			if (
				!$this->db->query(
					"SELECT 1 AS x FROM `{$p}{$type}_to_store` WHERE {$type}_id = " .
						(int) $id .
						' AND store_id = ' .
						(int) $store
				)->row
			) {
				continue;
			}

			$seo = isset($values['config_seo_url'][$store])
				? $values['config_seo_url'][$store]
				: (isset($values['config_seo_url'][0])
					? $values['config_seo_url'][0]
					: 0);
			$row = (int) $seo
				? $this->db->query(
					"SELECT s.keyword FROM `{$p}seo_url` s JOIN `{$p}language` l ON (l.language_id = s.language_id AND l.status = 1 AND l.code = '" .
						$this->db->escape($code) .
						"') WHERE s.query = '" .
						$keys[$type] .
						'=' .
						(int) $id .
						"' AND s.store_id = " .
						(int) $store .
						" AND s.keyword <> '' LIMIT 1"
				)->row
				: [];
			$routes = [
				'product' => 'product/product&product_id=',
				'category' => 'product/category&path=',
				'manufacturer' => 'product/manufacturer/info&manufacturer_id=',
				'information' => 'information/information&information_id='
			];
			$out[$code] =
				$base .
				($row
					? rawurlencode(Webguard_Seo_Studio::text($row['keyword']))
					: 'index.php?route=' . $routes[$type] . (int) $id);
		}

		return $out;
	}

	// ---- pages made of filters ----

	private function robots($route, $view, $html, $found) {
		$thin = $route === 'product/search';

		foreach (['sort', 'order', 'limit', 'filter'] as $key) {
			$thin =
				$thin ||
				(strpos($route, 'product/') === 0 && $route !== 'product/product' && isset($this->request->get[$key]));
		}

		if (!$thin) {
			return '';
		}

		if (isset($found['names']['robots']) || isset($found['names']['googlebot'])) {
			return 'has';
		}

		return ['<meta name="robots" content="noindex, follow" data-webguard="seo" />'];
	}
}
