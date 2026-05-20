<?php
/**
 * Tests for the custom post type and taxonomy registration.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory\Tests;

use Partner_Directory\CPT;

/**
 * @covers \Partner_Directory\CPT
 */
class Test_CPT extends \WP_UnitTestCase {

	public function test_post_type_is_registered(): void {
		$this->assertTrue( post_type_exists( CPT::POST_TYPE ) );
	}

	public function test_post_type_supports_title_and_thumbnail(): void {
		$this->assertTrue( post_type_supports( CPT::POST_TYPE, 'title' ) );
		$this->assertTrue( post_type_supports( CPT::POST_TYPE, 'thumbnail' ) );
	}

	public function test_post_type_is_public_and_exposed_in_rest(): void {
		$object = get_post_type_object( CPT::POST_TYPE );

		$this->assertNotNull( $object );
		$this->assertTrue( $object->public );
		$this->assertTrue( $object->show_in_rest );
	}

	public function test_default_admin_screens_are_suppressed(): void {
		$object = get_post_type_object( CPT::POST_TYPE );

		// The custom Admin page replaces the default screens, so neither the
		// menu item nor the edit/list UI should be registered.
		$this->assertFalse( $object->show_ui );
		$this->assertFalse( $object->show_in_menu );
	}

	public function test_post_type_supports_only_title_and_thumbnail(): void {
		// The four required fields (name, logo, website, category) cover the
		// data model; the block editor body and excerpt are intentionally off.
		$this->assertFalse( post_type_supports( CPT::POST_TYPE, 'editor' ) );
		$this->assertFalse( post_type_supports( CPT::POST_TYPE, 'excerpt' ) );
	}

	public function test_post_type_uses_custom_capabilities(): void {
		$object = get_post_type_object( CPT::POST_TYPE );

		// A custom capability set keeps partner access independent of posts.
		$this->assertSame( 'edit_partners', $object->cap->edit_posts );
	}

	public function test_taxonomy_is_registered_for_partners(): void {
		$this->assertTrue( taxonomy_exists( CPT::TAXONOMY ) );

		$taxonomy = get_taxonomy( CPT::TAXONOMY );
		$this->assertContains( CPT::POST_TYPE, $taxonomy->object_type );
	}
}
