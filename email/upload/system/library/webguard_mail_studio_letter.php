<?php
/**
 * Mail Studio: an email made of blocks, as HTML and as plain text. Products, prices and pictures are read when it is made.
 * No picture in it reports an opening, and every link leads straight to the page it names.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Letter {
	private $registry;
	private $core;
	private $found = [];

	public function __construct($registry) {
		$this->registry = $registry;
		$this->core = new Webguard_Mail_Studio($registry);
	}

	public function __get($name) {
		return $this->registry->get($name);
	}

	public static function link($text) {
		$text = trim((string) $text);

		return strlen($text) <= 500 && preg_match('~^https?://[^\s<>"\']+$~iD', $text) ? $text : '';
	}

	private static function color($text, $default) {
		return is_string($text) && preg_match('/^#[0-9a-f]{6}$/iD', $text) ? strtolower($text) : $default;
	}

	// Only what is known stays. $flow: the kind of the flow the email belongs to, or '' for a one-time email.
	public static function normal($in, $flow = '') {
		$in = is_array($in) ? $in : [];
		$text = function ($value, $limit) {
			return mb_substr(trim(Webguard_Mail_Studio::text($value)), 0, $limit, 'UTF-8');
		};
		$blocks = [];

		foreach (isset($in['blocks']) && is_array($in['blocks']) ? array_slice($in['blocks'], 0, 40) : [] as $b) {
			if (!is_array($b) || !isset($b['type'])) {
				continue;
			}

			$get = function ($key, $limit) use ($b, $text) {
				return $text(isset($b[$key]) ? $b[$key] : '', $limit);
			};

			switch ($b['type']) {
				case 'heading':
					$blocks[] = [
						'type' => 'heading',
						'text' => $get('text', 200),
						'align' => $get('align', 9) === 'center' ? 'center' : 'left'
					];
					break;
				case 'text':
					$blocks[] = [
						'type' => 'text',
						'text' => $get('text', 4000),
						'align' => $get('align', 9) === 'center' ? 'center' : 'left'
					];
					break;
				case 'button':
					$blocks[] = [
						'type' => 'button',
						'text' => $get('text', 80),
						'link' => self::link($get('link', 500)),
						'to' => $flow === 'cart' && $get('to', 9) === 'cart' ? 'cart' : ''
					];
					break;
				case 'image':
					$blocks[] = [
						'type' => 'image',
						'src' => self::link($get('src', 500)),
						'alt' => $get('alt', 150),
						'link' => self::link($get('link', 500))
					];
					break;
				case 'products':
					$ids = [];

					foreach (isset($b['ids']) && is_array($b['ids']) ? array_slice($b['ids'], 0, 12) : [] as $id) {
						if (is_scalar($id) && (int) $id > 0) {
							$ids[] = (int) $id;
						}
					}

					$blocks[] = [
						'type' => 'products',
						'ids' => array_values(array_unique($ids)),
						'button' => $get('button', 40),
						'price' => !isset($b['price']) || !empty($b['price'])
					];
					break;
				case 'cart':
					if ($flow === 'cart') {
						$blocks[] = ['type' => 'cart', 'price' => !isset($b['price']) || !empty($b['price'])];
					}
					break;
				case 'order':
					if ($flow === 'after' || $flow === 'review') {
						$blocks[] = ['type' => 'order', 'button' => $get('button', 40)];
					}
					break;
				case 'coupon':
					if ($flow !== '') {
						$blocks[] = ['type' => 'coupon'];
					}
					break;
				case 'line':
					$blocks[] = ['type' => 'line'];
					break;
				case 'space':
					$blocks[] = ['type' => 'space', 'size' => max(8, min(80, (int) $get('size', 3)))];
					break;
			}
		}

		$style = isset($in['style']) && is_array($in['style']) ? $in['style'] : [];

		return [
			'blocks' => $blocks,
			'style' => [
				'color' => self::color(isset($style['color']) ? $style['color'] : '', '#1d6a3f'),
				'back' => self::color(isset($style['back']) ? $style['back'] : '', '#eef1ed'),
				'logo' => !isset($style['logo']) || !empty($style['logo'])
			]
		];
	}

	private static function inkOn($color) {
		$sum = 0;

		foreach ([0.2126, 0.7152, 0.0722] as $i => $part) {
			$c = hexdec(substr($color, 1 + $i * 2, 2)) / 255;
			$sum += $part * ($c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4));
		}

		return $sum > 0.35 ? '#111111' : '#ffffff';
	}

	// Addresses in an email of version 0.1, which were counted. They still lead where they led.
	public function links($body) {
		$out = [];

		foreach ($body['blocks'] as $b) {
			if (!empty($b['link'])) {
				$out[] = $b['link'];
			}

			if ($b['type'] === 'products') {
				foreach ($b['ids'] as $id) {
					$out[] = $this->core->base() . 'index.php?route=product/product&product_id=' . $id;
				}
			}
		}

		return array_values(array_unique($out));
	}

	// ---- products ----

	// Name, picture, price and special price as they are in the store right now.
	private function products($ids, $about) {
		$ids = array_values(array_unique(array_map('intval', $ids)));
		$key = implode(',', $ids) . '|' . $about['language'] . '|' . $about['store']['id'] . '|' . $about['group'];

		if (!$ids) {
			return [];
		}

		if (isset($this->found[$key])) {
			return $this->found[$key];
		}

		$out = [];
		$this->load->model('tool/image');
		$rows = $this->db->query(
			'SELECT p.product_id, p.image, p.price, p.tax_class_id, p.quantity, p.subtract, pd.name, (SELECT ps.price FROM ' .
				$this->core->own('product_special') .
				' ps WHERE ps.product_id = p.product_id AND ps.customer_group_id = ' .
				(int) $about['group'] .
				" AND ((ps.date_start = '0000-00-00' OR ps.date_start < NOW()) AND (ps.date_end = '0000-00-00' OR ps.date_end > NOW())) ORDER BY ps.priority ASC, ps.price ASC LIMIT 1) AS special FROM " .
				$this->core->own('product') .
				' p JOIN ' .
				$this->core->own('product_description') .
				' pd ON (pd.product_id = p.product_id AND pd.language_id = ' .
				(int) $about['language'] .
				') JOIN ' .
				$this->core->own('product_to_store') .
				' ts ON (ts.product_id = p.product_id AND ts.store_id = ' .
				(int) $about['store']['id'] .
				') WHERE p.status = 1 AND p.date_available <= NOW() AND p.product_id IN (' .
				implode(',', $ids) .
				')'
		)->rows;

		foreach ($rows as $row) {
			$image = html_entity_decode((string) $row['image'], ENT_QUOTES, 'UTF-8');
			$src = '';

			if ($image !== '' && is_file(DIR_IMAGE . $image)) {
				try {
					$src = html_entity_decode(
						(string) $this->model_tool_image->resize($row['image'], 240, 240),
						ENT_QUOTES,
						'UTF-8'
					);
				} catch (\Throwable $problem) {
					$src = '';
				}
			}

			$special =
				$row['special'] !== null &&
				(float) $row['special'] >= 0 &&
				(float) $row['special'] < (float) $row['price'];
			$out[(int) $row['product_id']] = [
				'name' => Webguard_Mail_Studio::plain($row['name']),
				'src' => $src,
				'url' =>
					$about['store']['base'] . 'index.php?route=product/product&product_id=' . (int) $row['product_id'],
				'price' => $this->price($special ? $row['special'] : $row['price'], $row['tax_class_id'], $about),
				'was' => $special ? $this->price($row['price'], $row['tax_class_id'], $about) : ''
			];
		}

		if (count($this->found) > 200) {
			$this->found = [];
		}

		return $this->found[$key] = $out;
	}

	private function price($value, $tax, $about) {
		// Prices only people who are signed in may see stay out of an email to a list.
		if ($this->config->get('config_customer_price') && empty($about['customer'])) {
			return '';
		}

		if ($this->registry->has('tax') && $this->config->get('config_tax')) {
			$value = $this->tax->calculate($value, $tax, true);
		}

		return $this->sum($value, $about['store']['currency']);
	}

	public function sum($value, $currency = '') {
		$currency = $currency !== '' ? $currency : (string) $this->config->get('config_currency');

		return $this->registry->has('currency')
			? html_entity_decode((string) $this->currency->format($value, $currency), ENT_QUOTES, 'UTF-8')
			: number_format((float) $value, 2);
	}

	// ---- the letter ----

	// What an email needs to know. Everything missing is filled with what fits a preview.
	public function about($more = []) {
		$store = $this->core->store(isset($more['store_id']) ? $more['store_id'] : 0);
		$language = $this->core->language(isset($more['language_id']) ? $more['language_id'] : 0, $store['id']);
		$out = [
			'store' => $store,
			'language' => $language,
			'words' => $this->core->words($language),
			'name' => '',
			'token' => str_repeat('0', 32),
			'group' => (int) $this->config->get('config_customer_group_id'),
			'customer' => 0,
			'why' => 'why_list',
			'cart' => [],
			'order' => [],
			'coupon' => null,
			'note' => '',
			'review' => false
		];

		foreach ($out as $key => $value) {
			if (isset($more[$key])) {
				$out[$key] = $more[$key];
			}
		}

		$out['name'] = Webguard_Mail_Studio::line($out['name'], 64);

		return $out;
	}

	public function leaveAddress($about) {
		return $about['store']['base'] .
			'index.php?route=' .
			Webguard_Mail_Studio::ROUTE .
			'/leave&t=' .
			$about['token'];
	}

	// The way back to the cart. It carries nothing about the person: whoever is not signed in is asked to sign in.
	public function backAddress($about) {
		return $about['store']['base'] . 'index.php?route=' . Webguard_Mail_Studio::ROUTE . '/back';
	}

	public function headers($about) {
		return [
			'List-Unsubscribe' => '<' . $this->leaveAddress($about) . '>',
			'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
			'Precedence' => 'bulk',
			'Auto-Submitted' => 'auto-generated'
		];
	}

	public function fill($text, $about) {
		return str_replace(
			['{name}', '{store}'],
			[$about['name'] !== '' ? $about['name'] : $about['words']['there'], $about['store']['name']],
			Webguard_Mail_Studio::text($text)
		);
	}

	private function couponText($about) {
		return $about['coupon'] ? str_replace('{date}', $about['coupon']['until'], $about['words']['until']) : '';
	}

	public function html($body, $preview, $about) {
		$e = function ($text) {
			return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$color = $body['style']['color'];
		$ink = self::inkOn($color);
		$store = $about['store'];
		$font = 'font-family:Arial,Helvetica,sans-serif;';
		$row = function ($inside, $pad = '10px 32px') {
			return '<tr><td style="padding:' . $pad . '">' . $inside . '</td></tr>';
		};
		$button = function ($text, $url) use ($e, $color, $ink, $font) {
			return '<a href="' .
				$e($url) .
				'" style="display:inline-block;padding:12px 24px;border-radius:6px;background:' .
				$color .
				';color:' .
				$ink .
				';' .
				$font .
				'font-size:16px;font-weight:bold;text-decoration:none">' .
				$e($text) .
				'</a>';
		};
		$rows = '';

		if ($about['note'] !== '') {
			$rows .= $row(
				'<div style="' .
					$font .
					'font-size:13px;line-height:1.5;background:#fff7d6;color:#5b4700;border-radius:6px;padding:10px 14px">' .
					$e($about['note']) .
					'</div>',
				'20px 32px 0'
			);
		}

		if ($body['style']['logo']) {
			$logo = $store['logo'];
			$rows .= $row(
				$logo !== '' && is_file(DIR_IMAGE . $logo)
					? '<img src="' .
						$e($store['base'] . 'image/' . str_replace('%2F', '/', rawurlencode($logo))) .
						'" alt="' .
						$e($store['name']) .
						'" style="max-width:180px;max-height:60px;border:0">'
					: '<b style="' . $font . 'font-size:18px;color:#17201b">' . $e($store['name']) . '</b>',
				'28px 32px 10px'
			);
		}

		foreach ($body['blocks'] as $b) {
			if ($b['type'] === 'heading') {
				$rows .= $row(
					'<h1 style="margin:0;' .
						$font .
						'font-size:28px;line-height:1.25;color:#17201b;text-align:' .
						$b['align'] .
						'">' .
						$e($this->fill($b['text'], $about)) .
						'</h1>'
				);
			} elseif ($b['type'] === 'text') {
				$rows .= $row(
					'<div style="' .
						$font .
						'font-size:16px;line-height:1.6;color:#333d37;text-align:' .
						$b['align'] .
						'">' .
						nl2br($e($this->fill($b['text'], $about))) .
						'</div>'
				);
			} elseif ($b['type'] === 'button') {
				$to = !empty($b['to']) ? $this->backAddress($about) : $b['link'];
				$rows .= $to !== '' && $b['text'] !== '' ? $row($button($b['text'], $to), '14px 32px') : '';
			} elseif ($b['type'] === 'image' && $b['src'] !== '') {
				$image =
					'<img src="' .
					$e($b['src']) .
					'" alt="' .
					$e($b['alt']) .
					'" width="536" style="display:block;width:100%;max-width:536px;height:auto;border:0;border-radius:6px">';
				$rows .= $row($b['link'] !== '' ? '<a href="' . $e($b['link']) . '">' . $image . '</a>' : $image);
			} elseif ($b['type'] === 'products') {
				$rows .= $row($this->grid($b, $about, $button, $e, $font), '10px 24px');
			} elseif ($b['type'] === 'cart' || $b['type'] === 'order') {
				$rows .= $row($this->lines($b, $about, $e, $font, $color));
			} elseif ($b['type'] === 'coupon' && $about['coupon']) {
				$rows .= $row(
					'<div style="border:2px dashed ' .
						$color .
						';border-radius:8px;padding:16px;text-align:center;' .
						$font .
						'color:#17201b"><div style="font-size:14px;color:#5f6b64">' .
						$e($about['words']['code']) .
						($about['coupon']['what'] !== '' ? ', ' . $e($about['coupon']['what']) : '') .
						'</div><div style="font-size:24px;font-weight:bold;letter-spacing:2px;padding:6px 0">' .
						$e($about['coupon']['code']) .
						'</div><div style="font-size:14px;color:#5f6b64">' .
						$e($this->couponText($about)) .
						'</div></div>',
					'14px 32px'
				);
			} elseif ($b['type'] === 'line') {
				$rows .= $row(
					'<div style="border-top:1px solid #dfe5df;font-size:0;line-height:0">&nbsp;</div>',
					'14px 32px'
				);
			} elseif ($b['type'] === 'space') {
				$rows .= '<tr><td style="height:' . $b['size'] . 'px;font-size:0;line-height:0">&nbsp;</td></tr>';
			}
		}

		$where = nl2br($e($store['address']));
		$foot =
			'<div style="' .
			$font .
			'font-size:12px;line-height:1.6;color:#5f6b64">' .
			$e($store['name']) .
			($where !== '' ? '<br>' . $where : '') .
			'<br>' .
			$e($this->fill($about['words'][$about['why']], $about)) .
			' <a href="' .
			$e($this->leaveAddress($about)) .
			'" style="color:#5f6b64">' .
			$e($about['words']['stop']) .
			'</a></div>';

		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;background:' .
			$body['style']['back'] .
			'"><div style="display:none;max-height:0;overflow:hidden">' .
			$e($this->fill($preview, $about)) .
			'</div><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 10px"><table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:10px">' .
			$rows .
			$row('', '8px') .
			'</table><table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">' .
			$row($foot, '18px 32px') .
			'</table></td></tr></table></body></html>';
	}

	private static function priceHtml($p, $e) {
		return $p['price'] === ''
			? ''
			: ($p['was'] !== ''
				? '<s style="color:#5f6b64;font-weight:normal">' .
					$e($p['was']) .
					'</s> <b style="color:#a3281d">' .
					$e($p['price']) .
					'</b>'
				: '<b>' . $e($p['price']) . '</b>');
	}

	private function grid($b, $about, $button, $e, $font) {
		$found = $this->products($b['ids'], $about);
		$cells = [];

		foreach ($b['ids'] as $id) {
			if (!isset($found[$id])) {
				continue;
			}

			$p = $found[$id];
			$cells[] =
				'<td width="50%" valign="top" align="center" style="padding:8px">' .
				($p['src'] !== ''
					? '<a href="' .
						$e($p['url']) .
						'"><img src="' .
						$e($p['src']) .
						'" alt="' .
						$e($p['name']) .
						'" width="180" style="max-width:100%;height:auto;border:0"></a>'
					: '') .
				'<div style="' .
				$font .
				'font-size:15px;font-weight:bold;color:#17201b;padding:8px 0 4px">' .
				$e($p['name']) .
				'</div>' .
				($b['price'] && $p['price'] !== ''
					? '<div style="' .
						$font .
						'font-size:15px;color:#17201b;padding:0 0 10px">' .
						self::priceHtml($p, $e) .
						'</div>'
					: '') .
				($b['button'] !== '' ? $button($b['button'], $p['url']) : '') .
				'</td>';
		}

		$out = '';

		foreach (array_chunk($cells, 2) as $pair) {
			$out .= '<tr>' . implode('', $pair) . (count($pair) === 1 ? '<td width="50%"></td>' : '') . '</tr>';
		}

		return $out === ''
			? ''
			: '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $out . '</table>';
	}

	// The products of a cart or of an order, one below the other.
	private function items($b, $about) {
		$list = $b['type'] === 'cart' ? $about['cart'] : $about['order'];
		$found = $this->products(array_column($list, 'id'), $about);
		$out = [];

		foreach (array_slice($list, 0, 12) as $one) {
			if (isset($found[$one['id']])) {
				$p = $found[$one['id']];
				$p['times'] = isset($one['times']) ? (int) $one['times'] : 1;

				if ($about['review']) {
					$p['url'] .= '#tab-review';
				}

				// What options cost is only known in the cart itself, so such a product shows no price here.
				if (!empty($one['options']) || $b['type'] === 'order' || (isset($b['price']) && !$b['price'])) {
					$p['price'] = $p['was'] = '';
				}

				$out[] = $p;
			}
		}

		return $out;
	}

	private function lines($b, $about, $e, $font, $color) {
		$out = '';

		foreach ($this->items($b, $about) as $p) {
			$out .=
				'<tr><td width="76" valign="middle" style="padding:8px 0">' .
				($p['src'] !== ''
					? '<a href="' .
						$e($p['url']) .
						'"><img src="' .
						$e($p['src']) .
						'" alt="" width="64" style="width:64px;height:auto;border:0;border-radius:6px"></a>'
					: '') .
				'</td><td valign="middle" style="padding:8px 0;' .
				$font .
				'font-size:15px;color:#17201b"><a href="' .
				$e($p['url']) .
				'" style="color:#17201b;font-weight:bold;text-decoration:none">' .
				$e($p['name']) .
				'</a>' .
				($p['times'] > 1 ? ' × ' . $p['times'] : '') .
				($b['type'] === 'order' && $b['button'] !== ''
					? '<br><a href="' . $e($p['url']) . '" style="color:' . $color . '">' . $e($b['button']) . '</a>'
					: '') .
				'</td><td align="right" valign="middle" style="padding:8px 0;white-space:nowrap;' .
				$font .
				'font-size:15px;color:#17201b">' .
				self::priceHtml($p, $e) .
				'</td></tr>';
		}

		return $out === ''
			? ''
			: '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $out . '</table>';
	}

	// The same email in plain words, for programs that show no HTML.
	public function words($body, $about) {
		$out = $about['note'] !== '' ? [$about['note']] : [];
		$line = function ($p) use ($about) {
			return $p['name'] .
				(isset($p['times']) && $p['times'] > 1 ? ' × ' . $p['times'] : '') .
				($p['price'] !== ''
					? ', ' .
						$p['price'] .
						($p['was'] !== '' ? ' (' . str_replace('{price}', $p['was'], $about['words']['was']) . ')' : '')
					: '') .
				"\n" .
				$p['url'];
		};

		foreach ($body['blocks'] as $b) {
			if ($b['type'] === 'heading' || $b['type'] === 'text') {
				$out[] = $this->fill($b['text'], $about);
			} elseif ($b['type'] === 'button' && (!empty($b['to']) || $b['link'] !== '') && $b['text'] !== '') {
				$out[] = $b['text'] . ': ' . (!empty($b['to']) ? $this->backAddress($about) : $b['link']);
			} elseif ($b['type'] === 'products') {
				$found = $this->products($b['ids'], $about);

				foreach ($b['ids'] as $id) {
					if (isset($found[$id])) {
						$out[] = $line($b['price'] ? $found[$id] : ['price' => '', 'was' => ''] + $found[$id]);
					}
				}
			} elseif ($b['type'] === 'cart' || $b['type'] === 'order') {
				$out = array_merge($out, array_map($line, $this->items($b, $about)));
			} elseif ($b['type'] === 'coupon' && $about['coupon']) {
				$out[] = $about['words']['code'] . ': ' . $about['coupon']['code'] . "\n" . $this->couponText($about);
			}
		}

		$out[] =
			$about['store']['name'] .
			($about['store']['address'] !== '' ? "\n" . $about['store']['address'] : '') .
			"\n" .
			$this->fill($about['words'][$about['why']], $about) .
			"\n" .
			$about['words']['stop'] .
			': ' .
			$this->leaveAddress($about);

		return implode("\n\n", array_filter($out, 'strlen'));
	}
}
