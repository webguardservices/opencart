<?php
/**
 * Report Studio: what each product costs, since when, who changed it, and lists pasted from a spreadsheet.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Report_Costs {
	const MOST = 99999999;
	const LINES = 10000;

	private $registry;
	private $facts;

	public function __construct($registry, $facts) {
		$this->registry = $registry;
		$this->facts = $facts;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// A number as people write it. Returns array(number, true when it can be read in two ways) or null.
	public static function number($text) {
		$text = trim((string) $text);
		$text = preg_replace('/^(?:[A-Za-z]{3}|\p{Sc})\s*|\s*(?:[A-Za-z]{3}|\p{Sc})$/u', '', $text);
		$text = preg_replace('/[\s\x{A0}\x{202F}\']/u', '', (string) $text);

		if (!preg_match('/^\d[\d.,]*$/D', (string) $text) || strlen($text) > 20) {
			return null;
		}

		$dot = strrpos($text, '.');
		$comma = strrpos($text, ',');
		$twoWays = false;

		if ($dot !== false && $comma !== false) {
			$decimal = $dot > $comma ? '.' : ',';
			$other = $decimal === '.' ? ',' : '.';

			// Thousands come in groups of three.
			if (!preg_match('/^\d{1,3}(?:[' . $other . ']\d{3})+[' . $decimal . ']\d*$/D', $text)) {
				return null;
			}

			$text = str_replace($decimal, '.', str_replace($other, '', $text));
		} elseif ($dot !== false || $comma !== false) {
			$mark = $dot !== false ? '.' : ',';

			if (substr_count($text, $mark) > 1) {
				if (!preg_match('/^\d{1,3}(?:[' . $mark . ']\d{3})+$/D', $text)) {
					return null;
				}

				$text = str_replace($mark, '', $text);
			} else {
				$twoWays = (bool) preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/D', $text);
				$text = str_replace($mark, '.', $text);
			}
		}

		$text = rtrim($text, '.');

		return is_numeric($text) && (float) $text <= self::MOST ? [round((float) $text, 4), $twoWays] : null;
	}

	private function currentSql() {
		$t = $this->facts->t('cost');

		return "SELECT x.product_id, x.cost, x.valid_from FROM {$t} x JOIN (SELECT product_id, MAX(valid_from) AS v FROM {$t} WHERE valid_from <= '" .
			date('Y-m-d') .
			"' GROUP BY product_id) y ON (y.product_id = x.product_id AND y.v = x.valid_from)";
	}

	public function current($pid) {
		$row = $this->db->query(
			'SELECT cost FROM ' .
				$this->facts->t('cost') .
				' WHERE product_id = ' .
				(int) $pid .
				" AND valid_from <= '" .
				date('Y-m-d') .
				"' ORDER BY valid_from DESC LIMIT 1"
		)->row;

		return $row ? (float) $row['cost'] : null;
	}

	public function history($pid) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT valid_from, cost, person, changed FROM ' .
					$this->facts->t('cost') .
					' WHERE product_id = ' .
					(int) $pid .
					' ORDER BY valid_from DESC LIMIT 200'
			)->rows
			as $row
		) {
			$out[] = [
				'from' => $row['valid_from'] === Webguard_Report_Facts::START ? '' : $row['valid_from'],
				'cost' => (float) $row['cost'],
				'person' => Webguard_Report_Studio::clean($row['person']),
				'changed' => substr($row['changed'], 0, 16)
			];
		}

		return $out;
	}

	// The products with their cost now, best selling first. Products no longer in the catalog are there too if they were sold.
	public function rows($find, $only, $skip, $limit = 50, $days = []) {
		$p = DB_PREFIX;
		$language = (int) $this->config->get('config_language_id');
		$s = $this->facts->statuses(['sale', 'part']);
		$since = date('Y-m-d', strtotime('-89 days'));
		$utf = function ($column) {
			return "CONVERT({$column} USING utf8mb4) COLLATE utf8mb4_general_ci";
		};
		$where = '1';

		if ($find !== '') {
			$parts = [];

			foreach (array_unique([$find, htmlspecialchars($find, ENT_COMPAT, 'UTF-8')]) as $text) {
				$like = "LIKE '%" . $this->db->escape(addcslashes($text, '\\%_')) . "%'";
				$parts[] = "t.name {$like} OR t.model {$like} OR t.sku {$like}";
			}

			$where .= ' AND (' . implode(' OR ', $parts) . ')';
		}

		$span = '';

		if ($only === 'period') {
			// Exactly the products that were sold in these days without a known cost.
			$where .= ' AND t.missing > 0';
			$span =
				" AND day >= '" . $this->db->escape($days[0]) . "' AND day <= '" . $this->db->escape($days[1]) . "'";
			$since = $days[0];
		} elseif ($only === 'missing') {
			$where .= ' AND (t.cost IS NULL OR t.missing > 0)';
		} elseif ($only === 'sold') {
			$where .= ' AND t.net > 0';
		}

		$from =
			"FROM (SELECT a.product_id, COALESCE({$utf('d.name')}, n.name, '') AS name, COALESCE({$utf(
				'p.model'
			)}, n.model, '') AS model, COALESCE({$utf(
				'p.sku'
			)}, '') AS sku, p.price, p.product_id AS here, k.cost, k.valid_from, COALESCE(s.net, 0) AS net, COALESCE(s.missing, 0) AS missing FROM (SELECT product_id FROM `{$p}product` UNION SELECT DISTINCT product_id FROM " .
			$this->facts->t('line') .
			" WHERE product_id > 0) a LEFT JOIN `{$p}product` p ON (p.product_id = a.product_id) LEFT JOIN `{$p}product_description` d ON (d.product_id = a.product_id AND d.language_id = {$language}) LEFT JOIN " .
			$this->facts->t('name') .
			' n ON (n.product_id = a.product_id) LEFT JOIN (' .
			$this->currentSql() .
			") k ON (k.product_id = a.product_id) LEFT JOIN (SELECT product_id, SUM(IF(day >= '{$since}', net, 0)) AS net, SUM(cost IS NULL) AS missing FROM " .
			$this->facts->t('line') .
			" WHERE status IN ({$s}){$span} GROUP BY product_id) s ON (s.product_id = a.product_id)) t WHERE {$where}";
		$count = (int) $this->db->query('SELECT COUNT(*) AS n ' . $from)->row['n'];
		$rows = [];

		foreach (
			$this->db->query(
				'SELECT t.* ' .
					$from .
					' ORDER BY t.net DESC, t.name, t.product_id LIMIT ' .
					max(0, (int) $skip) .
					', ' .
					(int) $limit
			)->rows
			as $row
		) {
			$cost = $row['cost'] === null ? null : (float) $row['cost'];
			$price = $row['price'] === null ? null : (float) $row['price'];
			$rows[] = [
				'pid' => (int) $row['product_id'],
				'name' => Webguard_Report_Studio::clean($row['name']),
				'model' => Webguard_Report_Studio::clean($row['model']),
				'sku' => Webguard_Report_Studio::clean($row['sku']),
				'price' => $price,
				'here' => $row['here'] !== null,
				'cost' => $cost,
				'from' =>
					$row['valid_from'] === null || $row['valid_from'] === Webguard_Report_Facts::START
						? ''
						: $row['valid_from'],
				'net' => (float) $row['net'],
				'missing' => (int) $row['missing'],
				'margin' => $cost !== null && $price > 0 ? round((($price - $cost) / $price) * 100, 1) : null
			];
		}

		return ['count' => $count, 'rows' => $rows];
	}

	// How many products were sold in these days whose cost for that day is not known.
	public function unknownCount($from, $to) {
		return (int) $this->db->query(
			'SELECT COUNT(DISTINCT product_id) AS n FROM ' .
				$this->facts->t('line') .
				' WHERE cost IS NULL AND product_id > 0 AND status IN (' .
				$this->facts->statuses(['sale', 'part']) .
				") AND day >= '" .
				$this->db->escape($from) .
				"' AND day <= '" .
				$this->db->escape($to) .
				"'"
		)->row['n'];
	}

	// Order lines that belong to no product, so that no cost can be entered for them.
	public function strayCount($from, $to) {
		return (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM ' .
				$this->facts->t('line') .
				' WHERE cost IS NULL AND product_id = 0 AND status IN (' .
				$this->facts->statuses(['sale', 'part']) .
				") AND day >= '" .
				$this->db->escape($from) .
				"' AND day <= '" .
				$this->db->escape($to) .
				"'"
		)->row['n'];
	}

	// A column for costs another extension has put into the product table, or ''.
	private function otherColumn() {
		foreach ($this->db->query('SHOW COLUMNS FROM `' . DB_PREFIX . 'product`')->rows as $row) {
			if (
				preg_match(
					'/^(?:(?:product_|item_|unit_)?cost(?:_price)?|purchase_price|buying_price|price_cost|wholesale_cost)$/iD',
					$row['Field']
				) &&
				preg_match('/^(?:decimal|float|double)/i', $row['Type'])
			) {
				return $row['Field'];
			}
		}

		return '';
	}

	private function otherSql($column) {
		return 'FROM `' .
			DB_PREFIX .
			'product` p LEFT JOIN ' .
			$this->facts->t('cost') .
			" c ON (c.product_id = p.product_id) WHERE c.product_id IS NULL AND p.`{$column}` > 0";
	}

	public function otherCount() {
		$column = $this->otherColumn();

		return $column === ''
			? 0
			: (int) $this->db->query('SELECT COUNT(*) AS n ' . $this->otherSql($column))->row['n'];
	}

	// Those costs as a list, so that they are looked at before they are saved.
	public function otherList() {
		$column = $this->otherColumn();
		$out = '';

		foreach (
			$column === ''
				? []
				: $this->db->query(
					"SELECT p.product_id, p.`{$column}` AS cost " .
						$this->otherSql($column) .
						' ORDER BY p.product_id LIMIT ' .
						self::LINES
				)->rows
			as $row
		) {
			$out .= (int) $row['product_id'] . "\t" . Webguard_Report_Facts::number($row['cost']) . "\n";
		}

		return $out;
	}

	// ---- writing ----

	private function old($pids) {
		$out = [];

		foreach ($pids as $pid) {
			$out[(int) $pid] = [];
		}

		foreach (array_chunk(array_keys($out), 500) as $part) {
			foreach (
				$this->db->query(
					'SELECT * FROM ' .
						$this->facts->t('cost') .
						' WHERE product_id IN (' .
						implode(',', $part) .
						') ORDER BY product_id, valid_from'
				)->rows
				as $row
			) {
				$out[(int) $row['product_id']][] = [
					$row['valid_from'],
					$row['cost'],
					(int) $row['user_id'],
					$row['person'],
					$row['changed']
				];
			}
		}

		return $out;
	}

	// What a change left behind, so that Undo can tell whether somebody changed it since.
	private function left($pids) {
		$out = [];

		foreach ($this->old($pids) as $pid => $list) {
			$out[$pid] = implode(
				'|',
				array_map(function ($r) {
					return $r[0] . ' ' . $r[1];
				}, $list)
			);
		}

		return $out;
	}

	private function remember($old, $label) {
		$this->db->query(
			'INSERT INTO ' .
				$this->facts->t('change') .
				" SET at = '" .
				date('Y-m-d H:i:s') .
				"', user_id = " .
				(int) $this->user->getId() .
				', n = ' .
				count($old) .
				", label = '" .
				$this->db->escape(mb_substr($label, 0, 200, 'UTF-8')) .
				"', old = '" .
				$this->db->escape(json_encode(['old' => $old, 'left' => $this->left(array_keys($old))])) .
				"'"
		);
		$this->db->query(
			'DELETE FROM ' . $this->facts->t('change') . ' WHERE change_id <= ' . ((int) $this->db->getLastId() - 100)
		);
	}

	private function write($rows) {
		foreach (array_chunk($rows, 300) as $part) {
			$this->db->query(
				'REPLACE INTO ' .
					$this->facts->t('cost') .
					' (product_id, valid_from, cost, user_id, person, changed) VALUES ' .
					implode(', ', $part)
			);
		}
	}

	// $costs: product id => cost. $from: auto (a first cost counts for all orders, a later one from today), start (all orders, also past ones) or a day.
	public function set($costs, $from, $label) {
		$known = [];

		foreach (array_chunk(array_map('intval', array_keys($costs)), 500) as $part) {
			foreach (
				$this->db->query(
					'SELECT product_id FROM `' .
						DB_PREFIX .
						'product` WHERE product_id IN (' .
						implode(',', $part) .
						') UNION SELECT product_id FROM ' .
						$this->facts->t('name') .
						' WHERE product_id IN (' .
						implode(',', $part) .
						')'
				)->rows
				as $row
			) {
				$known[(int) $row['product_id']] = true;
			}
		}

		$costs = array_intersect_key($costs, $known);
		unset($costs[0]);

		if (!$costs) {
			return 0;
		}

		$old = $this->old(array_keys($costs));
		$person = mb_substr((string) $this->user->getUserName(), 0, 64, 'UTF-8');
		$rows = $wipe = [];

		foreach ($costs as $pid => $cost) {
			$day =
				$from === 'start'
					? Webguard_Report_Facts::START
					: ($from === 'auto'
						? ($old[$pid]
							? date('Y-m-d')
							: Webguard_Report_Facts::START)
						: $from);

			if ($from === 'start') {
				$wipe[] = (int) $pid;
			}

			$rows[] =
				'(' .
				(int) $pid .
				", '" .
				$this->db->escape($day) .
				"', " .
				Webguard_Report_Facts::number($cost) .
				', ' .
				(int) $this->user->getId() .
				", '" .
				$this->db->escape($person) .
				"', '" .
				date('Y-m-d H:i:s') .
				"')";
		}

		foreach (array_chunk($wipe, 500) as $part) {
			$this->db->query(
				'DELETE FROM ' . $this->facts->t('cost') . ' WHERE product_id IN (' . implode(',', $part) . ')'
			);
		}

		$this->write($rows);
		$this->remember($old, $label);
		$this->facts->costChanged(array_keys($costs));

		return count($costs);
	}

	// Takes one line out of a product's cost history. '' is the first one.
	public function remove($pid, $from, $label) {
		$pid = (int) $pid;

		if ($from === 'now') {
			$row = $this->db->query(
				'SELECT valid_from FROM ' .
					$this->facts->t('cost') .
					" WHERE product_id = {$pid} AND valid_from <= '" .
					date('Y-m-d') .
					"' ORDER BY valid_from DESC LIMIT 1"
			)->row;
			$day = $row ? $row['valid_from'] : '';
		} else {
			$day = $from === '' ? Webguard_Report_Facts::START : $from;
		}

		$old = $this->old([$pid]);
		$this->db->query(
			'DELETE FROM ' .
				$this->facts->t('cost') .
				" WHERE product_id = {$pid} AND valid_from = '" .
				$this->db->escape($day) .
				"'"
		);

		if (!$this->db->countAffected()) {
			return false;
		}

		$this->remember($old, $label);
		$this->facts->costChanged([$pid]);

		return true;
	}

	public function lastChange() {
		$row = $this->db->query(
			'SELECT change_id, n, label, at FROM ' . $this->facts->t('change') . ' ORDER BY change_id DESC LIMIT 1'
		)->row;

		return $row
			? [
				'id' => (int) $row['change_id'],
				'n' => (int) $row['n'],
				'label' => $row['label'],
				'at' => substr($row['at'], 0, 16)
			]
			: null;
	}

	// Takes back the last change, and only that one. What was changed since in another way stays. Returns how many products stayed, or false.
	public function undo($id) {
		$row = $this->db->query('SELECT * FROM ' . $this->facts->t('change') . ' ORDER BY change_id DESC LIMIT 1')->row;

		if (!$row || (int) $row['change_id'] !== (int) $id) {
			return false;
		}

		$old = json_decode($row['old'], true);

		if (!is_array($old)) {
			return false;
		}

		$stays = 0;

		// Changes written by 0.5.1 have no note of what they left.
		if (isset($old['old'], $old['left'])) {
			$left = $old['left'];
			$old = $old['old'];

			foreach ($this->left(array_keys($old)) as $pid => $now) {
				if (!isset($left[$pid]) || $left[$pid] !== $now) {
					unset($old[$pid]);
					$stays++;
				}
			}
		}

		$rows = [];
		$pids = array_map('intval', array_keys($old));

		foreach ($old as $pid => $list) {
			foreach ($list as $r) {
				$rows[] =
					'(' .
					(int) $pid .
					", '" .
					$this->db->escape($r[0]) .
					"', " .
					Webguard_Report_Facts::number($r[1]) .
					', ' .
					(int) $r[2] .
					", '" .
					$this->db->escape($r[3]) .
					"', '" .
					$this->db->escape($r[4]) .
					"')";
			}
		}

		foreach (array_chunk($pids, 500) as $part) {
			$this->db->query(
				'DELETE FROM ' . $this->facts->t('cost') . ' WHERE product_id IN (' . implode(',', $part) . ')'
			);
		}

		if ($rows) {
			$this->write($rows);
		}

		$this->db->query('DELETE FROM ' . $this->facts->t('change') . ' WHERE change_id = ' . (int) $row['change_id']);
		$this->facts->costChanged($pids);

		return $stays;
	}

	// ---- a list from a spreadsheet ----

	private static function cells($line, $mark) {
		return $mark === '' ? preg_split('/\s+(?=\S+$)/u', trim($line), 2) : str_getcsv($line, $mark, '"', '\\');
	}

	private static function plain($value) {
		return mb_strtolower(Webguard_Report_Studio::clean($value), 'UTF-8');
	}

	// What a pasted list means, before anything is saved.
	public function read($text, $by, $codeColumn, $costColumn) {
		$text = mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
		$lines = preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $text));
		$lines = array_values(
			array_filter($lines, function ($line) {
				return trim($line) !== '';
			})
		);
		$out = [
			'lines' => count($lines),
			'heads' => [],
			'codeColumn' => 0,
			'costColumn' => 1,
			'good' => [],
			'doubt' => [],
			'bad' => [],
			'same' => 0,
			'tooMany' => count($lines) > self::LINES
		];
		$lines = array_slice($lines, 0, self::LINES);

		if (!$lines) {
			return $out;
		}

		// The mark between columns is the one most lines have.
		$mark = '';
		$most = 0;

		foreach (["\t", ';', ',', '|'] as $one) {
			$n = 0;

			foreach (array_slice($lines, 0, 50) as $line) {
				$n += strpos($line, $one) !== false ? 1 : 0;
			}

			if ($n > $most) {
				$most = $n;
				$mark = $one;
			}
		}

		$rows = [];

		foreach ($lines as $line) {
			$rows[] = array_map(function ($v) {
				return trim((string) $v);
			}, self::cells($line, $mark));
		}

		$wide = max(array_map('count', $rows));
		$out['codeColumn'] = $codeColumn !== null && $codeColumn < $wide ? $codeColumn : 0;
		$out['costColumn'] = $costColumn !== null && $costColumn < $wide ? $costColumn : min(1, $wide - 1);
		$start = 1;

		// A first line whose cost is no number holds the names of the columns.
		foreach ($rows[0] as $i => $cell) {
			if ($costColumn === null && preg_match('/cost|purchase|buying|einkauf|coste|costo/iu', $cell)) {
				$out['costColumn'] = $i;
			}
		}

		$isHead = !isset($rows[0][$out['costColumn']]) || self::number($rows[0][$out['costColumn']]) === null;

		if ($isHead) {
			foreach ($rows[0] as $i => $cell) {
				if (
					$codeColumn === null &&
					$i !== $out['costColumn'] &&
					preg_match('/^(sku|model|product.?id|id|article|code|item.?no)\b/iu', $cell)
				) {
					$out['codeColumn'] = $i;

					break;
				}
			}

			if ($wide > 2) {
				$out['heads'] = array_map(function ($v) {
					return mb_substr($v, 0, 40, 'UTF-8');
				}, $rows[0]);
			}

			// One line alone with no number in it is a wrong line, not a head.
			if (count($rows) > 1) {
				array_shift($rows);
				$start = 2;
			}
		} elseif ($wide > 2) {
			for ($i = 1; $i <= $wide; $i++) {
				$out['heads'][] = (string) $i;
			}
		}

		$asked = [];

		foreach ($rows as $row) {
			$code = isset($row[$out['codeColumn']]) ? $row[$out['codeColumn']] : '';

			// OpenCart cannot hold letters beyond these in a code.
			if ($code !== '' && mb_strlen($code, 'UTF-8') <= 64 && !preg_match('/[\x{10000}-\x{10FFFF}]/u', $code)) {
				$asked[$code] = true;
			}
		}

		$found = $this->find(array_map('strval', array_keys($asked)), $by);
		$seen = $given = [];

		// A product that stands in the list with two different costs is doubtful both times.
		foreach ($rows as $row) {
			$code = isset($row[$out['codeColumn']]) ? self::plain($row[$out['codeColumn']]) : '';
			$number = isset($row[$out['costColumn']]) ? self::number($row[$out['costColumn']]) : null;

			foreach ($number !== null && isset($found[$code]) ? $found[$code] : [] as $product) {
				$given[$product['pid']][(string) $number[0]] = true;
			}
		}

		foreach ($rows as $n => $row) {
			$code = isset($row[$out['codeColumn']]) ? $row[$out['codeColumn']] : '';
			$raw = isset($row[$out['costColumn']]) ? $row[$out['costColumn']] : '';
			$at = [
				'line' => $n + $start,
				'code' => mb_substr($code, 0, 64, 'UTF-8'),
				'raw' => mb_substr($raw, 0, 24, 'UTF-8')
			];
			$number = self::number($raw);

			if ($code === '' || $number === null) {
				$out['bad'][] = $at + ['why' => $code === '' ? 'nocode' : 'nocost'];

				continue;
			}

			$products = isset($found[self::plain($code)]) ? $found[self::plain($code)] : [];

			if (!$products) {
				$out['bad'][] = $at + ['why' => 'unknown'];

				continue;
			}

			foreach ($products as $product) {
				$row = $at + [
					'pid' => $product['pid'],
					'name' => $product['name'],
					'old' => $product['cost'],
					'cost' => $number[0],
					'price' => $product['price']
				];
				$why = '';

				if (count($products) > 1) {
					$why = 'several';
				} elseif (isset($seen[$product['pid']]) || count($given[$product['pid']]) > 1) {
					$why = 'twice';
				} elseif ($number[1]) {
					$why = 'number';
				} elseif ($number[0] == 0) {
					$why = 'zero';
				} elseif ($product['price'] > 0 && $number[0] > $product['price']) {
					$why = 'above';
				} elseif (
					$product['cost'] > 0 &&
					($number[0] > $product['cost'] * 2 || $number[0] < $product['cost'] / 2)
				) {
					$why = 'jump';
				}

				if ($why === '' && $product['cost'] !== null && abs($product['cost'] - $number[0]) < 0.00005) {
					$out['same']++;
				} elseif ($why === '') {
					$out['good'][] = $row;
				} else {
					$out['doubt'][] = $row + ['why' => $why];
				}

				$seen[$product['pid']] = true;
			}
		}

		return $out;
	}

	// code => the products it stands for.
	private function find($codes, $by) {
		$p = DB_PREFIX;
		$language = (int) $this->config->get('config_language_id');
		$hits = [];

		foreach (array_chunk($codes, 400) as $part) {
			$list = $ids = [];

			foreach ($part as $code) {
				foreach (array_unique([$code, htmlspecialchars($code, ENT_COMPAT, 'UTF-8')]) as $text) {
					$list[] = "'" . $this->db->escape($text) . "'";
				}

				if (preg_match('/^\d{1,9}$/D', $code)) {
					$ids[] = (int) $code;
				}
			}

			foreach (['sku', 'model', 'id'] as $field) {
				if (($by !== '' && $by !== $field) || ($field === 'id' && !$ids)) {
					continue;
				}

				$where =
					$field === 'id'
						? 'p.product_id IN (' . implode(',', $ids) . ')'
						: "p.{$field} IN (" . implode(',', $list) . ')';

				foreach (
					$this->db->query(
						'SELECT p.product_id, p.sku, p.model, p.price, d.name, (SELECT c.cost FROM ' .
							$this->facts->t('cost') .
							" c WHERE c.product_id = p.product_id AND c.valid_from <= '" .
							date('Y-m-d') .
							"' ORDER BY c.valid_from DESC LIMIT 1) AS cost FROM `{$p}product` p LEFT JOIN `{$p}product_description` d ON (d.product_id = p.product_id AND d.language_id = {$language}) WHERE {$where} LIMIT 5000"
					)->rows
					as $row
				) {
					$code = $field === 'id' ? (string) (int) $row['product_id'] : self::plain($row[$field]);

					if ($code !== '' && (!isset($hits[$code]) || count($hits[$code]) < 6)) {
						$hits[$code][(int) $row['product_id']] = [
							'pid' => (int) $row['product_id'],
							'name' => Webguard_Report_Studio::clean($row['name']),
							'price' => (float) $row['price'],
							'cost' => $row['cost'] === null ? null : (float) $row['cost']
						];
					}
				}
			}
		}

		return array_map('array_values', $hits);
	}
}
