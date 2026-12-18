<?php
/**
 * Tests for the 1.5.3 bulk Media Type change (CLIB_Bulk): validation of the
 * posted media type, the per-edit cap, the expected new Item IDs shown on the
 * confirmation screen, and apply(): only items that change type are moved and
 * given new IDs, music fields are cleared for non-music types, and a failed
 * new ID rolls everything back.
 *
 * Run from the plugin folder:  php tools/tests/bulk-media-test.php
 * Exit code 0 means every check passed.
 *
 * @package ChurchLibrary
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* ------------------------------------------------ Stand-ins used only here. */

function is_wp_error( $v ) {
	return $v instanceof WP_Error;
}
class WP_Error {
	private $msg;
	public function __construct( $code = '', $msg = '' ) {
		$this->msg = $msg;
	}
	public function get_error_message() {
		return $this->msg;
	}
}
function _n( $one, $many, $n ) {
	return 1 === (int) $n ? $one : $many;
}
function number_format_i18n( $n ) {
	return (string) $n;
}
function current_time( $type ) {
	return '2026-12-17 12:00:00';
}
function wp_generate_password() {
	return 'abcdefghijABCDEFGHIJ';
}
function delete_transient( $key ) {
	unset( $GLOBALS['clib_test_transients'][ $key ] );
}
function wp_list_pluck( $list, $field ) {
	$out = array();
	foreach ( $list as $k => $v ) {
		$out[ $k ] = is_object( $v ) ? $v->$field : $v[ $field ];
	}
	return $out;
}
class CLIB_Audit {
	public static $events = array();
	public static function log( $action, $type, $id, $detail = '' ) {
		self::$events[] = array( $action, $detail );
	}
}

/** List of Values rows by id. */
$GLOBALS['clib_lov'] = array(
	1 => (object) array( 'id' => 1, 'list_type' => 'media_type', 'code' => 'BOOK', 'label' => 'Books', 'is_music' => 0, 'is_active' => 1 ),
	2 => (object) array( 'id' => 2, 'list_type' => 'media_type', 'code' => 'DVD', 'label' => 'DVD', 'is_music' => 0, 'is_active' => 1 ),
	3 => (object) array( 'id' => 3, 'list_type' => 'media_type', 'code' => 'MUSIC', 'label' => 'Music', 'is_music' => 1, 'is_active' => 1 ),
	4 => (object) array( 'id' => 4, 'list_type' => 'media_type', 'code' => 'OLD', 'label' => 'Retired', 'is_music' => 0, 'is_active' => 0 ),
	9 => (object) array( 'id' => 9, 'list_type' => 'church', 'code' => '', 'label' => 'St Mark', 'is_music' => 0, 'is_active' => 1 ),
);
class CLIB_LOV {
	public static function get( $id ) {
		return isset( $GLOBALS['clib_lov'][ (int) $id ] ) ? $GLOBALS['clib_lov'][ (int) $id ] : null;
	}
	public static function in_list( $id, $type, $active_only = false ) {
		$r = self::get( $id );
		return $r && $r->list_type === $type && ( ! $active_only || 1 === (int) $r->is_active );
	}
	public static function label( $id ) {
		$r = self::get( $id );
		return $r ? $r->label : '';
	}
	public static function is_music_type( $id ) {
		$r = self::get( $id );
		return $r && 'media_type' === $r->list_type && 1 === (int) $r->is_music;
	}
}

/** Items table + sequences, answering the few query shapes CLIB_Bulk uses. */
class CLIB_Test_Bulk_WPDB extends CLIB_Test_WPDB {
	public $items   = array();
	public $seq     = array();
	public $log     = array();
	public $fail_on = ''; // Substring of a query that should fail.
	public function query( $q ) {
		$sql  = is_array( $q ) ? $q[0] : $q;
		$args = is_array( $q ) ? $q[1] : array();
		$this->log[] = $sql;
		if ( '' !== $this->fail_on && false !== strpos( $sql, $this->fail_on ) ) {
			return false;
		}
		if ( 0 === strpos( $sql, 'UPDATE wp_clib_items SET media_type_id' ) ) {
			$mid   = (int) array_shift( $args );
			array_shift( $args );
			array_shift( $args );
			foreach ( $args as $id ) {
				$this->items[ $id ]['media_type_id'] = $mid;
				if ( false !== strpos( $sql, 'subcategory_id = NULL' ) ) {
					$this->items[ $id ]['subcategory_id'] = null;
					$this->items[ $id ]['difficulty']     = '';
				}
			}
			return count( $args );
		}
		if ( 0 === strpos( $sql, 'UPDATE wp_clib_items SET item_code' ) ) {
			list( $code, , , $id, $old ) = $args;
			if ( $this->items[ $id ]['item_code'] !== $old ) {
				return 0;
			}
			$this->items[ $id ]['item_code'] = $code;
			return 1;
		}
		if ( 0 === strpos( $sql, 'UPDATE wp_clib_sequences' ) ) {
			$this->seq[ $args[0] ] = ( isset( $this->seq[ $args[0] ] ) ? $this->seq[ $args[0] ] : 0 ) + 1;
			$this->last_id         = $this->seq[ $args[0] ];
			return 1;
		}
		return 1;
	}
	public $last_id = 0;
	public function get_var( $q ) {
		$sql  = is_array( $q ) ? $q[0] : $q;
		$args = is_array( $q ) ? $q[1] : array();
		if ( 'SELECT LAST_INSERT_ID()' === $sql ) {
			return $this->last_id;
		}
		if ( false !== strpos( $sql, 'SELECT next_val' ) ) {
			return isset( $this->seq[ $args[0] ] ) ? $this->seq[ $args[0] ] : null;
		}
		if ( false !== strpos( $sql, 'WHERE item_code = %s' ) ) {
			foreach ( $this->items as $id => $it ) {
				if ( $it['item_code'] === $args[0] ) {
					return $id;
				}
			}
			return null;
		}
		return null;
	}
	public function get_col( $q ) {
		return array_values( array_intersect( array_keys( $this->items ), array_map( 'intval', $q[1] ) ) );
	}
	public function get_results( $q ) {
		$sql  = $q[0];
		$args = $q[1];
		if ( false !== strpos( $sql, 'media_type_id <> %d' ) ) {
			$mid = (int) array_shift( $args );
			$out = array();
			foreach ( $args as $id ) {
				if ( isset( $this->items[ $id ] ) && (int) $this->items[ $id ]['media_type_id'] !== $mid ) {
					$out[ $id ] = (object) ( array( 'id' => $id ) + $this->items[ $id ] );
				}
			}
			ksort( $out );
			return array_values( $out );
		}
		return array();
	}
	public function get_row( $q ) {
		$id = (int) $q[1][0];
		return isset( $this->items[ $id ] ) ? (object) ( array( 'id' => $id ) + $this->items[ $id ] ) : null;
	}
}

// CLIB_Items is the real class (loaded by bootstrap.php), so the real Item ID code runs.

function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['clib_test_caps'], true );
}

require dirname( __DIR__, 2 ) . '/includes/class-clib-perms.php';
require dirname( __DIR__, 2 ) . '/includes/class-clib-bulk.php';

// A signed-in user who may bulk edit (CLIB_Bulk checks it itself; see capability-checks-test.php).
$GLOBALS['clib_test_user'] = 5;
$GLOBALS['clib_test_caps'] = array( 'clib_view', 'clib_bulk_edit' );

function clib_reset_items() {
	$db        = new CLIB_Test_Bulk_WPDB();
	$db->items = array(
		10 => array( 'item_code' => 'BOOK-000001', 'title' => 'Alpha', 'media_type_id' => 1, 'subcategory_id' => null, 'difficulty' => '' ),
		11 => array( 'item_code' => 'BOOK-000002', 'title' => 'Beta', 'media_type_id' => 1, 'subcategory_id' => null, 'difficulty' => '' ),
		12 => array( 'item_code' => 'DVD-000007', 'title' => 'Gamma', 'media_type_id' => 2, 'subcategory_id' => null, 'difficulty' => '' ),
		13 => array( 'item_code' => 'MUSIC-000003', 'title' => 'Hymn', 'media_type_id' => 3, 'subcategory_id' => 5, 'difficulty' => 'med' ),
	);
	$db->seq        = array( 'DVD' => 7 );
	$GLOBALS['wpdb'] = $db;
	return $db;
}
clib_reset_items();

/* ------------------------------------------------ Validation. */

$base = array( 'bulk_scope' => 'selected', 'ids' => array( '10', '11', '12' ) );

$r = CLIB_Bulk::validate( $base + array( 'bulk_media' => '2' ) );
clib_check( is_array( $r ) && 'set' === $r['media']['mode'] && 2 === $r['media']['id'], 'media type accepted alone as a change' );

$r = CLIB_Bulk::validate( $base + array( 'bulk_media' => '9' ) );
clib_check( is_wp_error( $r ), 'a church id is not a media type' );

$r = CLIB_Bulk::validate( $base + array( 'bulk_media' => '4' ) );
clib_check( is_wp_error( $r ), 'inactive media type refused' );

$r = CLIB_Bulk::validate( $base + array( 'bulk_media' => '2 OR 1=1' ) );
clib_check( is_wp_error( $r ), 'non-numeric media value refused' );

$r = CLIB_Bulk::validate( $base + array( 'bulk_media' => array( '2' ) ) );
clib_check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'Media Type' ), 'array value means no change; nothing chosen is refused' );

$r = CLIB_Bulk::validate( $base );
clib_check( is_wp_error( $r ), 'no change chosen refused' );

/* ------------------------------------------------ Confirmation preview. */

$req     = CLIB_Bulk::validate( $base + array( 'bulk_media' => '2' ) );
$preview = CLIB_Bulk::id_preview( $req );
clib_check( array( array( 'BOOK-000001', 'DVD-000008', 'Alpha' ), array( 'BOOK-000002', 'DVD-000009', 'Beta' ) ) === $preview, 'preview: only items changing type, numbers continue the DVD sequence' );
list( $moving, $music ) = CLIB_Bulk::media_counts( $req );
clib_check( 2 === $moving && 0 === $music, 'counts: 2 moving, none music' );
$desc = implode( ' | ', CLIB_Bulk::describe( $req ) );
clib_check( false !== strpos( $desc, 'Media Type → DVD (2 items change type and get new Item IDs)' ), 'describe names the type and count' );

/* ------------------------------------------------ Permission enforced inside CLIB_Bulk. */

$db                        = clib_reset_items();
$GLOBALS['clib_test_caps'] = array( 'clib_view', 'clib_manage_items' ); // Everything but bulk edit.
$r                         = CLIB_Bulk::prepare( array( 'bulk_scope' => 'selected', 'ids' => array( '10' ), 'bulk_media' => '2' ) );
clib_check( is_wp_error( $r ), 'prepare refused without clib_bulk_edit' );
$GLOBALS['clib_test_caps'] = array( 'clib_view', 'clib_bulk_edit' );
$token                     = CLIB_Bulk::prepare( array( 'bulk_scope' => 'selected', 'ids' => array( '10' ), 'bulk_media' => '2' ) );
$GLOBALS['clib_test_caps'] = array( 'clib_view' ); // Capability removed between the two steps.
$r                         = CLIB_Bulk::apply( $token );
clib_check( is_wp_error( $r ) && 'BOOK-000001' === $db->items[10]['item_code'] && ! in_array( 'START TRANSACTION', $db->log, true ), 'apply refused without clib_bulk_edit, nothing changed' );
$GLOBALS['clib_test_caps'] = array( 'clib_view', 'clib_bulk_edit' );

/* ------------------------------------------------ Apply. */

$db    = clib_reset_items();
$token = CLIB_Bulk::prepare( array( 'bulk_scope' => 'selected', 'ids' => array( '10', '11', '12', '13' ), 'bulk_media' => '2' ) );
$n     = CLIB_Bulk::apply( $token );
clib_check( 4 === $n, 'apply reports every selected item' );
clib_check( 'DVD-000008' === $db->items[10]['item_code'] && 'DVD-000009' === $db->items[11]['item_code'] && 'DVD-000010' === $db->items[13]['item_code'], 'moved items get new DVD Item IDs in id order' );
clib_check( 'DVD-000007' === $db->items[12]['item_code'], 'an item already of that type keeps its ID' );
clib_check( null === $db->items[13]['subcategory_id'] && '' === $db->items[13]['difficulty'], 'music fields cleared when moved to a non-music type' );
clib_check( 3 === count( CLIB_Bulk::$recoded ) && array( 'MUSIC-000003', 'DVD-000010' ) === CLIB_Bulk::$recoded[2], 'old -> new list kept for the notice' );
clib_check( in_array( 'COMMIT', $db->log, true ) && ! in_array( 'ROLLBACK', $db->log, true ), 'committed once' );
clib_check( null === CLIB_Bulk::load( $token ), 'token is single use' );

$db    = clib_reset_items();
$token = CLIB_Bulk::prepare( array( 'bulk_scope' => 'selected', 'ids' => array( '10', '13' ), 'bulk_media' => '3' ) );
CLIB_Bulk::apply( $token );
clib_check( 'MUSIC-000001' === $db->items[10]['item_code'] && 'MUSIC-000003' === $db->items[13]['item_code'], 'moving into Music starts the MUSIC sequence; the music item keeps its ID' );
clib_check( false === strpos( implode( "\n", $db->log ), 'subcategory_id = NULL' ), 'music fields kept when the new type is music' );

$db          = clib_reset_items();
$db->fail_on = 'UPDATE wp_clib_items SET media_type_id';
$token       = CLIB_Bulk::prepare( array( 'bulk_scope' => 'selected', 'ids' => array( '10', '11' ), 'bulk_media' => '2' ) );
$r           = CLIB_Bulk::apply( $token );
clib_check( is_wp_error( $r ) && in_array( 'ROLLBACK', $db->log, true ) && ! in_array( 'COMMIT', $db->log, true ), 'failed type update rolls back' );

$db    = clib_reset_items();
$token = CLIB_Bulk::prepare( array( 'bulk_scope' => 'selected', 'ids' => array( '10' ), 'bulk_media' => '2' ) );
$GLOBALS['clib_lov'][2]->is_active = 0; // Media type retired between confirm and apply.
$r = CLIB_Bulk::apply( $token );
$GLOBALS['clib_lov'][2]->is_active = 1;
clib_check( is_wp_error( $r ) && 'BOOK-000001' === $db->items[10]['item_code'], 'media type retired before apply: refused, nothing changed' );

clib_done();
