<?php
/**
 * SEO Studio: turns a name into an address, with the letters of each language written in Latin ones.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Seo_Studio_Letters {
	const LENGTH = 80;

	private static $latin = 'à a á a â a ã a ä a å a ā a ă a ą a ǎ a ạ a ả a ấ a ầ a ẩ a ẫ a ậ a ắ a ằ a ẳ a ẵ a ặ a æ ae ç c ć c ĉ c ċ c č c ď d đ d ð d è e é e ê e ë e ē e ĕ e ė e ę e ě e ẹ e ẻ e ẽ e ế e ề e ể e ễ e ệ e ə e ĝ g ğ g ġ g ģ g ĥ h ħ h ì i í i î i ï i ĩ i ī i ĭ i į i ı i ỉ i ị i ĳ ij ĵ j ķ k ĸ k ĺ l ļ l ľ l ŀ l ł l ñ n ń n ņ n ň n ŉ n ŋ n ò o ó o ô o õ o ö o ø o ō o ŏ o ő o ọ o ỏ o ố o ồ o ổ o ỗ o ộ o ơ o ớ o ờ o ở o ỡ o ợ o œ oe ŕ r ŗ r ř r ś s ŝ s ş s š s ș s ß ss ţ t ť t ŧ t ț t þ th ù u ú u û u ü u ũ u ū u ŭ u ů u ű u ų u ụ u ủ u ư u ứ u ừ u ử u ữ u ự u ŵ w ý y ÿ y ŷ y ỳ y ỵ y ỷ y ỹ y ź z ż z ž z';
	private static $cyrillic = 'а a б b в v г g ґ g д d ђ dj ѓ gj е e ё e є ie ж zh з z ѕ dz и i і i ї i й y ј j к k ќ kj л l љ lj м m н n њ nj о o п p р r с s т t ћ c у u ў u ф f х kh ц ts ч ch џ dzh ш sh щ shch ъ _ ы y ь _ э e ю yu я ya ә a ғ g қ q ң n ө o ұ u ү u һ h';
	private static $greek = 'ου ou ού ou αι ai αί ai ει ei εί ei οι oi οί oi αυ av αύ av ευ ev εύ ev μπ b ντ nt γκ gk γγ ng τσ ts τζ tz α a ά a β v γ g δ d ε e έ e ζ z η i ή i θ th ι i ί i ϊ i ΐ i κ k λ l μ m ν n ξ x ο o ό o π p ρ r σ s ς s τ t υ y ύ y ϋ y ΰ y φ f χ ch ψ ps ω o ώ o';
	private static $georgian = 'ა a ბ b გ g დ d ე e ვ v ზ z თ t ი i კ k ლ l მ m ნ n ო o პ p ჟ zh რ r ს s ტ t უ u ფ p ქ k ღ gh ყ q შ sh ჩ ch ც ts ძ dz წ ts ჭ ch ხ kh ჯ j ჰ h';
	// What one language writes differently from the rest.
	private static $own = [
		'de' => 'ä ae ö oe ü ue',
		'da' => 'ø oe å aa',
		'nb' => 'ø oe å aa',
		'no' => 'ø oe å aa',
		'nn' => 'ø oe å aa',
		'uk' => 'зг zgh г h и y х kh',
		'be' => 'г h х kh',
		'bg' => 'щ sht ъ a х h ь y',
		'sr' => 'ж z х h ц c ч c ш s џ dz',
		'mk' => 'х h ц c'
	];
	private static $maps = [];

	private static function pairs($text) {
		$parts = explode(' ', $text);
		$out = [];

		for ($i = 0; $i + 1 < count($parts); $i += 2) {
			$out[$parts[$i]] = $parts[$i + 1] === '_' ? '' : $parts[$i + 1];
		}

		return $out;
	}

	private static function map($language) {
		if (!isset(self::$maps[$language])) {
			$own = isset(self::$own[$language]) ? self::pairs(self::$own[$language]) : [];
			self::$maps[$language] =
				$own +
				self::pairs(self::$latin) +
				self::pairs(self::$cyrillic) +
				self::pairs(self::$greek) +
				self::pairs(self::$georgian);
		}

		return self::$maps[$language];
	}

	// $code is the language's code, as en-gb. $keep leaves the letters of the language as they are.
	public static function address($text, $code, $keep = false) {
		$text = mb_strtolower(trim((string) $text), 'UTF-8');
		$text = str_replace(["i\xcc\x87", '’', 'ʼ', "'", '`', '´'], ['i', '', '', '', '', ''], $text);
		$text = strtr($text, ['€' => ' eur ']);

		if (!$keep) {
			$language = strtolower(substr((string) $code, 0, 2));

			if ($language === 'uk') {
				// At the beginning of a word these five are written otherwise.
				$first = ['є' => 'ye', 'ї' => 'yi', 'й' => 'y', 'ю' => 'yu', 'я' => 'ya'];
				$text = (string) preg_replace_callback(
					'/(?<![\p{L}\p{N}])[єїйюя]/u',
					function ($m) use ($first) {
						return $first[$m[0]];
					},
					$text
				);
				$text = strtr($text, ['ю' => 'iu', 'я' => 'ia', 'й' => 'i', 'ї' => 'i', 'є' => 'ie']);
			}

			$plain = strtr($text, self::map($language));
			$plain = trim(
				(string) preg_replace('/[^a-z0-9]+/', '-', (string) preg_replace('/\p{M}+/u', '', $plain)),
				'-'
			);

			if (preg_match('/[a-z0-9]/', $plain)) {
				return self::short($plain);
			}
		}

		// Letters without a Latin way of writing here stay as they are.
		return self::short(trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $text), '-'));
	}

	private static function short($text) {
		if (mb_strlen($text, 'UTF-8') <= self::LENGTH) {
			return $text;
		}

		$text = mb_substr($text, 0, self::LENGTH, 'UTF-8');
		$dash = mb_strrpos($text, '-', 0, 'UTF-8');

		return rtrim($dash > self::LENGTH / 2 ? mb_substr($text, 0, $dash, 'UTF-8') : $text, '-');
	}
}
