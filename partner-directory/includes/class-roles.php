<?php
/**
 * Role and capability management.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines custom capabilities for the partner CPT and a dedicated role.
 *
 * The `partner` post type uses its own capability set (see CPT) rather than
 * the generic `post` capabilities. This means access to partners can be
 * granted independently of regular posts:
 *
 * - A `partner_manager` role can manage partners and nothing else.
 * - Administrators are granted the partner capabilities on activation.
 * - Editors/Authors get no partner access unless explicitly granted.
 *
 * Capabilities are written to the database on activation and removed on
 * uninstall (not on deactivation — a temporary deactivation should not strip
 * role assignments that an admin may have configured).
 */
class Roles {

	/**
	 * Slug of the custom role.
	 */
	public const ROLE = 'partner_manager';

	/**
	 * Primitive capabilities generated for the partner post type and its
	 * taxonomy. `map_meta_cap` resolves the per-object meta caps
	 * (`edit_partner`, etc.) down to these.
	 *
	 * @return string[]
	 */
	public static function capabilities(): array {
		return array(
			// Post type primitive caps (capability_type = partner/partners).
			'edit_partners',
			'edit_others_partners',
			'edit_private_partners',
			'edit_published_partners',
			'publish_partners',
			'read_private_partners',
			'delete_partners',
			'delete_private_partners',
			'delete_published_partners',
			'delete_others_partners',
			// Taxonomy caps (partner_category).
			'manage_partner_categories',
			'edit_partner_categories',
			'delete_partner_categories',
			'assign_partner_categories',
		);
	}

	/**
	 * Create the role and grant capabilities. Runs on activation.
	 */
	public static function add(): void {
		$role_caps = array(
			// Base caps a manager needs to reach wp-admin and upload logos.
			'read'         => true,
			'upload_files' => true,
		);
		foreach ( self::capabilities() as $cap ) {
			$role_caps[ $cap ] = true;
		}

		$role = get_role( self::ROLE );
		if ( ! $role instanceof \WP_Role ) {
			add_role( self::ROLE, __( 'Partner Manager', 'partner-directory' ), $role_caps );
		} else {
			// Preserve site-specific caps while ensuring this plugin's caps are
			// present after updates.
			foreach ( array_keys( $role_caps ) as $cap ) {
				$role->add_cap( $cap );
			}
		}

		$administrator = get_role( 'administrator' );
		if ( $administrator instanceof \WP_Role ) {
			foreach ( self::capabilities() as $cap ) {
				$administrator->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove the role and revoke administrator capabilities. Runs on uninstall.
	 */
	public static function remove(): void {
		$administrator = get_role( 'administrator' );
		if ( $administrator instanceof \WP_Role ) {
			foreach ( self::capabilities() as $cap ) {
				$administrator->remove_cap( $cap );
			}
		}

		remove_role( self::ROLE );
	}
}
