<?php
/**
 * Watch Studio: pages that are not there, redirects, and errors in visitors' browsers when the owner switches that on.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Watch_Studio_Pages {
	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Watch_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// A path of this store without anything after the question mark, or ''.
	public static function path($text) {
		$path = parse_url('http://x/' . ltrim((string) $text, '/'), PHP_URL_PATH);
		$path = is_string($path) ? preg_replace('~/+~', '/', rawurldecode($path)) : '';

		return mb_check_encoding($path, 'UTF-8') &&
			strlen($path) <= 190 &&
			!preg_match('/[\x00-\x1F\x7F<>"\\\\]/', $path)
			? rtrim($path, '/')
			: '';
	}

	// Where this request was going, seen from the store's own folder.
	public function asked() {
		$uri = isset($this->request->server['REQUEST_URI'])
			? html_entity_decode((string) $this->request->server['REQUEST_URI'], ENT_QUOTES, 'UTF-8')
			: '';
		$path = self::path(strtok($uri, '?'));
		$folder = rtrim((string) parse_url($this->core->base(), PHP_URL_PATH), '/');

		return $folder !== '' && strpos($path, $folder . '/') === 0 ? substr($path, strlen($folder)) : $path;
	}

	// The address a visitor who asks for this path is sent to, or ''.
	public function redirect($path) {
		$row =
			$path !== ''
				? $this->db->query(
					'SELECT redirect_id, target FROM ' .
						$this->core->table('redirect') .
						" WHERE path = '" .
						$this->db->escape($path) .
						"'"
				)->row
				: [];

		if (!$row) {
			return '';
		}

		$this->db->query(
			'UPDATE ' .
				$this->core->table('redirect') .
				" SET n = n + 1, last = '" .
				date('Y-m-d H:i:s') .
				"' WHERE redirect_id = " .
				(int) $row['redirect_id']
		);

		// Built anew from what is kept. It can only lead into this store.
		$parts = explode('?', $row['target'], 2);

		return rtrim($this->core->base(), '/') .
			'/' .
			ltrim(implode('/', array_map('rawurlencode', explode('/', $parts[0]))), '/') .
			(isset($parts[1]) && preg_match('/^[a-z0-9_\/=&]+$/D', $parts[1]) ? '?' . $parts[1] : '');
	}

	public function lost($path, $from) {
		if (
			$path === '' ||
			$path === '/index.php' ||
			preg_match(
				'~\.(php|env|sql|bak|git|asp|aspx|jsp|cgi|ini|yml|xml\.gz)(/|$)|/\.|wp-|xmlrpc|phpmyadmin~i',
				$path
			)
		) {
			return; // programs that look for holes, not visitors
		}

		$have = $this->db->query(
			'SELECT lost_id FROM ' . $this->core->table('lost') . " WHERE path = '" . $this->db->escape($path) . "'"
		)->row;

		// Someone who asks for endless invented pages cannot fill the table. What was asked for once or twice, and not again for a day, makes room.
		if (
			!$have &&
			(int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->core->table('lost'))->row['n'] >= 5000
		) {
			$this->db->query(
				'DELETE FROM ' .
					$this->core->table('lost') .
					" WHERE n < 3 AND last < '" .
					date('Y-m-d H:i:s', time() - 86400) .
					"' ORDER BY last LIMIT 500"
			);

			if (!$this->db->countAffected()) {
				return;
			}
		}

		$host = strtolower((string) parse_url((string) $from, PHP_URL_HOST));
		$own = strtolower((string) parse_url($this->core->base(), PHP_URL_HOST));
		$host = preg_match('/^[a-z0-9.-]{1,80}$/D', $host) ? ($host === $own ? 'own' : $host) : '';
		$now = date('Y-m-d H:i:s');
		$this->db->query(
			'INSERT INTO ' .
				$this->core->table('lost') .
				" SET path = '" .
				$this->db->escape($path) .
				"', n = 1, host = '" .
				$this->db->escape($host) .
				"', first = '" .
				$now .
				"', last = '" .
				$now .
				"', old = 0 ON DUPLICATE KEY UPDATE n = n + 1, last = VALUES(last), host = IF(VALUES(host) = '', host, VALUES(host))"
		);
	}

	// Pages of the store whose address or name is like the lost one, best first.
	public function like($path) {
		$words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($path, 'UTF-8')), function ($w) {
			return mb_strlen($w, 'UTF-8') >= 3;
		});

		if (!$words) {
			return [];
		}

		$words = array_slice(array_values(array_unique($words)), -6);
		$parts = [];

		foreach ($words as $word) {
			$parts[] = "keyword LIKE '%" . $this->db->escape(addcslashes($word, '\\%_')) . "%'";
		}

		$out = [];

		foreach (
			$this->db->query(
				'SELECT DISTINCT query, keyword FROM `' .
					DB_PREFIX .
					"seo_url` WHERE keyword <> '' AND (" .
					implode(' OR ', $parts) .
					') LIMIT 200'
			)->rows
			as $row
		) {
			$hits = 0;

			foreach ($words as $word) {
				$hits += mb_stripos($row['keyword'], $word, 0, 'UTF-8') !== false ? 1 : 0;
			}

			similar_text(mb_strtolower(basename($path), 'UTF-8'), mb_strtolower($row['keyword'], 'UTF-8'), $percent);
			$out['/' . $row['keyword']] = $hits * 40 + $percent;
		}

		// A page that is itself redirected is no goal.
		foreach ($this->db->query('SELECT path FROM ' . $this->core->table('redirect'))->rows as $row) {
			unset($out[$row['path']]);
		}

		arsort($out);

		return array_map('strval', array_slice(array_keys($out), 0, 5));
	}

	// What is not redirected and was asked for in the last so many days.
	private function openWhere($days, $often) {
		return $this->core->table('lost') .
			' l LEFT JOIN ' .
			$this->core->table('redirect') .
			" d ON (d.path = l.path) WHERE d.redirect_id IS NULL AND l.last >= '" .
			date('Y-m-d H:i:s', time() - $days * 86400) .
			"'" .
			($often ? ' AND l.n >= 5' : '');
	}

	public function open($days, $often = false) {
		$row = $this->db->query(
			'SELECT COUNT(*) AS n, COALESCE(SUM(l.n), 0) AS times FROM ' . $this->openWhere($days, $often)
		)->row;

		return [(int) $row['n'], (int) $row['times']];
	}

	// The one asked for most.
	public function most($days) {
		$row = $this->db->query(
			'SELECT l.path FROM ' . $this->openWhere($days, false) . ' ORDER BY l.n DESC, l.last DESC LIMIT 1'
		)->row;

		return $row ? $row['path'] : '';
	}

	public function lists($days, $often = false) {
		$sent = $this->db->query(
			'SELECT COUNT(*) AS n, COALESCE(SUM(n), 0) AS times FROM ' . $this->core->table('redirect')
		)->row;

		return [
			'lost' => $this->db->query(
				'SELECT l.lost_id AS id, l.path, l.n, l.host, l.first, l.last FROM ' .
					$this->openWhere($days, $often) .
					' ORDER BY l.n DESC, l.last DESC LIMIT 200'
			)->rows,
			'redirects' => $this->db->query(
				'SELECT redirect_id AS id, path, target, n, last FROM ' .
					$this->core->table('redirect') .
					' ORDER BY n DESC, redirect_id DESC LIMIT 500'
			)->rows,
			'open' => $this->open($days, $often),
			'often' => $this->open($days, true),
			'all' => $this->open($days),
			'sent' => [(int) $sent['n'], (int) $sent['times']]
		];
	}

	public function set($path, $target) {
		$path = self::path($path);
		$base = rtrim($this->core->base(), '/');

		// The whole address of a page of this store may be pasted. Another website is not a target.
		if (strpos($target, $base . '/') === 0) {
			$target = substr($target, strlen($base));
		}

		if (preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $target) || preg_match('/[[:cntrl:]]/', $path . $target)) {
			return 'error_target';
		}

		// A page without a friendly address. Anything else behind a question mark would be lost, so it is refused.
		if (
			preg_match(
				'~^/?index\.php\?(route=(?:product|information|common)/[a-z_]{1,40}(?:&(?:amp;)?(?:product_id|path|information_id|manufacturer_id)=[0-9_]{1,60}){0,3})$~D',
				$target,
				$m
			)
		) {
			$target = '/index.php?' . str_replace('&amp;', '&', $m[1]);
		} elseif (strpos($target, '?') !== false) {
			return 'error_target_query';
		} else {
			$target = $target === '/' ? '/' : self::path($target);
		}

		if ($path === '' || $path === '/index.php' || $target === '' || $path === $target || strlen($target) > 190) {
			return 'error_target';
		}

		// A target that is itself redirected would go in a circle.
		if (
			$this->db->query(
				'SELECT redirect_id FROM ' .
					$this->core->table('redirect') .
					" WHERE path = '" .
					$this->db->escape($target) .
					"'"
			)->row
		) {
			return 'error_circle';
		}

		$p = $this->db->escape($path);
		$t = $this->db->escape($target);
		$this->db->query(
			'INSERT INTO ' .
				$this->core->table('redirect') .
				" SET path = '" .
				$p .
				"', target = '" .
				$t .
				"', n = 0, added = '" .
				date('Y-m-d H:i:s') .
				"', old = 0 ON DUPLICATE KEY UPDATE target = VALUES(target)"
		);
		// Old ones that led to the lost page lead to the new one now.
		$this->db->query(
			'UPDATE ' .
				$this->core->table('redirect') .
				" SET target = '" .
				$t .
				"' WHERE target = '" .
				$p .
				"' AND path <> '" .
				$t .
				"'"
		);

		return '';
	}

	// ---- errors in browsers ----

	public function browser($in) {
		$short = function ($key, $n) use ($in) {
			return isset($in[$key]) && is_string($in[$key])
				? mb_substr(Webguard_Watch_Studio_Errors::hide(Webguard_Watch_Studio::text($in[$key])), 0, $n, 'UTF-8')
				: '';
		};
		$text = trim($short('text', 300));

		if ($text === '' || $text === 'Script error.') {
			return;
		}

		$file = (string) parse_url($short('file', 300), PHP_URL_PATH);
		$page = self::path($short('page', 200));
		$id = md5(Webguard_Watch_Studio_Errors::shape($text) . $file);
		$hour = date('Y-m-d H:i:s', time() - 3600);

		// A flood of made-up reports stays small: 200 kinds an hour, 2000 in all.
		$n = $this->db->query(
			"SELECT COUNT(*) AS n, SUM(first > '" . $hour . "') AS fresh FROM " . $this->core->table('browser')
		)->row;
		$have = $this->db->query('SELECT mark FROM ' . $this->core->table('browser') . " WHERE mark = '" . $id . "'")
			->row;

		if (!$have && (int) $n['fresh'] >= 200) {
			return;
		}

		if (!$have && (int) $n['n'] >= 2000) {
			$this->db->query(
				'DELETE FROM ' .
					$this->core->table('browser') .
					" WHERE n < 3 AND last < '" .
					date('Y-m-d H:i:s', time() - 86400) .
					"' ORDER BY last LIMIT 200"
			);

			if (!$this->db->countAffected()) {
				return;
			}
		}

		$now = date('Y-m-d H:i:s');
		$this->db->query(
			'INSERT INTO ' .
				$this->core->table('browser') .
				" SET mark = '" .
				$id .
				"', text = '" .
				$this->db->escape($text) .
				"', file = '" .
				$this->db->escape(mb_substr($file, 0, 190, 'UTF-8')) .
				"', line = " .
				(isset($in['line']) && is_scalar($in['line']) ? max(0, min(9999999, (int) $in['line'])) : 0) .
				", page = '" .
				$this->db->escape($page) .
				"', n = 1, first = '" .
				$now .
				"', last = '" .
				$now .
				"', old = 0 ON DUPLICATE KEY UPDATE n = n + 1, last = VALUES(last), page = VALUES(page)"
		);
	}
}
