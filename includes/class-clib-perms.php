<?php
/**
 * Role / capability matrix.
 *
 * Permissions are stored as real WordPress capabilities on each role, so the
 * standard current_user_can() check is used everywhere. Administrators always
 * hold every capability and cannot be edited in the matrix. Plugin settings,
 * the permission matrix and the audit log always require manage_options.
 *
 * The plugin also adds a "Church Librarian" role: Subscriber's access to
 * WordPress plus every library capability, but never manage_options, so
 * librarians run the library without reaching WordPress or library settings.
 *
 * @package ChurchLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLIB_Perms {

	/** Role slug for the plugin's own "Church Librarian" role. */
	const ROLE = 'clib_librarian';

	/** Bumped when the librarian role's default capabilities change. */
	const ROLE_VERSION = 1;

	/**
	 * WordPress core capabilities the librarian role holds. Deliberately only
	 * "read" (the same as Subscriber): enough to sign in, reach the dashboard
	 * and edit their own profile. Never add manage_options, edit_users,
	 * promote_users, edit_posts, upload_files, unfiltered_html or any plugin /
	 * theme capability here.
	 */
	const ROLE_CORE_CAPS = array( 'read' );

	public static function caps() {
		return array(
			'clib_view'         => __( 'View catalog', 'church-library' ),
			'clib_manage_items' => __( 'Add & edit items', 'church-library' ),
			'clib_delete_items' => __( 'Delete items', 'church-library' ),
			'clib_circulate'    => __( 'Check out / check in', 'church-library' ),
			'clib_reports'      => __( 'View reports', 'church-library' ),
			'clib_import'       => __( 'Import / export CSV', 'church-library' ),
			'clib_manage_lists' => __( 'Manage lists of values', 'church-library' ),
			'clib_bulk_edit'    => __( 'Bulk edit locations', 'church-library' ),
		);
	}

	public static function default_matrix() {
		$staff = array( 'clib_view', 'clib_manage_items', 'clib_circulate', 'clib_reports' );
		return array(
			'editor'      => array_merge( $staff, array( 'clib_delete_items', 'clib_import', 'clib_manage_lists' ) ),
			'author'      => $staff,
			'contributor' => $staff,
			'subscriber'  => array( 'clib_view' ),
		);
	}

	/**
	 * Capabilities granted to a new Church Librarian role: Subscriber's "read"
	 * plus every library capability. Library settings, the permission matrix
	 * and the audit log stay behind manage_options, which this role never has.
	 *
	 * @return array cap => true.
	 */
	public static function librarian_caps() {
		$caps = array();
		foreach ( self::ROLE_CORE_CAPS as $cap ) {
			$caps[ $cap ] = true;
		}
		foreach ( array_keys( self::caps() ) as $cap ) {
			$caps[ $cap ] = true;
		}
		return $caps;
	}

	/**
	 * Create the Church Librarian role once per role version. If an
	 * administrator later trims its library capabilities in the permission
	 * matrix, those choices are kept: an existing role is only checked for
	 * capabilities it must never hold, never refilled.
	 */
	public static function ensure_librarian_role() {
		$role = get_role( self::ROLE );
		if ( ! $role && (int) get_option( 'clib_role_version' ) < self::ROLE_VERSION ) {
			$role = add_role( self::ROLE, 'Church Librarian', self::librarian_caps() ); // translate_user_role() translates the stored name on display.
		}
		self::harden_librarian_role();
		update_option( 'clib_role_version', self::ROLE_VERSION, false );
	}

	/** Run on every admin load and after any role change made by this plugin. */
	public static function harden_librarian_role() {
		$role = get_role( self::ROLE );
		if ( $role ) {
			self::strip_dangerous_caps( $role );
		}
	}

	/**
	 * Defence in depth: the librarian role may only hold "read" and library
	 * capabilities. Anything else (added by hand, by another plugin or by a
	 * tampered option) is removed so the role can never become an
	 * administrator by another name.
	 *
	 * @param WP_Role $role Librarian role.
	 */
	private static function strip_dangerous_caps( $role ) {
		$allowed = array_merge( self::ROLE_CORE_CAPS, array_keys( self::caps() ) );
		foreach ( array_keys( (array) $role->capabilities ) as $cap ) {
			if ( ! in_array( $cap, $allowed, true ) ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * On uninstall: move anyone still holding the librarian role to
	 * Subscriber (so their accounts keep working with no extra access), then
	 * delete the role.
	 */
	public static function remove_librarian_role() {
		if ( get_role( self::ROLE ) ) {
			$users = get_users(
				array(
					'role'   => self::ROLE,
					'fields' => 'ID',
				)
			);
			foreach ( $users as $user_id ) {
				$user = new WP_User( (int) $user_id );
				$user->remove_role( self::ROLE );
				if ( ! $user->roles ) {
					$user->add_role( 'subscriber' );
				}
			}
			remove_role( self::ROLE );
		}
		delete_option( 'clib_role_version' );
	}

	/** On first activation: apply the default matrix. */
	public static function install_defaults() {
		self::ensure_admin_caps();
		self::ensure_librarian_role();
		if ( get_option( 'clib_caps_installed' ) ) {
			return;
		}
		foreach ( self::default_matrix() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
		update_option( 'clib_caps_installed', 1, false );
	}

	public static function ensure_admin_caps() {
		$admin = get_role( 'administrator' );
		if ( ! $admin ) {
			return;
		}
		foreach ( array_keys( self::caps() ) as $cap ) {
			if ( ! $admin->has_cap( $cap ) ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/** Current matrix: role => [cap => bool]. */
	public static function matrix() {
		$out = array();
		foreach ( wp_roles()->role_objects as $name => $role ) {
			foreach ( array_keys( self::caps() ) as $cap ) {
				$out[ $name ][ $cap ] = ( 'administrator' === $name ) ? true : $role->has_cap( $cap );
			}
		}
		return $out;
	}

	/**
	 * Apply a submitted matrix. Only known roles and known caps are honoured;
	 * administrator is never changed.
	 *
	 * Only administrators (manage_options) may change it.
	 *
	 * @param array $raw role => [cap => '1'].
	 * @return true|WP_Error
	 */
	public static function save_matrix( $raw ) {
		$ok = self::require_caps( 'manage_options' );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$raw  = is_array( $raw ) ? $raw : array();
		$caps = array_keys( self::caps() );
		foreach ( wp_roles()->role_objects as $name => $role ) {
			if ( 'administrator' === $name ) {
				continue;
			}
			$granted = ( isset( $raw[ $name ] ) && is_array( $raw[ $name ] ) ) ? $raw[ $name ] : array();
			foreach ( $caps as $cap ) {
				if ( ! empty( $granted[ $cap ] ) ) {
					$role->add_cap( $cap );
				} elseif ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
		self::ensure_admin_caps();
		self::harden_librarian_role();
		return true;
	}

	public static function remove_all() {
		self::remove_librarian_role();
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( array_keys( self::caps() ) as $cap ) {
				$role->remove_cap( $cap );
			}
		}
		delete_option( 'clib_caps_installed' );
	}

	/**
	 * Capability gate for the code that performs a restricted action.
	 *
	 * Request handlers (admin-post, front-end POST, AJAX) already verify a
	 * nonce and the capability before they call into the library classes.
	 * That nonce only defends against cross-site request forgery; it is not
	 * authorization. The functions that actually change data, send exports or
	 * fetch remote content also call this, so the permission travels with the
	 * action itself: a new caller, a hook or a future code path that forgets
	 * its own check still cannot act for a user who lacks the capability.
	 * Hiding a button in the page is never relied on.
	 *
	 * Fails closed: a guest, an empty list or any capability that is not a
	 * non-empty string is refused.
	 *
	 * @param string|string[] $caps Every listed capability is required.
	 * @return true|WP_Error
	 */
	public static function require_caps( $caps ) {
		$caps    = is_array( $caps ) ? $caps : array( $caps );
		$refused = new WP_Error( 'clib_forbidden', __( 'You do not have permission to do that.', 'church-library' ), array( 'status' => 403 ) );
		if ( ! $caps || ! is_user_logged_in() ) {
			return $refused;
		}
		foreach ( $caps as $cap ) {
			if ( ! is_string( $cap ) || '' === $cap || ! current_user_can( $cap ) ) {
				return $refused;
			}
		}
		return true;
	}

	/**
	 * require_caps() for code paths that stream a response and exit (CSV
	 * downloads): stop with a 403 instead of returning an error.
	 *
	 * @param string|string[] $caps Every listed capability is required.
	 */
	public static function require_caps_or_die( $caps ) {
		$ok = self::require_caps( $caps );
		if ( is_wp_error( $ok ) ) {
			wp_die( esc_html( $ok->get_error_message() ), 403 );
		}
	}

	/** Can the current visitor view the catalog (front end)? */
	public static function can_view() {
		if ( CLIB_Settings::get( 'public_access' ) ) {
			return true;
		}
		return is_user_logged_in() && current_user_can( 'clib_view' );
	}

	/**
	 * Can the current user see staff-only item data (barcode, cost, acquired
	 * date, notes, inventory notes)? View-only roles (by default Subscriber)
	 * cannot: the public catalog already treats these as staff data, and the
	 * dashboard catalog follows the same rule.
	 */
	public static function can_see_staff_fields() {
		return is_user_logged_in() && ( current_user_can( 'clib_circulate' ) || current_user_can( 'clib_manage_items' ) || current_user_can( 'clib_reports' ) );
	}

	/**
	 * Can the current user see who borrowed what (borrower name, email,
	 * contact and loan history)?
	 *
	 * Borrower identity is personal data and is limited to two kinds of
	 * account, whatever the permission matrix says:
	 * - administrators (manage_options), and
	 * - members of the Church Librarian role.
	 *
	 * This is deliberately not a matrix capability, so it cannot be granted to
	 * Editor, Author, Contributor or Subscriber by mistake. Those roles can
	 * still check items in and out and run reports if the matrix allows, but
	 * borrower columns are left out for them. Guests never qualify.
	 *
	 * @return bool
	 */
	public static function can_see_borrowers() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$user = wp_get_current_user();
		return ( $user instanceof WP_User ) && in_array( self::ROLE, (array) $user->roles, true );
	}
}
