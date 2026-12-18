<?php
/**
 * Tests for the 1.5.4 installation health check on development files
 * (CLIB_Health::check_dev_files()): a .github folder with GitHub Actions
 * workflows, tools/ or git config files in the plugin folder are reported,
 * with the workflow names listed; the general "not part of this version"
 * scan does not report them twice; links are reported but never followed;
 * odd workflow names are not listed.
 *
 * Run from the plugin folder:  php tools/tests/health-dev-files-test.php
 * Exit code 0 means every check passed.
 *
 * @package ChurchLibrary
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* A throwaway plugin folder, removed at the end. */
$clib_tmp = rtrim( sys_get_temp_dir(), '/\\' ) . '/clib-health-' . bin2hex( random_bytes( 6 ) );
if ( ! mkdir( $clib_tmp, 0700 ) ) {
	fwrite( STDERR, "Could not create a temporary folder.\n" );
	exit( 1 );
}
define( 'CLIB_DIR', $clib_tmp . '/' );
define( 'CLIB_VERSION', 'test' );
if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $s ) {
		return rtrim( $s, '/\\' );
	}
}

require dirname( __DIR__, 2 ) . '/includes/class-clib-health.php';

function clib_rm_tree( $dir ) {
	if ( is_link( $dir ) || is_file( $dir ) ) {
		unlink( $dir );
		return;
	}
	if ( ! is_dir( $dir ) ) {
		return;
	}
	foreach ( scandir( $dir ) as $e ) {
		if ( '.' !== $e && '..' !== $e ) {
			clib_rm_tree( $dir . '/' . $e );
		}
	}
	rmdir( $dir );
}
register_shutdown_function( 'clib_rm_tree', $clib_tmp );

function clib_dev_row() {
	$m = new ReflectionMethod( 'CLIB_Health', 'check_dev_files' );
	$m->setAccessible( true );
	return $m->invoke( null );
}

function clib_unexpected() {
	$GLOBALS['clib_test_transients'] = array();
	$scan                            = CLIB_Health::scan( true );
	return $scan['unexpected'];
}

/* ------------------------------------------------------------ Clean folder. */
$row = clib_dev_row();
clib_check( array() === CLIB_Health::dev_files(), 'clean folder: no dev files' );
clib_check( array() === CLIB_Health::workflow_files(), 'clean folder: no workflows' );
clib_check( 'ok' === $row['status'], 'clean folder: check is ok' );

/* ------------------------------------------------------ GitHub workflows. */
mkdir( $clib_tmp . '/.github/workflows', 0700, true );
file_put_contents( $clib_tmp . '/.github/workflows/ci.yml', "name: CI\n" );
file_put_contents( $clib_tmp . '/.github/workflows/release.yaml', "name: Release\n" );
file_put_contents( $clib_tmp . '/.github/workflows/notes.txt', "x\n" );
file_put_contents( $clib_tmp . '/.github/workflows/.hidden.yml', "x\n" );
file_put_contents( $clib_tmp . '/.github/workflows/bad name<script>.yml', "x\n" );

$row = clib_dev_row();
clib_check( array( '.github/' ) === CLIB_Health::dev_files(), '.github is found' );
clib_check( array( 'ci.yml', 'release.yaml' ) === CLIB_Health::workflow_files(), 'only plain .yml/.yaml workflow names are listed' );
clib_check( 'warning' === $row['status'], '.github: check warns' );
clib_check( in_array( '.github/workflows/ci.yml', $row['items'], true ), 'warning lists ci.yml' );
clib_check( false !== strpos( $row['detail'], 'GitHub Actions' ), 'warning explains the workflows' );
clib_check( ! in_array( '.github/', clib_unexpected(), true ), 'general scan does not report .github twice' );

/* ------------------------------------------------------------ Other dev files. */
mkdir( $clib_tmp . '/tools' );
file_put_contents( $clib_tmp . '/.gitattributes', "* text=auto\n" );
file_put_contents( $clib_tmp . '/stray.php', "<?php\n" );
$dev = CLIB_Health::dev_files();
clib_check( array( '.github/', 'tools/', '.gitattributes' ) === $dev, 'tools/ and .gitattributes are found, in DEV_PATHS order' );
$unexpected = clib_unexpected();
clib_check( in_array( 'stray.php', $unexpected, true ), 'other stray files are still reported by the general scan' );
clib_check( ! in_array( 'tools/', $unexpected, true ) && ! in_array( '.gitattributes', $unexpected, true ), 'dev files are not reported twice' );

/* ------------------------------------------------------------ Links. */
if ( function_exists( 'symlink' ) ) {
	clib_rm_tree( $clib_tmp . '/.github' );
	$outside = $clib_tmp . '-outside';
	mkdir( $outside . '/workflows', 0700, true );
	file_put_contents( $outside . '/workflows/x.yml', "x\n" );
	register_shutdown_function( 'clib_rm_tree', $outside );
	if ( @symlink( $outside, $clib_tmp . '/.github' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		clib_check( in_array( '.github/', CLIB_Health::dev_files(), true ), 'a linked .github is reported' );
		clib_check( array() === CLIB_Health::workflow_files(), 'a linked .github is never followed' );
	}
}

clib_done();
