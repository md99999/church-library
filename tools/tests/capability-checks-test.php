<?php
/**
 * Tests for capability enforcement (1.5.6): every restricted action is
 * protected by a WordPress capability check in the code that handles the
 * request, and again in the code that performs the action. A nonce is checked
 * as well, for CSRF only; it is never treated as authorization, and hiding a
 * button is never relied on.
 *
 * Part 1 runs CLIB_Perms::require_caps() and the gated functions with a fake
 * user. Part 2 reads the plugin source and fails if a request handler or a
 * gated function loses its check, so a future change cannot drop one quietly.
 *
 * Run from the plugin folder:  php tools/tests/capability-checks-test.php
 * Exit code 0 means every check passed.
 *
 * @package ChurchLibrary
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* ------------------------------------------------ Stand-ins used only here. */

define( 'CLIB_VERSION', 'test' );

function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['clib_test_caps'], true );
}
function is_wp_error( $v ) {
	return $v instanceof WP_Error;
}
class WP_Error {
	private $code;
	private $msg;
	public function __construct( $code = '', $msg = '' ) {
		$this->code = $code;
		$this->msg  = $msg;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->msg;
	}
}
class CLIB_Test_Died extends Exception {}
function wp_die( $msg = '', $code = 0 ) {
	throw new CLIB_Test_Died( (string) $msg, (int) $code );
}
function add_action() {}
function apply_filters( $hook, $value ) {
	return $value;
}
class CLIB_Settings {
	public static function get( $key ) {
		return null;
	}
}

require dirname( __DIR__, 2 ) . '/includes/class-clib-perms.php';
require dirname( __DIR__, 2 ) . '/includes/class-clib-loans.php';
require dirname( __DIR__, 2 ) . '/includes/class-clib-import.php';

function clib_as( $user, array $caps ) {
	$GLOBALS['clib_test_user'] = $user;
	$GLOBALS['clib_test_caps'] = $caps;
}
function clib_refused( $v ) {
	return is_wp_error( $v ) && 'clib_forbidden' === $v->get_error_code();
}

/* =================================================== Part 1: runtime. */

/* ---------------------------------------------- require_caps() fails closed. */

clib_as( 0, array( 'clib_view', 'clib_manage_items' ) );
clib_check( clib_refused( CLIB_Perms::require_caps( 'clib_view' ) ), 'guest refused even if a cap is somehow present' );

clib_as( 7, array( 'clib_view', 'clib_manage_items' ) );
clib_check( true === CLIB_Perms::require_caps( 'clib_view' ), 'signed-in user with the cap allowed' );
clib_check( true === CLIB_Perms::require_caps( array( 'clib_view', 'clib_manage_items' ) ), 'all listed caps held: allowed' );
clib_check( clib_refused( CLIB_Perms::require_caps( 'clib_delete_items' ) ), 'missing cap refused' );
clib_check( clib_refused( CLIB_Perms::require_caps( array( 'clib_view', 'clib_delete_items' ) ) ), 'one of two caps missing: refused' );
clib_check( clib_refused( CLIB_Perms::require_caps( array() ) ), 'empty list refused (fails closed)' );
clib_check( clib_refused( CLIB_Perms::require_caps( '' ) ), 'empty cap name refused' );
clib_check( clib_refused( CLIB_Perms::require_caps( array( array( 'clib_view' ) ) ) ), 'non-string cap refused' );
clib_check( clib_refused( CLIB_Perms::require_caps( null ) ), 'null refused' );

$died = 0;
try {
	CLIB_Perms::require_caps_or_die( 'clib_reports' );
} catch ( CLIB_Test_Died $e ) {
	$died = $e->getCode();
}
clib_check( 403 === $died, 'require_caps_or_die() stops with 403' );

/* ------------------------- Gated functions refuse before touching the DB. */

$GLOBALS['wpdb']->prepared = array();
clib_as( 7, array( 'clib_view', 'clib_manage_items', 'clib_circulate' ) ); // No delete.
clib_check( clib_refused( CLIB_Items::delete( 3 ) ), 'Items::delete refused without clib_delete_items' );
clib_as( 7, array( 'clib_view', 'clib_delete_items', 'clib_circulate' ) ); // No manage.
clib_check( clib_refused( CLIB_Items::archive( 3 ) ), 'Items::archive refused without clib_manage_items' );
clib_check( clib_refused( CLIB_Items::restore( 3 ) ), 'Items::restore refused without clib_manage_items' );
clib_check( clib_refused( CLIB_Items::save_from_request( array( 'title' => 'x' ), 0 ) ), 'Items::save_from_request refused without clib_manage_items' );
clib_check( clib_refused( CLIB_Items::handle_image_upload( 'clib_image' ) ), 'image upload refused without clib_manage_items' );
clib_check( clib_refused( CLIB_Items::sideload_image( 'https://covers.openlibrary.org/x.jpg', 'c.jpg', 't' ) ), 'cover download refused without clib_manage_items' );
clib_as( 7, array( 'clib_view', 'clib_manage_items' ) ); // No circulate.
clib_check( clib_refused( CLIB_Loans::checkout( 3, array() ) ), 'Loans::checkout refused without clib_circulate' );
clib_check( clib_refused( CLIB_Loans::checkin( 3, array() ) ), 'Loans::checkin refused without clib_circulate' );
clib_check( array() === $GLOBALS['wpdb']->prepared, 'no query was prepared for any refused action' );

clib_as( 0, array() );
clib_check( clib_refused( CLIB_Items::delete( 3 ) ) && clib_refused( CLIB_Loans::checkout( 3, array() ) ), 'guest refused' );

/* ------------------------------------------------ CSV import options. */

clib_as( 7, array( 'clib_view' ) );
clib_check( clib_refused( CLIB_Import::allowed( array( 'dry_run' => true ) ) ), 'import needs clib_import, even a preview' );
clib_as( 7, array( 'clib_view', 'clib_import' ) );
clib_check( true === CLIB_Import::allowed( array( 'dry_run' => true, 'add_classes' => true, 'update_existing' => true ) ), 'preview needs only clib_import' );
clib_check( clib_refused( CLIB_Import::allowed( array() ) ), 'saving an import needs clib_manage_items' );
clib_check( clib_refused( CLIB_Import::allowed( array( 'update_existing' => true ) ) ), 'overwriting existing items needs clib_manage_items' );
clib_check( clib_refused( CLIB_Import::run( 'clib_csv', array() ) ), 'run() enforces it before reading the upload' );
clib_check( clib_refused( CLIB_Import::run_file( __FILE__, 'x.csv', array() ) ), 'run_file() enforces it before opening the file' );
clib_as( 7, array( 'clib_view', 'clib_import', 'clib_manage_items' ) );
clib_check( true === CLIB_Import::allowed( array( 'update_existing' => true ) ), 'import + manage items may save and update' );
clib_check( clib_refused( CLIB_Import::allowed( array( 'add_classes' => true ) ) ), 'adding classifications needs clib_manage_lists' );
clib_as( 7, array( 'clib_view', 'clib_import', 'clib_manage_items', 'clib_manage_lists' ) );
clib_check( true === CLIB_Import::allowed( array( 'add_classes' => true ) ), 'with clib_manage_lists, classifications may be added' );

/* ====================================== Part 2: source-level guarantees. */

$root = dirname( __DIR__, 2 );

/** Body of a method (text between its braces), or '' when not found. */
function clib_method_body( $src, $name ) {
	if ( ! preg_match( '/function\s+' . preg_quote( $name, '/' ) . '\s*\(/', $src, $m, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}
	$open = strpos( $src, '{', $m[0][1] );
	if ( false === $open ) {
		return '';
	}
	$depth = 0;
	$len   = strlen( $src );
	for ( $i = $open; $i < $len; $i++ ) {
		if ( '{' === $src[ $i ] ) {
			++$depth;
		} elseif ( '}' === $src[ $i ] ) {
			--$depth;
			if ( 0 === $depth ) {
				return substr( $src, $open + 1, $i - $open - 1 );
			}
		}
	}
	return '';
}

$known_caps = array_merge( array_keys( CLIB_Perms::caps() ), array( 'manage_options' ) );

/* -------------------------- admin-post.php: every action has guard( nonce, cap ). */

$admin = file_get_contents( $root . '/admin/class-clib-admin.php' );
preg_match( '/\$actions\s*=\s*array\((.*?)\);/s', $admin, $m );
preg_match_all( "/'(clib_[a-z_]+)'/", isset( $m[1] ) ? $m[1] : '', $am );
$actions = $am[1];
clib_check( count( $actions ) >= 20, 'admin action list found (' . count( $actions ) . ' actions)' );
foreach ( $actions as $a ) {
	$body = clib_method_body( $admin, 'handle_' . substr( $a, 5 ) );
	$ok   = (bool) preg_match( "/self::guard\(\s*'([a-z_]+)'(?:\s*\.\s*\\\$id)?\s*,\s*'([a-z_]+)'\s*\)/", $body, $g );
	clib_check( $ok && in_array( $g[2], $known_caps, true ), "admin action $a: guard() with a known capability" );
	// guard() must be the first call that can act on input (only reading the id for the nonce may come first).
	$before = $ok ? substr( $body, 0, strpos( $body, 'self::guard(' ) ) : $body;
	clib_check( '' === trim( preg_replace( '/\$id\s*=\s*CLIB_Util::int\(\s*CLIB_Util::post\(\s*\'id\'\s*\)\s*\);\s*(\/\/[^\n]*)?/', '', $before ) ), "admin action $a: nothing runs before guard()" );
}
$guard = clib_method_body( $admin, 'guard' );
clib_check( false !== strpos( $guard, "'POST' !==" ), 'guard(): POST only' );
clib_check( false !== strpos( $guard, 'check_admin_referer(' ), 'guard(): nonce (CSRF)' );
clib_check( false !== strpos( $guard, 'current_user_can( $cap )' ) && false !== strpos( $guard, '403' ), 'guard(): capability check with 403' );
clib_check( false === strpos( $admin, 'admin_post_nopriv_' ), 'no admin_post_nopriv_ handlers' );

/* --------------------------------- Admin pages: render() checks the page cap. */

$render = clib_method_body( $admin, 'render' );
clib_check( false !== strpos( $render, 'current_user_can( $pages[ $page ][1] )' ), 'admin render() checks the page capability itself, not only the menu' );

/* ------------------------------------------- Front-end POST actions. */

$public = file_get_contents( $root . '/public/class-clib-public.php' );
preg_match_all( '/private static function do_([a-z_]+)\(/', $public, $dm );
$front = $dm[1];
preg_match( '/const ACTIONS = array\((.*?)\);/s', $public, $pm );
preg_match_all( "/'([a-z_]+)'\s*=>\s*'([a-z_]+)'/", isset( $pm[1] ) ? $pm[1] : '', $pairs, PREG_SET_ORDER );
$listed = array();
foreach ( $pairs as $p ) {
	$listed[ $p[1] ] = $p[2];
	clib_check( in_array( $p[2], $known_caps, true ), "front action {$p[1]} needs a known capability" );
}
clib_check( array() === array_diff( $front, array_keys( $listed ) ) && array() === array_diff( array_keys( $listed ), $front ), 'every do_* handler has exactly one ACTIONS entry' );
$handle = clib_method_body( $public, 'handle' );
$p_cap  = strpos( $handle, 'current_user_can( self::ACTIONS[ $action ] )' );
$p_call = strpos( $handle, 'call_user_func(' );
clib_check( false !== $p_cap && false !== $p_call && $p_cap < $p_call, 'front handle(): capability checked before the action runs' );
clib_check( false !== strpos( $handle, 'wp_verify_nonce(' ), 'front handle(): nonce (CSRF) checked as well' );
clib_check( false !== strpos( $handle, '! is_user_logged_in()' ), 'front handle(): guests refused' );

/* ----------------------------------------------- AJAX and REST. */

$all_src = '';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	$path = $file->getPathname();
	if ( '.php' !== substr( $path, -4 ) || false !== strpos( $path, DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR ) || false !== strpos( $path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR ) ) {
		continue;
	}
	$all_src .= file_get_contents( $path );
}
clib_check( ! preg_match( "/add_action\(\s*['\"](wp_ajax_nopriv_|admin_post_nopriv_)/", $all_src ), 'no AJAX or admin-post action is open to guests' );
clib_check( false === strpos( $all_src, "'__return_true'" ), 'no REST route or filter opens access with __return_true' );
preg_match_all( "/add_action\(\s*'wp_ajax_[a-z_]+'\s*,\s*array\(\s*__CLASS__\s*,\s*'([a-z_]+)'/", $all_src, $ajax );
foreach ( $ajax[1] as $fn ) {
	$body = clib_method_body( file_get_contents( $root . '/includes/class-clib-lookup.php' ), $fn );
	clib_check( false !== strpos( $body, 'check_ajax_referer(' ) && false !== strpos( $body, 'current_user_can(' ), "AJAX $fn: nonce and capability" );
}

/* ----------------- Gated functions keep their own check as the first statement. */

$gated = array(
	'includes/class-clib-items.php'   => array(
		'save_from_request'   => "'clib_manage_items'",
		'archive'             => "'clib_manage_items'",
		'restore'             => "'clib_manage_items'",
		'delete'              => "'clib_delete_items'",
		'handle_image_upload' => "'clib_manage_items'",
		'sideload_image'      => "'clib_manage_items'",
	),
	'includes/class-clib-loans.php'   => array(
		'checkout' => "'clib_circulate'",
		'checkin'  => "'clib_circulate'",
	),
	'includes/class-clib-tools.php'   => array(
		'fix_ids' => "array( 'clib_delete_items', 'clib_manage_items' )",
		'merge'   => "array( 'clib_delete_items', 'clib_manage_items' )",
	),
	'includes/class-clib-bulk.php'    => array(
		'prepare' => "'clib_bulk_edit'",
		'apply'   => "'clib_bulk_edit'",
	),
	'includes/class-clib-lov.php'     => array(
		'update' => "'clib_manage_lists'",
		'delete' => "'clib_manage_lists'",
	),
	'includes/class-clib-settings.php' => array(
		'save' => "'manage_options'",
	),
	'includes/class-clib-perms.php'   => array(
		'save_matrix' => "'manage_options'",
	),
	'includes/class-clib-lookup.php'  => array(
		'import_cover' => "'clib_manage_items'",
	),
	'includes/class-clib-export.php'  => array(
		'send'                => "'clib_import'",
		'send_music_template' => "'clib_import'",
	),
	'includes/class-clib-reports.php' => array(
		'send_csv' => "'clib_reports'",
	),
);
foreach ( $gated as $rel => $fns ) {
	$src = file_get_contents( $root . '/' . $rel );
	foreach ( $fns as $fn => $caps ) {
		$body  = ltrim( clib_method_body( $src, $fn ) );
		$first = strtok( $body, "\n" );
		clib_check( preg_match( '/(CLIB_Perms|self)::require_caps(_or_die)?\(/', $first ) && false !== strpos( $first, $caps ), "$rel $fn(): require_caps( $caps ) is its first statement" );
	}
}
$imp = file_get_contents( $root . '/includes/class-clib-import.php' );
foreach ( array( 'run', 'run_file' ) as $fn ) {
	clib_check( 0 === strpos( ltrim( clib_method_body( $imp, $fn ) ), '$allowed = self::allowed( $defaults );' ), "import $fn(): allowed() is its first statement" );
}

clib_done();
