<?php
/**
 * Multilingual, Unicode-aware word counting and title tokenization.
 *
 * Whitespace-delimited scripts (English, Bengali, Arabic, Hindi, …) count
 * one word per run of letters/numbers with combining marks kept attached.
 * CJK scripts (Chinese, Japanese) do not delimit words with whitespace, so
 * reading time uses a documented character-based estimate instead.
 *
 * @package RPBA
 * @author  Archatok
 * @license GPL-2.0-or-later
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Unicode-aware text measurement utilities.
 */
class Rpba_Word_Count {

	/**
	 * Estimated CJK reading speed in characters per minute.
	 *
	 * Published estimates for Chinese/Japanese silent reading range roughly
	 * 300–600 characters per minute; 400 is a conservative middle value.
	 * Hosts can override it with the rpba_cjk_chars_per_minute filter.
	 *
	 * @return int Characters per minute (minimum 100).
	 */
	public static function cjk_cpm() {
		return max( 100, (int) apply_filters( 'rpba_cjk_chars_per_minute', 400 ) );
	}

	/**
	 * Words per minute used for whitespace-delimited languages.
	 *
	 * @return int Words per minute (minimum 60).
	 */
	public static function wpm() {
		return max( 60, (int) apply_filters( 'rpba_words_per_minute', 200 ) );
	}

	/**
	 * Extract tokens for keyword matching (titles).
	 *
	 * Returns lowercase word tokens for whitespace-delimited scripts and
	 * character bigrams for CJK scripts (single characters are rarely
	 * meaningful keywords in Chinese/Japanese). Minimum length filtering
	 * keeps matching on meaningful keywords rather than substrings.
	 *
	 * @param string $text      Raw text (typically a post title).
	 * @param int    $min_chars Minimum token length for word scripts (default 4).
	 * @return string[] Token array (may be empty).
	 */
	public static function tokenize( $text, $min_chars = 4 ) {
		$text = wp_strip_all_tags( (string) $text );

		if ( '' === trim( $text ) ) {
			return array();
		}

		$tokens = array();

		// Word tokens: letters/numbers/marks, word-internal connectors allowed.
		$pattern   = '/[\p{L}\p{N}\p{M}]+(?:[\x{200C}\x{200D}\x{27}\x{2019}-][\p{L}\p{N}\p{M}]+)*/u';
		$found     = preg_match_all( $pattern, $text, $matches );
		$word_text = ( false !== $found ) ? $text : '';

		if ( false !== $found && ! empty( $matches[0] ) ) {
			foreach ( $matches[0] as $token ) {
				// Strip connectors for comparison purposes.
				$token = str_replace( array( "\u{200C}", "\u{200D}", "\u{0027}", "\u{2019}", '-' ), '', $token );

				if ( '' === $token ) {
					continue;
				}

				// CJK-only tokens are handled by the bigram pass below.
				if ( preg_match( '/^[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}]+$/u', $token ) ) {
					continue;
				}

				if ( mb_strlen( $token ) >= $min_chars ) {
					$tokens[] = mb_strtolower( $token );
				}
			}
		}

		// CJK character bigrams (overlapping) from the raw text.
		if ( preg_match_all( '/[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}]/u', $word_text, $cjk ) ) {
			$chars = $cjk[0];
			$count = count( $chars );

			for ( $i = 0; $i < $count - 1; $i++ ) {
				$tokens[] = $chars[ $i ] . $chars[ $i + 1 ];
			}
		}

		return array_values( array_unique( $tokens ) );
	}

	/**
	 * Count words in mixed-script text for display purposes ("X words").
	 *
	 * Whitespace-delimited words count as words; CJK characters count as
	 * words at 2 characters per word (a common heuristic for Chinese/Japanese
	 * word equivalence). This is an estimate, not a linguistic measurement.
	 *
	 * @param string $text Raw text (tags are stripped internally).
	 * @return int Estimated word count.
	 */
	public static function count_words( $text ) {
		$text = wp_strip_all_tags( (string) $text );

		if ( '' === trim( $text ) ) {
			return 0;
		}

		$words = 0;

		// Whitespace-delimited words (letters/numbers/marks, connectors between).
		$pattern = '/[\p{L}\p{N}\p{M}]+(?:[\x{200C}\x{200D}\x{27}\x{2019}-][\p{L}\p{N}\p{M}]+)*/u';
		$found   = preg_match_all( $pattern, $text, $matches );

		if ( false !== $found && ! empty( $matches[0] ) ) {
			foreach ( $matches[0] as $token ) {
				// Count CJK runs by character (2 chars ≈ 1 word), others as words.
				$cjk_count = preg_match_all( '/[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}]/u', $token );

				if ( false !== $cjk_count && $cjk_count > 0 ) {
					// Split the token into CJK part(s) and remainder.
					$non_cjk = preg_replace( '/[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}]+/u', ' ', $token );
					$non_cjk = trim( (string) $non_cjk );

					if ( '' !== $non_cjk ) {
						$words += count( preg_split( '/\s+/', $non_cjk, -1, PREG_SPLIT_NO_EMPTY ) );
					}

					$words += (int) ceil( $cjk_count / 2 );
				} else {
					++$words;
				}
			}
		} else {
			// Malformed UTF-8 fallback: ASCII word counter, no crash.
			$words = str_word_count( $text );
		}

		return (int) $words;
	}

	/**
	 * Estimate reading time in minutes for mixed-script content.
	 *
	 * Strategy (documented estimate, never presented as an exact measure):
	 *  - whitespace-delimited words ÷ words-per-minute (default 200)
	 *  - CJK characters ÷ characters-per-minute (default 400)
	 *  - result rounded up, minimum 1 minute.
	 *
	 * @param string $text Raw text (tags are stripped internally).
	 * @return int Estimated reading time in minutes (>= 1 when text is non-empty).
	 */
	public static function reading_minutes( $text ) {
		$text = wp_strip_all_tags( (string) $text );

		if ( '' === trim( $text ) ) {
			return 0;
		}

		$pattern = '/[\p{L}\p{N}\p{M}]+(?:[\x{200C}\x{200D}\x{27}\x{2019}-][\p{L}\p{N}\p{M}]+)*/u';
		$found   = preg_match_all( $pattern, $text, $matches );

		$words = 0;
		$cjk   = 0;

		if ( false !== $found && ! empty( $matches[0] ) ) {
			foreach ( $matches[0] as $token ) {
				$cjk_count = preg_match_all( '/[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}]/u', $token );

				if ( false !== $cjk_count && $cjk_count > 0 ) {
					$cjk    += $cjk_count;
					$non_cjk = trim( (string) preg_replace( '/[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}]+/u', ' ', $token ) );

					if ( '' !== $non_cjk ) {
						$words += count( preg_split( '/\s+/', $non_cjk, -1, PREG_SPLIT_NO_EMPTY ) );
					}
				} else {
					++$words;
				}
			}
		} else {
			// Fallback: treat everything as whitespace-delimited words.
			$words = max( 1, (int) round( strlen( $text ) / 6 ) );
		}

		$minutes = ( $words / self::wpm() ) + ( $cjk / self::cjk_cpm() );

		if ( $minutes <= 0 ) {
			return 1;
		}

		return (int) max( 1, ceil( $minutes ) );
	}
}
