<?php
/**
 * Input sanitization / validation helpers.
 *
 * Every value that comes from a request goes through one of these helpers:
 * unslash -> sanitize -> strip control characters -> enforce a hard length
 * limit (so oversized or appended strings are truncated, never stored whole).
 *
 * @package ChurchLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLIB_Util {

	/** Storage status values (whitelist). */
	const STATUSES = array( 'available', 'checked_out', 'not_available' );

	public static function status_labels() {
		return array(
			'available'     => __( 'Checked In', 'church-library' ),
			'checked_out'   => __( 'Checked Out', 'church-library' ),
			'not_available' => __( 'Not Available', 'church-library' ),
		);
	}

	/** Built-in condition values (used to seed the list and as a fallback). */
	public static function default_conditions() {
		return array(
			'poor'      => __( 'Poor', 'church-library' ),
			'fair'      => __( 'Fair', 'church-library' ),
			'good'      => __( 'Good', 'church-library' ),
			'excellent' => __( 'Excellent', 'church-library' ),
		);
	}

	/** Built-in music difficulty values (used to seed the list and as a fallback). */
	public static function default_difficulties() {
		return array(
			'easy'        => __( 'Easy', 'church-library' ),
			'medium'      => __( 'Medium', 'church-library' ),
			'medium_hard' => __( 'Medium Hard', 'church-library' ),
			'hard'        => __( 'Hard', 'church-library' ),
		);
	}

	/**
	 * Condition values from Library - List of Values (stored code => label).
	 *
	 * @param bool $active_only Only entries shown in dropdowns.
	 */
	public static function condition_labels( $active_only = false ) {
		return self::coded_list( 'condition', $active_only, self::default_conditions() );
	}

	/** Music difficulty values from Library - List of Values (stored code => label). */
	public static function difficulty_labels( $active_only = false ) {
		return self::coded_list( 'difficulty', $active_only, self::default_difficulties() );
	}

	private static function coded_list( $type, $active_only, array $fallback ) {
		if ( ! class_exists( 'CLIB_LOV' ) ) {
			return $fallback;
		}
		$out = array();
		foreach ( CLIB_LOV::all( $type, $active_only ) as $row ) {
			if ( '' !== $row->code ) {
				$out[ $row->code ] = $row->label;
			}
		}
		return ( $out || CLIB_LOV::count( $type ) > 0 ) ? $out : $fallback;
	}

	public static function label( $map, $key ) {
		return isset( $map[ $key ] ) ? $map[ $key ] : '';
	}

	/**
	 * Remove control characters (except tab/newline for textareas) and
	 * invalid UTF-8.
	 */
	private static function strip_controls( $value, $allow_newlines = false ) {
		$value = wp_check_invalid_utf8( (string) $value, true );
		$re    = $allow_newlines ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
		$clean = preg_replace( $re, '', $value );
		return null === $clean ? '' : $clean;
	}

	/** Hard length cap (multibyte safe). */
	public static function cap( $value, $max ) {
		$value = (string) $value;
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, (int) $max, 'UTF-8' );
		}
		return substr( $value, 0, (int) $max );
	}

	/** Single-line text. */
	public static function text( $value, $max = 255 ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}
		$value = sanitize_text_field( wp_unslash( (string) $value ) );
		return trim( self::cap( self::strip_controls( $value ), $max ) );
	}

	/** Longest search term accepted from the public catalog search box, in characters. */
	const SEARCH_MAX = 100;

	/**
	 * Public catalog search term.
	 *
	 * The raw value is cut to a fixed number of bytes before any sanitising, so an
	 * oversized query string never reaches the regular expressions in full; a
	 * multibyte character split by that cut is removed as invalid UTF-8. Then the
	 * normal single-line rules apply (tags, percent-encoded octets, control
	 * characters and extra whitespace removed, SEARCH_MAX characters). The result
	 * is only ever used as a bound value in a prepared LIKE (after esc_like()) and
	 * escaped on output; it never reaches SQL text, a file path or a shell.
	 *
	 * @param mixed $value Raw request value.
	 * @return string
	 */
	public static function search_term( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = substr( $value, 0, self::SEARCH_MAX * 8 );
		return self::text( $value, self::SEARCH_MAX );
	}

	/**
	 * Fixed-window rate limit for an anonymous or per-user action.
	 *
	 * Counts hits per client in a transient keyed by a keyed hash (wp_hash) of
	 * the bucket name and REMOTE_ADDR, so raw IP addresses are never stored.
	 * Forwarded headers are ignored because the client controls them.
	 *
	 * @param string $bucket Short action name.
	 * @param int    $limit  Hits allowed per window; 0 or less disables the limit.
	 * @param int    $window Window length in seconds.
	 * @return bool True when this hit is over the limit (the caller should refuse it).
	 */
	public static function rate_limited( $bucket, $limit, $window = 60 ) {
		$limit  = (int) $limit;
		$window = max( 1, (int) $window );
		if ( $limit <= 0 ) {
			return false;
		}
		$who = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip  = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as an IP.
			$who = $ip ? $ip : '';
		}
		$who   = is_user_logged_in() ? 'u' . get_current_user_id() : 'ip' . $who;
		$key   = 'clib_rl_' . substr( wp_hash( sanitize_key( $bucket ) . '|' . $who ), 0, 32 );
		$now   = time();
		$state = get_transient( $key );
		if ( ! is_array( $state ) || ! isset( $state[0], $state[1] ) || (int) $state[0] + $window <= $now ) {
			$state = array( $now, 0 );
		}
		if ( (int) $state[1] >= $limit ) {
			return true; // Already over: no further write, so a flood costs one read per request.
		}
		$state = array( (int) $state[0], (int) $state[1] + 1 );
		set_transient( $key, $state, max( 1, (int) $state[0] + $window - $now ) );
		return false;
	}

	/** Multi-line plain text. */
	public static function textarea( $value, $max = 5000 ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}
		$value = sanitize_textarea_field( wp_unslash( (string) $value ) );
		return trim( self::cap( self::strip_controls( $value, true ), $max ) );
	}

	/** Non-negative integer within range. */
	public static function int( $value, $min = 0, $max = PHP_INT_MAX ) {
		if ( is_array( $value ) || is_object( $value ) || ! is_numeric( $value ) ) {
			return $min;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/** Optional ID: positive int or null. */
	public static function id_or_null( $value ) {
		$v = self::int( $value, 0 );
		return $v > 0 ? $v : null;
	}

	/** Whitelisted enum value. */
	public static function enum( $value, array $allowed, $default = '' ) {
		if ( ! is_string( $value ) ) {
			return $default;
		}
		$value = sanitize_key( wp_unslash( $value ) );
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/** Money value -> string with 2 decimals, or null. */
	public static function money( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return null;
		}
		$value = preg_replace( '/[^0-9.]/', '', (string) wp_unslash( $value ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		$f = (float) $value;
		if ( $f < 0 || $f > 99999999 ) {
			return null;
		}
		return number_format( $f, 2, '.', '' );
	}

	/** Y-m-d date or null. */
	public static function date( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( wp_unslash( $value ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}
		$d = DateTime::createFromFormat( '!Y-m-d', $value );
		return ( $d && $d->format( 'Y-m-d' ) === $value ) ? $value : null;
	}

	/** Upper-case code (media type prefixes): A-Z 0-9 only. */
	public static function code( $value, $max = 10 ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $value ) ) );
		return substr( $value, 0, $max );
	}

	/** Item code / barcode style token: letters, digits, dash, dot, underscore. */
	public static function token( $value, $max = 64 ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = preg_replace( '/[^A-Za-z0-9\-_.]/', '', wp_unslash( $value ) );
		return substr( $value, 0, $max );
	}

	/**
	 * CSV formula injection. A CSV file has no cell types, so a spreadsheet
	 * decides for itself which cells are formulas. These byte patterns describe
	 * what it may treat as one (OWASP CSV injection list). They work on bytes,
	 * not with the /u flag, so broken UTF-8 cannot make a check fail.
	 *
	 * CSV_TRIGGER: = + - @ and their full-width forms (U+FF1D, FF0B, FF0D, FF20),
	 * which some East Asian versions of Excel convert to the plain characters.
	 */
	const CSV_TRIGGER = '(?:[=+\-@]|\xEF\xBC[\x9D\x8B\x8D\xA0])';

	/**
	 * Characters that can hide a trigger from view or from a first-character
	 * check: control characters, spaces (also no-break and wide ones), zero-width
	 * and direction marks, soft hyphen, BOM. Line breaks are handled separately.
	 */
	const CSV_HIDDEN = '(?:[\x00-\x09\x0B\x0C\x0E-\x20\x7F]|\xC2[\x80-\xA0\xAD]|\xE2\x80[\x80-\x8F\xA8-\xAF]|\xE2\x81[\x9F-\xAF]|\xE3\x80\x80|\xEF\xBB\xBF)';

	/** Start of a cell that a spreadsheet could run: a trigger, a tab or a line break, after anything hidden. */
	const CSV_START = '(?:' . self::CSV_HIDDEN . '*+(?:' . self::CSV_TRIGGER . '|[\r\n])|\x20*+\t)';

	/** Does a cell start a formula, looking past leading spaces and invisible characters? */
	public static function csv_is_formula( $value ) {
		return 0 !== preg_match( '/^' . self::CSV_START . '/', (string) $value ); // An engine error (false) counts as a formula.
	}

	/**
	 * Neutralise spreadsheet formula injection for one exported cell. An
	 * apostrophe goes in front of
	 * - a cell that starts a formula, so the spreadsheet shows it as text;
	 * - a trigger that follows a semicolon or line break inside the cell. Where
	 *   Windows uses ";" as the list separator, Excel splits a comma CSV there,
	 *   and what follows would become a cell of its own.
	 * A cell that already has apostrophes in those places gets one more, so
	 * csv_unsafe() always restores the exact original.
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		$safe  = preg_replace( '/([;\r\n](?:' . self::CSV_HIDDEN . '|")*+)(?=\'*+' . self::CSV_TRIGGER . ')/', '$1\'', $value );
		if ( null === $safe ) {
			$safe = str_replace( array( ';', "\r", "\n" ), ' ', $value ); // Fail safe: nothing left to split on.
		}
		return 0 !== preg_match( '/^\'*+' . self::CSV_START . '/', $safe ) ? "'" . $safe : $safe;
	}

	/** Undo csv_safe() on import. The result is only ever stored as text and escaped on output. */
	public static function csv_unsafe( $value ) {
		$value = (string) $value;
		if ( 1 === preg_match( '/^\'++' . self::CSV_START . '/', $value ) ) {
			$value = substr( $value, 1 );
		}
		$plain = preg_replace( '/([;\r\n](?:' . self::CSV_HIDDEN . '|")*+)\'(?=\'*+' . self::CSV_TRIGGER . ')/', '$1', $value );
		return null === $plain ? $value : $plain;
	}

	/**
	 * Is this cell from someone else's CSV worth a warning? Narrower than
	 * csv_is_formula(), so ordinary cells such as "-5", "+1 555 0100" or
	 * "- a note" stay quiet: = or @ always counts, + and - only together with a
	 * character that a function call or a program launch needs.
	 */
	public static function csv_is_suspicious( $value ) {
		$lead = '/(?:^|[;\r\n])' . self::CSV_HIDDEN . '*+';
		return 0 !== preg_match( $lead . '(?:[=@]|\xEF\xBC[\x9D\xA0]|(?:[+\-]|\xEF\xBC[\x8B\x8D])[^\r\n]*?[(|!])/', (string) $value );
	}

	/**
	 * Write one row of a CSV download. Every CSV the plugin sends goes through
	 * here, so no column can skip csv_safe().
	 *
	 * The escape argument is empty on purpose. With PHP's default backslash, a
	 * stored \" is written without doubling the quote; Excel then ends the cell
	 * there and reads the rest, for example ,=1+1, as new live cells.
	 *
	 * @param resource $out   Open stream.
	 * @param array    $cells Cell values.
	 */
	public static function csv_row( $out, array $cells ) {
		fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), array_values( $cells ) ), ',', '"', '' );
	}

	/**
	 * Read a POST field, raw. Callers verify the nonce first and pass the value
	 * through int(), enum(), text(), token() or a validator, which unslash and
	 * sanitize it; unslashing here as well would strip real backslashes.
	 */
	public static function post( $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? $_POST[ $key ] : $default; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
	}

	/**
	 * Read a GET field, raw. GET is only used for read-only views and filters;
	 * callers sanitize as for post().
	 */
	public static function get( $key, $default = '' ) {
		return isset( $_GET[ $key ] ) ? $_GET[ $key ] : $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
	}

	/** Prepared IN() placeholder list for integers. */
	public static function in_placeholders( array $values ) {
		return implode( ',', array_fill( 0, count( $values ), '%d' ) );
	}

	/** Current time in MySQL format (site timezone). */
	public static function now() {
		return current_time( 'mysql' );
	}

	/** Date for display. */
	public static function fmt_date( $mysql ) {
		if ( empty( $mysql ) || '0000-00-00' === substr( $mysql, 0, 10 ) ) {
			return '';
		}
		$ts = strtotime( $mysql );
		return $ts ? date_i18n( get_option( 'date_format' ), $ts ) : '';
	}
}
