<?php
/**
 * SEO Studio: the addresses of pages, and what leads from an old address to its page.
 * A redirect points at a page and not at an address. It goes where the page is now, so it cannot run in a circle or over several steps.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Seo_Studio_Addresses {
	const MOST = 20000;

	private $registry;
	private $core;

	public function __construct($registry, $core) {
		$this->registry = $registry;
		$this->core = $core;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public static function ref($type, $id) {
		$keys = Webguard_Seo_Studio::keys();

		return isset($keys[$type]) ? $keys[$type] . '=' . (int) $id : '';
	}

	public static function pageOf($ref) {
		foreach (Webguard_Seo_Studio::keys() as $type => $key) {
			if (preg_match('/^' . $key . '=(\d+)$/D', (string) $ref, $m)) {
				return [$type, (int) $m[1]];
			}
		}

		return ['', 0];
	}

	// ---- in the store ----

	// Where a visitor who asks for an address that is not there goes, or ''.
	public function lead($asked) {
		$asked = trim(Webguard_Seo_Studio::utf8((string) $asked), '/');

		if ($asked === '' || strlen($asked) > 500) {
			return '';
		}

		$store = (int) $this->config->get('config_store_id');
		$row = strlen($asked) <= 190 ? $this->redirectOf($asked, $store) : [];

		if ($row) {
			$path = $this->now($row, $store);
			$used = $path === '' ? [] : [$row];
		} else {
			$used = [];
			$path = [];
			$parts = explode('/', $asked);

			if (count($parts) > 12) {
				return '';
			}

			foreach ($parts as $part) {
				if (
					$this->db->query(
						'SELECT seo_url_id FROM `' .
							DB_PREFIX .
							"seo_url` WHERE keyword = '" .
							$this->db->escape($part) .
							"' AND store_id = " .
							$store .
							' LIMIT 1'
					)->row
				) {
					$path[] = $part;

					continue;
				}

				$row = strlen($part) <= 190 ? $this->redirectOf($part, $store) : [];
				$now = $row ? $this->now($row, $store) : '';

				if ($now === '') {
					return '';
				}

				$path[] = $now;
				$used[] = $row;
			}

			$path = $used ? implode('/', $path) : '';
		}

		if ($path === '' || $path === $asked) {
			return '';
		}

		foreach ($used as $row) {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('redirect') .
					" SET n = n + 1, last = '" .
					date('Y-m-d H:i:s') .
					"' WHERE redirect_id = " .
					(int) $row['redirect_id']
			);
		}

		return $path;
	}

	private function redirectOf($path, $store) {
		return $this->db->query(
			'SELECT redirect_id, query, lang FROM ' .
				$this->core->table('redirect') .
				" WHERE path = '" .
				$this->db->escape($path) .
				"' AND store = " .
				(int) $store
		)->row;
	}

	// The address of a page at this moment. A page that is switched off or not in this store has none to lead to.
	private function now($row, $store) {
		[$type, $id] = self::pageOf($row['query']);

		if (
			$type === '' ||
			!$this->db->query(
				'SELECT 1 AS x FROM `' .
					DB_PREFIX .
					$type .
					'` WHERE ' .
					$type .
					'_id = ' .
					$id .
					($type === 'manufacturer' ? '' : ' AND status = 1') .
					($type === 'product' ? ' AND date_available <= NOW()' : '') .
					' AND EXISTS (SELECT 1 FROM `' .
					DB_PREFIX .
					$type .
					'_to_store` s WHERE s.' .
					$type .
					'_id = ' .
					$id .
					' AND s.store_id = ' .
					(int) $store .
					')'
			)->row
		) {
			return '';
		}

		$now = $this->db->query(
			'SELECT keyword FROM `' .
				DB_PREFIX .
				"seo_url` WHERE query = '" .
				$this->db->escape($row['query']) .
				"' AND store_id = " .
				(int) $store .
				" AND keyword <> '' ORDER BY language_id = " .
				(int) $row['lang'] .
				' DESC, seo_url_id LIMIT 1'
		)->row;

		return $now ? Webguard_Seo_Studio::text($now['keyword']) : '';
	}

	// ---- changing ----

	public function current($type, $id, $lang, $store) {
		$row = $this->db->query(
			'SELECT keyword FROM `' .
				DB_PREFIX .
				"seo_url` WHERE query = '" .
				$this->db->escape(self::ref($type, $id)) .
				"' AND store_id = " .
				(int) $store .
				' AND language_id = ' .
				(int) $lang .
				' ORDER BY seo_url_id LIMIT 1'
		)->row;

		return $row ? (string) $row['keyword'] : '';
	}

	// '' when an address may be used, else what stands in the way.
	public function wrong($new) {
		if (
			$new === '' ||
			mb_strlen($new, 'UTF-8') > 120 ||
			strlen($new) > 190 ||
			!preg_match('/^[\p{L}\p{M}\p{N}.~-]+$/Du', $new) ||
			mb_strtolower($new, 'UTF-8') !== $new ||
			strpos($new, '..') !== false ||
			$new[0] === '.'
		) {
			return 'letters';
		}

		return $new === 'index.php' || $this->inFolder($new) ? 'reserved' : '';
	}

	// Folders and files of the store answer before any address does.
	private function inFolder($path) {
		$root = dirname(rtrim(defined('DIR_CATALOG') ? DIR_CATALOG : DIR_APPLICATION, '/')) . '/' . $path;

		return @is_dir($root) || @is_file($root);
	}

	// Which other page of the store answers at this address.
	public function taken($new, $store, $ref) {
		$row = $this->db->query(
			'SELECT query FROM `' .
				DB_PREFIX .
				"seo_url` WHERE keyword = '" .
				$this->db->escape($new) .
				"' AND store_id = " .
				(int) $store .
				" AND query <> '" .
				$this->db->escape($ref) .
				"' LIMIT 1"
		)->row;

		if (!$row) {
			return '';
		}

		[$type, $id] = self::pageOf($row['query']);
		$page =
			$type === ''
				? []
				: $this->db->query(
					'SELECT name FROM ' .
						$this->core->table('page') .
						" WHERE type = '" .
						$type .
						"' AND id = " .
						$id .
						' AND lang = ' .
						$this->core->main()
				)->row;

		return $page && $page['name'] !== ''
			? Webguard_Seo_Studio::text($page['name'])
			: Webguard_Seo_Studio::text($row['query']);
	}

	private function exists($type, $id) {
		return in_array($type, Webguard_Seo_Studio::types(), true) &&
			$this->db->query('SELECT 1 AS x FROM `' . DB_PREFIX . $type . '` WHERE ' . $type . '_id = ' . (int) $id)
				->row;
	}

	private function write($ref, $lang, $store, $new) {
		$row = $this->db->query(
			'SELECT seo_url_id FROM `' .
				DB_PREFIX .
				"seo_url` WHERE query = '" .
				$this->db->escape($ref) .
				"' AND store_id = " .
				(int) $store .
				' AND language_id = ' .
				(int) $lang .
				' ORDER BY seo_url_id LIMIT 1'
		)->row;

		if ($row) {
			$this->db->query(
				'UPDATE `' .
					DB_PREFIX .
					"seo_url` SET keyword = '" .
					$this->db->escape($new) .
					"' WHERE seo_url_id = " .
					(int) $row['seo_url_id']
			);
		} else {
			$this->db->query(
				'INSERT INTO `' .
					DB_PREFIX .
					'seo_url` SET store_id = ' .
					(int) $store .
					', language_id = ' .
					(int) $lang .
					", query = '" .
					$this->db->escape($ref) .
					"', keyword = '" .
					$this->db->escape($new) .
					"'"
			);
		}

		// A change made here is not one made elsewhere.
		$this->db->query(
			'UPDATE ' .
				$this->core->table('addr') .
				" SET keyword = '" .
				$this->db->escape($new) .
				"' WHERE query = '" .
				$this->db->escape($ref) .
				"' AND store = " .
				(int) $store .
				' AND lang = ' .
				(int) $lang
		);
	}

	// Gives a page another address. Returns array(result, more). $was is what the person saw, null when nobody looked.
	public function change($type, $id, $lang, $store, $was, $new, $batch, $how, $redirect = true) {
		$ref = self::ref($type, $id);
		$languages = $this->core->languages();
		$stores = $this->core->stores();

		if (
			$ref === '' ||
			!isset($languages[(int) $lang]) ||
			!isset($stores[(int) $store]) ||
			!$this->exists($type, $id)
		) {
			return ['missing', ''];
		}

		$old = $this->current($type, $id, $lang, $store);

		if ($was !== null && Webguard_Seo_Studio::text($old) !== $was) {
			return ['stale', Webguard_Seo_Studio::text($old)];
		}

		if (Webguard_Seo_Studio::text($old) === $new) {
			return ['same', ''];
		}

		$wrong = $this->wrong($new);

		if ($wrong !== '') {
			return [$wrong, ''];
		}

		$taken = $this->taken($new, $store, $ref);

		if ($taken !== '') {
			return ['taken', $taken];
		}

		$this->core->texts()->note($batch, $type, $id, $lang, $store, 'address', $old, $new, $how);
		$this->write($ref, $lang, $store, $new);

		return ['changed', $this->after($old, $new, $ref, $lang, $store, $redirect)];
	}

	// An address in use needs no redirect from it. The one left behind gets one, if nothing else answers there.
	private function after($old, $new, $ref, $lang, $store, $redirect) {
		if ($new !== '') {
			$this->db->query(
				'DELETE FROM ' .
					$this->core->table('redirect') .
					' WHERE store = ' .
					(int) $store .
					" AND path = '" .
					$this->db->escape(Webguard_Seo_Studio::text($new)) .
					"'"
			);
		}

		$more = $redirect && $old !== '' ? $this->add(Webguard_Seo_Studio::text($old), $ref, $lang, $store) : '';
		$this->event();

		return $more;
	}

	// 'added', or why no redirect was needed or possible: 'live', 'watch', 'log', 'full', 'long'.
	public function add($path, $ref, $lang, $store) {
		$path = trim($path, '/');

		if ($path === '' || strlen($path) > 190 || preg_match('/[\x00-\x1F\x7F<>"\\\\?#]/', $path)) {
			return 'long';
		}

		$live = true;

		foreach (explode('/', $path) as $part) {
			$live =
				$live &&
				$this->db->query(
					'SELECT seo_url_id FROM `' .
						DB_PREFIX .
						"seo_url` WHERE keyword = '" .
						$this->db->escape($part) .
						"' AND store_id = " .
						(int) $store .
						' LIMIT 1'
				)->row;
		}

		if ($live || strpos($path, '..') !== false || $path === 'index.php' || $this->inFolder($path)) {
			return 'live';
		}

		$other = $this->elsewhere($path);

		if ($other !== '') {
			return $other;
		}

		if (
			(int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->core->table('redirect'))->row['n'] >=
			self::MOST
		) {
			return 'full';
		}

		$this->db->query(
			'INSERT INTO ' .
				$this->core->table('redirect') .
				' SET store = ' .
				(int) $store .
				", path = '" .
				$this->db->escape($path) .
				"', query = '" .
				$this->db->escape($ref) .
				"', lang = " .
				(int) $lang .
				", n = 0, added = '" .
				date('Y-m-d H:i:s') .
				"' ON DUPLICATE KEY UPDATE query = VALUES(query), lang = VALUES(lang)"
		);

		return 'added';
	}

	// Watch Studio and Log Studio redirect lost pages too. What they already do is left to them.
	private function elsewhere($path) {
		foreach (['watch' => 'webguard_watch_redirect', 'log' => 'webguard_log_lead'] as $name => $table) {
			if (
				$this->db->query(
					"SHOW TABLES LIKE '" . $this->db->escape(str_replace('_', '\\_', DB_PREFIX . $table)) . "'"
				)->num_rows &&
				$this->db->query(
					'SELECT path FROM `' .
						DB_PREFIX .
						$table .
						"` WHERE path = '/" .
						$this->db->escape($path) .
						"' LIMIT 1"
				)->row
			) {
				return $name;
			}
		}

		return '';
	}

	public function remove($id) {
		$row = $this->db->query(
			'SELECT query FROM ' . $this->core->table('redirect') . ' WHERE redirect_id = ' . (int) $id
		)->row;
		$this->db->query('DELETE FROM ' . $this->core->table('redirect') . ' WHERE redirect_id = ' . (int) $id);
		$this->event();

		if ($row) {
			$this->core->againAddress([$row['query']]);
		}

		return (bool) $row;
	}

	// The event is in the store only while there is a redirect. It runs before Watch notes a page as lost.
	public function event() {
		$on = (bool) $this->db->query('SELECT redirect_id FROM ' . $this->core->table('redirect') . ' LIMIT 1')->row;
		$have = (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM `' . DB_PREFIX . "event` WHERE code = 'webguard_seo_studio_lead'"
		)->row['n'];

		if ($on !== ($have === 1)) {
			$this->load->model('setting/event');
			$this->model_setting_event->deleteEventByCode('webguard_seo_studio_lead');

			if ($on) {
				$this->model_setting_event->addEvent(
					'webguard_seo_studio_lead',
					'catalog/controller/error/not_found/before',
					Webguard_Seo_Studio::ROUTE . '/lead',
					1,
					-5
				);
			}
		}
	}

	// Puts an address back. 'back', or why it was left as it is.
	public function undo($change) {
		$ref = self::ref($change['type'], $change['id']);
		$now = $this->current($change['type'], $change['id'], $change['lang'], $change['store']);

		if ($ref === '' || $now !== $change['after_text'] || !$this->exists($change['type'], $change['id'])) {
			return 'later';
		}

		$before = $change['before_text'];

		if ($before !== '' && $this->taken($before, $change['store'], $ref) !== '') {
			return 'taken';
		}

		if ($before === '') {
			$this->db->query(
				'DELETE FROM `' .
					DB_PREFIX .
					"seo_url` WHERE query = '" .
					$this->db->escape($ref) .
					"' AND store_id = " .
					(int) $change['store'] .
					' AND language_id = ' .
					(int) $change['lang'] .
					" AND keyword = '" .
					$this->db->escape($now) .
					"'"
			);
			$this->event();
		} else {
			$this->write($ref, $change['lang'], $change['store'], $before);
			// The address that goes may have been found in the meantime.
			$this->after($now, $before, $ref, $change['lang'], $change['store'], true);
		}

		return 'back';
	}

	// An address kept for a page that is no longer there.
	public function forget($mark, $batch) {
		$row = $this->db->query(
			'SELECT ref, lang, store, note FROM ' .
				$this->core->table('item') .
				" WHERE code = 'x_gone' AND mark = '" .
				$this->db->escape($mark) .
				"' AND state <> 'gone'"
		)->row;

		if (!$row) {
			return false;
		}

		[$type, $id] = self::pageOf($row['ref']);

		if ($type === '' || $this->exists($type, $id)) {
			return false;
		}

		$this->core
			->texts()
			->note(
				$batch,
				$type,
				$id,
				$row['lang'],
				$row['store'],
				'forget',
				$this->current($type, $id, $row['lang'], $row['store']),
				'',
				''
			);
		$this->db->query(
			'DELETE FROM `' .
				DB_PREFIX .
				"seo_url` WHERE query = '" .
				$this->db->escape($row['ref']) .
				"' AND store_id = " .
				(int) $row['store'] .
				' AND language_id = ' .
				(int) $row['lang']
		);
		$this->core->againAddress([$row['ref']]);

		return true;
	}

	public function undoForget($change) {
		$ref = self::ref($change['type'], $change['id']);

		if (
			$ref === '' ||
			$this->current($change['type'], $change['id'], $change['lang'], $change['store']) !== '' ||
			$this->taken($change['before_text'], $change['store'], $ref) !== ''
		) {
			return 'later';
		}

		$this->write($ref, $change['lang'], $change['store'], $change['before_text']);

		return 'back';
	}

	public function redirects($find, $page) {
		$like = $find !== '' ? " WHERE r.path LIKE '%" . $this->db->escape(addcslashes($find, '\\%_')) . "%'" : '';
		$from = ' FROM ' . $this->core->table('redirect') . ' r';
		$rows = $this->db->query(
			'SELECT r.redirect_id AS rid, r.store, r.path, r.query, r.lang, r.n, r.last, r.added' .
				$from .
				$like .
				' ORDER BY r.n DESC, r.redirect_id DESC LIMIT ' .
				max(0, (int) $page) * 50 .
				', 50'
		)->rows;

		foreach ($rows as &$row) {
			[$row['type'], $row['id']] = self::pageOf($row['query']);
			$name =
				$row['type'] === ''
					? []
					: $this->db->query(
						'SELECT name FROM ' .
							$this->core->table('page') .
							" WHERE type = '" .
							$row['type'] .
							"' AND id = " .
							(int) $row['id'] .
							' AND lang = ' .
							$this->core->main() .
							' AND gone = 0'
					)->row;
			$row['name'] = $name ? Webguard_Seo_Studio::text($name['name']) : '';
			$row['path'] = Webguard_Seo_Studio::utf8($row['path']);
			$row['now'] = $this->now($row, $row['store']);
		}

		unset($row);
		$sum = $this->db->query('SELECT COUNT(*) AS n, COALESCE(SUM(n), 0) AS hits' . $from)->row;

		return [
			'rows' => $rows,
			'count' =>
				$like === ''
					? (int) $sum['n']
					: (int) $this->db->query('SELECT COUNT(*) AS n' . $from . $like)->row['n'],
			'all' => (int) $sum['n'],
			'hits' => (int) $sum['hits']
		];
	}

	// Every address of the store that belongs to a page, with the page.
	public function addresses($store, $find, $page, $types) {
		$keys = Webguard_Seo_Studio::keys();
		$parts = [];

		foreach ($types as $type) {
			if (isset($keys[$type])) {
				$parts[] = "su.query LIKE '" . str_replace('_', '\\_', $keys[$type]) . "=%'";
			}
		}

		$where =
			' FROM `' .
			DB_PREFIX .
			"seo_url` su WHERE su.keyword <> ''" .
			($store >= 0 ? ' AND su.store_id = ' . (int) $store : '') .
			' AND (' .
			($parts ? implode(' OR ', $parts) : '0') .
			')';

		if ($find !== '') {
			$like = "'%" . $this->db->escape(addcslashes($find, '\\%_')) . "%'";
			$refs = [];

			foreach (
				$this->db->query(
					'SELECT DISTINCT type, id FROM ' .
						$this->core->table('page') .
						' WHERE gone = 0 AND name LIKE ' .
						$like .
						' LIMIT 300'
				)->rows
				as $row
			) {
				$refs[] = "'" . self::ref($row['type'], $row['id']) . "'";
			}

			$where .=
				' AND (su.keyword LIKE ' . $like . ($refs ? ' OR su.query IN (' . implode(',', $refs) . ')' : '') . ')';
		}

		$rows = $this->db->query(
			'SELECT su.query AS ref, su.keyword, su.language_id AS lang, su.store_id AS store' .
				$where .
				' ORDER BY su.query, su.store_id, su.language_id LIMIT ' .
				max(0, (int) $page) * 50 .
				', 50'
		)->rows;

		foreach ($rows as &$row) {
			[$row['type'], $row['id']] = self::pageOf($row['ref']);
			$name = $this->db->query(
				'SELECT name FROM ' .
					$this->core->table('page') .
					" WHERE type = '" .
					$row['type'] .
					"' AND id = " .
					(int) $row['id'] .
					' AND lang IN (' .
					(int) $row['lang'] .
					', ' .
					$this->core->main() .
					') AND gone = 0 ORDER BY lang = ' .
					(int) $row['lang'] .
					' DESC LIMIT 1'
			)->row;
			$row['name'] = $name ? Webguard_Seo_Studio::text($name['name']) : '';
			$row['keyword'] = Webguard_Seo_Studio::text($row['keyword']);
		}

		unset($row);

		return ['rows' => $rows, 'count' => (int) $this->db->query('SELECT COUNT(*) AS n' . $where)->row['n']];
	}

	// Addresses for pages without one, from their names. Each is free when it is proposed.
	public function propose($after, $limit, $types, $store, $lang, $keep) {
		$languages = $this->core->languages();
		$in = "'" . implode("','", array_intersect(Webguard_Seo_Studio::types(), $types)) . "'";
		$where =
			"i.code = 'x_none' AND i.state <> 'gone' AND i.off = 0 AND i.type IN (" .
			$in .
			')' .
			($store >= 0 ? ' AND i.store = ' . (int) $store : '') .
			($lang ? ' AND i.lang = ' . (int) $lang : '');
		$rows = $this->db->query(
			'SELECT i.mark, i.type, i.id, i.lang, i.store, i.ref, p.name AS own, i.name FROM ' .
				$this->core->table('item') .
				' i LEFT JOIN ' .
				$this->core->table('page') .
				' p ON (p.type = i.type AND p.id = i.id AND p.lang = i.lang AND p.gone = 0) WHERE ' .
				$where .
				" AND i.mark > '" .
				$this->db->escape($after) .
				"' ORDER BY i.mark LIMIT " .
				(int) $limit
		)->rows;
		$out = [];
		$given = [];
		$last = '';

		foreach ($rows as $row) {
			$last = $row['mark'];
			$name = Webguard_Seo_Studio::text($row['own'] !== null && $row['own'] !== '' ? $row['own'] : $row['name']);
			$base = Webguard_Seo_Studio_Letters::address(
				$name,
				isset($languages[(int) $row['lang']]) ? $languages[(int) $row['lang']]['code'] : '',
				$keep
			);

			if ($base === '') {
				continue;
			}

			$text = $base;

			// A second page of the same name gets a number.
			for (
				$n = 2;
				$n < 60 &&
				($this->wrong($text) !== '' ||
					$this->taken($text, $row['store'], $row['ref']) !== '' ||
					(isset($given[$row['store'] . '/' . $text]) &&
						$given[$row['store'] . '/' . $text] !== $row['ref']));
				$n++
			) {
				$text = $base . '-' . ($n < 20 ? $n : (int) $row['id'] . ($n > 20 ? '-' . $n : ''));
			}

			$given[$row['store'] . '/' . $text] = $row['ref'];
			$out[] = [
				'type' => $row['type'],
				'id' => (int) $row['id'],
				'lang' => (int) $row['lang'],
				'store' => (int) $row['store'],
				'name' => $name,
				'old' => '',
				'text' => $text
			];
		}

		return [
			'rows' => $out,
			'after' => $last,
			'done' => count($rows) < $limit,
			'count' => (int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' . $this->core->table('item') . ' i WHERE ' . $where
			)->row['n']
		];
	}
}
