<?php
/**
 * Admin-managed lists of values (media types, music sub-categories,
 * churches, buildings, classifications, liturgical uses).
 *
 * @package ChurchLibrary
 */

// The library keeps its data in its own tables (CLIB_DB::table()), so it uses
// $wpdb directly; there is no WordPress API for custom tables. Every query is
// prepared or built from fixed SQL. Object caching is left off on purpose:
// loans, stock and Item IDs must always be read fresh.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLIB_LOV {

	/** Per-request cache of lists; cleared on every write. */
	private static $cache = array();

	public static function types() {
		return array(
			'media_type'        => __( 'Media Types', 'church-library' ),
			'music_subcategory' => __( 'Music Sub-categories', 'church-library' ),
			'church'            => __( 'Churches', 'church-library' ),
			'building'          => __( 'Buildings', 'church-library' ),
			'room'              => __( 'Rooms', 'church-library' ),
			'classification'    => __( 'Classifications', 'church-library' ),
			'liturgical_use'    => __( 'Liturgical Uses', 'church-library' ),
			'condition'         => __( 'Conditions', 'church-library' ),
			'difficulty'        => __( 'Music Difficulty Levels', 'church-library' ),
		);
	}

	/** Lists whose entries are stored on items by a fixed code rather than by id. */
	public static function coded_types() {
		return array( 'condition', 'difficulty' );
	}

	public static function valid_type( $type ) {
		return array_key_exists( $type, self::types() );
	}

	public static function count( $type ) {
		global $wpdb;
		$t = CLIB_DB::table( 'lov' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE list_type = %s", $type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/** All entries of a list, keyed by id. */
	public static function all( $type, $active_only = false ) {
		global $wpdb;
		$key = $type . ( $active_only ? '1' : '0' );
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$t   = CLIB_DB::table( 'lov' );
		$sql = "SELECT * FROM $t WHERE list_type = %s" . ( $active_only ? ' AND is_active = 1' : '' ) . ' ORDER BY sort_order, label';
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( $sql, $type ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$out[ (int) $row->id ] = $row;
		}
		self::$cache[ $key ] = $out;
		return $out;
	}

	public static function get( $id ) {
		global $wpdb;
		$t = CLIB_DB::table( 'lov' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/** Does $id exist in list $type (optionally active only)? */
	public static function in_list( $id, $type, $active_only = false ) {
		$row = $id ? self::get( $id ) : null;
		return $row && $row->list_type === $type && ( ! $active_only || (int) $row->is_active === 1 );
	}

	public static function label( $id ) {
		if ( ! $id ) {
			return '';
		}
		static $labels = array();
		if ( ! isset( $labels[ $id ] ) ) {
			$row           = self::get( $id );
			$labels[ $id ] = $row ? $row->label : '';
		}
		return $labels[ $id ];
	}

	/** Room entry by name, preferring one that belongs to $building_id. */
	public static function find_room( $label, $building_id ) {
		global $wpdb;
		$t = CLIB_DB::table( 'lov' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE list_type = 'room' AND label = %s ORDER BY (parent_id = %d) DESC, parent_id IS NULL DESC LIMIT 1", $label, (int) $building_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	public static function find_by_label( $type, $label ) {
		global $wpdb;
		$t = CLIB_DB::table( 'lov' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE list_type = %s AND label = %s LIMIT 1", $type, $label ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Choices for a media type's "Online lookup" column. '' = Automatic (decided
	 * from the Music box and the type's name), 'none' = no online lookup.
	 */
	public static function lookup_kinds() {
		return array(
			''          => __( 'Automatic', 'church-library' ),
			'book'      => __( 'Book sources', 'church-library' ),
			'video'     => __( 'Movie / video sources', 'church-library' ),
			'music'     => __( 'Sheet music / score sources', 'church-library' ),
			'recording' => __( 'CD / recording sources', 'church-library' ),
			'all'       => __( 'All sources', 'church-library' ),
			'none'      => __( 'No online lookup', 'church-library' ),
		);
	}

	/** Whitelist a stored or posted lookup kind ('' when unknown). */
	public static function lookup_kind_value( $value ) {
		$value = is_string( $value ) ? $value : '';
		return array_key_exists( $value, self::lookup_kinds() ) ? $value : '';
	}

	public static function is_music_type( $media_type_id ) {
		$row = $media_type_id ? self::get( $media_type_id ) : null;
		return $row && 'media_type' === $row->list_type && (int) $row->is_music === 1;
	}

	/**
	 * Validate + normalise a list entry.
	 *
	 * @return array|WP_Error
	 */
	public static function validate( array $raw, $id = 0 ) {
		$type = isset( $raw['list_type'] ) ? $raw['list_type'] : '';
		if ( ! self::valid_type( $type ) ) {
			return new WP_Error( 'clib_lov', __( 'Invalid list.', 'church-library' ) );
		}
		$data = array(
			'list_type'   => $type,
			'label'       => CLIB_Util::text( isset( $raw['label'] ) ? $raw['label'] : '', 100 ),
			'code'        => '',
			'parent_id'   => null,
			'is_music'    => 0,
			'lookup_kind' => '',
			'sort_order'  => CLIB_Util::int( isset( $raw['sort_order'] ) ? $raw['sort_order'] : 0, 0, 100000 ),
			'is_active'   => isset( $raw['is_active'] ) ? ( empty( $raw['is_active'] ) ? 0 : 1 ) : 1,
		);
		if ( '' === $data['label'] ) {
			return new WP_Error( 'clib_lov', __( 'A label is required.', 'church-library' ) );
		}
		if ( 'media_type' === $type ) {
			$data['code']     = CLIB_Util::code( isset( $raw['code'] ) ? $raw['code'] : '', 10 );
			$data['is_music'] = empty( $raw['is_music'] ) ? 0 : 1;
			// Online lookup sources for this media type: a fixed whitelist, anything else means Automatic.
			$data['lookup_kind'] = self::lookup_kind_value( isset( $raw['lookup_kind'] ) ? $raw['lookup_kind'] : '' );
			if ( strlen( $data['code'] ) < 2 ) {
				return new WP_Error( 'clib_lov', __( 'Media types need an ID prefix code of 2-10 letters or digits.', 'church-library' ) );
			}
			foreach ( self::all( 'media_type' ) as $other ) {
				if ( (int) $other->id !== (int) $id && $other->code === $data['code'] ) {
					return new WP_Error( 'clib_lov', __( 'That ID prefix code is already used by another media type.', 'church-library' ) );
				}
			}
		}
		if ( 'room' === $type && ! empty( $raw['parent_id'] ) ) {
			$parent = CLIB_Util::id_or_null( $raw['parent_id'] );
			if ( $parent && ! self::in_list( $parent, 'building' ) ) {
				return new WP_Error( 'clib_lov', __( 'Invalid building for room.', 'church-library' ) );
			}
			$data['parent_id'] = $parent;
		}
		if ( 'building' === $type && ! empty( $raw['parent_id'] ) ) {
			$parent = CLIB_Util::id_or_null( $raw['parent_id'] );
			if ( $parent && ! self::in_list( $parent, 'church' ) ) {
				return new WP_Error( 'clib_lov', __( 'Invalid church for building.', 'church-library' ) );
			}
			$data['parent_id'] = $parent;
		}
		if ( in_array( $type, self::coded_types(), true ) ) {
			$current = $id ? self::get( $id ) : null;
			if ( $current && '' !== $current->code ) {
				$data['code'] = $current->code; // Stored on items: never changes once created.
			} else {
				$base = substr( sanitize_key( str_replace( array( ' ', '-' ), '_', strtolower( $data['label'] ) ) ), 0, 20 );
				$base = '' === $base ? 'value' : $base;
				$code = $base;
				$n    = 2;
				$used = wp_list_pluck( self::all( $type ), 'code' );
				while ( in_array( $code, $used, true ) ) {
					$code = substr( $base, 0, 17 ) . '_' . $n++;
				}
				$data['code'] = $code;
			}
		}
		foreach ( self::all( $type ) as $other ) {
			if ( (int) $other->id !== (int) $id && 0 === strcasecmp( $other->label, $data['label'] ) && (int) $other->parent_id === (int) $data['parent_id'] ) {
				return new WP_Error( 'clib_lov', __( 'An entry with that label already exists.', 'church-library' ) );
			}
		}
		return $data;
	}

	public static function insert( array $data ) {
		global $wpdb;
		self::$cache = array();
		$data = wp_parse_args(
			$data,
			array(
				'code'       => '',
				'parent_id'  => null,
				'is_music'    => 0,
				'lookup_kind' => '',
				'sort_order'  => 0,
				'is_active'   => 1,
			)
		);
		$wpdb->insert(
			CLIB_DB::table( 'lov' ),
			array(
				'list_type'  => $data['list_type'],
				'code'       => $data['code'],
				'label'      => $data['label'],
				'parent_id'  => $data['parent_id'],
				'is_music'    => (int) $data['is_music'],
				'lookup_kind' => self::lookup_kind_value( $data['lookup_kind'] ),
				'sort_order'  => (int) $data['sort_order'],
				'is_active'   => (int) $data['is_active'],
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%d' )
		);
		return (int) $wpdb->insert_id;
	}

	public static function update( $id, array $data ) {
		$allowed = CLIB_Perms::require_caps( 'clib_manage_lists' ); // Enforced here, not only by the caller or the page that shows the button.
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		global $wpdb;
		self::$cache = array();
		$before      = self::get( $id );
		if ( $before && 'room' === $before->list_type && $before->label !== $data['label'] ) {
			$items = CLIB_DB::table( 'items' );
			if ( $before->parent_id ) {
				$wpdb->query( $wpdb->prepare( "UPDATE $items SET room = %s WHERE room = %s AND building_id = %d", CLIB_Util::cap( $data['label'], 100 ), $before->label, (int) $before->parent_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			} else {
				$wpdb->query( $wpdb->prepare( "UPDATE $items SET room = %s WHERE room = %s", CLIB_Util::cap( $data['label'], 100 ), $before->label ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			}
		}
		unset( $data['list_type'] ); // A row never changes list.
		return false !== $wpdb->update(
			CLIB_DB::table( 'lov' ),
			array(
				'code'       => $data['code'],
				'label'      => $data['label'],
				'parent_id'  => $data['parent_id'],
				'is_music'    => (int) $data['is_music'],
				// Keep the stored choice when a caller does not send one.
				'lookup_kind' => self::lookup_kind_value( isset( $data['lookup_kind'] ) ? $data['lookup_kind'] : ( $before && isset( $before->lookup_kind ) ? $before->lookup_kind : '' ) ),
				'sort_order'  => (int) $data['sort_order'],
				'is_active'   => (int) $data['is_active'],
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%d', '%d', '%s', '%d', '%d' ),
			array( '%d' )
		);
	}

	/** Number of items/rows referencing a list entry. */
	public static function usage( $id, $type ) {
		global $wpdb;
		$items = CLIB_DB::table( 'items' );
		$lov   = CLIB_DB::table( 'lov' );
		$map   = array(
			'media_type'        => 'media_type_id',
			'music_subcategory' => 'subcategory_id',
			'church'            => 'church_id',
			'building'          => 'building_id',
			'classification'    => 'classification_id',
		);
		$count = 0;
		if ( isset( $map[ $type ] ) ) {
			$col    = $map[ $type ]; // Whitelisted column name.
			$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $items WHERE $col = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
		if ( in_array( $type, self::coded_types(), true ) ) {
			$row = self::get( $id );
			if ( $row && '' !== $row->code ) {
				$col    = 'condition' === $type ? 'item_condition' : 'difficulty'; // Fixed map.
				$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $items WHERE $col = %s", $row->code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				if ( 'condition' === $type ) {
					$loans  = CLIB_DB::table( 'loans' );
					$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $loans WHERE return_condition = %s", $row->code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				}
			}
		}
		if ( 'room' === $type ) {
			$row = self::get( $id );
			if ( $row ) {
				$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $items WHERE room = %s", $row->label ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			}
		}
		if ( 'building' === $type ) {
			$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $lov WHERE list_type = 'room' AND parent_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
		if ( 'church' === $type ) {
			$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $lov WHERE list_type = 'building' AND parent_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
		return $count;
	}

	public static function delete( $id ) {
		$allowed = CLIB_Perms::require_caps( 'clib_manage_lists' ); // Enforced here, not only by the caller or the page that shows the button.
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		global $wpdb;
		self::$cache = array();
		return (bool) $wpdb->delete( CLIB_DB::table( 'lov' ), array( 'id' => (int) $id ), array( '%d' ) );
	}
}
