<?php
/**
 * Mail Studio: is this the store, and are these the data, that emails may go out from?
 * A copy of the store, a store at another address and a database that was put back all look like the real one from
 * inside. In each of these cases nothing goes out until the owner has said what it is.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Guard {
	const CALM = 3600; // a break shorter than this is never asked about
	const UNKNOWN = 86400; // how long a break may be while it is not known how often sending runs

	private $registry;
	private $core;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	// ---- which store this is ----

	public function place() {
		$url = parse_url($this->core->base());
		$url = is_array($url) ? $url : [];
		$host = preg_replace('/^www\./', '', strtolower(isset($url['host']) ? $url['host'] : ''));
		// MySQL names itself and keeps that name. MariaDB has no name that stays, so there the address and the database decide.
		$server = $this->db->query("SHOW VARIABLES WHERE Variable_name = 'server_uuid'")->row;
		$server = $server ? (string) end($server) : '';

		return [
			'address' =>
				$host .
				(isset($url['port']) ? ':' . $url['port'] : '') .
				rtrim(isset($url['path']) ? $url['path'] : '', '/'),
			'database' => DB_DATABASE . ', ' . DB_PREFIX,
			'server' => $server === '' ? '' : substr(hash('sha256', $server), 0, 24)
		];
	}

	private function same($a, $b) {
		foreach (['address', 'database', 'server'] as $key) {
			if (!isset($a[$key], $b[$key]) || $a[$key] !== $b[$key]) {
				return false;
			}
		}

		return true;
	}

	// The places the owner has sent from. The first one is learned when the module is installed.
	public function places() {
		$places = $this->core->data('places', []);

		return is_array($places) ? $places : [];
	}

	private function known($place) {
		foreach ($this->places() as $one) {
			if ($this->same($one, $place)) {
				return true;
			}
		}

		return false;
	}

	public function learn($place = null) {
		$place = $place === null ? $this->place() : $place;

		if (!$this->known($place)) {
			$places = $this->places();
			$places[] = $place;
			$this->core->keep('places', array_slice($places, -20));
		}
	}

	// ---- beside the database ----

	private function file($kind) {
		return (defined('DIR_STORAGE') ? DIR_STORAGE : DIR_SYSTEM . 'storage/') .
			'webguard_mail_' .
			substr(md5(DB_DATABASE . '|' . DB_PREFIX), 0, 12) .
			'.' .
			$kind;
	}

	private function counted() {
		$file = $this->file('beat');

		return is_file($file) ? (int) @file_get_contents($file, false, null, 0, 20) : 0;
	}

	// Who unsubscribed, as marks nobody can read an address from. A database that is put back does not know them.
	public function wrote($email, $out) {
		@file_put_contents(
			$this->file('out'),
			time() . ' ' . ($out ? '-' : '+') . $this->core->fingerprint($email) . "\n",
			FILE_APPEND | LOCK_EX
		);
	}

	private function written() {
		$out = [];
		$file = $this->file('out');
		$line = is_file($file) ? @fopen($file, 'rb') : false;

		while ($line && ($row = fgets($line, 120)) !== false) {
			if (preg_match('/^\d+ ([+-])([a-f0-9]{64})\s*$/D', $row, $m)) {
				if ($m[1] === '-') {
					$out[$m[2]] = true;
				} else {
					unset($out[$m[2]]);
				}
			}
		}

		if ($line) {
			fclose($line);
		}

		return $out;
	}

	// Unsubscribes again who is in the file and not in the database. Returns how many.
	public function again() {
		$out = $this->written();
		$n = $from = 0;

		do {
			$rows = $out
				? $this->db->query(
					'SELECT * FROM ' .
						$this->core->table('subscriber') .
						' WHERE subscriber_id > ' .
						$from .
						" AND status <> 'out' ORDER BY subscriber_id LIMIT 2000"
				)->rows
				: [];

			foreach ($rows as $row) {
				$from = (int) $row['subscriber_id'];

				if (isset($out[$this->core->fingerprint($row['email'])])) {
					$this->core->leave($row, '', false);
					$n++;
				}
			}
		} while (count($rows) === 2000);

		// Who is not in the list at all must not come in either.
		foreach (array_chunk(array_keys($out), 500) as $some) {
			$values = [];

			foreach ($some as $mark) {
				$values[] = "('" . $mark . "'," . time() . ')';
			}

			$this->db->query(
				'INSERT IGNORE INTO ' . $this->core->table('never') . ' (mark, at) VALUES ' . implode(',', $values)
			);
		}

		return $n;
	}

	// ---- before each run ----

	public function ran() {
		return max(
			(int) $this->core->state('ran_cron'),
			(int) $this->core->state('ran_shop'),
			(int) $this->core->state('ran_page')
		);
	}

	// How long a break may be: twice the longest of the last twenty there were.
	public function usual() {
		$gaps = $this->core->data('gaps', []);

		if (!is_array($gaps) || count($gaps) < 5) {
			return self::UNKNOWN;
		}

		return (int) max(self::CALM, min(3 * 86400, 2 * max(array_map('intval', $gaps))));
	}

	// Whether anything could go out to somebody else than the owner.
	private function something() {
		foreach (
			[
				'flow' => "status = 'on'",
				'campaign' => "status IN ('waiting', 'sending')",
				'send' => "status = 'waiting' AND run_id > 0 AND test = 0"
			]
			as $table => $where
		) {
			if (
				$this->db->query('SELECT 1 AS yes FROM ' . $this->core->table($table) . ' WHERE ' . $where . ' LIMIT 1')
					->num_rows
			) {
				return true;
			}
		}

		return false;
	}

	public function hold() {
		$hold = $this->core->data('hold', []);

		return is_array($hold) && !empty($hold['why']) ? $hold : null;
	}

	// Looks, and stops everything when something is not as it should be. Null means that emails may go out.
	public function look() {
		$hold = $this->hold();
		$place = $this->place();

		if (!$this->known($place)) {
			if (!$hold || !isset($hold['now']) || !$this->same($hold['now'], $place)) {
				$places = $this->places();
				$hold = ['why' => 'place', 'at' => time(), 'now' => $place, 'was' => $places ? end($places) : null];
				$this->core->keep('hold', $hold);
			}

			return $hold;
		}

		if ($hold && $hold['why'] !== 'place' && $hold['why'] !== 'copy') {
			return $hold;
		}

		// Back at a place that is known: what was seen from somewhere else does not hold here.
		if ($hold) {
			$this->core->keep('hold', '[]');
		}

		$ran = $this->ran();
		$why =
			$this->counted() > (int) $this->core->state('beat')
				? 'backup'
				: ($ran && time() - $ran > $this->usual() && $this->something()
					? 'late'
					: '');

		if ($why === '') {
			return null;
		}

		$hold = ['why' => $why, 'at' => time(), 'last' => $ran, 'again' => $this->again()];
		$this->core->keep('hold', $hold);

		return $hold;
	}

	// One more run. First in the database, then beside it, so that only a database that was put back is behind.
	public function beat() {
		$ran = $this->ran();
		$now = time();

		if ($ran && $ran <= $now) {
			$gaps = $this->core->data('gaps', []);
			$gaps = is_array($gaps) ? $gaps : [];
			$gaps[] = $now - $ran;
			$this->core->keep('gaps', array_slice($gaps, -20));
		}

		$this->db->query('INSERT IGNORE INTO ' . $this->core->table('state') . " SET name = 'beat', value = '0'");
		$this->db->query(
			'UPDATE ' . $this->core->table('state') . " SET value = CAST(value AS UNSIGNED) + 1 WHERE name = 'beat'"
		);
		@file_put_contents($this->file('beat'), $this->core->state('beat'), LOCK_EX);
	}

	// ---- what the owner says ----

	// here: this is the store. copy: it is not. drop: what waited is left out. send: what waited goes out.
	public function answer($what) {
		$hold = $this->hold();

		if (!$hold) {
			return false;
		}

		$place = $hold['why'] === 'place' || $hold['why'] === 'copy';

		if ($place && $what === 'here') {
			$this->learn($hold['now']);
			$this->learn();
			$this->core->keep('hold', '[]');

			return true;
		}

		if ($place && $what === 'copy') {
			$setup = new Webguard_Mail_Studio_Setup($this->registry);
			$setup->rest();
			$this->core->keep('hold', ['why' => 'copy'] + $hold);

			return true;
		}

		if ($place || ($what !== 'drop' && !($what === 'send' && $hold['why'] === 'late'))) {
			return false;
		}

		$now = time();

		if ($what === 'drop') {
			$this->db->query(
				'UPDATE ' .
					$this->core->table('run') .
					" SET status = 'stopped', reason = 'hold', changed = " .
					$now .
					" WHERE status = 'wait'"
			);
			$this->db->query(
				'UPDATE ' .
					$this->core->table('send') .
					" SET status = 'left', answer = 'hold' WHERE status = 'waiting' AND run_id > 0"
			);
			$this->db->query(
				'UPDATE ' . $this->core->table('flow') . ' SET since = ' . $now . " WHERE status <> 'off'"
			);
			$this->db->query(
				'UPDATE ' .
					$this->core->table('campaign') .
					" SET status = IF(started IS NULL, 'draft', 'paused'), why = 'hold' WHERE status IN ('waiting', 'sending')"
			);
		}

		$this->db->query(
			'REPLACE INTO ' .
				$this->core->table('state') .
				" SET name = 'beat', value = '" .
				max($this->counted(), (int) $this->core->state('beat')) .
				"'"
		);
		$this->core->keep('ran_page', (string) $now);
		$this->core->keep('hold', '[]');

		return true;
	}

	// A module whose tables are new has no past.
	public function begin() {
		foreach (['beat', 'out'] as $kind) {
			if (is_file($this->file($kind))) {
				@unlink($this->file($kind));
			}
		}
	}

	// Whether the notes beside the database can be written.
	public function writes() {
		return is_file($this->file('beat'))
			? is_writable($this->file('beat'))
			: is_writable(dirname($this->file('beat')));
	}
}
