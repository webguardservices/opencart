<?php
/**
 * Products Studio: a set of changes. It is put together, looked at, saved in portions, kept, and taken back the same way.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Products_Studio_Batch extends Webguard_Products_Studio {
	// States of one change.
	const WAITS = 0;
	const SAVED = 1;
	const KEPT = 2;
	const UNDONE = 3;
	const WRITES = 4;
	const PROBLEM = 5;
	const OUT = 7;

	// Things to look at before saving.
	const FALLS = 1;
	const ZERO = 2;
	const ABOVE = 4;
	const UNDER = 8;
	const NEGATIVE = 16;
	const CHANGED = 32;
	const RISES = 256;
	const OTHERS = 512;
	const PLANNED = 1024;
	const FLOOR = 2048;
	const WARN = 2335;
	const PORTION = 400;

	public static function flagNames() {
		return [
			'falls' => self::FALLS,
			'zero' => self::ZERO,
			'above' => self::ABOVE,
			'under' => self::UNDER,
			'negative' => self::NEGATIVE,
			'rises' => self::RISES,
			'floor' => self::FLOOR,
			'changed' => self::CHANGED,
			'others' => self::OTHERS,
			'planned' => self::PLANNED
		];
	}

	private function blob($value) {
		$value = (string) $value;

		return $value === '' ? "''" : '0x' . bin2hex($value);
	}

	public function get($id) {
		return $this->db->query('SELECT * FROM ' . $this->table('change') . ' WHERE batch_id = ' . (int) $id)->row;
	}

	public function begin($kind, $title, $spec, $user, $ref = 0) {
		// Sets nobody saved go after two days.
		foreach (
			$this->db->query(
				'SELECT batch_id FROM ' .
					$this->table('change') .
					" WHERE state IN ('new', 'ready') AND made < " .
					(time() - 172800) .
					' LIMIT 20'
			)->rows
			as $row
		) {
			$this->discard((int) $row['batch_id']);
		}

		// Two tabs share one draft. Only the review that was opened last can be saved, so plus and minus count once.
		if ($kind === 'edit') {
			foreach (
				$this->db->query(
					'SELECT batch_id FROM ' .
						$this->table('change') .
						" WHERE kind = 'edit' AND user_id = " .
						(int) $user[0] .
						" AND state IN ('new', 'ready') LIMIT 20"
				)->rows
				as $row
			) {
				$this->discard((int) $row['batch_id']);
			}
		}

		$this->db->query(
			'INSERT INTO ' .
				$this->table('change') .
				" SET kind = '" .
				$this->db->escape($kind) .
				"', title = '" .
				$this->db->escape(mb_substr($title, 0, 200, 'UTF-8')) .
				"', user_id = " .
				(int) $user[0] .
				", username = '" .
				$this->db->escape($user[1]) .
				"', made = " .
				time() .
				", state = 'new', spec = '" .
				$this->db->escape(json_encode($spec, JSON_INVALID_UTF8_SUBSTITUTE)) .
				"', place = 0, total = 0, same = 0, ref = " .
				(int) $ref
		);

		return (int) $this->db->getLastId();
	}

	// Throws a set away that was not begun. Asked again at the last moment, because a click on Save can be on its way.
	public function discard($id) {
		$this->db->query(
			'DELETE FROM ' .
				$this->table('change') .
				' WHERE batch_id = ' .
				(int) $id .
				" AND state IN ('new', 'ready')"
		);

		if ($this->db->countAffected() > 0) {
			$this->drop($id);
		}
	}

	public function drop($id) {
		$this->db->query('DELETE FROM ' . $this->table('item') . ' WHERE batch_id = ' . (int) $id);
		$this->db->query('DELETE FROM ' . $this->table('change') . ' WHERE batch_id = ' . (int) $id);
	}

	// Long texts go to the database in smaller parcels.
	private static function parcels($items, $most) {
		$out = $part = [];
		$size = 0;

		foreach ($items as $item) {
			$one = strlen($item['old_text']) + strlen($item['new_text']);

			if ($part && (count($part) >= $most || $size + $one > 400000)) {
				$out[] = $part;
				$part = [];
				$size = 0;
			}

			$part[] = $item;
			$size += $one;
		}

		if ($part) {
			$out[] = $part;
		}

		return $out;
	}

	private function insert($id, $items) {
		foreach (self::parcels($items, 100) as $part) {
			$sql = [];

			foreach ($part as $i) {
				$sql[] =
					'(' .
					(int) $id .
					', ' .
					(int) $i['product_id'] .
					", '" .
					$this->db->escape($i['field']) .
					"', " .
					(int) $i['lang'] .
					', ' .
					$this->blob($i['old_text']) .
					', ' .
					$this->blob($i['new_text']) .
					', ' .
					$this->blob(isset($i['now_text']) ? $i['now_text'] : '') .
					', ' .
					(int) (isset($i['flags']) ? $i['flags'] : 0) .
					", '" .
					$this->db->escape(isset($i['note']) ? $i['note'] : '') .
					"', " .
					(int) (isset($i['state']) ? $i['state'] : 0) .
					', 0, 0, ' .
					(int) (isset($i['ref']) ? $i['ref'] : 0) .
					', ' .
					(int) (isset($i['delta']) ? $i['delta'] : 0) .
					')';
			}

			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->table('item') .
					' (batch_id, product_id, field, lang, old_text, new_text, now_text, flags, note, state, user_id, made, ref, delta) VALUES ' .
					implode(', ', $sql)
			);
		}
	}

	private function same($id, $n) {
		if ($n) {
			$this->db->query(
				'UPDATE ' . $this->table('change') . ' SET same = same + ' . (int) $n . ' WHERE batch_id = ' . (int) $id
			);
		}
	}

	private static function whole($field, $old, $new) {
		// A special price keeps the priority of its line.
		if ($field === 'special' && $new !== '' && $new[0] !== '~' && substr_count($new, '|') === 2) {
			$p = $old !== '' && $old[0] !== '~' ? explode('|', $old) : [];

			return $new . '|' . (isset($p[3]) ? (int) $p[3] : 1);
		}

		return $field === 'special' && $new === '' && $old !== '' && $old[0] === '~' ? $old : $new;
	}

	// ---- changes from the sheet ----

	public function addChanges($id, $changes) {
		$list = $ids = $need = [];

		foreach (array_slice($changes, 0, 500) as $c) {
			if (!is_array($c) || !isset($c['id'], $c['field']) || !is_scalar($c['id']) || !is_string($c['field'])) {
				continue;
			}

			$lang = isset($c['lang']) && is_scalar($c['lang']) ? (int) $c['lang'] : 0;

			if ((int) $c['id'] > 0 && $this->fits($c['field'], $lang)) {
				$list[(int) $c['id'] . '|' . $c['field'] . '|' . $lang] = [
					(int) $c['id'],
					$c['field'],
					$lang,
					isset($c['old']) && is_scalar($c['old']) ? (string) $c['old'] : '',
					isset($c['value']) && is_scalar($c['value']) ? (string) $c['value'] : '',
					isset($c['delta']) &&
					is_scalar($c['delta']) &&
					in_array($c['field'], ['quantity', 'option_quantity'], true)
						? max(-1000000000, min(1000000000, (int) $c['delta']))
						: 0
				];
				$ids[(int) $c['id']] = (int) $c['id'];
				$need[$c['field'] . $lang] = [$c['field'], $lang];
			}
		}

		$now = $this->read(array_values($ids), array_values($need));
		$items = [];
		$same = 0;

		foreach ($list as $c) {
			[$product, $field, $lang, $seen, $typed, $delta] = $c;
			$key = $field . '@' . $lang;
			$f = self::field($field);
			$item = [
				'product_id' => $product,
				'field' => $field,
				'lang' => $lang,
				'old_text' =>
					$f['k'] === 'text' || $f['k'] === 'long' ? self::packed($seen) : mb_substr($seen, 0, 2000),
				'new_text' => mb_substr($typed, 0, 2000, 'UTF-8')
			];

			if (!isset($now[$product][$key])) {
				$items[] =
					[
						'state' => self::PROBLEM,
						'note' => !isset($now[$product]) ? 'e_gone' : ($f['t'] === 'd' ? 'e_nolang' : 'e_option')
					] + $item;
				continue;
			}

			// Plus and minus count from what is in the store now.
			if ($delta) {
				$seen = self::show($field, $now[$product][$key]);
				$typed = (string) ((int) $seen + $delta);
				$item['delta'] = $delta;
			}

			try {
				$new = self::whole($field, $now[$product][$key], $this->parse($field, $typed));
			} catch (InvalidArgumentException $e) {
				$items[] = ['state' => self::PROBLEM, 'note' => $e->getMessage()] + $item;
				continue;
			}

			$item['new_text'] = $new;

			if (self::show($field, $now[$product][$key]) !== $seen) {
				if ($now[$product][$key] === $new) {
					$same++;
					continue;
				}

				$items[] = ['state' => self::OUT, 'flags' => self::CHANGED, 'now_text' => $now[$product][$key]] + $item;
				continue;
			}

			$item['old_text'] = $now[$product][$key];

			if ($new === $item['old_text']) {
				$same++;
			} else {
				$items[] = $item;
			}
		}

		$this->insert($id, $items);
		$this->same($id, $same);
	}

	// ---- changes from a file ----

	// $rows: array(line, key, value, value). Returns what was refused: array(line, reason, what).
	public function addRows($id, $by, $columns, $rows) {
		$refused = [];
		$found = $this->match($by, $rows);
		$need = $ids = [];

		foreach ($columns as $column) {
			$one = $this->column($column);

			if ($one) {
				$need[$column] = $one;
			}
		}

		foreach ($found as $hit) {
			if (count($hit) === 1) {
				$ids[$hit[0]] = $hit[0];
			}
		}

		$taken = [];

		if ($ids) {
			foreach (
				$this->db->query(
					'SELECT DISTINCT product_id FROM ' .
						$this->table('item') .
						' WHERE batch_id = ' .
						(int) $id .
						' AND product_id IN (' .
						implode(',', $ids) .
						')'
				)->rows
				as $row
			) {
				$taken[(int) $row['product_id']] = true;
			}
		}

		$now = $this->read(array_values($ids), array_values($need));
		$items = [];
		$same = 0;

		foreach ($rows as $row) {
			$line = (int) $row[0];
			$key = (string) $row[1];
			$hit = isset($found[$key]) ? $found[$key] : [];

			if (count($hit) !== 1 || !isset($now[$hit[0]])) {
				$refused[] = [$line, count($hit) > 1 ? 'r_many' : 'r_none', $key];
				continue;
			}

			$product = $hit[0];

			if (isset($taken[$product])) {
				$refused[] = [$line, 'r_twice', $key];
				continue;
			}

			$taken[$product] = true;

			foreach ($columns as $n => $column) {
				if (!isset($need[$column]) || !isset($row[$n + 2]) || !is_scalar($row[$n + 2])) {
					continue;
				}

				[$field, $lang] = $need[$column];
				$old = isset($now[$product][$column]) ? $now[$product][$column] : null;
				$item = [
					'product_id' => $product,
					'field' => $field,
					'lang' => $lang,
					'old_text' => (string) $old,
					'new_text' => mb_substr((string) $row[$n + 2], 0, 2000, 'UTF-8')
				];

				if ($old === null) {
					if (trim((string) $row[$n + 2]) !== '') {
						$items[] = ['state' => self::PROBLEM, 'note' => 'e_nolang'] + $item;
					}

					continue;
				}

				// Parts of a special price that the file does not have stay as they are.
				if ($field === 'special' && strpos((string) $row[$n + 2], '*') !== false) {
					$part = array_pad(explode('|', (string) $row[$n + 2]), 3, '*');
					$was = array_pad(explode('|', self::show('special', $old)), 3, '');

					foreach ($part as $k => $one) {
						$part[$k] = $one === '*' ? $was[$k] : $one;
					}

					$row[$n + 2] = $part[0] === '' ? '' : implode('|', array_slice($part, 0, 3));
				}

				// The sheet's own file comes back unchanged, also with texts nobody could type.
				if ((string) $row[$n + 2] === $this->plain($field, $old)) {
					$same++;
					continue;
				}

				try {
					$new = self::whole($field, $old, $this->parse($field, (string) $row[$n + 2], true));
				} catch (InvalidArgumentException $e) {
					$items[] = ['state' => self::PROBLEM, 'note' => $e->getMessage()] + $item;
					continue;
				}

				if ($new === $old) {
					$same++;
				} else {
					$items[] = ['new_text' => $new] + $item;
				}
			}
		}

		$this->insert($id, $items);
		$this->same($id, $same);

		return $refused;
	}

	private function match($by, $rows) {
		$out = $want = [];

		foreach ($rows as $row) {
			$key = (string) $row[1];

			if (
				$key === '' ||
				!mb_check_encoding($key, 'UTF-8') ||
				($by !== 'id' && self::four($key) && !$this->wide($by === 'sku' ? 'sku' : 'model'))
			) {
				continue;
			}

			if ($by === 'id') {
				if (ctype_digit($key) && strlen($key) < 10) {
					$want[] = (int) $key;
				}
			} else {
				$want[] = "'" . $this->db->escape(self::packed($key)) . "'";
				$want[] = "'" . $this->db->escape($key) . "'";
			}
		}

		if (!$want) {
			return $out;
		}

		$column = $by === 'id' ? 'product_id' : ($by === 'sku' ? 'sku' : 'model');

		foreach (
			$this->db->query(
				'SELECT product_id, ' .
					$column .
					' AS k FROM `' .
					DB_PREFIX .
					'product` WHERE ' .
					$column .
					' IN (' .
					implode(',', array_unique($want)) .
					') LIMIT 20000'
			)->rows
			as $row
		) {
			$out[trim(self::text($row['k']))][] = (int) $row['product_id'];
		}

		return $out;
	}

	// ---- a file ----

	// One value as it stands in the file. Names instead of numbers.
	public function plain($field, $raw) {
		$f = self::field($field);
		$say = function ($key) {
			return $key === 'js_yes' || $key === 'js_on' ? '1' : '0';
		};

		return $f['k'] === 'special' || $f['k'] === 'date'
			? self::show($field, $raw)
			: $this->words($field, $raw, $say);
	}

	// A cell that a spreadsheet could take for a formula gets a mark in front. Plain numbers do not.
	public static function harmless($value) {
		if (preg_match('/^[+-]?[0-9]+([.,][0-9]+)?$/D', $value)) {
			return $value;
		}

		return preg_match('/^[\s\']*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]|^[\t\r\n]/u', $value)
			? "'" . $value
			: $value;
	}

	public static function line($cells, $mark) {
		$out = [];

		foreach ($cells as $cell) {
			$cell = self::harmless((string) $cell);
			$out[] = preg_match('/["\r\n;,\t]|^\s|\s$/', $cell) ? '"' . str_replace('"', '""', $cell) . '"' : $cell;
		}

		return implode($mark, $out) . "\r\n";
	}

	// ---- changing many ----

	// What was asked for, checked. Throws the reason.
	public function checkSpec($in) {
		$in = is_array($in) ? $in : [];
		$get = function ($key) use ($in) {
			return isset($in[$key]) && is_scalar($in[$key]) ? (string) $in[$key] : '';
		};
		$op = $get('op');
		$how = $get('how');
		$out = ['op' => $op, 'how' => $how];
		$end = in_array($get('end'), ['cent', 'whole', '99', '95', 'exact'], true) ? $get('end') : 'cent';
		$groups = $this->names('group');
		$group = isset($groups[(int) $get('group')]) ? (int) $get('group') : $this->group();

		if ($op === 'price' || $op === 'special') {
			if (
				!in_array(
					$how,
					$op === 'price' ? ['set', 'up', 'down', 'plus', 'minus'] : ['down', 'minus', 'set'],
					true
				)
			) {
				throw new InvalidArgumentException('e_field');
			}

			$value = Webguard_Products_Studio_Money::read($get('value'), 4, $how === 'up' || $how === 'down' ? 4 : 11);

			if ($value === false || $value === null) {
				throw new InvalidArgumentException($value === false ? 'e_unclear' : 'e_number');
			}

			if ($value[0] === '-') {
				throw new InvalidArgumentException('e_negative');
			}

			if (
				($how === 'up' && Webguard_Products_Studio_Money::units($value) > 10000000) ||
				($how === 'down' && Webguard_Products_Studio_Money::units($value) > 1000000)
			) {
				throw new InvalidArgumentException('e_percent');
			}

			$out += ['value' => $value, 'end' => $end];

			if ($op === 'special') {
				$whole = $this->parse('special', '1|' . $get('from') . '|' . $get('to'));
				$p = explode('|', $whole);
				$out += ['from' => $p[1], 'to' => $p[2], 'group' => $group];
			}
		} elseif ($op === 'special_off') {
			$out += ['group' => $group];
		} elseif ($op === 'special_dates') {
			$p = explode('|', $this->parse('special', '1|' . $get('from') . '|' . $get('to')));
			$out += ['from' => $p[1], 'to' => $p[2], 'group' => $group];
		} elseif ($op === 'quantity') {
			if (!in_array($how, ['set', 'plus', 'minus'], true)) {
				throw new InvalidArgumentException('e_field');
			}

			$out += ['value' => $this->parse('quantity', $get('value'))];
		} elseif ($op === 'category') {
			if (!in_array($how, ['add', 'remove', 'set'], true)) {
				throw new InvalidArgumentException('e_field');
			}

			$out += ['value' => $this->parse('categories', $get('value'))];

			if ($out['value'] === '' && $how !== 'set') {
				throw new InvalidArgumentException('e_unknown');
			}
		} elseif ($op === 'text') {
			$lang = (int) $get('lang');

			if (
				!in_array($get('field'), ['name', 'meta_title', 'meta_description', 'meta_keyword', 'tag'], true) ||
				!$this->fits($get('field'), $lang) ||
				!in_array($how, ['replace', 'before', 'after'], true)
			) {
				throw new InvalidArgumentException('e_field');
			}

			if ($how === 'replace' ? $get('find') === '' : $get('with') === '') {
				throw new InvalidArgumentException('e_empty');
			}

			if (
				!mb_check_encoding($get('find') . $get('with'), 'UTF-8') ||
				mb_strlen($get('find'), 'UTF-8') > 200 ||
				mb_strlen($get('with'), 'UTF-8') > 200
			) {
				throw new InvalidArgumentException('e_long');
			}

			$out += ['field' => $get('field'), 'lang' => $lang, 'find' => $get('find'), 'with' => $get('with')];
		} elseif ($op === 'field') {
			if (
				!in_array(
					$get('field'),
					[
						'status',
						'stock_status_id',
						'manufacturer_id',
						'tax_class_id',
						'weight_class_id',
						'weight',
						'minimum',
						'sort_order',
						'points',
						'date_available',
						'subtract',
						'shipping'
					],
					true
				)
			) {
				throw new InvalidArgumentException('e_field');
			}

			$out += ['field' => $get('field'), 'value' => $this->parse($get('field'), $get('value'))];
		} else {
			throw new InvalidArgumentException('e_field');
		}

		return $out;
	}

	// Which values a set of rules looks at.
	private function needs($spec) {
		switch ($spec['op']) {
			case 'price':
				return [['price', 0]];
			case 'special':
				return [['price', 0], ['special', $spec['group']]];
			case 'special_off':
			case 'special_dates':
				return [['special', $spec['group']]];
			case 'quantity':
				return [['quantity', 0]];
			case 'category':
				return [['categories', 0]];
			case 'text':
				return [[$spec['field'], $spec['lang']]];
			default:
				return [[$spec['field'], 0]];
		}
	}

	private function priced($units, $spec) {
		$value = Webguard_Products_Studio_Money::units($spec['value']);

		switch ($spec['how']) {
			case 'set':
				return $value;
			case 'up':
				$units = Webguard_Products_Studio_Money::part($units, 1000000 + $value);
				break;
			case 'down':
				$units = Webguard_Products_Studio_Money::part($units, 1000000 - $value);
				break;
			case 'plus':
				$units += $value;
				break;
			default:
				$units = max(0, $units - $value);
		}

		return Webguard_Products_Studio_Money::ending($units, $spec['end']);
	}

	// The change for one product: array(field, lang, new value), or null when the rule does not concern it.
	private function ruled($spec, $now) {
		switch ($spec['op']) {
			case 'price':
				return [
					'price',
					0,
					$this->checked(
						'price',
						Webguard_Products_Studio_Money::price(
							$this->priced(Webguard_Products_Studio_Money::units($now['price@0']), $spec)
						)
					)
				];
			case 'special':
				$units = $this->priced(Webguard_Products_Studio_Money::units($now['price@0']), $spec);

				return [
					'special',
					$spec['group'],
					$this->checked(
						'special',
						Webguard_Products_Studio_Money::price($units) . '|' . $spec['from'] . '|' . $spec['to']
					)
				];
			case 'special_off':
				$old = $now['special@' . $spec['group']];

				return $old === '' || $old[0] === '~' ? null : ['special', $spec['group'], ''];
			case 'special_dates':
				$old = $now['special@' . $spec['group']];
				$p = explode('|', $old);

				return $old === '' || $old[0] === '~'
					? null
					: ['special', $spec['group'], $p[0] . '|' . $spec['from'] . '|' . $spec['to']];
			case 'quantity':
				$n =
					$spec['how'] === 'set'
						? (int) $spec['value']
						: (int) $now['quantity@0'] + ($spec['how'] === 'plus' ? 1 : -1) * (int) $spec['value'];

				return [
					'quantity',
					0,
					$this->checked('quantity', (string) $n),
					$spec['how'] === 'set' ? 0 : $n - (int) $now['quantity@0']
				];
			case 'category':
				$was = $now['categories@0'] === '' ? [] : explode(',', $now['categories@0']);
				$list = $spec['value'] === '' ? [] : explode(',', $spec['value']);
				$will =
					$spec['how'] === 'add'
						? array_merge($was, $list)
						: ($spec['how'] === 'remove'
							? array_diff($was, $list)
							: $list);
				$will = array_unique(array_map('intval', $will));
				sort($will);

				return ['categories', 0, implode(',', $will)];
			case 'text':
				$key = $spec['field'] . '@' . $spec['lang'];

				if (!isset($now[$key]) || $now[$key] === self::NOTEXT) {
					return null;
				}

				$text = self::text($now[$key]);

				if ($spec['how'] === 'replace') {
					if (strpos($text, $spec['find']) === false) {
						return null;
					}

					$text = str_replace($spec['find'], $spec['with'], $text);
				} else {
					$text = $spec['how'] === 'before' ? $spec['with'] . $text : $text . $spec['with'];
				}

				return [$spec['field'], $spec['lang'], $this->checked($spec['field'], $text)];
			default:
				return [$spec['field'], 0, $spec['value']];
		}
	}

	private function checked($field, $text) {
		return $this->parse($field, $text);
	}

	// ---- putting together, in portions ----

	public function prepare($id) {
		$batch = $this->get($id);

		if (!$batch || $batch['state'] !== 'new') {
			return $batch;
		}

		if (!$this->lock('b' . (int) $id)) {
			return $batch;
		}

		$spec = json_decode($batch['spec'], true);
		$last = $batch['kind'] === 'many' ? $this->prepareMany($batch, $spec) : $this->prepareItems($batch);

		if ($last === 0) {
			$row = $this->db->query(
				'SELECT COUNT(DISTINCT product_id) AS n FROM ' . $this->table('item') . ' WHERE batch_id = ' . (int) $id
			)->row;
			$this->db->query(
				'UPDATE ' .
					$this->table('change') .
					" SET state = 'ready', total = " .
					(int) $row['n'] .
					' WHERE batch_id = ' .
					(int) $id
			);
		} else {
			$this->db->query(
				'UPDATE ' . $this->table('change') . ' SET place = ' . $last . ' WHERE batch_id = ' . (int) $id
			);
		}

		$this->unlock('b' . (int) $id);

		return $this->get($id);
	}

	private function prepareMany($batch, $spec) {
		$lang = (int) $this->config->get('config_language_id');
		$ids = [];

		foreach (
			$this->db->query(
				'SELECT p.product_id' .
					$this->where($spec['filter'], isset($spec['lang']) ? (int) $spec['lang'] : $lang) .
					' AND p.product_id > ' .
					(int) $batch['place'] .
					' ORDER BY p.product_id LIMIT ' .
					self::PORTION
			)->rows
			as $row
		) {
			$ids[] = (int) $row['product_id'];
		}

		if (!$ids) {
			return 0;
		}

		$rules = $spec['rules'];
		$now = $this->read($ids, $this->needs($rules));
		$items = [];
		$same = 0;

		foreach ($ids as $product) {
			if (!isset($now[$product])) {
				continue;
			}

			$needs = $this->needs($rules);
			$one = end($needs);
			$key = $one[0] . '@' . $one[1];
			$item = [
				'product_id' => $product,
				'field' => $one[0],
				'lang' => $one[1],
				'old_text' => isset($now[$product][$key]) ? $now[$product][$key] : '',
				'flags' => 0
			];

			try {
				$ruled = $this->ruled($rules, $now[$product]);

				if ($ruled === null) {
					$same++;
					continue;
				}

				$item['new_text'] = self::whole($ruled[0], $item['old_text'], $ruled[2]);
				$item['delta'] = isset($ruled[3]) ? $ruled[3] : 0;
			} catch (InvalidArgumentException $e) {
				$items[] = ['new_text' => '', 'state' => self::PROBLEM, 'note' => $e->getMessage()] + $item;
				continue;
			}

			if ($item['new_text'] === $item['old_text']) {
				$same++;
			} else {
				$items[] = $item;
			}
		}

		$this->insert($batch['batch_id'], $this->look($items));
		$this->same($batch['batch_id'], $same);

		return count($ids) < self::PORTION ? 0 : end($ids);
	}

	public function example($rules, $filter, $lang, $say) {
		$ids = $out = [];

		foreach (
			$this->db->query('SELECT p.product_id' . $this->where($filter, $lang) . ' ORDER BY p.product_id LIMIT 30')
				->rows
			as $row
		) {
			$ids[] = (int) $row['product_id'];
		}

		$now = $this->read($ids, $this->needs($rules));
		$names = $this->titles($ids);

		foreach ($ids as $id) {
			try {
				$ruled = isset($now[$id]) ? $this->ruled($rules, $now[$id]) : null;
			} catch (InvalidArgumentException $e) {
				continue;
			}

			if ($ruled && count($out) < 4) {
				$old = isset($now[$id][$ruled[0] . '@' . $ruled[1]]) ? $now[$id][$ruled[0] . '@' . $ruled[1]] : '';

				if (self::whole($ruled[0], $old, $ruled[2]) !== $old) {
					$out[] = [
						'name' => $names[$id][0],
						'old' => $this->words($ruled[0], $old, $say),
						'new' => $this->words($ruled[0], $ruled[2], $say)
					];
				}
			}
		}

		return $out;
	}

	private function prepareItems($batch) {
		$items = $this->db->query(
			'SELECT * FROM ' .
				$this->table('item') .
				' WHERE batch_id = ' .
				(int) $batch['batch_id'] .
				' AND product_id > ' .
				(int) $batch['place'] .
				' ORDER BY product_id, item_id LIMIT ' .
				self::PORTION
		)->rows;

		if (!$items) {
			return 0;
		}

		// All changes of one product are looked at together, so the last product of a full portion waits for the next.
		$last = (int) $items[count($items) - 1]['product_id'];
		$full = count($items) === self::PORTION;

		if ($full && (int) $items[0]['product_id'] === $last) {
			$items = $this->db->query(
				'SELECT * FROM ' .
					$this->table('item') .
					' WHERE batch_id = ' .
					(int) $batch['batch_id'] .
					' AND product_id = ' .
					$last
			)->rows;
		} elseif ($full) {
			$items = array_values(
				array_filter($items, function ($i) use ($last) {
					return (int) $i['product_id'] !== $last;
				})
			);
			$last = (int) $items[count($items) - 1]['product_id'];
		}

		$before = [];

		foreach ($items as $i => $item) {
			$before[$i] = $item['flags'] . '|' . $item['state'] . '|' . $item['note'];
		}

		if ($batch['kind'] === 'undo') {
			$items = $this->compare($items);
		}

		foreach ($this->look($items) as $i => $item) {
			if ($before[$i] !== $item['flags'] . '|' . $item['state'] . '|' . $item['note']) {
				$this->db->query(
					'UPDATE ' .
						$this->table('item') .
						' SET flags = ' .
						(int) $item['flags'] .
						', state = ' .
						(int) $item['state'] .
						", note = '" .
						$this->db->escape($item['note']) .
						"', now_text = " .
						$this->blob($item['now_text']) .
						' WHERE item_id = ' .
						(int) $item['item_id']
				);
			}
		}

		return $full ? $last : 0;
	}

	// For taking back: has somebody changed it since?
	private function compare($items) {
		$ids = $need = $expected = [];

		foreach ($items as $item) {
			$ids[(int) $item['product_id']] = (int) $item['product_id'];
			$need[$item['field'] . $item['lang']] = [$item['field'], (int) $item['lang']];
			$expected[(int) $item['product_id']][$item['field'] . '@' . (int) $item['lang']] =
				(string) $item['old_text'];
		}

		$now = $this->read(array_values($ids), array_values($need), $expected);

		foreach ($items as $i => $item) {
			$key = $item['field'] . '@' . (int) $item['lang'];

			if (!isset($now[(int) $item['product_id']][$key])) {
				$items[$i]['state'] = self::PROBLEM;
				$items[$i]['note'] = 'e_gone';
			} elseif ($now[(int) $item['product_id']][$key] !== (string) $item['old_text']) {
				$items[$i]['state'] = self::OUT;
				$items[$i]['flags'] = (int) $item['flags'] | self::CHANGED;
				$items[$i]['now_text'] = $now[(int) $item['product_id']][$key];
			}
		}

		return $items;
	}

	// Sets the things to look at.
	private function look($items) {
		$ids = [];

		foreach ($items as $item) {
			$ids[(int) $item['product_id']] = (int) $item['product_id'];
		}

		if (!$ids) {
			return $items;
		}

		$in = implode(',', $ids);
		$now = $this->read(array_values($ids), [['price', 0], ['quantity', 0], ['minimum', 0]]);
		$specials = $many = $planned = $mine = [];
		$today = date('Y-m-d');

		foreach (
			$this->db->query(
				'SELECT product_id, customer_group_id, priority, price, date_start, date_end FROM `' .
					DB_PREFIX .
					'product_special` WHERE product_id IN (' .
					$in .
					')'
			)->rows
			as $row
		) {
			$row['key'] =
				Webguard_Products_Studio_Money::plain($row['price'], 4) .
				'|' .
				$row['date_start'] .
				'|' .
				$row['date_end'] .
				'|' .
				(int) $row['priority'];
			$specials[(int) $row['product_id']][] = $row;
		}

		foreach (
			$this->db->query(
				'SELECT DISTINCT product_id FROM `' . DB_PREFIX . 'product_discount` WHERE product_id IN (' . $in . ')'
			)->rows
			as $row
		) {
			$many[(int) $row['product_id']] = true;
		}

		foreach (
			$this->db->query(
				'SELECT DISTINCT i.product_id FROM ' .
					$this->table('planned') .
					' i JOIN ' .
					$this->table('plan') .
					" p ON (p.plan_id = i.plan_id AND p.state IN ('waits', 'starts', 'on', 'ends')) WHERE i.product_id IN (" .
					$in .
					')'
			)->rows
			as $row
		) {
			$planned[(int) $row['product_id']] = true;
		}

		foreach ($items as $item) {
			if (
				(!isset($item['state']) || (int) $item['state'] === self::WAITS) &&
				in_array($item['field'], ['price', 'quantity', 'minimum'], true)
			) {
				$mine[(int) $item['product_id']][$item['field']] = (string) $item['new_text'];
			}
		}

		$keep = 100 - max(1, min(99, (int) $this->setting('fall', '50')));
		$floor = $this->setting('floor') === '' ? 0 : Webguard_Products_Studio_Money::units($this->setting('floor'));

		foreach ($items as $i => $item) {
			$id = (int) $item['product_id'];

			if ((isset($item['state']) && (int) $item['state'] === self::PROBLEM) || !isset($now[$id])) {
				continue;
			}

			$flags = (int) (isset($item['flags']) ? $item['flags'] : 0);
			$price = Webguard_Products_Studio_Money::units(
				isset($mine[$id]['price']) ? $mine[$id]['price'] : $now[$id]['price@0']
			);
			$new = (string) $item['new_text'];
			$old = (string) $item['old_text'];

			if ($item['field'] === 'price') {
				$n = Webguard_Products_Studio_Money::units($new);
				$o = Webguard_Products_Studio_Money::units($old);
				$flags |= $n === 0 ? self::ZERO : 0;
				$flags |= $n * 100 < $o * $keep ? self::FALLS : 0;
				$flags |= $o > 0 && $n > $o * 3 ? self::RISES : 0;
				$flags |= $floor > 0 && $n > 0 && $n < $floor ? self::FLOOR : 0;
				$flags |= isset($specials[$id]) || isset($many[$id]) ? self::OTHERS : 0;
				$flags |= isset($planned[$id]) ? self::PLANNED : 0;

				foreach (isset($specials[$id]) ? $specials[$id] : [] as $row) {
					$over = $row['date_end'] !== '0000-00-00' && $row['date_end'] <= $today;
					$replaced = false;

					foreach ($items as $other) {
						$replaced =
							$replaced ||
							((int) $other['product_id'] === $id &&
								$other['field'] === 'special' &&
								(int) $other['lang'] === (int) $row['customer_group_id'] &&
								(string) $other['old_text'] === $row['key']);
					}

					$flags |=
						!$over && !$replaced && Webguard_Products_Studio_Money::units($row['price']) >= $n
							? self::ABOVE
							: 0;
				}
			} elseif ($item['field'] === 'special' && $new !== '' && $new[0] !== '~') {
				$p = explode('|', $new);
				$n = Webguard_Products_Studio_Money::units($p[0]);
				$flags |= $n === 0 ? self::ZERO : 0;
				$flags |= $n >= $price ? self::ABOVE : 0;
				$flags |= $n * 100 < $price * $keep ? self::FALLS : 0;
				$flags |= $floor > 0 && $n > 0 && $n < $floor ? self::FLOOR : 0;
				$flags |=
					(isset($specials[$id]) && count($specials[$id]) > ($old === '' ? 0 : 1)) || isset($many[$id])
						? self::OTHERS
						: 0;
			} elseif ($item['field'] === 'quantity' || $item['field'] === 'minimum') {
				$q = (int) (isset($mine[$id]['quantity']) ? $mine[$id]['quantity'] : $now[$id]['quantity@0']);
				$m = (int) (isset($mine[$id]['minimum']) ? $mine[$id]['minimum'] : $now[$id]['minimum@0']);
				$flags |= $item['field'] === 'quantity' && $q < 0 ? self::NEGATIVE : 0;
				$flags |= $q > 0 && $q < $m ? self::UNDER : 0;
			}

			$items[$i]['flags'] = $flags;
		}

		return $items;
	}

	// ---- looking at it ----

	public function summary($id) {
		$batch = $this->get($id);

		if (!$batch) {
			return null;
		}

		$sums = [];

		foreach (self::flagNames() as $name => $bit) {
			$sums[] =
				'SUM((flags & ' .
				$bit .
				') > 0' .
				($name === 'changed' ? '' : ' AND state IN (0, 1, 2, 3, 4)') .
				') AS `' .
				$name .
				'`';
		}

		$item = $this->table('item');
		$at = ' WHERE batch_id = ' . (int) $id;
		$row = $this->db->query(
			'SELECT COUNT(*) AS n, SUM(state = 0 OR state = 4) AS waits, SUM(state = 1) AS saved, SUM(state = 2) AS kept, SUM(state = 3) AS undone, SUM(state = 5) AS problem, SUM(state = 7) AS `out`, SUM(state IN (0, 4) AND (flags & ' .
				self::WARN .
				") > 0) AS warn, SUM(note = 'e_there') AS there, SUM(field = 'price') AS prices, " .
				implode(', ', $sums) .
				' FROM ' .
				$item .
				$at
		)->row;
		$out = [];

		foreach ($row as $name => $n) {
			$out[$name] = (int) $n;
		}

		$out['products'] = (int) $this->db->query(
			'SELECT COUNT(DISTINCT product_id) AS n FROM ' . $item . $at . ' AND state IN (0, 1, 2, 3, 4)'
		)->row['n'];
		$out['waiting'] = (int) $this->db->query(
			'SELECT COUNT(DISTINCT product_id) AS n FROM ' . $item . $at . ' AND state IN (0, 4)'
		)->row['n'];

		return [
			'id' => (int) $batch['batch_id'],
			'kind' => $batch['kind'],
			'title' => self::text($batch['title']),
			'state' => $batch['state'],
			'same' => (int) $batch['same'],
			'user' => self::text($batch['username']),
			'made' => $this->when($batch['made']),
			'ref' => (int) $batch['ref'],
			'sum' => $out
		];
	}

	// Other prices of the same products, which stay as they are, and the stores that show them.
	public function around($id) {
		$of =
			'(SELECT DISTINCT product_id FROM ' .
			$this->table('item') .
			' WHERE batch_id = ' .
			(int) $id .
			" AND field IN ('price', 'special') AND state IN (0, 1, 4)) x";
		$out = ['specials' => [], 'discounts' => [], 'stores' => []];
		$groups = $this->names('group');

		foreach (['specials' => 'product_special', 'discounts' => 'product_discount'] as $name => $table) {
			foreach (
				$this->db->query(
					'SELECT t.customer_group_id AS g, COUNT(DISTINCT t.product_id) AS n FROM ' .
						$of .
						' JOIN `' .
						DB_PREFIX .
						$table .
						'` t ON (t.product_id = x.product_id) GROUP BY t.customer_group_id'
				)->rows
				as $row
			) {
				$out[$name][] = [
					isset($groups[(int) $row['g']]) ? $groups[(int) $row['g']] : '#' . (int) $row['g'],
					(int) $row['n']
				];
			}
		}

		$stores = $this->names('store');

		if (count($stores) > 1) {
			foreach (
				$this->db->query(
					'SELECT s.store_id, COUNT(DISTINCT s.product_id) AS n FROM (SELECT DISTINCT product_id FROM ' .
						$this->table('item') .
						' WHERE batch_id = ' .
						(int) $id .
						' AND state IN (0, 1, 4)) x JOIN `' .
						DB_PREFIX .
						'product_to_store` s ON (s.product_id = x.product_id) GROUP BY s.store_id'
				)->rows
				as $row
			) {
				$out['stores'][] = [
					isset($stores[(int) $row['store_id']])
						? $stores[(int) $row['store_id']]
						: '#' . (int) $row['store_id'],
					(int) $row['n']
				];
			}
		}

		return $out;
	}

	public function items($id, $only, $page, $say, $product = 0) {
		$names = self::flagNames();
		$states = [
			'problem' => 'state = 5',
			'saved' => 'state IN (1, 3)',
			'kept' => 'state = 2',
			'left' => 'state = 7',
			'waits' => 'state IN (0, 4)'
		];
		$where = 'i.batch_id = ' . (int) $id . ($product ? ' AND i.product_id = ' . (int) $product : '');

		if (isset($names[$only])) {
			$where .= ' AND (i.flags & ' . $names[$only] . ') > 0';
		} elseif ($only === 'warn') {
			$where .= ' AND (i.flags & ' . self::WARN . ') > 0 AND i.state IN (0, 1, 2, 3, 4)';
		} elseif (isset($states[$only])) {
			$where .= ' AND i.' . $states[$only];
		}

		$count = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('item') . ' i WHERE ' . $where)
			->row['n'];
		$page = max(0, min((int) $page, (int) ceil($count / 100) - 1));
		$rows = $this->db->query(
			'SELECT i.* FROM ' .
				$this->table('item') .
				' i WHERE ' .
				$where .
				' ORDER BY i.item_id LIMIT ' .
				$page * 100 .
				', 100'
		)->rows;

		return ['count' => $count, 'page' => $page, 'rows' => $this->present($rows, $say)];
	}

	public function present($rows, $say) {
		$ids = $out = [];

		foreach ($rows as $row) {
			$ids[(int) $row['product_id']] = (int) $row['product_id'];
		}

		$names = $this->titles(array_values($ids));
		$languages = $this->names('language');
		$groups = $this->names('group');
		$options = $labels = [];

		foreach ($rows as $row) {
			if (strpos($row['field'], 'option_') === 0) {
				$options[] = (int) $row['lang'];
			}
		}

		foreach (
			$options ? $this->options(array_values($ids), (int) $this->config->get('config_language_id'), $options) : []
			as $list
		) {
			foreach ($list as $one) {
				$labels[$one['o']] = $one['name'];
			}
		}

		foreach ($rows as $row) {
			$f = self::field($row['field']);
			$id = (int) $row['product_id'];
			$shown = [];

			foreach (['old_text', 'new_text', 'now_text'] as $part) {
				$text =
					(int) $row['state'] === self::PROBLEM && $part === 'new_text'
						? trim(self::text($row[$part]), '|')
						: $this->words($row['field'], $row[$part], $say);
				$shown[] = mb_strlen($text, 'UTF-8') > 300 ? mb_substr($text, 0, 300, 'UTF-8') . ' ...' : $text;
			}

			$flags = [];

			foreach (self::flagNames() as $name => $bit) {
				if ((int) $row['flags'] & $bit) {
					$flags[] = $name;
				}
			}

			$out[] = [
				'item' => (int) $row['item_id'],
				'batch' => (int) $row['batch_id'],
				'id' => $id,
				'name' => isset($names[$id]) ? $names[$id][0] : '#' . $id,
				'model' => isset($names[$id]) ? $names[$id][1] : '',
				'field' => $row['field'],
				'langid' => (int) $row['lang'],
				'lang' =>
					$f && $f['t'] === 'd' && count($languages) > 1 && isset($languages[(int) $row['lang']])
						? $languages[(int) $row['lang']]
						: ($f && $f['t'] === 's' && count($groups) > 1 && isset($groups[(int) $row['lang']])
							? $groups[(int) $row['lang']]
							: ($f && $f['t'] === 'o'
								? (isset($labels[(int) $row['lang']])
									? $labels[(int) $row['lang']]
									: '#' . (int) $row['lang'])
								: '')),
				'delta' => (int) $row['delta'],
				'old' => $shown[0],
				'new' => $shown[1],
				'now' => $shown[2],
				'flags' => $flags,
				'note' => $row['note'],
				'state' => (int) $row['state'],
				'made' => $this->when($row['made'])
			];
		}

		return $out;
	}

	public function titles($ids) {
		$out = [];

		if ($ids) {
			foreach (
				$this->db->query(
					'SELECT p.product_id, p.model, d.name FROM `' .
						DB_PREFIX .
						'product` p LEFT JOIN `' .
						DB_PREFIX .
						'product_description` d ON (d.product_id = p.product_id AND d.language_id = ' .
						(int) $this->config->get('config_language_id') .
						') WHERE p.product_id IN (' .
						implode(',', array_map('intval', $ids)) .
						')'
				)->rows
				as $row
			) {
				$out[(int) $row['product_id']] = [
					self::text((string) $row['name']) === '' ? self::text($row['model']) : self::text($row['name']),
					self::text($row['model'])
				];
			}
		}

		return $out;
	}

	// Leaves one change out, takes it in again, or says that it goes over what is in the store now.
	public function leave($id, $item, $what) {
		$row = $this->db->query(
			'SELECT i.* FROM ' .
				$this->table('item') .
				' i JOIN ' .
				$this->table('change') .
				" c ON (c.batch_id = i.batch_id AND c.state IN ('ready', 'stopped')) WHERE i.item_id = " .
				(int) $item .
				' AND i.batch_id = ' .
				(int) $id
		)->row;

		if (!$row) {
			return false;
		}

		$state = (int) $row['state'];

		if ($what === 'over' && !(int) $row['ref'] && $state === self::OUT && (int) $row['flags'] & self::CHANGED) {
			$this->db->query(
				'UPDATE ' .
					$this->table('item') .
					" SET old_text = now_text, now_text = '', flags = flags & ~" .
					self::CHANGED .
					', state = 0 WHERE item_id = ' .
					(int) $item
			);
			$row['old_text'] = $row['now_text'];
			$row['flags'] = (int) $row['flags'] & ~self::CHANGED;
			$row['state'] = 0;
			$row['new_text'] = self::whole(
				$row['field'],
				(string) $row['old_text'],
				implode(
					'|',
					array_slice(
						explode('|', (string) $row['new_text']),
						0,
						$row['field'] === 'special' && $row['new_text'] !== '' && $row['new_text'][0] !== '~' ? 3 : 99
					)
				)
			);

			foreach ($this->look([$row]) as $one) {
				$this->db->query(
					'UPDATE ' .
						$this->table('item') .
						' SET flags = ' .
						(int) $one['flags'] .
						', new_text = ' .
						$this->blob($row['new_text']) .
						' WHERE item_id = ' .
						(int) $item
				);
			}

			return true;
		}

		if ($what === 'out' && $state === self::WAITS) {
			$this->db->query(
				'UPDATE ' .
					$this->table('item') .
					' SET state = ' .
					self::OUT .
					' WHERE item_id = ' .
					(int) $item .
					' AND state = 0'
			);

			return true;
		}

		if ($what === 'in' && $state === self::OUT && !((int) $row['flags'] & self::CHANGED)) {
			$this->db->query(
				'UPDATE ' .
					$this->table('item') .
					' SET state = 0 WHERE item_id = ' .
					(int) $item .
					' AND state = ' .
					self::OUT
			);

			return true;
		}

		return false;
	}

	// ---- saving, in portions ----

	// Returns '' or the reason nothing was done.
	public function run($id, $seen, $user, $limit, $again) {
		$batch = $this->get($id);

		// A second click finds it saved.
		if ($batch && $batch['state'] === 'done') {
			return '';
		}

		if (!$batch || !in_array($batch['state'], ['ready', 'running', 'stopped'], true)) {
			return 'error_batch';
		}

		if ($batch['state'] === 'stopped' && !$again) {
			return 'error_stopped';
		}

		// One portion at a time in the whole store, so two sets never write the same product together.
		if (!$this->lock('write', $batch['kind'] === 'plan' ? 0 : 5)) {
			return 'error_busy';
		}

		// It may be another one by now.
		$batch = $this->get($id);

		if (!$batch || !in_array($batch['state'], ['ready', 'running', 'stopped'], true)) {
			$problem = $batch && $batch['state'] === 'done' ? '' : 'error_batch';
		} elseif ($batch['state'] === 'stopped' && !$again) {
			$problem = 'error_stopped';
		} else {
			$problem = $this->portion($batch, $seen, $user, $limit, $again);
		}

		$this->unlock('write');

		return $problem;
	}

	// Ends a set that was stopped or cut off. What was not saved is left out. Returns '' or the reason.
	public function finish($id, $user) {
		if (!$this->lock('write', 5)) {
			return 'error_busy';
		}

		$batch = $this->get($id);

		if (!$batch || !in_array($batch['state'], ['running', 'stopped'], true)) {
			$this->unlock('write');

			return 'error_batch';
		}

		$done = [];

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->table('item') .
					' WHERE batch_id = ' .
					(int) $id .
					' AND state = ' .
					self::WRITES .
					' LIMIT 1000'
			)->rows
			as $row
		) {
			$there = $this->arrived($row);

			if ($there !== null) {
				$row['state'] = self::SAVED;
				$row['new_text'] = $there;
				$row['note'] = 'e_there';
				$row['user_id'] = (int) $user[0];
				$row['made'] = time();
				$done[] = $row;
			}
		}

		$saved = $this->note($done);
		$this->db->query(
			'UPDATE ' .
				$this->table('item') .
				" SET note = 'e_unsure' WHERE batch_id = " .
				(int) $id .
				' AND state = ' .
				self::WRITES .
				' AND delta <> 0'
		);
		$this->db->query(
			'UPDATE ' .
				$this->table('item') .
				' SET state = ' .
				self::OUT .
				' WHERE batch_id = ' .
				(int) $id .
				' AND state IN (0, 4)'
		);
		$this->db->query('UPDATE ' . $this->table('change') . " SET state = 'done' WHERE batch_id = " . (int) $id);
		$this->unlock('write');

		if ($saved) {
			$this->cache->delete('product');
		}

		return '';
	}

	private function portion($batch, $seen, $user, $limit, $again) {
		$id = (int) $batch['batch_id'];
		$item = $this->table('item');
		$change = $this->table('change');

		if ($batch['state'] !== 'running') {
			$row = $this->db->query(
				'SELECT COUNT(DISTINCT product_id) AS n, SUM(state IN (0, 4) AND (flags & ' .
					self::WARN .
					') > 0) AS w FROM ' .
					$item .
					' WHERE batch_id = ' .
					$id .
					' AND state IN (0, 1, 2, 4)'
			)->row;

			if ((int) $row['w'] && !$seen) {
				return 'error_seen';
			}

			$this->db->query(
				'UPDATE ' .
					$change .
					" SET state = 'running', user_id = " .
					(int) $user[0] .
					", username = '" .
					$this->db->escape($user[1]) .
					"'" .
					($batch['state'] === 'ready' ? ', made = ' . time() : '') .
					' WHERE batch_id = ' .
					$id .
					" AND state = '" .
					$batch['state'] .
					"'"
			);

			if (!$this->db->countAffected()) {
				return 'error_busy';
			}
		}

		$rows = $this->db->query(
			'SELECT * FROM ' .
				$item .
				' WHERE batch_id = ' .
				$id .
				' AND state IN (0, 4) ORDER BY item_id LIMIT ' .
				(int) $limit
		)->rows;
		$log = new Webguard_Products_Studio_Log($this->registry);
		$ids = $priced = $saved = [];

		foreach ($rows as $row) {
			$ids[] = (int) $row['item_id'];

			if (in_array($row['field'], ['price', 'special', 'quantity'], true)) {
				$priced[(int) $row['product_id']] = (int) $row['product_id'];
			}
		}

		// What somebody else changed before is not put down to this person.
		$log->record(array_values($priced), 'outside', [0, ''], 0, true);

		if ($ids) {
			$this->db->query('UPDATE ' . $item . ' SET state = 4 WHERE item_id IN (' . implode(',', $ids) . ')');
		}

		$end = microtime(true) + 0.9;
		$done = $left = [];
		$size = 0;

		foreach ($rows as $row) {
			// Not tried in this portion, and not to be taken for cut off in the next.
			if (microtime(true) > $end) {
				if ((int) $row['state'] === self::WAITS) {
					$left[] = (int) $row['item_id'];
				}

				continue;
			}

			$done[] = $this->save($row, $user);
			$size += strlen($row['old_text']) + strlen($row['new_text']);

			if (count($done) >= 50 || $size > 400000) {
				$saved += $this->note($done);
				$done = [];
				$size = 0;
			}
		}

		$saved += $this->note($done);

		if ($left) {
			$this->db->query(
				'UPDATE ' . $item . ' SET state = 0 WHERE state = 4 AND item_id IN (' . implode(',', $left) . ')'
			);
		}

		if ($saved) {
			$this->cache->delete('product');
			$log->record(array_values($priced), $batch['kind'] === 'plan' ? 'plan' : 'here', $user, $id, true);
			$this->tell($saved, $id);
		}

		if (
			!$this->db->query(
				'SELECT item_id FROM ' . $item . ' WHERE batch_id = ' . $id . ' AND state IN (0, 4) LIMIT 1'
			)->row
		) {
			$this->db->query(
				'UPDATE ' . $change . " SET state = 'done' WHERE batch_id = " . $id . " AND state = 'running'"
			);
		}

		return '';
	}

	// One value, and the line of the history for it. A change that was cut off by a crash and is already there counts as saved.
	private function save($row, $user) {
		$old = (string) $row['old_text'];
		$new = (string) $row['new_text'];
		$again = (int) $row['state'] === self::WRITES;
		$delta = (int) $row['delta'];
		$there = null;
		$note = '';

		// One value the database refuses does not hold up the others.
		$result = self::quietly(function () use (&$row, &$there, $old, $new, $again, $delta) {
			$there = $again ? $this->arrived($row) : null;

			if ($there !== null) {
				return ['ok', $there, 'e_there'];
			}

			[$what, $now] = $this->write($row['product_id'], $row['field'], $row['lang'], $old, $new);

			if (
				$again &&
				$what === 'changed' &&
				$row['field'] === 'categories' &&
				$this->partly($old, $new, (string) $now)
			) {
				[$what, $now] = $this->write($row['product_id'], $row['field'], $row['lang'], (string) $now, $new);
			}

			// Stock by plus or minus goes on from what is there, also when an order came in between.
			for ($i = 0; $delta && $what === 'changed' && !$again && $i < 5; $i++) {
				$next = (int) $now + $delta;

				if (abs($next) > 2147483647) {
					break;
				}

				$row['old_text'] = (string) $now;
				[$what, $now] = $this->write(
					$row['product_id'],
					$row['field'],
					$row['lang'],
					$row['old_text'],
					(string) $next
				);
			}

			return [$what, $now];
		});

		// The database gave an error. Was it saved nevertheless?
		if (!is_array($result)) {
			$result = self::quietly(function () use ($row) {
				$there = $this->arrived($row);

				return $there === null ? ['failed', '', 'e_db'] : ['ok', $there, 'e_there'];
			});
		}

		[$what, $now] = is_array($result) ? $result : ['failed', ''];

		if ($what === 'failed' || isset($result[2])) {
			$note = isset($result[2]) ? $result[2] : 'e_check';
		} elseif ($what === 'gone') {
			$note = 'e_gone';
		} elseif ($what === 'changed' && $again && $delta) {
			// Nobody can tell any more whether it was counted.
			$note = 'e_unsure';
		}

		if ($what === 'ok') {
			$row['state'] = self::SAVED;
			$row['new_text'] = $now;
		} else {
			$row['state'] = $what === 'changed' ? self::KEPT : self::PROBLEM;
			$row['now_text'] = $now;
		}

		$row['note'] = $note;

		$row['user_id'] = (int) $user[0];
		$row['made'] = time();

		return $row;
	}

	// Writes the lines of the history together. Returns the products that were changed.
	private function note($rows) {
		$saved = $refs = $sql = [];

		foreach ($rows as $r) {
			$sql[] =
				'(' .
				(int) $r['item_id'] .
				', ' .
				(int) $r['batch_id'] .
				', ' .
				(int) $r['product_id'] .
				", '" .
				$this->db->escape($r['field']) .
				"', " .
				(int) $r['lang'] .
				', ' .
				$this->blob($r['old_text']) .
				', ' .
				$this->blob($r['new_text']) .
				', ' .
				$this->blob($r['now_text']) .
				', ' .
				(int) $r['flags'] .
				", '" .
				$this->db->escape($r['note']) .
				"', " .
				(int) $r['state'] .
				', ' .
				(int) $r['user_id'] .
				', ' .
				(int) $r['made'] .
				', ' .
				(int) $r['ref'] .
				', ' .
				(int) $r['delta'] .
				')';

			if ((int) $r['state'] === self::SAVED) {
				$saved[(int) $r['product_id']] = (int) $r['product_id'];

				if ((int) $r['ref']) {
					$refs[] = (int) $r['ref'];
				}
			}
		}

		if ($sql) {
			$this->db->query(
				'INSERT INTO ' .
					$this->table('item') .
					' (item_id, batch_id, product_id, field, lang, old_text, new_text, now_text, flags, note, state, user_id, made, ref, delta) VALUES ' .
					implode(', ', $sql) .
					' ON DUPLICATE KEY UPDATE old_text = VALUES(old_text), new_text = VALUES(new_text), now_text = VALUES(now_text), note = VALUES(note), state = VALUES(state), user_id = VALUES(user_id), made = VALUES(made)'
			);
		}

		// What was taken back is marked, and so on along the chain: taking back a taking back makes the first one saved again.
		for ($i = 0; $refs && $i < 100; $i++) {
			$item = $this->table('item');
			$next = [];

			foreach (
				$this->db->query(
					'SELECT ref FROM ' . $item . ' WHERE ref > 0 AND item_id IN (' . implode(',', $refs) . ')'
				)->rows
				as $row
			) {
				$next[] = (int) $row['ref'];
			}

			[$from, $to] = $i % 2 ? [self::UNDONE, self::SAVED] : [self::SAVED, self::UNDONE];
			$this->db->query(
				'UPDATE ' .
					$item .
					' SET state = ' .
					$to .
					' WHERE item_id IN (' .
					implode(',', $refs) .
					') AND state = ' .
					$from
			);
			$refs = $next;
		}

		return $saved;
	}

	// Other extensions can listen to our own event. OpenCart's event is sent on only when the owner asked for it.
	private function tell($ids, $batch) {
		try {
			$route = 'extension/module/webguard_products_studio/changed';
			$args = [array_values($ids), $batch];
			$output = null;
			$this->event->trigger('model/' . $route . '/after', [&$route, &$args, &$output]);

			if ($this->setting('tell') !== '1' || !defined('DIR_CATALOG')) {
				return;
			}

			$this->load->model('catalog/product');
			$model = $this->registry->get('model_catalog_product');
			Webguard_Products_Studio_Log::$quiet = true;

			foreach ($ids as $id) {
				$data = $model->getProduct($id);
				$parts = [
					'product_description' => 'getProductDescriptions',
					'product_category' => 'getProductCategories',
					'product_filter' => 'getProductFilters',
					'product_attribute' => 'getProductAttributes',
					'product_option' => 'getProductOptions',
					'product_discount' => 'getProductDiscounts',
					'product_special' => 'getProductSpecials',
					'product_image' => 'getProductImages',
					'product_download' => 'getProductDownloads',
					'product_related' => 'getProductRelated',
					'product_reward' => 'getProductRewards',
					'product_store' => 'getProductStores',
					'product_layout' => 'getProductLayouts',
					'product_seo_url' => 'getProductSeoUrls'
				];

				foreach ($parts as $name => $method) {
					$data[$name] = $model->$method($id);
				}

				$route = 'catalog/product/editProduct';
				$args = [$id, $data];
				$output = null;
				$this->event->trigger('model/catalog/product/editProduct/after', [&$route, &$args, &$output]);
			}
		} catch (\Throwable $e) {
			$this->log->write(
				'Products Studio: another extension did not take the news of a change. ' . $e->getMessage()
			);
		}

		Webguard_Products_Studio_Log::$quiet = false;
	}

	public function stop($id) {
		$this->db->query(
			'UPDATE ' .
				$this->table('change') .
				" SET state = 'stopped' WHERE batch_id = " .
				(int) $id .
				" AND state = 'running'"
		);
	}

	// ---- taking back ----

	public function undo($id, $product, $item, $title, $user) {
		$batch = $this->get($id);

		if (!$batch || !in_array($batch['state'], ['done', 'stopped', 'running'], true)) {
			return 0;
		}

		$where =
			'batch_id = ' .
			(int) $id .
			' AND state = ' .
			self::SAVED .
			($product ? ' AND product_id = ' . (int) $product : '') .
			($item ? ' AND item_id = ' . (int) $item : '');

		if (!$this->db->query('SELECT item_id FROM ' . $this->table('item') . ' WHERE ' . $where . ' LIMIT 1')->row) {
			return 0;
		}

		$new = $this->begin('undo', $title, [], $user, $id);
		$this->db->query(
			'INSERT IGNORE INTO ' .
				$this->table('item') .
				' (batch_id, product_id, field, lang, old_text, new_text, now_text, flags, note, state, user_id, made, ref, delta) SELECT ' .
				$new .
				", product_id, field, lang, new_text, old_text, '', 0, '', 0, 0, 0, item_id, 0 FROM " .
				$this->table('item') .
				' WHERE ' .
				$where .
				' ORDER BY item_id'
		);

		return $new;
	}

	// What a taking back is called. Taking back a taking back changes again.
	public function undoTitle($batch, $taken, $again) {
		$first = $batch;

		for ($i = 1; $first['kind'] === 'undo' && $i < 50; $i++) {
			$next = $this->get($first['ref']);

			if (!$next) {
				break;
			}

			$first = $next;
		}

		return sprintf($first['kind'] === 'undo' || $i % 2 ? $taken : $again, self::text($first['title']));
	}

	// ---- the history ----

	public function history($find, $kind, $page) {
		$where = "c.state IN ('running', 'stopped', 'done')";

		if (in_array($kind, ['edit', 'many', 'import', 'plan', 'undo'], true)) {
			$where .= " AND c.kind = '" . $kind . "'";
		}

		if ($find !== '') {
			$ids = [];

			foreach (
				$this->db->query(
					'SELECT p.product_id' .
						$this->where(['find' => $find], (int) $this->config->get('config_language_id')) .
						' LIMIT 500'
				)->rows
				as $row
			) {
				$ids[] = (int) $row['product_id'];
			}

			$where .=
				" AND (c.username LIKE '%" .
				$this->db->escape(addcslashes($find, '%_\\')) .
				"%'" .
				($ids
					? ' OR EXISTS (SELECT 1 FROM ' .
						$this->table('item') .
						' i WHERE i.batch_id = c.batch_id AND i.product_id IN (' .
						implode(',', $ids) .
						'))'
					: '') .
				')';
		}

		$count = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('change') . ' c WHERE ' . $where)
			->row['n'];
		$page = max(0, min((int) $page, (int) ceil($count / 30) - 1));
		$out = [];

		foreach (
			$this->db->query(
				'SELECT c.* FROM ' .
					$this->table('change') .
					' c WHERE ' .
					$where .
					' ORDER BY c.batch_id DESC LIMIT ' .
					$page * 30 .
					', 30'
			)->rows
			as $row
		) {
			$n = $this->db->query(
				'SELECT SUM(state = 1) AS saved, SUM(state = 2) AS kept, SUM(state = 3) AS undone, SUM(state IN (0, 4)) AS waits, COUNT(DISTINCT IF(state IN (1, 3), product_id, NULL)) AS products, MIN(product_id) AS product FROM ' .
					$this->table('item') .
					' WHERE batch_id = ' .
					(int) $row['batch_id']
			)->row;
			$titles = (int) $n['products'] === 1 ? $this->titles([(int) $n['product']]) : [];
			$out[] = [
				'id' => (int) $row['batch_id'],
				'kind' => $row['kind'],
				'title' => self::text($row['title']),
				'user' => self::text($row['username']),
				'made' => $this->when($row['made']),
				'state' => $row['state'],
				'ref' => (int) $row['ref'],
				'saved' => (int) $n['saved'],
				'kept' => (int) $n['kept'],
				'undone' => (int) $n['undone'],
				'waits' => (int) $n['waits'],
				'products' => (int) $n['products'],
				'name' => $titles ? $titles[(int) $n['product']][0] : ''
			];
		}

		return ['count' => $count, 'page' => $page, 'rows' => $out];
	}

	// Changes of one product made here, the newest first.
	public function of($product, $say) {
		$rows = $this->db->query(
			'SELECT i.*, c.username, c.kind, c.title FROM ' .
				$this->table('item') .
				' i JOIN ' .
				$this->table('change') .
				' c ON (c.batch_id = i.batch_id) WHERE i.product_id = ' .
				(int) $product .
				' AND i.state IN (1, 3) ORDER BY i.made DESC, i.item_id DESC LIMIT 100'
		)->rows;
		$out = $this->present($rows, $say);

		foreach ($out as $i => $row) {
			$out[$i]['user'] = self::text($rows[$i]['username']);
			$out[$i]['kind'] = $rows[$i]['kind'];
		}

		return $out;
	}

	// Old sets go in portions.
	public function prune($cut) {
		foreach (
			$this->db->query(
				'SELECT batch_id FROM ' .
					$this->table('change') .
					' WHERE made < ' .
					(int) $cut .
					" AND state <> 'running' AND batch_id NOT IN (SELECT start_batch FROM " .
					$this->table('plan') .
					" WHERE state IN ('starts', 'on', 'ends')) ORDER BY batch_id LIMIT 5"
			)->rows
			as $row
		) {
			$this->db->query(
				'DELETE FROM ' . $this->table('item') . ' WHERE batch_id = ' . (int) $row['batch_id'] . ' LIMIT 2000'
			);

			if ($this->db->countAffected() < 2000) {
				$this->db->query(
					'DELETE FROM ' . $this->table('change') . ' WHERE batch_id = ' . (int) $row['batch_id']
				);
			}
		}
	}
}
