<?php
/**
 * SEO Studio: titles, descriptions, names, headings and picture texts of many pages, with the way back of every change.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Seo_Studio_Texts {
	private $registry;
	private $core;
	private $tax;
	private $currency;

	public function __construct($registry, $core) {
		$this->registry = $registry;
		$this->core = $core;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// OpenCart keeps these texts with & and quotes written as HTML, the same way its own form does.
	public static function stored($text) {
		return htmlspecialchars($text, ENT_COMPAT, 'UTF-8');
	}

	public function note($batch, $type, $id, $lang, $store, $field, $before, $after, $how) {
		$this->db->query(
			'INSERT INTO ' .
				$this->core->table('change') .
				" SET batch = '" .
				$this->db->escape($batch) .
				"', type = '" .
				$this->db->escape($type) .
				"', id = " .
				(int) $id .
				', lang = ' .
				(int) $lang .
				', store = ' .
				(int) $store .
				", field = '" .
				$this->db->escape($field) .
				"', before_text = '" .
				$this->db->escape($before) .
				"', after_text = '" .
				$this->db->escape($after) .
				"', how = '" .
				$this->db->escape($how) .
				"', user_id = " .
				(int) $this->user->getId() .
				", made = '" .
				date('Y-m-d H:i:s') .
				"', undone = 0"
		);
	}

	// The column a field is kept in, or '' where the kind of page has none.
	private static function column($type, $field) {
		if (!in_array($type, Webguard_Seo_Studio::types(), true)) {
			return '';
		}

		if ($field === 'name') {
			return $type === 'information' ? 'title' : 'name';
		}

		return $type !== 'manufacturer' && in_array($field, ['meta_title', 'meta_description'], true)
			? $field
			: ($type !== 'manufacturer' && $field === 'body'
				? 'description'
				: '');
	}

	private static function where($type, $id, $lang) {
		return $type === 'manufacturer'
			? '`' . DB_PREFIX . 'manufacturer` WHERE manufacturer_id = ' . (int) $id
			: '`' .
					DB_PREFIX .
					$type .
					'_description` WHERE ' .
					$type .
					'_id = ' .
					(int) $id .
					' AND language_id = ' .
					(int) $lang;
	}

	// What stands there now, as it is in the database. Null when there is no such text.
	public function current($type, $id, $lang, $field) {
		$column = self::column($type, $field);

		if ($column === '') {
			return null;
		}

		$row = $this->db->query('SELECT `' . $column . '` AS value FROM ' . self::where($type, $id, $lang) . ' LIMIT 1')
			->row;

		return $row ? (string) $row['value'] : null;
	}

	private function put($type, $id, $lang, $field, $value) {
		[$table, $where] = explode(' WHERE ', self::where($type, $id, $lang), 2);
		$this->db->query(
			'UPDATE ' .
				$table .
				' SET `' .
				self::column($type, $field) .
				"` = '" .
				$this->db->escape($value) .
				"' WHERE " .
				$where
		);
		$this->cache->delete($type);
	}

	public static function longest($type, $field) {
		return $field === 'name' ? ($type === 'information' || $type === 'manufacturer' ? 64 : 255) : 255;
	}

	// Changes one text. Returns array(result, more). $was is what the person saw, null when nobody looked.
	public function change($type, $id, $lang, $field, $was, $text, $batch, $how = '') {
		$old = $this->current($type, $id, $lang, $field);

		if ($old === null || !in_array($field, ['name', 'meta_title', 'meta_description'], true)) {
			return ['missing', ''];
		}

		if ($was !== null && Webguard_Seo_Studio::text($old) !== $was) {
			return ['stale', Webguard_Seo_Studio::text($old)];
		}

		$text = trim((string) preg_replace('/\s+/u', ' ', Webguard_Seo_Studio::utf8((string) $text)));
		$new = self::stored($text);

		if ($new === $old || $text === Webguard_Seo_Studio::text($old)) {
			return ['same', ''];
		}

		if ($field === 'name' && mb_strlen($text, 'UTF-8') < ($type === 'information' ? 3 : 1)) {
			return ['empty', ''];
		}

		if (
			mb_strlen($new, 'UTF-8') > self::longest($type, $field) ||
			($field !== 'name' && mb_strlen($text, 'UTF-8') > 200)
		) {
			return ['long', ''];
		}

		$this->note($batch, $type, $id, $type === 'manufacturer' ? 0 : $lang, 0, $field, $old, $new, $how);
		$this->put($type, $id, $lang, $field, $new);
		$this->again($type, $id, $lang);

		return ['changed', ''];
	}

	// A brand has one name for every language.
	private function again($type, $id, $lang) {
		foreach ($type === 'manufacturer' ? array_keys($this->core->languages()) : [$lang] as $one) {
			$this->core->again($type, $id, $one);
		}
	}

	// ---- undo ----

	// Puts back what stood there, unless somebody has changed it since. A large change goes in portions, newest first.
	public function undo($batch, $below = 0) {
		$out = ['back' => 0, 'kept' => 0, 'names' => [], 'next' => 0];
		$refs = [];
		$seen = 0;

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->core->table('change') .
					" WHERE batch = '" .
					$this->db->escape($batch) .
					"' AND undone = 0" .
					($below ? ' AND change_id < ' . (int) $below : '') .
					' ORDER BY change_id DESC LIMIT 100'
			)->rows
			as $c
		) {
			$seen++;
			$out['next'] = (int) $c['change_id'];

			if ($c['field'] === 'address' || $c['field'] === 'forget') {
				$done =
					$c['field'] === 'address'
						? $this->core->addresses()->undo($c)
						: $this->core->addresses()->undoForget($c);
				$refs[] = Webguard_Seo_Studio_Addresses::ref($c['type'], $c['id']);

				if ($done === 'back' && $c['field'] === 'address' && (int) $c['store'] === 0) {
					$this->core->againKeyword($c['type'], $c['id'], $c['lang']);
				}
			} else {
				$now = $this->current($c['type'], $c['id'], $c['lang'], $c['field']);
				$done = $now !== null && $now === $c['after_text'] ? 'back' : 'later';

				if ($done === 'back') {
					$this->put($c['type'], $c['id'], $c['lang'], $c['field'], $c['before_text']);
					$this->again($c['type'], $c['id'], $c['lang']);
				}
			}

			if ($done !== 'back') {
				$out['kept']++;

				if (count($out['names']) < 10) {
					$out['names'][] = $this->nameOf($c['type'], $c['id'], $c['lang']);
				}

				continue;
			}

			$this->db->query(
				'UPDATE ' . $this->core->table('change') . ' SET undone = 1 WHERE change_id = ' . (int) $c['change_id']
			);
			$out['back']++;
		}

		$out['next'] = $seen === 100 ? $out['next'] : 0;
		$this->core->againAddress($refs);

		return $out;
	}

	private function nameOf($type, $id, $lang) {
		$row = $this->db->query(
			'SELECT name FROM ' .
				$this->core->table('page') .
				" WHERE type = '" .
				$this->db->escape($type) .
				"' AND id = " .
				(int) $id .
				' ORDER BY lang = ' .
				(int) $lang .
				' DESC LIMIT 1'
		)->row;

		return $row ? Webguard_Seo_Studio::text($row['name']) : '';
	}

	public function changes($page) {
		$rows = $this->db->query(
			'SELECT c.batch, MAX(c.change_id) AS last, MAX(c.made) AS made, COUNT(*) AS n, SUM(c.undone) AS undone, COUNT(DISTINCT c.type, c.id, c.lang) AS things, MAX(c.type) AS type, MAX(c.id) AS id, MAX(c.lang) AS lang, MAX(c.field) AS field, MAX(c.how) AS how, MAX(c.user_id) AS user_id FROM ' .
				$this->core->table('change') .
				' c GROUP BY c.batch ORDER BY last DESC LIMIT ' .
				max(0, (int) $page) * 20 .
				', 20'
		)->rows;

		foreach ($rows as &$row) {
			$one = $this->db->query(
				'SELECT before_text, after_text, type, id, lang, field FROM ' .
					$this->core->table('change') .
					' WHERE change_id = ' .
					(int) $row['last']
			)->row;
			$user = $this->db->query(
				'SELECT username FROM `' . DB_PREFIX . 'user` WHERE user_id = ' . (int) $row['user_id']
			)->row;
			$row['username'] = $user ? Webguard_Seo_Studio::text($user['username']) : '';
			$row['name'] = $this->nameOf($one['type'], $one['id'], $one['lang']);
			$row['type'] = $one['type'];
			$row['field'] = $one['field'];
			$row['before_text'] = mb_substr(Webguard_Seo_Studio::text($one['before_text']), 0, 300, 'UTF-8');
			$row['after_text'] = mb_substr(Webguard_Seo_Studio::text($one['after_text']), 0, 300, 'UTF-8');
		}

		unset($row);

		return [
			'rows' => $rows,
			'count' => (int) $this->db->query('SELECT COUNT(DISTINCT batch) AS n FROM ' . $this->core->table('change'))
				->row['n']
		];
	}

	public function typesIn($batch) {
		return array_column(
			$this->db->query(
				'SELECT DISTINCT type FROM ' .
					$this->core->table('change') .
					" WHERE batch = '" .
					$this->db->escape($batch) .
					"'"
			)->rows,
			'type'
		);
	}

	// ---- the sheet ----

	private function filter($in) {
		$f = Webguard_Seo_Studio::flags();
		$groups = [
			'missing' => $f['t_none'] | $f['d_none'] | $f['n_none'],
			'same' => $f['t_same'] | $f['d_same'],
			'long' => $f['t_long'] | $f['d_long'],
			'short' => $f['t_short'] | $f['d_short'],
			'text' => $f['c_thin'] | $f['h_many'] | $f['a_alt']
		];
		$where =
			"p.gone = 0 AND p.type IN ('" .
			implode("','", $in['types']) .
			"')" .
			($in['off'] ? '' : ' AND p.off = 0') .
			($in['lang'] ? ' AND p.lang = ' . (int) $in['lang'] : '');

		// Brands have one name for all languages. One row of each is enough.
		if (!$in['lang']) {
			$where .= " AND (p.type <> 'manufacturer' OR p.lang = " . $this->core->main() . ')';
		}

		if (isset($groups[$in['state']])) {
			$where .= ' AND p.flags & ' . $groups[$in['state']] . ' > 0';
		} elseif (isset($f[$in['state']])) {
			$where .= ' AND p.flags & ' . $f[$in['state']] . ' > 0';
		} elseif ($in['state'] === 'changed') {
			$where .=
				' AND EXISTS (SELECT 1 FROM ' .
				$this->core->table('change') .
				" c WHERE c.type = p.type AND c.id = p.id AND (c.lang = p.lang OR c.type = 'manufacturer') AND c.undone = 0)";
		} elseif ($in['state'] === 'noaddress') {
			$where .=
				' AND EXISTS (SELECT 1 FROM ' .
				$this->core->table('item') .
				" i WHERE i.code = 'x_none' AND i.type = p.type AND i.id = p.id AND i.lang = p.lang AND i.store = " .
				(int) $in['store'] .
				" AND i.state <> 'gone')";
		}

		if ($in['find'] !== '') {
			$like = "'%" . $this->db->escape(addcslashes($in['find'], '\\%_')) . "%'";
			$where .=
				' AND (p.name LIKE ' .
				$like .
				' OR p.title LIKE ' .
				$like .
				' OR p.description LIKE ' .
				$like .
				' OR p.keyword LIKE ' .
				$like .
				')';
		}

		return $where;
	}

	// One page of the sheet. Which pages comes from the last look, what stands in them from the store as it is now.
	public function sheet($in) {
		$orders = [
			'name' => 'p.name, p.type, p.id, p.lang',
			'views' => 'p.views DESC, p.type, p.id, p.lang',
			'title' => 'p.title, p.type, p.id, p.lang',
			'wide' => 'p.tw DESC, p.type, p.id, p.lang'
		];
		$where = $this->filter($in);
		$size = 50;
		$rows = $this->db->query(
			'SELECT p.type, p.id, p.lang, p.name, p.flags, p.off, p.views FROM ' .
				$this->core->table('page') .
				' p WHERE ' .
				$where .
				' ORDER BY ' .
				(isset($orders[$in['sort']])
					? $orders[$in['sort']]
					: 'p.type = \'product\' DESC, p.type, p.name, p.id, p.lang') .
				' LIMIT ' .
				max(0, (int) $in['page']) * $size .
				', ' .
				$size
		)->rows;

		return [
			'rows' => $this->now($rows, (int) $in['store']),
			'count' => (int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' . $this->core->table('page') . ' p WHERE ' . $where
			)->row['n'],
			'size' => $size,
			'looked' => $this->core->state('looked')
		];
	}

	// The texts as they are at this moment.
	public function now($rows, $store) {
		$ids = [];
		$texts = [];
		$refs = [];

		foreach ($rows as $row) {
			$ids[$row['type']][(int) $row['id']] = (int) $row['id'];
			$refs[] = "'" . Webguard_Seo_Studio_Addresses::ref($row['type'], $row['id']) . "'";
		}

		foreach ($ids as $type => $some) {
			$list = implode(',', $some);
			$sql =
				$type === 'manufacturer'
					? "SELECT manufacturer_id AS id, 0 AS lang, name, '' AS meta_title, '' AS meta_description, '' AS body FROM `" .
						DB_PREFIX .
						'manufacturer` WHERE manufacturer_id IN (' .
						$list .
						')'
					: 'SELECT ' .
						$type .
						'_id AS id, language_id AS lang, ' .
						($type === 'information' ? 'title' : 'name') .
						' AS name, meta_title, meta_description, description AS body FROM `' .
						DB_PREFIX .
						$type .
						'_description` WHERE ' .
						$type .
						'_id IN (' .
						$list .
						')';

			foreach ($this->db->query($sql)->rows as $row) {
				$texts[$type . ':' . $row['id'] . ':' . $row['lang']] = $row;
			}
		}

		$keywords = [];

		foreach (
			$refs
				? $this->db->query(
					'SELECT query, language_id, keyword FROM `' .
						DB_PREFIX .
						'seo_url` WHERE store_id = ' .
						(int) $store .
						' AND query IN (' .
						implode(',', array_unique($refs)) .
						') ORDER BY seo_url_id DESC'
				)->rows
				: []
			as $row
		) {
			$keywords[$row['query'] . '/' . $row['language_id']] = Webguard_Seo_Studio::text($row['keyword']);
		}

		$out = [];

		foreach ($rows as $row) {
			$brand = $row['type'] === 'manufacturer';
			$key = $row['type'] . ':' . $row['id'] . ':' . ($brand ? 0 : $row['lang']);

			if (!isset($texts[$key])) {
				// No text in this language at all. OpenCart's own form makes the first one.
				$texts[$key] = null;
			}

			$t = $texts[$key];
			$body = $t ? Webguard_Seo_Studio::text($t['body']) : '';
			$ref = Webguard_Seo_Studio_Addresses::ref($row['type'], $row['id']) . '/' . $row['lang'];
			preg_match_all('/<h[1-6]\b/i', $body, $heads);
			preg_match_all('/<img\b[^>]*>/i', $body, $pictures);
			$bare = preg_grep('/\balt\s*=\s*["\'][^"\']*\S[^"\']*["\']/i', $pictures[0], PREG_GREP_INVERT);
			$out[] = [
				'type' => $row['type'],
				'id' => (int) $row['id'],
				'lang' => (int) $row['lang'],
				'label' => Webguard_Seo_Studio::text($row['name']),
				'flags' => (int) $row['flags'],
				'off' => (int) $row['off'],
				'views' => (int) $row['views'],
				'none' => $t === null,
				'name' => $t ? Webguard_Seo_Studio::text($t['name']) : '',
				'meta_title' => $t ? Webguard_Seo_Studio::text($t['meta_title']) : '',
				'meta_description' => $t ? Webguard_Seo_Studio::text($t['meta_description']) : '',
				'address' => isset($keywords[$ref]) ? $keywords[$ref] : '',
				'heads' => count($heads[0]),
				'pictures' => count($pictures[0]),
				'bare' => count($bare)
			];
		}

		return $out;
	}

	// ---- headings and picture texts inside a description ----

	private static function parts($body) {
		$out = [];

		if (
			preg_match_all('~<h([1-6])\b([^>]*)>(.*?)</h\1\s*>~is', $body, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)
		) {
			foreach ($found as $m) {
				$out[$m[0][1]] = [
					'kind' => 'heading',
					'at' => $m[0][1],
					'all' => $m[0][0],
					'level' => (int) $m[1][0],
					'attributes' => $m[2][0],
					'inner' => $m[3][0],
					'text' => Webguard_Seo_Studio::plain($m[3][0]),
					'simple' => strpos($m[3][0], '<') === false
				];
			}
		}

		if (preg_match_all('~<img\b[^>]*>~i', $body, $found, PREG_OFFSET_CAPTURE)) {
			foreach ($found[0] as $m) {
				$src = preg_match('~\ssrc\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $m[0], $a) ? end($a) : '';
				$alt = preg_match('~\salt\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $m[0], $a) ? end($a) : '';
				$out[$m[1]] = [
					'kind' => 'picture',
					'at' => $m[1],
					'all' => $m[0],
					'src' => html_entity_decode($src, ENT_QUOTES, 'UTF-8'),
					'text' => html_entity_decode($alt, ENT_QUOTES, 'UTF-8')
				];
			}
		}

		ksort($out);

		return array_values($out);
	}

	public function body($type, $id, $lang) {
		$raw = $this->current($type, $id, $lang, 'body');

		if ($raw === null) {
			return null;
		}

		$rows = [];

		foreach (self::parts(Webguard_Seo_Studio::text($raw)) as $part) {
			unset($part['all'], $part['at'], $part['attributes'], $part['inner']);
			$rows[] = $part;
		}

		return [
			'rows' => array_slice($rows, 0, 200),
			'mark' => md5($raw),
			'readable' => mb_check_encoding($raw, 'UTF-8')
		];
	}

	// Writes only the headings and picture texts that were changed, the rest of the description stays letter for letter.
	public function bodySave($type, $id, $lang, $mark, $changes, $batch) {
		$raw = $this->current($type, $id, $lang, 'body');

		if ($raw === null) {
			return 'missing';
		}

		if (md5($raw) !== $mark) {
			return 'stale';
		}

		if (!mb_check_encoding($raw, 'UTF-8')) {
			return 'letters';
		}

		$body = Webguard_Seo_Studio::text($raw);
		$new = $body;

		foreach (array_reverse(self::parts($body), true) as $i => $part) {
			if (!isset($changes[$i]) || !is_array($changes[$i])) {
				continue;
			}

			$text =
				isset($changes[$i]['text']) && is_string($changes[$i]['text'])
					? mb_substr(
						trim((string) preg_replace('/\s+/u', ' ', Webguard_Seo_Studio::utf8($changes[$i]['text']))),
						0,
						300,
						'UTF-8'
					)
					: null;

			if ($part['kind'] === 'picture') {
				if ($text === null || $text === $part['text']) {
					continue;
				}

				$tag = (string) preg_replace(
					'~\salt(\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+))?(?=[\s/>])~i',
					'',
					$part['all']
				);
				$put = (string) preg_replace_callback(
					'~^<img\b~i',
					function ($m) use ($text) {
						return $m[0] . ' alt="' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '"';
					},
					$tag
				);
			} else {
				$level =
					isset($changes[$i]['level']) && is_numeric($changes[$i]['level'])
						? max(1, min(6, (int) $changes[$i]['level']))
						: $part['level'];
				$inner =
					$part['simple'] && $text !== null && $text !== '' && $text !== $part['text']
						? htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8')
						: $part['inner'];
				$put = '<h' . $level . $part['attributes'] . '>' . $inner . '</h' . $level . '>';
				$put = $level === $part['level'] && $inner === $part['inner'] ? $part['all'] : $put;
			}

			$new = substr($new, 0, $part['at']) . $put . substr($new, $part['at'] + strlen($part['all']));
		}

		if ($new === $body) {
			return 'same';
		}

		$stored = self::stored($new);
		$this->note($batch, $type, $id, $lang, 0, 'body', $raw, $stored, '');
		$this->put($type, $id, $lang, 'body', $stored);
		$this->core->again($type, $id, $lang);

		return 'changed';
	}

	// ---- texts from a pattern ----

	public static function tokens() {
		return ['name', 'category', 'brand', 'model', 'price', 'store', 'text'];
	}

	// Pages without a text of their own, and on request those whose text a pattern made and nobody touched since.
	public function make($in, $after, $limit) {
		$f = Webguard_Seo_Studio::flags();
		$field = $in['field'];
		$bit = $field === 'meta_title' ? $f['t_none'] : $f['d_none'];
		$types = array_values(array_diff($in['types'], ['manufacturer']));
		$made =
			'EXISTS (SELECT 1 FROM ' .
			$this->core->table('change') .
			" c WHERE c.type = p.type AND c.id = p.id AND c.lang = p.lang AND c.field = '" .
			$field .
			"' AND c.how = 'pattern' AND c.undone = 0)";
		$where =
			"p.gone = 0 AND p.off = 0 AND p.type IN ('" .
			implode("','", $types) .
			"')" .
			($in['lang'] ? ' AND p.lang = ' . (int) $in['lang'] : '') .
			' AND (p.flags & ' .
			$bit .
			' > 0' .
			($in['again'] ? ' OR ' . $made : '') .
			')';
		$count = (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM ' . $this->core->table('page') . ' p WHERE ' . $where
		)->row['n'];
		$cursor = explode(':', $after);

		if (count($cursor) === 3 && in_array($cursor[0], Webguard_Seo_Studio::types(), true)) {
			$where .=
				" AND (p.type, p.id, p.lang) > ('" .
				$cursor[0] .
				"', " .
				(int) $cursor[1] .
				', ' .
				(int) $cursor[2] .
				')';
		}

		$rows = $this->db->query(
			'SELECT p.type, p.id, p.lang, p.name, p.flags FROM ' .
				$this->core->table('page') .
				' p WHERE ' .
				$where .
				' ORDER BY p.type, p.id, p.lang LIMIT ' .
				(int) $limit
		)->rows;
		$out = [];
		$last = '';

		foreach ($rows as $row) {
			$last = $row['type'] . ':' . $row['id'] . ':' . $row['lang'];
			$old = $this->current($row['type'], $row['id'], $row['lang'], $field);

			if ($old === null) {
				continue;
			}

			// An own text is never written over.
			if (trim(Webguard_Seo_Studio::text($old)) !== '') {
				$c = $this->db->query(
					'SELECT how, after_text FROM ' .
						$this->core->table('change') .
						" WHERE type = '" .
						$row['type'] .
						"' AND id = " .
						(int) $row['id'] .
						' AND lang = ' .
						(int) $row['lang'] .
						" AND field = '" .
						$field .
						"' AND undone = 0 ORDER BY change_id DESC LIMIT 1"
				)->row;

				if (!$in['again'] || !$c || $c['how'] !== 'pattern' || $c['after_text'] !== $old) {
					continue;
				}
			}

			$text = $this->compose($in['pattern'], $field, $row);

			if (
				$text === '' ||
				$text === Webguard_Seo_Studio::text($old) ||
				mb_strlen(self::stored($text), 'UTF-8') > 255
			) {
				continue;
			}

			$out[] = [
				'type' => $row['type'],
				'id' => (int) $row['id'],
				'lang' => (int) $row['lang'],
				'store' => 0,
				'name' => Webguard_Seo_Studio::text($row['name']),
				'old' => Webguard_Seo_Studio::text($old),
				'text' => $text
			];
		}

		return ['rows' => $out, 'after' => $last, 'done' => count($rows) < $limit, 'count' => $count];
	}

	public function compose($pattern, $field, $row) {
		$values = [];

		foreach (self::tokens() as $token) {
			if (strpos($pattern, '{' . $token . '}') !== false) {
				$values['{' . $token . '}'] = $this->value($token, $row);
			}
		}

		$text = strtr($pattern, $values);
		// What stood around an empty word goes with it.
		$text = (string) preg_replace('/\s+/u', ' ', $text);
		$text = (string) preg_replace('/(\s[|–-]\s)(\s*[|–-]\s)+/u', '$1', $text);
		$text = trim((string) preg_replace('/\(\s*\)|\[\s*\]/u', '', $text));
		$text = trim((string) preg_replace('/^[\s|–,-]+|[\s|–,-]+$/u', '', $text));

		if ($field === 'meta_title') {
			while (
				Webguard_Seo_Studio_Width::of($text, 20) > Webguard_Seo_Studio_Width::TITLE &&
				preg_match('/^(.+)(\s[|–-]\s|,\s).*$/u', $text, $m)
			) {
				$text = trim($m[1]);
			}

			return mb_substr($text, 0, 200, 'UTF-8');
		}

		if (mb_strlen($text, 'UTF-8') < 50) {
			return '';
		}

		$text = mb_substr($text, 0, 200, 'UTF-8');

		while (
			Webguard_Seo_Studio_Width::of($text, 14) > Webguard_Seo_Studio_Width::DESCRIPTION ||
			mb_strlen($text, 'UTF-8') > 160
		) {
			$space = mb_strrpos($text, ' ', 0, 'UTF-8');
			$text = rtrim($space ? mb_substr($text, 0, $space, 'UTF-8') : mb_substr($text, 0, -1, 'UTF-8'), ' ,.;:-');
		}

		return $text;
	}

	private function value($token, $row) {
		$p = DB_PREFIX;
		$id = (int) $row['id'];
		$lang = (int) $row['lang'];

		if ($token === 'name') {
			return Webguard_Seo_Studio::text($row['name']);
		}

		if ($token === 'store') {
			return Webguard_Seo_Studio::text($this->config->get('config_name'));
		}

		if ($token === 'text') {
			return mb_substr(
				Webguard_Seo_Studio::plain(
					Webguard_Seo_Studio::text((string) $this->current($row['type'], $id, $lang, 'body'))
				),
				0,
				400,
				'UTF-8'
			);
		}

		if ($token === 'category') {
			$sql =
				$row['type'] === 'product'
					? "SELECT d.name FROM `{$p}product_to_category` t JOIN `{$p}category` c ON (c.category_id = t.category_id AND c.status = 1) JOIN `{$p}category_description` d ON (d.category_id = t.category_id AND d.language_id = {$lang}) WHERE t.product_id = {$id} ORDER BY c.parent_id DESC, c.category_id LIMIT 1"
					: ($row['type'] === 'category'
						? "SELECT d.name FROM `{$p}category` c JOIN `{$p}category_description` d ON (d.category_id = c.parent_id AND d.language_id = {$lang}) WHERE c.category_id = {$id}"
						: '');
			$one = $sql === '' ? [] : $this->db->query($sql)->row;

			return $one ? Webguard_Seo_Studio::text($one['name']) : '';
		}

		if ($row['type'] !== 'product') {
			return '';
		}

		if ($token === 'brand') {
			$one = $this->db->query(
				"SELECT m.name FROM `{$p}product` t JOIN `{$p}manufacturer` m ON (m.manufacturer_id = t.manufacturer_id) WHERE t.product_id = {$id}"
			)->row;

			return $one ? Webguard_Seo_Studio::text($one['name']) : '';
		}

		if ($token === 'model') {
			$one = $this->db->query("SELECT model FROM `{$p}product` WHERE product_id = {$id}")->row;

			return $one ? Webguard_Seo_Studio::text($one['model']) : '';
		}

		return $this->price($id);
	}

	// The price a guest is shown: special price first, with tax when the store shows it with tax.
	private function price($id) {
		$p = DB_PREFIX;
		$row = $this->db->query(
			"SELECT COALESCE((SELECT q.price FROM `{$p}product_discount` q WHERE q.product_id = t.product_id AND q.customer_group_id = " .
				(int) $this->config->get('config_customer_group_id') .
				" AND q.quantity = 1 AND (q.date_start = '0000-00-00' OR q.date_start < NOW()) AND (q.date_end = '0000-00-00' OR q.date_end > NOW()) ORDER BY q.priority ASC, q.price ASC LIMIT 1), t.price) AS price, t.tax_class_id, (SELECT s.price FROM `{$p}product_special` s WHERE s.product_id = t.product_id AND s.customer_group_id = " .
				(int) $this->config->get('config_customer_group_id') .
				" AND (s.date_start = '0000-00-00' OR s.date_start < NOW()) AND (s.date_end = '0000-00-00' OR s.date_end > NOW()) ORDER BY s.priority ASC, s.price ASC LIMIT 1) AS special FROM `{$p}product` t WHERE t.product_id = " .
				(int) $id
		)->row;

		// A store that shows prices only to customers gives none to search engines.
		if (!$row || (int) $this->config->get('config_customer_price')) {
			return '';
		}

		if (!$this->tax) {
			$this->tax = new \Cart\Tax($this->registry);
			$this->currency = new \Cart\Currency($this->registry);

			if ($this->config->get('config_tax_default') === 'shipping') {
				$this->tax->setShippingAddress(
					$this->config->get('config_country_id'),
					$this->config->get('config_zone_id')
				);
			} elseif ($this->config->get('config_tax_default') === 'payment') {
				$this->tax->setPaymentAddress(
					$this->config->get('config_country_id'),
					$this->config->get('config_zone_id')
				);
			}

			$this->tax->setStoreAddress($this->config->get('config_country_id'), $this->config->get('config_zone_id'));
		}

		$price = $row['special'] !== null ? (float) $row['special'] : (float) $row['price'];

		return $price > 0
			? Webguard_Seo_Studio::text(
				$this->currency->format(
					$this->tax->calculate($price, $row['tax_class_id'], $this->config->get('config_tax')),
					$this->config->get('config_currency')
				)
			)
			: '';
	}
}
