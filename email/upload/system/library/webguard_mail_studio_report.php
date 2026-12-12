<?php
/**
 * Mail Studio: what went out, what came back, what goes out next. Each number has its list, read by the same rule.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Report {
	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// ---- mails ----

	// The condition behind a number. $what: sent, failed, unsure, waiting, left or '' for everything that was tried.
	private function which($what, $days, $more) {
		$now = time();
		$out = 's.test = ' . (empty($more['test']) ? 0 : 1);

		if ($what === 'waiting') {
			$out .= " AND s.status IN ('waiting', 'going')";
		} else {
			$out .= in_array($what, ['sent', 'failed', 'unsure', 'left'], true)
				? " AND s.status = '" . $what . "'"
				: " AND s.status IN ('sent', 'failed', 'unsure', 'going')";
			$out .= $days ? ' AND s.`at` > ' . ($now - $days * 86400) : '';
		}

		foreach (['campaign' => 'campaign_id', 'flow' => 'flow_id', 'person' => 'subscriber_id'] as $key => $column) {
			$out .= !empty($more[$key]) ? ' AND s.' . $column . ' = ' . (int) $more[$key] : '';
		}

		return $out . (isset($more['step']) && $more['step'] >= 0 ? ' AND s.step = ' . (int) $more['step'] : '');
	}

	public function counts($days) {
		$out = ['sent' => 0, 'failed' => 0, 'unsure' => 0, 'left' => 0, 'waiting' => 0];

		foreach (
			$this->db->query(
				'SELECT s.status, COUNT(*) AS n FROM ' .
					$this->core->table('send') .
					' s WHERE s.test = 0 AND s.`at` > ' .
					(time() - $days * 86400) .
					" AND s.status IN ('sent', 'failed', 'unsure', 'left') GROUP BY s.status"
			)->rows
			as $row
		) {
			$out[$row['status']] = (int) $row['n'];
		}

		$out['waiting'] = (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM ' .
				$this->core->table('send') .
				" s WHERE s.test = 0 AND s.status IN ('waiting', 'going')"
		)->row['n'];

		return $out;
	}

	// The days of the chart, the last one is today.
	public function days($days) {
		$from = strtotime(date('Y-m-d') . ' 00:00:00') - ($days - 1) * 86400 - 7200;
		$found = [];

		foreach (
			$this->db->query(
				'SELECT s.`at` DIV 3600 AS h, COUNT(*) AS n FROM ' .
					$this->core->table('send') .
					" s WHERE s.test = 0 AND s.status = 'sent' AND s.`at` > " .
					$from .
					' GROUP BY 1'
			)->rows
			as $row
		) {
			$day = date('Y-m-d', (int) $row['h'] * 3600 + 1800);
			$found[$day] = (isset($found[$day]) ? $found[$day] : 0) + (int) $row['n'];
		}

		$out = [];

		for ($i = $days - 1; $i >= 0; $i--) {
			$day = date('Y-m-d', strtotime('-' . $i . ' days', strtotime(date('Y-m-d') . ' 12:00:00')));
			$out[] = ['day' => $day, 'value' => isset($found[$day]) ? $found[$day] : 0];
		}

		return $out;
	}

	public function mails($what, $days, $more, $page, $size) {
		$where = $this->which($what, $days, $more);
		$flows = new Webguard_Mail_Studio_Flows($this->registry);
		$out = [];

		foreach (
			$this->db->query(
				'SELECT s.*, c.name AS campaign, c.subject AS csubject, u.email AS now_email FROM ' .
					$this->core->table('send') .
					' s LEFT JOIN ' .
					$this->core->table('campaign') .
					' c ON (c.campaign_id = s.campaign_id) LEFT JOIN ' .
					$this->core->table('subscriber') .
					' u ON (u.subscriber_id = s.subscriber_id) WHERE ' .
					$where .
					' ORDER BY ' .
					($what === 'waiting' ? 's.send_id' : 's.`at` DESC, s.send_id DESC') .
					' LIMIT ' .
					max(0, (int) $page) * $size .
					', ' .
					(int) $size
			)->rows
			as $row
		) {
			$flow = (int) $row['flow_id'] ? $flows->byId($row['flow_id']) : null;
			$out[] = [
				'id' => (int) $row['send_id'],
				'person' => (int) $row['subscriber_id'],
				'email' => $row['email'] !== '' ? $row['email'] : (string) $row['now_email'],
				'subject' => Webguard_Mail_Studio::unpack(
					$row['subject'] !== '' ? $row['subject'] : (string) $row['csubject']
				),
				'status' => $row['status'],
				'answer' => $row['answer'],
				'problem' => Webguard_Mail_Studio::text($row['problem']),
				'at' => (int) $row['at'],
				'next' => (int) $row['next'],
				'tries' => (int) $row['tries'],
				'flow' => $flow ? $flow['kind'] : '',
				'step' => (int) $row['step'],
				'name' => Webguard_Mail_Studio::unpack((string) $row['campaign']),
				'coupon' => $row['coupon'],
				'test' => (bool) (int) $row['test']
			];
		}

		return [
			'rows' => $out,
			'count' => (int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' . $this->core->table('send') . ' s WHERE ' . $where
			)->row['n']
		];
	}

	// ---- money ----

	// Orders that count as bought, placed within N days after an email that was sent, by the person it went to. It says when,
	// not why. An order is shown once, with the latest email before it.
	public function orders($days, $more = []) {
		$within = $this->core->within();
		$now = time();
		$orders = [];
		$best = [];

		if (!$within) {
			return [];
		}

		$known = new Webguard_Mail_Studio_Known($this->registry);
		$age = 'TIMESTAMPDIFF(SECOND, k.at, NOW())';
		$from = $now - ((int) $days + $within) * 86400 - 3600;

		// From the emails to the orders of their people.
		foreach (
			$this->db->query(
				'SELECT k.order_id, ' .
					$age .
					' AS age, s.send_id, s.email, s.`at`, s.flow_id, s.campaign_id, s.step, s.subject, s.subscriber_id FROM ' .
					$this->core->table('send') .
					' s JOIN ' .
					$this->core->table('order') .
					' k ON (k.mark = ' .
					$known->markLow('s.email') .
					") WHERE s.test = 0 AND s.status = 'sent' AND s.email <> '' AND s.`at` > " .
					$from .
					' AND k.state IN (' .
					$this->core->stateIds('bought') .
					') AND k.at > DATE_SUB(NOW(), INTERVAL ' .
					(int) $days * 86400 .
					' SECOND) AND s.`at` > ' .
					$now .
					' - ' .
					$age .
					' - ' .
					$within * 86400 .
					' AND s.`at` <= ' .
					$now .
					' - ' .
					$age .
					' ORDER BY s.`at`, s.send_id LIMIT 100000'
			)->rows
			as $row
		) {
			$best[(int) $row['order_id']] = $row;
		}

		foreach (array_chunk(array_keys($best), 1000) as $some) {
			foreach (
				$this->db->query(
					'SELECT order_id, firstname, lastname, total FROM ' .
						$this->core->own('order') .
						' WHERE order_id IN (' .
						implode(',', $some) .
						')'
				)->rows
				as $row
			) {
				$best[(int) $row['order_id']] += $row;
			}
		}

		krsort($best);

		foreach ($best as $id => $row) {
			if (!isset($row['total'])) {
				continue;
			}

			if (
				(!empty($more['flow']) && (int) $row['flow_id'] !== (int) $more['flow']) ||
				(!empty($more['campaign']) && (int) $row['campaign_id'] !== (int) $more['campaign']) ||
				(isset($more['step']) && $more['step'] >= 0 && (int) $row['step'] !== (int) $more['step'])
			) {
				continue;
			}

			$orders[] = [
				'id' => $id,
				'name' => Webguard_Mail_Studio::line(
					Webguard_Mail_Studio::plain($row['firstname'] . ' ' . $row['lastname'])
				),
				'email' => $row['email'],
				'total' => (float) $row['total'],
				'when' => $now - (int) $row['age'],
				'sent' => (int) $row['at'],
				'subject' => Webguard_Mail_Studio::unpack($row['subject']),
				'flow' => (int) $row['flow_id'],
				'campaign' => (int) $row['campaign_id'],
				'step' => (int) $row['step'],
				'person' => (int) $row['subscriber_id']
			];
		}

		return $orders;
	}

	public static function sum($orders) {
		$sum = 0.0;

		foreach ($orders as $one) {
			$sum += round($one['total'], 2);
		}

		return $sum;
	}

	// ---- next ----

	// What goes out next: one-time emails with their time, and people who wait in a flow.
	public function next($limit, $page = 0, $flow = 0) {
		$out = [];
		$flows = new Webguard_Mail_Studio_Flows($this->registry);

		if (!$flow && !$page) {
			foreach (
				$this->db->query(
					'SELECT c.*, (SELECT COUNT(*) FROM ' .
						$this->core->table('send') .
						" s WHERE s.campaign_id = c.campaign_id AND s.status = 'waiting') AS n FROM " .
						$this->core->table('campaign') .
						" c WHERE c.status IN ('waiting', 'sending') ORDER BY c.goes LIMIT 10"
				)->rows
				as $row
			) {
				$out[] = [
					'kind' => 'campaign',
					'id' => (int) $row['campaign_id'],
					'name' => Webguard_Mail_Studio::unpack($row['name']),
					'due' => (int) $row['goes'],
					'status' => $row['status'],
					'people' => (int) $row['n'],
					'group' => (int) $row['group_id']
				];
			}
		}

		foreach (
			$this->db->query(
				'SELECT r.*, u.email, u.name FROM ' .
					$this->core->table('run') .
					' r JOIN ' .
					$this->core->table('subscriber') .
					" u ON (u.subscriber_id = r.subscriber_id) WHERE r.status = 'wait'" .
					($flow ? ' AND r.flow_id = ' . (int) $flow : '') .
					' ORDER BY r.due, r.run_id LIMIT ' .
					max(0, (int) $page) * $limit .
					', ' .
					(int) $limit
			)->rows
			as $row
		) {
			$about = $flows->byId($row['flow_id']);

			if ($about) {
				$out[] = [
					'kind' => $about['kind'],
					'id' => (int) $row['run_id'],
					'person' => (int) $row['subscriber_id'],
					'name' => Webguard_Mail_Studio::unpack($row['name']),
					'email' => $row['email'],
					'due' => (int) $row['due'],
					'step' => (int) $row['step'] + 1,
					'test' => (bool) (int) $row['test']
				];
			}
		}

		return [
			'rows' => $out,
			'count' => (int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$this->core->table('run') .
					" WHERE status = 'wait'" .
					($flow ? ' AND flow_id = ' . (int) $flow : '')
			)->row['n']
		];
	}

	// Who was stopped for one reason.
	public function stopped($flow, $reason, $days, $page, $size) {
		$from =
			' FROM ' .
			$this->core->table('run') .
			' r JOIN ' .
			$this->core->table('subscriber') .
			' u ON (u.subscriber_id = r.subscriber_id) WHERE r.flow_id = ' .
			(int) $flow .
			" AND r.status = 'stopped' AND r.test = 0 AND r.reason = '" .
			$this->db->escape($reason) .
			"' AND r.changed > " .
			(time() - (int) $days * 86400);
		$out = [];

		foreach (
			$this->db->query(
				'SELECT r.changed, r.subscriber_id, u.email, u.name' .
					$from .
					' ORDER BY r.changed DESC, r.run_id DESC LIMIT ' .
					max(0, (int) $page) * $size .
					', ' .
					(int) $size
			)->rows
			as $row
		) {
			$out[] = [
				'person' => (int) $row['subscriber_id'],
				'email' => $row['email'],
				'name' => Webguard_Mail_Studio::unpack($row['name']),
				'changed' => (int) $row['changed']
			];
		}

		return ['rows' => $out, 'count' => (int) $this->db->query('SELECT COUNT(*) AS n' . $from)->row['n']];
	}

	// ---- wrong ----

	// How many emails to people are written down to go out.
	public function waits() {
		return (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM ' . $this->core->table('run') . " WHERE status = 'wait' AND test = 0"
		)->row['n'] +
			(int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$this->core->table('send') .
					' s JOIN ' .
					$this->core->table('campaign') .
					" c ON (c.campaign_id = s.campaign_id) WHERE s.status = 'waiting' AND c.status IN ('waiting', 'sending')"
			)->row['n'] +
			(int) $this->db->query(
				'SELECT COALESCE(SUM(people), 0) AS n FROM ' .
					$this->core->table('campaign') .
					" WHERE status = 'waiting' AND filled = 0"
			)->row['n'];
	}

	// What needs the owner, the worst first. Nothing is guessed. What could be wrong stands apart.
	public function problems($flows, $delivery, $hold) {
		$out = [];
		$now = time();
		$mail = $this->core->data('mail', []);
		$on = false;

		foreach ($flows->all() as $flow) {
			$on = $on || $flow['status'] === 'on';
		}

		if ($hold) {
			$out[] = [
				'id' => 'hold',
				'level' => $hold['why'] === 'copy' ? 'warn' : 'bad',
				'tab' => '',
				'at' => (int) $hold['at']
			];
		}

		if (!empty($mail['kind'])) {
			$out[] = [
				'id' => 'server',
				'level' => 'bad',
				'tab' => 'delivery',
				'answer' => (string) $mail['kind'],
				'text' => (string) $mail['text'],
				'at' => (int) $mail['at']
			];
		}

		foreach (['many' => 'paused', 'grew' => 'draft'] as $why => $status) {
			$row = $this->db->query(
				'SELECT name FROM ' .
					$this->core->table('campaign') .
					" WHERE status = '" .
					$status .
					"' AND why = '" .
					$why .
					"' ORDER BY campaign_id DESC LIMIT 1"
			)->row;

			if ($row) {
				$out[] = [
					'id' => $why,
					'level' => 'bad',
					'tab' => 'emails',
					'text' => Webguard_Mail_Studio::unpack($row['name'])
				];
			}
		}

		// Something should have gone out a while ago, and nothing was there to send it.
		$late =
			(int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$this->core->table('campaign') .
					" WHERE status IN ('waiting', 'sending') AND goes > 0 AND goes < " .
					($now - 1800)
			)->row['n'] +
			(int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$this->core->table('run') .
					" WHERE status = 'wait' AND due < " .
					($now - 1800)
			)->row['n'];
		$ran = max(
			(int) $this->core->state('ran_cron'),
			(int) $this->core->state('ran_shop'),
			(int) $this->core->state('ran_page')
		);

		if ($hold) {
			$late = 0;
		}

		if ($late && $ran < $now - 1800) {
			$out[] = ['id' => 'nobody', 'level' => 'bad', 'tab' => 'delivery', 'at' => $ran];
		}

		$bad = 0;
		$first = '';

		foreach ($delivery->findings(0) as $one) {
			if ($one['level'] === 'bad') {
				$bad++;
				$first = $first === '' ? $one['key'] : $first;
			}
		}

		if ($bad) {
			$out[] = ['id' => 'delivery', 'level' => 'bad', 'tab' => 'delivery', 'finding' => $first, 'n' => $bad];
		}

		$unsure = (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM ' .
				$this->core->table('send') .
				" WHERE test = 0 AND status = 'unsure' AND `at` > " .
				($now - 7 * 86400)
		)->row['n'];

		if ($unsure) {
			$out[] = ['id' => 'unsure', 'level' => 'warn', 'tab' => 'unsure', 'n' => $unsure];
		}

		return $out;
	}

	// What could be wrong and is only known by a name or from a setting.
	public function could($flows, $delivery) {
		$out = [];

		foreach ($flows->all() as $flow) {
			if ($flow['status'] === 'on' && $flow['kind'] === 'cart' && !$flow['body']['other'] && $flows->others()) {
				$out[] = ['id' => 'others', 'tab' => 'automatic'];
			}
		}

		foreach ($delivery->findings(0) as $one) {
			if ($one['level'] === 'could') {
				$out[] = ['id' => 'delivery', 'tab' => 'delivery', 'finding' => $one['key']];
			}
		}

		return $out;
	}

	// How much is kept, for the settings.
	public function sizes() {
		$out = [];

		foreach (Webguard_Mail_Studio_Setup::tables() as $name) {
			$out[$name] = (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->core->table($name))->row['n'];
		}

		return $out;
	}
}
