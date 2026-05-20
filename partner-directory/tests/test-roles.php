<?php
/**
 * Tests for the custom role and capability set.
 *
 * The plugin activation routine runs in tests/bootstrap.php, so the role and
 * capabilities are present here.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory\Tests;

use Partner_Directory\Roles;

/**
 * @covers \Partner_Directory\Roles
 */
class Test_Roles extends \WP_UnitTestCase {

	public function test_partner_manager_role_exists(): void {
		$this->assertInstanceOf( \WP_Role::class, get_role( Roles::ROLE ) );
	}

	public function test_partner_manager_can_manage_partners(): void {
		$role = get_role( Roles::ROLE );

		$this->assertTrue( $role->has_cap( 'edit_partners' ) );
		$this->assertTrue( $role->has_cap( 'publish_partners' ) );
		$this->assertTrue( $role->has_cap( 'assign_partner_categories' ) );
	}

	public function test_partner_manager_cannot_edit_regular_posts(): void {
		$role = get_role( Roles::ROLE );

		// The whole point of a custom capability set: no access to posts.
		$this->assertFalse( $role->has_cap( 'edit_posts' ) );
	}

	public function test_activation_preserves_existing_partner_manager_caps(): void {
		$role = get_role( Roles::ROLE );
		$role->add_cap( 'custom_site_cap' );

		Roles::add();
		$role = get_role( Roles::ROLE );

		$this->assertTrue( $role->has_cap( 'custom_site_cap' ) );
		$this->assertTrue( $role->has_cap( 'edit_partners' ) );
	}

	public function test_administrator_is_granted_partner_capabilities(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->assertTrue( user_can( $admin_id, 'edit_partners' ) );
		$this->assertTrue( user_can( $admin_id, 'delete_others_partners' ) );
	}

	public function test_subscriber_cannot_manage_partners(): void {
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$this->assertFalse( user_can( $subscriber_id, 'edit_partners' ) );
	}
}
