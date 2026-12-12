<?php
/**
 * Mail Studio: a small copy of who ordered and who is a customer, so that a large store is not read whole for each question.
 * It holds no address and no name, only a keyed mark of the address and the order's state, total, day and country.
 * Before it is used it is compared with the store in pieces of 1,000, and only pieces that changed are read again.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Known {
	const BLOCK = 1000;
	const MANY = 10; // pieces read in one go while everything is read
	const FEW = 5; // up to this many changed pieces only the people in them are counted again

	private static $at = 0.0;

	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// ---- marks ----

	// The mark of the address in this column, in SQL.
	public function mark($column) {
		return "UNHEX(MD5(CONCAT('" . $this->core->salt() . "', CONVERT(LOWER(TRIM(" . $column . ')) USING utf8mb4))))';
	}

	// The same for addresses that are small letters already.
	public function markLow($column) {
		return "UNHEX(MD5(CONCAT('" . $this->core->salt() . "', " . $column . ')))';
	}

	// A list of marks for SQL.
	public function marks($emails) {
		$out = [];

		foreach ($emails as $email) {
			$out[] = "X'" . md5($this->core->salt() . Webguard_Mail_Studio::low($email)) . "'";
		}

		return $out ? implode(',', $out) : "X'00'";
	}

	// ---- keeping up ----

	private function kinds() {
		$order = $this->core->own('order');
		$customer = $this->core->own('customer');

		return [
			'o' => [
				'live' => $order,
				'id' => 'order_id',
				'own' => $this->core->table('order'),
				'sum' =>
					"CONCAT_WS(',', order_id, order_status_id, total, date_added, email, shipping_country_id, payment_country_id)",
				'fill' =>
					'(order_id, mark, state, total, at, country) SELECT order_id, ' .
					$this->mark('email') .
					', order_status_id, total, date_added, IF(shipping_country_id > 0, shipping_country_id, payment_country_id) FROM ' .
					$order
			],
			'c' => [
				'live' => $customer,
				'id' => 'customer_id',
				'own' => $this->core->table('customer'),
				'sum' => "CONCAT_WS(',', customer_id, email, newsletter, status)",
				'fill' =>
					'(customer_id, mark, news, active) SELECT customer_id, ' .
					$this->mark('email') .
					', newsletter > 0, status > 0 FROM ' .
					$customer
			]
		];
	}

	// Null when all is as in the store now, or how many percent are read. $age: how many seconds old an earlier look may be.
	public function look($seconds = 6, $age = 0) {
		if (microtime(true) - self::$at < 2) {
			return null;
		}

		$good = $this->core->stateIds('bought');
		$kept = $this->core->data('known', []);

		if ($age && !empty($kept['done']) && abs(time() - (int) $kept['at']) < $age && $kept['good'] === $good) {
			return null;
		}

		$lock = "'wgknown_" . md5(DB_DATABASE . '|' . DB_PREFIX) . "'";
		$got = $this->db->query('SELECT GET_LOCK(' . $lock . ', 8) AS ok')->row['ok'];

		if ($got !== null && (int) $got !== 1) {
			return isset($kept['share']) ? min(99, (int) $kept['share']) : 0;
		}

		try {
			return $this->read(microtime(true) + $seconds, $good);
		} finally {
			if ($got !== null) {
				$this->db->query('SELECT RELEASE_LOCK(' . $lock . ')');
			}
		}
	}

	private function read($end, $good) {
		$kept = $this->core->data('known', []);
		$salt = md5($this->core->salt());
		$todo = [];
		$all = 0;

		// Marks made with another secret find nobody.
		if (!isset($kept['salt']) || $kept['salt'] !== $salt) {
			foreach (['order', 'customer', 'buyer', 'block'] as $name) {
				$this->db->query('DELETE FROM ' . $this->core->table($name));
			}

			$this->db->query('UPDATE ' . $this->core->table('subscriber') . " SET hash = ''");
			$kept = [];
		}

		$this->db->query(
			'UPDATE ' . $this->core->table('subscriber') . ' SET hash = ' . $this->markLow('email') . " WHERE hash = ''"
		);

		foreach ($this->kinds() as $kind => $about) {
			$have = $now = [];

			foreach (
				$this->db->query(
					'SELECT block, sum FROM ' . $this->core->table('block') . " WHERE kind = '" . $kind . "'"
				)->rows
				as $row
			) {
				$have[(int) $row['block']] = (string) $row['sum'];
			}

			foreach (
				$this->db->query(
					'SELECT ' .
						$about['id'] .
						' DIV ' .
						self::BLOCK .
						' AS block, COUNT(*) AS n, SUM(CRC32(' .
						$about['sum'] .
						')) AS s FROM ' .
						$about['live'] .
						' GROUP BY 1'
				)->rows
				as $row
			) {
				$now[(int) $row['block']] = $row['n'] . ':' . $row['s'];
			}

			$all += count($now);

			foreach ($now + array_fill_keys(array_keys($have), '') as $block => $sum) {
				if (!isset($have[$block]) || $have[$block] !== $sum) {
					$todo[] = [$kind, $block, $sum];
				}
			}
		}

		// Many pieces: everybody is counted again at the end. Until then the numbers are not used.
		$whole = empty($kept['done']) || $good !== $kept['good'] || count($todo) > self::FEW;

		if ($whole && !empty($kept['done'])) {
			$this->core->keep('known', ['done' => 0, 'good' => '', 'at' => 0, 'share' => 0, 'salt' => $salt]);
		}

		// Everything is read in larger parts, a few changed pieces each on their own.
		$parts = [];

		foreach ($todo as $one) {
			$last = count($parts) - 1;

			if (
				$whole &&
				$last >= 0 &&
				count($parts[$last]) < self::MANY &&
				$parts[$last][0][0] === $one[0] &&
				end($parts[$last])[1] + 1 === $one[1]
			) {
				$parts[$last][] = $one;
			} else {
				$parts[] = [$one];
			}
		}

		$did = 0;

		foreach ($parts as $i => $part) {
			if (microtime(true) >= $end) {
				$share = (int) max(0, min(99, floor((100 * ($all - (count($todo) - $did))) / max(1, $all))));
				$this->core->keep('known', ['done' => 0, 'good' => '', 'at' => 0, 'share' => $share, 'salt' => $salt]);

				return $share;
			}

			$this->piece($part, $whole, $good);
			$did += count($part);
		}

		if ($whole) {
			$this->db->query('START TRANSACTION');
			$this->db->query('DELETE FROM ' . $this->core->table('buyer'));
			$this->people('', $good);
			$this->db->query('COMMIT');
		}

		$this->core->keep('known', ['done' => 1, 'good' => $good, 'at' => time(), 'share' => 100, 'salt' => $salt]);
		self::$at = microtime(true);

		return null;
	}

	// Pieces that lie side by side, all of them or nothing.
	private function piece($part, $whole, $good) {
		$kinds = $this->kinds();
		$about = $kinds[$part[0][0]];
		$first = (int) $part[0][1];
		$last = (int) $part[count($part) - 1][1];
		$range = $about['id'] . ' BETWEEN ' . $first * self::BLOCK . ' AND ' . ($last * self::BLOCK + self::BLOCK - 1);
		$marks = [];
		$this->db->query('START TRANSACTION');

		foreach ([0, 1] as $round) {
			foreach (
				$whole
					? []
					: $this->db->query('SELECT DISTINCT HEX(mark) AS m FROM ' . $about['own'] . ' WHERE ' . $range)
						->rows
				as $row
			) {
				$marks[$row['m']] = "X'" . $row['m'] . "'";
			}

			if ($round === 0) {
				$this->db->query('DELETE FROM ' . $about['own'] . ' WHERE ' . $range);
				$this->db->query(
					'DELETE FROM ' .
						$this->core->table('block') .
						" WHERE kind = '" .
						$part[0][0] .
						"' AND block BETWEEN " .
						$first .
						' AND ' .
						$last
				);
				$this->db->query('INSERT INTO ' . $about['own'] . ' ' . $about['fill'] . ' WHERE ' . $range);

				foreach ($part as $one) {
					if ($one[2] !== '') {
						$this->db->query(
							'INSERT INTO ' .
								$this->core->table('block') .
								" SET kind = '" .
								$one[0] .
								"', block = " .
								(int) $one[1] .
								", sum = '" .
								$this->db->escape($one[2]) .
								"'"
						);
					}
				}
			}
		}

		if ($marks) {
			$this->db->query(
				'DELETE FROM ' . $this->core->table('buyer') . ' WHERE mark IN (' . implode(',', $marks) . ')'
			);
			$this->people(' WHERE mark IN (' . implode(',', $marks) . ')', $good);
		}

		$this->db->query('COMMIT');
	}

	// One row for each person: the last order, what counts as bought, and the customer accounts.
	private function people($where, $good) {
		$order = $this->core->table('order');
		$this->db->query(
			'INSERT INTO ' .
				$this->core->table('buyer') .
				' (mark, last, last_state, bought, spent, bought_at) SELECT g.mark, g.last, l.state, g.bought, g.spent, g.bought_at FROM (SELECT mark, MAX(order_id) AS last, SUM(state IN (' .
				$good .
				')) AS bought, SUM(IF(state IN (' .
				$good .
				'), total, 0)) AS spent, MAX(IF(state IN (' .
				$good .
				'), at, NULL)) AS bought_at FROM ' .
				$order .
				($where !== '' ? $where . ' AND' : ' WHERE') .
				' state > 0 GROUP BY mark) g JOIN ' .
				$order .
				' l ON (l.order_id = g.last)'
		);
		$this->db->query(
			'INSERT INTO ' .
				$this->core->table('buyer') .
				' (mark, acct, acct_on, news) SELECT mark, COUNT(*), MAX(active), MAX(news) FROM ' .
				$this->core->table('customer') .
				$where .
				' GROUP BY mark ON DUPLICATE KEY UPDATE acct = VALUES(acct), acct_on = VALUES(acct_on), news = VALUES(news)'
		);
	}

	// Whether the copy can be used at all.
	public function ready() {
		$kept = $this->core->data('known', []);

		return !empty($kept['done']) && isset($kept['salt']) && $kept['salt'] === md5($this->core->salt());
	}

	// ---- orders and customers of some addresses, read from the store itself ----

	// The copy only says where to look. The newest orders and customers of the store are looked through on their own.
	public function ids($kind, $emails) {
		$kinds = $this->kinds();
		$about = $kinds[$kind];
		$out = $in = [];

		foreach (
			$this->db->query(
				'SELECT ' .
					$about['id'] .
					' AS id FROM ' .
					$about['own'] .
					' WHERE mark IN (' .
					$this->marks($emails) .
					') ORDER BY 1 DESC LIMIT 20000'
			)->rows
			as $row
		) {
			$out[(int) $row['id']] = (int) $row['id'];
		}

		$last = (int) $this->db->query('SELECT COALESCE(MAX(' . $about['id'] . '), 0) AS n FROM ' . $about['own'])->row[
			'n'
		];

		foreach ($emails as $email) {
			$in[] = "'" . $this->db->escape($email) . "'";
		}

		if ($in) {
			foreach (
				$this->db->query(
					'SELECT ' .
						$about['id'] .
						' AS id FROM ' .
						$about['live'] .
						' WHERE ' .
						$about['id'] .
						' > ' .
						max(0, $last - self::BLOCK) .
						' AND LOWER(TRIM(email)) IN (' .
						implode(',', $in) .
						') LIMIT 5000'
				)->rows
				as $row
			) {
				$out[(int) $row['id']] = (int) $row['id'];
			}
		}

		return $out ? implode(',', $out) : '0';
	}
}
