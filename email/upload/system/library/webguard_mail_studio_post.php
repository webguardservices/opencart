<?php
/**
 * Mail Studio: sending. Small portions, an hourly limit, one run at a time, and no email twice.
 * An email is marked before it is handed over. What was marked and never reported back is not sent again.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Post {
	const LOST = 900; // an email on its way for longer than this was cut off
	const TRIES = 3;
	const PAUSE = 900; // after the mail server was not there

	private $registry;
	private $core;
	private $transport = null;
	private $end = 0;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// ---- one email ----

	public function how() {
		$engine = (string) $this->config->get('config_mail_engine');

		return [
			'engine' => $engine !== '' ? $engine : 'mail',
			'parameter' => $this->config->get('config_mail_parameter'),
			'host' => Webguard_Mail_Studio::plain((string) $this->config->get('config_mail_smtp_hostname')),
			'user' => Webguard_Mail_Studio::plain((string) $this->config->get('config_mail_smtp_username')),
			'password' => html_entity_decode(
				(string) $this->config->get('config_mail_smtp_password'),
				ENT_QUOTES,
				'UTF-8'
			),
			'port' => $this->config->get('config_mail_smtp_port'),
			'timeout' => $this->config->get('config_mail_smtp_timeout'),
			'name' => parse_url($this->core->base(), PHP_URL_HOST)
		];
	}

	public function send($store, $to, $subject, $html, $text, $headers) {
		if ($this->transport === null) {
			$this->transport = new Webguard_Mail_Studio_Transport($this->how());
		}

		return Webguard_Mail_Studio::quietly(function () use ($store, $to, $subject, $html, $text, $headers) {
			return $this->transport->send([
				'from' => $store['email'],
				'sender' => $store['name'],
				'to' => $to,
				'subject' => $subject,
				'html' => $html,
				'text' => $text,
				'headers' => $headers
			]);
		});
	}

	public function letter() {
		return new Webguard_Mail_Studio_Letter($this->registry);
	}

	// The text of a one-time email in a language, or the main one when it is not written in it.
	public function textOf($texts, $language, $main) {
		if (
			(int) $language !== (int) $main['language'] &&
			isset($texts[(int) $language]) &&
			$texts[(int) $language]['subject'] !== '' &&
			$texts[(int) $language]['body']['blocks']
		) {
			return $texts[(int) $language] + ['language' => (int) $language];
		}

		return $main;
	}

	// The other languages of a one-time email, as they are kept.
	public static function texts($json) {
		$out = [];
		$in = is_array($json) ? $json : json_decode((string) $json, true);

		foreach (is_array($in) ? $in : [] as $language => $text) {
			if ((int) $language > 0 && is_array($text) && count($out) < 60) {
				$one = [
					'subject' => Webguard_Mail_Studio::line(isset($text['subject']) ? $text['subject'] : '', 150),
					'preview' => Webguard_Mail_Studio::line(isset($text['preview']) ? $text['preview'] : '', 150),
					'body' => Webguard_Mail_Studio_Letter::normal(isset($text['body']) ? $text['body'] : [])
				];

				if ($one['subject'] !== '' || $one['body']['blocks']) {
					$out[(int) $language] = $one;
				}
			}
		}

		return $out;
	}

	// A one-time email as it is, to one address. Used for tests and for sending.
	public function campaignMail($to, $subject, $preview, $body, $about) {
		$letter = $this->letter();

		return $this->send(
			$about['store'],
			$to,
			$letter->fill($subject, $about),
			$letter->html($body, $preview, $about),
			$letter->words($body, $about),
			$letter->headers($about)
		);
	}

	// ---- what was sent ----

	// What became of an email. Returns false when nothing at all goes out at the moment.
	private function note($id, $subscriber, $answer) {
		$now = time();
		$state = $answer['state'];
		$table = $this->core->table('send');
		$set =
			'`at` = ' .
			$now .
			", answer = '" .
			$this->db->escape($answer['kind']) .
			"', problem = '" .
			$this->db->escape($answer['text']) .
			"'";

		if ($state === 'server') {
			$mail = $this->core->data('mail', []);
			$failures = (isset($mail['failures']) ? (int) $mail['failures'] : 0) + 1;
			$this->db->query(
				'UPDATE ' .
					$table .
					" SET status = 'waiting', next = " .
					$now .
					', ' .
					$set .
					' WHERE send_id = ' .
					(int) $id .
					" AND status = 'going'"
			);
			$this->core->keep('mail', [
				'kind' => $answer['kind'],
				'text' => $answer['text'],
				'at' => $now,
				'failures' => $failures,
				'wait' => $now + self::PAUSE * min(4, $failures)
			]);

			return false;
		}

		if ($state === 'later') {
			$this->db->query(
				'UPDATE ' .
					$table .
					' SET tries = tries + 1, status = IF(tries >= ' .
					self::TRIES .
					", 'failed', 'waiting'), next = " .
					$now .
					' + ' .
					self::PAUSE .
					' * tries * tries, ' .
					$set .
					' WHERE send_id = ' .
					(int) $id .
					" AND status = 'going'"
			);
		} else {
			$this->db->query(
				'UPDATE ' .
					$table .
					" SET status = '" .
					($state === 'sent' ? 'sent' : ($state === 'unsure' ? 'unsure' : 'failed')) .
					"', tries = tries + 1, " .
					$set .
					' WHERE send_id = ' .
					(int) $id .
					" AND status = 'going'"
			);
		}

		if ($state === 'refused' && ($answer['kind'] === 'mailbox' || $answer['kind'] === 'address')) {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('subscriber') .
					" SET bad = 1, badtext = '" .
					$this->db->escape($answer['text']) .
					"' WHERE subscriber_id = " .
					(int) $subscriber
			);
		}

		if ($state === 'sent') {
			$mail = $this->core->data('mail', []);

			if (!empty($mail['kind'])) {
				$this->core->keep('mail', ['kind' => '', 'text' => '', 'at' => $now, 'failures' => 0, 'wait' => 0]);
			}
		}

		return true;
	}

	// How many may still go out in this hour.
	public function room() {
		$now = time();
		$used = (int) $this->db->query(
			'SELECT COUNT(*) AS n FROM ' .
				$this->core->table('send') .
				' WHERE `at` BETWEEN ' .
				($now - 3600) .
				' AND ' .
				($now + 3600) .
				" AND status IN ('sent', 'going', 'unsure', 'failed')"
		)->row['n'];

		return max(0, max(1, min(10000, (int) $this->core->setting('hour'))) - $used);
	}

	// Seconds until the mail server is tried again.
	public function pause() {
		$mail = $this->core->data('mail', []);
		$wait = isset($mail['wait']) ? (int) $mail['wait'] - time() : 0;

		return $wait > 0 && $wait <= self::PAUSE * 4 ? $wait : 0;
	}

	// ---- a run ----

	// One portion. $by: cron, shop or page. Says what it did.
	public function work($seconds, $by) {
		$out = ['sent' => 0, 'failed' => 0, 'busy' => false, 'hold' => ''];

		if (!$this->core->setting('status')) {
			return $out;
		}

		$lock = "'wgmail_" . md5(DB_DATABASE . '|' . DB_PREFIX) . "'";
		$got = $this->db->query('SELECT GET_LOCK(' . $lock . ', 0) AS ok')->row['ok'];

		// Where the lock is not known the marks of each email do the same work.
		if ($got !== null && (int) $got !== 1) {
			$out['busy'] = true;

			return $out;
		}

		$this->end = microtime(true) + $seconds;

		try {
			$guard = new Webguard_Mail_Studio_Guard($this->registry);
			$hold = $guard->look();

			if ($hold !== null) {
				$out['hold'] = $hold['why'];

				return $out;
			}

			$guard->beat();
			$this->core->keep('ran_' . $by, (string) time());
			$this->cutOff();
			$known = new Webguard_Mail_Studio_Known($this->registry);
			$share = $known->look($seconds / 2, 60);

			// Until all is read it would not be found who bought or said no, so nothing is sent.
			if ($share !== null) {
				return ['reading' => $share] + $out;
			}

			$flows = new Webguard_Mail_Studio_Flows($this->registry);

			if ($this->core->due('enter', 300)) {
				$flows->enter();
			}

			if (!$this->pause()) {
				$left = min(max(1, min(500, (int) $this->core->setting('portion'))), $this->room());
				$left = $this->flows($flows, $left, $out);

				if ($left !== false) {
					$left = $this->again($flows, $left, $out);
				}

				if ($left !== false) {
					$this->campaigns($left, $out);
				}
			}

			if ($this->core->due('clean', 86400)) {
				$this->clean();
			}
		} finally {
			if ($this->transport !== null) {
				$this->transport->close();
			}

			if ($got !== null) {
				$this->db->query('SELECT RELEASE_LOCK(' . $lock . ')');
			}
		}

		return $out;
	}

	private function over() {
		return microtime(true) >= $this->end;
	}

	// Cut off between marking and the answer. It may have gone out, so it does not go out again.
	private function cutOff() {
		$now = time();
		$this->db->query(
			'UPDATE ' .
				$this->core->table('send') .
				" SET status = 'unsure', answer = 'cut' WHERE status = 'going' AND (`at` < " .
				($now - self::LOST) .
				' OR `at` > ' .
				($now + self::LOST) .
				')'
		);
	}

	private function count($answer, &$out) {
		$out[$answer['state'] === 'sent' ? 'sent' : 'failed']++;
	}

	// ---- flows ----

	private function flows($flows, $left, &$out) {
		$now = time();

		// The tests of a flow are few, so that they are never waited for by emails to people.
		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->core->table('run') .
					" WHERE status = 'wait' AND due <= " .
					$now .
					' ORDER BY due, run_id LIMIT ' .
					max(0, 3 * $left)
			)->rows
			as $run
		) {
			if ($left <= 0 || $this->over()) {
				break;
			}

			$flow = $flows->byId($run['flow_id']);
			$test = (bool) (int) $run['test'];

			if (!$flow || $flow['status'] !== ($test ? 'test' : 'on')) {
				$flows->stop($run, 'off');

				continue;
			}

			if ($now - (int) $run['due'] > Webguard_Mail_Studio_Flows::LATE) {
				$flows->stop($run, 'late');

				continue;
			}

			$person = $this->db->query(
				'SELECT * FROM ' .
					$this->core->table('subscriber') .
					' WHERE subscriber_id = ' .
					(int) $run['subscriber_id']
			)->row;

			if (!$person) {
				$flows->stop($run, 'gone');

				continue;
			}

			$number = (int) $run['step'];
			$step = isset($flow['body']['steps'][$number]) ? $flow['body']['steps'][$number] : null;

			if (!$step) {
				$this->db->query(
					'UPDATE ' .
						$this->core->table('run') .
						" SET status = 'done', changed = " .
						$now .
						' WHERE run_id = ' .
						(int) $run['run_id'] .
						" AND status = 'wait'"
				);

				continue;
			}

			// The last look, with fresh facts about this one person.
			$one = $flows->one($run, $person);
			$f = $flows->facts([$one['email']]);
			$why = $flows->why($flow, $one, $f);

			if ($why !== '') {
				$flows->stop($run, $why);

				continue;
			}

			if ($flow['kind'] === 'cart') {
				$cart = $flows->cart($one['customer_id'], $one['store_id']);

				// Something was put in since, so the wait begins again.
				if (
					$cart['age'] !== null &&
					$cart['age'] < $step['wait'] * 60 &&
					($number === 0 || $cart['age'] < $now - (int) $run['changed'])
				) {
					$flows->later($run, $now + $step['wait'] * 60 - max(0, $cart['age']));

					continue;
				}
			}

			$gap = max(0, min(720, (int) $this->core->setting('gap'))) * 3600;

			if (!$test && $gap && isset($f['last'][$one['email']]) && $f['last'][$one['email']] + $gap > $now) {
				$flows->later($run, $f['last'][$one['email']] + $gap + 60);

				continue;
			}

			$mail = $flows->mailFor($flow, $step, $one, $f);

			if (!$mail) {
				$flows->stop($run, 'text');

				continue;
			}

			$to = $person['email'];

			if ($test) {
				$to = $this->owner();

				// Without an address of the owner a test goes nowhere, above all not to the person.
				if (
					$to === '' ||
					(int) $this->db->query(
						'SELECT COUNT(*) AS n FROM ' .
							$this->core->table('send') .
							' WHERE test = 1 AND flow_id = ' .
							$flow['id'] .
							' AND `at` > ' .
							($now - 86400)
					)->row['n'] >= Webguard_Mail_Studio_Flows::TESTS
				) {
					$flows->stop($run, 'tests');

					continue;
				}
			}

			// Marked first, and only while the flow is still on, the person still waits in it and did not unsubscribe.
			// Who does not get this line does not send.
			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->core->table('send') .
					" (campaign_id, flow_id, run_id, subscriber_id, step, test, status, token, email, subject, `at`, tried) SELECT 0, r.flow_id, r.run_id, u.subscriber_id, r.step, r.test, 'going', '" .
					bin2hex(random_bytes(16)) .
					"', u.email, '', " .
					$now .
					", '" .
					date('Y-m-d H:i:s') .
					"' FROM " .
					$this->core->table('run') .
					' r JOIN ' .
					$this->core->table('flow') .
					" w ON (w.flow_id = r.flow_id AND w.status = IF(r.test = 1, 'test', 'on')) JOIN " .
					$this->core->table('subscriber') .
					" u ON (u.subscriber_id = r.subscriber_id AND u.status <> 'out' AND u.bad = 0) WHERE r.run_id = " .
					(int) $run['run_id'] .
					" AND r.status = 'wait' AND r.step = " .
					$number .
					' AND r.test = ' .
					(int) $test .
					" AND u.email = '" .
					$this->db->escape($person['email']) .
					"'"
			);
			$mine = $this->db->countAffected() === 1;
			$id = $mine ? (int) $this->db->getLastId() : 0;

			if (
				$mine ||
				$this->db->query(
					'SELECT send_id FROM ' .
						$this->core->table('send') .
						' WHERE campaign_id = 0 AND run_id = ' .
						(int) $run['run_id'] .
						' AND subscriber_id = ' .
						(int) $person['subscriber_id'] .
						' AND step = ' .
						$number .
						' LIMIT 1'
				)->num_rows
			) {
				$flows->advance($run, $flow);
			}

			if (!$mine) {
				continue;
			}

			$answer = $this->flowMail($flows, $flow, $run, $step, $mail, $one, $f, $person, $to, $id, $test);
			$this->count($answer, $out);
			$left--;

			// What the owner's mailbox says about a test is nothing about the person.
			if (!$this->note($id, $test ? 0 : $person['subscriber_id'], $answer)) {
				return false;
			}
		}

		return $left;
	}

	public function owner() {
		$own = Webguard_Mail_Studio::email($this->core->setting('owner'));

		return $own !== '' ? $own : Webguard_Mail_Studio::email($this->config->get('config_email'));
	}

	private function flowMail($flows, $flow, $run, $step, $mail, $one, $f, $person, $to, $id, $test) {
		$letter = $this->letter();
		$about = $letter->about(
			['language_id' => $mail['language']] + $flows->letterAbout($flow, $one, $f, $person['token'])
		);
		$about['coupon'] = $test
			? $flows->sampleCoupon($step, $letter, $about['store'])
			: $flows->coupon($flow, $run, $step, $letter, $about['store']);

		if ($test) {
			$about['note'] = 'Test. This email would have gone to ' . $person['email'] . '.';
			$about['token'] = str_repeat('0', 32);
		}

		$subject = $letter->fill($mail['subject'], $about);
		$this->db->query(
			'UPDATE ' .
				$this->core->table('send') .
				" SET subject = '" .
				$this->db->escape(Webguard_Mail_Studio::pack(Webguard_Mail_Studio::line($subject))) .
				"', coupon = '" .
				$this->db->escape($about['coupon'] && !$test ? $about['coupon']['code'] : '') .
				"' WHERE send_id = " .
				(int) $id
		);

		return $this->send(
			$about['store'],
			$to,
			$subject,
			$letter->html($mail['body'], $mail['preview'], $about),
			$letter->words($mail['body'], $about),
			$test ? [] : $letter->headers($about)
		);
	}

	// One example of a step to the owner, with a real person's data when there is one.
	public function example($flows, $flow, $number, $mail, $to) {
		$letter = $this->letter();
		$more = $this->sample($flows, $flow);
		$about = $letter->about(['language_id' => isset($mail['language']) ? $mail['language'] : 0] + $more);
		$about['coupon'] = $flows->sampleCoupon($flow['body']['steps'][$number], $letter, $about['store']);
		$about['note'] = $more['real']
			? 'Test. This email would have gone to ' . $more['real'] . '.'
			: 'Test with made up data.';

		return $this->send(
			$about['store'],
			$to,
			$letter->fill($mail['subject'], $about),
			$letter->html($mail['body'], $mail['preview'], $about),
			$letter->words($mail['body'], $about),
			[]
		);
	}

	// What a preview shows: the latest person the flow is about, or made up data.
	public function sample($flows, $flow) {
		$known = new Webguard_Mail_Studio_Known($this->registry);
		$rows = $known->ready() ? $flows->candidates($flow, 30 * 86400, 0, 20) : [];
		$f = $rows ? $flows->facts(array_column($rows, 'email')) : [];

		foreach ($rows as $one) {
			$why = $flows->why($flow, $one, $f, true);

			if ($why === '' || $why === 'consent') {
				$more = $flows->letterAbout($flow, $one, $f, str_repeat('0', 32));
				$more['real'] = $one['email'];

				return $more;
			}
		}

		$some = [];

		foreach (
			$this->db->query(
				'SELECT p.product_id FROM ' .
					$this->core->own('product') .
					' p JOIN ' .
					$this->core->own('product_to_store') .
					" ts ON (ts.product_id = p.product_id AND ts.store_id = 0) WHERE p.status = 1 AND p.image <> '' ORDER BY p.viewed DESC LIMIT 2"
			)->rows
			as $i => $row
		) {
			$some[] = ['id' => (int) $row['product_id'], 'times' => $i + 1, 'options' => false];
		}

		$why = [
			'cart' => 'why_cart',
			'after' => 'why_order',
			'review' => 'why_order',
			'back' => 'why_customer',
			'welcome' => 'why_list'
		];

		return [
			'name' => 'Ann',
			'cart' => $some,
			'order' => $some,
			'why' => $why[$flow['kind']],
			'review' => $flow['kind'] === 'review',
			'real' => ''
		];
	}

	// ---- another try ----

	private function again($flows, $left, &$out) {
		$now = time();

		foreach (
			$this->db->query(
				'SELECT s.*, u.email AS to_email, u.name, u.token AS person_token FROM ' .
					$this->core->table('send') .
					' s JOIN ' .
					$this->core->table('subscriber') .
					" u ON (u.subscriber_id = s.subscriber_id) WHERE s.status = 'waiting' AND s.run_id > 0 AND s.next <= " .
					$now .
					' ORDER BY s.next LIMIT ' .
					max(0, $left)
			)->rows
			as $row
		) {
			if ($left <= 0 || $this->over()) {
				break;
			}

			$flow = $flows->byId($row['flow_id']);
			$run = $this->db->query(
				'SELECT * FROM ' . $this->core->table('run') . ' WHERE run_id = ' . (int) $row['run_id']
			)->row;
			$test = (bool) (int) $row['test'];
			$why =
				!$flow || !$run || $flow['status'] !== ($test ? 'test' : 'on')
					? 'off'
					: ($now - (int) $row['at'] > Webguard_Mail_Studio_Flows::LATE
						? 'late'
						: '');
			$person = $this->db->query(
				'SELECT * FROM ' .
					$this->core->table('subscriber') .
					' WHERE subscriber_id = ' .
					(int) $row['subscriber_id']
			)->row;
			$step =
				$flow && isset($flow['body']['steps'][(int) $row['step']])
					? $flow['body']['steps'][(int) $row['step']]
					: null;
			$f = [];

			if ($why === '' && $person && $step) {
				$one = $flows->one($run, $person);
				$f = $flows->facts([$one['email']]);
				$why = $flows->why($flow, $one, $f);
				$mail = $flows->mailFor($flow, $step, $one, $f);
				$why = $why === '' && !$mail ? 'text' : $why;
				$why = $why === '' && $test && $this->owner() === '' ? 'tests' : $why;
				$gap = max(0, min(720, (int) $this->core->setting('gap'))) * 3600;

				// Another email went to this person meanwhile.
				if (
					$why === '' &&
					!$test &&
					$gap &&
					isset($f['last'][$one['email']]) &&
					$f['last'][$one['email']] + $gap > $now
				) {
					$this->db->query(
						'UPDATE ' .
							$this->core->table('send') .
							' SET next = ' .
							($f['last'][$one['email']] + $gap + 60) .
							' WHERE send_id = ' .
							(int) $row['send_id'] .
							" AND status = 'waiting'"
					);

					continue;
				}
			} elseif ($why === '') {
				$why = 'off';
			}

			if ($why !== '') {
				$this->db->query(
					'UPDATE ' .
						$this->core->table('send') .
						" SET status = 'left', answer = '" .
						$this->db->escape($why) .
						"' WHERE send_id = " .
						(int) $row['send_id'] .
						" AND status = 'waiting'"
				);

				if ($run) {
					$flows->stop($run, $why);
				}

				continue;
			}

			$this->db->query(
				'UPDATE ' .
					$this->core->table('send') .
					' s JOIN ' .
					$this->core->table('flow') .
					" w ON (w.flow_id = s.flow_id AND w.status = IF(s.test = 1, 'test', 'on')) JOIN " .
					$this->core->table('subscriber') .
					" u ON (u.subscriber_id = s.subscriber_id AND u.status <> 'out' AND u.bad = 0) SET s.status = 'going', s.`at` = " .
					$now .
					' WHERE s.send_id = ' .
					(int) $row['send_id'] .
					" AND s.status = 'waiting'"
			);

			if ($this->db->countAffected() !== 1) {
				continue;
			}

			$answer = $this->flowMail(
				$flows,
				$flow,
				$run,
				$step,
				$mail,
				$one,
				$f,
				$person,
				$test ? $this->owner() : $person['email'],
				$row['send_id'],
				$test
			);
			$this->count($answer, $out);
			$left--;

			if (!$this->note($row['send_id'], $test ? 0 : $person['subscriber_id'], $answer)) {
				return false;
			}
		}

		return $left;
	}

	// ---- one-time emails ----

	public function start($id, $when, $people) {
		$this->db->query(
			'UPDATE ' .
				$this->core->table('campaign') .
				" SET people = IF(status = 'draft', " .
				(int) $people .
				", people), status = 'waiting', goes = " .
				(int) $when .
				", due = '" .
				date('Y-m-d H:i:s', (int) $when) .
				"', why = '' WHERE campaign_id = " .
				(int) $id .
				" AND status IN ('draft', 'paused')"
		);

		return $this->db->countAffected() > 0;
	}

	// The list of who gets it is written once, at the start, in pieces.
	private function fillList($campaign) {
		$id = (int) $campaign['campaign_id'];
		$groups = new Webguard_Mail_Studio_Groups($this->registry);
		$group = (int) $campaign['group_id']
			? $groups->group($campaign['group_id'])
			: ['body' => Webguard_Mail_Studio_Groups::normal([])];

		// The group was deleted, so it is not known who was meant.
		$ids = $group ? $groups->ids($group['body']) : [];

		if (!$ids) {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('campaign') .
					" SET status = 'draft', why = 'empty', started = NULL, due = NULL, goes = 0 WHERE campaign_id = " .
					$id .
					" AND status = 'sending'"
			);

			return false;
		}

		// It was confirmed for far fewer. A rule of the group may have changed its meaning, so it is asked again.
		if (
			(int) $campaign['people'] > 0 &&
			count($ids) > 2 * (int) $campaign['people'] &&
			count($ids) > (int) $campaign['people'] + 20
		) {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('campaign') .
					" SET status = 'draft', why = 'grew', started = NULL, due = NULL, goes = 0 WHERE campaign_id = " .
					$id .
					" AND status = 'sending'"
			);

			return false;
		}

		foreach (array_chunk($ids, 500) as $some) {
			$values = [];

			foreach ($some as $person) {
				$values[] = '(' . $id . ',' . $person . ",'waiting','" . bin2hex(random_bytes(16)) . "')";
			}

			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->core->table('send') .
					' (campaign_id, subscriber_id, status, token) VALUES ' .
					implode(',', $values)
			);
		}

		$this->db->query('UPDATE ' . $this->core->table('campaign') . ' SET filled = 1 WHERE campaign_id = ' . $id);

		return true;
	}

	// The last look before a one-time email.
	private function left($person, $f) {
		if ($person['status'] !== 'active' || isset($f['never'][$person['email']])) {
			return 'out';
		}

		if ($person['bad']) {
			return 'bad';
		}

		if ($this->core->wrong($person['email'])) {
			return 'wrong';
		}

		$there = $ticked = false;
		$accounts = isset($f['customer'][$person['email']]) ? $f['customer'][$person['email']] : [];

		foreach ($accounts as $c) {
			$there = $there || $c['status'];
			$ticked = $ticked || $c['newsletter'];
		}

		// Somebody who is no customer and signed up is meant, a customer the owner switched off is not.
		if ($accounts && !$there) {
			return 'gone';
		}

		if ($person['source'] === 'customers') {
			$states = $this->core->states();
			$last = isset($f['order'][$person['email']])
				? (int) $f['order'][$person['email']][0]['order_status_id']
				: 0;

			return !$there
				? 'gone'
				: (!$ticked
					? 'unticked'
					: ($last && isset($states[$last]) && $states[$last] === 'stop'
						? 'order'
						: ''));
		}

		return '';
	}

	private function campaigns($left, &$out) {
		$flows = new Webguard_Mail_Studio_Flows($this->registry);
		$letter = $this->letter();

		foreach (
			$this->db->query(
				'SELECT * FROM ' .
					$this->core->table('campaign') .
					" WHERE status IN ('waiting', 'sending') AND goes > 0 AND goes <= " .
					time() .
					' ORDER BY goes, campaign_id LIMIT 20'
			)->rows
			as $campaign
		) {
			$id = (int) $campaign['campaign_id'];

			if ($left <= 0 || $this->over()) {
				break;
			}

			if ($campaign['status'] === 'waiting') {
				$this->db->query(
					'UPDATE ' .
						$this->core->table('campaign') .
						" SET status = 'sending', started = COALESCE(started, '" .
						date('Y-m-d H:i:s') .
						"') WHERE campaign_id = " .
						$id .
						" AND status = 'waiting' AND goes > 0 AND goes <= " .
						time()
				);

				// Stopped or changed since the line above was read.
				if (!$this->db->countAffected()) {
					continue;
				}

				$campaign = $this->db->query(
					'SELECT * FROM ' . $this->core->table('campaign') . ' WHERE campaign_id = ' . $id
				)->row;
			}

			// People who came later than the start are not added when a paused email goes on.
			if (!(int) $campaign['filled'] && !$this->fillList($campaign)) {
				continue;
			}

			$main = [
				'language' => $this->core->language(0),
				'subject' => Webguard_Mail_Studio::unpack($campaign['subject']),
				'preview' => Webguard_Mail_Studio::unpack($campaign['preview']),
				'body' => Webguard_Mail_Studio_Letter::normal(json_decode($campaign['body'], true))
			];
			$texts = self::texts($campaign['texts']);

			$rows = $this->db->query(
				'SELECT s.send_id, s.status AS send_status, u.* FROM ' .
					$this->core->table('send') .
					' s JOIN ' .
					$this->core->table('subscriber') .
					' u ON (u.subscriber_id = s.subscriber_id) WHERE s.campaign_id = ' .
					$id .
					" AND s.status = 'waiting' AND s.next <= " .
					time() .
					' ORDER BY s.send_id LIMIT ' .
					(int) $left
			)->rows;
			$f = [];

			foreach ($rows as $i => $one) {
				if ($left <= 0 || $this->over()) {
					break;
				}

				// Read for 25 at a time, so that a store with many orders is not read for each email.
				if ($i % 25 === 0) {
					$emails = [];

					foreach (array_slice($rows, $i, 25) as $next) {
						$emails[] = $next['email'];
					}

					$f = $flows->facts($emails);
				}

				$why = $this->left($one, $f);

				if ($why !== '') {
					$this->db->query(
						'UPDATE ' .
							$this->core->table('send') .
							" SET status = 'left', answer = '" .
							$why .
							"', `at` = " .
							time() .
							' WHERE send_id = ' .
							(int) $one['send_id'] .
							" AND status = 'waiting'"
					);

					continue;
				}

				$text = $this->textOf($texts, $this->core->language($one['language_id'], $one['store_id']), $main);

				// Marked only while the person is still on the list and the email is not stopped.
				$this->db->query(
					'UPDATE ' .
						$this->core->table('send') .
						' s JOIN ' .
						$this->core->table('subscriber') .
						' u ON (u.subscriber_id = s.subscriber_id) JOIN ' .
						$this->core->table('campaign') .
						" c ON (c.campaign_id = s.campaign_id) SET s.status = 'going', s.tried = '" .
						date('Y-m-d H:i:s') .
						"', s.`at` = " .
						time() .
						", s.email = u.email, s.subject = '" .
						$this->db->escape(Webguard_Mail_Studio::pack($text['subject'])) .
						"' WHERE s.send_id = " .
						(int) $one['send_id'] .
						" AND s.status = 'waiting' AND u.status = 'active' AND u.bad = 0 AND c.status = 'sending'"
				);

				if (!$this->db->countAffected()) {
					continue;
				}

				$about = $letter->about([
					'name' => Webguard_Mail_Studio::unpack($one['name']),
					'token' => $one['token'],
					'store_id' => $one['store_id'],
					'language_id' => $text['language']
				]);
				$answer = $this->campaignMail($one['email'], $text['subject'], $text['preview'], $text['body'], $about);
				$this->count($answer, $out);
				$left--;

				if (!$this->note($one['send_id'], $one['subscriber_id'], $answer)) {
					return;
				}
			}

			$this->settle($id);
		}
	}

	private function settle($id) {
		$table = $this->core->table('send');

		// Many are refused: it stops by itself.
		$last = $this->db->query(
			"SELECT COUNT(*) AS n, COALESCE(SUM(status = 'failed'), 0) AS failed FROM (SELECT status FROM " .
				$table .
				' WHERE campaign_id = ' .
				(int) $id .
				" AND status IN ('sent', 'failed') ORDER BY `at` DESC, send_id DESC LIMIT 50) x"
		)->row;

		if ((int) $last['failed'] >= 20) {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('campaign') .
					" SET status = 'paused', why = 'many' WHERE campaign_id = " .
					(int) $id .
					" AND status = 'sending' AND why <> 'goon'"
			);
		}

		if (
			!(int) $this->db->query(
				'SELECT COUNT(*) AS n FROM ' .
					$table .
					' WHERE campaign_id = ' .
					(int) $id .
					" AND status IN ('waiting', 'going')"
			)->row['n']
		) {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('campaign') .
					" SET status = 'done', ended = '" .
					date('Y-m-d H:i:s') .
					"' WHERE campaign_id = " .
					(int) $id .
					" AND status = 'sending'"
			);
		}
	}

	public static function zero() {
		return ['sent' => 0, 'failed' => 0, 'unsure' => 0, 'waiting' => 0, 'left' => 0];
	}

	public function all() {
		$out = [];
		$numbers = [];

		foreach (
			$this->db->query(
				'SELECT s.campaign_id, s.status, COUNT(*) AS n FROM ' .
					$this->core->table('send') .
					' s WHERE s.campaign_id > 0 GROUP BY s.campaign_id, s.status'
			)->rows
			as $row
		) {
			$id = (int) $row['campaign_id'];
			$numbers[$id] = isset($numbers[$id]) ? $numbers[$id] : self::zero();
			$numbers[$id][$row['status'] === 'going' ? 'waiting' : $row['status']] += (int) $row['n'];
		}

		foreach (
			$this->db->query(
				'SELECT c.*, g.name AS group_name FROM ' .
					$this->core->table('campaign') .
					' c LEFT JOIN ' .
					$this->core->table('group') .
					' g ON (g.group_id = c.group_id) ORDER BY c.campaign_id DESC LIMIT 200'
			)->rows
			as $row
		) {
			$kept = json_decode((string) $row['kept'], true);
			$n = is_array($kept)
				? $kept + self::zero()
				: (isset($numbers[(int) $row['campaign_id']])
					? $numbers[(int) $row['campaign_id']]
					: self::zero());
			$out[] =
				[
					'id' => (int) $row['campaign_id'],
					'name' => Webguard_Mail_Studio::unpack($row['name']),
					'subject' => Webguard_Mail_Studio::unpack($row['subject']),
					'status' => $row['status'],
					'why' => $row['why'],
					'goes' => (int) $row['goes'],
					'people' => (int) $row['people'],
					'started' => (string) $row['started'],
					'ended' => (string) $row['ended'],
					'group' => $row['group_id'] ? (string) $row['group_name'] : '',
					'seconds' => $row['status'] === 'waiting' && $row['goes'] ? max(0, (int) $row['goes'] - time()) : 0
				] + $n;
		}

		return $out;
	}

	// ---- keeping ----

	// What is older than the owner wants kept. In small pieces, once a day.
	public function clean() {
		$days = max(90, min(3650, (int) $this->core->setting('keep')));
		$old = time() - $days * 86400;
		$send = $this->core->table('send');

		foreach (
			$this->db->query(
				'SELECT c.campaign_id FROM ' .
					$this->core->table('campaign') .
					" c WHERE c.status = 'done' AND c.ended < '" .
					date('Y-m-d H:i:s', $old) .
					"' AND EXISTS (SELECT 1 FROM " .
					$send .
					' s WHERE s.campaign_id = c.campaign_id) LIMIT 20'
			)->rows
			as $row
		) {
			$n = self::zero();

			foreach (
				$this->db->query(
					'SELECT status, COUNT(*) AS n FROM ' .
						$send .
						' WHERE campaign_id = ' .
						(int) $row['campaign_id'] .
						' GROUP BY status'
				)->rows
				as $one
			) {
				$n[$one['status']] = (int) $one['n'];
			}

			$had = json_decode(
				(string) $this->db->query(
					'SELECT kept FROM ' .
						$this->core->table('campaign') .
						' WHERE campaign_id = ' .
						(int) $row['campaign_id']
				)->row['kept'],
				true
			);

			// Written before the first piece is removed, and only then.
			if (!is_array($had)) {
				$this->db->query(
					'UPDATE ' .
						$this->core->table('campaign') .
						" SET kept = '" .
						$this->db->escape(json_encode($n)) .
						"' WHERE campaign_id = " .
						(int) $row['campaign_id']
				);
			}

			$this->db->query(
				'DELETE FROM ' . $send . ' WHERE campaign_id = ' . (int) $row['campaign_id'] . ' LIMIT 20000'
			);
		}

		$this->db->query(
			'DELETE FROM ' . $send . " WHERE run_id > 0 AND status <> 'waiting' AND `at` < " . $old . ' LIMIT 5000'
		);

		// Coupons of ours that were never used and ended a month ago.
		$codes = [];

		foreach (
			$this->db->query(
				'SELECT r.coupon FROM ' .
					$this->core->table('run') .
					' r JOIN ' .
					$this->core->own('coupon') .
					" c ON (c.`code` = CONVERT(r.coupon USING utf8)) WHERE r.coupon <> '' AND c.date_end < DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND c.name LIKE 'Mail, %' LIMIT 500"
			)->rows
			as $row
		) {
			$codes[] = "'" . $this->db->escape($row['coupon']) . "'";
		}

		if ($codes) {
			$this->db->query(
				'DELETE FROM ' .
					$this->core->own('coupon') .
					' WHERE `code` IN (' .
					implode(',', $codes) .
					") AND name LIKE 'Mail, %' AND coupon_id NOT IN (SELECT coupon_id FROM " .
					$this->core->own('coupon_history') .
					')'
			);
		}

		$this->db->query(
			'DELETE FROM ' . $this->core->table('run') . " WHERE status <> 'wait' AND changed < " . $old . ' LIMIT 5000'
		);

		// Sign-ups nobody confirmed, and people who were only known for a flow that is over.
		$this->db->query(
			'DELETE FROM ' .
				$this->core->table('subscriber') .
				" WHERE status = 'pending' AND COALESCE(asked, added) < '" .
				date('Y-m-d H:i:s', time() - 90 * 86400) .
				"' LIMIT 2000"
		);
		$this->db->query(
			'DELETE FROM ' .
				$this->core->table('subscriber') .
				" WHERE status = 'none' AND bad = 0 AND added < '" .
				date('Y-m-d H:i:s', $old) .
				"' AND NOT EXISTS (SELECT 1 FROM " .
				$this->core->table('run') .
				' r WHERE r.subscriber_id = ' .
				$this->core->table('subscriber') .
				'.subscriber_id) AND NOT EXISTS (SELECT 1 FROM ' .
				$send .
				' s WHERE s.subscriber_id = ' .
				$this->core->table('subscriber') .
				'.subscriber_id) LIMIT 2000'
		);
	}
}
