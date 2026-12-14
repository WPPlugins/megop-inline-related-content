<?php
/**
 * Text helpers: Persian-aware normalization, tokenization, word counting.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure functions, no WordPress state.
 */
final class Megop_IRC_Text {

	/**
	 * Stop words (Persian + a few English). Kept short: IDF handles domain words.
	 *
	 * @var array|null
	 */
	private static $stop = null;

	/**
	 * Fold a string for matching: Arabic yeh/kaf, diacritics, digits, case.
	 *
	 * The output is only used for comparison, never written back.
	 *
	 * @param string $s Input.
	 * @return string
	 */
	public static function normalize( $s ) {
		$s = (string) $s;
		if ( '' === $s ) {
			return '';
		}
		$map = array(
			"\xD9\x8A" => "\xDB\x8C", // ي -> ی.
			"\xD9\x83" => "\xDA\xA9", // ك -> ک.
			"\xD8\xA9" => "\xD9\x87", // ة -> ه.
			"\xD8\xA3" => "\xD8\xA7", // أ -> ا.
			"\xD8\xA5" => "\xD8\xA7", // إ -> ا.
			"\xD9\x80" => '',         // tatweel.
			"\xE2\x80\x8C" => ' ',    // ZWNJ -> space, so both spellings tokenize alike.
			"\xE2\x80\x8F" => '',     // RLM.
			"\xE2\x80\x8E" => '',     // LRM.
			"\xC2\xA0"     => ' ',    // NBSP.
		);
		$s = strtr( $s, $map );
		// Persian and Arabic-Indic digits to ASCII.
		$s = strtr( $s, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		) );
		// Strip Arabic diacritics (U+064B..U+0652, U+0670).
		$s = preg_replace( '/[\x{064B}-\x{0652}\x{0670}]/u', '', $s );
		if ( function_exists( 'mb_strtolower' ) ) {
			$s = mb_strtolower( $s, 'UTF-8' );
		} else {
			$s = strtolower( $s );
		}
		return $s;
	}

	/**
	 * Plain text from HTML: tags, entities and scripts removed.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function plain( $html ) {
		$html = preg_replace( '#<(script|style|noscript|template)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '/<[^>]+>/', ' ', $html );
		$html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $html ) );
	}

	/**
	 * Reading-word count. ZWNJ-joined words count as one word.
	 *
	 * @param string $text_or_html Text or HTML.
	 * @return int
	 */
	public static function word_count( $text_or_html ) {
		$t = self::plain( $text_or_html );
		if ( '' === $t ) {
			return 0;
		}
		$t     = str_replace( "\xE2\x80\x8C", '', $t );
		$parts = preg_split( '/\s+/u', $t );
		$n     = 0;
		foreach ( $parts as $p ) {
			if ( preg_match( '/[\p{L}\p{N}]/u', $p ) ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Unique, normalized, stop-word-free tokens of a string.
	 *
	 * @param string $text Text (plain).
	 * @return string[]
	 */
	public static function tokens( $text ) {
		$t = self::normalize( self::plain( $text ) );
		if ( '' === $t ) {
			return array();
		}
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY );
		$stop  = self::stopwords();
		$out   = array();
		foreach ( $parts as $p ) {
			if ( isset( $stop[ $p ] ) ) {
				continue;
			}
			if ( mb_strlen( $p, 'UTF-8' ) < 2 ) {
				continue;
			}
			$out[ $p ] = true;
		}
		return array_keys( $out );
	}

	/**
	 * Text of h2-h4 headings inside HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function headings_text( $html ) {
		if ( ! preg_match_all( '#<h[2-4]\b[^>]*>(.*?)</h[2-4]>#is', (string) $html, $m ) ) {
			return '';
		}
		return implode( ' ', array_map( array( __CLASS__, 'plain' ), $m[1] ) );
	}

	/**
	 * Does the (normalized) haystack contain the (normalized) phrase as words?
	 *
	 * @param string $norm_haystack Already normalized haystack.
	 * @param string $phrase        Raw phrase.
	 * @return bool
	 */
	public static function contains_phrase( $norm_haystack, $phrase ) {
		$p = trim( preg_replace( '/\s+/u', ' ', self::normalize( $phrase ) ) );
		if ( '' === $p || '' === $norm_haystack ) {
			return false;
		}
		return false !== mb_strpos( $norm_haystack, $p, 0, 'UTF-8' );
	}

	/**
	 * Stop word map.
	 *
	 * @return array
	 */
	public static function stopwords() {
		if ( null !== self::$stop ) {
			return self::$stop;
		}
		$fa = 'و در به از که این آن با برای را است های ها یا تا هم بر نیز هر چه اگر می نمی شد شود شده کرد کند باشد بود دارد باید شما ما او ای یک دو سه چند همه بین روی بدون پس چون حتی ولی اما البته دیگر خود کدام چگونه چطور چیست کجا چرا بسیار خیلی فقط مثل مانند ترین تر ام ات اش مان تان شان درباره مورد طور طبق توسط آنها ایشان کنید کنیم کنم شوند شوید کردن شدن بودن داشتن هست هستند نیست نیستند اند ایم اید ی ه های همین همان چنین اینکه آنکه وقتی زیرا سپس بعد قبل پیش نسبت جهت ضمن طی حدود تنها چیزی کسی جای کنار میان مقابل زیر بالا داخل خارج';
		$en = 'the a an of and or to in for on with is are by at from as it this that be how what why your you we our its their they them into about not no yes';
		$map = array();
		foreach ( preg_split( '/\s+/u', $fa . ' ' . $en ) as $w ) {
			if ( '' !== $w ) {
				$map[ self::normalize( $w ) ] = true;
			}
		}
		self::$stop = $map;
		return $map;
	}
}
