<?php
/**
 * SEO Studio: the list of pages for search engines, in parts, with the pictures of products. Pages that are switched off or
 * not in the store are never in it.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Seo_Studio_Map {
	const SIZE = 1000;
	const HOURS = 6;

	private $registry;
	private $core;

	public function __construct($registry, $core) {
		$this->registry = $registry;
		$this->core = $core;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	private static function folder() {
		return DIR_CACHE . 'webguard_seo/';
	}

	private function from($type, $store) {
		$p = DB_PREFIX;

		if ($type === 'category') {
			// A category under one that is switched off cannot be reached.
			return " FROM `{$p}category` t JOIN `{$p}category_to_store` s ON (s.category_id = t.category_id AND s.store_id = " .
				(int) $store .
				") WHERE t.status = 1 AND NOT EXISTS (SELECT 1 FROM `{$p}category_path` cp JOIN `{$p}category` c ON (c.category_id = cp.path_id) WHERE cp.category_id = t.category_id AND c.status = 0)";
		}

		if ($type === 'manufacturer') {
			return " FROM `{$p}manufacturer` t JOIN `{$p}manufacturer_to_store` s ON (s.manufacturer_id = t.manufacturer_id AND s.store_id = " .
				(int) $store .
				") WHERE EXISTS (SELECT 1 FROM `{$p}product` e JOIN `{$p}product_to_store` es ON (es.product_id = e.product_id AND es.store_id = " .
				(int) $store .
				') WHERE e.manufacturer_id = t.manufacturer_id AND e.status = 1 AND e.date_available <= NOW())';
		}

		return " FROM `{$p}{$type}` t JOIN `{$p}{$type}_to_store` s ON (s.{$type}_id = t.{$type}_id AND s.store_id = " .
			(int) $store .
			') WHERE t.status = 1' .
			($type === 'product' ? ' AND t.date_available <= NOW()' : '');
	}

	// The names of the parts as the kept index has them, or null. Asking for parts that are not there costs no counting.
	private function known($file) {
		$text = is_file($file) && filemtime($file) > time() - self::HOURS * 3600 ? file_get_contents($file) : '';

		return is_string($text) && substr($text, -2) === ">\n" && preg_match_all('/part=([a-z]+-\d+)</', $text, $m)
			? $m[1]
			: null;
	}

	// How many pages of each kind are in it, and the names of the parts.
	public function parts($store) {
		$out = [];

		foreach (['product', 'category', 'manufacturer', 'information'] as $type) {
			$n = (int) $this->db->query('SELECT COUNT(*) AS n' . $this->from($type, $store))->row['n'];

			// The home page stands in the part of the information pages.
			$n += $type === 'information' ? 1 : 0;

			for ($i = 1; $i <= (int) ceil($n / self::SIZE) && $i <= 500; $i++) {
				$out[$type . '-' . $i] = min(self::SIZE, $n - ($i - 1) * self::SIZE);
			}
		}

		return $out;
	}

	private static function xml($text) {
		return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}

	private function link($route, $args) {
		$secure =
			isset($this->request->server['HTTPS']) &&
			$this->request->server['HTTPS'] &&
			$this->request->server['HTTPS'] !== 'off';
		$url = str_replace('&amp;', '&', $this->url->link($route, $args, $secure));

		return preg_replace_callback(
			'/[^\x21-\x7e]+/',
			function ($m) {
				return rawurlencode($m[0]);
			},
			Webguard_Seo_Studio::utf8($url)
		);
	}

	private function base() {
		$secure =
			isset($this->request->server['HTTPS']) &&
			$this->request->server['HTTPS'] &&
			$this->request->server['HTTPS'] !== 'off';

		return (string) $this->config->get($secure ? 'config_ssl' : 'config_url');
	}

	private function picture($file) {
		return $file !== '' && strpos($file, '..') === false && is_file(DIR_IMAGE . $file)
			? $this->base() .
					'image/' .
					implode('/', array_map('rawurlencode', explode('/', Webguard_Seo_Studio::text($file))))
			: '';
	}

	// One part as XML. Links are the ones the store gives for its main language, whoever asks.
	private function write($name) {
		[$type, $n] = explode('-', $name);
		$store = (int) $this->config->get('config_store_id');
		$offset = ((int) $n - 1) * self::SIZE;
		$limit = self::SIZE;
		$columns =
			$type === 'product'
				? ', t.image, t.date_modified, t.date_added'
				: ($type === 'category'
					? ', t.image, t.date_modified, t.date_added'
					: ($type === 'manufacturer'
						? ', t.image'
						: ''));
		$out =
			'<?xml version="1.0" encoding="UTF-8"?>' .
			"\n" .
			'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:xhtml="http://www.w3.org/1999/xhtml">' .
			"\n";

		if ($type === 'information') {
			if ($offset === 0) {
				$out .= $this->entry($this->base(), '', [], 'home', 0);
				$limit--;
			} else {
				$offset--;
			}
		}

		$rows = $this->db->query(
			'SELECT t.' .
				$type .
				'_id AS id' .
				$columns .
				$this->from($type, $store) .
				' ORDER BY t.' .
				$type .
				'_id LIMIT ' .
				$offset .
				', ' .
				$limit
		)->rows;
		$more = [];

		if ($type === 'product' && $rows) {
			foreach (
				$this->db->query(
					'SELECT product_id, image FROM `' .
						DB_PREFIX .
						'product_image` WHERE product_id IN (' .
						implode(',', array_map('intval', array_column($rows, 'id'))) .
						') ORDER BY sort_order'
				)->rows
				as $row
			) {
				$more[(int) $row['product_id']][] = (string) $row['image'];
			}
		}

		$routes = [
			'product' => ['product/product', 'product_id='],
			'category' => ['product/category', 'path='],
			'manufacturer' => ['product/manufacturer/info', 'manufacturer_id='],
			'information' => ['information/information', 'information_id=']
		];

		foreach ($rows as $row) {
			$pictures = [];

			foreach (
				array_merge(
					[isset($row['image']) ? (string) $row['image'] : ''],
					isset($more[(int) $row['id']]) ? $more[(int) $row['id']] : []
				)
				as $file
			) {
				$url = count($pictures) < 10 ? $this->picture($file) : '';

				if ($url !== '') {
					$pictures[$url] = $url;
				}
			}

			$date =
				isset($row['date_modified']) && (string) $row['date_modified'] > '2000'
					? $row['date_modified']
					: (isset($row['date_added']) && (string) $row['date_added'] > '2000'
						? $row['date_added']
						: '');
			$out .= $this->entry(
				$this->link($routes[$type][0], $routes[$type][1] . (int) $row['id']),
				substr((string) $date, 0, 10),
				$pictures,
				$type,
				(int) $row['id']
			);
		}

		return $out . '</urlset>' . "\n";
	}

	private function entry($url, $date, $pictures, $type, $id) {
		$out = '<url><loc>' . self::xml($url) . '</loc>';

		if (preg_match('/^\d{4}-\d\d-\d\d$/D', $date)) {
			$out .= '<lastmod>' . $date . '</lastmod>';
		}

		if ((int) $this->config->get(Webguard_Seo_Studio::CODE . '_tag_langs')) {
			$tags = new Webguard_Seo_Studio_Tags($this->registry);

			foreach ($tags->alternates($type, $id) as $code => $other) {
				$out .=
					'<xhtml:link rel="alternate" hreflang="' .
					self::xml($code) .
					'" href="' .
					self::xml($other) .
					'"/>';
			}
		}

		foreach ($pictures as $picture) {
			$out .= '<image:image><image:loc>' . self::xml($picture) . '</image:loc></image:image>';
		}

		return $out . "</url>\n";
	}

	// The list of the parts.
	private function index($parts) {
		$out =
			'<?xml version="1.0" encoding="UTF-8"?>' .
			"\n" .
			'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' .
			"\n";

		foreach (array_keys($parts) as $name) {
			$out .=
				'<sitemap><loc>' .
				self::xml($this->base() . 'index.php?route=' . Webguard_Seo_Studio::ROUTE . '/sitemap&part=' . $name) .
				'</loc></sitemap>' .
				"\n";
		}

		return $out . '</sitemapindex>' . "\n";
	}

	// What a search engine gets: '' for the index, or the name of a part. Null when there is no such part.
	public function give($name, $fresh = false) {
		if ($name !== '' && !preg_match('/^(product|category|manufacturer|information)-([1-9]\d{0,2})$/D', $name)) {
			return null;
		}

		$secure = strpos($this->base(), 'https:') === 0 ? 's' : 'h';
		$start = self::folder() . (int) $this->config->get('config_store_id') . '-' . $secure . '-';
		$file = $start . ($name === '' ? 'index' : $name) . '.xml';
		$kept = $fresh ? null : self::read($file);

		if ($kept !== null) {
			return $kept;
		}

		if ($name !== '' && !$fresh) {
			$known = $this->known($start . 'index.xml');

			if ($known !== null && !in_array($name, $known, true)) {
				return null;
			}
		}

		if (!is_dir(self::folder())) {
			@mkdir(self::folder(), 0755);
		}

		// Many who ask at once wait for the one that makes it. Who gets no turn gets the one from before.
		$lock = $fresh ? false : @fopen(self::folder() . 'lock', 'c');

		if ($lock) {
			for ($i = 0; $i < 100 && !flock($lock, LOCK_EX | LOCK_NB); $i++) {
				if ($i === 0 && is_file($file)) {
					$text = file_get_contents($file);

					if (is_string($text) && substr($text, -2) === ">\n") {
						fclose($lock);

						return $text;
					}
				}

				usleep(100000);
			}

			clearstatcache();
			$kept = self::read($file);
		}

		try {
			return $kept !== null ? $kept : $this->make($name, $file, $start . 'index.xml');
		} finally {
			if ($lock) {
				fclose($lock);
			}
		}
	}

	private static function read($file) {
		$text = is_file($file) && filemtime($file) > time() - self::HOURS * 3600 ? file_get_contents($file) : '';

		return is_string($text) && substr($text, -2) === ">\n" ? $text : null;
	}

	private function make($name, $file, $indexFile) {
		$parts = $this->parts((int) $this->config->get('config_store_id'));

		if ($name !== '' && $this->known($indexFile) === null) {
			self::keep($indexFile, $this->index($parts));
		}

		if ($name !== '' && !isset($parts[$name])) {
			return null;
		}

		$language = $this->config->get('config_language_id');
		$own = $this->db->query(
			'SELECT language_id FROM `' .
				DB_PREFIX .
				"language` WHERE status = 1 AND code = '" .
				$this->db->escape((string) $this->config->get('config_language')) .
				"'"
		)->row;
		$this->config->set('config_language_id', $own ? (int) $own['language_id'] : $this->core->main());

		try {
			$text = $name === '' ? $this->index($parts) : $this->write($name);
		} finally {
			$this->config->set('config_language_id', $language);
		}

		self::keep($file, $text);

		return $text;
	}

	private static function keep($file, $text) {
		$part = $file . '.' . bin2hex(random_bytes(4));

		if (@file_put_contents($part, $text) === strlen($text)) {
			@rename($part, $file);
		}

		if (is_file($part)) {
			@unlink($part);
		}
	}

	// What is kept of it, by store and part.
	public function kept() {
		$out = [];

		foreach (is_dir(self::folder()) ? (glob(self::folder() . '*.xml') ?: []) : [] as $file) {
			if (preg_match('/^(\d+)-[sh]-(index|[a-z]+-\d+)\.xml$/D', basename($file), $m)) {
				$out[$m[1] . '/' . $m[2]] = ['size' => filesize($file), 'made' => date('Y-m-d H:i', filemtime($file))];
			}
		}

		return $out;
	}

	public function forget() {
		foreach (is_dir(self::folder()) ? (glob(self::folder() . '*') ?: []) : [] as $file) {
			@unlink($file);
		}

		if (is_dir(self::folder())) {
			@rmdir(self::folder());
		}
	}
}
