<?php
/**
 * Tests for the 1.5.0 Church Librarian role (CLIB_Perms): the role is created
 * with "read" plus every library capability and nothing else, is never given
 * manage_options or other WordPress admin capabilities, survives the
 * permission matrix without being refilled, has foreign capabilities stripped,
 * and is removed on uninstall with its users moved to Subscriber.
 *
 * Run from the plugin folder:  php tools/tests/librarian-role-test.php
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

class WP_Role {
	public $name;
	public $capabilities;
	public function __construct( $name, $caps ) {
		$this->name         = $name;
		$this->capabilities = $caps;
	}
	public function add_cap( $cap ) {
		$this->capabilities[ $cap ] = true;
	}
	public function remove_cap( $cap ) {
		unset( $this->capabilities[ $cap ] );
	}
	public function has_cap( $cap ) {
		return ! empty( $this->capabilities[ $cap ] );
	}
}
class WP_Roles_Fake {
	public $role_objects = array();
}
class WP_User {
	public $ID;
	public $roles;
	public function __construct( $id ) {
		$this->ID    = $id;
		$this->roles = &$GLOBALS['clib_test_user_roles'][ $id ];
	}
	public function remove_role( $r ) {
		$this->roles = array_values( array_diff( $this->roles, array( $r ) ) );
	}
	public function add_role( $r ) {
		$this->roles[] = $r;
	}
}

$GLOBALS['clib_test_roles']   = new WP_Roles_Fake();
$GLOBALS['clib_test_options'] = array();

function wp_roles() {
	return $GLOBALS['clib_test_roles'];
}
function get_role( $name ) {
	return isset( $GLOBALS['clib_test_roles']->role_objects[ $name ] ) ? $GLOBALS['clib_test_roles']->role_objects[ $name ] : null;
}
function add_role( $name, $label, $caps ) {
	if ( get_role( $name ) ) {
		return null;
	}
	$GLOBALS['clib_test_roles']->role_objects[ $name ] = new WP_Role( $name, $caps );
	return $GLOBALS['clib_test_roles']->role_objects[ $name ];
}
function remove_role( $name ) {
	unset( $GLOBALS['clib_test_roles']->role_objects[ $name ] );
}
function get_users( $args ) {
	$out = array();
	foreach ( $GLOBALS['clib_test_user_roles'] as $id => $roles ) {
		if ( in_array( $args['role'], $roles, true ) ) {
			$out[] = $id;
		}
	}
	return $out;
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $d = false ) {
		return array_key_exists( $k, $GLOBALS['clib_test_options'] ) ? $GLOBALS['clib_test_options'][ $k ] : $d;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $k, $v, $autoload = null ) {
		$GLOBALS['clib_test_options'][ $k ] = $v;
		return true;
	}
}
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $k ) {
		unset( $GLOBALS['clib_test_options'][ $k ] );
		return true;
	}
}

function is_wp_error( $v ) {
	return $v instanceof WP_Error;
}
class WP_Error {
	public function __construct( $code = '', $msg = '' ) {}
}
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['clib_test_caps'], true );
}

require dirname( __DIR__, 2 ) . '/includes/class-clib-perms.php';

// The permission matrix is saved by an administrator (save_matrix() checks manage_options itself).
$GLOBALS['clib_test_user'] = 1;
$GLOBALS['clib_test_caps'] = array( 'manage_options' );

function clib_reset_roles() {
	$GLOBALS['clib_test_options']            = array();
	$GLOBALS['clib_test_roles']->role_objects = array(
		'administrator' => new WP_Role( 'administrator', array( 'read' => true, 'manage_options' => true ) ),
		'editor'        => new WP_Role( 'editor', array( 'read' => true, 'edit_posts' => true ) ),
		'subscriber'    => new WP_Role( 'subscriber', array( 'read' => true ) ),
	);
}

$lib_caps  = array_keys( CLIB_Perms::caps() );
$forbidden = array( 'manage_options', 'edit_users', 'promote_users', 'create_users', 'delete_users', 'list_users', 'edit_posts', 'upload_files', 'unfiltered_html', 'activate_plugins', 'install_plugins', 'edit_plugins', 'switch_themes', 'edit_theme_options', 'export', 'import' );

/* ---------------------------------------------------------- Creation. */

clib_reset_roles();
CLIB_Perms::install_defaults();
$role = get_role( CLIB_Perms::ROLE );
clib_check( null !== $role, 'role created on activation' );
clib_check( $role->has_cap( 'read' ), 'role can read (like Subscriber)' );
foreach ( $lib_caps as $cap ) {
	clib_check( $role->has_cap( $cap ), "role has $cap" );
}
foreach ( $forbidden as $cap ) {
	clib_check( ! $role->has_cap( $cap ), "role never has $cap" );
}
$expected = array_merge( array( 'read' ), $lib_caps );
sort( $expected );
$got = array_keys( $role->capabilities );
sort( $got );
clib_check( $expected === $got, 'role holds exactly read + library capabilities' );
clib_check( 1 === (int) get_option( 'clib_role_version' ), 'role version stored' );

/* --------------------------------- Matrix trims are kept, never refilled. */

$matrix = array();
foreach ( CLIB_Perms::matrix() as $r => $caps ) {
	foreach ( $caps as $cap => $on ) {
		if ( $on ) {
			$matrix[ $r ][ $cap ] = '1';
		}
	}
}
unset( $matrix[ CLIB_Perms::ROLE ]['clib_delete_items'] );
CLIB_Perms::save_matrix( $matrix );
clib_check( ! get_role( CLIB_Perms::ROLE )->has_cap( 'clib_delete_items' ), 'matrix can remove a library capability' );
clib_check( get_role( CLIB_Perms::ROLE )->has_cap( 'read' ), 'matrix save keeps read' );
CLIB_Perms::ensure_librarian_role();
CLIB_Perms::install_defaults();
clib_check( ! get_role( CLIB_Perms::ROLE )->has_cap( 'clib_delete_items' ), 're-activation does not refill a trimmed capability' );

/* Matrix cannot smuggle a non-library capability in. */
$matrix[ CLIB_Perms::ROLE ]['manage_options'] = '1';
CLIB_Perms::save_matrix( $matrix );
clib_check( ! get_role( CLIB_Perms::ROLE )->has_cap( 'manage_options' ), 'matrix ignores manage_options for librarian' );

/* Only an administrator can save the matrix: the check is inside save_matrix(). */
$GLOBALS['clib_test_caps']                    = array( 'clib_view', 'clib_manage_items', 'clib_delete_items', 'clib_manage_lists' ); // Church Librarian-like.
$grab                                         = $matrix;
$grab['subscriber']['clib_delete_items']      = '1';
clib_check( is_wp_error( CLIB_Perms::save_matrix( $grab ) ), 'non-administrator cannot save the matrix' );
clib_check( ! get_role( 'subscriber' )->has_cap( 'clib_delete_items' ), 'refused matrix save changes nothing' );
$GLOBALS['clib_test_caps'] = array( 'manage_options' );

/* ----------------------------------------- Foreign capabilities stripped. */

foreach ( $forbidden as $cap ) {
	get_role( CLIB_Perms::ROLE )->add_cap( $cap );
}
CLIB_Perms::harden_librarian_role();
foreach ( $forbidden as $cap ) {
	clib_check( ! get_role( CLIB_Perms::ROLE )->has_cap( $cap ), "hardening strips $cap" );
}
clib_check( get_role( CLIB_Perms::ROLE )->has_cap( 'clib_view' ), 'hardening keeps library capabilities' );
clib_check( get_role( 'administrator' )->has_cap( 'manage_options' ), 'hardening never touches administrator' );
clib_check( get_role( 'editor' )->has_cap( 'edit_posts' ), 'hardening never touches other roles' );

get_role( CLIB_Perms::ROLE )->add_cap( 'manage_options' );
CLIB_Perms::save_matrix( $matrix );
clib_check( ! get_role( CLIB_Perms::ROLE )->has_cap( 'manage_options' ), 'matrix save strips a hand-added manage_options' );

/* ----------------------------- A deleted role is not silently re-created. */

remove_role( CLIB_Perms::ROLE );
CLIB_Perms::ensure_librarian_role();
clib_check( null === get_role( CLIB_Perms::ROLE ), 'role deleted by an administrator stays deleted' );

/* -------------------------------------------------------------- Uninstall. */

clib_reset_roles();
CLIB_Perms::install_defaults();
$GLOBALS['clib_test_user_roles'] = array(
	11 => array( CLIB_Perms::ROLE ),
	12 => array( CLIB_Perms::ROLE, 'editor' ),
	13 => array( 'subscriber' ),
);
CLIB_Perms::remove_all();
clib_check( null === get_role( CLIB_Perms::ROLE ), 'uninstall removes role' );
clib_check( array( 'subscriber' ) === $GLOBALS['clib_test_user_roles'][11], 'librarian-only user becomes Subscriber' );
clib_check( array( 'editor' ) === $GLOBALS['clib_test_user_roles'][12], 'user with another role keeps only that role' );
clib_check( array( 'subscriber' ) === $GLOBALS['clib_test_user_roles'][13], 'other users unchanged' );
clib_check( false === get_option( 'clib_role_version' ), 'uninstall clears role version' );
clib_check( ! get_role( 'administrator' )->has_cap( 'clib_view' ), 'uninstall removes library caps from administrator' );

clib_done();
