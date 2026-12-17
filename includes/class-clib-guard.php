<?php
/**
 * Bot protection for the public library pages.
 *
 * Front-end POST forms (check out, check in, add/edit item, archive, delete,
 * report export) get two extra fields:
 *
 *  - a honeypot: a text box hidden from people (off-screen, aria-hidden, not in
 *    the tab order, autocomplete off). Form-filling bots fill it; people never do.
 *  - a timing token: "<unix time>.<HMAC-SHA256>" signed with a WordPress salt and
 *    bound to the form action and the user, so it cannot be forged, moved to
 *    another form or reused by another account. A form sent back sooner than a
 *    person could fill it, or older than the nonce lifetime, is refused.
 *
 * The public catalog search (a GET form, so bots call the URL directly) gets:
 *
 *  - a raw length cap, checked before any sanitising: an oversized term is
 *    refused with HTTP 400 instead of being trimmed and run;
 *  - a per-IP (per user when logged in) rate limit backed by transients. On a
 *    recognised catalog page it is enforced in template_redirect, before any
 *    output, with HTTP 429 and Retry-After; the shortcode shows a notice instead
 *    if it runs somewhere the early check could not recognise;
 *  - detection of probe strings (SQL injection, script tags, path traversal...).
 *    These are logged, not blocked: the search is always a bound, escaped LIKE
 *    value, so a probe cannot do anything, and blocking would stop real titles
 *    that happen to contain an apostrophe.
 *
 * Security events go to the Audit Log with a keyed hash of the IP address
 * ("h:" + 16 hex characters), never the raw address, so repeated events from one
 * address can be correlated without storing it. Logging is throttled per client
 * and capped per hour site-wide so a flood cannot fill the database.
 *
 * Every limit has a default here and can be changed with a constant in
 * wp-config.php (see CONSTANTS) or a filter named clib_guard_<key>. Values are
 * clamped to safe bounds, so a typo cannot turn a check off by accident; the
 * search limit and the honeypot can still be turned off on purpose (see README).
 *
 * @package ChurchLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLIB_Guard {

	/** Honeypot field name. Looks like an ordinary optional field to a bot. */
	const HONEYPOT = 'clib_website';

	/** Timing token field name. */
	const TOKEN = '_clib_ft';

	/**
	 * key => [ default, min, max ]. All whole numbers.
	 *
	 * form_min_seconds       Fastest a person can send an item, export, archive or delete form.
	 * form_min_seconds_circ  Same for check out / check in (barcode scanners are quick).
	 * form_max_age           Oldest form accepted, in seconds (WordPress nonces last a day).
	 * honeypot               1 = check the honeypot field, 0 = do not.
	 * search_limit           Catalog searches allowed per client per window (0 = no limit).
	 * search_window          Rate limit window, in seconds.
	 * search_max_bytes       Longest raw search term accepted, in bytes, before sanitising.
	 * probe_threshold        Probe searches from one client that trigger a log entry...
	 * probe_window           ...within this many seconds.
	 * log_max_per_hour       Security log entries written per hour, site-wide.
	 */
	const LIMITS = array(
		'form_min_seconds'      => array( 3, 0, 60 ),
		'form_min_seconds_circ' => array( 1, 0, 60 ),
		'form_max_age'          => array( 86400, 600, 172800 ),
		'honeypot'              => array( 1, 0, 1 ),
		'search_limit'          => array( 60, 0, 10000 ),
		'search_window'         => array( 60, 10, 3600 ),
		'search_max_bytes'      => array( 400, 100, 2000 ),
		'probe_threshold'       => array( 5, 1, 1000 ),
		'probe_window'          => array( 600, 60, 86400 ),
		'log_max_per_hour'      => array( 30, 1, 1000 ),
	);

	/** key => wp-config.php constant that overrides the default. */
	const CONSTANTS = array(
		'form_min_seconds'      => 'CLIB_FORM_MIN_SECONDS',
		'form_min_seconds_circ' => 'CLIB_FORM_MIN_SECONDS_CIRCULATION',
		'form_max_age'          => 'CLIB_FORM_MAX_AGE',
		'honeypot'              => 'CLIB_FORM_HONEYPOT',
		'search_limit'          => 'CLIB_SEARCH_RATE_LIMIT',
		'search_window'         => 'CLIB_SEARCH_RATE_WINDOW',
		'search_max_bytes'      => 'CLIB_SEARCH_MAX_BYTES',
		'probe_threshold'       => 'CLIB_SEARCH_PROBE_THRESHOLD',
		'probe_window'          => 'CLIB_SEARCH_PROBE_WINDOW',
		'log_max_per_hour'      => 'CLIB_SECURITY_LOG_MAX_PER_HOUR',
	);

	/** Front-end actions that use the shorter circulation minimum. */
	const CIRCULATION = array( 'checkout', 'checkin' );

	/**
	 * Probe patterns: strings with no place in a library search. Matched against
	 * the raw term (case-insensitive). Logging only; see the class comment.
	 */
	const PROBES = array(
		'/<\s*\/?\s*(script|svg|img|iframe|object|embed|body|style)\b/i',
		'/\bjavascript\s*:/i',
		'/\bon[a-z]{3,20}\s*=/i',
		'/\bunion\b[\s\S]{0,40}\bselect\b/i',
		'/\b(sleep|benchmark|pg_sleep|waitfor\s+delay)\s*\(/i',
		'/\binformation_schema\b/i',
		'/[\'"`]\s*(or|and)\s+[\'"`\d]/i',
		'/;\s*(drop|delete|insert|update|alter|truncate|exec)\b/i',
		'/\/\*[\s\S]*\*\//',
		'/\.\.[\/\\\\]/',
		'/\x00|%00/',
		'/\/etc\/passwd|wp-config|\.htaccess/i',
		'/\$\{\s*jndi\s*:/i',
		'/\{\{[\s\S]*\}\}/',
	);

	/** Catalog request state for this request, decided once. */
	private static $search_state = null;

	public static function init() {
		// Priority 5: before CLIB_Public::handle() and before the theme sends output.
		add_action( 'template_redirect', array( __CLASS__, 'enforce_catalog' ), 5 );
	}

	/* ---------------------------------------------------------------------
	 * Configuration.
	 * ------------------------------------------------------------------ */

	/**
	 * A limit: wp-config.php constant if set and numeric, else the default; then
	 * the clib_guard_<key> filter; always clamped to the allowed range.
	 *
	 * @param string $key Key of LIMITS.
	 * @return int
	 */
	public static function config( $key ) {
		if ( ! isset( self::LIMITS[ $key ] ) ) {
			return 0;
		}
		list( $value, $min, $max ) = self::LIMITS[ $key ];
		$const                     = self::CONSTANTS[ $key ];
		if ( defined( $const ) && is_numeric( constant( $const ) ) ) {
			$value = (int) constant( $const );
		}
		$base = $value;
		if ( 'search_limit' === $key && function_exists( 'apply_filters' ) ) {
			// Filter kept from 1.4.1.
			$value = apply_filters( 'clib_catalog_search_rate_limit', $value );
		}
		if ( function_exists( 'apply_filters' ) ) {
			$value = apply_filters( 'clib_guard_' . $key, $value );
		}
		$value = is_numeric( $value ) ? (int) $value : $base; // A bad filter value keeps the constant / default.
		return max( $min, min( $max, $value ) );
	}

	/* ---------------------------------------------------------------------
	 * Client identity.
	 * ------------------------------------------------------------------ */

	/** REMOTE_ADDR if it is a valid IP, else ''. Forwarded headers are client-controlled and ignored. */
	public static function client_ip() {
		if ( ! isset( $_SERVER['REMOTE_ADDR'] ) || ! is_string( $_SERVER['REMOTE_ADDR'] ) ) {
			return '';
		}
		$ip = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as an IP.
		return $ip ? $ip : '';
	}

	/** Secret key for this plugin's HMACs, derived from a WordPress salt. */
	private static function key( $purpose ) {
		return hash_hmac( 'sha256', 'church-library|' . $purpose, wp_salt( 'nonce' ) );
	}

	/**
	 * Keyed hash of the client IP, safe to store: "h:" + 16 hex characters.
	 * Not reversible without the site's salts; the same address always gives
	 * the same value on one site, so bursts can be correlated in the log.
	 */
	public static function ip_hash() {
		$ip = self::client_ip();
		if ( '' === $ip ) {
			return 'h:unknown';
		}
		return 'h:' . substr( hash_hmac( 'sha256', $ip, self::key( 'ip' ) ), 0, 16 );
	}

	/** Short key for per-client transients: the logged-in user, else the hashed IP. */
	private static function client_key( $bucket ) {
		$who = is_user_logged_in() ? 'u' . get_current_user_id() : self::ip_hash();
		return substr( hash_hmac( 'sha256', $bucket . '|' . $who, self::key( 'client' ) ), 0, 32 );
	}

	/* ---------------------------------------------------------------------
	 * POST forms: honeypot + signed timing token.
	 * ------------------------------------------------------------------ */

	/** HMAC over the issue time, form action and user. */
	private static function sign( $action, $time ) {
		return hash_hmac( 'sha256', 'form|' . $action . '|' . get_current_user_id() . '|' . (int) $time, self::key( 'form' ) );
	}

	/**
	 * Hidden fields to put inside a front-end form for $action.
	 *
	 * @param string $action Front-end action name.
	 * @return string HTML (every value escaped).
	 */
	public static function fields( $action ) {
		$action = sanitize_key( (string) $action );
		$now    = time();
		$token  = $now . '.' . self::sign( $action, $now );
		$html   = '<input type="hidden" name="' . esc_attr( self::TOKEN ) . '" value="' . esc_attr( $token ) . '">';
		if ( self::config( 'honeypot' ) ) {
			// Off-screen rather than display:none (some bots skip hidden inputs); the
			// inline style keeps it hidden even if a theme drops the plugin stylesheet.
			$id    = 'clib-hp-' . $action;
			$html .= '<div class="clib-hp" aria-hidden="true" style="position:absolute!important;left:-10000px!important;top:auto;width:1px;height:1px;overflow:hidden;">'
				. '<label for="' . esc_attr( $id ) . '">' . esc_html__( 'Leave this field empty', 'church-library' ) . '</label>'
				. '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::HONEYPOT ) . '" value="" tabindex="-1" autocomplete="off">'
				. '</div>';
		}
		return $html;
	}

	/**
	 * Check the honeypot and timing token of a submitted form.
	 *
	 * @param string $action Front-end action name (already whitelisted by the caller).
	 * @param array  $post   Request fields (normally $_POST).
	 * @return string '' when the form passes, else the reason: honeypot,
	 *                missing, malformed, bad_signature, too_fast, expired.
	 */
	public static function check_form( $action, array $post ) {
		$action = sanitize_key( (string) $action );

		if ( self::config( 'honeypot' ) ) {
			$hp = isset( $post[ self::HONEYPOT ] ) ? $post[ self::HONEYPOT ] : '';
			// Any value at all, or a non-string (array) value, means a bot filled it.
			if ( ! is_string( $hp ) || '' !== trim( $hp ) ) {
				return 'honeypot';
			}
		}

		if ( ! isset( $post[ self::TOKEN ] ) ) {
			return 'missing';
		}
		$token = $post[ self::TOKEN ];
		if ( ! is_string( $token ) || strlen( $token ) > 100 || 1 !== preg_match( '/^([0-9]{1,12})\.([a-f0-9]{64})$/D', $token, $m ) ) {
			return 'malformed';
		}
		$issued = (int) $m[1];
		if ( ! hash_equals( self::sign( $action, $issued ), $m[2] ) ) {
			return 'bad_signature';
		}
		$age = time() - $issued;
		if ( $age < -60 ) {
			return 'bad_signature'; // Issued in the future: cannot come from this server.
		}
		$min = self::config( in_array( $action, self::CIRCULATION, true ) ? 'form_min_seconds_circ' : 'form_min_seconds' );
		if ( $age < $min ) {
			return 'too_fast';
		}
		if ( $age > self::config( 'form_max_age' ) ) {
			return 'expired';
		}
		return '';
	}

	/**
	 * Refuse a form that failed check_form(): log it (throttled) and stop with a
	 * plain message. The wording does not say which check failed.
	 *
	 * @param string $reason Reason from check_form().
	 * @param string $action Front-end action name.
	 */
	public static function refuse_form( $reason, $action ) {
		self::log_event( 'bot_form', $reason, 'form ' . sanitize_key( (string) $action ) . ': ' . sanitize_key( (string) $reason ) );
		if ( 'too_fast' === $reason ) {
			wp_die(
				esc_html__( 'That form was sent faster than we expected from a person. Please go back, wait a few seconds and send it again.', 'church-library' ),
				esc_html__( 'Please try again', 'church-library' ),
				array(
					'response'  => 429,
					'back_link' => true,
				)
			);
		}
		if ( 'expired' === $reason || 'missing' === $reason ) {
			wp_die(
				esc_html__( 'This form has expired. Please go back, reload the page and try again.', 'church-library' ),
				esc_html__( 'Form expired', 'church-library' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}
		wp_die(
			esc_html__( 'This form could not be accepted. Please reload the page and try again.', 'church-library' ),
			esc_html__( 'Not accepted', 'church-library' ),
			array( 'response' => 400 )
		);
	}

	/* ---------------------------------------------------------------------
	 * Public catalog search (GET).
	 * ------------------------------------------------------------------ */

	/** Does a raw search term look like a probe? */
	public static function is_probe( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return false;
		}
		$raw = substr( $raw, 0, 4096 ); // Bound the regex work.
		foreach ( self::PROBES as $re ) {
			if ( 1 === preg_match( $re, $raw ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Decide, once per request, what to do with the catalog search in $_GET.
	 *
	 * @return string ok | limited | too_long
	 */
	public static function search_state() {
		if ( null !== self::$search_state ) {
			return self::$search_state;
		}
		// Public read-only search, so no nonce. The raw value is only measured and
		// pattern-matched here; CLIB_Util::search_term() sanitises it before use.
		$raw = isset( $_GET['clib_q'] ) ? $_GET['clib_q'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput

		if ( ! is_string( $raw ) ) {
			// clib_q[]=... : no browser sends this. Ignored by the search; logged as a probe.
			self::note_probe( '(array)' );
			self::$search_state = 'ok';
			return self::$search_state;
		}
		if ( '' === trim( $raw ) ) {
			self::$search_state = 'ok'; // Browsing without a term is not limited.
			return self::$search_state;
		}
		if ( strlen( $raw ) > self::config( 'search_max_bytes' ) ) {
			self::note_probe( $raw );
			self::$search_state = 'too_long';
			return self::$search_state;
		}
		if ( self::is_probe( $raw ) ) {
			self::note_probe( $raw );
		}
		if ( self::rate_limited() ) {
			self::$search_state = 'limited';
			return self::$search_state;
		}
		self::$search_state = 'ok';
		return self::$search_state;
	}

	/** Forget the decision (tests, and long-running processes). */
	public static function reset() {
		self::$search_state = null;
	}

	/**
	 * Fixed-window counter in a transient keyed by a hash of the client. Once
	 * over the limit nothing more is written, so a flood costs one read per hit.
	 * The first refusal in each window is logged.
	 *
	 * @return bool True when this search is over the limit.
	 */
	private static function rate_limited() {
		$limit  = self::config( 'search_limit' );
		$window = self::config( 'search_window' );
		if ( $limit <= 0 ) {
			return false;
		}
		$key   = 'clib_srl_' . self::client_key( 'search' );
		$now   = time();
		$state = get_transient( $key );
		if ( ! is_array( $state ) || ! isset( $state[0], $state[1] ) || (int) $state[0] + $window <= $now ) {
			$state = array( $now, 0, 0 );
		}
		if ( (int) $state[1] >= $limit ) {
			if ( empty( $state[2] ) ) {
				// First refusal in this window: log it once and remember that we did.
				$state[2] = 1;
				set_transient( $key, $state, max( 1, (int) $state[0] + $window - $now ) );
				self::log_event( 'search_limited', '', sprintf( 'catalog search rate limit reached (%1$d per %2$ds)', $limit, $window ) );
			}
			return true;
		}
		$state = array( (int) $state[0], (int) $state[1] + 1, 0 );
		set_transient( $key, $state, max( 1, (int) $state[0] + $window - $now ) );
		return false;
	}

	/**
	 * Count a probe search for this client; log once when the burst reaches the
	 * threshold within the probe window.
	 *
	 * @param string $raw Raw term (only a sanitised, shortened sample is logged).
	 */
	private static function note_probe( $raw ) {
		$window = self::config( 'probe_window' );
		$key    = 'clib_probe_' . self::client_key( 'probe' );
		$now    = time();
		$state  = get_transient( $key );
		if ( ! is_array( $state ) || ! isset( $state[0], $state[1] ) || (int) $state[0] + $window <= $now ) {
			$state = array( $now, 0 );
		}
		$state[1] = (int) $state[1] + 1;
		set_transient( $key, array( (int) $state[0], $state[1] ), max( 1, (int) $state[0] + $window - $now ) );
		if ( self::config( 'probe_threshold' ) === $state[1] ) {
			$sample = CLIB_Util::cap( CLIB_Util::search_term( (string) $raw ), 80 );
			self::log_event( 'search_probe', '', sprintf( '%1$d suspicious catalog searches in %2$ds; last: %3$s', $state[1], $window, '' !== $sample ? $sample : '(empty after sanitising)' ) );
		}
	}

	/**
	 * template_redirect: on the catalog page, answer an over-limit search with
	 * HTTP 429 (and an oversized one with 400) before the theme renders anything.
	 */
	public static function enforce_catalog() {
		if ( 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! isset( $_GET['clib_q'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! self::is_catalog_request() || ! CLIB_Pages::can_access( 'catalog' ) ) {
			return; // Someone who cannot see the catalog gets the normal "please log in" page.
		}
		$state = self::search_state();
		if ( 'ok' === $state ) {
			return;
		}
		nocache_headers();
		if ( 'limited' === $state ) {
			header( 'Retry-After: ' . (int) self::config( 'search_window' ) );
			wp_die(
				esc_html__( 'Too many searches in a short time. Please wait a minute and try again.', 'church-library' ),
				esc_html__( 'Too many requests', 'church-library' ),
				array(
					'response'  => 429,
					'back_link' => true,
				)
			);
		}
		wp_die(
			esc_html__( 'That search is too long. Please use fewer words.', 'church-library' ),
			esc_html__( 'Search too long', 'church-library' ),
			array(
				'response'  => 400,
				'back_link' => true,
			)
		);
	}

	/** Is this request for the Library - Catalog page (or a page holding its shortcode)? */
	private static function is_catalog_request() {
		if ( ! is_singular() ) {
			return false;
		}
		$id  = (int) get_queried_object_id();
		$ids = get_option( CLIB_Pages::OPTION, array() );
		if ( is_array( $ids ) && ! empty( $ids['catalog'] ) && (int) $ids['catalog'] === $id ) {
			return true;
		}
		$post = get_post( $id );
		return $post && is_string( $post->post_content ) && has_shortcode( $post->post_content, CLIB_Pages::PAGES['catalog'][2] );
	}

	/* ---------------------------------------------------------------------
	 * Logging.
	 * ------------------------------------------------------------------ */

	/**
	 * Write a security event to the Audit Log with the hashed IP. Throttled to
	 * one entry per client, event and reason per 10 minutes, and to
	 * log_max_per_hour entries site-wide, so the log cannot be used to fill the
	 * database.
	 *
	 * @param string $event   Audit action name.
	 * @param string $reason  Short reason used for throttling.
	 * @param string $details Plain-text details (sanitised again by the audit log).
	 * @return bool Whether an entry was written.
	 */
	public static function log_event( $event, $reason, $details ) {
		$event = substr( sanitize_key( (string) $event ), 0, 32 );
		$once  = 'clib_seclog_' . self::client_key( 'log|' . $event . '|' . sanitize_key( (string) $reason ) );
		if ( get_transient( $once ) ) {
			return false;
		}
		$hour  = 'clib_seclog_n_' . gmdate( 'YmdH' );
		$count = (int) get_transient( $hour );
		if ( $count >= self::config( 'log_max_per_hour' ) ) {
			return false;
		}
		set_transient( $hour, $count + 1, HOUR_IN_SECONDS );
		set_transient( $once, 1, 10 * MINUTE_IN_SECONDS );
		CLIB_Audit::log( $event, 'security', 0, (string) $details, self::ip_hash() );
		return true;
	}
}
