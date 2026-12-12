<?php
/**
 * Report Studio: emails that carry the numbers themselves, and what goes out on which day.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Report_Digest {
	private $registry;
	private $studio;

	public function __construct($registry, $studio) {
		$this->registry = $registry;
		$this->studio = $studio;
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public static function parts() {
		return ['net', 'profit', 'orders', 'compare', 'best', 'stock', 'refunds'];
	}

	public static function chosen($text) {
		return array_values(array_intersect(self::parts(), explode(',', (string) $text)));
	}

	// What somebody must be allowed to see for these parts.
	public static function routes($parts) {
		return array_intersect(['profit', 'best', 'stock'], $parts)
			? ['sale/order', 'catalog/product']
			: ['sale/order'];
	}

	// The days a digest tells about: the last whole day, week or month, and the one before it.
	public static function days($schedule, $now) {
		$today = date('Y-m-d', $now);

		if ($schedule === 'weekly') {
			$monday = date('Y-m-d', strtotime('monday this week', strtotime($today)));
			$from = date('Y-m-d', strtotime($monday . ' -7 days'));
			$days = [
				$from,
				date('Y-m-d', strtotime($monday . ' -1 day')),
				date('Y-m-d', strtotime($from . ' -7 days')),
				date('Y-m-d', strtotime($from . ' -1 day'))
			];
		} elseif ($schedule === 'monthly') {
			$first = date('Y-m-01', strtotime($today));
			$from = date('Y-m-01', strtotime($first . ' -1 day'));
			$old = date('Y-m-01', strtotime($from . ' -1 day'));
			$days = [$from, date('Y-m-t', strtotime($from)), $old, date('Y-m-t', strtotime($old))];
		} else {
			$day = date('Y-m-d', strtotime($today . ' -1 day'));
			$old = date('Y-m-d', strtotime($today . ' -2 days'));
			$days = [$day, $day, $old, $old];
		}

		// The same days a year ago. A day is matched by date, a month by its month.
		$days[] = Webguard_Report_Studio::yearBefore($days[0]);
		$days[] =
			$schedule === 'monthly' ? date('Y-m-t', strtotime($days[4])) : Webguard_Report_Studio::yearBefore($days[1]);

		return $days;
	}

	private function money($value) {
		return Webguard_Report_Studio::money($this->currency, $this->config->get('config_currency'), $value);
	}

	private static function change($now, $was) {
		if ($was <= 0) {
			return '';
		}

		$n = (int) round((($now - $was) / $was) * 100);

		return ($n > 0 ? '+' : '') . $n . '%';
	}

	// Why a figure could be another one.
	private function reason($id, $n) {
		$many = $n !== 1;

		switch ($id) {
			case 'part':
				return $many
					? $n . ' partly refunded orders count in full.'
					: '1 partly refunded order counts in full.';
			case 'return':
				return $many
					? $n . ' orders with a product return count in full.'
					: '1 order with a product return counts in full.';
			case 'auto':
				return $this->money($n) . ' in order lines of other extensions are taken as discounts or charges.';
			case 'late':
				return 'For ' . $this->money($n) . ' of net sales the cost was entered after the order.';
			case 'ship':
				return 'Shipping is taken to cost what was paid for it, in ' .
					number_format($n) .
					($many ? ' orders.' : ' order.');
			case 'fees':
				return 'Payment fees are worked out from the rates entered.';
		}

		return 'Discounts of an order are shared over its products by price.';
	}

	// Subject, figures and lists of one digest.
	public function build($schedule, $parts, $now) {
		$names = [
			'daily' => ['yesterday', 'the day before', 'the same day last year'],
			'weekly' => ['last week', 'the week before', 'the same days last year'],
			'monthly' => ['last month', 'the month before', 'the same month last year']
		];
		$words = isset($names[$schedule]) ? $names[$schedule] : $names['daily'];
		$d = self::days($schedule, $now);
		$show = function ($a, $b) {
			$f = function ($day) {
				return date('M j, Y', strtotime($day));
			};

			return $a === $b ? $f($a) : $f($a) . ' to ' . $f($b);
		};
		$is = $this->studio->sums($d[0], $d[1]);
		$was = $this->studio->sums($d[2], $d[3]);
		$year = $this->studio->sums($d[4], $d[5]);
		$store = html_entity_decode((string) $this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$out = [
			'store' => $store,
			'title' => ucfirst($words[0]),
			'days' => $show($d[0], $d[1]),
			'figures' => [],
			'lists' => [],
			'was' => in_array('compare', $parts, true) ? $words[1] . ', ' . $show($d[2], $d[3]) : '',
			'year' => in_array('compare', $parts, true) && $year['orders'] ? $words[2] . ', ' . $show($d[4], $d[5]) : ''
		];
		$figure = function ($name, $now, $before, $last, $text, $note = '') use (&$out) {
			$out['figures'][] = [
				'name' => $name,
				'value' => $text($now),
				'was' => $out['was'] === '' || $before === null ? '' : $text($before),
				'change' => $out['was'] === '' || $before === null ? '' : self::change($now, $before),
				'year' => $out['year'] === '' || $last === null ? '' : $text($last),
				'note' => $note
			];
		};
		$money = function ($n) {
			return $this->money($n);
		};
		$count = function ($n) {
			return number_format($n);
		};
		$subject = [];
		$is['maybe'] = $this->studio->maybe($is, $d[0], $d[1], ['net', 'profit']);
		$why = function ($ids) use ($is) {
			$out = [];

			foreach (array_intersect_key($is['maybe'], array_flip($ids)) as $id => $n) {
				$out[] = $this->reason($id, $n);
			}

			return $out ? 'Could be. Needs review. ' . implode(' ', $out) : '';
		};

		if (in_array('net', $parts, true)) {
			$figure('Net sales', $is['net'], $was['net'], $year['net'], $money, $why(['part', 'return', 'auto']));
			$subject[] = 'net sales ' . $this->money($is['net']);
		}

		if (in_array('profit', $parts, true)) {
			$all = $why(array_keys($is['maybe']));
			$all = $all === '' ? '' : '. ' . $all;

			if ($is['exact']) {
				$figure(
					$is['nofee'] ? 'Profit, before payment fees not entered' : 'Profit',
					$is['profit'],
					$was['exact'] ? $was['profit'] : null,
					$year['exact'] ? $year['profit'] : null,
					$money,
					ltrim(($is['margin'] === null ? '' : $is['margin'] . '% of net sales') . $all, '. ')
				);
			} elseif ($is['knet'] > 0) {
				$figure(
					'Profit of the part with a known cost',
					$is['profit'],
					null,
					null,
					$money,
					'The cost is known for ' . $is['known'] . '% of net sales' . $all
				);
			} else {
				$out['figures'][] = [
					'name' => 'Profit',
					'value' => 'Not known',
					'was' => '',
					'change' => '',
					'year' => '',
					'note' => 'No cost is entered for what was sold'
				];
			}
		}

		if (in_array('orders', $parts, true)) {
			$figure('Orders', $is['orders'], $was['orders'], $year['orders'], $count);
			if ($is['orders']) {
				$figure(
					'Average order',
					$is['average'],
					$was['orders'] ? $was['average'] : null,
					$year['orders'] ? $year['average'] : null,
					$money,
					$why(['part', 'return', 'auto'])
				);
			}

			$subject[] = $is['orders'] === 1 ? '1 order' : number_format($is['orders']) . ' orders';
		}

		if (in_array('refunds', $parts, true)) {
			$figure(
				'Refunded orders',
				$is['refunded'],
				$was['refunded'],
				$year['refunded'],
				$count,
				$is['refunds'] ? $this->money($is['refunds']) : ''
			);
		}

		if (in_array('best', $parts, true)) {
			$rows = [];

			foreach (
				$this->studio->run(
					[
						'source' => 'orders',
						'by' => 'product',
						'period' => 'custom',
						'from' => $d[0],
						'to' => $d[1],
						'columns' => ['net', 'items'],
						'sort' => 'net',
						'down' => true
					],
					5,
					0,
					false
				)['rows']
				as $row
			) {
				$rows[] = [$row['label'], $row['items'] . ' sold', $this->money($row['net'])];
			}

			$out['lists'][] = [
				'name' => 'Best sellers',
				'note' => $rows ? 'Could be. Needs review. ' . $this->reason('share', 1) : '',
				'rows' => $rows,
				'empty' => 'Nothing was sold.'
			];
		}

		if (in_array('stock', $parts, true)) {
			$rows = [];
			$n = 0;

			foreach ($this->studio->stock(30) as $row) {
				if ($row['stock'] < $row['items']) {
					$n++;

					if (count($rows) < 8) {
						$rows[] = [$row['name'], $row['stock'] . ' in stock', $row['items'] . ' sold'];
					}
				}
			}

			$out['lists'][] = [
				'name' =>
					'Less in stock than sold in 30 days' .
					($n > count($rows) ? ', the first ' . count($rows) . ' of ' . $n : ''),
				'rows' => $rows,
				'empty' => 'Every product that was sold in 30 days has at least as much in stock.'
			];
		}

		$out['subject'] = $store . ': ' . $words[0] . ($subject ? ', ' . implode(', ', $subject) : '');

		return $out;
	}

	public function text($b) {
		$out = $b['store'] . "\n" . $b['title'] . ', ' . $b['days'] . "\n\n";

		foreach ($b['figures'] as $f) {
			$out .= $f['name'] . ': ' . $f['value'] . ($f['note'] !== '' ? ' (' . $f['note'] . ')' : '') . "\n";

			if ($f['was'] !== '') {
				$out .= '  before: ' . $f['was'] . ($f['change'] !== '' ? ', ' . $f['change'] : '') . "\n";
			}

			if ($f['year'] !== '') {
				$out .= '  a year ago: ' . $f['year'] . "\n";
			}
		}

		foreach ($b['lists'] as $list) {
			$out .= "\n" . $list['name'] . "\n" . (empty($list['note']) ? '' : $list['note'] . "\n");

			foreach ($list['rows'] as $row) {
				$out .= '  ' . $row[0] . ', ' . $row[1] . ', ' . $row[2] . "\n";
			}

			$out .= $list['rows'] ? '' : '  ' . $list['empty'] . "\n";
		}

		return $out;
	}

	public function html($b) {
		$e = function ($text) {
			return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$font = 'font-family:Segoe UI,Helvetica,Arial,sans-serif;';
		$out =
			'<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' .
			$e($b['subject']) .
			'</title></head><body style="margin:0;padding:0;background:#eef1ed;' .
			$font .
			'color:#1b2620"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1ed"><tr><td align="center" style="padding:24px 12px"><table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">' .
			'<tr><td style="background:#101a14;border-radius:12px 12px 0 0;padding:20px 26px;color:#ffffff;' .
			$font .
			'"><div style="font-size:19px;font-weight:600">' .
			$e($b['store']) .
			'</div><div style="font-size:14px;color:#b7c2b9;padding-top:3px">' .
			$e($b['title'] . ', ' . $b['days']) .
			'</div></td></tr>' .
			'<tr><td style="background:#ffffff;padding:8px 26px 6px">';

		if ($b['figures']) {
			$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">';

			foreach ($b['figures'] as $i => $f) {
				$line = $i ? 'border-top:1px solid #e3e8e3;' : '';
				$out .=
					'<tr><td style="' .
					$line .
					'padding:14px 0;' .
					$font .
					'font-size:14px;color:#5d6a62;vertical-align:top">' .
					$e($f['name']) .
					($f['note'] !== ''
						? '<div style="font-size:13px;padding-top:2px">' . $e($f['note']) . '</div>'
						: '') .
					'</td><td align="right" style="' .
					$line .
					'padding:14px 0;' .
					$font .
					'vertical-align:top"><div style="font-size:22px;line-height:26px;font-weight:600;color:#1b2620">' .
					$e($f['value']) .
					'</div>';

				if ($f['was'] !== '') {
					$out .=
						'<div style="font-size:13px;color:#5d6a62;padding-top:2px">' .
						($f['change'] !== ''
							? '<b style="font-weight:600;color:' .
								($f['change'][0] === '-'
									? '#b3261e'
									: ($f['change'] === '0%'
										? '#5d6a62'
										: '#1d6a3f')) .
								'">' .
								$e($f['change']) .
								'</b>&nbsp; '
							: '') .
						'before ' .
						$e($f['was']) .
						'</div>';
				}

				if ($f['year'] !== '') {
					$out .= '<div style="font-size:13px;color:#5d6a62">a year ago ' . $e($f['year']) . '</div>';
				}

				$out .= '</td></tr>';
			}

			$out .= '</table>';
		}

		foreach ($b['lists'] as $list) {
			$out .=
				'<div style="' .
				$font .
				'font-size:16px;font-weight:600;padding:20px 0 6px">' .
				$e($list['name']) .
				'</div>' .
				(empty($list['note'])
					? ''
					: '<div style="' .
						$font .
						'font-size:13px;color:#5d6a62;padding-bottom:6px">' .
						$e($list['note']) .
						'</div>') .
				'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="' .
				$font .
				'font-size:14px">';

			foreach ($list['rows'] as $row) {
				$out .=
					'<tr><td style="border-top:1px solid #e3e8e3;padding:9px 12px 9px 0">' .
					$e($row[0]) .
					'</td><td align="right" style="border-top:1px solid #e3e8e3;padding:9px 12px 9px 0;color:#5d6a62;white-space:nowrap">' .
					$e($row[1]) .
					'</td><td align="right" style="border-top:1px solid #e3e8e3;padding:9px 0;font-weight:600;white-space:nowrap">' .
					$e($row[2]) .
					'</td></tr>';
			}

			$out .= $list['rows']
				? ''
				: '<tr><td style="border-top:1px solid #e3e8e3;padding:9px 0;color:#5d6a62">' .
					$e($list['empty']) .
					'</td></tr>';
			$out .= '</table>';
		}

		$foot =
			$b['was'] === ''
				? ''
				: 'Before means ' .
					$b['was'] .
					'.' .
					($b['year'] === '' ? '' : ' A year ago means ' . $b['year'] . '.');

		return $out .
			'</td></tr><tr><td style="background:#ffffff;border-radius:0 0 12px 12px;padding:14px 26px 22px;' .
			$font .
			'font-size:13px;line-height:19px;color:#5d6a62">' .
			($foot === '' ? '' : $e($foot) . '<br>') .
			'Net sales are goods after discounts and refunds, without tax and shipping. Read from the store when this was sent. Percentages are rounded.</td></tr></table></td></tr></table></body></html>';
	}

	// Returns '' when the mail server took it, otherwise what went wrong.
	public function send($row) {
		$content = '';
		$error = Webguard_Report_Studio::careful(function () use ($row, &$content) {
			$parts = self::chosen($row['parts']);
			$this->studio->checkPerson($row['user_id'], self::routes($parts));
			$built = $this->build($row['schedule'], $parts, time());
			$content = json_encode(
				['schedule' => $row['schedule'], 'parts' => $parts, 'built' => $built],
				JSON_INVALID_UTF8_SUBSTITUTE
			);
			$this->studio->mail($row['email'], $built['subject'], $this->text($built), $this->html($built));
		});
		$facts = $this->studio->facts();
		$this->db->query(
			'UPDATE ' .
				$facts->t('digest') .
				' SET ' .
				($error === '' ? "sent = '" . date('Y-m-d H:i:s') . "', " : '') .
				"problem = '" .
				$this->db->escape($error) .
				"' WHERE digest_id = " .
				(int) $row['digest_id']
		);
		$this->studio->wasSent('digest', $row['digest_id'], $row['name'], $row['email'], $error, (string) $content);

		return $error;
	}

	// A sent one as it was, and which of its figures would be different today.
	public function sent($row) {
		$kept = json_decode((string) $row['content'], true);

		if (!is_array($kept) || !isset($kept['built']['figures'], $kept['parts'], $kept['schedule'])) {
			return null;
		}

		$now = $this->build($kept['schedule'], $kept['parts'], strtotime($row['at']));
		$changed = [];

		foreach ($kept['built']['figures'] as $old) {
			foreach ($now['figures'] as $new) {
				if ($new['name'] === $old['name'] && $new['value'] !== $old['value']) {
					$changed[] = ['name' => $old['name'], 'then' => $old['value'], 'now' => $new['value']];
				}
			}

			if (!in_array($old['name'], array_column($now['figures'], 'name'), true)) {
				$changed[] = ['name' => $old['name'], 'then' => $old['value'], 'now' => ''];
			}
		}

		return ['subject' => $kept['built']['subject'], 'html' => $this->html($kept['built']), 'changed' => $changed];
	}

	// On which of these days a schedule sends.
	public static function dates($schedule, $from, $to) {
		$out = [];

		for (
			$d = $from, $i = 0;
			strcmp($d, $to) <= 0 && $i < 400;
			$d = date('Y-m-d', strtotime($d . ' +1 day')), $i++
		) {
			$t = strtotime($d);

			if (
				$schedule === 'daily' ||
				($schedule === 'weekly' && date('N', $t) === '1') ||
				($schedule === 'monthly' && date('j', $t) === '1')
			) {
				$out[] = $d;
			}
		}

		return $out;
	}
}
