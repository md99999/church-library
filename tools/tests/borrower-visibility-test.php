<?php
/**
 * Tests for 1.5.5 borrower privacy: who borrowed what (name, email, contact,
 * loan history) is visible only to Administrators (manage_options) and the
 * Church Librarian role. Every other role, including roles the permission
 * matrix gives "Check out / check in" or "View reports", and every guest, is
 * refused. Reports (on screen and CSV) drop the borrower columns for them,
 * and every template that prints borrower data is gated.
 *
 * Run from the plugin folder:  php tools/tests/borrower-visibility-test.php
 * Exit code 0 means every check passed.
 *
 * @package ChurchLibrary
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* ------------------------------------------------ Stand-ins used only here. */

class WP_User {
	public $ID    = 0;
	public $roles = array();
}
function wp_get_current_user() {
	$u        = new WP_User();
	$u->ID    = get_current_user_id();
	$u->roles = $u->ID ? $GLOBALS['clib_test_roles_of_user'] : array();
	return $u;
}
function current_user_can( $cap ) {
	return is_user_logged_in() && ! empty( $GLOBALS['clib_test_caps'][ $cap ] );
}
class CLIB_Settings {
	public static function get( $key ) {
		return 'show_borrowers' === $key ? 1 : null; // Old switch left "on": must have no effect.
	}
}

require dirname( __DIR__, 2 ) . '/includes/class-clib-perms.php';
require dirname( __DIR__, 2 ) . '/includes/class-clib-reports.php';

/**
 * Sign in as a user with the given roles and capabilities (0 roles = guest).
 *
 * @param array $roles Role slugs; empty for a guest.
 * @param array $caps  Capabilities held.
 */
function clib_as( array $roles, array $caps ) {
	$GLOBALS['clib_test_user']          = $roles ? 7 : 0;
	$GLOBALS['clib_test_roles_of_user'] = $roles;
	$GLOBALS['clib_test_caps']          = array_fill_keys( $caps, true );
}

$staff_caps = array( 'read', 'clib_view', 'clib_manage_items', 'clib_circulate', 'clib_reports', 'clib_import', 'clib_delete_items' );

/* --------------------------------------------- can_see_borrowers(): roles. */

clib_as( array(), array() );
clib_check( false === CLIB_Perms::can_see_borrowers(), 'guest cannot see borrowers' );

clib_as( array(), array( 'manage_options', 'clib_circulate' ) );
clib_check( false === CLIB_Perms::can_see_borrowers(), 'logged-out request never sees borrowers, whatever caps are faked' );

clib_as( array( 'administrator' ), array_merge( $staff_caps, array( 'manage_options' ) ) );
clib_check( true === CLIB_Perms::can_see_borrowers(), 'administrator sees borrowers' );

clib_as( array( CLIB_Perms::ROLE ), array_keys( CLIB_Perms::librarian_caps() ) );
clib_check( true === CLIB_Perms::can_see_borrowers(), 'Church Librarian sees borrowers' );

foreach ( array( 'editor', 'author', 'contributor' ) as $r ) {
	clib_as( array( $r ), $staff_caps );
	clib_check( false === CLIB_Perms::can_see_borrowers(), $r . ' with circulate + reports does NOT see borrowers' );
}

clib_as( array( 'subscriber' ), array( 'read', 'clib_view' ) );
clib_check( false === CLIB_Perms::can_see_borrowers(), 'subscriber does not see borrowers even with the old show_borrowers switch on' );

clib_as( array( 'editor', CLIB_Perms::ROLE ), $staff_caps );
clib_check( true === CLIB_Perms::can_see_borrowers(), 'a user who also holds the Church Librarian role sees borrowers' );

clib_as( array( 'clib_librarian_fake' ), $staff_caps );
clib_check( false === CLIB_Perms::can_see_borrowers(), 'a look-alike role slug does not match' );

/* --------------------------------------- Reports drop borrower columns. */

$limit   = new ReflectionMethod( 'CLIB_Reports', 'limit_pii' );
$limit->setAccessible( true );
$section = array(
	'title'   => 'Overdue',
	'columns' => array(
		'item_code' => 'Item ID',
		'borrower'  => 'Checked Out By',
		'email'     => 'Email',
		'contact'   => 'Contact',
		'due'       => 'Due',
	),
	'rows'    => array(
		array(
			'item_code' => 'BOOK-000001',
			'borrower'  => 'Jane Doe',
			'email'     => 'jane@example.org',
			'contact'   => '555-0100',
			'due'       => '2026-01-01',
		),
	),
);

clib_as( array( 'editor' ), $staff_caps );
$out  = $limit->invoke( null, $section );
$flat = json_encode( $out );
clib_check( ! isset( $out['columns']['borrower'], $out['columns']['email'], $out['columns']['contact'] ), 'editor report: borrower, email, contact columns removed' );
clib_check( false === strpos( $flat, 'Jane' ) && false === strpos( $flat, 'jane@' ) && false === strpos( $flat, '555-0100' ), 'editor report: no borrower values anywhere in the section (also the CSV source)' );
clib_check( 'BOOK-000001' === $out['rows'][0]['item_code'] && '2026-01-01' === $out['rows'][0]['due'], 'editor report: non-personal columns kept' );

clib_as( array( CLIB_Perms::ROLE ), array_keys( CLIB_Perms::librarian_caps() ) );
clib_check( $section === $limit->invoke( null, $section ), 'Church Librarian report: unchanged' );

clib_as( array( 'administrator' ), array_merge( $staff_caps, array( 'manage_options' ) ) );
clib_check( $section === $limit->invoke( null, $section ), 'administrator report: unchanged' );

/* ------------- Every template that prints borrower data is gated (static). */

$root  = dirname( __DIR__, 2 );
$files = array_merge(
	glob( $root . '/admin/views/*.php' ),
	glob( $root . '/admin/views/partials/*.php' ),
	glob( $root . '/public/views/*.php' ),
	glob( $root . '/public/views/partials/*.php' ),
	array( $root . '/admin/class-clib-admin.php', $root . '/public/class-clib-public.php' )
);
// Pages allowed to print borrower data without the helper: the audit log is
// manage_options only, and My Loans shows only the signed-in user's own loans.
$exempt = array( 'audit.php', 'myloans.php' );
foreach ( $files as $f ) {
	if ( in_array( basename( $f ), $exempt, true ) ) {
		continue;
	}
	$src = file_get_contents( $f );
	if ( ! preg_match_all( '/->borrower_(name|email|contact)\b/', $src, $m, PREG_OFFSET_CAPTURE ) ) {
		continue;
	}
	$gated = false !== strpos( $src, 'CLIB_Perms::can_see_borrowers()' );
	clib_check( $gated, 'borrower output in ' . str_replace( $root . '/', '', $f ) . ' uses CLIB_Perms::can_see_borrowers()' );
}
clib_check( false === strpos( file_get_contents( $root . '/admin/views/settings.php' ), 'show_borrowers' ), 'settings page no longer offers the show_borrowers switch' );
clib_check( false === strpos( file_get_contents( $root . '/includes/class-clib-perms.php' ), "get( 'show_borrowers' )" ), 'can_see_borrowers() ignores the old show_borrowers setting' );

clib_done();
