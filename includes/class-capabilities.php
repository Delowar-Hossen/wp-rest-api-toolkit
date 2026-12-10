<?php
/**
 * Capability model.
 *
 * @package WPRAT
 */

namespace WPRAT;

defined( 'ABSPATH' ) || exit;

/**
 * Capabilities.
 *
 * A single custom capability gates every toolkit screen and AJAX action.
 * It is granted to administrators on activation; site owners can grant it
 * to other roles with any role editor. On multisite, super admins always pass.
 */
final class Capabilities {

	public const CAP = 'wprat_manage';

	/**
	 * Grant to administrators.
	 */
	public static function add(): void {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( self::CAP ) ) {
			$role->add_cap( self::CAP );
		}
	}

	/**
	 * Remove from all roles (uninstall).
	 */
	public static function remove(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			if ( $role->has_cap( self::CAP ) ) {
				$role->remove_cap( self::CAP );
			}
		}
	}

	/**
	 * Can the current user manage the toolkit?
	 */
	public static function can_manage(): bool {
		return current_user_can( self::CAP ) || ( is_multisite() && is_super_admin() );
	}
}
