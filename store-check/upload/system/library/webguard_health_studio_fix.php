<?php
/**
 * Health Studio: changes simple fields of products when a person asks for it, and can put them back.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Health_Studio_Fix {
	const KEEP = 5000;
	const NUMBER = 1000000000;

	private $registry;
	private $h;

	public function __construct($registry, $health) {
		$this->registry = $registry;
		$this->h = $health;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	private function t($name) {
		return '`' . DB_PREFIX . $name . '`';
	}

	public static function fields() {
		return ['price', 'quantity', 'minimum', 'weight', 'status', 'date_available', 'model', 'sku', 'categories'];
	}

	// The fields as they stand, each as plain text. Categories as sorted numbers.
	public function current($id) {
		$row = $this->db->query(
			'SELECT price, quantity, minimum, weight, status, date_available, model, sku FROM ' .
				$this->t('product') .
				' WHERE product_id = ' .
				(int) $id
		)->row;

		if (!$row) {
			return null;
		}

		$categories = [];

		foreach (
			$this->db->query(
				'SELECT category_id FROM ' .
					$this->t('product_to_category') .
					' WHERE product_id = ' .
					(int) $id .
					' ORDER BY category_id'
			)->rows
			as $one
		) {
			$categories[] = (int) $one['category_id'];
		}

		return [
			'price' => self::decimal($row['price'], 4),
			'quantity' => (string) (int) $row['quantity'],
			'minimum' => (string) (int) $row['minimum'],
			'weight' => self::decimal($row['weight'], 8),
			'status' => (string) (int) $row['status'],
			'date_available' => substr((string) $row['date_available'], 0, 10),
			'model' => Webguard_Health_Studio::text($row['model']),
			'sku' => Webguard_Health_Studio::text($row['sku']),
			'categories' => $categories
		];
	}

	private static function decimal($value, $places) {
		$text = number_format((float) $value, $places, '.', '');

		return strpos($text, '.') !== false ? rtrim(rtrim($text, '0'), '.') : $text;
	}

	public function one($id, $edit) {
		$now = $this->current($id);

		if (!$now) {
			return null;
		}

		$lang = $this->h->shownLanguage();
		$row = $this->db->query(
			'SELECT p.image, p.subtract, d.name FROM ' .
				$this->t('product') .
				' p LEFT JOIN ' .
				$this->t('product_description') .
				' d ON (d.product_id = p.product_id AND d.language_id = ' .
				$lang .
				') WHERE p.product_id = ' .
				(int) $id
		)->row;
		$codes = [];
		$hidden = $this->h->hidden($this->h->current());

		foreach (
			$this->db->query(
				'SELECT i.code, i.note, i.mark FROM ' .
					$this->h->table('item') .
					' i LEFT JOIN ' .
					$this->h->table('hide') .
					' h ON (h.code = i.code AND h.mark = i.mark AND ' .
					$this->h->ignoring() .
					') WHERE i.run_id = ' .
					$this->h->current() .
					" AND i.kind = 'product' AND i.id = " .
					(int) $id .
					" AND i.state <> 'gone' AND h.code IS NULL"
			)->rows
			as $one
		) {
			if (
				isset($hidden['all'][$one['code']]) ||
				(!$this->h->showsCould() && in_array($one['code'], Webguard_Health_Studio::unsure(), true))
			) {
				continue;
			}

			$codes[] = ['code' => $one['code'], 'note' => $one['note'], 'mark' => $one['mark']];
		}

		$all = Webguard_Health_Studio::all();
		usort($codes, function ($a, $b) use ($all) {
			$x = isset($all[$a['code']]) ? $all[$a['code']] : ['', 9, 0];
			$y = isset($all[$b['code']]) ? $all[$b['code']] : ['', 9, 0];

			return $x[1] !== $y[1] ? $x[1] - $y[1] : $y[2] - $x[2];
		});
		$name = trim(Webguard_Health_Studio::text($row['name']));
		$picture = Webguard_Health_Studio_Pictures::path($row['image']);
		$checked = $this->db->query(
			'SELECT MIN(checked) AS at FROM ' . $this->h->table('count') . ' WHERE run_id = ' . $this->h->current()
		)->row;

		return [
			'id' => (int) $id,
			'checked' => $checked && $checked['at'] ? $checked['at'] : '',
			'name' => $name !== '' ? $name : 'Product ' . (int) $id,
			'fields' => $now,
			'findings' => $codes,
			'thumb' => $this->h->pictures()->thumb($picture),
			'edit' => $edit
		];
	}

	// Every category by its whole name, A to Z.
	public function categories() {
		$lang = $this->h->shownLanguage();
		$all = [];

		foreach (
			$this->db->query(
				'SELECT c.category_id, c.parent_id, c.status, d.name FROM ' .
					$this->t('category') .
					' c LEFT JOIN ' .
					$this->t('category_description') .
					' d ON (d.category_id = c.category_id AND d.language_id = ' .
					$lang .
					') LIMIT 5000'
			)->rows
			as $row
		) {
			$name = trim(Webguard_Health_Studio::text($row['name']));
			$all[(int) $row['category_id']] = [
				(int) $row['parent_id'],
				$name !== '' ? $name : 'Category ' . (int) $row['category_id'],
				(int) $row['status']
			];
		}

		$out = [];

		foreach ($all as $id => $c) {
			$name = $c[1];
			$at = $c[0];

			for ($i = 0; $at && isset($all[$at]) && $i < 10; $i++) {
				$name = $all[$at][1] . ' > ' . $name;
				$at = $all[$at][0];
			}

			$out[] = [$id, $name, $c[2]];
		}

		usort($out, function ($a, $b) {
			return strcasecmp($a[1], $b[1]);
		});

		return $out;
	}

	// Only what may be stored comes out. Null when something is not right.
	private function clean($field, $value) {
		if ($field === 'categories') {
			if (!is_array($value) || count($value) > 500) {
				return null;
			}

			$ids = [];

			foreach ($value as $id) {
				if (!is_scalar($id) || (int) $id < 1) {
					return null;
				}

				$ids[(int) $id] = (int) $id;
			}

			if (
				$ids &&
				(int) $this->db->query(
					'SELECT COUNT(*) AS n FROM ' .
						$this->t('category') .
						' WHERE category_id IN (' .
						implode(',', $ids) .
						')'
				)->row['n'] !== count($ids)
			) {
				return null;
			}

			sort($ids);

			return $ids;
		}

		if (!is_scalar($value) || is_bool($value)) {
			return null;
		}

		$value = trim((string) $value);

		if ($field === 'price' || $field === 'weight') {
			$value = str_replace(',', '.', $value);

			return preg_match('/^\d{1,9}(\.\d{1,8})?$/D', $value)
				? self::decimal($value, $field === 'price' ? 4 : 8)
				: null;
		}

		if ($field === 'quantity' || $field === 'minimum') {
			$ok =
				preg_match('/^-?\d{1,10}$/D', $value) &&
				abs((float) $value) <= self::NUMBER &&
				($field === 'quantity' || (int) $value >= 1);

			return $ok ? (string) (int) $value : null;
		}

		if ($field === 'status') {
			return $value === '0' || $value === '1' ? $value : null;
		}

		if ($field === 'date_available') {
			return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) &&
				checkdate((int) $m[2], (int) $m[3], (int) $m[1]) &&
				(int) $m[1] >= 1970
				? $value
				: null;
		}

		if ($field === 'model' || $field === 'sku') {
			$ok =
				mb_check_encoding($value, 'UTF-8') &&
				!preg_match('/[\x00-\x1f]/', $value) &&
				mb_strlen(self::stored($value), 'UTF-8') <= 64 &&
				($field === 'sku' || $value !== '');

			return $ok ? $value : null;
		}

		return null;
	}

	// The same way OpenCart's own form keeps it.
	private static function stored($text) {
		return htmlspecialchars($text, ENT_COMPAT, 'UTF-8');
	}

	// $was is what the person saw. Returns: changed, same, stale, wrong, gone
	public function save($id, $was, $now, $batch, $alone = true) {
		$before = $this->current($id);

		if (!$before) {
			return 'gone';
		}

		$new = [];

		foreach (self::fields() as $field) {
			if (!array_key_exists($field, $now)) {
				continue;
			}

			$value = $this->clean($field, $now[$field]);

			// A value nobody touched is left alone, also one OpenCart would not take today.
			if ($value === null && $now[$field] === $before[$field]) {
				continue;
			}

			if ($value === null) {
				return 'wrong';
			}

			if ($value !== $before[$field]) {
				if (is_array($was) && array_key_exists($field, $was) && $was[$field] !== $before[$field]) {
					return 'stale';
				}

				$new[$field] = $value;
			}
		}

		if (!$new) {
			return 'same';
		}

		$old = array_intersect_key($before, $new);
		$this->db->query(
			'INSERT INTO ' .
				$this->h->table('change') .
				" SET batch = '" .
				$this->db->escape($batch) .
				"', product_id = " .
				(int) $id .
				", before_text = '" .
				$this->db->escape(json_encode($old, JSON_INVALID_UTF8_SUBSTITUTE)) .
				"', after_text = '" .
				$this->db->escape(json_encode($new, JSON_INVALID_UTF8_SUBSTITUTE)) .
				"', user_id = " .
				(int) $this->user->getId() .
				", made = '" .
				date('Y-m-d H:i:s') .
				"', undone = 0"
		);
		$this->write($id, $new, $before);

		if ($alone) {
			$this->after($id, $before);
		}

		return 'changed';
	}

	private function write($id, $new, $before) {
		$set = [];

		foreach ($new as $field => $value) {
			if ($field === 'categories') {
				$add = array_diff($value, $before['categories']);
				$drop = array_diff($before['categories'], $value);

				if ($drop) {
					$this->db->query(
						'DELETE FROM ' .
							$this->t('product_to_category') .
							' WHERE product_id = ' .
							(int) $id .
							' AND category_id IN (' .
							implode(',', array_map('intval', $drop)) .
							')'
					);
				}

				foreach ($add as $category) {
					$this->db->query(
						'INSERT IGNORE INTO ' .
							$this->t('product_to_category') .
							' SET product_id = ' .
							(int) $id .
							', category_id = ' .
							(int) $category
					);
				}
			} elseif ($field === 'model' || $field === 'sku') {
				$set[] = $field . " = '" . $this->db->escape(self::stored($value)) . "'";
			} elseif ($field === 'price' || $field === 'weight') {
				$set[] = $field . " = '" . $this->db->escape($value) . "'";
			} elseif ($field === 'date_available') {
				$set[] = "date_available = '" . $this->db->escape($value) . "'";
			} else {
				$set[] = $field . ' = ' . (int) $value;
			}
		}

		$set[] = 'date_modified = NOW()';
		$this->db->query(
			'UPDATE ' . $this->t('product') . ' SET ' . implode(', ', $set) . ' WHERE product_id = ' . (int) $id
		);
	}

	private function after($id, $before) {
		$this->cache->delete('product');
		$this->cache->delete('category');
		$this->h
			->checks()
			->again($id, ['model' => self::stored($before['model']), 'sku' => self::stored($before['sku'])]);
	}

	// Many together are checked again together.
	private function afterMany($ids) {
		if (!$ids) {
			return;
		}

		$this->cache->delete('product');
		$this->cache->delete('category');
		$touched = [];

		foreach (array_chunk($ids, 200) as $some) {
			$touched += $this->h->current() ? $this->h->checks()->someAgain($some) : [];
		}

		foreach (array_keys($touched) as $code) {
			$this->h->recount($this->h->current(), $code);
		}
	}

	// What one change would do to many products. Nothing is changed.
	public function preview($ids, $what, $value) {
		$out = ['change' => 0, 'same' => 0, 'gone' => 0, 'wrong' => 0, 'rows' => []];
		$lang = $this->h->shownLanguage();
		$names = [];

		foreach (
			$this->db->query(
				'SELECT product_id, name FROM ' .
					$this->t('product_description') .
					' WHERE language_id = ' .
					$lang .
					' AND product_id IN (' .
					implode(',', array_map('intval', $ids)) .
					')'
			)->rows
			as $row
		) {
			$names[(int) $row['product_id']] = Webguard_Health_Studio::text($row['name']);
		}

		foreach ($ids as $id) {
			$before = $this->current($id);

			if (!$before) {
				$out['gone']++;

				continue;
			}

			$field = $what === 'category' ? 'categories' : $what;
			$new =
				$what === 'category'
					? array_values(
						array_unique(array_merge($before['categories'], [is_scalar($value) ? (int) $value : 0]))
					)
					: $value;
			$new = in_array($field, ['status', 'quantity', 'minimum', 'date_available', 'categories'], true)
				? $this->clean($field, $new)
				: null;

			if ($new === null) {
				$out['wrong']++;
			} elseif ($new === $before[$field]) {
				$out['same']++;
			} else {
				$out['change']++;

				if (count($out['rows']) < 20) {
					$out['rows'][] = [isset($names[$id]) ? $names[$id] : 'Product ' . (int) $id, $before[$field], $new];
				}
			}
		}

		return $out;
	}

	// One change for many products. $what: status, quantity, minimum, date_available, category
	public function bulk($ids, $what, $value, $batch) {
		$out = ['changed' => 0, 'same' => 0, 'gone' => 0, 'wrong' => 0];
		$changed = [];

		foreach ($ids as $id) {
			if ($what === 'category') {
				$now = $this->current($id);
				$list = $now ? $now['categories'] : [];
				$list[] = is_scalar($value) ? (int) $value : 0;
				$done = $now
					? $this->save($id, null, ['categories' => array_values(array_unique($list))], $batch, false)
					: 'gone';
			} elseif (in_array($what, ['status', 'quantity', 'minimum', 'date_available'], true)) {
				$done = $this->save($id, null, [$what => $value], $batch, false);
			} else {
				$done = 'wrong';
			}

			$out[$done]++;

			if ($done === 'changed') {
				$changed[] = (int) $id;
			}

			// What is not right for one is not right for any.
			if ($done === 'wrong') {
				break;
			}
		}

		$this->afterMany($changed);

		return $out;
	}

	public function changes() {
		$lang = $this->h->shownLanguage();
		$rows = $this->db->query(
			'SELECT c.batch, MAX(c.change_id) AS last, MAX(c.made) AS made, COUNT(*) AS n, SUM(c.undone) AS undone, MAX(c.product_id) AS id, MAX(u.username) AS username FROM ' .
				$this->h->table('change') .
				' c LEFT JOIN ' .
				$this->t('user') .
				' u ON (u.user_id = c.user_id) GROUP BY c.batch ORDER BY MAX(c.change_id) DESC LIMIT 50'
		)->rows;
		$this->db->query(
			'DELETE FROM ' .
				$this->h->table('change') .
				' WHERE change_id < (SELECT m FROM (SELECT MAX(change_id) - ' .
				self::KEEP .
				' AS m FROM ' .
				$this->h->table('change') .
				') x)'
		);

		foreach ($rows as &$row) {
			$one = $this->db->query(
				'SELECT c.before_text, c.after_text, d.name FROM ' .
					$this->h->table('change') .
					' c LEFT JOIN ' .
					$this->t('product_description') .
					' d ON (d.product_id = c.product_id AND d.language_id = ' .
					$lang .
					') WHERE c.change_id = ' .
					(int) $row['last']
			)->row;
			$row['name'] = Webguard_Health_Studio::text($one['name']);
			$row['before'] = json_decode($one['before_text'], true);
			$row['after'] = json_decode($one['after_text'], true);
		}

		unset($row);

		return $rows;
	}

	// Puts back what stood there, unless somebody has changed it since.
	public function undo($batch) {
		$out = ['back' => 0, 'kept' => 0];
		$many = [];

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->h->table('change') .
					" WHERE batch = '" .
					$this->db->escape($batch) .
					"' AND undone = 0 ORDER BY change_id DESC"
			)->rows
			as $c
		) {
			$now = $this->current($c['product_id']);
			$old = json_decode($c['before_text'], true);
			$new = json_decode($c['after_text'], true);
			$same = $now && is_array($old) && is_array($new);

			foreach ($same ? $new : [] as $field => $value) {
				$same = $same && isset($now[$field]) && $now[$field] === $value;
			}

			if (!$same) {
				$out['kept']++;

				continue;
			}

			$this->write($c['product_id'], array_intersect_key($old, array_flip(self::fields())), $now);
			$this->db->query(
				'UPDATE ' . $this->h->table('change') . ' SET undone = 1 WHERE change_id = ' . (int) $c['change_id']
			);

			if (isset($new['model']) || isset($new['sku'])) {
				$this->after($c['product_id'], $now);
			} else {
				$many[] = (int) $c['product_id'];
			}

			$out['back']++;
		}

		$this->afterMany(array_values(array_unique($many)));

		return $out;
	}
}
