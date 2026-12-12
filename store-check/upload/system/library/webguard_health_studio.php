<?php
/**
 * Health Studio: reads the store in portions, keeps what it found, and compares it with the time before.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Health_Studio {
	const CODE = 'module_webguard_health_studio';
	const ROUTE = 'extension/module/webguard_health_studio';
	const PRODUCTS = 800;
	const RUNS = 60;
	const PARTS = 'sold,shop,categories,products,doubles,uses,texts,theme,files,same,pictures';
	const ORDERS = 20000;
	// Changes when a check finds something else than before under the same name.
	const RULES = '2';

	private $registry;
	private $settings;
	private $buffer = [];
	private $parts = [];
	private $sold;
	private $stamp;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public function table($name) {
		return '`' . DB_PREFIX . 'webguard_health_' . $name . '`';
	}

	public static function tables() {
		return ['run', 'count', 'item', 'file', 'use', 'hide', 'change', 'copy', 'state'];
	}

	public function setting($key, $default = '') {
		$value = $this->config->get(self::CODE . '_' . $key);

		return $value === null ? $default : $value;
	}

	public function base() {
		return defined('HTTPS_CATALOG') ? HTTPS_CATALOG : HTTPS_SERVER;
	}

	public function checks() {
		return $this->part('Checks');
	}

	public function pictures() {
		return $this->part('Pictures');
	}

	public function fix() {
		return $this->part('Fix');
	}

	private function part($name) {
		if (!isset($this->parts[$name])) {
			$class = 'Webguard_Health_Studio_' . $name;
			$this->parts[$name] = new $class($this->registry, $this);
		}

		return $this->parts[$name];
	}

	// ---- text ----

	// Text of the database, readable whatever it is stored as.
	public static function text($value) {
		return self::utf8(html_entity_decode((string) self::utf8($value), ENT_QUOTES, 'UTF-8'));
	}

	public static function utf8($value) {
		$value = (string) $value;

		return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
	}

	public function quote($text, $limit = 255) {
		return "'" . $this->db->escape(mb_substr(self::utf8($text), 0, $limit, 'UTF-8')) . "'";
	}

	// Runs something that may complain, without a word of it reaching a page or the log.
	public static function quiet($do) {
		set_error_handler(function () {
			return true;
		});

		try {
			$out = $do();
		} catch (\Throwable $problem) {
			$out = false;
		}

		restore_error_handler();

		return $out;
	}

	// ---- the store's own settings, the same in admin and storefront ----

	public function s($key, $default = '') {
		if ($this->settings === null) {
			$this->settings = [];

			foreach (
				$this->db->query('SELECT `key`, value, serialized FROM `' . DB_PREFIX . 'setting` WHERE store_id = 0')
					->rows
				as $row
			) {
				$this->settings[$row['key']] = $row['serialized'] ? json_decode($row['value'], true) : $row['value'];
			}
		}

		return isset($this->settings[$key]) ? $this->settings[$key] : $default;
	}

	public function forget() {
		$this->settings = null;
	}

	public function hasSetting($key) {
		$this->s('');

		return array_key_exists($key, $this->settings);
	}

	// A sitemap of OpenCart or of any extension that names its switch so.
	public function hasSitemap() {
		$this->s('');

		foreach ($this->settings as $key => $value) {
			if (preg_match('/sitemap(_status)?$/', $key) && is_scalar($value) && (string) $value === '1') {
				return true;
			}
		}

		return false;
	}

	// Languages shoppers can choose. id => array(name, code)
	public function languages() {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT language_id, name, code FROM `' .
					DB_PREFIX .
					'language` WHERE status = 1 ORDER BY sort_order, language_id'
			)->rows
			as $row
		) {
			$out[(int) $row['language_id']] = [self::text($row['name']), $row['code']];
		}

		return $out;
	}

	public function languageId($code) {
		$row = $this->db->query(
			'SELECT language_id FROM `' .
				DB_PREFIX .
				"language` WHERE code = '" .
				$this->db->escape((string) $code) .
				"'"
		)->row;

		return $row ? (int) $row['language_id'] : 0;
	}

	public function mainLanguage() {
		return $this->languageId($this->s('config_language'));
	}

	// Names are shown in the language of the admin, else in the store's.
	public function wipe() {
		foreach (['change', 'count', 'file', 'hide', 'item', 'run', 'use'] as $name) {
			$this->db->query('DELETE FROM ' . $this->table($name));
		}

		$this->db->query(
			'DELETE FROM ' .
				$this->table('state') .
				" WHERE name IN ('current', 'work', 'beat', 'facts', 'sold', 'soldnew', 'soldpart', 'rules', 'rulesrun', 'mailed', 'problem')"
		);
	}

	public function shownLanguage() {
		$id = $this->languageId($this->s('config_admin_language'));

		return $id ? $id : $this->mainLanguage();
	}

	public function root() {
		return rtrim(str_replace('\\', '/', (string) realpath(DIR_SYSTEM . '..')), '/');
	}

	public function catalogFolder() {
		return defined('DIR_CATALOG') ? DIR_CATALOG : DIR_APPLICATION;
	}

	// ---- state ----

	public function state($name) {
		$row = $this->db->query(
			'SELECT value FROM ' . $this->table('state') . " WHERE name = '" . $this->db->escape($name) . "'"
		)->row;

		return $row ? $row['value'] : '';
	}

	public function remember($name, $value) {
		$this->db->query(
			'REPLACE INTO ' .
				$this->table('state') .
				" SET name = '" .
				$this->db->escape($name) .
				"', value = '" .
				$this->db->escape((string) $value) .
				"'"
		);
	}

	// What older rules found is not shown under the words of now.
	public function current() {
		$run = $this->state('rules') === self::RULES ? (int) $this->state('current') : 0;

		// A check that is no longer in its table is not there.
		return $run &&
			$this->db->query('SELECT run_id FROM ' . $this->table('run') . ' WHERE run_id = ' . $run . ' LIMIT 1')->row
			? $run
			: 0;
	}

	private function lock() {
		$row = $this->db->query(
			"SELECT GET_LOCK('" .
				$this->db->escape(substr('wghealth_' . DB_DATABASE . DB_PREFIX, 0, 60)) .
				"', 0) AS got"
		)->row;

		return $row && (int) $row['got'] === 1;
	}

	private function unlock() {
		$this->db->query(
			"SELECT RELEASE_LOCK('" . $this->db->escape(substr('wghealth_' . DB_DATABASE . DB_PREFIX, 0, 60)) . "')"
		);
	}

	// ---- a run ----

	// Starts over. An unfinished run before it is dropped, the finished one stays until the new one is whole.
	public function begin($how) {
		$now = date('Y-m-d H:i:s');
		$this->db->query(
			'INSERT INTO ' .
				$this->table('run') .
				" SET started = '" .
				$now .
				"', finished = NULL, how = '" .
				($how === 'weekly' ? 'weekly' : 'hand') .
				"', products = 0, pictures = 0, stops = 0, costs = 0, looks = 0, fresh = 0, gone = 0"
		);
		$run = (int) $this->db->getLastId();
		$this->db->query('DELETE FROM ' . $this->table('run') . ' WHERE finished IS NULL AND run_id <> ' . $run);
		$this->save([
			'run' => $run,
			'how' => $how,
			'part' => 0,
			'after' => 0,
			'more' => [],
			'failed' => [],
			'products' => 0,
			'all' => 0,
			'started' => $now,
			'end' => 0
		]);

		return $run;
	}

	private function save($work) {
		$this->remember('work', json_encode($work, JSON_INVALID_UTF8_SUBSTITUTE));
		$this->remember('beat', date('Y-m-d H:i:s'));
	}

	public function work() {
		$work = json_decode($this->state('work'), true);

		return is_array($work) && isset($work['run'], $work['part']) ? $work : null;
	}

	// Goes on with a run for about so many seconds. Returns where it stands.
	public function step($run, $seconds, $portion = self::PRODUCTS) {
		if (!$this->lock()) {
			return ['busy' => true];
		}

		try {
			$work = $this->work();

			if (!$work || (int) $work['run'] !== (int) $run) {
				$this->unlock();

				// Somebody else brought this very run to its end.
				return (int) $run > 0 && $this->current() === (int) $run
					? ['done' => true, 'run' => (int) $run, 'share' => 100]
					: ['stale' => true];
			}

			$parts = explode(',', self::PARTS);
			$until = microtime(true) + $seconds;
			$this->buffer = [];
			$this->stamp = [
				$this->current() ? 'new' : 'first',
				isset($work['started']) ? $work['started'] : date('Y-m-d H:i:s')
			];

			do {
				$part = isset($parts[$work['part']]) ? $parts[$work['part']] : 'end';

				if ($part === 'end') {
					if ($this->finish($work, $until)) {
						$this->stamp = null;
						$this->unlock();

						return ['done' => true, 'run' => (int) $run, 'share' => 100];
					}

					$this->save($work);

					continue;
				}

				$ready = true;

				try {
					$ready = $this->doPart($part, $work, $until, $portion);
				} catch (\Throwable $problem) {
					// A part that breaks is named as not looked at. The rest goes on.
					foreach (self::byPart($part) as $code) {
						$work['failed'][$code] = 1;
					}
				}

				$this->flush($work['run']);

				if ($ready) {
					$work['part']++;
					$work['after'] = 0;
					$work['more'] = [];
				}

				$this->save($work);
			} while (microtime(true) < $until);

			$this->stamp = null;
			$this->unlock();

			return [
				'run' => (int) $run,
				'part' => isset($parts[$work['part']]) ? $parts[$work['part']] : 'end',
				'share' => $this->share($work),
				'products' => (int) $work['products'],
				'pictures' => isset($work['more']['n']) ? (int) $work['more']['n'] : 0
			];
		} catch (\Throwable $problem) {
			$this->unlock();

			throw $problem;
		}
	}

	private function doPart($part, &$work, $until, $portion) {
		if ($part === 'sold') {
			return $this->partSold($work, $until);
		}

		if ($part === 'shop') {
			return $this->checks()->shop($work, $until);
		}

		if ($part === 'categories') {
			$this->checks()->categories($work);

			return true;
		}

		if ($part === 'products') {
			if (!$work['after']) {
				$work['all'] = (int) $this->db->query('SELECT COUNT(*) AS n FROM `' . DB_PREFIX . 'product`')->row['n'];
			}

			$rows = $this->checks()->productRows(
				'p.product_id > ' . (int) $work['after'] . ' ORDER BY p.product_id LIMIT ' . (int) $portion
			);

			if (!$rows) {
				return true;
			}

			$this->checks()->products($rows, $work);
			$work['products'] += count($rows);
			$work['after'] = (int) $rows[count($rows) - 1]['product_id'];

			return count($rows) < $portion;
		}

		if ($part === 'doubles') {
			return $this->checks()->doublesPart($work, $until);
		}

		return $this->pictures()->part($part, $work, $until);
	}

	private function share($work) {
		$from = [0, 2, 5, 7, 40, 43, 55, 62, 64, 88, 93, 98];
		$at = min((int) $work['part'], count($from) - 1);
		$in = 0;

		if ($at === 3 && !empty($work['all'])) {
			$in = min(1, $work['products'] / $work['all']);
		}

		return (int) floor($from[$at] + ($at < count($from) - 1 ? ($from[$at + 1] - $from[$at]) * $in : 0));
	}

	// How many pieces of each product were sold in 90 days, and whether any in 60. Orders have no index on their date,
	// so the newest ones are read once, some at a time, and added up.
	private function partSold(&$work, $until) {
		$order = '`' . DB_PREFIX . 'order`';

		if (!isset($work['more']['to'])) {
			$to = (int) $this->db->query('SELECT MAX(order_id) AS n FROM ' . $order)->row['n'];
			$work['more'] = ['to' => $to, 'at' => max(0, $to - self::ORDERS)];
			$this->remember('soldnew', '{}');
			// Whether the newest orders go back 90 days. If not, the numbers are at least so many.
			$oldest = $work['more']['at']
				? $this->db->query(
					'SELECT date_added FROM ' .
						$order .
						' WHERE order_id > ' .
						(int) $work['more']['at'] .
						' ORDER BY order_id LIMIT 1'
				)->row
				: [];
			$this->remember(
				'soldpart',
				$oldest && $oldest['date_added'] >= date('Y-m-d', time() - 90 * 86400) ? '1' : ''
			);
		}

		$sum = json_decode($this->state('soldnew'), true);
		$sum = is_array($sum) ? $sum : [];

		while ($work['more']['at'] < $work['more']['to']) {
			foreach (
				$this->db->query(
					"SELECT op.product_id AS id, SUM(op.quantity) AS n, MAX(o.date_added >= '" .
						date('Y-m-d', time() - 60 * 86400) .
						"') AS lately FROM " .
						$order .
						' o JOIN `' .
						DB_PREFIX .
						'order_product` op ON (op.order_id = o.order_id) WHERE o.order_id > ' .
						(int) $work['more']['at'] .
						' AND o.order_id <= ' .
						((int) $work['more']['at'] + 1000) .
						" AND o.order_status_id > 0 AND o.date_added >= '" .
						date('Y-m-d', time() - 90 * 86400) .
						"' GROUP BY op.product_id"
				)->rows
				as $row
			) {
				$id = (int) $row['id'];
				$sum[$id] = [
					(isset($sum[$id]) ? $sum[$id][0] : 0) + (int) $row['n'],
					max(isset($sum[$id]) ? $sum[$id][1] : 0, (int) $row['lately'])
				];
			}

			$work['more']['at'] += 1000;

			if (microtime(true) > $until) {
				break;
			}
		}

		$ready = $work['more']['at'] >= $work['more']['to'];
		$this->remember($ready ? 'sold' : 'soldnew', json_encode((object) $sum));
		$this->sold = null;

		return $ready;
	}

	// product => array(pieces in 90 days, whether any in 60)
	public function sold() {
		if ($this->sold === null) {
			$sum = json_decode($this->state('sold'), true);
			$this->sold = is_array($sum) ? $sum : [];
		}

		return $this->sold;
	}

	// Called by the checks. Kept back and written many at a time.
	public function found($code, $kind, $id, $ref, $name, $note = '', $off = 0, $sold = 0) {
		$this->buffer[] = [
			$code,
			$kind,
			(int) $id,
			(string) $ref,
			(string) $name,
			(string) $note,
			$off ? 1 : 0,
			(int) $sold
		];
	}

	// What the checks put down since, without writing it.
	public function take() {
		$out = $this->buffer;
		$this->buffer = [];

		return $out;
	}

	public function put($buffer) {
		$this->buffer = $buffer;
	}

	public static function markOf($i) {
		return md5($i[1] . '/' . $i[2] . '/' . $i[3]);
	}

	// Found in a run, it counts from the beginning of that run.
	public function flush($run) {
		$state = $this->stamp ? $this->stamp[0] : 'new';
		$since = $this->stamp ? $this->stamp[1] : date('Y-m-d H:i:s');

		foreach (array_chunk($this->buffer, 200) as $some) {
			$values = [];

			foreach ($some as $i) {
				$values[] =
					'(' .
					(int) $run .
					", '" .
					$i[0] .
					"', '" .
					self::markOf($i) .
					"', '" .
					$i[1] .
					"', " .
					$i[2] .
					', ' .
					$this->quote($i[3]) .
					', ' .
					$this->quote($i[4]) .
					', ' .
					$this->quote($i[5]) .
					', ' .
					$i[6] .
					", '" .
					$state .
					"', '" .
					$since .
					"', " .
					$i[7] .
					')';
			}

			$this->db->query(
				'INSERT IGNORE INTO ' .
					$this->table('item') .
					' (run_id, code, mark, kind, id, ref, name, note, off, state, since, sold) VALUES ' .
					implode(',', $values)
			);
		}

		$this->buffer = [];
	}

	// The new run takes the place of the old one only when it is whole. In stages, each safe to do again.
	private function finish(&$work, $until) {
		$stage = isset($work['end']) ? (int) $work['end'] : 0;
		$run = (int) $work['run'];
		$item = $this->table('item');
		$failed = array_keys($work['failed']);
		$in = $failed ? "'" . implode("','", array_map([$this->db, 'escape'], $failed)) . "'" : "''";
		$work['end'] = $stage + 1;

		// Nothing to compare the first run with.
		if ($stage < 4) {
			$old = (int) $this->state('current');
			$same = $this->state('rules') === self::RULES;

			if ($stage === 0 && $failed) {
				$this->db->query('DELETE FROM ' . $item . ' WHERE run_id = ' . $run . ' AND code IN (' . $in . ')');
			}

			if ($old && $stage === 1) {
				$this->db->query(
					'UPDATE ' .
						$item .
						' n JOIN ' .
						$item .
						' o ON (o.run_id = ' .
						$old .
						" AND o.code = n.code AND o.mark = n.mark AND o.state <> 'gone') SET n.state = 'still', n.since = o.since WHERE n.run_id = " .
						$run
				);
			}

			// By other rules, more or fewer are no change of the store.
			if ($old && !$same && $stage === 2) {
				$this->db->query(
					'UPDATE ' . $item . " SET state = 'first' WHERE run_id = " . $run . " AND state = 'new'"
				);
			}

			if ($old && $same && $stage === 2) {
				// A check the run before did not know or could not make has nothing to compare with.
				$known = [];

				foreach (
					$this->db->query(
						'SELECT code FROM ' . $this->table('count') . ' WHERE run_id = ' . $old . ' AND failed = 0'
					)->rows
					as $row
				) {
					$known[] = "'" . $this->db->escape($row['code']) . "'";
				}

				$this->db->query(
					'UPDATE ' .
						$item .
						" SET state = 'first' WHERE run_id = " .
						$run .
						" AND state = 'new'" .
						($known ? ' AND code NOT IN (' . implode(',', $known) . ')' : '')
				);
				// What could not be looked at this time stays as it was.
				$this->db->query(
					'INSERT IGNORE INTO ' .
						$item .
						' (run_id, code, mark, kind, id, ref, name, note, off, state, since, sold) SELECT ' .
						$run .
						", code, mark, kind, id, ref, name, note, off, 'still', since, sold FROM " .
						$item .
						' WHERE run_id = ' .
						$old .
						" AND state <> 'gone' AND code IN (" .
						$in .
						')'
				);
			}

			if ($old && $same && $stage === 3) {
				$this->db->query(
					'INSERT IGNORE INTO ' .
						$item .
						' (run_id, code, mark, kind, id, ref, name, note, off, state, since, sold) SELECT ' .
						$run .
						", o.code, o.mark, o.kind, o.id, o.ref, o.name, o.note, o.off, 'gone', o.since, o.sold FROM " .
						$item .
						' o LEFT JOIN ' .
						$item .
						' n ON (n.run_id = ' .
						$run .
						' AND n.code = o.code AND n.mark = o.mark) WHERE o.run_id = ' .
						$old .
						" AND o.state <> 'gone' AND n.code IS NULL"
				);
				// A deleted product is gone, which is not the same as put right.
				$this->db->query(
					'UPDATE ' .
						$item .
						' i LEFT JOIN `' .
						DB_PREFIX .
						"product` p ON (p.product_id = i.id) SET i.note = 'The product was deleted' WHERE i.run_id = " .
						$run .
						" AND i.state = 'gone' AND i.kind = 'product' AND p.product_id IS NULL"
				);
			}

			return false;
		}

		if ($stage === 4) {
			$work['old'] = $this->current();
			$this->commit($run, $work);

			return false;
		}

		// What is left of earlier runs goes away some at a time.
		foreach (['item', 'file', 'use'] as $name) {
			do {
				$this->db->query('DELETE FROM ' . $this->table($name) . ' WHERE run_id <> ' . $run . ' LIMIT 4000');

				if ((int) $this->db->countAffected() < 4000) {
					break;
				}

				if (microtime(true) > $until) {
					return false;
				}
			} while (true);
		}

		$this->db->query('DELETE FROM ' . $this->table('state') . " WHERE name IN ('work', 'beat', 'soldnew')");

		if ($work['how'] === 'weekly') {
			$this->digest($run, (int) $work['old']);
		}

		return true;
	}

	private function commit($run, $work) {
		$item = $this->table('item');
		$now = date('Y-m-d H:i:s');
		$counts = [];

		foreach (
			$this->db->query(
				"SELECT code, COALESCE(SUM(state <> 'gone' AND off = 0), 0) AS n, COALESCE(SUM(state = 'new' AND off = 0), 0) AS fresh, COALESCE(SUM(state = 'gone' AND off = 0), 0) AS gone, COALESCE(SUM(state <> 'gone' AND off = 1), 0) AS off FROM " .
					$item .
					' WHERE run_id = ' .
					$run .
					' GROUP BY code'
			)->rows
			as $row
		) {
			$counts[$row['code']] = $row;
		}

		$this->db->query('DELETE FROM ' . $this->table('count') . ' WHERE run_id = ' . $run);
		$sum = [0, 0, 0, 0, 0, 0];
		$hidden = $this->hidden($run);
		$values = [];
		// A part of the folder that was not read may hold what was not found.
		$facts = isset($work['facts']) ? $work['facts'] : [];
		$part = !empty($facts['partial']) || !empty($facts['unread']);

		foreach (self::all() as $code => $check) {
			$c = isset($counts[$code]) ? $counts[$code] : ['n' => 0, 'fresh' => 0, 'gone' => 0, 'off' => 0];
			$bad =
				isset($work['failed'][$code]) ||
				($part &&
					$check[0] === 'picture' &&
					!(int) $c['n'] &&
					!in_array($code, ['pic_missing', 'pic_text'], true))
					? 1
					: 0;
			$values[] =
				'(' .
				$run .
				", '" .
				$code .
				"', " .
				(int) $c['n'] .
				', ' .
				(int) $c['fresh'] .
				', ' .
				(int) $c['gone'] .
				', ' .
				(int) $c['off'] .
				', ' .
				$bad .
				", '" .
				$now .
				"')";

			// What could not be checked counts neither as found nor as fine, and what could be counts nowhere.
			if (!isset($hidden['all'][$code]) && !$bad && !in_array($code, self::unsure(), true)) {
				$sum[$check[1]] += (int) $c['n'];
				$sum[4] += (int) $c['fresh'];
				$sum[5] += (int) $c['gone'];
			}
		}

		$this->db->query(
			'INSERT INTO ' .
				$this->table('count') .
				' (run_id, code, n, fresh, gone, off, failed, checked) VALUES ' .
				implode(',', $values)
		);
		$this->db->query(
			'UPDATE ' .
				$this->table('run') .
				" SET finished = '" .
				$now .
				"', products = " .
				(int) $work['products'] .
				', pictures = ' .
				(int) $this->db->query(
					'SELECT COUNT(*) AS n FROM ' .
						$this->table('file') .
						' WHERE run_id = ' .
						$run .
						" AND kind <> 'other' AND kind <> 'code'"
				)->row['n'] .
				', stops = ' .
				$sum[1] .
				', costs = ' .
				$sum[2] .
				', looks = ' .
				$sum[3] .
				', fresh = ' .
				$sum[4] .
				', gone = ' .
				$sum[5] .
				' WHERE run_id = ' .
				$run
		);
		$this->remember('facts', json_encode($facts));

		if ($this->state('rules') !== self::RULES) {
			$this->remember('rulesrun', $run);
		}

		$this->remember('current', $run);
		$this->remember('rules', self::RULES);
		$keep = $this->db->query(
			'SELECT run_id FROM ' .
				$this->table('run') .
				' WHERE finished IS NOT NULL ORDER BY run_id DESC LIMIT ' .
				(self::RUNS - 1) .
				', 1'
		)->row;

		if ($keep) {
			$this->db->query('DELETE FROM ' . $this->table('run') . ' WHERE run_id < ' . (int) $keep['run_id']);
			$this->db->query('DELETE FROM ' . $this->table('count') . ' WHERE run_id < ' . (int) $keep['run_id']);
		}
	}

	// ---- what the owner does not want to see ----

	public function hidden($run) {
		$out = ['all' => [], 'some' => []];

		// What older rules found is shown nowhere, also not on Home.
		if ((int) $run && (int) $run === (int) $this->state('current') && !$this->current()) {
			foreach (array_keys(self::all()) as $code) {
				$out['all'][$code] = ['reason' => '', 'until' => null, 'change' => false];
			}

			return $out;
		}

		foreach (
			$this->db->query(
				'SELECT h.code, h.seen, h.reason, h.until, (SELECT COUNT(*) FROM ' .
					$this->table('item') .
					' i WHERE i.run_id = ' .
					(int) $run .
					" AND i.code = h.code AND i.state <> 'gone' AND i.off = 0) AS n FROM " .
					$this->table('hide') .
					" h WHERE h.mark = '' AND (h.until IS NULL OR h.until > '" .
					date('Y-m-d') .
					"')"
			)->rows
			as $row
		) {
			// Until it changes: until there are more of them.
			if ($row['seen'] === '' || (int) $row['n'] <= (int) $row['seen']) {
				$out['all'][$row['code']] = [
					'reason' => $row['reason'],
					'until' => $row['until'],
					'change' => $row['seen'] !== ''
				];
			}
		}

		foreach (
			$this->db->query(
				"SELECT i.code, COUNT(*) AS n, COALESCE(SUM(i.state = 'new'), 0) AS fresh FROM " .
					$this->table('hide') .
					' h JOIN ' .
					$this->table('item') .
					' i ON (i.run_id = ' .
					(int) $run .
					" AND i.code = h.code AND i.mark = h.mark AND i.off = 0 AND i.state <> 'gone') WHERE " .
					$this->ignoring() .
					' GROUP BY i.code'
			)->rows
			as $row
		) {
			$out['some'][$row['code']] = [(int) $row['n'], (int) $row['fresh']];
		}

		return $out;
	}

	// When an ignored thing (h) is still ignored: the date is not reached, and it (i) is what it was.
	public function ignoring() {
		return "h.mark <> '' AND (h.until IS NULL OR h.until > '" .
			date('Y-m-d') .
			"') AND (h.seen = '' OR h.seen = MD5(i.note))";
	}

	// ---- reading ----

	public function run($id) {
		return $this->db->query('SELECT * FROM ' . $this->table('run') . ' WHERE run_id = ' . (int) $id)->row;
	}

	// $may says whether the person may see what a check is about.
	public function overview($may) {
		$run = $this->current();
		$out = [
			'run' => $run ? $this->run($run) : null,
			'findings' => [],
			'fine' => [],
			'could' => [],
			'left' => false,
			'failed' => [],
			'hidden' => [],
			'closed' => 0,
			'work' => null,
			'older' => !$run && (int) $this->state('current') > 0 && $this->state('rules') !== self::RULES,
			'soldpart' => $this->state('soldpart') === '1',
			'part' => false
		];
		$work = $this->work();

		if ($work) {
			$out['work'] = [
				'run' => (int) $work['run'],
				'how' => $work['how'],
				'share' => $this->share($work),
				'beat' => $this->state('beat')
			];
		}

		if (!$run) {
			return $out;
		}

		$hidden = $this->hidden($run);
		$all = self::all();
		$more = [];
		$out['stores'] = $this->otherStores();
		$facts = json_decode($this->state('facts'), true);
		$out['part'] = is_array($facts) && (!empty($facts['partial']) || !empty($facts['unread']));
		$out['left'] = !$this->showsCould();
		$out['first'] = !$this->db->query(
			'SELECT run_id FROM ' .
				$this->table('run') .
				' WHERE finished IS NOT NULL AND run_id < ' .
				$run .
				' AND run_id >= ' .
				$this->rulesRun() .
				' LIMIT 1'
		)->row;

		foreach (
			$this->db->query(
				'SELECT i.code, MIN(i.since) AS since, COALESCE(SUM(i.sold), 0) AS sold FROM ' .
					$this->table('item') .
					' i LEFT JOIN ' .
					$this->table('hide') .
					' h ON (h.code = i.code AND h.mark = i.mark AND ' .
					$this->ignoring() .
					') WHERE i.run_id = ' .
					$run .
					" AND i.off = 0 AND i.state <> 'gone' AND h.code IS NULL GROUP BY i.code"
			)->rows
			as $row
		) {
			$more[$row['code']] = $row;
		}

		foreach ($this->db->query('SELECT * FROM ' . $this->table('count') . ' WHERE run_id = ' . $run)->rows as $row) {
			$code = $row['code'];

			if (!isset($all[$code])) {
				continue;
			}

			if (!$may($code)) {
				$out['closed']++;
				continue;
			}

			$some = isset($hidden['some'][$code]) ? $hidden['some'][$code] : [0, 0];
			$one = [
				'code' => $code,
				'n' => max(0, (int) $row['n'] - $some[0]),
				'fresh' => max(0, (int) $row['fresh'] - $some[1]),
				'gone' => (int) $row['gone'],
				'off' => (int) $row['off'],
				'hidden' => $some[0],
				'checked' => $row['checked'],
				'since' => isset($more[$code]) ? $more[$code]['since'] : '',
				'sold' => isset($more[$code]) ? (int) $more[$code]['sold'] : 0
			];

			if ((int) $row['failed']) {
				$out['failed'][] = $one;

				continue;
			}

			if (isset($hidden['all'][$code])) {
				if ($one['n']) {
					$out['hidden'][] = $one + $hidden['all'][$code];
				}
			} elseif ($one['n']) {
				if (!in_array($code, self::unsure(), true)) {
					$out['findings'][] = $one;
				} elseif (!$out['left']) {
					$out['could'][] = $one;
				}
			} else {
				$out['fine'][] = $one;
			}
		}

		// Our order: urgent, the security in it after the rest, important, minor. In urgent the whole store before single
		// products, then what was ordered most.
		$order = ['stop' => 0, 'cost' => 2, 'look' => 3];
		$security = self::security();
		usort($out['findings'], function ($a, $b) use ($all, $order, $security) {
			$x = $order[self::effect($a['code'])] + (in_array($a['code'], $security, true) ? 1 : 0);
			$y = $order[self::effect($b['code'])] + (in_array($b['code'], $security, true) ? 1 : 0);

			if ($x !== $y) {
				return $x - $y;
			}

			$i = $x === 0 && $all[$a['code']][0] === 'shop' ? 0 : 1;
			$j = $x === 0 && $all[$b['code']][0] === 'shop' ? 0 : 1;

			if ($i !== $j) {
				return $i - $j;
			}

			return $a['sold'] !== $b['sold']
				? $b['sold'] - $a['sold']
				: ($all[$a['code']][2] !== $all[$b['code']][2]
					? $all[$b['code']][2] - $all[$a['code']][2]
					: strcmp($a['code'], $b['code']));
		});

		// Where there is one thing to say, it is said right away.
		foreach (['findings', 'could'] as $list) {
			foreach ($out[$list] as &$one) {
				if ($one['n'] === 1) {
					$item = $this->db->query(
						'SELECT i.name, i.note, i.kind, i.id, i.ref, i.mark FROM ' .
							$this->table('item') .
							' i LEFT JOIN ' .
							$this->table('hide') .
							' h ON (h.code = i.code AND h.mark = i.mark AND ' .
							$this->ignoring() .
							') WHERE i.run_id = ' .
							$run .
							" AND i.code = '" .
							$one['code'] .
							"' AND i.off = 0 AND i.state <> 'gone' AND h.code IS NULL LIMIT 1"
					)->row;
					$one['only'] = $item ? $item : null;
				} else {
					$one['names'] = [];

					foreach (
						$this->db->query(
							'SELECT i.name FROM ' .
								$this->table('item') .
								' i LEFT JOIN ' .
								$this->table('hide') .
								' h ON (h.code = i.code AND h.mark = i.mark AND ' .
								$this->ignoring() .
								') WHERE i.run_id = ' .
								$run .
								" AND i.code = '" .
								$one['code'] .
								"' AND i.off = 0 AND i.state <> 'gone' AND h.code IS NULL ORDER BY i.sold DESC, i.name, i.id, i.mark LIMIT 2"
						)->rows
						as $item
					) {
						$one['names'][] = $item['name'];
					}
				}
			}

			unset($one);
		}

		return $out;
	}

	// The first run by the rules of now.
	public function rulesRun() {
		return $this->state('rules') === self::RULES ? (int) $this->state('rulesrun') : 0;
	}

	// The owner can leave out what cannot be known for sure.
	public function showsCould() {
		return $this->setting('could', '1') !== '0';
	}

	// The stores beside the main one. They are not checked, and that is said.
	public function otherStores() {
		$out = [];

		foreach (
			$this->db->query('SELECT name FROM `' . DB_PREFIX . 'store` ORDER BY store_id LIMIT 20')->rows
			as $row
		) {
			$out[] = self::text($row['name']);
		}

		return $out;
	}

	// Pictures of the things found, small and some at a time. mark => address, '' where there is none.
	// Without marks: of the first three products of a check.
	public function thumbs($code, $marks, $seconds) {
		$run = $this->current();
		$all = self::all();
		$until = microtime(true) + $seconds;
		$where = '';

		if ($marks) {
			$in = [];

			foreach ($marks as $mark) {
				$in[] = "'" . $this->db->escape($mark) . "'";
			}

			$where = ' AND i.mark IN (' . implode(',', $in) . ')';
		}

		$rows = $this->db->query(
			'SELECT i.mark, i.name, i.kind, i.id, i.ref, p.image FROM ' .
				$this->table('item') .
				' i LEFT JOIN `' .
				DB_PREFIX .
				"product` p ON (i.kind = 'product' AND p.product_id = i.id) LEFT JOIN " .
				$this->table('hide') .
				' h ON (h.code = i.code AND h.mark = i.mark AND ' .
				$this->ignoring() .
				') WHERE i.run_id = ' .
				$run .
				" AND i.code = '" .
				$this->db->escape($code) .
				"'" .
				($marks
					? $where . ' LIMIT 100'
					: " AND i.off = 0 AND i.state <> 'gone' AND h.code IS NULL ORDER BY i.sold DESC, i.name, i.id, i.mark LIMIT 3")
		)->rows;
		$out = [];

		foreach ($rows as $row) {
			if ($out && microtime(true) > $until) {
				break;
			}

			$path =
				$row['kind'] === 'product' && $all[$code][0] !== 'picture'
					? Webguard_Health_Studio_Pictures::path($row['image'])
					: ($all[$code][0] === 'picture'
						? $row['ref']
						: '');
			$out[] = [$row['mark'], $this->pictures()->thumb($path), $row['name']];
		}

		return $out;
	}

	// The things behind a number. $what: now, new, gone, hidden.
	public function items($code, $what, $off, $find, $page, $limit = 50) {
		if (!$this->showsCould() && in_array($code, self::unsure(), true)) {
			return ['rows' => [], 'count' => 0];
		}

		$run = $this->current();
		$where = 'i.run_id = ' . $run . " AND i.code = '" . $this->db->escape($code) . "'";
		$where .= $what === 'gone' ? " AND i.state = 'gone'" : " AND i.state <> 'gone'";
		$where .= $what === 'new' ? " AND i.state = 'new'" : '';
		$where .= $off ? '' : ' AND i.off = 0';
		$where .= $what === 'hidden' ? ' AND h.code IS NOT NULL' : ' AND h.code IS NULL';

		if ($find !== '') {
			$like = "'%" . $this->db->escape(addcslashes($find, '\\%_')) . "%'";
			$where .= ' AND (i.name LIKE ' . $like . ' OR i.note LIKE ' . $like . ' OR i.ref LIKE ' . $like . ')';
		}

		$from =
			' FROM ' .
			$this->table('item') .
			' i LEFT JOIN ' .
			$this->table('hide') .
			' h ON (h.code = i.code AND h.mark = i.mark AND ' .
			$this->ignoring() .
			') WHERE ' .
			$where;

		return [
			'rows' => $this->db->query(
				'SELECT i.mark, i.kind, i.id, i.ref, i.name, i.note, i.off, i.state, i.since, i.sold, h.reason, h.until, h.seen' .
					$from .
					" ORDER BY i.off, i.state <> 'new', i.sold DESC, i.name, i.id, i.mark LIMIT " .
					max(0, (int) $page) * (int) $limit .
					', ' .
					(int) $limit
			)->rows,
			'count' => (int) $this->db->query('SELECT COUNT(*) AS n' . $from)->row['n']
		];
	}

	public function history($may) {
		$rows = $this->db->query(
			'SELECT run_id, started, finished, how, products, pictures, stops, costs, looks, fresh, gone FROM ' .
				$this->table('run') .
				' WHERE finished IS NOT NULL ORDER BY run_id DESC LIMIT ' .
				self::RUNS
		)->rows;
		$allowed = [];

		$sure = 0;

		foreach (self::all() as $code => $check) {
			if (in_array($code, self::unsure(), true)) {
				continue;
			}

			$sure++;

			if ($may($code)) {
				$allowed[] = "'" . $code . "'";
			}
		}

		// A person who may not see everything gets the sums of what they may see.
		if ($rows && count($allowed) < $sure) {
			$sums = [];

			foreach (
				$allowed
					? $this->db->query(
						'SELECT run_id, code, n, fresh, gone FROM ' .
							$this->table('count') .
							' WHERE code IN (' .
							implode(',', $allowed) .
							')'
					)->rows
					: []
				as $c
			) {
				$check = self::all()[$c['code']];
				$key = [1 => 'stops', 2 => 'costs', 3 => 'looks'][$check[1]];

				foreach ([$key => 'n', 'fresh' => 'fresh', 'gone' => 'gone'] as $to => $of) {
					$sums[$c['run_id']][$to] =
						(isset($sums[$c['run_id']][$to]) ? $sums[$c['run_id']][$to] : 0) + (int) $c[$of];
				}
			}

			foreach ($rows as &$row) {
				foreach (['stops', 'costs', 'looks', 'fresh', 'gone'] as $key) {
					$row[$key] = isset($sums[$row['run_id']][$key]) ? $sums[$row['run_id']][$key] : 0;
				}
			}

			unset($row);
		}

		$counts = [];

		if ($rows && $allowed) {
			foreach (
				$this->db->query(
					'SELECT code, n, fresh, gone FROM ' .
						$this->table('count') .
						' WHERE run_id = ' .
						(int) $rows[0]['run_id'] .
						' AND code IN (' .
						implode(',', $allowed) .
						') AND (fresh > 0 OR gone > 0 OR n > 0)'
				)->rows
				as $row
			) {
				$counts[] = [
					'code' => $row['code'],
					'n' => (int) $row['n'],
					'fresh' => (int) $row['fresh'],
					'gone' => (int) $row['gone']
				];
			}
		}

		return ['runs' => $rows, 'counts' => $counts, 'rules' => $this->rulesRun()];
	}

	// What changed in an earlier run. The things themselves are kept for the last run only.
	public function runCounts($run, $may) {
		$out = [];

		foreach (
			$this->db->query(
				'SELECT code, n, fresh, gone FROM ' .
					$this->table('count') .
					' WHERE run_id = ' .
					(int) $run .
					' AND (fresh > 0 OR gone > 0)'
			)->rows
			as $row
		) {
			if (
				isset(self::all()[$row['code']]) &&
				!in_array($row['code'], self::unsure(), true) &&
				$may($row['code'])
			) {
				$out[] = [
					'code' => $row['code'],
					'n' => (int) $row['n'],
					'fresh' => (int) $row['fresh'],
					'gone' => (int) $row['gone']
				];
			}
		}

		return $out;
	}

	// ---- one check or one thing again ----

	// Returns fixed, still or unsure (cannot be told without a whole check).
	public function recheck($code, $mark, $after, $seconds) {
		$run = $this->current();
		$all = self::all();

		if (!$run || !isset($all[$code])) {
			return ['state' => 'unsure', 'done' => true];
		}

		if (!$this->lock()) {
			return ['busy' => true];
		}

		try {
			$part = $all[$code][3];
			$out = ['state' => 'still', 'fixed' => 0, 'after' => '', 'done' => true];

			if ($part === 'products' && $mark === '' && $after === '') {
				$this->sold = null;
			}

			if (in_array($part, ['shop', 'categories', 'doubles'], true)) {
				$out = $this->recheckPart($run, $part, $code, $mark);
			} else {
				$until = microtime(true) + $seconds;
				$out['after'] = $after;
				$many = $part === 'products' ? 100 : 25;

				do {
					$rows = $this->db->query(
						'SELECT * FROM ' .
							$this->table('item') .
							' WHERE run_id = ' .
							$run .
							" AND code = '" .
							$code .
							"' AND state <> 'gone' AND " .
							($mark !== ''
								? "mark = '" . $this->db->escape($mark) . "'"
								: "off = 0 AND mark > '" .
									$this->db->escape($out['after']) .
									"' ORDER BY mark LIMIT " .
									$many)
					)->rows;
					$out['done'] = $mark !== '' || count($rows) < $many;

					if ($part === 'products' && $rows) {
						$marks = [];

						foreach ($this->checks()->someAgain(array_column($rows, 'id')) as $touched => $yes) {
							$this->recount($run, $touched);
						}

						foreach ($rows as $row) {
							$marks[] = "'" . $row['mark'] . "'";
							$out['after'] = $row['mark'];
						}

						$left = (int) $this->db->query(
							'SELECT COUNT(*) AS n FROM ' .
								$this->table('item') .
								' WHERE run_id = ' .
								$run .
								" AND code = '" .
								$code .
								"' AND state <> 'gone' AND mark IN (" .
								implode(',', $marks) .
								')'
						)->row['n'];
						$out['fixed'] += count($rows) - $left;
						$out['state'] = $left ? 'still' : 'fixed';
					} else {
						foreach ($rows as $row) {
							$state = $this->pictures()->still($row);

							if ($state === 'fixed') {
								$this->db->query(
									'UPDATE ' .
										$this->table('item') .
										" SET state = 'gone' WHERE run_id = " .
										$run .
										" AND code = '" .
										$code .
										"' AND mark = '" .
										$row['mark'] .
										"'"
								);
							}

							$out['fixed'] += $state === 'fixed' ? 1 : 0;
							$out['state'] = $state;
							$out['after'] = $row['mark'];

							if (microtime(true) > $until && $mark === '') {
								$out['done'] = false;

								break;
							}
						}
					}
				} while (!$out['done'] && microtime(true) < $until);
			}

			$this->recount($run, $code);
			$this->unlock();

			return $out;
		} catch (\Throwable $problem) {
			$this->unlock();

			throw $problem;
		}
	}

	private function recheckPart($run, $part, $code, $mark) {
		$work = ['run' => $run, 'failed' => []];
		$this->buffer = [];

		if ($part === 'doubles') {
			$this->checks()->doubles($work, null, $code);
		} elseif ($part === 'shop') {
			$this->checks()->shop($work, null, $code);
		} else {
			try {
				$this->checks()->categories($work);
			} catch (\Throwable $problem) {
				$work['failed'][$code] = 1;
			}
		}

		$now = [];

		foreach ($this->take() as $i) {
			if ($i[0] === $code) {
				$now[self::markOf($i)] = $i;
			}
		}

		if (isset($work['failed'][$code])) {
			$this->db->query(
				'UPDATE ' .
					$this->table('count') .
					' SET failed = 1 WHERE run_id = ' .
					$run .
					" AND code = '" .
					$code .
					"'"
			);

			return ['state' => 'unsure', 'fixed' => 0, 'done' => true];
		}

		$fixed = 0;
		$state = 'still';

		foreach (
			$this->db->query(
				'SELECT mark, state FROM ' .
					$this->table('item') .
					' WHERE run_id = ' .
					$run .
					" AND code = '" .
					$code .
					"'"
			)->rows
			as $row
		) {
			if (!isset($now[$row['mark']]) && $row['state'] !== 'gone') {
				$this->db->query(
					'UPDATE ' .
						$this->table('item') .
						" SET state = 'gone' WHERE run_id = " .
						$run .
						" AND code = '" .
						$code .
						"' AND mark = '" .
						$row['mark'] .
						"'"
				);
				$fixed++;
				$state = $mark === '' || $mark === $row['mark'] ? 'fixed' : $state;
			} elseif (isset($now[$row['mark']])) {
				$this->db->query(
					'UPDATE ' .
						$this->table('item') .
						' SET note = ' .
						$this->quote($now[$row['mark']][5]) .
						", state = IF(state = 'gone', 'still', state) WHERE run_id = " .
						$run .
						" AND code = '" .
						$code .
						"' AND mark = '" .
						$row['mark'] .
						"'"
				);
			}
		}

		$this->put(array_values($now));
		$this->flush($run);
		$this->db->query(
			'UPDATE ' . $this->table('count') . ' SET failed = 0 WHERE run_id = ' . $run . " AND code = '" . $code . "'"
		);

		return ['state' => $mark === '' ? ($now ? 'still' : 'fixed') : $state, 'fixed' => $fixed, 'done' => true];
	}

	public function recount($run, $code) {
		$row = $this->db->query(
			"SELECT COALESCE(SUM(state <> 'gone' AND off = 0), 0) AS n, COALESCE(SUM(state = 'new' AND off = 0), 0) AS fresh, COALESCE(SUM(state = 'gone' AND off = 0), 0) AS gone, COALESCE(SUM(state <> 'gone' AND off = 1), 0) AS off FROM " .
				$this->table('item') .
				' WHERE run_id = ' .
				(int) $run .
				" AND code = '" .
				$this->db->escape($code) .
				"'"
		)->row;
		$this->db->query(
			'UPDATE ' .
				$this->table('count') .
				' SET n = ' .
				(int) $row['n'] .
				', fresh = ' .
				(int) $row['fresh'] .
				', gone = ' .
				(int) $row['gone'] .
				', off = ' .
				(int) $row['off'] .
				", checked = '" .
				date('Y-m-d H:i:s') .
				"' WHERE run_id = " .
				(int) $run .
				" AND code = '" .
				$this->db->escape($code) .
				"'"
		);
	}

	// Gives up a run that is not finished.
	public function stop() {
		$this->stamp = null;
		$this->db->query('DELETE FROM ' . $this->table('state') . " WHERE name IN ('work', 'beat', 'soldnew')");
		$run = (int) $this->state('current');

		foreach (['item', 'file', 'use'] as $name) {
			$this->db->query('DELETE FROM ' . $this->table($name) . ' WHERE run_id <> ' . $run);
		}

		$this->db->query('DELETE FROM ' . $this->table('run') . ' WHERE finished IS NULL');
	}

	// What somebody who helps needs to know. No customers, no keys, no passwords.
	public function support() {
		$mysql = $this->db->query('SELECT VERSION() AS v')->row;
		$codes = [];

		foreach ($this->languages() as $language) {
			$codes[] = $language[1];
		}

		$lines = [
			'OpenCart ' . VERSION,
			'PHP ' . PHP_VERSION . ', memory ' . ini_get('memory_limit'),
			'Database ' . $mysql['v'],
			'Theme ' . $this->s('config_theme'),
			'Languages ' . implode(', ', $codes),
			''
		];
		$types = [];

		foreach (
			$this->db->query('SELECT type, code FROM `' . DB_PREFIX . 'extension` ORDER BY type, code')->rows
			as $row
		) {
			$key = $row['type'] . '_' . $row['code'] . '_status';
			$types[$row['type']][] =
				$row['code'] . ($this->hasSetting($key) ? ($this->s($key) ? ' (on)' : ' (off)') : '');
		}

		foreach ($types as $type => $codes) {
			$lines[] = ucfirst($type) . ': ' . implode(', ', $codes);
		}

		$lines[] = '';
		$run = $this->current();

		foreach (
			$run
				? $this->db->query(
					'SELECT code, n, failed, checked FROM ' .
						$this->table('count') .
						' WHERE run_id = ' .
						$run .
						' AND (n > 0 OR failed = 1) ORDER BY code'
				)->rows
				: []
			as $row
		) {
			if (!$this->showsCould() && in_array($row['code'], self::unsure(), true)) {
				continue;
			}

			$lines[] =
				$row['code'] .
				' ' .
				((int) $row['failed'] ? 'could not check' : (int) $row['n']) .
				(in_array($row['code'], self::unsure(), true) ? ', could be, needs review' : '') .
				' (' .
				$row['checked'] .
				')';
		}

		return self::utf8(implode("\n", $lines));
	}

	// How much is kept in the store.
	public function size() {
		$bytes = 0;

		foreach (
			$this->db->query(
				"SHOW TABLE STATUS LIKE '" . $this->db->escape(addcslashes(DB_PREFIX . 'webguard_health_', '_%')) . "%'"
			)->rows
			as $row
		) {
			$bytes += (int) $row['Data_length'] + (int) $row['Index_length'];
		}

		return [
			'tables' => $bytes,
			'copies' => (int) $this->db->query('SELECT COALESCE(SUM(is_), 0) AS n FROM ' . $this->table('copy'))->row[
				'n'
			]
		];
	}

	// ---- every week ----

	// After a page of the storefront has been sent. A small piece at a time.
	public function traffic() {
		if (!$this->setting('weekly')) {
			return;
		}

		$state = [];

		foreach (
			$this->db->query('SELECT name, value FROM ' . $this->table('state') . " WHERE name IN ('next', 'beat')")
				->rows
			as $row
		) {
			$state[$row['name']] = $row['value'];
		}

		$now = date('Y-m-d H:i:s');

		if (!empty($state['beat'])) {
			// A store with a lot to do right now is left alone.
			$busy = $this->db->query("SHOW GLOBAL STATUS LIKE 'Threads_running'")->row;

			if ($busy && (int) $busy['Value'] > 12) {
				return;
			}

			// Somebody is at it, or a piece was done a moment ago.
			if ($state['beat'] > date('Y-m-d H:i:s', time() - 5)) {
				return;
			}

			$work = $this->work();

			if ($work && $work['how'] === 'weekly') {
				$this->step($work['run'], 0.25, 80);

				return;
			}

			// A run by hand that stands still for an hour was given up.
			if ($state['beat'] > date('Y-m-d H:i:s', time() - 3600)) {
				return;
			}
		}

		if (!empty($state['next']) && $state['next'] <= $now) {
			$this->remember('next', date('Y-m-d H:i:s', time() + 7 * 86400));
			$this->begin('weekly');
		}
	}

	// One email after a weekly run, and only when there is something new in it. The first group is told at once,
	// the rest when it was there at two checks one after the other.
	private function digest($run, $old) {
		if (!$this->setting('digest') || !$old) {
			return;
		}

		$hidden = $this->hidden($run);
		$before = $this->run($old);
		$lines = [];
		$sum = 0;
		$language = [];
		$folder = $this->state('admin');
		$file =
			$this->root() .
			'/' .
			($folder !== '' ? basename($folder) : 'admin') .
			'/language/en-gb/extension/module/webguard_health_studio.php';

		if (is_file($file)) {
			$_ = [];
			require $file;
			$language = $_;
		}

		$was = [];

		foreach (
			$this->db->query('SELECT code, fresh FROM ' . $this->table('count') . ' WHERE run_id = ' . (int) $old)->rows
			as $row
		) {
			$was[$row['code']] = (int) $row['fresh'];
		}

		foreach (self::all() as $code => $check) {
			// What could be is never mailed.
			if (
				isset($hidden['all'][$code]) ||
				in_array($code, self::unsure(), true) ||
				($check[1] > 1 && empty($was[$code]))
			) {
				continue;
			}

			$found =
				' FROM ' .
				$this->table('item') .
				' i JOIN ' .
				$this->table('count') .
				' c ON (c.run_id = i.run_id AND c.code = i.code AND c.failed = 0) LEFT JOIN ' .
				$this->table('hide') .
				' h ON (h.code = i.code AND h.mark = i.mark AND ' .
				$this->ignoring() .
				') WHERE i.run_id = ' .
				(int) $run .
				" AND i.code = '" .
				$code .
				"' AND i.off = 0 AND h.code IS NULL AND " .
				($check[1] === 1
					? "i.state = 'new'"
					: "i.state = 'still' AND i.since = '" . $this->db->escape($before ? $before['started'] : '') . "'");
			$n = (int) $this->db->query('SELECT COUNT(*) AS n' . $found)->row['n'];

			if ($n) {
				$words = isset($language['js_c_' . $code]) ? explode('|', $language['js_c_' . $code]) : [$code, ''];
				$noun = isset($language['js_n_' . self::noun($code)])
					? explode('|', $language['js_n_' . self::noun($code)])
					: ['{n}'];
				$names = [];

				foreach (
					$this->db->query(
						'SELECT i.name' . $found . " AND i.name <> '' ORDER BY i.sold DESC, i.name LIMIT 3"
					)->rows
					as $row
				) {
					$names[] = $row['name'];
				}

				$lines[] = [
					$check[1],
					-$check[2],
					$words[0] .
					': ' .
					str_replace('{n}', $n, $n === 1 || !isset($noun[1]) ? $noun[0] : $noun[1]) .
					"\n" .
					($names
						? implode(', ', $names) .
							($n > count($names) ? ' and ' . ($n - count($names)) . ' more' : '') .
							"\n"
						: '') .
					(isset($words[1]) ? $words[1] . "\n" : '')
				];
				$sum += $n;
			}
		}

		if (!$lines) {
			return;
		}

		sort($lines);
		$text = '';

		foreach ($lines as $line) {
			$text .= $line[2] . "\n";
		}

		$to = trim((string) $this->setting('email'));
		$problem = $this->mail(
			$to !== '' ? $to : (string) $this->s('config_email'),
			$sum === 1 ? '1 new finding' : $sum . ' new findings',
			'Found by the weekly check of ' .
				date('Y-m-d H:i') .
				":\n\n" .
				$text .
				"The whole list is in your admin under WebGuard, Store Check. This email is switched off there under Settings.\n"
		);
		$this->remember('mailed', $problem === '' ? date('Y-m-d H:i:s') : '');
		$this->remember('problem', $problem);
	}

	private function mail($to, $subject, $text) {
		$error = '';

		set_error_handler(function ($level, $message) {
			if (error_reporting() & $level) {
				throw new Exception($message);
			}

			return true;
		});

		try {
			$engine = (string) $this->s('config_mail_engine');

			if (in_array($engine, ['', 'mail'], true) && !function_exists('mail')) {
				throw new \RuntimeException('PHP on this server cannot send email. Choose SMTP on the Mail tab of the store settings.');
			}

			$store = self::text($this->s('config_name'));
			$mail = new Mail($engine !== '' ? $engine : 'mail');
			$mail->parameter = $this->s('config_mail_parameter');
			$mail->smtp_hostname = $this->s('config_mail_smtp_hostname');
			$mail->smtp_username = $this->s('config_mail_smtp_username');
			$mail->smtp_password = html_entity_decode(
				(string) $this->s('config_mail_smtp_password'),
				ENT_QUOTES,
				'UTF-8'
			);
			$mail->smtp_port = $this->s('config_mail_smtp_port');
			$mail->smtp_timeout = $this->s('config_mail_smtp_timeout');
			$mail->setTo($to);
			$mail->setFrom($this->s('config_email'));
			$mail->setSender($store);
			$mail->setSubject($store . ': ' . $subject);
			$mail->setText($text);
			$mail->send();
		} catch (\Throwable $problem) {
			$error = trim(preg_replace('/\s+/', ' ', strip_tags($problem->getMessage())));
			$error = $error === '' ? 'The email could not be sent.' : mb_substr(self::utf8($error), 0, 200, 'UTF-8');
		}

		restore_error_handler();

		return $error;
	}

	// ---- the checks ----

	// code => area, our order (1 urgent, 2 important, 3 minor), weight, part, whose right, place in the admin
	public static function all() {
		static $all;

		if ($all !== null) {
			return $all;
		}

		$set = 'setting/setting';
		$pay = 'marketplace/extension';
		$all = [
			// the store itself
			'maintenance' => ['shop', 1, 100, 'shop', $set, $set, ''],
			'pay_none' => ['shop', 1, 99, 'shop', $set, $pay, '&type=payment'],
			'ext_broken' => ['shop', 1, 98, 'shop', $set, $pay, '&type=payment'],
			'ship_none' => ['shop', 1, 97, 'shop', $set, $pay, '&type=shipping'],
			'language_bad' => ['shop', 1, 96, 'shop', $set, $set, ''],
			'currency_bad' => ['shop', 1, 95, 'shop', $set, $set, ''],
			'total_off' => ['shop', 1, 94, 'shop', $set, $pay, '&type=total'],
			'pay_status' => ['shop', 1, 93, 'shop', $set, $pay, '&type=payment'],
			'pay_status_o' => ['shop', 3, 43, 'shop', $set, $pay, '&type=payment'],
			'pay_fails' => ['shop', 3, 92, 'shop', 'sale/order', $pay, '&type=payment'],
			'pay_zone' => ['shop', 1, 91, 'shop', 'sale/order', $pay, '&type=payment'],
			'ship_zone' => ['shop', 1, 90, 'shop', 'sale/order', $pay, '&type=shipping'],
			'ship_free' => ['shop', 1, 89, 'shop', $set, $pay, '&type=shipping'],
			'mail_none' => ['shop', 1, 88, 'shop', $set, $set, ''],
			'mail_smtp' => ['shop', 1, 87, 'shop', $set, $set, ''],
			'mail_off' => ['shop', 1, 86, 'shop', $set, $set, ''],
			'sender_invalid' => ['shop', 1, 85, 'shop', $set, $set, ''],
			'status_gone' => ['shop', 1, 84, 'shop', $set, $set, ''],
			'group_gone' => ['shop', 1, 83, 'shop', $set, $set, ''],
			'currency_value' => ['shop', 1, 82, 'shop', $set, 'localisation/currency', ''],
			'robots_block' => ['shop', 2, 101, 'shop', $set, '', ''],
			'https_off' => ['shop', 1, 78, 'shop', $set, '', ''],
			'leftovers' => ['shop', 1, 60, 'shop', $set, '', ''],
			'leftovers_name' => ['shop', 3, 42, 'shop', $set, '', ''],
			'install_folder' => ['shop', 1, 59, 'shop', $set, '', ''],
			'error_display' => ['shop', 1, 58, 'shop', $set, $set, ''],
			'orders_missing' => ['shop', 2, 90, 'shop', 'sale/order', 'sale/order', '&filter_order_status_id=0'],
			'sender_mailbox' => ['shop', 2, 76, 'shop', $set, $set, ''],
			'alert_off' => ['shop', 2, 75, 'shop', $set, $set, ''],
			'terms_broken' => ['shop', 2, 74, 'shop', $set, $set, ''],
			'tax_empty' => ['shop', 3, 73, 'shop', $set, 'localisation/tax_class', ''],
			'currency_old' => ['shop', 3, 72, 'shop', $set, 'localisation/currency', ''],
			'coupon_off' => ['shop', 2, 71, 'shop', $set, $pay, '&type=total'],
			'names' => ['shop', 2, 70, 'shop', $set, '', ''],
			'info_empty' => ['shop', 2, 69, 'shop', 'catalog/information', 'catalog/information', ''],
			'info_lang' => ['shop', 2, 68, 'shop', 'catalog/information', 'catalog/information', ''],
			'contact' => ['shop', 2, 67, 'shop', $set, $set, ''],
			'logo' => ['shop', 2, 66, 'shop', $set, $set, ''],
			'seo_off' => ['shop', 2, 65, 'shop', $set, $set, ''],
			'title_default' => ['shop', 2, 64, 'shop', $set, $set, ''],
			'desc_default' => ['shop', 2, 63, 'shop', $set, $set, ''],
			'sitemap_off' => ['shop', 3, 62, 'shop', $set, $pay, '&type=feed'],
			'https_half' => ['shop', 3, 44, 'shop', $set, '', ''],
			'errors_log' => ['shop', 2, 60, 'shop', 'tool/log', 'tool/log', ''],
			'sessions' => ['shop', 3, 45, 'shop', $set, '', ''],
			'storage_public' => ['shop', 3, 49, 'shop', $set, '', ''],
			'php_old' => ['shop', 3, 48, 'shop', $set, '', ''],
			'php_behind' => ['shop', 3, 47, 'shop', $set, '', ''],
			'admin_name' => ['shop', 3, 46, 'shop', 'user/user', 'user/user', ''],
			'terms_none' => ['shop', 3, 40, 'shop', $set, $set, ''],
			'icon' => ['shop', 3, 30, 'shop', $set, $set, ''],
			// products
			'p_out_sells' => ['product', 1, 81, 'products', 'catalog/product', '', ''],
			'p_opt_none' => ['product', 1, 79, 'products', 'catalog/product', '', ''],
			'p_opt_out' => ['product', 1, 77, 'products', 'catalog/product', '', ''],
			'p_min' => ['product', 1, 76, 'products', 'catalog/product', '', ''],
			'p_store' => ['product', 1, 75, 'products', 'catalog/product', '', ''],
			'p_nameless' => ['product', 1, 74, 'products', 'catalog/product', '', ''],
			'p_price' => ['product', 1, 73, 'products', 'catalog/product', '', ''],
			'p_special_zero' => ['product', 1, 72, 'products', 'catalog/product', '', ''],
			'p_download' => ['product', 1, 71, 'products', 'catalog/product', '', ''],
			'p_file' => ['product', 2, 100, 'products', 'catalog/product', '', ''],
			'p_image' => ['product', 2, 99, 'products', 'catalog/product', '', ''],
			'p_special' => ['product', 2, 96, 'products', 'catalog/product', '', ''],
			'p_discount' => ['product', 2, 95, 'products', 'catalog/product', '', ''],
			'p_cat_off' => ['product', 2, 94, 'products', 'catalog/product', '', ''],
			'p_category' => ['product', 2, 93, 'products', 'catalog/product', '', ''],
			'p_sold_out' => ['product', 2, 92, 'products', 'catalog/product', '', ''],
			'p_opt_some' => ['product', 2, 88, 'products', 'catalog/product', '', ''],
			'p_weight' => ['product', 2, 87, 'products', 'catalog/product', '', ''],
			'p_lang' => ['product', 2, 86, 'products', 'catalog/product', '', ''],
			'p_text' => ['product', 2, 85, 'products', 'catalog/product', '', ''],
			'p_tax' => ['product', 2, 84, 'products', 'catalog/product', '', ''],
			'p_model' => ['product', 3, 38, 'doubles', 'catalog/product', '', ''],
			'p_sku' => ['product', 3, 37, 'doubles', 'catalog/product', '', ''],
			'p_backorder' => ['product', 3, 36, 'products', 'catalog/product', '', ''],
			'p_special_over' => ['product', 3, 35, 'products', 'catalog/product', '', ''],
			'p_future' => ['product', 3, 34, 'products', 'catalog/product', '', ''],
			'p_url' => ['product', 3, 33, 'products', 'catalog/product', '', ''],
			// categories
			'c_lost' => ['category', 2, 83, 'categories', 'catalog/category', 'catalog/category', ''],
			'c_parent' => ['category', 2, 82, 'categories', 'catalog/category', 'catalog/category', ''],
			'c_store' => ['category', 2, 81, 'categories', 'catalog/category', 'catalog/category', ''],
			'c_lang' => ['category', 2, 80, 'categories', 'catalog/category', 'catalog/category', ''],
			'c_empty' => ['category', 2, 79, 'categories', 'catalog/category', 'catalog/category', ''],
			// pictures
			'pic_memory' => ['picture', 3, 57, 'pictures', 'catalog/product', '', ''],
			'pic_programs' => ['picture', 1, 56, 'pictures', 'common/filemanager', '', ''],
			'pic_sells' => ['picture', 2, 98, 'pictures', 'catalog/product', '', ''],
			'pic_missing' => ['picture', 2, 97, 'pictures', 'catalog/product', '', ''],
			'pic_text' => ['picture', 2, 91, 'pictures', 'catalog/product', '', ''],
			'pic_broken' => ['picture', 2, 90, 'pictures', 'catalog/product', '', ''],
			'pic_small' => ['picture', 2, 59, 'pictures', 'catalog/product', '', ''],
			'pic_type' => ['picture', 2, 58, 'pictures', 'catalog/product', '', ''],
			'pic_huge' => ['picture', 3, 29, 'pictures', 'catalog/product', '', ''],
			'pic_heavy' => ['picture', 3, 28, 'pictures', 'catalog/product', '', ''],
			'pic_wide' => ['picture', 3, 27, 'pictures', 'catalog/product', '', ''],
			'pic_same' => ['picture', 3, 26, 'same', 'catalog/product', '', ''],
			'pic_unused' => ['picture', 3, 25, 'pictures', 'catalog/product', '', ''],
			'pic_other' => ['picture', 3, 24, 'pictures', 'common/filemanager', '', '']
		];

		return $all;
	}

	// What is about who can get into the store or read its secrets. A filter, not a level.
	public static function security() {
		return ['https_off', 'leftovers', 'install_folder', 'error_display', 'pic_programs'];
	}

	// Our order: stop (urgent), cost (important), look (minor), and could, which is counted nowhere.
	public static function effect($code) {
		$all = self::all();

		if (in_array($code, self::unsure(), true)) {
			return 'could';
		}

		return $all[$code][1] === 1 ? 'stop' : ($all[$code][1] === 2 ? 'cost' : 'look');
	}

	// What a finding lists, as a word of the language file.
	public static function noun($code) {
		$nouns = [
			'method' => ['ext_broken', 'pay_status', 'pay_status_o', 'pay_fails', 'total_off'],
			'place' => ['pay_zone', 'ship_zone', 'pic_missing', 'pic_text', 'pic_sells'],
			'currency' => ['currency_value', 'currency_old'],
			'order' => ['orders_missing'],
			'file' => ['leftovers', 'leftovers_name', 'pic_programs', 'pic_other'],
			'page' => ['terms_broken', 'info_empty', 'info_lang'],
			'word' => ['names'],
			'class' => ['tax_empty'],
			'user' => ['admin_name'],
			'error' => ['errors_log'],
			'product' => ['pic_small']
		];

		foreach ($nouns as $noun => $codes) {
			if (in_array($code, $codes, true)) {
				return $noun;
			}
		}

		$all = self::all();
		$areas = ['product' => 'product', 'category' => 'category', 'picture' => 'picture'];

		return isset($areas[$all[$code][0]]) ? $areas[$all[$code][0]] : 'setting';
	}

	// What cannot be known for sure. Marked, last, counted nowhere, never mailed.
	public static function unsure() {
		return [
			'pay_fails',
			'pay_status_o',
			'sitemap_off',
			'currency_old',
			'tax_empty',
			'https_half',
			'leftovers_name',
			'storage_public',
			'php_old',
			'php_behind',
			'sessions',
			'pic_memory',
			'pic_unused'
		];
	}

	// What OpenCart has no page for.
	public static function technical() {
		return [
			'robots_block',
			'https_off',
			'https_half',
			'leftovers',
			'leftovers_name',
			'install_folder',
			'sessions',
			'php_old',
			'php_behind',
			'pic_programs',
			'pic_other'
		];
	}

	public static function byPart($part) {
		$out = [];

		foreach (self::all() as $code => $check) {
			// Without the list of files or uses, what rests on it cannot be told either.
			if (
				$check[3] === $part ||
				($part === 'sold' && $code === 'p_out_sells') ||
				(in_array($part, ['files', 'uses'], true) && in_array($check[3], ['pictures', 'same'], true)) ||
				(in_array($part, ['texts', 'theme'], true) &&
					in_array($code, ['pic_unused', 'pic_text', 'pic_sells'], true))
			) {
				$out[] = $code;
			}
		}

		return $out;
	}
}
