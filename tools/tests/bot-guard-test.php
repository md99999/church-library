<?php
/**
 * Tests for the 1.4.3 bot protection (CLIB_Guard): honeypot and signed timing
 * token on front-end POST forms; length cap, rate limit and probe logging on the
 * public catalog search; hashed IPs and throttled logging.
 *
 * Run from the plugin folder:  php tools/tests/bot-guard-test.php
 * Exit code 0 means every check passed.
 *
 * @package ChurchLibrary
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* ------------------------------------------------ Stand-ins used only here. */

$GLOBALS['clib_test_filters'] = array();
function apply_filters( $hook, $value ) {
	return array_key_exists( $hook, $GLOBALS['clib_test_filters'] ) ? $GLOBALS['clib_test_filters'][ $hook ] : $value;
}
function esc_html__( $s ) {
	return esc_html( $s );
}
class CLIB_Test_Die extends Exception {
	public $args;
}
function wp_die( $msg, $title = '', $args = array() ) {
	$e       = new CLIB_Test_Die( $msg );
	$e->args = $args;
	throw $e;
}
class CLIB_Audit {
	public static $events = array();
	public static function log( $action, $type = '', $id = 0, $details = '', $ip = null ) {
		self::$events[] = array( $action, $type, $details, $ip );
	}
}

/** Build a token as fields() would at time $t, for user $uid. */
function clib_token_at( $action, $t ) {
	$html = CLIB_Guard::fields( $action );
	preg_match( '/name="_clib_ft" value="(\d+)\.([a-f0-9]{64})"/', $html, $m );
	return $m;
}

/** Sign by hand: the same HMAC the class uses, to forge-test timestamps. */
function clib_sign( $action, $uid, $t ) {
	$key = hash_hmac( 'sha256', 'church-library|form', wp_salt( 'nonce' ) );
	return hash_hmac( 'sha256', 'form|' . $action . '|' . $uid . '|' . $t, $key );
}

$_SERVER['REMOTE_ADDR']  = '203.0.113.50';
$GLOBALS['clib_test_user'] = 7;

/* ------------------------------------------------------------- Form fields. */
$html = CLIB_Guard::fields( 'checkout' );
clib_check( 1 === preg_match( '/<input type="hidden" name="_clib_ft" value="\d+\.[a-f0-9]{64}">/', $html ), 'timing token rendered' );
clib_check( false !== strpos( $html, 'name="clib_website"' ), 'honeypot rendered' );
clib_check( false !== strpos( $html, 'aria-hidden="true"' ) && false !== strpos( $html, 'tabindex="-1"' ) && false !== strpos( $html, 'autocomplete="off"' ), 'honeypot hidden from people, screen readers and autofill' );
clib_check( false !== strpos( $html, 'left:-10000px' ), 'honeypot moved off-screen inline (works without the stylesheet)' );
$evil = CLIB_Guard::fields( '"><script>x</script>' );
clib_check( false === strpos( $evil, '<script' ), 'action name cannot inject markup' );

/* ---------------------------------------------------------- check_form(). */
$now  = time();
$good = array(
	'clib_website' => '',
	'_clib_ft'     => ( $now - 10 ) . '.' . clib_sign( 'save_item', 7, $now - 10 ),
);
clib_check( '' === CLIB_Guard::check_form( 'save_item', $good ), 'valid token, empty honeypot: accepted' );

$m = clib_token_at( 'save_item', $now );
clib_check( isset( $m[2] ) && hash_equals( clib_sign( 'save_item', 7, (int) $m[1] ), $m[2] ), 'fields() token verifies with the expected key' );
clib_check( 'too_fast' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => $m[1] . '.' . $m[2] ) ), 'form sent the same second: too_fast' );

$bot = $good;
$bot['clib_website'] = 'http://spam.example';
clib_check( 'honeypot' === CLIB_Guard::check_form( 'save_item', $bot ), 'filled honeypot refused' );
$bot['clib_website'] = '   ';
clib_check( '' === CLIB_Guard::check_form( 'save_item', $bot ), 'whitespace-only honeypot (autofill quirk) accepted' );
$bot['clib_website'] = array( 'x' );
clib_check( 'honeypot' === CLIB_Guard::check_form( 'save_item', $bot ), 'array honeypot refused' );

$no = $good;
unset( $no['_clib_ft'] );
clib_check( 'missing' === CLIB_Guard::check_form( 'save_item', $no ), 'missing token refused' );

foreach ( array( 'abc', '123', '123.', '123.zz', array( '1.2' ), str_repeat( '9', 200 ), ( $now - 10 ) . '.' . strtoupper( clib_sign( 'save_item', 7, $now - 10 ) ), ( $now - 10 ) . '.' . clib_sign( 'save_item', 7, $now - 10 ) . "\n" ) as $i => $bad ) {
	clib_check( 'malformed' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => $bad ) ), 'malformed token #' . $i . ' refused' );
}

// Forgery: change the time, reuse on another action, reuse by another user.
clib_check( 'bad_signature' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => ( $now - 999 ) . '.' . clib_sign( 'save_item', 7, $now - 10 ) ) ), 'edited timestamp refused' );
clib_check( 'bad_signature' === CLIB_Guard::check_form( 'delete_item', $good ), 'token from another form refused' );
$GLOBALS['clib_test_user'] = 8;
clib_check( 'bad_signature' === CLIB_Guard::check_form( 'save_item', $good ), 'token from another user refused' );
$GLOBALS['clib_test_user'] = 7;
clib_check( 'bad_signature' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => ( $now - 10 ) . '.' . hash_hmac( 'sha256', 'form|save_item|7|' . ( $now - 10 ), 'guess' ) ) ), 'token signed with a guessed key refused' );
clib_check( 'bad_signature' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => ( $now + 600 ) . '.' . clib_sign( 'save_item', 7, $now + 600 ) ) ), 'token from the future refused' );

// Timing windows.
clib_check( 'too_fast' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => ( $now - 2 ) . '.' . clib_sign( 'save_item', 7, $now - 2 ) ) ), 'item form after 2s: too_fast (minimum 3)' );
clib_check( '' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => ( $now - 3 ) . '.' . clib_sign( 'save_item', 7, $now - 3 ) ) ), 'item form after 3s: accepted' );
clib_check( '' === CLIB_Guard::check_form( 'checkin', array( '_clib_ft' => ( $now - 1 ) . '.' . clib_sign( 'checkin', 7, $now - 1 ) ) ), 'check in after 1s: accepted (scanner minimum)' );
clib_check( 'too_fast' === CLIB_Guard::check_form( 'checkout', array( '_clib_ft' => $now . '.' . clib_sign( 'checkout', 7, $now ) ) ), 'check out after 0s: too_fast' );
clib_check( 'expired' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => ( $now - 90000 ) . '.' . clib_sign( 'save_item', 7, $now - 90000 ) ) ), 'form older than a day: expired' );

// Configuration: constant override, filter, clamping.
define( 'CLIB_FORM_MIN_SECONDS', 5 );
clib_check( 5 === CLIB_Guard::config( 'form_min_seconds' ), 'wp-config constant overrides the default' );
clib_check( 'too_fast' === CLIB_Guard::check_form( 'save_item', array( '_clib_ft' => ( $now - 4 ) . '.' . clib_sign( 'save_item', 7, $now - 4 ) ) ), 'constant takes effect' );
$GLOBALS['clib_test_filters']['clib_guard_form_min_seconds'] = 9999;
clib_check( 60 === CLIB_Guard::config( 'form_min_seconds' ), 'filter value clamped to the maximum' );
$GLOBALS['clib_test_filters']['clib_guard_form_min_seconds'] = 'abc';
clib_check( 5 === CLIB_Guard::config( 'form_min_seconds' ), 'non-numeric filter value falls back to the constant' );
$GLOBALS['clib_test_filters']['clib_guard_form_max_age'] = 0;
clib_check( 600 === CLIB_Guard::config( 'form_max_age' ), 'max age cannot be set below 10 minutes' );
$GLOBALS['clib_test_filters'] = array();
$GLOBALS['clib_test_filters']['clib_catalog_search_rate_limit'] = 0;
clib_check( 0 === CLIB_Guard::config( 'search_limit' ), '1.4.1 filter clib_catalog_search_rate_limit still works' );
$GLOBALS['clib_test_filters'] = array();
clib_check( 0 === CLIB_Guard::config( 'no_such_key' ), 'unknown key gives 0' );
$GLOBALS['clib_test_filters']['clib_guard_honeypot'] = 0;
clib_check( false === strpos( CLIB_Guard::fields( 'checkout' ), 'clib_website' ), 'honeypot can be turned off' );
clib_check( '' === CLIB_Guard::check_form( 'save_item', array( 'clib_website' => 'x', '_clib_ft' => ( $now - 10 ) . '.' . clib_sign( 'save_item', 7, $now - 10 ) ) ), 'honeypot off: not checked' );
$GLOBALS['clib_test_filters'] = array();

/* --------------------------------------------------------- refuse_form(). */
$GLOBALS['clib_test_transients'] = array();
CLIB_Audit::$events              = array();
$codes                           = array();
foreach ( array( 'too_fast' => 429, 'expired' => 403, 'missing' => 403, 'honeypot' => 400, 'bad_signature' => 400, 'malformed' => 400 ) as $reason => $code ) {
	try {
		CLIB_Guard::refuse_form( $reason, 'checkout' );
		clib_check( false, 'refuse_form stops: ' . $reason );
	} catch ( CLIB_Test_Die $e ) {
		clib_check( $code === $e->args['response'], "refuse_form $reason answers $code" );
		clib_check( false === stripos( $e->getMessage(), 'honeypot' ) && false === stripos( $e->getMessage(), 'signature' ), "message for $reason does not reveal which check failed" );
	}
}
clib_check( 6 === count( CLIB_Audit::$events ), 'each distinct refusal reason logged' );
foreach ( CLIB_Audit::$events as $ev ) {
	clib_check( 'bot_form' === $ev[0] && 'security' === $ev[1], 'logged as bot_form / security' );
	clib_check( 1 === preg_match( '/^h:[a-f0-9]{16}$/', $ev[3] ), 'logged with hashed IP' );
}
try {
	CLIB_Guard::refuse_form( 'honeypot', 'checkout' );
} catch ( CLIB_Test_Die $e ) {
	clib_check( 6 === count( CLIB_Audit::$events ), 'same refusal from the same client not logged twice in 10 minutes' );
}

/* ----------------------------------------------------------- Hashed IPs. */
$h1                     = CLIB_Guard::ip_hash();
$_SERVER['REMOTE_ADDR'] = '203.0.113.51';
$h2                     = CLIB_Guard::ip_hash();
clib_check( $h1 !== $h2, 'different IPs hash differently' );
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';
clib_check( CLIB_Guard::ip_hash() === $h1, 'same IP hashes the same (bursts can be correlated)' );
clib_check( false === strpos( $h1, '203' ), 'hash does not contain the address' );
$_SERVER['REMOTE_ADDR'] = "1.2.3.4\r\nX-Evil: 1";
clib_check( 'h:unknown' === CLIB_Guard::ip_hash(), 'invalid REMOTE_ADDR: h:unknown' );
$_SERVER['REMOTE_ADDR'] = array( '1.2.3.4' );
clib_check( 'h:unknown' === CLIB_Guard::ip_hash(), 'array REMOTE_ADDR: h:unknown' );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '9.9.9.9';
$_SERVER['REMOTE_ADDR']          = '203.0.113.50';
clib_check( CLIB_Guard::ip_hash() === $h1, 'X-Forwarded-For is ignored' );

/* ------------------------------------------------------------ Probes. */
$probes = array(
	"' OR 1=1 --",
	'" or "1"="1',
	'1 UNION ALL SELECT user_pass FROM wp_users',
	'x; DROP TABLE wp_clib_items',
	'sleep(5)',
	'<script>alert(1)</script>',
	'<svg onload=alert(1)>',
	'javascript:alert(1)',
	'../../wp-config.php',
	'..\\..\\windows',
	"a\0b",
	'${jndi:ldap://x/a}',
	'{{7*7}}',
	'/**/select/**/',
	'information_schema.tables',
);
foreach ( $probes as $p ) {
	clib_check( CLIB_Guard::is_probe( $p ), 'probe detected: ' . $p );
}
$titles = array( "Children's Bible", 'Peter and Paul', 'Rock of Ages', 'C. S. Lewis', 'Sleep, Holy Babe', 'Union Hymnal', 'Select Anthems', 'Bach -- Cantatas', 'O Come, All Ye Faithful', '978-0-06-112008-4', 'Hymns for Advent / Christmas' );
foreach ( $titles as $t ) {
	clib_check( ! CLIB_Guard::is_probe( $t ), 'real title not flagged: ' . $t );
}
clib_check( ! CLIB_Guard::is_probe( array( 'x' ) ) && ! CLIB_Guard::is_probe( '' ), 'non-string / empty not flagged' );

/* ----------------------------------------------- search_state() + logging. */
$GLOBALS['clib_test_user']       = 0;
$GLOBALS['clib_test_transients'] = array();
CLIB_Audit::$events              = array();

$_GET = array( 'clib_q' => "' OR 1=1 --" );
for ( $i = 1; $i <= 7; $i++ ) {
	CLIB_Guard::reset();
	clib_check( 'ok' === CLIB_Guard::search_state(), 'probe search ' . $i . ' still runs (logged, not blocked)' );
}
$probe_ev = array_values( array_filter( CLIB_Audit::$events, function ( $e ) {
	return 'search_probe' === $e[0];
} ) );
clib_check( 1 === count( $probe_ev ), 'probe burst logged once at the threshold (5)' );
clib_check( isset( $probe_ev[0] ) && false !== strpos( $probe_ev[0][2], '5 suspicious' ), 'log says how many' );
clib_check( isset( $probe_ev[0] ) && 1 === preg_match( '/^h:[a-f0-9]{16}$/', $probe_ev[0][3] ), 'probe log uses hashed IP' );

$_GET = array( 'clib_q' => '<script>alert(document.cookie)</script>' );
$GLOBALS['clib_test_transients'] = array();
CLIB_Audit::$events              = array();
for ( $i = 0; $i < 5; $i++ ) {
	CLIB_Guard::reset();
	CLIB_Guard::search_state();
}
clib_check( isset( CLIB_Audit::$events[0] ) && false === strpos( CLIB_Audit::$events[0][2], '<script' ), 'logged sample is sanitised (no tags)' );

$_GET = array( 'clib_q' => array( 'a' ) );
CLIB_Guard::reset();
clib_check( 'ok' === CLIB_Guard::search_state(), 'array clib_q: ignored, not an error' );

$_GET = array( 'clib_q' => str_repeat( 'x', 5000 ) );
CLIB_Guard::reset();
clib_check( 'too_long' === CLIB_Guard::search_state(), 'oversized term: too_long' );
$_GET = array( 'clib_q' => '   ' );
CLIB_Guard::reset();
clib_check( 'ok' === CLIB_Guard::search_state(), 'blank term: not counted' );

// Rate limit with a small configured limit.
$GLOBALS['clib_test_filters']['clib_guard_search_limit'] = 3;
$GLOBALS['clib_test_transients']                         = array();
CLIB_Audit::$events                                      = array();
$_GET                                                    = array( 'clib_q' => 'hymn' );
$seen                                                    = array();
for ( $i = 0; $i < 6; $i++ ) {
	CLIB_Guard::reset();
	$seen[] = CLIB_Guard::search_state();
}
clib_check( array( 'ok', 'ok', 'ok', 'limited', 'limited', 'limited' ) === $seen, 'rate limit: 4th and later searches limited' );
clib_check( 1 === count( CLIB_Audit::$events ) && 'search_limited' === CLIB_Audit::$events[0][0], 'rate limit: logged once per window' );
CLIB_Guard::reset();
$a = CLIB_Guard::search_state();
CLIB_Guard::reset();
clib_check( 'limited' === $a, 'state cached once per request' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
CLIB_Guard::reset();
clib_check( 'ok' === CLIB_Guard::search_state(), 'rate limit: another IP has its own bucket' );
$GLOBALS['clib_test_user'] = 12;
CLIB_Guard::reset();
clib_check( 'ok' === CLIB_Guard::search_state(), 'rate limit: logged-in user counted separately' );
$GLOBALS['clib_test_user'] = 0;
$_SERVER['REMOTE_ADDR']    = '203.0.113.50';
foreach ( $GLOBALS['clib_test_transients'] as $k => $t ) {
	if ( 0 === strpos( $k, 'clib_srl_' ) ) {
		$GLOBALS['clib_test_transients'][ $k ]['v'][0] = time() - 61;
	}
}
CLIB_Guard::reset();
clib_check( 'ok' === CLIB_Guard::search_state(), 'rate limit: resets after the window' );
clib_check( false === strpos( json_encode( $GLOBALS['clib_test_transients'] ) . json_encode( CLIB_Audit::$events ), '203.0.113.50' ), 'raw IP never stored in transients or log' );
$GLOBALS['clib_test_filters']['clib_guard_search_limit'] = 0;
$GLOBALS['clib_test_transients']                         = array();
for ( $i = 0; $i < 50; $i++ ) {
	CLIB_Guard::reset();
	$seen = CLIB_Guard::search_state();
}
clib_check( 'ok' === $seen && array() === $GLOBALS['clib_test_transients'], 'limit 0 turns the rate limit off and writes nothing' );
$GLOBALS['clib_test_filters'] = array();

/* ------------------------------------------------- Site-wide log cap. */
$GLOBALS['clib_test_transients']                             = array();
CLIB_Audit::$events                                          = array();
$GLOBALS['clib_test_filters']['clib_guard_log_max_per_hour'] = 3;
for ( $i = 0; $i < 10; $i++ ) {
	$_SERVER['REMOTE_ADDR'] = '192.0.2.' . ( $i + 1 ); // Distributed: a new client each time.
	CLIB_Guard::log_event( 'bot_form', 'honeypot', 'x' );
}
clib_check( 3 === count( CLIB_Audit::$events ), 'site-wide hourly cap stops a distributed log flood' );
$GLOBALS['clib_test_filters'] = array();

clib_done();
