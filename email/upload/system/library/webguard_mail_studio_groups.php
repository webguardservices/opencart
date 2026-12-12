<?php
/**
 * Mail Studio: who is in the list, which of them belong to a group, and who gets no email and why.
 * Orders and customers are read from the copy of Known, which is compared with the store when it is asked.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Groups {
	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// ---- rules ----

	// Rules that are read from orders. They need the right to see orders.
	public static function ofOrders($type) {
		return in_array($type, ['product', 'category', 'quiet', 'spent', 'never', 'country'], true);
	}

	public static function needsOrders($body) {
		foreach ($body['rules'] as $rule) {
			if (self::ofOrders($rule['type'])) {
				return true;
			}
		}

		return false;
	}

	public static function normal($in) {
		$in = is_array($in) ? $in : [];
		$rules = [];

		foreach (isset($in['rules']) && is_array($in['rules']) ? array_slice($in['rules'], 0, 10) : [] as $r) {
			$type = is_array($r) && isset($r['type']) && is_string($r['type']) ? $r['type'] : '';

			if (in_array($type, ['product', 'category', 'country', 'language'], true)) {
				$ids = [];

				foreach (isset($r['ids']) && is_array($r['ids']) ? array_slice($r['ids'], 0, 50) : [] as $id) {
					if (is_scalar($id) && (int) $id > 0) {
						$ids[(int) $id] = (int) $id;
					}
				}

				$rules[] = ['type' => $type, 'ids' => array_values($ids)];
			} elseif ($type === 'quiet' || $type === 'new') {
				$rules[] = [
					'type' => $type,
					'days' => isset($r['days']) && is_numeric($r['days']) ? max(1, min(3650, (int) $r['days'])) : 90
				];
			} elseif ($type === 'spent') {
				$rules[] = [
					'type' => $type,
					'sum' => isset($r['sum']) ? max(0, min(100000000, Webguard_Mail_Studio::money($r['sum']))) : 0
				];
			} elseif ($type === 'never' || $type === 'out') {
				$rules[] = ['type' => $type];
			}
		}

		return ['match' => isset($in['match']) && $in['match'] === 'or' ? 'or' : 'and', 'rules' => $rules];
	}

	// The joins and the condition of a group, over the list as s.
	private function condition($body, &$joins) {
		$good = $this->core->stateIds('bought');
		$out = [];

		foreach ($body['rules'] as $i => $rule) {
			$in = isset($rule['ids']) ? ($rule['ids'] ? implode(',', $rule['ids']) : '0') : '';

			if ($rule['type'] === 'product' || $rule['type'] === 'category') {
				$joins .=
					' LEFT JOIN (SELECT DISTINCT o.mark FROM ' .
					$this->core->own('order_product') .
					' op JOIN ' .
					$this->core->table('order') .
					' o ON (o.order_id = op.order_id)' .
					($rule['type'] === 'category'
						? ' JOIN (SELECT DISTINCT pc.product_id FROM ' .
							$this->core->own('product_to_category') .
							' pc JOIN ' .
							$this->core->own('category_path') .
							' cp ON (cp.category_id = pc.category_id) WHERE cp.path_id IN (' .
							$in .
							')) x ON (x.product_id = op.product_id)'
						: '') .
					' WHERE o.state IN (' .
					$good .
					')' .
					($rule['type'] === 'product' ? ' AND op.product_id IN (' . $in . ')' : '') .
					') g' .
					$i .
					' ON (g' .
					$i .
					'.mark = s.hash)';
				$out[] = 'g' . $i . '.mark IS NOT NULL';
			} elseif ($rule['type'] === 'country') {
				$joins .=
					' LEFT JOIN (SELECT o.mark FROM ' .
					$this->core->table('order') .
					' o WHERE o.state IN (' .
					$good .
					') AND o.country IN (' .
					$in .
					') UNION SELECT kc.mark FROM ' .
					$this->core->table('customer') .
					' kc JOIN ' .
					$this->core->own('customer') .
					' c ON (c.customer_id = kc.customer_id) JOIN ' .
					$this->core->own('address') .
					' a ON (a.address_id = c.address_id) WHERE a.country_id IN (' .
					$in .
					')) g' .
					$i .
					' ON (g' .
					$i .
					'.mark = s.hash)';
				$out[] = 'g' . $i . '.mark IS NOT NULL';
			} elseif ($rule['type'] === 'quiet') {
				$out[] = 'b.bought_at <= DATE_SUB(NOW(), INTERVAL ' . (int) $rule['days'] . ' DAY)';
			} elseif ($rule['type'] === 'spent') {
				$out[] = '(b.bought > 0 AND b.spent > ' . number_format($rule['sum'], 4, '.', '') . ')';
			} elseif ($rule['type'] === 'never') {
				$out[] = 'COALESCE(b.bought, 0) = 0';
			} elseif ($rule['type'] === 'language') {
				$out[] =
					'IF(s.language_id > 0, s.language_id, ' . (int) $this->core->language(0) . ') IN (' . $in . ')';
			} elseif ($rule['type'] === 'new') {
				$out[] = "s.added >= '" . date('Y-m-d H:i:s', time() - $rule['days'] * 86400) . "'";
			} elseif ($rule['type'] === 'out') {
				$out[] = "s.status = 'out'";
			}
		}

		return $out ? '(' . implode($body['match'] === 'or' ? ' OR ' : ' AND ', $out) . ')' : '1';
	}

	private function person() {
		return ' LEFT JOIN ' . $this->core->table('buyer') . ' b ON (b.mark = s.hash)';
	}

	// Why a person in the list gets no email, '' when they get it. The first reason that fits counts.
	private function why() {
		$wrong = "s.email NOT LIKE '%_@_%._%'";

		if ($this->core->wrong('a@b.invalid')) {
			$wrong .=
				" OR s.email REGEXP '[.@](invalid|test|example|localhost)$' OR s.email REGEXP '[.@]example[.](com|net|org)$'";
		}

		return "CASE WHEN s.status = 'none' THEN 'none' WHEN s.status = 'pending' THEN 'pending' WHEN s.status = 'out' THEN 'out' WHEN s.bad = 1 THEN 'bad' WHEN " .
			$wrong .
			" THEN 'wrong' WHEN s.source = 'customers' AND COALESCE(b.acct, 0) = 0 THEN 'gone' WHEN b.acct > 0 AND b.acct_on = 0 THEN 'gone' WHEN s.source = 'customers' AND b.news = 0 THEN 'unticked' WHEN s.source = 'customers' AND b.last_state IN (" .
			$this->core->stateIds('stop') .
			") THEN 'order' ELSE '' END";
	}

	// ---- answers ----

	public function group($id) {
		$row = (int) $id
			? $this->db->query('SELECT * FROM ' . $this->core->table('group') . ' WHERE group_id = ' . (int) $id)->row
			: [];

		return $row
			? [
				'id' => (int) $row['group_id'],
				'name' => Webguard_Mail_Studio::unpack($row['name']),
				'body' => self::normal(json_decode($row['body'], true))
			]
			: null;
	}

	public function all() {
		$out = [];

		foreach (
			$this->db->query('SELECT * FROM ' . $this->core->table('group') . ' ORDER BY name LIMIT 200')->rows
			as $row
		) {
			$out[] = [
				'id' => (int) $row['group_id'],
				'name' => Webguard_Mail_Studio::unpack($row['name']),
				'body' => self::normal(json_decode($row['body'], true))
			];
		}

		return $out;
	}

	private function from($body, &$why) {
		$joins = $this->person();
		$why = $this->why();
		$condition = $this->condition($body, $joins);

		return ' FROM ' . $this->core->table('subscriber') . ' s' . $joins . ' WHERE ' . $condition;
	}

	// How many people a one-time email goes to, and how many are left out for which reason.
	public function audience($body) {
		$why = '';
		$from = $this->from($body, $why);
		$out = ['go' => 0, 'left' => [], 'in' => 0, 'languages' => []];

		foreach (
			$this->db->query(
				'SELECT w.why, w.language_id, w.store_id, COUNT(*) AS n FROM (SELECT ' .
					$why .
					' AS why, s.language_id, s.store_id' .
					$from .
					') w GROUP BY w.why, w.language_id, w.store_id'
			)->rows
			as $row
		) {
			$n = (int) $row['n'];
			$out['in'] += $n;

			if ($row['why'] === '') {
				$language = $this->core->language($row['language_id'], $row['store_id']);
				$out['go'] += $n;
				$out['languages'][$language] =
					(isset($out['languages'][$language]) ? $out['languages'][$language] : 0) + $n;
			} else {
				$out['left'][$row['why']] = (isset($out['left'][$row['why']]) ? $out['left'][$row['why']] : 0) + $n;
			}
		}

		// A person nobody wrote to because they are not in the list is not left out.
		$out['in'] -= isset($out['left']['none']) ? $out['left']['none'] : 0;
		unset($out['left']['none']);
		$list = (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM ' . $this->core->table('subscriber') . " WHERE status <> 'none'"
		)->row['n'];

		if ($body['rules'] && $list > $out['in']) {
			$out['left']['group'] = $list - $out['in'];
		}

		$out['list'] = $list;

		return $out;
	}

	public function ids($body) {
		$why = '';
		$from = $this->from($body, $why);
		$out = [];

		foreach (
			$this->db->query(
				'SELECT w.id FROM (SELECT s.subscriber_id AS id, ' .
					$why .
					' AS why' .
					$from .
					") w WHERE w.why = '' ORDER BY w.id"
			)->rows
			as $row
		) {
			$out[] = (int) $row['id'];
		}

		return $out;
	}

	// The people behind a number. $only: '' for all, 'go' for who gets it, or one of the reasons.
	public function people($body, $only, $page, $size, $known = null) {
		$why = '';
		$from = $this->from($body, $why);

		if ($only === 'group') {
			// Who does not fit the group is everybody else in the list.
			$joins = $this->person();
			$condition = $this->condition($body, $joins);
			$sql =
				"SELECT s.subscriber_id AS id, s.email, s.name, s.status, 'group' AS why FROM " .
				$this->core->table('subscriber') .
				' s' .
				$joins .
				" WHERE s.status <> 'none' AND COALESCE(" .
				$condition .
				', 0) = 0';
		} else {
			$sql =
				'SELECT w.* FROM (SELECT s.subscriber_id AS id, s.email, s.name, s.status, ' .
				$why .
				' AS why' .
				$from .
				') w WHERE ' .
				($only === ''
					? "w.why <> 'none'"
					: "w.why = '" . ($only === 'go' ? '' : $this->db->escape($only)) . "'");
		}

		$count =
			$known !== null
				? (int) $known
				: (int) $this->db->query('SELECT COUNT(*) AS n FROM (' . $sql . ') c')->row['n'];
		$rows = $this->db->query($sql . ' ORDER BY 1 LIMIT ' . max(0, (int) $page) * $size . ', ' . (int) $size)->rows;

		foreach ($rows as &$row) {
			$row['id'] = (int) $row['id'];
			$row['name'] = Webguard_Mail_Studio::unpack($row['name']);
		}

		unset($row);

		return ['rows' => $rows, 'count' => $count];
	}
}
