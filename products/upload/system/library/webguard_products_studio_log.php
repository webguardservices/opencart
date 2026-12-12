<?php
/**
 * Products Studio: what prices and stock were over time, whoever changed them, and prices planned ahead.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Products_Studio_Log extends Webguard_Products_Studio {
	const MOST = 500000;

	// Set while we ourselves send OpenCart's event on.
	public static $quiet = false;

	public static function sources() {
		return ['first', 'here', 'plan', 'form', 'order', 'outside'];
	}

	// ---- the log ----

	// Special prices and one-piece discounts of the shop's own customer group, as one line of text.
	private function offers($ids) {
		$out = [];

		foreach (['d' => 'product_discount', 's' => 'product_special'] as $mark => $table) {
			foreach (
				$this->db->query(
					'SELECT product_id, priority, price, date_start, date_end FROM `' .
						DB_PREFIX .
						$table .
						'` WHERE customer_group_id = ' .
						$this->group() .
						($mark === 'd' ? ' AND quantity = 1' : '') .
						' AND product_id IN (' .
						implode(',', $ids) .
						') ORDER BY product_id, priority, price, date_start'
				)->rows
				as $row
			) {
				$out[(int) $row['product_id']][] =
					$mark .
					'|' .
					(int) $row['priority'] .
					'|' .
					Webguard_Products_Studio_Money::plain($row['price'], 4) .
					'|' .
					$row['date_start'] .
					'|' .
					$row['date_end'];
			}
		}

		foreach ($out as $id => $list) {
			$out[$id] = implode(';', array_slice($list, 0, 30));
		}

		return $out;
	}

	// Writes down what is different from last time. $own: the request is ours. In other requests a transaction of ours could
	// end the one of somebody else.
	public function record($ids, $source, $user, $batch, $own = false) {
		$ids = $this->ids($ids);

		if (!$ids) {
			return 0;
		}

		$in = implode(',', $ids);
		$offers = $this->offers($ids);
		$known = [];
		$fresh = $moved = $same = [];

		foreach (
			$this->db->query(
				'SELECT product_id, price, offers, quantity, looked FROM ' .
					$this->table('now') .
					' WHERE product_id IN (' .
					$in .
					')'
			)->rows
			as $row
		) {
			$known[(int) $row['product_id']] = $row;
		}

		foreach (
			$this->db->query(
				'SELECT product_id, price, quantity FROM `' . DB_PREFIX . 'product` WHERE product_id IN (' . $in . ')'
			)->rows
			as $row
		) {
			$id = (int) $row['product_id'];
			$price = Webguard_Products_Studio_Money::plain($row['price'], 4);
			$quantity = (int) $row['quantity'];
			$offer = isset($offers[$id]) ? $offers[$id] : '';

			if (!isset($known[$id])) {
				$fresh[$id] = [$price, $offer, $quantity];
			} elseif (
				Webguard_Products_Studio_Money::plain($known[$id]['price'], 4) !== $price ||
				(int) $known[$id]['quantity'] !== $quantity ||
				$known[$id]['offers'] !== $offer
			) {
				$moved[$id] = [$price, $offer, $quantity, (int) $known[$id]['looked']];
			} else {
				$same[] = $id;
			}
		}

		$time = time();
		$line = function ($id, $v, $source) use ($time, $user, $batch) {
			return '(' .
				$id .
				', ' .
				$time .
				', ' .
				$v[0] .
				", '" .
				$this->db->escape($v[1]) .
				"', " .
				$v[2] .
				", '" .
				$this->db->escape($source) .
				"', " .
				(int) $user[0] .
				", '" .
				$this->db->escape($user[1]) .
				"', " .
				(int) $batch .
				', ' .
				(isset($v[3]) ? (int) $v[3] : 0) .
				')';
		};
		$head =
			'INSERT INTO ' .
			$this->table('log') .
			' (product_id, at, price, offers, quantity, source, user_id, username, batch_id, prev) VALUES ';

		foreach (array_chunk($fresh, 200, true) as $part) {
			$now = $log = [];

			foreach ($part as $id => $v) {
				$now[] =
					'(' . $id . ', ' . $v[0] . ", '" . $this->db->escape($v[1]) . "', " . $v[2] . ', ' . $time . ')';
				$log[] = $line($id, $v, 'first');
			}

			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->table('now') .
					' (product_id, price, offers, quantity, looked) VALUES ' .
					implode(', ', $now)
			);
			$this->db->query($head . implode(', ', $log));
		}

		if ($same) {
			$this->db->query(
				'UPDATE ' .
					$this->table('now') .
					' SET looked = ' .
					$time .
					' WHERE product_id IN (' .
					implode(',', $same) .
					')'
			);
		}

		if ($moved) {
			$log = [];

			if ($own) {
				$this->db->query('START TRANSACTION');
			}

			foreach ($moved as $id => $v) {
				$k = $known[$id];
				$this->db->query(
					'UPDATE ' .
						$this->table('now') .
						' SET price = ' .
						$v[0] .
						", offers = '" .
						$this->db->escape($v[1]) .
						"', quantity = " .
						$v[2] .
						', looked = ' .
						$time .
						' WHERE product_id = ' .
						$id .
						' AND price = ' .
						Webguard_Products_Studio_Money::plain($k['price'], 4) .
						' AND quantity = ' .
						(int) $k['quantity'] .
						" AND MD5(offers) = '" .
						md5($k['offers']) .
						"'"
				);

				if ($this->db->countAffected() === 1) {
					$log[] = $line($id, $v, $source);
				}
			}

			foreach (array_chunk($log, 200) as $part) {
				$this->db->query($head . implode(', ', $part));
			}

			if ($own) {
				$this->db->query('COMMIT');
			}
		}

		return count($fresh) + count($moved);
	}

	// A portion of the quiet comparison. Goes around the catalog again and again.
	public function look($limit) {
		$place = (int) $this->state('place', '0');
		$ids = [];

		foreach (
			$this->db->query(
				'SELECT product_id FROM `' .
					DB_PREFIX .
					'product` WHERE product_id > ' .
					$place .
					' ORDER BY product_id LIMIT ' .
					(int) $limit
			)->rows
			as $row
		) {
			$ids[] = (int) $row['product_id'];
		}

		$last = $ids ? end($ids) : 0;
		$full = count($ids) >= $limit;
		$this->record($ids, 'outside', [0, ''], 0, true);
		$this->clean($ids, $place, $full ? $last : 2147483647);
		$this->setState('place', $full ? $last : 0);

		if (!$full) {
			$this->setState('round', time());
		}

		return $full;
	}

	// Old lines go. The last line before the limit stays, because it says what the price was then.
	private function clean($ids, $from, $to) {
		$cut = time() - 86400 * max(30, (int) $this->setting('days', '365'));
		$log = $this->table('log');
		$between = 'product_id > ' . (int) $from . ' AND product_id <= ' . (int) $to;
		$this->db->query(
			'DELETE FROM ' .
				$this->table('now') .
				' WHERE ' .
				$between .
				($ids ? ' AND product_id NOT IN (' . implode(',', $ids) . ')' : '')
		);
		$this->db->query(
			'DELETE l FROM ' .
				$log .
				' l JOIN (SELECT product_id, MAX(at) AS m FROM ' .
				$log .
				' WHERE ' .
				$between .
				' AND at < ' .
				$cut .
				' GROUP BY product_id) x ON (x.product_id = l.product_id AND l.at < x.m)'
		);

		if ($to === 2147483647) {
			$batch = new Webguard_Products_Studio_Batch($this->registry);
			$batch->prune($cut);
			$n = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $log)->row['n'];

			if ($n > self::MOST) {
				$this->db->query('DELETE FROM ' . $log . ' ORDER BY log_id LIMIT ' . min(20000, $n - self::MOST));
			}
		}
	}

	// What a customer of the shop's own group pays at that moment, without tax. OpenCart's own order.
	public static function pays($price, $offers, $time) {
		$at = date('Y-m-d H:i:s', $time);
		$found = [];

		foreach ($offers === '' ? [] : explode(';', $offers) as $line) {
			$p = explode('|', $line);

			if (
				count($p) === 5 &&
				!isset($found[$p[0]]) &&
				($p[3] === '0000-00-00' || $p[3] . ' 00:00:00' < $at) &&
				($p[4] === '0000-00-00' || $p[4] . ' 00:00:00' > $at)
			) {
				$found[$p[0]] = $p[2];
			}
		}

		return Webguard_Products_Studio_Money::plain(
			isset($found['s']) ? $found['s'] : (isset($found['d']) ? $found['d'] : $price),
			4
		);
	}

	private function lines($id, $from) {
		$log = $this->table('log');
		$before = $this->db->query(
			'SELECT * FROM ' .
				$log .
				' WHERE product_id = ' .
				(int) $id .
				' AND at <= ' .
				(int) $from .
				' ORDER BY at DESC, log_id DESC LIMIT 1'
		)->rows;

		return array_merge(
			$before,
			$this->db->query(
				'SELECT * FROM ' .
					$log .
					' WHERE product_id = ' .
					(int) $id .
					' AND at > ' .
					(int) $from .
					' ORDER BY at, log_id LIMIT 5000'
			)->rows
		);
	}

	// The log began anew when the module was installed again.
	private function began() {
		return (int) $this->state('began', '0');
	}

	// The lowest price, and since when it is known.
	public function lowest($id, $now, $days = 30) {
		$from = max($now - 86400 * $days, $this->began());
		$lines = $this->lines($id, $from);

		if (!$lines) {
			return null;
		}

		$since = max($from, (int) $lines[0]['at']);
		$best = $maybe = null;
		$when = 0;

		foreach ($lines as $i => $line) {
			$start = max($from, (int) $line['at']);
			$end = isset($lines[$i + 1]) ? (int) $lines[$i + 1]['at'] : $now;
			// Until when this is known to have stood. After that it was something else at some time.
			$stood = isset($lines[$i + 1]) ? (int) $lines[$i + 1]['prev'] : $now;
			$moments = [$start];

			// Special prices begin and end at midnight without anybody changing anything.
			foreach ($line['offers'] === '' ? [] : explode(';', $line['offers']) as $offer) {
				foreach (array_slice(explode('|', $offer), 3) as $date) {
					$t = $date === '0000-00-00' ? 0 : (int) strtotime($date . ' 00:00:00') + 1;

					if ($t > $start && $t <= $end) {
						$moments[] = $t;
					}
				}
			}

			foreach ($end > $start || $i === count($lines) - 1 ? $moments : [] as $t) {
				$units = Webguard_Products_Studio_Money::units(self::pays($line['price'], $line['offers'], $t));

				if ($t > $start && $t > $stood) {
					$maybe = $maybe === null || $units < $maybe ? $units : $maybe;
					continue;
				}

				if ($best === null || $units < $best) {
					$best = $units;
					$when = $t;
				}
			}
		}

		$full = $now - $since >= 86400 * $days - 1;

		return $best === null
			? null
			: [
				'price' => $full
					? Webguard_Products_Studio_Money::show(Webguard_Products_Studio_Money::price($best), 2)
					: null,
				'could' => $full && $maybe !== null && $maybe < $best,
				'when' => $this->day(date('Y-m-d', $when)),
				'since' => $this->day(date('Y-m-d', $since)),
				'days' => max(1, (int) floor(($now - $since) / 86400)),
				'full' => $full
			];
	}

	// Price and stock at even steps, for the lines of the chart.
	public function series($id, $now, $days) {
		$from = $now - 86400 * $days;
		$lines = $this->lines($id, max($from, $this->began()));

		if (!$lines) {
			return [];
		}

		$start = max($from, $this->began(), (int) $lines[0]['at']);
		$out = [];
		$steps = 60;
		$at = 0;

		for ($i = 0; $i <= $steps; $i++) {
			$t = $start + (int) round((($now - $start) * $i) / $steps);

			while (isset($lines[$at + 1]) && (int) $lines[$at + 1]['at'] <= $t) {
				$at++;
			}

			$out[] = [
				date(
					$now - $start > 86400 * 3
						? $this->format()
						: ($now - $start > 7200
							? $this->format() . ' H:i'
							: 'H:i:s'),
					$t
				),
				Webguard_Products_Studio_Money::show(self::pays($lines[$at]['price'], $lines[$at]['offers'], $t), 2),
				(int) $lines[$at]['quantity'],
				$this->when($t)
			];
		}

		return $out;
	}

	// Lines of the log with what was there before, the newest first.
	public function feed($product, $source, $before) {
		$log = $this->table('log');
		$where = $product ? 'l.product_id = ' . (int) $product : "l.source <> 'first'";

		if (in_array($source, self::sources(), true)) {
			$where .= " AND l.source = '" . $source . "'";
		}

		if ($before) {
			$where .= ' AND l.log_id < ' . (int) $before;
		}

		$rows = $this->db->query('SELECT l.* FROM ' . $log . ' l WHERE ' . $where . ' ORDER BY l.log_id DESC LIMIT 50')
			->rows;
		$ids = $out = [];

		foreach ($rows as $row) {
			$ids[] = (int) $row['product_id'];
		}

		$batch = new Webguard_Products_Studio_Batch($this->registry);
		$names = $batch->titles(array_values(array_unique($ids)));

		foreach ($rows as $row) {
			$was = $this->db->query(
				'SELECT price, offers, quantity FROM ' .
					$log .
					' WHERE product_id = ' .
					(int) $row['product_id'] .
					' AND log_id < ' .
					(int) $row['log_id'] .
					' ORDER BY log_id DESC LIMIT 1'
			)->row;
			$id = (int) $row['product_id'];
			$one = [
				'log' => (int) $row['log_id'],
				'id' => $id,
				'name' => isset($names[$id]) ? $names[$id][0] : '#' . $id,
				'made' => $this->when($row['at']),
				'prev' => $this->when($row['prev']),
				'source' => $row['source'],
				'user' => self::text($row['username']),
				'batch' => (int) $row['batch_id'],
				'price' => Webguard_Products_Studio_Money::show(
					Webguard_Products_Studio_Money::plain($row['price'], 4),
					2
				),
				'quantity' => (int) $row['quantity'],
				'special' => $this->spell($row['offers']),
				'was' => null
			];

			if ($was) {
				$one['was'] = [
					'price' => Webguard_Products_Studio_Money::show(
						Webguard_Products_Studio_Money::plain($was['price'], 4),
						2
					),
					'quantity' => (int) $was['quantity'],
					'special' => $this->spell($was['offers'])
				];
			}

			$out[] = $one;
		}

		return $out;
	}

	private function spell($offers) {
		$out = [];

		foreach ($offers === '' ? [] : explode(';', $offers) as $line) {
			$p = explode('|', $line);

			if (count($p) === 5) {
				$out[] =
					Webguard_Products_Studio_Money::show($p[2], 2) .
					($p[3] === '0000-00-00' && $p[4] === '0000-00-00'
						? ''
						: ' (' . $this->day($p[3]) . ' - ' . $this->day($p[4]) . ')');
			}
		}

		return implode(', ', $out);
	}

	// ---- plans ----

	// A time on the store's own clock. An hour that does not exist goes forward, one that comes twice is the second.
	public static function moment($text) {
		if (
			!is_string($text) ||
			!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})[T ]([0-9]{2}):([0-9]{2})$/D', $text, $m) ||
			!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ||
			(int) $m[4] > 23 ||
			(int) $m[5] > 59 ||
			(int) $m[1] < 2020 ||
			(int) $m[1] > 2037
		) {
			return 0;
		}

		return (int) mktime((int) $m[4], (int) $m[5], 0, (int) $m[2], (int) $m[3], (int) $m[1]);
	}

	// Plans that want the same products at the same time: array(plan_id, name, number of products).
	private function clash($products, $start, $end, $without) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT p.plan_id, p.name, p.start_at, p.end_at, COUNT(*) AS n, MIN(i.product_id) AS one FROM ' .
					$this->table('planned') .
					' i JOIN ' .
					$this->table('plan') .
					' p ON (p.plan_id = i.plan_id) JOIN (' .
					$products .
					') x ON (x.product_id = i.product_id) WHERE p.plan_id <> ' .
					(int) $without .
					" AND p.state IN ('waits', 'starts', 'on', 'ends') AND (" .
					(int) $end .
					' = 0 OR p.start_at < ' .
					(int) $end .
					') AND (p.end_at = 0 OR p.end_at > ' .
					(int) $start .
					') GROUP BY p.plan_id, p.name, p.start_at, p.end_at LIMIT 20'
			)->rows
			as $row
		) {
			$out[] = ['plan' => (int) $row['plan_id'], 'name' => self::text($row['name']), 'n' => (int) $row['n']];
		}

		return $out;
	}

	public function clashes($batch, $start, $end) {
		return $this->clash(
			'SELECT DISTINCT product_id FROM ' .
				$this->table('item') .
				' WHERE batch_id = ' .
				(int) $batch .
				" AND field = 'price' AND state = 0",
			$start,
			$end,
			0
		);
	}

	// Takes the price changes of a set that was looked at. Nothing is written to the store yet.
	public function plan($batch, $name, $start, $end, $user) {
		$this->db->query(
			'INSERT INTO ' .
				$this->table('plan') .
				" SET name = '" .
				$this->db->escape($name) .
				"', start_at = " .
				(int) $start .
				', end_at = ' .
				(int) $end .
				", state = 'new', user_id = " .
				(int) $user[0] .
				", username = '" .
				$this->db->escape($user[1]) .
				"', made = " .
				time() .
				", start_batch = 0, end_batch = 0, note = ''"
		);
		$plan = (int) $this->db->getLastId();
		$this->db->query(
			'INSERT IGNORE INTO ' .
				$this->table('planned') .
				' (plan_id, product_id, old_price, new_price) SELECT ' .
				$plan .
				', product_id, CAST(CONVERT(old_text USING utf8mb4) AS DECIMAL(15,4)), CAST(CONVERT(new_text USING utf8mb4) AS DECIMAL(15,4)) FROM ' .
				$this->table('item') .
				' WHERE batch_id = ' .
				(int) $batch .
				" AND field = 'price' AND state = 0"
		);
		// Only now can it begin.
		$this->planState($plan, 'new', 'waits', '');
		$this->wake($start);

		return $plan;
	}

	public function getPlan($id) {
		return $this->db->query('SELECT * FROM ' . $this->table('plan') . ' WHERE plan_id = ' . (int) $id)->row;
	}

	public function plans() {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->table('plan') .
					" WHERE state <> 'new' ORDER BY state IN ('waits', 'starts', 'on', 'ends') DESC, start_at DESC, plan_id DESC LIMIT 200"
			)->rows
			as $row
		) {
			$id = (int) $row['plan_id'];
			$n = $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->table('planned') . ' WHERE plan_id = ' . $id)
				->row;
			$one = [
				'id' => $id,
				'name' => self::text($row['name']),
				'start' => date('Y-m-d H:i', (int) $row['start_at']),
				'end' => (int) $row['end_at'] ? date('Y-m-d H:i', (int) $row['end_at']) : '',
				'starts' => $this->when($row['start_at']),
				'ends' => $this->when($row['end_at']),
				'state' => $row['state'],
				'user' => self::text($row['username']),
				'note' => $row['note'],
				'products' => (int) $n['n'],
				'start_batch' => (int) $row['start_batch'],
				'end_batch' => (int) $row['end_batch'],
				'clash' => [],
				'set' => null,
				'back' => null
			];

			if (in_array($row['state'], ['waits', 'starts', 'on', 'ends'], true)) {
				$one['clash'] = $this->clash(
					'SELECT product_id FROM ' . $this->table('planned') . ' WHERE plan_id = ' . $id,
					(int) $row['start_at'],
					(int) $row['end_at'],
					$id
				);
			}

			foreach (['set' => 'start_batch', 'back' => 'end_batch'] as $name => $column) {
				if ((int) $row[$column]) {
					$s = $this->db->query(
						'SELECT SUM(state IN (1, 3)) AS done, SUM(state IN (2, 5)) AS kept FROM ' .
							$this->table('item') .
							' WHERE batch_id = ' .
							(int) $row[$column]
					)->row;
					$one[$name] = [(int) $s['done'], (int) $s['kept']];
				}
			}

			$out[] = $one;
		}

		return $out;
	}

	public function planItems($id, $page) {
		$rows = $this->db->query(
			'SELECT i.*, p.price FROM ' .
				$this->table('planned') .
				' i LEFT JOIN `' .
				DB_PREFIX .
				'product` p ON (p.product_id = i.product_id) WHERE i.plan_id = ' .
				(int) $id .
				' ORDER BY i.product_id LIMIT ' .
				max(0, (int) $page) * 100 .
				', 100'
		)->rows;
		$ids = $out = [];

		foreach ($rows as $row) {
			$ids[] = (int) $row['product_id'];
		}

		$batch = new Webguard_Products_Studio_Batch($this->registry);
		$names = $batch->titles($ids);

		foreach ($rows as $row) {
			$id2 = (int) $row['product_id'];
			$show = function ($v) {
				return $v === null
					? ''
					: Webguard_Products_Studio_Money::show(Webguard_Products_Studio_Money::plain($v, 4), 2);
			};
			$out[] = [
				'id' => $id2,
				'name' => isset($names[$id2]) ? $names[$id2][0] : '#' . $id2,
				'old' => $show($row['old_price']),
				'new' => $show($row['new_price']),
				'now' => $show($row['price'])
			];
		}

		return $out;
	}

	public function movePlan($id, $name, $start, $end) {
		$this->db->query(
			'UPDATE ' .
				$this->table('plan') .
				" SET name = '" .
				$this->db->escape($name) .
				"', start_at = " .
				(int) $start .
				', end_at = ' .
				(int) $end .
				", note = '' WHERE plan_id = " .
				(int) $id .
				" AND state = 'waits'"
		);
		$this->wake($start);
	}

	public function dropPlan($id) {
		$this->db->query(
			'DELETE FROM ' .
				$this->table('plan') .
				' WHERE plan_id = ' .
				(int) $id .
				" AND state IN ('waits', 'missed', 'done')"
		);

		if ($this->db->countAffected() < 1) {
			return false;
		}

		$this->db->query('DELETE FROM ' . $this->table('planned') . ' WHERE plan_id = ' . (int) $id);

		return true;
	}

	public function endPlan($id) {
		$this->db->query(
			'UPDATE ' .
				$this->table('plan') .
				' SET end_at = ' .
				time() .
				' WHERE plan_id = ' .
				(int) $id .
				" AND state = 'on'"
		);
		$this->wake(time());
	}

	// When the shop has to look again.
	public function wake($time) {
		$time = max(1, (int) $time);
		$at = "store_id = 0 AND code = '" . self::CODE . "' AND `key` = '" . self::CODE . "_next'";
		$this->db->query(
			'UPDATE `' .
				DB_PREFIX .
				"setting` SET value = '" .
				$time .
				"' WHERE " .
				$at .
				' AND CAST(value AS UNSIGNED) > ' .
				$time
		);

		if (!$this->db->query('SELECT setting_id FROM `' . DB_PREFIX . 'setting` WHERE ' . $at . ' LIMIT 1')->row) {
			$this->keep('next', (string) $time);
		}
	}

	private function starting($row, $now) {
		$id = (int) $row['plan_id'];

		// Nobody came by in the whole time.
		if ((int) $row['end_at'] && (int) $row['end_at'] <= $now) {
			$this->planState($id, 'waits', 'missed', '');

			return;
		}

		$user = $this->db->query('SELECT status FROM `' . DB_PREFIX . 'user` WHERE user_id = ' . (int) $row['user_id'])
			->row;
		$note = !$user || !$user['status'] ? 'user' : '';

		if ($note !== '') {
			$this->db->query('UPDATE ' . $this->table('plan') . " SET note = '" . $note . "' WHERE plan_id = " . $id);

			return;
		}

		if ($this->planState($id, 'waits', 'starts', '')) {
			$this->planBatch(
				$row,
				'start_batch',
				"SELECT %d, product_id, 'price', 0, CAST(old_price AS CHAR), CAST(new_price AS CHAR), '', 0, '', 0, 0, 0, 0, 0 FROM " .
					$this->table('planned') .
					' WHERE plan_id = ' .
					$id
			);
		}
	}

	private function ending($row) {
		$id = (int) $row['plan_id'];

		// Only prices that this plan set, and only where they still stand.
		if ($this->planState($id, 'on', 'ends', '')) {
			$this->planBatch(
				$row,
				'end_batch',
				"SELECT %d, product_id, field, lang, new_text, old_text, '', 0, '', 0, 0, 0, item_id, 0 FROM " .
					$this->table('item') .
					' WHERE batch_id = ' .
					(int) $row['start_batch'] .
					' AND state = 1'
			);
		}
	}

	private function planState($id, $from, $to, $note) {
		$this->db->query(
			'UPDATE ' .
				$this->table('plan') .
				" SET state = '" .
				$to .
				"', note = '" .
				$note .
				"' WHERE plan_id = " .
				(int) $id .
				" AND state = '" .
				$from .
				"'"
		);

		return $this->db->countAffected() === 1;
	}

	private function planBatch($row, $column, $select) {
		$batch = new Webguard_Products_Studio_Batch($this->registry);
		$id = $batch->begin(
			'plan',
			self::text($row['name']),
			['plan' => (int) $row['plan_id']],
			[(int) $row['user_id'], $row['username']]
		);
		$this->db->query(
			'UPDATE ' .
				$this->table('plan') .
				' SET ' .
				$column .
				' = ' .
				$id .
				' WHERE plan_id = ' .
				(int) $row['plan_id']
		);
		$this->db->query(
			'INSERT INTO ' .
				$this->table('item') .
				' (batch_id, product_id, field, lang, old_text, new_text, now_text, flags, note, state, user_id, made, ref, delta) ' .
				sprintf($select, $id)
		);
		$this->db->query('UPDATE ' . $this->table('change') . " SET state = 'running' WHERE batch_id = " . $id);
	}

	// Begins and ends what is due, a portion at a time. Returns true when there is more to do now.
	public function runPlans($now, $limit) {
		if (!$this->lock('plan')) {
			return false;
		}

		$more = false;

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->table('plan') .
					" WHERE (state = 'waits' AND start_at <= " .
					(int) $now .
					") OR state IN ('starts', 'ends') OR (state = 'on' AND end_at > 0 AND end_at <= " .
					(int) $now .
					") ORDER BY state = 'on' DESC, state = 'ends' DESC, note <> '', start_at LIMIT 50"
			)->rows
			as $row
		) {
			if ($row['state'] === 'waits') {
				$this->starting($row, $now);
			} elseif ($row['state'] === 'on') {
				$this->ending($row);
			}

			$was = $row['state'];
			$row = $this->getPlan($row['plan_id']);

			// Putting a large set together is a portion of its own.
			if (
				$was !== $row['state'] &&
				(int) $this->db->query(
					'SELECT COUNT(*) AS n FROM ' . $this->table('planned') . ' WHERE plan_id = ' . (int) $row['plan_id']
				)->row['n'] > 2000
			) {
				$more = true;
				break;
			}

			if ($row['state'] !== 'starts' && $row['state'] !== 'ends') {
				continue;
			}

			$id = (int) ($row['state'] === 'starts' ? $row['start_batch'] : $row['end_batch']);
			$batch = new Webguard_Products_Studio_Batch($this->registry);

			$set = $id ? $batch->get($id) : [];

			// Cut off while the set was put together: from the beginning.
			if (!$id || ($set && $set['state'] === 'new')) {
				$batch->drop($id);
				$this->planState($row['plan_id'], $row['state'], $row['state'] === 'starts' ? 'waits' : 'on', '');
				$more = true;
				continue;
			}

			$batch->run($id, true, [(int) $row['user_id'], $row['username']], $limit, true);
			$set = $batch->get($id);

			if (!$set || $set['state'] === 'done') {
				$this->planState(
					$row['plan_id'],
					$row['state'],
					$row['state'] === 'starts' && (int) $row['end_at'] ? 'on' : 'done',
					''
				);
			} else {
				$more = true;
			}
		}

		$this->unlock('plan');

		return $more;
	}

	// ---- called by the shop ----

	// True when this request is the one that does the next portion.
	public function claim($now) {
		$next = (int) $this->setting('next', '0');

		// It is never more than a minute ahead. More means that the clock was moved back, or a plan is far away.
		if (!$next || ($next > $now && $next <= $now + 120)) {
			return false;
		}

		$this->db->query(
			'UPDATE `' .
				DB_PREFIX .
				"setting` SET value = '" .
				($now + 60) .
				"' WHERE store_id = 0 AND code = '" .
				self::CODE .
				"' AND `key` = '" .
				self::CODE .
				"_next' AND value = '" .
				$next .
				"'"
		);

		return $this->db->countAffected() > 0;
	}

	// One portion of everything. Never lets anything out.
	public function work($plans = 60, $look = 200) {
		return (bool) self::quietly(function () use ($plans, $look) {
			$this->db->query('SET NAMES utf8mb4');
			$this->upgrade();
			$more = $this->runPlans(time(), $plans);
			$this->look($look);

			if ($more) {
				$this->wake(time() + 2);
			}

			return $more;
		});
	}
}
