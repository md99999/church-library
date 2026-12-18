<?php
/**
 * Bulk edit of location fields (Church, Building, Room) and Media Type for many items.
 *
 * A Media Type change gives every moved item a new Item ID from the new
 * type's prefix and sequence (CLIB_Items::recode()), and clears the music
 * fields when the new type is not music.
 *
 * Two steps: prepare() validates the selection and requested changes and
 * stores them server-side under a random token for the current user;
 * apply() re-validates everything from that stored request and updates the
 * items with prepared statements, then writes one audit entry.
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

class CLIB_Bulk {

	const MAX_ITEMS = 5000;

	/** Most items whose Media Type (and so Item ID) one bulk edit may change. */
	const MAX_RECODE = 500;

	/** Old and new Item IDs from the last apply(): [ [ old, new ], ... ]. */
	public static $recoded = array();
	const NO_CHANGE = '';
	const CLEAR     = 'clear';

	/** Transient key for a user's pending bulk edit. */
	private static function key( $token ) {
		return 'clib_bulk_' . get_current_user_id() . '_' . $token;
	}

	/**
	 * Parse one "church" / "building" choice: '' = no change, 'clear' = empty, or a list id.
	 *
	 * @return array|WP_Error [ 'mode' => 'keep'|'clear'|'set', 'id' => int ]
	 */
	private static function parse_choice( $raw, $type ) {
		$raw = is_scalar( $raw ) ? (string) wp_unslash( $raw ) : '';
		if ( self::NO_CHANGE === $raw ) {
			return array( 'mode' => 'keep', 'id' => 0 );
		}
		if ( self::CLEAR === $raw ) {
			return array( 'mode' => 'clear', 'id' => 0 );
		}
		$id = CLIB_Util::int( $raw );
		if ( ! $id || ! CLIB_LOV::in_list( $id, $type ) ) {
			return new WP_Error( 'clib_bulk', 'church' === $type ? __( 'Invalid church.', 'church-library' ) : __( 'Invalid building.', 'church-library' ) );
		}
		return array( 'mode' => 'set', 'id' => $id );
	}

	/**
	 * Validate a bulk request.
	 *
	 * @param array $src Raw POST data.
	 * @return array|WP_Error Normalised request.
	 */
	public static function validate( array $src ) {
		// Which items.
		$scope = CLIB_Util::enum( isset( $src['bulk_scope'] ) ? $src['bulk_scope'] : '', array( 'selected', 'filter' ), 'selected' );
		if ( 'filter' === $scope ) {
			$filter = array(
				'q'             => CLIB_Util::text( isset( $src['f_s'] ) ? $src['f_s'] : '', 100 ),
				'media_type_id' => CLIB_Util::int( isset( $src['f_media_type_id'] ) ? $src['f_media_type_id'] : 0 ),
				'church_id'     => CLIB_Util::int( isset( $src['f_church_id'] ) ? $src['f_church_id'] : 0 ),
				'building_id'   => CLIB_Util::int( isset( $src['f_building_id'] ) ? $src['f_building_id'] : 0 ),
				'status'        => CLIB_Util::enum( isset( $src['f_status'] ) ? $src['f_status'] : '', CLIB_Util::STATUSES, '' ),
				'ids_only'      => self::MAX_ITEMS + 1,
			);
			$ids = CLIB_Items::search( $filter );
		} else {
			$raw = isset( $src['ids'] ) && is_array( $src['ids'] ) ? $src['ids'] : array();
			$ids = array();
			foreach ( $raw as $v ) {
				$v = CLIB_Util::int( $v );
				if ( $v > 0 ) {
					$ids[ $v ] = $v;
				}
			}
			$ids = array_values( $ids );
		}
		if ( ! $ids ) {
			return new WP_Error( 'clib_bulk', __( 'Select at least one item.', 'church-library' ) );
		}
		if ( count( $ids ) > self::MAX_ITEMS ) {
			/* translators: %d: maximum */
			return new WP_Error( 'clib_bulk', sprintf( __( 'Bulk edit is limited to %d items at a time. Narrow the filter and try again.', 'church-library' ), self::MAX_ITEMS ) );
		}
		$ids = self::existing_ids( $ids );
		if ( ! $ids ) {
			return new WP_Error( 'clib_bulk', __( 'None of the selected items exist.', 'church-library' ) );
		}

		// What changes.
		$church = self::parse_choice( isset( $src['bulk_church'] ) ? $src['bulk_church'] : '', 'church' );
		if ( is_wp_error( $church ) ) {
			return $church;
		}
		$building = self::parse_choice( isset( $src['bulk_building'] ) ? $src['bulk_building'] : '', 'building' );
		if ( is_wp_error( $building ) ) {
			return $building;
		}
		// Room: '' = no change, 'clear', or 'id:<room list id>'.
		$room_raw = isset( $src['bulk_room'] ) && is_scalar( $src['bulk_room'] ) ? (string) wp_unslash( $src['bulk_room'] ) : '';
		$room_on  = '' !== $room_raw;
		$room     = '';
		$room_row = null;
		if ( $room_on && self::CLEAR !== $room_raw ) {
			$rid = 0 === strpos( $room_raw, 'id:' ) ? CLIB_Util::int( substr( $room_raw, 3 ) ) : 0;
			if ( ! $rid || ! CLIB_LOV::in_list( $rid, 'room' ) ) {
				return new WP_Error( 'clib_bulk', __( 'Invalid room.', 'church-library' ) );
			}
			$room_row = CLIB_LOV::get( $rid );
			$room     = $room_row->label;
		}

		// Media Type: '' = no change, or an active media type id. It cannot be cleared (every item needs one).
		$media_raw = isset( $src['bulk_media'] ) && is_scalar( $src['bulk_media'] ) ? (string) wp_unslash( $src['bulk_media'] ) : '';
		$media     = array( 'mode' => 'keep', 'id' => 0 );
		if ( self::NO_CHANGE !== $media_raw ) {
			$mid = CLIB_Util::int( $media_raw );
			if ( ! $mid || (string) $mid !== $media_raw || ! CLIB_LOV::in_list( $mid, 'media_type', true ) ) {
				return new WP_Error( 'clib_bulk', __( 'Invalid media type.', 'church-library' ) );
			}
			$media = array( 'mode' => 'set', 'id' => $mid );
		}

		if ( 'keep' === $church['mode'] && 'keep' === $building['mode'] && ! $room_on && 'keep' === $media['mode'] ) {
			return new WP_Error( 'clib_bulk', __( 'Choose at least one change: Media Type, Church, Building or Room.', 'church-library' ) );
		}

		if ( 'set' === $media['mode'] && count( self::media_movers( $ids, $media['id'] ) ) > self::MAX_RECODE ) {
			/* translators: %d: maximum */
			return new WP_Error( 'clib_bulk', sprintf( __( 'A Media Type change gives every item a new Item ID, so it is limited to %d items at a time. Narrow the filter and try again.', 'church-library' ), self::MAX_RECODE ) );
		}

		// A room that belongs to a building fixes the building (and so the church) too.
		if ( $room_row && $room_row->parent_id ) {
			if ( 'keep' === $building['mode'] ) {
				$building = array( 'mode' => 'set', 'id' => (int) $room_row->parent_id );
			} elseif ( 'clear' === $building['mode'] || (int) $room_row->parent_id !== $building['id'] ) {
				return new WP_Error( 'clib_bulk', __( 'That room belongs to a different building.', 'church-library' ) );
			}
		}

		// A building that belongs to a church fixes the church too.
		if ( 'set' === $building['mode'] ) {
			$b = CLIB_LOV::get( $building['id'] );
			if ( $b->parent_id ) {
				if ( 'keep' === $church['mode'] ) {
					$church = array( 'mode' => 'set', 'id' => (int) $b->parent_id );
				} elseif ( 'clear' === $church['mode'] || (int) $b->parent_id !== $church['id'] ) {
					return new WP_Error( 'clib_bulk', __( 'That building belongs to a different church.', 'church-library' ) );
				}
			}
		}

		return array(
			'ids'      => $ids,
			'church'   => $church,
			'building' => $building,
			'room_on'  => $room_on,
			'room'     => $room,
			'media'    => $media,
		);
	}

	/** Media change of a stored request (requests saved before 1.5.3 have none). */
	private static function media_of( array $req ) {
		$m = isset( $req['media'] ) && is_array( $req['media'] ) ? $req['media'] : array();
		return isset( $m['mode'] ) && 'set' === $m['mode'] && ! empty( $m['id'] ) ? array( 'mode' => 'set', 'id' => (int) $m['id'] ) : array( 'mode' => 'keep', 'id' => 0 );
	}

	/**
	 * Items among $ids whose media type is not already $media_id, in id order
	 * (the order their new Item IDs are given out).
	 *
	 * @return array Rows: id, item_code, title, media_type_id.
	 */
	public static function media_movers( array $ids, $media_id, $lock = false ) {
		global $wpdb;
		$t   = CLIB_DB::table( 'items' );
		$out = array();
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $chunk ) {
			$sql = "SELECT id, item_code, title, media_type_id FROM $t WHERE is_archived = 0 AND media_type_id <> %d AND id IN (" . CLIB_Util::in_placeholders( $chunk ) . ') ORDER BY id' . ( $lock ? ' FOR UPDATE' : '' );
			$out = array_merge( $out, (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( (int) $media_id ), $chunk ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return $out;
	}

	/**
	 * Expected Item ID changes for the confirmation screen: [ old, expected new, title ].
	 * Numbers continue the new prefix's sequence; they are only reserved when the
	 * change is applied, so another save in the meantime can shift them.
	 */
	public static function id_preview( array $req, $limit = 50 ) {
		global $wpdb;
		$media = self::media_of( $req );
		if ( 'set' !== $media['mode'] ) {
			return array();
		}
		$prefix = CLIB_Items::prefix_for( $media['id'] );
		$seq    = CLIB_DB::table( 'sequences' );
		$next   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT next_val FROM $seq WHERE prefix = %s", $prefix ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$out    = array();
		foreach ( self::media_movers( $req['ids'], $media['id'] ) as $r ) {
			if ( CLIB_Items::code_matches( $r->item_code, $media['id'] ) ) {
				continue; // Already carries the new prefix: keeps its ID.
			}
			$out[] = array( (string) $r->item_code, sprintf( '%s-%06d', $prefix, ++$next ), (string) $r->title );
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/** Counts for the confirmation screen: items moving, and moving music items that lose their music fields. */
	public static function media_counts( array $req ) {
		$media = self::media_of( $req );
		if ( 'set' !== $media['mode'] ) {
			return array( 0, 0 );
		}
		$movers = self::media_movers( $req['ids'], $media['id'] );
		$music  = 0;
		if ( ! CLIB_LOV::is_music_type( $media['id'] ) ) {
			foreach ( $movers as $r ) {
				$music += CLIB_LOV::is_music_type( (int) $r->media_type_id ) ? 1 : 0;
			}
		}
		return array( count( $movers ), $music );
	}

	/** Keep only ids that exist (chunked, prepared). */
	private static function existing_ids( array $ids ) {
		global $wpdb;
		$t   = CLIB_DB::table( 'items' );
		$out = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$sql = "SELECT id FROM $t WHERE is_archived = 0 AND id IN (" . CLIB_Util::in_placeholders( $chunk ) . ')';
			$out = array_merge( $out, array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, $chunk ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
		sort( $out );
		return $out;
	}

	/** Step 1: validate and store; returns the token. */
	public static function prepare( array $src ) {
		$allowed = CLIB_Perms::require_caps( 'clib_bulk_edit' ); // Enforced here, not only by the caller or the page that shows the button.
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$req = self::validate( $src );
		if ( is_wp_error( $req ) ) {
			return $req;
		}
		$token = wp_generate_password( 20, false, false );
		set_transient( self::key( $token ), $req, 15 * MINUTE_IN_SECONDS );
		return $token;
	}

	/** Load a pending request for the current user (token is [A-Za-z0-9]). */
	public static function load( $token ) {
		$token = is_string( $token ) ? preg_replace( '/[^A-Za-z0-9]/', '', $token ) : '';
		if ( 20 !== strlen( $token ) ) {
			return null;
		}
		$req = get_transient( self::key( $token ) );
		return is_array( $req ) ? $req : null;
	}

	public static function discard( $token ) {
		$token = is_string( $token ) ? preg_replace( '/[^A-Za-z0-9]/', '', $token ) : '';
		if ( '' !== $token ) {
			delete_transient( self::key( $token ) );
		}
	}

	/** Human-readable list of the changes. */
	public static function describe( array $req ) {
		$out   = array();
		$media = self::media_of( $req );
		if ( 'set' === $media['mode'] ) {
			list( $moving, $music ) = self::media_counts( $req );
			/* translators: 1: media type 2: number of items */
			$out[] = sprintf( _n( 'Media Type → %1$s (%2$s item changes type and gets a new Item ID)', 'Media Type → %1$s (%2$s items change type and get new Item IDs)', $moving, 'church-library' ), CLIB_LOV::label( $media['id'] ), number_format_i18n( $moving ) );
			if ( $music ) {
				/* translators: %s: number of items */
				$out[] = sprintf( _n( 'Music Sub-category and Difficulty Level → cleared on %s music item', 'Music Sub-category and Difficulty Level → cleared on %s music items', $music, 'church-library' ), number_format_i18n( $music ) );
			}
		}
		if ( 'set' === $req['church']['mode'] ) {
			/* translators: %s: church */
			$out[] = sprintf( __( 'Church Name → %s', 'church-library' ), CLIB_LOV::label( $req['church']['id'] ) );
		} elseif ( 'clear' === $req['church']['mode'] ) {
			$out[] = __( 'Church Name → (cleared)', 'church-library' );
		}
		if ( 'set' === $req['building']['mode'] ) {
			/* translators: %s: building */
			$out[] = sprintf( __( 'Building → %s', 'church-library' ), CLIB_LOV::label( $req['building']['id'] ) );
		} elseif ( 'clear' === $req['building']['mode'] ) {
			$out[] = __( 'Building → (cleared)', 'church-library' );
		} elseif ( 'keep' !== $req['church']['mode'] ) {
			$out[] = __( 'Building → cleared where it belongs to a different church', 'church-library' );
		}
		if ( $req['room_on'] ) {
			/* translators: %s: room */
			$out[] = '' === $req['room'] ? __( 'Room → (cleared)', 'church-library' ) : sprintf( __( 'Room → %s', 'church-library' ), $req['room'] );
		}
		return $out;
	}

	/** First few items of a request, for the confirmation screen. */
	public static function sample( array $req, $limit = 15 ) {
		global $wpdb;
		$t     = CLIB_DB::table( 'items' );
		$chunk = array_slice( $req['ids'], 0, $limit );
		$sql   = "SELECT id, item_code, title FROM $t WHERE id IN (" . CLIB_Util::in_placeholders( $chunk ) . ') ORDER BY title';
		return $wpdb->get_results( $wpdb->prepare( $sql, $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Step 2: apply a stored request.
	 *
	 * @return int|WP_Error Number of items updated.
	 */
	public static function apply( $token ) {
		$allowed = CLIB_Perms::require_caps( 'clib_bulk_edit' ); // Enforced here, not only by the caller or the page that shows the button.
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		global $wpdb;
		$req = self::load( $token );
		if ( ! $req ) {
			return new WP_Error( 'clib_bulk', __( 'This bulk edit has expired. Please select the items again.', 'church-library' ) );
		}
		self::discard( $token );
		self::$recoded = array();
		$media         = self::media_of( $req );

		// Re-validate the stored values against the current lists and items.
		if ( 'set' === $media['mode'] && ! CLIB_LOV::in_list( $media['id'], 'media_type', true ) ) {
			return new WP_Error( 'clib_bulk', __( 'A list value was changed or removed in the meantime. Please start again.', 'church-library' ) );
		}
		foreach ( array( 'church', 'building' ) as $type ) {
			if ( 'set' === $req[ $type ]['mode'] && ! CLIB_LOV::in_list( (int) $req[ $type ]['id'], $type ) ) {
				return new WP_Error( 'clib_bulk', __( 'A list value was changed or removed in the meantime. Please start again.', 'church-library' ) );
			}
		}
		$ids = self::existing_ids( array_map( 'intval', (array) $req['ids'] ) );
		if ( ! $ids ) {
			return new WP_Error( 'clib_bulk', __( 'None of the selected items exist.', 'church-library' ) );
		}

		$items = CLIB_DB::table( 'items' );
		$lov   = CLIB_DB::table( 'lov' );
		$now   = CLIB_Util::now();
		$user  = get_current_user_id();

		$sets = array( 'updated_at = %s', 'updated_by = %d' );
		$vals = array( $now, $user );
		foreach ( array( 'church' => 'church_id', 'building' => 'building_id' ) as $type => $col ) {
			if ( 'set' === $req[ $type ]['mode'] ) {
				$sets[] = "$col = %d"; // $col from fixed map.
				$vals[] = (int) $req[ $type ]['id'];
			} elseif ( 'clear' === $req[ $type ]['mode'] ) {
				$sets[] = "$col = NULL";
			}
		}
		if ( $req['room_on'] ) {
			$sets[] = 'room = %s';
			$vals[] = CLIB_Util::cap( (string) $req['room'], 100 );
		}

		$wpdb->query( 'START TRANSACTION' );
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$sql = "UPDATE $items SET " . implode( ', ', $sets ) . ' WHERE id IN (' . CLIB_Util::in_placeholders( $chunk ) . ')';
			if ( false === $wpdb->query( $wpdb->prepare( $sql, array_merge( $vals, $chunk ) ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'clib_bulk', __( 'The update failed; nothing was changed.', 'church-library' ) );
			}
			// Church changed but building kept: drop buildings that belong to another church.
			if ( 'keep' === $req['building']['mode'] && 'keep' !== $req['church']['mode'] ) {
				$new_church = 'set' === $req['church']['mode'] ? (int) $req['church']['id'] : 0;
				$fix        = "UPDATE $items i JOIN $lov b ON b.id = i.building_id SET i.building_id = NULL
					WHERE b.parent_id IS NOT NULL AND b.parent_id <> %d AND i.id IN (" . CLIB_Util::in_placeholders( $chunk ) . ')';
				$wpdb->query( $wpdb->prepare( $fix, array_merge( array( $new_church ), $chunk ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			}
		}
		// Building changed but room kept: clear rooms that belong to a different building.
		if ( ! $req['room_on'] && ( 'keep' !== $req['building']['mode'] || 'keep' !== $req['church']['mode'] ) ) {
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				$fix = "UPDATE $items i JOIN $lov r ON r.list_type = 'room' AND r.label = i.room SET i.room = ''
					WHERE r.parent_id IS NOT NULL AND r.parent_id <> COALESCE(i.building_id, 0) AND i.id IN (" . CLIB_Util::in_placeholders( $chunk ) . ')';
				$wpdb->query( $wpdb->prepare( $fix, $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			}
		}
		// Media Type: move the items, clear music fields when the new type is not
		// music, then give each moved item a new Item ID. Rows are locked first so
		// nobody edits them while their IDs change; any failure undoes everything.
		if ( 'set' === $media['mode'] ) {
			$movers = self::media_movers( $ids, $media['id'], true );
			if ( count( $movers ) > self::MAX_RECODE ) {
				$wpdb->query( 'ROLLBACK' );
				/* translators: %d: maximum */
				return new WP_Error( 'clib_bulk', sprintf( __( 'A Media Type change is limited to %d items at a time. Nothing was changed.', 'church-library' ), self::MAX_RECODE ) );
			}
			$move_ids = array_map( 'intval', wp_list_pluck( $movers, 'id' ) );
			$music    = CLIB_LOV::is_music_type( $media['id'] );
			foreach ( array_chunk( $move_ids, 500 ) as $chunk ) {
				$sql = "UPDATE $items SET media_type_id = %d, updated_at = %s, updated_by = %d" . ( $music ? '' : ", subcategory_id = NULL, difficulty = ''" ) . ' WHERE id IN (' . CLIB_Util::in_placeholders( $chunk ) . ')';
				if ( false === $wpdb->query( $wpdb->prepare( $sql, array_merge( array( (int) $media['id'], $now, $user ), $chunk ) ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'clib_bulk', __( 'The update failed; nothing was changed.', 'church-library' ) );
				}
			}
			CLIB_Items::$recoded = array();
			foreach ( $movers as $r ) {
				$res = CLIB_Items::recode( (int) $r->id );
				if ( is_wp_error( $res ) ) {
					$wpdb->query( 'ROLLBACK' );
					CLIB_Items::$recoded = array();
					self::$recoded       = array();
					/* translators: 1: item id 2: error message */
					return new WP_Error( 'clib_bulk', sprintf( __( 'Stopped at %1$s: %2$s Nothing was changed.', 'church-library' ), $r->item_code, $res->get_error_message() ) );
				}
				if ( $res !== $r->item_code ) {
					self::$recoded[] = array( (string) $r->item_code, (string) $res );
				}
			}
		}
		$wpdb->query( 'COMMIT' );

		CLIB_Audit::log(
			'bulk_edit',
			'item',
			0,
			sprintf( '%d items: %s. IDs: %s', count( $ids ), implode( '; ', self::change_summary( $req ) ), implode( ',', array_slice( $ids, 0, 100 ) ) . ( count( $ids ) > 100 ? ',...' : '' ) )
		);
		// Each new Item ID is also logged on its own (item_recode) by CLIB_Items::recode().
		return count( $ids );
	}

	/** describe() without the counts that need the items' old media types (for the audit entry after the change). */
	private static function change_summary( array $req ) {
		$out   = array();
		$media = self::media_of( $req );
		if ( 'set' === $media['mode'] ) {
			$out[] = sprintf( 'Media Type -> %1$s (%2$d new Item IDs)', CLIB_LOV::label( $media['id'] ), count( self::$recoded ) );
		}
		$req['media'] = array( 'mode' => 'keep', 'id' => 0 );
		return array_merge( $out, self::describe( $req ) );
	}
}
