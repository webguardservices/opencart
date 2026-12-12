<?php
/**
 * Products Studio: exact decimal numbers. Everything is counted in whole units, never in floats.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Products_Studio_Money {
	// What a person typed, as a plain number with exactly this many places. Null: not a number. False: unclear.
	public static function read($text, $places, $digits = 11) {
		$text = preg_replace('/^[\s\x{00A0}\x{202F}\p{Sc}]+|[\s\x{00A0}\x{202F}\p{Sc}]+$/u', '', (string) $text);

		if (
			!is_string($text) ||
			!preg_match('/^([+-]?)\s*([0-9][0-9.,\' \x{00A0}\x{202F}\x{2019}]*|[.,][0-9]+)$/uD', $text, $m)
		) {
			return null;
		}

		$sign = $m[1] === '-' ? '-' : '';
		$n = preg_replace('/[\x{00A0}\x{202F}]/u', ' ', $m[2]);
		$n = str_replace("\xE2\x80\x99", "'", $n);

		if (preg_match("/[ ']/", $n)) {
			if (!preg_match('/^[0-9]{1,3}([ \'])[0-9]{3}(\1[0-9]{3})*([.,][0-9]*)?$/D', $n)) {
				return null;
			}

			$n = str_replace([' ', "'", ','], ['', '', '.'], $n);
		} elseif (strpos($n, ',') !== false && strpos($n, '.') !== false) {
			$mark = strrpos($n, ',') > strrpos($n, '.') ? ',' : '.';
			$other = $mark === ',' ? '.' : ',';

			if (
				!preg_match(
					'/^[0-9]{1,3}(' . preg_quote($other, '/') . '[0-9]{3})+' . preg_quote($mark, '/') . '[0-9]*$/D',
					$n
				)
			) {
				return null;
			}

			$n = str_replace([$other, $mark], ['', '.'], $n);
		} elseif (substr_count($n, ',') > 1 || substr_count($n, '.') > 1) {
			$mark = strpos($n, ',') !== false ? ',' : '.';

			if (!preg_match('/^[0-9]{1,3}(' . preg_quote($mark, '/') . '[0-9]{3})+$/D', $n)) {
				return null;
			}

			$n = str_replace($mark, '', $n);
		} elseif (strpos($n, ',') !== false) {
			// 1,234 can be a thousand or a little more than one.
			if (preg_match('/^[1-9][0-9]{0,2},[0-9]{3}$/D', $n)) {
				return false;
			}

			$n = str_replace(',', '.', $n);
		}

		$parts = explode('.', $n);
		$whole = ltrim($parts[0], '0');
		$rest = rtrim(isset($parts[1]) ? $parts[1] : '', '0');

		if (strlen($whole) > $digits || strlen($rest) > $places) {
			return null;
		}

		$whole = $whole === '' ? '0' : $whole;
		$rest = str_pad($rest, $places, '0');

		return (trim($whole . $rest, '0') === '' ? '' : $sign) . $whole . ($places ? '.' . $rest : '');
	}

	// A number from the database, with the places its column has.
	public static function plain($value, $places) {
		if (!preg_match('/^(-?)0*([0-9]+)(?:\.([0-9]*))?$/D', (string) $value, $m)) {
			return '0' . ($places ? '.' . str_repeat('0', $places) : '');
		}

		return $m[1] .
			$m[2] .
			($places ? '.' . substr(str_pad(isset($m[3]) ? $m[3] : '', $places, '0'), 0, $places) : '');
	}

	// Without the zeros nobody needs.
	public static function show($value, $least) {
		if (strpos($value, '.') === false) {
			return $value;
		}

		[$whole, $rest] = explode('.', $value);
		$rest = str_pad(rtrim($rest, '0'), $least, '0');

		return $whole . ($rest === '' ? '' : '.' . $rest);
	}

	// Prices are counted in ten thousandths.
	public static function units($price) {
		return (int) str_replace('.', '', self::plain($price, 4));
	}

	public static function price($units) {
		$minus = $units < 0 ? '-' : '';
		$units = str_pad((string) abs($units), 5, '0', STR_PAD_LEFT);

		return $minus . substr($units, 0, -4) . '.' . substr($units, -4);
	}

	// $percent in ten thousandths of one percent, so 12.5% is 125000. Halves go up.
	public static function part($units, $percent) {
		$down = $units < 0;
		$units = abs($units);
		$a = intdiv($units, 1000000);
		$out = $a * $percent + intdiv(($units - $a * 1000000) * $percent + 500000, 1000000);

		return $down ? -$out : $out;
	}

	// How a new price ends. 'cent' two places, 'whole' none, '99' and '95' the nearest such ending, 'exact' as it is.
	public static function ending($units, $how) {
		if ($how === 'exact' || $units <= 0) {
			return $units;
		}

		if ($how === 'whole') {
			return max(10000, intdiv($units + 5000, 10000) * 10000);
		}

		if ($how === '99' || $how === '95') {
			$end = $how === '99' ? 9900 : 9500;
			$low = intdiv($units, 10000) * 10000 + $end;
			$low = $low > $units ? $low - 10000 : $low;

			return $low < 0 ? $end : ($units - $low < $low + 10000 - $units ? $low : $low + 10000);
		}

		return intdiv($units + 50, 100) * 100;
	}
}
