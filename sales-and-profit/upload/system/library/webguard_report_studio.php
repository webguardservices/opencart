<?php
/**
 * Report Studio: reads the store's orders, products and customers and makes reports of them.
 * Used by the admin page and by the scheduled sending. Writes only to its own tables.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Report_Studio {
	const MAX_ROWS = 50000;

	private $registry;
	private $facts;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->facts = new Webguard_Report_Facts($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public function table() {
		return $this->facts->t('');
	}

	public function facts() {
		return $this->facts;
	}

	// ---- what a report can be made of ----

	public static function groups() {
		return [
			'orders' => [
				'product',
				'category',
				'brand',
				'month',
				'week',
				'day',
				'customer',
				'order',
				'coupon',
				'country',
				'payment',
				'status',
				'store'
			],
			'products' => ['product'],
			'customers' => ['customer']
		];
	}

	public static function byLine($by) {
		return in_array($by, ['product', 'category', 'brand'], true);
	}

	// Groupings that can stand next to the same one of other days.
	public static function comparable($source, $by) {
		return $source === 'orders' &&
			in_array($by, ['product', 'category', 'brand', 'customer', 'coupon', 'country', 'payment', 'store'], true);
	}

	public static function compared() {
		return ['was', 'change', 'changed'];
	}

	// column => type. Totals are added up only where adding makes sense.
	public static function columns($source, $by) {
		if ($source === 'products') {
			return [
				'model' => 'text',
				'enabled' => 'text',
				'price' => 'money',
				'unitcost' => 'money',
				'stock' => 'number',
				'value' => 'money',
				'items' => 'number',
				'net' => 'money',
				'profit' => 'money',
				'margin' => 'percent',
				'known' => 'percent',
				'last' => 'date'
			];
		}

		if ($source === 'customers') {
			return [
				'email' => 'text',
				'registered' => 'date',
				'orders' => 'number',
				'net' => 'money',
				'profit' => 'money',
				'margin' => 'percent',
				'known' => 'percent',
				'total' => 'money',
				'average' => 'money',
				'last' => 'date'
			];
		}

		$then = self::comparable($source, $by) ? ['was' => 'money', 'change' => 'money', 'changed' => 'percent'] : [];
		$profit = ['cost' => 'money', 'profit' => 'money', 'margin' => 'percent', 'known' => 'percent'];

		if ($by === 'product') {
			return ['net' => 'money', 'items' => 'number', 'orders' => 'number', 'model' => 'text', 'last' => 'date'] +
				$profit + ['discount' => 'money', 'refunds' => 'money', 'buyers' => 'number', 'first' => 'date'] +
				$then;
		}

		if (self::byLine($by)) {
			return [
				'net' => 'money',
				'items' => 'number',
				'orders' => 'number',
				'buyers' => 'number',
				'last' => 'date'
			] +
				$profit + ['discount' => 'money', 'refunds' => 'money', 'first' => 'date'] +
				$then;
		}

		$sums = [
			'discount' => 'money',
			'refunds' => 'money',
			'tax' => 'money',
			'shipping' => 'money',
			'fees' => 'money',
			'total' => 'money'
		];

		if ($by === 'order') {
			return ['date' => 'date', 'name' => 'text', 'state' => 'text', 'items' => 'number', 'net' => 'money'] +
				$profit +
				$sums + [
					'other' => 'money',
					'sold' => 'money',
					'paid' => 'money',
					'rest' => 'money',
					'email' => 'text',
					'coupon' => 'text',
					'payment' => 'text'
				];
		}

		$out = ['net' => 'money', 'orders' => 'number', 'items' => 'number', 'average' => 'money'] + $profit + $sums;

		if ($by === 'customer') {
			return $out + ['email' => 'text', 'first' => 'date', 'last' => 'date'] + $then;
		}

		if ($by === 'coupon') {
			$out =
				[
					'net' => 'money',
					'orders' => 'number',
					'couponsum' => 'money',
					'newbuyers' => 'number',
					'average' => 'money'
				] + $out;
		}

		return $out + ['buyers' => 'number', 'first' => 'date', 'last' => 'date'] + $then;
	}

	// These need the right to see products, because a cost is in them.
	public static function secret() {
		return ['unitcost', 'cost', 'profit', 'margin', 'known'];
	}

	private static function addsUp($source, $by) {
		// A product can be in several categories.
		if ($by === 'category') {
			return [];
		}

		$list = [
			'items',
			'net',
			'total',
			'value',
			'discount',
			'couponsum',
			'refunds',
			'tax',
			'shipping',
			'fees',
			'cost',
			'profit',
			'was',
			'change',
			'other',
			'sold',
			'paid',
			'rest'
		];

		// One order can hold several products, so orders are not added up over products.
		if (!($source === 'orders' && self::byLine($by))) {
			$list[] = 'orders';
		}

		return $list;
	}

	public static function periods() {
		return ['7d', '30d', '90d', 'this_month', 'last_month', 'this_year', 'last_year', 'all', 'custom'];
	}

	// Text without letters OpenCart's connection to the database cannot carry.
	private static function plain($text) {
		return (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string) $text);
	}

	// Turns whatever came in into a definition that is safe to run.
	public static function normal($in) {
		$in = is_array($in) ? $in : [];
		$get = function ($key, $default) use ($in) {
			return isset($in[$key]) && is_scalar($in[$key]) ? self::plain($in[$key]) : $default;
		};

		$groups = self::groups();
		$source = $get('source', 'orders');
		$source = isset($groups[$source]) ? $source : 'orders';
		$by = $get('by', $groups[$source][0]);
		$by = in_array($by, $groups[$source], true) ? $by : $groups[$source][0];
		$known = self::columns($source, $by);
		$period = $get('period', '30d');
		$period = in_array($period, self::periods(), true) ? $period : '30d';
		$from = self::day($get('from', ''));
		$to = self::day($get('to', ''));

		if ($period !== 'custom') {
			$from = $to = '';
		} elseif ($from !== '' && $to !== '' && strcmp($from, $to) > 0) {
			[$from, $to] = [$to, $from];
		}

		// Days to compare with need a first and a last day.
		$may =
			self::comparable($source, $by) &&
			$period !== 'all' &&
			($period !== 'custom' || ($from !== '' && $to !== ''));
		$compare = in_array($get('compare', ''), ['before', 'year'], true) ? $get('compare', '') : '';

		if (!$may) {
			$compare = '';
			$known = array_diff_key($known, array_flip(self::compared()));
		}

		// Reports saved before 0.5 call net sales goods.
		$now = function ($id) {
			return $id === 'goods' ? 'net' : $id;
		};
		$columns = [];

		foreach (isset($in['columns']) && is_array($in['columns']) ? $in['columns'] : [] as $id) {
			$id = is_string($id) ? $now($id) : '';

			if (isset($known[$id]) && !in_array($id, $columns, true)) {
				$columns[] = $id;
			}
		}

		if (!$columns) {
			$columns = array_slice(array_keys($known), 0, 5);
		}

		// A profit never stands without how much of it is known.
		if (
			isset($known['known']) &&
			array_intersect($columns, ['cost', 'profit', 'margin']) &&
			!in_array('known', $columns, true)
		) {
			$columns[] = 'known';
		}

		$statuses = [];

		foreach (
			isset($in['statuses']) && is_array($in['statuses']) ? array_slice($in['statuses'], 0, 50) : []
			as $id
		) {
			if (is_scalar($id) && (int) $id > 0) {
				$statuses[] = (int) $id;
			}
		}

		$conditions = [];

		foreach (
			isset($in['conditions']) && is_array($in['conditions']) ? array_slice($in['conditions'], 0, 5) : []
			as $c
		) {
			if (is_array($c) && isset($c['column'], $c['op'], $c['value']) && is_string($c['column'])) {
				$c['column'] = $now($c['column']);

				if (
					isset($known[$c['column']]) &&
					in_array($known[$c['column']], ['number', 'money', 'percent'], true) &&
					in_array($c['op'], ['gte', 'lte', 'ne'], true) &&
					is_numeric($c['value']) &&
					abs((float) $c['value']) < 1e12
				) {
					$conditions[] = ['column' => $c['column'], 'op' => $c['op'], 'value' => (float) $c['value']];
				}
			}
		}

		// Only the orders of one product, customer, coupon and so on.
		$pick = [];

		if (
			isset($in['pick']) &&
			is_array($in['pick']) &&
			$source === 'orders' &&
			isset($in['pick']['by'], $in['pick']['id']) &&
			is_string($in['pick']['by']) &&
			is_scalar($in['pick']['id']) &&
			(in_array($in['pick']['by'], $groups['orders'], true) || $in['pick']['by'] === 'time') &&
			$in['pick']['by'] !== 'order'
		) {
			$pick = [
				'by' => $in['pick']['by'],
				'id' => mb_substr(self::plain($in['pick']['id']), 0, 128, 'UTF-8'),
				'name' =>
					isset($in['pick']['name']) && is_scalar($in['pick']['name'])
						? mb_substr(self::plain($in['pick']['name']), 0, 128, 'UTF-8')
						: ''
			];
		}

		$sort = $now($get('sort', ''));
		$sort = $sort === 'label' || isset($known[$sort]) ? $sort : $columns[0];

		// The columns of a comparison and the days it needs come together.
		$used = array_merge($columns, [$sort], array_column($conditions, 'column'));

		if ($may && $compare === '' && array_intersect($used, self::compared())) {
			$compare = 'before';
		} elseif ($compare !== '' && !array_intersect($used, self::compared())) {
			array_push($columns, 'was', 'change');
		}

		return [
			'source' => $source,
			'by' => $by,
			'columns' => $columns,
			'period' => $period,
			'from' => $from,
			'to' => $to,
			'statuses' => array_values(array_unique($statuses)),
			'conditions' => $conditions,
			'find' => mb_substr(trim($get('find', '')), 0, 100, 'UTF-8'),
			'sort' => $sort,
			'down' => !empty($in['down']),
			'pick' => $pick,
			'compare' => $compare
		];
	}

	// Which of a report's parts need the right to see products.
	public static function needsCost($d) {
		$used = array_merge($d['columns'], [$d['sort']]);

		foreach ($d['conditions'] as $c) {
			$used[] = $c['column'];
		}

		return (bool) array_intersect($used, self::secret());
	}

	public static function day($text) {
		return is_string($text) &&
			preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $text, $m) &&
			checkdate((int) $m[2], (int) $m[3], (int) $m[1]) &&
			strcmp($text, '1970-01-01') >= 0
			? $text
			: '';
	}

	// First and last day of a period, '' for no limit.
	public static function span($definition, $today) {
		$t = strtotime($today);

		switch ($definition['period']) {
			case '7d':
				return [date('Y-m-d', strtotime('-6 days', $t)), $today];
			case '30d':
				return [date('Y-m-d', strtotime('-29 days', $t)), $today];
			case '90d':
				return [date('Y-m-d', strtotime('-89 days', $t)), $today];
			case 'this_month':
				return [date('Y-m-01', $t), $today];
			case 'last_month':
				return [
					date('Y-m-01', strtotime('first day of last month', $t)),
					date('Y-m-t', strtotime('first day of last month', $t))
				];
			case 'this_year':
				return [date('Y-01-01', $t), $today];
			case 'last_year':
				return [date('Y', $t) - 1 . '-01-01', date('Y', $t) - 1 . '-12-31'];
			case 'custom':
				return [$definition['from'], $definition['to']];
		}

		return ['', ''];
	}

	// February 29 becomes February 28.
	public static function yearBefore($day) {
		return substr($day, 5) === '02-29'
			? (int) substr($day, 0, 4) - 1 . '-02-28'
			: date('Y-m-d', strtotime($day . ' -1 year'));
	}

	// The days a stretch is compared with.
	public static function before($from, $to, $period, $how) {
		$end = date('Y-m-t', strtotime($from));
		$whole = substr($from, 8) === '01';

		if ($how === 'year') {
			$cto = self::yearBefore($to);

			return [
				self::yearBefore($from),
				$whole && $to === date('Y-m-t', strtotime($to)) ? date('Y-m-t', strtotime($cto)) : $cto
			];
		}

		// A month is compared with the month before, a part of it with the same part. A year likewise.
		if (
			$period !== '' &&
			$whole &&
			substr($to, 0, 7) === substr($from, 0, 7) &&
			($to === $end || $period === 'this_month')
		) {
			$first = date('Y-m-01', strtotime($from . ' -1 day'));
			$last = date('Y-m-t', strtotime($first));

			return [$first, $to === $end ? $last : min($last, substr($first, 0, 8) . substr($to, 8))];
		}

		if (
			$period !== '' &&
			substr($from, 5) === '01-01' &&
			substr($to, 0, 4) === substr($from, 0, 4) &&
			(substr($to, 5) === '12-31' || $period === 'this_year')
		) {
			return [self::yearBefore($from), self::yearBefore($to)];
		}

		$n = (int) round((strtotime($to . ' 12:00:00') - strtotime($from . ' 12:00:00')) / 86400) + 1;

		return [date('Y-m-d', strtotime($from . ' -' . $n . ' days')), date('Y-m-d', strtotime($from . ' -1 day'))];
	}

	// Orders carry the time of the database. Where PHP has another time zone, as in OpenCart before 3.0.4, it takes that of the database.
	public static function clock($db) {
		$row = $db->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS s')->row;
		$minutes = (int) round($row['s'] / 900) * 15;

		if (abs($minutes * 60 - (int) date('Z')) < 600) {
			return;
		}

		$was = date_default_timezone_get();
		$name =
			$minutes === 0
				? 'UTC'
				: ($minutes % 60 === 0
					? 'Etc/GMT' . ($minutes > 0 ? '-' : '+') . abs($minutes / 60)
					: timezone_name_from_abbr('', $minutes * 60, 0));

		if (
			!$name ||
			!in_array($name, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true) ||
			!date_default_timezone_set($name) ||
			abs($minutes * 60 - (int) date('Z')) >= 600
		) {
			date_default_timezone_set($was);
		}
	}

	public static function zone() {
		$name = date_default_timezone_get();

		return strpos($name, 'Etc/') === 0 ? 'UTC' . date('P') : $name;
	}

	// ---- reading ----

	private function between($a, $from, $to) {
		return ($from !== '' ? " AND {$a}.day >= '" . $this->db->escape($from) . "'" : '') .
			($to !== '' ? " AND {$a}.day <= '" . $this->db->escape($to) . "'" : '');
	}

	// Orders that count, and orders that were paid back. With chosen statuses only those are read.
	private function statusWhere($d, $a) {
		if ($d['statuses']) {
			return "{$a}.status IN (" . implode(',', array_map('intval', $d['statuses'])) . ')';
		}

		return $d['by'] === 'order' || $d['by'] === 'status'
			? '1'
			: "{$a}.status IN (" . $this->facts->statuses(['sale', 'part', 'refund']) . ')';
	}

	private function counted($d, $a) {
		return $d['statuses']
			? "({$a}.status NOT IN (" . $this->facts->statuses('refund') . '))'
			: "({$a}.status IN (" . $this->facts->statuses(['sale', 'part']) . '))';
	}

	private function paidBack($a) {
		return "({$a}.status IN (" . $this->facts->statuses('refund') . '))';
	}

	private function quoted($text) {
		return "'" . $this->db->escape($text) . "'";
	}

	// One product, customer, coupon and so on, as a condition.
	private function picked($pick, $a, $isLine) {
		if (!$pick) {
			return '';
		}

		$p = DB_PREFIX;
		$id = $pick['id'];
		$order = [
			'customer' => 'buyer',
			'coupon' => 'coupon',
			'country' => 'country',
			'payment' => 'pay',
			'status' => 'status',
			'store' => 'store_id'
		];

		// A day of the week and four hours of it, as in the picture of when people buy.
		if ($pick['by'] === 'time') {
			$part = preg_match('/^([0-6])-([0-5])$/D', $id, $m)
				? "WEEKDAY(at) = {$m[1]} AND HOUR(at) >= " . $m[2] * 4 . ' AND HOUR(at) < ' . ($m[2] + 1) * 4
				: '0';

			return " AND {$a}.order_id IN (SELECT order_id FROM " . $this->facts->t('order') . " WHERE {$part})";
		}

		if (isset($order[$pick['by']])) {
			$where =
				$order[$pick['by']] .
				' = ' .
				($pick['by'] === 'status' || $pick['by'] === 'store' ? (int) $id : $this->quoted($id));

			return $isLine && !in_array($pick['by'], ['customer', 'status'], true)
				? " AND {$a}.order_id IN (SELECT order_id FROM " . $this->facts->t('order') . " WHERE {$where})"
				: " AND {$a}.{$where}";
		}

		if ($pick['by'] === 'month') {
			return preg_match('/^\d{4}-\d{2}$/D', $id)
				? $this->between($a, $id . '-01', date('Y-m-t', strtotime($id . '-01')))
				: ' AND 0';
		}

		if ($pick['by'] === 'day' || $pick['by'] === 'week') {
			$day = self::day($id);

			return $day === ''
				? ' AND 0'
				: $this->between($a, $day, $pick['by'] === 'day' ? $day : date('Y-m-d', strtotime($day . ' +6 days')));
		}

		$in = [
			'product' => (int) $id,
			'category' => (int) $id
				? "SELECT product_id FROM `{$p}product_to_category` WHERE category_id = " . (int) $id
				: 'SELECT n.product_id FROM ' .
					$this->facts->t('name') .
					" n LEFT JOIN `{$p}product_to_category` c ON (c.product_id = n.product_id) WHERE c.product_id IS NULL",
			'brand' => (int) $id
				? "SELECT product_id FROM `{$p}product` WHERE manufacturer_id = " . (int) $id
				: 'SELECT n.product_id FROM ' .
					$this->facts->t('name') .
					" n LEFT JOIN `{$p}product` c ON (c.product_id = n.product_id) WHERE COALESCE(c.manufacturer_id, 0) = 0"
		];
		$own = 'product_id IN (' . $in[$pick['by']] . ')';

		return $isLine
			? " AND {$a}.{$own}"
			: " AND {$a}.order_id IN (SELECT order_id FROM " . $this->facts->t('line') . " WHERE {$own})";
	}

	private function name($column) {
		return "CONVERT({$column} USING utf8mb4) COLLATE utf8mb4_general_ci";
	}

	// The share of net sales whose cost is known. 100 only when nothing is missing.
	private static function knownSql($net, $knet, $missing) {
		return "IF({$missing} = 0, 100, IF({$net} > 0, LEAST(99.9, GREATEST(0, {$knet} / {$net} * 100)), 0))";
	}

	// Sums over order lines, for products, categories and brands.
	// Counting different orders and customers is slow, so it is done only when somebody wants to see it.
	private function lineSums($c, $want = null, $in = '1') {
		$r = '(' . $this->paidBack('l') . " AND {$in})";
		$known = self::knownSql(
			"SUM(IF($c, l.net, 0))",
			"SUM(IF($c AND l.cost IS NOT NULL, l.net, 0))",
			"SUM($c AND l.cost IS NULL)"
		);
		$profit = "SUM(IF($c AND l.cost IS NOT NULL, l.net - l.cost + l.extra, 0))";
		$knet = "SUM(IF($c AND l.cost IS NOT NULL, l.net, 0))";
		// Lines of zero pieces say nothing about a cost.
		$nothing = "SUM($c AND l.cost IS NULL) > 0 AND SUM($c AND l.cost IS NOT NULL AND (l.qty <> 0 OR l.net <> 0 OR l.extra <> 0)) = 0";

		return "COALESCE(SUM($c), 0) AS cnt, " .
			($want === null || in_array('orders', $want, true) ? "COUNT(DISTINCT IF($c, l.order_id, NULL))" : '0') .
			' AS orders, ' .
			($want === null || in_array('buyers', $want, true) ? "COUNT(DISTINCT IF($c, l.buyer, NULL))" : '0') .
			" AS buyers, COALESCE(SUM(IF($c, l.qty, 0)), 0) AS items, COALESCE(SUM(IF($c, l.net, 0)), 0) AS net, COALESCE(SUM(IF($c, l.discount, 0)), 0) AS discount, COALESCE(SUM(IF($c, l.refund, IF($r, l.net + l.refund, 0))), 0) AS refunds, IF(SUM($c AND l.cost IS NULL) > 0 AND SUM($c AND l.cost IS NOT NULL AND l.qty <> 0) = 0, NULL, COALESCE(SUM(IF($c, l.cost, 0)), 0)) AS cost, IF({$nothing}, NULL, ROUND({$profit}, 4)) AS profit, {$knet} AS knet, IF({$knet} > 0, {$profit} / {$knet} * 100, NULL) AS margin, {$known} AS known, MIN(IF($c, l.day, NULL)) AS first, MAX(IF($c, l.day, NULL)) AS last";
	}

	private function orderSums($c, $want = null, $in = '1') {
		$r = '(' . $this->paidBack('o') . " AND {$in})";
		$net = "SUM(IF($c, o.net, 0))";
		$knet = "SUM(IF($c, o.knet, 0))";
		$profit = "SUM(IF($c, o.knet - o.kcost + o.kextra, 0))";
		$known = self::knownSql($net, $knet, "SUM(IF($c, o.missing, 0))");

		return "SUM($c) AS orders, SUM(IF($c, o.items, 0)) AS items, {$net} AS net, SUM(IF($c, o.discount + o.shipdisc, 0)) AS discount, SUM(IF($c, o.couponsum, 0)) AS couponsum, SUM(IF($c, o.refund, IF($r, o.goods - o.discount, 0))) AS refunds, SUM(IF($c, o.tax, 0)) AS tax, SUM(IF($c, o.shipping, 0)) AS shipping, SUM(IF($c, COALESCE(o.fee, 0), 0)) AS fees, SUM(IF($in, o.total, 0)) AS total, IF(SUM(IF($c, o.kcost, 0)) = 0 AND SUM(IF($c, o.knet, 0)) = 0 AND SUM(IF($c, o.missing, 0)) > 0, NULL, SUM(IF($c, o.kcost, 0))) AS cost, IF(SUM(IF($c, o.kshare, 0)) = 0 AND SUM(IF($c, o.missing, 0)) > 0, NULL, ROUND({$profit}, 4)) AS profit, {$knet} AS knet, IF({$knet} > 0, {$profit} / {$knet} * 100, NULL) AS margin, {$known} AS known, IF(SUM($c) > 0, {$net} / SUM($c), NULL) AS average, " .
			($want === null || in_array('buyers', $want, true) ? "COUNT(DISTINCT IF($c, o.buyer, NULL))" : '0') .
			" AS buyers, MIN(IF($c, o.day, NULL)) AS first, MAX(IF($c, o.day, NULL)) AS last";
	}

	// For a comparison: where both stretches lie, the condition for the chosen one, and the columns with the other.
	private function twoSpans($d, $a, $c, $from, $to) {
		if ($d['compare'] === '') {
			return [$this->between($a, $from, $to), $c, '1', ', 0 AS was, 0 AS `change`, NULL AS changed', ''];
		}

		[$cfrom, $cto] = self::before($from, $to, $d['period'], $d['compare']);
		$in = "({$a}.day >= '" . $this->db->escape($from) . "' AND {$a}.day <= '" . $this->db->escape($to) . "')";
		$old = "({$a}.day >= '" . $this->db->escape($cfrom) . "' AND {$a}.day <= '" . $this->db->escape($cto) . "')";
		$now = "COALESCE(SUM(IF({$c} AND {$in}, {$a}.net, 0)), 0)";
		$was = "COALESCE(SUM(IF({$c} AND {$old}, {$a}.net, 0)), 0)";

		return [
			" AND ({$in} OR {$old})",
			"({$c} AND {$in})",
			$in,
			", {$was} AS was, {$now} - {$was} AS `change`, IF({$was} > 0, ({$now} - {$was}) / {$was} * 100, NULL) AS changed",
			' OR was <> 0'
		];
	}

	// One query whose result has the columns "label", "gid" and every column of columns().
	private function inner($d) {
		$p = DB_PREFIX;
		[$from, $to] = self::span($d, date('Y-m-d'));
		$language = (int) $this->config->get('config_language_id');
		$O = $this->facts->t('order');
		$L = $this->facts->t('line');
		$label = $this->name('pd.name');
		$want = array_merge($d['columns'], [$d['sort']]);

		foreach ($d['conditions'] as $condition) {
			$want[] = $condition['column'];
		}

		if (in_array('average', $want, true)) {
			$want[] = 'orders';
		}

		if ($d['source'] === 'products') {
			$c = $this->counted($d, 'l');
			$where = $this->statusWhere($d, 'l') . $this->between('l', $from, $to);

			return "SELECT p.product_id AS gid, p.product_id AS pid, {$label} AS label, {$this->name(
				'p.model'
			)} AS model, IF(p.status, '1', '0') AS enabled, p.price AS price, k.cost AS unitcost, p.quantity AS stock, (p.price * GREATEST(p.quantity, 0)) AS value, COALESCE(s.items, 0) AS items, COALESCE(s.net, 0) AS net, s.profit AS profit, s.knet AS knet, s.margin AS margin, s.known AS known, s.last AS last" .
				" FROM `{$p}product` p JOIN `{$p}product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = {$language})" .
				' LEFT JOIN (SELECT x.product_id, x.cost FROM ' .
				$this->facts->t('cost') .
				' x JOIN (SELECT product_id, MAX(valid_from) AS v FROM ' .
				$this->facts->t('cost') .
				" WHERE valid_from <= '" .
				date('Y-m-d') .
				"' GROUP BY product_id) y ON (y.product_id = x.product_id AND y.v = x.valid_from)) k ON (k.product_id = p.product_id)" .
				' LEFT JOIN (SELECT l.product_id, ' .
				$this->lineSums($c, $want) .
				" FROM {$L} l WHERE {$where} GROUP BY l.product_id) s ON (s.product_id = p.product_id)";
		}

		if ($d['source'] === 'customers') {
			$c = $this->counted($d, 'o');
			$where = $this->statusWhere($d, 'o') . $this->between('o', $from, $to);

			$gid = "IF(TRIM(c.email) = '', CONCAT('#c', c.customer_id), LEFT(LOWER(TRIM({$this->name(
				'c.email'
			)})), 96))";

			// Orders placed without signing in belong to the account with the same email.
			return 'SELECT c.gid, c.label, c.email, c.registered, COALESCE(s.orders, 0) AS orders, COALESCE(s.net, 0) AS net, s.profit AS profit, s.knet AS knet, s.margin AS margin, s.known AS known, COALESCE(s.total, 0) AS total, s.average AS average, s.last AS last' .
				" FROM (SELECT {$gid} AS gid, MAX({$this->name(
					"TRIM(CONCAT(c.firstname, ' ', c.lastname))"
				)}) AS label, MAX({$this->name(
					'c.email'
				)}) AS email, MIN(c.date_added) AS registered FROM `{$p}customer` c GROUP BY {$gid}) c LEFT JOIN (SELECT o.buyer, " .
				$this->orderSums($c, $want) .
				" FROM {$O} o WHERE {$where} GROUP BY o.buyer) s ON (s.buyer = c.gid)";
		}

		if (self::byLine($d['by'])) {
			$c = $this->counted($d, 'l');
			[$between, $c, $inside, $then, $also] = $this->twoSpans($d, 'l', $c, $from, $to);
			$where = $this->statusWhere($d, 'l') . $between . $this->picked($d['pick'], 'l', true);
			$sums = $this->lineSums($c, $want, $inside) . $then;

			// Orders without goods and goods that belong to no product stand in one line, where they change a sum.
			$shown = function ($id) use ($also) {
				return '(s.cnt > 0 OR s.refunds <> 0' .
					str_replace('was', 's.was', $also) .
					") AND ({$id} > 0 OR s.net <> 0 OR s.refunds <> 0 OR s.profit IS NULL OR s.profit <> 0)";
			};

			if ($d['by'] === 'product') {
				return "SELECT s.*, s.product_id AS gid, s.product_id AS pid, IF(s.product_id = 0, '', COALESCE({$label}, n.name)) AS label, COALESCE({$this->name(
					'p.model'
				)}, n.model) AS model FROM (SELECT l.product_id, {$sums} FROM {$L} l WHERE {$where} GROUP BY l.product_id) s LEFT JOIN " .
					$this->facts->t('name') .
					" n ON (n.product_id = s.product_id) LEFT JOIN `{$p}product` p ON (p.product_id = s.product_id) LEFT JOIN `{$p}product_description` pd ON (pd.product_id = s.product_id AND pd.language_id = {$language}) WHERE " .
					$shown('s.product_id');
			}

			if ($d['by'] === 'category') {
				return "SELECT s.*, {$this->name(
					'cd.name'
				)} AS label FROM (SELECT COALESCE(pc.category_id, 0) AS gid, {$sums} FROM {$L} l LEFT JOIN `{$p}product_to_category` pc ON (pc.product_id = l.product_id) WHERE {$where} GROUP BY COALESCE(pc.category_id, 0)) s LEFT JOIN `{$p}category_description` cd ON (cd.category_id = s.gid AND cd.language_id = {$language}) WHERE " .
					$shown('s.gid');
			}

			return "SELECT s.*, {$this->name(
				'm.name'
			)} AS label FROM (SELECT COALESCE(p.manufacturer_id, 0) AS gid, {$sums} FROM {$L} l LEFT JOIN `{$p}product` p ON (p.product_id = l.product_id) WHERE {$where} GROUP BY COALESCE(p.manufacturer_id, 0)) s LEFT JOIN `{$p}manufacturer` m ON (m.manufacturer_id = s.gid) WHERE " .
				$shown('s.gid');
		}

		$c = $this->counted($d, 'o');
		[$between, $c, $inside, $then, $also] = $this->twoSpans($d, 'o', $c, $from, $to);
		$where = $this->statusWhere($d, 'o') . $between . $this->picked($d['pick'], 'o', false);
		$state = $this->name('os.name');
		$withState = " LEFT JOIN `{$p}order_status` os ON (os.order_status_id = o.status AND os.language_id = {$language})";

		if ($d['by'] === 'order') {
			$known = self::knownSql('o.net', 'o.knet', 'o.missing');
			$r = $this->paidBack('o');

			return "SELECT o.order_id AS gid, CONCAT('#', o.order_id) AS label, o.at AS date, o.person AS name, o.buyer AS email, COALESCE({$state}, '') AS state, o.coupon AS coupon, o.payname AS payment, o.items AS items, IF($c, o.net, 0) AS net, IF($c, o.discount + o.shipdisc, 0) AS discount, IF($c, o.refund, IF($r, o.goods - o.discount, 0)) AS refunds, IF($c, o.tax, 0) AS tax, IF($c, o.shipping, 0) AS shipping, IF($c, COALESCE(o.fee, 0), 0) AS fees, IF($c, o.other, 0) AS other, IF($c, o.sold, 0) AS sold, IF($c, o.paid, 0) AS paid, IF($c, o.rest, 0) AS rest, o.total AS total, IF($c, IF(o.kcost = 0 AND o.knet = 0 AND o.missing > 0, NULL, o.kcost), 0) AS cost, IF($c, IF(o.kshare = 0 AND o.missing > 0, NULL, ROUND(o.knet - o.kcost + o.kextra, 4)), 0) AS profit, IF($c, o.knet, 0) AS knet, IF($c AND o.knet > 0, (o.knet - o.kcost + o.kextra) / o.knet * 100, NULL) AS margin, IF($c, {$known}, 100) AS known, IF($c, 1, 0) AS orders FROM {$O} o{$withState} WHERE {$where}";
		}

		$groups = [
			'month' => ["DATE_FORMAT(o.day, '%Y-%m')", "DATE_FORMAT(o.day, '%Y-%m')"],
			'week' => ['DATE_SUB(o.day, INTERVAL WEEKDAY(o.day) DAY)', 'DATE_SUB(o.day, INTERVAL WEEKDAY(o.day) DAY)'],
			'day' => ['o.day', 'o.day'],
			'customer' => ['MAX(o.person)', 'o.buyer'],
			'coupon' => ['MAX(o.coupon)', 'o.coupon'],
			'country' => ['MAX(o.country)', 'o.country'],
			'payment' => ['MAX(o.payname)', 'o.pay'],
			'status' => ["MAX(COALESCE({$state}, ''))", 'o.status'],
			'store' => [
				"COALESCE(MAX({$this->name('st.name')}), IF(o.store_id = 0, " .
				$this->quoted($this->config->get('config_name')) .
				", ''))",
				'o.store_id'
			]
		];
		[$label, $key] = $groups[$d['by']];
		$extra = $join = '';

		if ($d['by'] === 'coupon') {
			$where .= " AND o.coupon <> ''";

			// The first order that counts of each customer.
			$join =
				" LEFT JOIN (SELECT buyer, MIN(order_id) AS first_id FROM {$O} WHERE status IN (" .
				$this->facts->statuses(['sale', 'part']) .
				') GROUP BY buyer) f ON (f.buyer = o.buyer AND f.first_id = o.order_id)';
			$extra = ", COUNT(IF({$inside}, f.first_id, NULL)) AS newbuyers";
		}

		if ($d['by'] === 'status') {
			$join = $withState;
		} elseif ($d['by'] === 'store') {
			$join = " LEFT JOIN `{$p}store` st ON (st.store_id = o.store_id AND o.store_id > 0)";
		}

		return "SELECT {$key} AS gid, {$label} AS label, LOWER(MAX(o.buyer)) AS email, " .
			$this->orderSums($c, $want, $inside) .
			$then .
			$extra .
			" FROM {$O} o{$join} WHERE {$where} GROUP BY {$key} HAVING " .
			($d['by'] === 'status' ? '1' : 'orders > 0 OR refunds <> 0' . $also);
	}

	private function outerWhere($d) {
		$where = '1';

		foreach ($d['conditions'] as $c) {
			$where .=
				' AND t.`' .
				$c['column'] .
				'` ' .
				($c['op'] === 'ne' ? '<>' : ($c['op'] === 'gte' ? '>=' : '<=')) .
				' ' .
				sprintf('%.4F', $c['value']);
		}

		if ($d['find'] !== '') {
			// OpenCart keeps names with & and quotes written as HTML, so both ways of writing are looked for.
			$parts = [];

			foreach (array_unique([$d['find'], htmlspecialchars($d['find'], ENT_COMPAT, 'UTF-8')]) as $text) {
				$parts[] =
					"t.label LIKE '%" .
					$this->db->escape(str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text)) .
					"%'";
			}

			$where .= ' AND (' . implode(' OR ', $parts) . ')';
		}

		return $where;
	}

	// Without totals only the lines are read.
	public function run($definition, $limit = 100, $skip = 0, $totals = true) {
		$d = self::normal($definition);
		$known = self::columns($d['source'], $d['by']);
		$from = 'FROM (' . $this->inner($d) . ') t WHERE ' . $this->outerWhere($d);
		$adds = self::addsUp($d['source'], $d['by']);
		$sums = ['COUNT(*) AS n'];

		foreach (array_intersect($d['columns'], $adds) as $id) {
			$sums[] = 'SUM(t.`' . $id . '`) AS `s_' . $id . '`';
		}

		// Shares and averages of all lines together come from their sums.
		$whole = $adds && array_intersect($d['columns'], ['margin', 'known', 'average', 'changed']);

		if ($whole) {
			$sums[] =
				'SUM(t.net) AS w_net, ' .
				($d['compare'] === '' ? '0' : 'SUM(t.was)') .
				' AS w_was, SUM(t.profit) AS w_profit, SUM(t.knet) AS w_knet, MIN(COALESCE(t.known, 100)) AS w_min' .
				(in_array('average', $d['columns'], true) ? ', SUM(t.orders) AS w_orders' : '');
		}

		$list = ['t.label', 't.gid'];

		if ($d['by'] === 'product') {
			$list[] = 't.pid';
		}

		foreach ($d['columns'] as $id) {
			$list[] = 't.`' . $id . '`';
		}

		$order = $d['sort'] === 'label' ? ($d['by'] === 'order' ? 't.gid' : 't.label') : 't.`' . $d['sort'] . '`';
		$order = ' ORDER BY ' . $order . ($d['down'] ? ' DESC' : ' ASC') . ', t.label ASC, t.gid ASC LIMIT ';
		$limit = max(1, min(self::MAX_ROWS, (int) $limit));
		$few = $d['source'] === 'orders' && !in_array($d['by'], ['product', 'customer', 'order'], true);

		if ($few) {
			// Few lines: all of them are read and added up here, which saves the second reading.
			foreach (
				array_merge(
					$whole ? ['net', 'was', 'profit', 'knet', 'known', 'orders'] : [],
					array_intersect($d['columns'], $adds)
				)
				as $id
			) {
				$list[] = 't.`' . $id . '` AS `_' . $id . '`';
			}

			$rows = $this->db->query('SELECT ' . implode(', ', array_unique($list)) . ' ' . $from . $order . '10000')
				->rows;
			$all = [
				'n' => count($rows),
				'w_net' => 0,
				'w_was' => 0,
				'w_profit' => 0,
				'w_knet' => 0,
				'w_orders' => 0,
				'w_min' => null
			];

			foreach (array_intersect($d['columns'], $adds) as $id) {
				$all['s_' . $id] = null;
			}

			foreach ($rows as $row) {
				foreach (array_intersect($d['columns'], $adds) as $id) {
					$all['s_' . $id] =
						$row['_' . $id] === null
							? $all['s_' . $id]
							: (float) $all['s_' . $id] + (float) $row['_' . $id];
				}

				if ($whole) {
					foreach (['net', 'was', 'profit', 'knet', 'orders'] as $id) {
						$all['w_' . $id] += (float) $row['_' . $id];
					}

					$part = $row['_known'] === null ? 100 : (float) $row['_known'];
					$all['w_min'] = $all['w_min'] === null ? $part : min($all['w_min'], $part);
				}
			}

			$rows = array_slice($rows, max(0, (int) $skip), $limit);
		} else {
			$all = $totals ? $this->db->query('SELECT ' . implode(', ', $sums) . ' ' . $from)->row : ['n' => 0];
			$whole = $whole && $totals;
			$rows = $this->db->query(
				'SELECT ' . implode(', ', $list) . ' ' . $from . $order . max(0, (int) $skip) . ', ' . $limit
			)->rows;
		}

		$nameless = [
			'category' => 'No category',
			'brand' => 'No brand',
			'country' => 'No country',
			'payment' => 'No payment method',
			'customer' => 'No name',
			'store' => 'A store that is gone',
			'product' => 'No product'
		];

		foreach ($rows as &$row) {
			$row['label'] = $this->text($row['label']);

			if ($row['label'] === '' && isset($nameless[$d['by']]) && ($d['by'] !== 'product' || !(int) $row['gid'])) {
				$row['label'] = $nameless[$d['by']];
			}

			$row['gid'] = $this->text($row['gid']);

			foreach ($d['columns'] as $id) {
				$type = $known[$id];

				if ($type === 'text') {
					$row[$id] =
						$id === 'enabled'
							? ($row[$id]
								? 'Yes'
								: 'No')
							: ($id === 'email' && substr((string) $row[$id], 0, 1) === '#'
								? ''
								: $this->text($row[$id]));
				} elseif ($type === 'date') {
					$row[$id] =
						$row[$id] === null || strpos((string) $row[$id], '0000') === 0
							? ''
							: substr((string) $row[$id], 0, 10);
				} elseif ($type === 'percent') {
					$row[$id] = $row[$id] === null ? null : round((float) $row[$id], 1);
				} elseif ($row[$id] === null) {
					$row[$id] = null;
				} else {
					$row[$id] = $type === 'number' ? (int) round((float) $row[$id]) : round((float) $row[$id], 4);
				}
			}
		}

		unset($row);

		$totals = [];

		// With no cost known at all there is nothing to add up, and nothing is not zero.
		$none = $whole && isset($all['w_min']) && $all['w_min'] < 100 && $all['w_knet'] <= 0;

		foreach ($d['columns'] as $id) {
			if ($none && in_array($id, ['cost', 'profit'], true)) {
				$totals[$id] = null;

				continue;
			}

			$totals[$id] = array_key_exists('s_' . $id, $all)
				? ($known[$id] === 'number'
					? (int) round((float) $all['s_' . $id])
					: round((float) $all['s_' . $id], 4))
				: null;

			if ($whole && $id === 'margin') {
				$totals[$id] = $all['w_knet'] > 0 ? round(($all['w_profit'] / $all['w_knet']) * 100, 1) : null;
			} elseif ($whole && $id === 'known') {
				$totals[$id] =
					$all['w_min'] === null
						? null
						: ($all['w_min'] >= 100
							? 100.0
							: ($all['w_net'] > 0
								? min(99.9, max(0, round(($all['w_knet'] / $all['w_net']) * 100, 1)))
								: 0.0));
			} elseif ($whole && $id === 'average') {
				$totals[$id] = $all['w_orders'] > 0 ? round($all['w_net'] / $all['w_orders'], 4) : null;
			} elseif ($whole && $id === 'changed') {
				$totals[$id] =
					$all['w_was'] > 0 ? round((($all['w_net'] - $all['w_was']) / $all['w_was']) * 100, 1) : null;
			}
		}

		return [
			'definition' => $d,
			'types' => $known,
			'rows' => $rows,
			'count' => (int) $all['n'],
			'totals' => $totals
		];
	}

	public static function money($currency, $code, $value) {
		$places = (int) $currency->getDecimalPlace($code);
		$value = round((float) $value, $places);

		return ($value < 0 ? '-' : '') .
			html_entity_decode($currency->format(abs($value), $code, 1), ENT_QUOTES, 'UTF-8');
	}

	public static function clean($value) {
		$value = html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');

		return trim(mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252'));
	}

	private function text($value) {
		$value = html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');

		return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
	}

	// ---- files ----

	public function csv($result, $heads, $path) {
		$heads = $this->marked($result, $heads);
		$f = fopen($path, 'wb');

		fwrite($f, "\xEF\xBB\xBF" . $this->csvLine($heads));

		foreach ($result['rows'] as $row) {
			$cells = [$this->safe($row['label'])];

			foreach ($result['definition']['columns'] as $id) {
				$cells[] = $result['types'][$id] === 'text' ? $this->safe($row[$id]) : $row[$id];
			}

			fwrite($f, $this->csvLine($cells));
		}

		fclose($f);
	}

	private function csvLine($cells) {
		return implode(
			',',
			array_map(function ($value) {
				return '"' . str_replace('"', '""', (string) $value) . '"';
			}, $cells)
		) . "\r\n";
	}

	// Names are typed by visitors. A spreadsheet must not take one for a formula.
	private function safe($value) {
		return preg_match('/^\s*[=+\-@]|^[\t\r\n]/', (string) $value) ? "'" . $value : $value;
	}

	public function xlsx($result, $heads, $path) {
		$heads = $this->marked($result, $heads);
		$sheet = tempnam(sys_get_temp_dir(), 'wgrs');
		$f = fopen($sheet, 'wb');
		$types = ['text'];

		foreach ($result['definition']['columns'] as $id) {
			$types[] = $result['types'][$id];
		}

		fwrite(
			$f,
			'<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="36" customWidth="1"/><col min="2" max="' .
				max(2, count($heads)) .
				'" width="18" customWidth="1"/></cols><sheetData><row>'
		);

		foreach ($heads as $head) {
			fwrite($f, '<c s="1" t="inlineStr"><is><t>' . $this->xml($head) . '</t></is></c>');
		}

		fwrite($f, '</row>');

		foreach ($result['rows'] as $row) {
			$line = '<row>';

			foreach (array_merge(['label'], $result['definition']['columns']) as $i => $id) {
				$value = $row[$id];

				if ($value === null) {
					$line .= '<c/>';
				} elseif ($types[$i] === 'number' || $types[$i] === 'money' || $types[$i] === 'percent') {
					$line .=
						'<c s="' .
						($types[$i] === 'number' ? 2 : 3) .
						'"><v>' .
						(is_int($value) ? $value : rtrim(rtrim(sprintf('%.4F', $value), '0'), '.')) .
						'</v></c>';
				} elseif ($types[$i] === 'date' && $value !== '') {
					$line .=
						'<c s="4"><v>' .
						(gmmktime(
							0,
							0,
							0,
							(int) substr($value, 5, 2),
							(int) substr($value, 8, 2),
							(int) substr($value, 0, 4)
						) /
							86400 +
							25569) .
						'</v></c>';
				} else {
					$line .=
						'<c t="inlineStr"><is><t xml:space="preserve">' .
						$this->xml(mb_substr((string) $value, 0, 32000, 'UTF-8')) .
						'</t></is></c>';
				}
			}

			fwrite($f, $line . '</row>');
		}

		fwrite($f, '</sheetData></worksheet>');
		fclose($f);

		$main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
		$pack = 'http://schemas.openxmlformats.org/package/2006/';
		$kind = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
		$xml = '<?xml version="1.0" encoding="UTF-8"?>';

		$zip = new ZipArchive();

		if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			unlink($sheet);

			throw new Exception('The Excel file could not be written.');
		}

		$zip->addFromString(
			'[Content_Types].xml',
			$xml .
				'<Types xmlns="' .
				$pack .
				'content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="' .
				$kind .
				'sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="' .
				$kind .
				'worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="' .
				$kind .
				'styles+xml"/></Types>'
		);
		$zip->addFromString(
			'_rels/.rels',
			$xml .
				'<Relationships xmlns="' .
				$pack .
				'relationships"><Relationship Id="r1" Type="' .
				$rel .
				'/officeDocument" Target="xl/workbook.xml"/></Relationships>'
		);
		$zip->addFromString(
			'xl/workbook.xml',
			$xml .
				'<workbook xmlns="' .
				$main .
				'" xmlns:r="' .
				$rel .
				'"><sheets><sheet name="Report" sheetId="1" r:id="r1"/></sheets></workbook>'
		);
		$zip->addFromString(
			'xl/_rels/workbook.xml.rels',
			$xml .
				'<Relationships xmlns="' .
				$pack .
				'relationships"><Relationship Id="r1" Type="' .
				$rel .
				'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="r2" Type="' .
				$rel .
				'/styles" Target="styles.xml"/></Relationships>'
		);
		$zip->addFromString(
			'xl/styles.xml',
			$xml .
				'<styleSheet xmlns="' .
				$main .
				'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="5"><xf/><xf fontId="1" applyFont="1"/><xf numFmtId="3" applyNumberFormat="1"/><xf numFmtId="4" applyNumberFormat="1"/><xf numFmtId="14" applyNumberFormat="1"/></cellXfs></styleSheet>'
		);
		$zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
		$done = $zip->close();
		unlink($sheet);

		if (!$done) {
			throw new Exception('The Excel file could not be written.');
		}
	}

	private function xml($value) {
		return htmlspecialchars(
			preg_replace(
				'/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
				'',
				(string) $value
			),
			ENT_XML1 | ENT_QUOTES,
			'UTF-8'
		);
	}

	// ---- from total to profit ----

	// Everything about a stretch of days, or about one product or customer in it when picked.
	public function sums($from, $to, $pick = []) {
		$c = '(o.status IN (' . $this->facts->statuses(['sale', 'part']) . '))';
		$r = $this->paidBack('o');
		$row = $this->db->query(
			"SELECT COALESCE(SUM($c), 0) AS orders, COALESCE(SUM($r), 0) AS refunded, COALESCE(SUM(IF($c, o.items, 0)), 0) AS items, COALESCE(SUM(o.total), 0) AS total, COALESCE(SUM(IF($c, o.discount + o.shipdisc, 0)), 0) AS discount, COALESCE(SUM(IF($r, o.total, 0)), 0) AS refunds, COALESCE(SUM(IF($c, o.refund, 0)), 0) AS part, COALESCE(SUM(IF($c, o.tax, 0)), 0) AS tax, COALESCE(SUM(IF($c, o.shipping, 0)), 0) AS shipping, COALESCE(SUM(IF($c, o.other, 0)), 0) AS other, COALESCE(SUM(IF($c, o.rest, 0)), 0) AS rest, COALESCE(SUM(IF($c, o.sold, 0)), 0) AS sold, COALESCE(SUM(IF($c, o.paid, 0)), 0) AS paid, COALESCE(SUM(IF($c, o.net, 0)), 0) AS net, COALESCE(SUM(IF($c, o.knet, 0)), 0) AS knet, COALESCE(SUM(IF($c, o.kcost, 0)), 0) AS cost, COALESCE(SUM(IF($c, COALESCE(o.fee, 0) * o.kshare, 0)), 0) AS fees, COALESCE(SUM(IF($c, (o.shipping - o.shipcost) * o.kshare, 0)), 0) AS shipresult, COALESCE(SUM(IF($c, o.other * o.kshare, 0)), 0) AS otherresult, COALESCE(SUM(IF($c, o.knet - o.kcost + o.kextra, 0)), 0) AS profit, COALESCE(SUM(IF($c, o.missing, 0)), 0) AS missing, COALESCE(SUM($c AND o.fee IS NULL), 0) AS nofee, COALESCE(SUM(IF($c, o.late, 0)), 0) AS late, COALESCE(SUM(IF($c, o.auto, 0)), 0) AS auto, COALESCE(SUM($c AND o.missing < o.line_n AND (o.shipguess = 1" .
				($this->facts->shipMode() === 'paid' ? ' OR o.shipping <> 0' : '') .
				")), 0) AS shipn, COUNT(DISTINCT IF($c, o.buyer, NULL)) AS buyers FROM " .
				$this->facts->t('order') .
				" o WHERE ($c OR $r)" .
				$this->between('o', $from, $to) .
				$this->picked($pick, 'o', false)
		)->row;
		$out = [];

		foreach ($row as $key => $value) {
			$out[$key] = in_array($key, ['orders', 'refunded', 'items', 'missing', 'nofee', 'buyers', 'shipn'], true)
				? (int) $value
				: round((float) $value, 4);
		}

		return $this->shares($out);
	}

	// The same for one product, from its own lines.
	public function productSums($pid, $from, $to) {
		$c = '(l.status IN (' . $this->facts->statuses(['sale', 'part']) . '))';
		$row = $this->db->query(
			'SELECT ' .
				$this->lineSums($c) .
				", COALESCE(SUM($c AND l.cost IS NULL), 0) AS missing, COALESCE(SUM(IF($c AND l.late = 1, l.net, 0)), 0) AS late FROM " .
				$this->facts->t('line') .
				' l WHERE l.product_id = ' .
				(int) $pid .
				" AND ($c OR " .
				$this->paidBack('l') .
				')' .
				$this->between('l', $from, $to)
		)->row;
		$out = [];

		foreach (['orders', 'items', 'buyers', 'missing'] as $key) {
			$out[$key] = (int) $row[$key];
		}

		foreach (['net', 'knet', 'cost', 'profit', 'discount', 'refunds', 'late'] as $key) {
			$out[$key] = round((float) $row[$key], 4);
		}

		return $this->shares($out);
	}

	private function shares($out) {
		$out['known'] = !$out['missing']
			? 100.0
			: ($out['net'] > 0
				? min(99.9, max(0.0, round(($out['knet'] / $out['net']) * 100, 1)))
				: 0.0);
		$out['exact'] = $out['missing'] === 0;
		$out['margin'] = $out['knet'] > 0 ? round(($out['profit'] / $out['knet']) * 100, 1) : null;
		$out['average'] = $out['orders'] ? round($out['net'] / $out['orders'], 4) : 0;

		return $out;
	}

	// All orders as the store's own dashboard adds them up, and those that do not count here.
	public function dashboard($from, $to, $pick = []) {
		$mine = $this->facts->statuses(['sale', 'part', 'refund']);
		$row = $this->db->query(
			"SELECT COUNT(*) AS n, COALESCE(SUM(o.total), 0) AS total, COALESCE(SUM(o.status NOT IN ({$mine})), 0) AS outn, COALESCE(SUM(IF(o.status NOT IN ({$mine}), o.total, 0)), 0) AS outsum FROM " .
				$this->facts->t('order') .
				' o WHERE 1' .
				$this->between('o', $from, $to) .
				$this->picked($pick, 'o', false)
		)->row;

		return [
			'n' => (int) $row['n'],
			'total' => (float) $row['total'],
			'outn' => (int) $row['outn'],
			'outsum' => (float) $row['outsum']
		];
	}

	// Payment methods with orders in these days and no fee entered.
	public function feeless($from, $to) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT o.pay, MAX(o.payname) AS name, COUNT(*) AS n FROM ' .
					$this->facts->t('order') .
					' o WHERE o.fee IS NULL AND o.status IN (' .
					$this->facts->statuses(['sale', 'part']) .
					')' .
					$this->between('o', $from, $to) .
					' GROUP BY o.pay ORDER BY n DESC LIMIT 20'
			)->rows
			as $row
		) {
			$out[] = $row['name'] === '' ? 'No payment method' : $this->text($row['name']);
		}

		return $out;
	}

	// Orders where something was paid back and OpenCart does not keep how much: partly refunded ones, and those with a settled return.
	public function partly($from, $to, $limit = 1000, $pick = []) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT o.order_id, o.person, o.day, o.total, o.goods - o.discount AS goods, r.amount, o.status IN (' .
					$this->facts->statuses('part') .
					') AS part FROM ' .
					$this->facts->t('order') .
					' o LEFT JOIN ' .
					$this->facts->t('refund') .
					' r ON (r.order_id = o.order_id) WHERE o.status IN (' .
					$this->facts->statuses(['sale', 'part']) .
					') AND (o.status IN (' .
					$this->facts->statuses('part') .
					') OR r.order_id IS NOT NULL OR o.order_id IN (SELECT order_id FROM `' .
					DB_PREFIX .
					'return` WHERE return_action_id > 0))' .
					$this->between('o', $from, $to) .
					$this->picked($pick, 'o', false) .
					' ORDER BY r.order_id IS NOT NULL, o.day DESC, o.order_id DESC LIMIT ' .
					(int) $limit
			)->rows
			as $row
		) {
			$out[] = [
				'id' => (int) $row['order_id'],
				'name' => $this->text($row['person']),
				'day' => $row['day'],
				'total' => (float) $row['total'],
				'goods' => (float) $row['goods'],
				'part' => (bool) $row['part'],
				'amount' => $row['amount'] === null ? null : (float) $row['amount']
			];
		}

		return $out;
	}

	// What in these figures is taken for granted and not measured, as id => value for the words. $kinds: net, profit, line.
	public function maybe($is, $from, $to, $kinds, $pick = []) {
		$out = [];

		if (in_array('net', $kinds, true) || in_array('profit', $kinds, true)) {
			$open = [];

			foreach ($this->partly($from, $to, 5000, $pick) as $row) {
				if ($row['amount'] === null) {
					$open[$row['part'] ? 'part' : 'return'][] = $row['id'];
				}
			}

			foreach ($open as $id => $list) {
				$out[$id] = count($list);
			}

			if ($is['auto'] > 0.004) {
				$out['auto'] = $is['auto'];
			}
		}

		if (in_array('profit', $kinds, true) && ($is['exact'] || $is['knet'] > 0) && $is['orders']) {
			if ($is['late'] > 0.004) {
				$out['late'] = $is['late'];
			}

			if ($is['shipn']) {
				$out['ship'] = $is['shipn'];
			}

			if (abs($is['fees']) > 0.004) {
				$out['fees'] = $is['fees'];
			}
		}

		if (in_array('line', $kinds, true) && $is['orders']) {
			$out['share'] = 1;
		}

		return $out;
	}

	// Which columns of a report that concerns, as column => ids of the reasons, and the values for the words.
	public function maybeIn($result) {
		$d = $result['definition'];
		[$from, $to] = self::span($d, date('Y-m-d'));
		$secret = array_intersect($d['columns'], ['cost', 'profit', 'margin']);
		$nets = array_intersect($d['columns'], ['net', 'average', 'was', 'change', 'changed', 'refunds', 'discount']);
		$lines = self::byLine($d['by']) && $d['source'] !== 'customers';
		$out = ['columns' => [], 'why' => []];

		if (!$secret && !$nets) {
			return $out;
		}

		$out['why'] = $this->maybe(
			$this->sums($from, $to),
			$from,
			$to,
			array_merge(['net'], $secret ? ['profit'] : [], $lines ? ['line'] : [])
		);

		foreach (array_merge($nets, $secret) as $id) {
			$ids =
				$id === 'cost'
					? ['late']
					: ($id === 'refunds'
						? ['part', 'return']
						: ($id === 'discount'
							? ['auto']
							: (in_array($id, $secret, true)
								? array_keys($out['why'])
								: ['part', 'return', 'auto'])));

			if ($lines && $id !== 'cost') {
				$ids[] = 'share';
			}

			$ids = array_values(array_unique(array_intersect($ids, array_keys($out['why']))));

			if ($ids) {
				$out['columns'][$id] = $ids;
			}
		}

		return $out;
	}

	// The same in the heads of files.
	private function marked($result, $heads) {
		$words = [
			'part' => 'partly refunded orders in full',
			'return' => 'orders with a return in full',
			'auto' => 'lines of other extensions',
			'late' => 'cost entered after the order',
			'ship' => 'shipping cost as paid',
			'fees' => 'fees by rate',
			'share' => 'shared by price'
		];
		$in = $this->maybeIn($result);

		foreach ($result['definition']['columns'] as $i => $id) {
			if (isset($in['columns'][$id])) {
				$heads[$i + 1] .=
					' (Could be. Needs review. ' .
					ucfirst(
						implode(
							', ',
							array_map(function ($why) use ($words) {
								return $words[$why];
							}, $in['columns'][$id])
						)
					) .
					'.)';
			}
		}

		return $heads;
	}

	// Products that brought a loss, and products that sell much and earn little.
	public function weak($from, $to) {
		$c = '(l.status IN (' . $this->facts->statuses(['sale', 'part']) . '))';
		$rows = $this->run(
			[
				'source' => 'orders',
				'by' => 'product',
				'period' => 'custom',
				'from' => $from,
				'to' => $to,
				'columns' => ['net', 'profit', 'margin', 'known', 'items'],
				'conditions' => [['column' => 'known', 'op' => 'gte', 'value' => 0.1]],
				'sort' => 'profit'
			],
			20000,
			0,
			false
		)['rows'];
		$loss = $little = $nets = [];
		$net = $profit = 0;

		foreach ($rows as $k => $row) {
			if (!(int) $row['pid']) {
				unset($rows[$k]);

				continue;
			}

			$net += $row['net'];
			$profit += $row['profit'];
			$nets[] = $row['net'];

			if ($row['profit'] < -0.005) {
				$loss[] = $row;
			}
		}

		// Much is a place among the best selling quarter, little is less than half of the store's own margin.
		rsort($nets);
		$line = $nets ? $nets[(int) floor((count($nets) - 1) / 4)] : 0;
		$half = $net > 0 ? ($profit / $net) * 50 : 0;

		foreach ($rows as $row) {
			if (
				$row['net'] >= $line &&
				$row['net'] > 0 &&
				$row['profit'] >= -0.005 &&
				$row['margin'] !== null &&
				$row['margin'] < $half
			) {
				$little[] = $row;
			}
		}

		usort($little, function ($a, $b) {
			return $a['net'] == $b['net'] ? 0 : ($a['net'] < $b['net'] ? 1 : -1);
		});

		return [
			'loss' => array_slice($loss, 0, 100),
			'little' => array_slice($little, 0, 100),
			'lossCount' => count($loss),
			'littleCount' => count($little),
			'half' => round($half, 1)
		];
	}

	// ---- over time ----

	// Net sales, orders and profit of every day, or of every month when there are very many days.
	public function series($from, $to, $pick = []) {
		$isProduct = $pick && $pick['by'] === 'product';
		$a = $isProduct ? 'l' : 'o';
		$c = "({$a}.status IN (" . $this->facts->statuses(['sale', 'part']) . '))';
		$unit = (strtotime($to) - strtotime($from)) / 86400 > 1100 ? 'month' : 'day';
		$key = $unit === 'day' ? "{$a}.day" : "DATE_FORMAT({$a}.day, '%Y-%m-01')";
		$where = $c . $this->between($a, $from, $to) . $this->picked($pick, $a, $isProduct);
		$found = [];

		if ($isProduct) {
			$sql =
				"SELECT {$key} AS d, SUM(l.net) AS net, COUNT(DISTINCT l.order_id) AS n, SUM(IF(l.cost IS NULL, 0, l.net - l.cost + l.extra)) AS profit, SUM(l.cost IS NULL) AS missing, SUM(l.qty) AS items FROM " .
				$this->facts->t('line') .
				" l WHERE {$where} GROUP BY {$key}";
		} else {
			$sql =
				"SELECT {$key} AS d, SUM(o.net) AS net, COUNT(*) AS n, SUM(o.knet - o.kcost + o.kextra) AS profit, SUM(o.missing) AS missing, SUM(o.items) AS items FROM " .
				$this->facts->t('order') .
				" o WHERE {$where} GROUP BY {$key}";
		}

		foreach ($this->db->query($sql)->rows as $row) {
			$found[$row['d']] = $row;
		}

		$out = [];
		$d = $unit === 'day' ? $from : substr($from, 0, 8) . '01';

		for ($i = 0; $i < 1300 && strcmp($d, $to) <= 0; $i++) {
			$row = isset($found[$d]) ? $found[$d] : null;
			$out[] = [
				'day' => $d,
				'value' => $row ? round((float) $row['net'], 4) : 0,
				'orders' => $row ? (int) $row['n'] : 0,
				'items' => $row ? (int) $row['items'] : 0,
				'profit' => $row ? round((float) $row['profit'], 4) : 0,
				'missing' => $row ? (int) $row['missing'] : 0
			];
			$d = date('Y-m-d', strtotime($d . ($unit === 'day' ? ' +1 day' : ' +1 month')));
		}

		return ['unit' => $unit, 'points' => $out];
	}

	public function firstDay() {
		$row = $this->db->query(
			'SELECT MIN(day) AS d FROM ' .
				$this->facts->t('order') .
				" WHERE day > '" .
				Webguard_Report_Facts::START .
				"'"
		)->row;

		return $row && $row['d'] ? $row['d'] : date('Y-m-d');
	}

	// When orders come in (weekday, quarter of the day) and the latest ones.
	public function times($from, $to) {
		$out = array_fill(0, 7, [0, 0, 0, 0, 0, 0]);

		foreach (
			$this->db->query(
				'SELECT WEEKDAY(o.at) AS w, FLOOR(HOUR(o.at) / 4) AS h, COUNT(*) AS n FROM ' .
					$this->facts->t('order') .
					' o WHERE o.status IN (' .
					$this->facts->statuses(['sale', 'part']) .
					')' .
					$this->between('o', $from, $to) .
					' GROUP BY WEEKDAY(o.at), FLOOR(HOUR(o.at) / 4)'
			)->rows
			as $row
		) {
			$out[(int) $row['w']][(int) $row['h']] = (int) $row['n'];
		}

		return $out;
	}

	public function lastOrders($where = '1', $limit = 6) {
		$language = (int) $this->config->get('config_language_id');
		$out = [];

		foreach (
			$this->db->query(
				'SELECT o.order_id, o.person, o.total, o.net, o.at, o.day, (SELECT os.name FROM `' .
					DB_PREFIX .
					"order_status` os WHERE os.order_status_id = o.status AND os.language_id = {$language} LIMIT 1) AS state FROM " .
					$this->facts->t('order') .
					" o WHERE {$where} ORDER BY o.day DESC, o.order_id DESC LIMIT " .
					(int) $limit
			)->rows
			as $row
		) {
			$out[] = [
				'id' => (int) $row['order_id'],
				'name' => $this->text($row['person']),
				'total' => (float) $row['total'],
				'date' => substr($row['at'], 0, 16),
				'state' => $this->text($row['state'])
			];
		}

		return $out;
	}

	// ---- one product, one customer ----

	public function product($pid) {
		$p = DB_PREFIX;
		$language = (int) $this->config->get('config_language_id');
		$row = $this->db->query(
			"SELECT p.product_id, p.model, p.sku, p.price, p.quantity, p.subtract, p.status, d.name FROM `{$p}product` p LEFT JOIN `{$p}product_description` d ON (d.product_id = p.product_id AND d.language_id = {$language}) WHERE p.product_id = " .
				(int) $pid
		)->row;

		if ($row) {
			return [
				'id' => (int) $pid,
				'name' => $this->text($row['name']),
				'model' => $this->text($row['model']),
				'sku' => $this->text($row['sku']),
				'price' => (float) $row['price'],
				'stock' => (int) $row['quantity'],
				'counts' => (bool) $row['subtract'],
				'on' => (bool) $row['status'],
				'here' => true
			];
		}

		$row = $this->db->query(
			'SELECT name, model FROM ' . $this->facts->t('name') . ' WHERE product_id = ' . (int) $pid
		)->row;

		return $row
			? [
				'id' => (int) $pid,
				'name' => $row['name'],
				'model' => $row['model'],
				'sku' => '',
				'price' => null,
				'stock' => null,
				'counts' => false,
				'on' => false,
				'here' => false
			]
			: null;
	}

	// Products that stand in the same orders.
	public function together($pid, $from, $to) {
		$language = (int) $this->config->get('config_language_id');
		$s = $this->facts->statuses(['sale', 'part']);
		$L = $this->facts->t('line');
		$out = [];

		foreach (
			$this->db->query(
				"SELECT s.product_id, s.n, COALESCE({$this->name(
					'd.name'
				)}, n.name) AS name FROM (SELECT b.product_id, COUNT(DISTINCT b.order_id) AS n FROM {$L} a JOIN {$L} b ON (b.order_id = a.order_id AND b.product_id <> a.product_id) WHERE a.product_id = " .
					(int) $pid .
					" AND a.status IN ({$s})" .
					$this->between('a', $from, $to) .
					' AND b.product_id > 0 GROUP BY b.product_id ORDER BY n DESC, b.product_id LIMIT 8) s LEFT JOIN ' .
					$this->facts->t('name') .
					' n ON (n.product_id = s.product_id) LEFT JOIN `' .
					DB_PREFIX .
					"product_description` d ON (d.product_id = s.product_id AND d.language_id = {$language}) ORDER BY s.n DESC, s.product_id"
			)->rows
			as $row
		) {
			$out[] = ['pid' => (int) $row['product_id'], 'name' => $this->text($row['name']), 'n' => (int) $row['n']];
		}

		return $out;
	}

	public function customer($buyer) {
		$s = $this->facts->statuses(['sale', 'part']);
		$row = $this->db->query(
			"SELECT MAX(customer_id) AS customer_id, MIN(IF(status IN ({$s}), day, NULL)) AS first, MAX(IF(status IN ({$s}), day, NULL)) AS last, COUNT(*) AS n FROM " .
				$this->facts->t('order') .
				' WHERE buyer = ' .
				$this->quoted($buyer)
		)->row;

		if (!$row || !(int) $row['n']) {
			return null;
		}

		$latest = $this->db->query(
			'SELECT person, country FROM ' .
				$this->facts->t('order') .
				' WHERE buyer = ' .
				$this->quoted($buyer) .
				' ORDER BY day DESC, order_id DESC LIMIT 1'
		)->row;

		return [
			'id' => $buyer,
			'name' => $this->text($latest['person']),
			'country' => $this->text($latest['country']),
			'email' => substr($buyer, 0, 1) === '#' ? '' : $buyer,
			'account' => $this->db->query(
				'SELECT customer_id FROM `' . DB_PREFIX . 'customer` WHERE customer_id = ' . (int) $row['customer_id']
			)->row
				? (int) $row['customer_id']
				: 0,
			'first' => (string) $row['first'],
			'last' => (string) $row['last']
		];
	}

	// ---- stock ----

	// How long the stock lasts at the pace of the last days. Only products whose stock OpenCart counts.
	public function stock($days, $limit = 2000) {
		$p = DB_PREFIX;
		$days = $days === 90 ? 90 : 30;
		$language = (int) $this->config->get('config_language_id');
		$s = $this->facts->statuses(['sale', 'part']);
		$today = date('Y-m-d');
		$out = [];

		foreach (
			$this->db->query(
				'SELECT p.product_id, d.name, p.model, p.quantity, p.date_added, s.items, s.orders, s.last FROM (SELECT l.product_id, SUM(l.qty) AS items, COUNT(DISTINCT l.order_id) AS orders, MAX(l.day) AS last FROM ' .
					$this->facts->t('line') .
					" l WHERE l.status IN ({$s}) AND l.day >= '" .
					date('Y-m-d', strtotime($today . ' -' . ($days - 1) . ' days')) .
					"' AND l.day <= '{$today}' AND l.product_id > 0 GROUP BY l.product_id HAVING items > 0) s JOIN `{$p}product` p ON (p.product_id = s.product_id) LEFT JOIN `{$p}product_description` d ON (d.product_id = p.product_id AND d.language_id = {$language}) WHERE p.status = 1 AND p.subtract = 1"
			)->rows
			as $row
		) {
			$age = max(
				1,
				(int) round((strtotime($today) - strtotime(substr((string) $row['date_added'], 0, 10))) / 86400) + 1
			);
			$seen = $age > 0 && $age < $days ? max(7, $age) : $days;
			$pace = $row['items'] / $seen;
			$left = (int) $row['quantity'] <= 0 ? 0 : (int) floor($row['quantity'] / $pace + 0.000001);
			$out[] = [
				'pid' => (int) $row['product_id'],
				'name' => $this->text($row['name']),
				'model' => $this->text($row['model']),
				'stock' => (int) $row['quantity'],
				'items' => (int) $row['items'],
				'orders' => (int) $row['orders'],
				'last' => $row['last'],
				'days' => $left,
				'until' => $left > 1500 ? '' : date('Y-m-d', strtotime($today . ' +' . $left . ' days')),
				'sure' => (int) $row['orders'] < 3 ? 'few' : ((int) $row['orders'] < 10 ? 'some' : 'many'),
				'young' => $seen < $days ? $seen : 0
			];
		}

		usort($out, function ($a, $b) {
			return $a['days'] !== $b['days'] ? $a['days'] - $b['days'] : $b['items'] - $a['items'];
		});

		return array_slice($out, 0, $limit);
	}

	// ---- smart notes ----

	public function notes() {
		$p = DB_PREFIX;
		$day = function ($n) {
			return date('Y-m-d', strtotime('-' . $n . ' days'));
		};
		$s = $this->facts->statuses(['sale', 'part']);
		$L = $this->facts->t('line');
		$language = (int) $this->config->get('config_language_id');
		$notes = [];
		$fell = $rose = [];

		foreach (
			$this->db->query(
				"SELECT l.product_id, COALESCE({$this->name('d.name')}, n.name) AS name, SUM(IF(l.day >= '{$day(
					29
				)}', l.qty, 0)) AS now_items, SUM(IF(l.day < '{$day(
					29
				)}', l.qty, 0)) AS old_items FROM {$L} l LEFT JOIN " .
					$this->facts->t('name') .
					" n ON (n.product_id = l.product_id) LEFT JOIN `{$p}product_description` d ON (d.product_id = l.product_id AND d.language_id = {$language}) WHERE l.status IN ({$s}) AND l.product_id > 0 AND l.day >= '{$day(
						59
					)}' AND l.day <= '{$day(0)}' GROUP BY l.product_id, COALESCE({$this->name('d.name')}, n.name)"
			)->rows
			as $item
		) {
			$a = (int) $item['now_items'];
			$b = (int) $item['old_items'];

			if ($b >= 6 && $a * 2 <= $b) {
				$fell[] = [
					'pid' => (int) $item['product_id'],
					'name' => $this->text($item['name']),
					'a' => $a,
					'b' => $b,
					'by' => $b - $a
				];
			} elseif ($a >= 6 && $b >= 3 && $a >= $b * 2) {
				$rose[] = [
					'pid' => (int) $item['product_id'],
					'name' => $this->text($item['name']),
					'a' => $a,
					'b' => $b,
					'by' => $a - $b
				];
			}
		}

		foreach (['fell' => ['warn', $fell], 'rose' => ['good', $rose]] as $id => $pair) {
			if ($pair[1]) {
				usort($pair[1], function ($x, $y) {
					return $y['by'] - $x['by'];
				});
				$notes[] = [
					'kind' => $pair[0],
					'id' => $id,
					'values' => [count($pair[1])],
					'list' => array_slice($pair[1], 0, 50)
				];
			}
		}

		// Two numbers that are read, and no forecast.
		$soon = array_values(
			array_filter($this->stock(30), function ($row) {
				return $row['stock'] < $row['items'];
			})
		);

		if ($soon) {
			$list = [];

			foreach (array_slice($soon, 0, 50) as $row) {
				$list[] = ['pid' => $row['pid'], 'name' => $row['name'], 'a' => $row['stock'], 'b' => $row['items']];
			}

			$notes[] = ['kind' => 'warn', 'id' => 'soon', 'values' => [count($soon)], 'list' => $list];
		}

		$slow = $this->db->query(
			"SELECT COUNT(*) AS n, COALESCE(SUM(p.price * p.quantity), 0) AS value FROM `{$p}product` p WHERE p.status = 1 AND p.quantity > 0 AND p.date_added < '{$day(
				90
			)}' AND NOT EXISTS (SELECT 1 FROM {$L} l WHERE l.product_id = p.product_id AND l.status IN ({$s}) AND l.day >= '{$day(
				89
			)}')"
		)->row;

		if ((int) $slow['n']) {
			$notes[] = [
				'kind' => 'warn',
				'id' => 'slow',
				'values' => [(int) $slow['n']],
				'money' => [(float) $slow['value']]
			];
		}

		$away = $this->db->query(
			'SELECT COUNT(*) AS n FROM (SELECT buyer FROM ' .
				$this->facts->t('order') .
				" WHERE status IN ({$s}) AND buyer NOT LIKE '#%' GROUP BY buyer HAVING COUNT(*) >= 3 AND MAX(day) < '{$day(
					89
				)}') t"
		)->row;

		if ((int) $away['n']) {
			$notes[] = ['kind' => 'warn', 'id' => 'away', 'values' => [(int) $away['n']]];
		}

		return $notes;
	}

	// ---- scheduled sending ----

	public static function dueSince($schedule, $now) {
		if ($schedule === 'daily') {
			return date('Y-m-d 00:00:00', $now);
		}

		if ($schedule === 'weekly') {
			return date('Y-m-d 00:00:00', strtotime('monday this week', $now));
		}

		return $schedule === 'monthly' ? date('Y-m-01 00:00:00', $now) : '';
	}

	// Sends what is due. Each one is claimed first, so two calls at once never send it twice.
	public function sendDue($heads) {
		$out = ['sent' => 0, 'failed' => 0];

		$now = time();
		$digest = new Webguard_Report_Digest($this->registry, $this);
		$ready = false;

		foreach ([['', 'report_id'], ['digest', 'digest_id']] as $kind) {
			[$table, $id] = $kind;

			foreach (
				$this->db->query('SELECT * FROM ' . $this->facts->t($table) . " WHERE schedule <> ''")->rows
				as $row
			) {
				$since = self::dueSince($row['schedule'], $now);

				if ($since === '') {
					continue;
				}

				$this->db->query(
					'UPDATE ' .
						$this->facts->t($table) .
						" SET tried = '" .
						date('Y-m-d H:i:s', $now) .
						"' WHERE {$id} = " .
						(int) $row[$id] .
						" AND (sent IS NULL OR sent < '" .
						$since .
						"') AND (tried IS NULL OR tried < '" .
						date('Y-m-d H:i:s', $now - 3600) .
						"')"
				);

				if (!$this->db->countAffected()) {
					continue;
				}

				// Numbers go out only when every order has been read.
				for ($i = 0; !$ready && $i < 60; $i++) {
					$ready = $this->facts->fresh(2) === null;
				}

				if (!$ready) {
					$this->db->query(
						'UPDATE ' . $this->facts->t($table) . " SET tried = NULL WHERE {$id} = " . (int) $row[$id]
					);

					continue;
				}

				$error = $this->sendOnce($table, $id, $row, $since, function () use ($table, $row, $heads, $digest) {
					return $table === '' ? $this->send($row, $heads) : $digest->send($row);
				});

				if ($error !== null) {
					$out[$error === '' ? 'sent' : 'failed']++;
				}
			}
		}

		return $out;
	}

	// One email of a schedule for one time it is due: marked before it goes, tried three times at most. When a try was cut off
	// after the mark, it is not known whether it left, and it is not sent again. Null: not tried now.
	private function sendOnce($table, $id, $row, $since, $send) {
		$name = ($table === '' ? 'report' : 'digest') . ':' . (int) $row[$id];
		$was = json_decode($this->facts->state('going:' . $name), true);
		$was = is_array($was) && isset($was['since'], $was['tries']) && $was['since'] === $since ? $was : null;
		$stop = function ($problem) use ($table, $id, $row, $since) {
			$this->db->query(
				'UPDATE ' .
					$this->facts->t($table) .
					" SET sent = '" .
					$this->db->escape($since) .
					"', problem = '" .
					$this->db->escape($problem) .
					"' WHERE {$id} = " .
					(int) $row[$id]
			);
		};

		if ($was && !empty($was['going'])) {
			$stop('Cut off while it was being sent. Whether it left is not known, so it is not sent again.');
			$this->facts->state('going:' . $name, '');

			return null;
		}

		$tries = $was ? (int) $was['tries'] : 0;

		if ($tries >= 3) {
			$stop('Not sent after 3 tries. The next one goes at its next time.');

			return null;
		}

		$this->facts->state('going:' . $name, json_encode(['since' => $since, 'tries' => $tries + 1, 'going' => true]));
		$error = $send();
		$this->facts->state(
			'going:' . $name,
			$error === '' ? '' : json_encode(['since' => $since, 'tries' => $tries + 1, 'going' => false])
		);

		return $error;
	}

	// Whoever set it up must still be allowed to sign in and to see the data.
	public function checkPerson($userId, $routes) {
		$user = $this->db->query(
			'SELECT u.status, g.permission FROM `' .
				DB_PREFIX .
				'user` u LEFT JOIN `' .
				DB_PREFIX .
				'user_group` g ON (g.user_group_id = u.user_group_id) WHERE u.user_id = ' .
				(int) $userId
		)->row;

		if (!$user || !$user['status']) {
			throw new Exception('The admin user who set this up is switched off.');
		}

		$may = json_decode((string) $user['permission'], true);
		$may = isset($may['access']) && is_array($may['access']) ? $may['access'] : [];

		foreach ($routes as $route) {
			if (!in_array($route, $may, true)) {
				throw new Exception('The admin user who set this up may no longer see this data.');
			}
		}
	}

	public static function routes($definition) {
		$needs = ['orders' => 'sale/order', 'products' => 'catalog/product', 'customers' => 'customer/customer'];
		$out = [$needs[$definition['source']]];

		if (self::needsCost($definition)) {
			$out[] = 'catalog/product';
			$out[] = 'sale/order';
		}

		return array_values(array_unique($out));
	}

	// One email through the store's own mail settings. Throws when the server did not take it.
	public function mail($to, $subject, $text, $html = '', $file = '') {
		$engine = (string) $this->config->get('config_mail_engine');

		if (in_array($engine, ['', 'mail'], true) && !function_exists('mail')) {
			throw new \RuntimeException('PHP on this server cannot send email. Choose SMTP on the Mail tab of the store settings.');
		}

		$mail = new Mail($engine !== '' ? $engine : 'mail');
		$mail->parameter = $this->config->get('config_mail_parameter');
		$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
		$mail->smtp_username = $this->config->get('config_mail_smtp_username');
		$mail->smtp_password = html_entity_decode(
			(string) $this->config->get('config_mail_smtp_password'),
			ENT_QUOTES,
			'UTF-8'
		);
		$mail->smtp_port = $this->config->get('config_mail_smtp_port');
		$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');
		$mail->setTo($to);
		$mail->setFrom($this->config->get('config_email'));
		$mail->setSender(html_entity_decode((string) $this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
		$mail->setSubject(trim(preg_replace('/[\r\n]+/', ' ', $subject)));
		$mail->setText($text);

		if ($html !== '') {
			$mail->setHtml($html);
		}

		if ($file !== '') {
			$mail->addAttachment($file);
		}

		$mail->send();
	}

	// Only counts, for the support pack. Nothing about a customer or an order.
	public static function supportCounts($db) {
		$out = [];
		foreach (['webguard_report' => 'savedReports', 'webguard_report_digest' => 'scheduledEmails', 'webguard_report_cost' => 'costEntries'] as $table => $key) {
			if ($db->query("SHOW TABLES LIKE '" . DB_PREFIX . $table . "'")->num_rows) {
				$out[$key] = (int) ($db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . $table . '`')->row['n'] ?? 0);
			}
		}
		return $out;
	}

	// Runs something that must not stop the page. Returns '' or what went wrong.
	public static function careful($work) {
		$error = '';

		set_error_handler(function ($level, $message) {
			if (error_reporting() & $level) {
				throw new Exception($message);
			}

			return true;
		});

		try {
			$work();
		} catch (\Throwable $problem) {
			$error = trim(preg_replace('/\s+/', ' ', strip_tags($problem->getMessage())));
			$error = $error === '' ? 'The email could not be sent.' : mb_substr($error, 0, 200, 'UTF-8');
		}

		restore_error_handler();

		return $error;
	}

	// What went out is kept, with the numbers it had.
	public function wasSent($kind, $id, $name, $email, $error, $content = '') {
		$this->db->query(
			'INSERT INTO ' .
				$this->facts->t('sent') .
				" SET at = '" .
				date('Y-m-d H:i:s') .
				"', kind = '" .
				$kind .
				"', ref = " .
				(int) $id .
				", name = '" .
				$this->db->escape($name) .
				"', email = '" .
				$this->db->escape($email) .
				"', problem = '" .
				$this->db->escape($error) .
				"', content = '" .
				$this->db->escape($content) .
				"'"
		);
		$this->db->query(
			'DELETE FROM ' .
				$this->facts->t('sent') .
				" WHERE at < '" .
				date('Y-m-d H:i:s', strtotime('-400 days')) .
				"'"
		);
	}

	// Returns '' when the mail server took the email, otherwise what went wrong.
	public function send($report, $heads) {
		$folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wgrs' . bin2hex(random_bytes(8));
		$path = '';

		$error = self::careful(function () use ($report, $heads, $folder, &$path) {
			$definition = self::normal(json_decode($report['definition'], true));
			$this->checkPerson($report['user_id'], self::routes($definition));
			$result = $this->run($definition, self::MAX_ROWS);
			$format = $report['format'] === 'csv' ? 'csv' : 'xlsx';
			mkdir($folder, 0700);
			$path = $folder . DIRECTORY_SEPARATOR . self::fileName($report['name']) . '.' . $format;
			$this->$format($result, call_user_func($heads, $result['definition']), $path);
			$store = html_entity_decode((string) $this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
			$this->mail(
				$report['email'],
				$store . ': ' . $report['name'],
				'The report "' .
					preg_replace('/[\r\n]+/', ' ', $report['name']) .
					'" is attached. It has ' .
					count($result['rows']) .
					' of ' .
					$result['count'] .
					" lines.\n",
				'',
				$path
			);
		});

		if ($path !== '' && is_file($path)) {
			unlink($path);
		}

		if (is_dir($folder)) {
			rmdir($folder);
		}

		$this->db->query(
			'UPDATE ' .
				$this->table() .
				' SET ' .
				($error === '' ? "sent = '" . date('Y-m-d H:i:s') . "', " : '') .
				"problem = '" .
				$this->db->escape($error) .
				"' WHERE report_id = " .
				(int) $report['report_id']
		);
		$this->wasSent('report', $report['report_id'], $report['name'], $report['email'], $error);

		return $error;
	}

	public static function fileName($name) {
		$name = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-');

		return ($name === '' ? 'report' : substr($name, 0, 60)) . '-' . date('Y-m-d');
	}
}
