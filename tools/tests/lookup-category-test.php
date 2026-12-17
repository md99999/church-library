<?php
/**
 * Tests for the 1.5.1 category-aware lookup: each media type's "Online lookup"
 * choice (or the Automatic guess) decides which sources the item form's Look up
 * buttons search; no media type means no lookup; types with no online source
 * only check the catalog; ISBN / barcode lengths follow the media type; stored
 * and posted lookup kinds are whitelisted.
 *
 * Run from the plugin folder:  php tools/tests/lookup-category-test.php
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
function add_action() {
}
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['clib_test_caps'], true );
}
function check_ajax_referer( $action, $field ) {
	return true;
}
function wp_list_pluck( $list, $field ) {
	$out = array();
	foreach ( $list as $k => $v ) {
		$out[ $k ] = is_object( $v ) ? $v->$field : $v[ $field ];
	}
	return $out;
}
function esc_url_raw( $url ) {
	return (string) $url;
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}
class CLIB_Test_Json extends Exception {
	public $ok;
	public $data;
}
function wp_send_json_error( $data = null, $status = null ) {
	$e       = new CLIB_Test_Json( 'error' );
	$e->ok   = false;
	$e->data = $data;
	throw $e;
}
function wp_send_json_success( $data = null ) {
	$e       = new CLIB_Test_Json( 'success' );
	$e->ok   = true;
	$e->data = $data;
	throw $e;
}

class CLIB_Settings {
	public static $values = array();
	public static function get( $key ) {
		return isset( self::$values[ $key ] ) ? self::$values[ $key ] : null;
	}
}
class CLIB_Audit {
	public static function log_error() {
	}
}
class CLIB_Match {
	public static function result_score( $q, $a, $t, $c ) {
		return 50;
	}
}
class CLIB_Attribution {
	public static function for_provider( $pid ) {
		return null;
	}
}

/** $wpdb fake that serves List of Values rows by id. */
class CLIB_Test_LOV_WPDB extends CLIB_Test_WPDB {
	public $rows = array();
	public function get_row( $q ) {
		$id = is_array( $q ) && isset( $q[1][0] ) ? (int) $q[1][0] : 0;
		return isset( $this->rows[ $id ] ) ? $this->rows[ $id ] : null;
	}
}
$GLOBALS['wpdb'] = new CLIB_Test_LOV_WPDB();

require dirname( __DIR__, 2 ) . '/includes/class-clib-lov.php';
require dirname( __DIR__, 2 ) . '/includes/class-clib-lookup.php';
require dirname( __DIR__, 2 ) . '/includes/class-clib-lookup-media.php';
require dirname( __DIR__, 2 ) . '/includes/class-clib-lookup-music.php';

function clib_mt( $id, $code, $label, $is_music = 0, $lookup_kind = '' ) {
	$row = (object) array(
		'id'          => $id,
		'list_type'   => 'media_type',
		'code'        => $code,
		'label'       => $label,
		'parent_id'   => null,
		'is_music'    => $is_music,
		'lookup_kind' => $lookup_kind,
		'sort_order'  => 0,
		'is_active'   => 1,
	);
	$GLOBALS['wpdb']->rows[ $id ] = $row;
	return $row;
}

/** Fake source: records each search, never touches the network. */
class CLIB_Test_Provider implements CLIB_Lookup_Provider {
	public static $calls = array();
	private $id;
	private $kind;
	private $title_only;
	public function __construct( $id, $kind, $title_only = false ) {
		$this->id         = $id;
		$this->kind       = $kind;
		$this->title_only = $title_only;
	}
	public function id() {
		return $this->id;
	}
	public function label() {
		return 'Src ' . $this->id;
	}
	public function kind() {
		return $this->kind;
	}
	public function supports( $type ) {
		return 'title' === $type || ! $this->title_only;
	}
	public function search( $type, $query ) {
		self::$calls[] = $this->id;
		return array( array( 'title' => $this->id . ' result' ) );
	}
	public function cover_url( $ref ) {
		return '';
	}
	public function allowed_hosts() {
		return array();
	}
}

$GLOBALS['clib_test_filters']['clib_lookup_providers'] = array(
	new CLIB_Test_Provider( 'bk', 'book' ),
	new CLIB_Test_Provider( 'vid', 'video', true ),
	new CLIB_Test_Provider( 'mus', 'music', true ), // Sheet music / scores (Hymnary, IMSLP).
	new CLIB_Test_Provider( 'rec', 'recording' ), // CDs (MusicBrainz, Discogs).
	new CLIB_Test_Provider( 'off', 'book' ), // Not switched on in Settings.
);
CLIB_Settings::$values = array(
	'lookup_enabled'   => 1,
	'lookup_providers' => array( 'bk', 'vid', 'mus', 'rec' ),
);
$GLOBALS['clib_test_caps'] = array( 'clib_manage_items' );

/* ------------------------------------------------ Kind whitelist. */

clib_check( '' === CLIB_LOV::lookup_kind_value( 'evil"><script>' ), 'unknown posted kind falls back to Automatic' );
clib_check( '' === CLIB_LOV::lookup_kind_value( array( 'book' ) ), 'array posted kind is refused' );
clib_check( 'video' === CLIB_LOV::lookup_kind_value( 'video' ), 'known kind kept' );
clib_check( 'none' === CLIB_LOV::lookup_kind_value( 'none' ), 'none kept' );

/* ------------------------------------------------ Automatic and explicit kinds. */

$book  = clib_mt( 1, 'BOOK', 'Books' );
$dvd   = clib_mt( 2, 'DVD', 'DVD' );
$vhs   = clib_mt( 3, 'VHS', 'VHS' );
$music = clib_mt( 4, 'MUSIC', 'Music', 1 );
$prop  = clib_mt( 5, 'PROP', 'Theatre Props' );
$post  = clib_mt( 6, 'POSTER', 'Posters' );
$cd    = clib_mt( 7, 'CDROM', 'CDROM' );
$ser   = clib_mt( 8, 'SERMON', 'Sermons', 0, 'music' ); // Set by hand.
$acd   = clib_mt( 11, 'CD', 'Music CDs' );
$bad   = clib_mt( 9, 'BOOK2', 'Books 2', 0, 'bogus' ); // Tampered stored value.
$GLOBALS['wpdb']->rows[10] = (object) array( 'id' => 10, 'list_type' => 'church', 'code' => '', 'label' => 'St Mark', 'is_music' => 0, 'lookup_kind' => '', 'is_active' => 1 );

clib_check( 'book' === CLIB_Lookup::media_kind( 1 ), 'Books -> book sources' );
clib_check( 'video' === CLIB_Lookup::media_kind( 2 ), 'DVD -> video sources' );
clib_check( 'video' === CLIB_Lookup::media_kind( 3 ), 'VHS -> video sources' );
clib_check( 'music' === CLIB_Lookup::media_kind( 4 ), 'Music box -> sheet music / score sources' );
clib_check( 'recording' === CLIB_Lookup::media_kind( 11 ), 'Music CDs -> recording sources' );
clib_check( 'recording' === CLIB_LOV::lookup_kind_value( 'recording' ), 'recording kind kept' );
clib_check( 'none' === CLIB_Lookup::media_kind( 5 ), 'Theatre Props -> no online lookup' );
clib_check( 'none' === CLIB_Lookup::media_kind( 6 ), 'Posters -> no online lookup' );
clib_check( 'all' === CLIB_Lookup::media_kind( 7 ), 'CDROM (unknown) -> all sources' );
clib_check( 'music' === CLIB_Lookup::media_kind( 8 ), 'explicit choice wins over the name' );
clib_check( 'book' === CLIB_Lookup::media_kind( 9 ), 'tampered stored kind ignored, name decides' );
clib_check( '' === CLIB_Lookup::media_kind( 10 ), 'a row from another list is not a media type' );
clib_check( '' === CLIB_Lookup::media_kind( 999 ), 'missing row' );

/* ------------------------------------------------ Sources per kind. */

clib_check( array( 'bk' ) === array_keys( CLIB_Lookup::providers_for_kind( 'book' ) ), 'book kind: only enabled book sources' );
clib_check( array( 'vid' ) === array_keys( CLIB_Lookup::providers_for_kind( 'video' ) ), 'video kind: only video sources' );
clib_check( array() === CLIB_Lookup::providers_for_kind( 'none' ), 'none kind: no sources' );
clib_check( array( 'bk', 'vid', 'mus', 'rec' ) === array_keys( CLIB_Lookup::providers_for_kind( 'all' ) ), 'all kind: every enabled source' );

$form = CLIB_Lookup::sources_for_form();
clib_check( array( 'Src bk' ) === $form['book']['title'] && array( 'Src bk' ) === $form['book']['isbn'], 'form: book sources by title and ISBN' );
clib_check( array( 'Src vid' ) === $form['video']['title'] && array() === $form['video']['isbn'], 'form: video has no barcode source' );
clib_check( array() === $form['none']['title'], 'form: none lists nothing' );
clib_check( array( 'Src mus' ) === $form['music']['title'] && array() === $form['music']['isbn'], 'form: Music lists only score sources, no barcode' );
clib_check( array( 'Src rec' ) === $form['recording']['isbn'], 'form: CDs search recordings by barcode' );

/* ------------------------------------------------ The AJAX handler. */

function clib_ajax( array $post ) {
	$_POST                     = $post + array( 'nonce' => 'x' );
	CLIB_Test_Provider::$calls = array();
	$GLOBALS['clib_test_transients'] = array();
	try {
		CLIB_Lookup::ajax();
	} catch ( CLIB_Test_Json $e ) {
		return $e;
	}
	return null;
}

$r = clib_ajax( array( 'type' => 'title', 'q' => 'Hello' ) );
clib_check( $r && ! $r->ok && false !== strpos( $r->data['message'], 'Media Type first' ), 'no media type: refused with a plain reason' );
clib_check( array() === CLIB_Test_Provider::$calls, 'no media type: no outbound search' );

$r = clib_ajax( array( 'type' => 'title', 'q' => 'Hello', 'media_type_id' => '10' ) );
clib_check( $r && ! $r->ok, 'id of a non-media-type row refused' );

$r = clib_ajax( array( 'type' => 'title', 'q' => 'Hello', 'media_type_id' => '1' ) );
clib_check( $r && $r->ok && array( 'bk' ) === CLIB_Test_Provider::$calls, 'Books title lookup searches only book sources' );

$r = clib_ajax( array( 'type' => 'title', 'q' => 'Hello', 'media_type_id' => '2' ) );
clib_check( $r && $r->ok && array( 'vid' ) === CLIB_Test_Provider::$calls, 'DVD title lookup searches only video sources' );

$r = clib_ajax( array( 'type' => 'title', 'q' => 'Hello', 'media_type_id' => '5' ) );
clib_check( $r && $r->ok && array() === CLIB_Test_Provider::$calls && array() === $r->data['remote'], 'Props: catalog only, nothing sent out' );

$r = clib_ajax( array( 'type' => 'title', 'q' => 'Hello', 'media_type_id' => '7' ) );
clib_check( $r && $r->ok && array( 'bk', 'vid', 'mus', 'rec' ) === CLIB_Test_Provider::$calls, 'unknown type searches every enabled source' );

$r = clib_ajax( array( 'type' => 'isbn', 'q' => '978-0-306-40615-7', 'media_type_id' => '1' ) );
clib_check( $r && $r->ok && array( 'bk' ) === CLIB_Test_Provider::$calls, 'Books ISBN-13 accepted' );

$r = clib_ajax( array( 'type' => 'isbn', 'q' => '0-306-40615-X', 'media_type_id' => '1' ) );
clib_check( $r && $r->ok, 'Books ISBN-10 with X accepted' );

$r = clib_ajax( array( 'type' => 'isbn', 'q' => '03X6406152', 'media_type_id' => '1' ) );
clib_check( $r && ! $r->ok, 'X in the middle of an ISBN-10 refused' );

$r = clib_ajax( array( 'type' => 'isbn', 'q' => '012345678905', 'media_type_id' => '1' ) );
clib_check( $r && ! $r->ok && false !== strpos( $r->data['message'], 'ISBN' ), 'Books: 12-digit barcode refused with ISBN hint' );

$r = clib_ajax( array( 'type' => 'title', 'q' => 'Amazing Grace', 'media_type_id' => '4' ) );
clib_check( $r && $r->ok && array( 'mus' ) === CLIB_Test_Provider::$calls, 'Music title: score sources only, no CD sources' );

$r = clib_ajax( array( 'type' => 'isbn', 'q' => '012345678905', 'media_type_id' => '4' ) );
clib_check( $r && $r->ok && array() === CLIB_Test_Provider::$calls, 'Music barcode: catalog only, CD sources not asked' );

$r = clib_ajax( array( 'type' => 'isbn', 'q' => '012345678905', 'media_type_id' => '11' ) );
clib_check( $r && $r->ok && array( 'rec' ) === CLIB_Test_Provider::$calls, 'Music CDs: UPC goes to recording sources only' );

$r = clib_ajax( array( 'type' => 'isbn', 'q' => '030640615X', 'media_type_id' => '4' ) );
clib_check( $r && ! $r->ok && false !== strpos( $r->data['message'], 'barcode' ), 'Music: ISBN-10 refused with barcode hint' );

clib_done();
