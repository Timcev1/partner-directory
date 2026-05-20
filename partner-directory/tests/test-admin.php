<?php
/**
 * Tests for the custom partner admin handlers.
 *
 * The save and delete handlers terminate with wp_safe_redirect()+exit, so the
 * tests intercept the redirect via the `wp_safe_redirect` filter and turn it
 * into an exception. That lets us assert both the destination (which encodes
 * the user-visible result) and the underlying state change in one pass.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory\Tests;

use Partner_Directory\Admin;
use Partner_Directory\CPT;
use Partner_Directory\Meta;

/**
 * Thrown when the handler under test fires its redirect.
 */
class Admin_Redirect_Exception extends \Exception {
	public string $location = '';
}

/**
 * @covers \Partner_Directory\Admin
 */
class Test_Admin extends \WP_UnitTestCase {

	private Admin $admin;
	private int $admin_user_id;

	public function set_up(): void {
		parent::set_up();

		$this->admin         = new Admin();
		$this->admin_user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_user_id );

		add_filter( 'wp_safe_redirect', array( $this, 'capture_redirect' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'wp_safe_redirect', array( $this, 'capture_redirect' ), 10 );
		$_POST = array();
		$_GET  = array();
		parent::tear_down();
	}

	/**
	 * Intercept the handler's redirect and surface the URL through an
	 * exception so the test can assert on it without the process exiting.
	 */
	public function capture_redirect( string $location, int $status ): bool {
		unset( $status );
		$ex           = new Admin_Redirect_Exception( 'redirect' );
		$ex->location = $location;
		throw $ex;
	}

	/**
	 * Helper: run a handler and return the redirect URL it produced.
	 *
	 * @param callable $handler The handler to invoke.
	 */
	private function run( callable $handler ): string {
		try {
			$handler();
			$this->fail( 'Handler did not redirect.' );
		} catch ( Admin_Redirect_Exception $e ) {
			return $e->location;
		}

		return '';
	}

	private function valid_save_post( array $overrides = array() ): void {
		$_POST = array_merge(
			array(
				'partner_directory_nonce' => wp_create_nonce( 'partner_directory_save_nonce' ),
				'partner_id'              => 0,
				'partner_name'            => 'Acme Corp',
				'partner_website'         => 'https://acme.example/',
				'partner_logo_id'         => 0,
				'partner_logo_alt'        => '',
				'partner_category'        => 0,
				'partner_new_category'    => '',
			),
			$overrides
		);
	}

	// --- Save handler -------------------------------------------------------

	public function test_save_rejects_request_without_valid_nonce(): void {
		$_POST = array(
			'partner_id'   => 0,
			'partner_name' => 'Should not save',
		);

		$location = $this->run( array( $this->admin, 'handle_save' ) );

		$this->assertStringContainsString( 'pd_notice=error', $location );
		// No post should have been created.
		$this->assertCount(
			0,
			get_posts(
				array(
					'post_type'   => CPT::POST_TYPE,
					'post_status' => 'any',
				)
			)
		);
	}

	public function test_save_rejects_user_without_capability(): void {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$this->valid_save_post();

		$location = $this->run( array( $this->admin, 'handle_save' ) );

		$this->assertStringContainsString( 'pd_notice=denied', $location );
	}

	public function test_save_creates_a_partner_with_all_fields(): void {
		$term = wp_insert_term( 'Education', CPT::TAXONOMY );
		$this->valid_save_post(
			array(
				'partner_name'     => 'Acme Corp',
				'partner_website'  => 'https://acme.example/about',
				'partner_category' => $term['term_id'],
			)
		);

		$location = $this->run( array( $this->admin, 'handle_save' ) );

		$this->assertStringContainsString( 'pd_notice=created', $location );

		$partners = get_posts(
			array(
				'post_type'   => CPT::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		$this->assertCount( 1, $partners );
		$post = $partners[0];

		$this->assertSame( 'Acme Corp', $post->post_title );
		$this->assertSame( 'https://acme.example/about', (string) get_post_meta( $post->ID, Meta::META_WEBSITE, true ) );

		$terms = wp_get_object_terms( $post->ID, CPT::TAXONOMY, array( 'fields' => 'ids' ) );
		$this->assertSame( array( (int) $term['term_id'] ), array_map( 'intval', $terms ) );
	}

	public function test_save_strips_a_disallowed_protocol_from_the_website(): void {
		$this->valid_save_post( array( 'partner_website' => 'javascript:alert(1)' ) );

		$this->run( array( $this->admin, 'handle_save' ) );

		$partners = get_posts(
			array(
				'post_type'   => CPT::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		$this->assertCount( 1, $partners );
		// esc_url_raw() drops the unsafe protocol, so the meta is never set.
		$this->assertSame( '', (string) get_post_meta( $partners[0]->ID, Meta::META_WEBSITE, true ) );
	}

	public function test_save_persists_the_logo_alt_text(): void {
		$this->valid_save_post( array( 'partner_logo_alt' => 'Acme Corp logo' ) );

		$this->run( array( $this->admin, 'handle_save' ) );

		$partners = get_posts(
			array(
				'post_type'   => CPT::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		$this->assertSame(
			'Acme Corp logo',
			(string) get_post_meta( $partners[0]->ID, Meta::META_LOGO_ALT, true )
		);
	}

	public function test_save_clears_logo_alt_when_field_is_empty(): void {
		$partner_id = self::factory()->post->create( array( 'post_type' => CPT::POST_TYPE ) );
		update_post_meta( $partner_id, Meta::META_LOGO_ALT, 'Stale alt' );

		$this->valid_save_post(
			array(
				'partner_id'       => $partner_id,
				'partner_logo_alt' => '',
			)
		);

		$this->run( array( $this->admin, 'handle_save' ) );

		$this->assertSame( '', (string) get_post_meta( $partner_id, Meta::META_LOGO_ALT, true ) );
	}

	public function test_save_ignores_a_logo_id_that_is_not_an_attachment(): void {
		// Use a post ID that exists but is not an attachment.
		$fake_logo = self::factory()->post->create( array( 'post_type' => 'post' ) );
		$this->valid_save_post( array( 'partner_logo_id' => $fake_logo ) );

		$this->run( array( $this->admin, 'handle_save' ) );

		$partners = get_posts(
			array(
				'post_type'   => CPT::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( 0, (int) get_post_thumbnail_id( $partners[0] ) );
	}

	public function test_save_updates_an_existing_partner_in_place(): void {
		$partner_id = self::factory()->post->create(
			array(
				'post_type'  => CPT::POST_TYPE,
				'post_title' => 'Old name',
			)
		);
		update_post_meta( $partner_id, Meta::META_WEBSITE, 'https://old.example' );

		$this->valid_save_post(
			array(
				'partner_id'      => $partner_id,
				'partner_name'    => 'New name',
				'partner_website' => 'https://new.example',
			)
		);

		$location = $this->run( array( $this->admin, 'handle_save' ) );

		$this->assertStringContainsString( 'pd_notice=updated', $location );
		$this->assertSame( 'New name', get_post( $partner_id )->post_title );
		$this->assertSame( 'https://new.example', (string) get_post_meta( $partner_id, Meta::META_WEBSITE, true ) );
	}

	public function test_save_refuses_to_update_a_post_of_the_wrong_type(): void {
		// A user with general edit_posts rights must not be able to mutate a
		// page through the partner handler.
		$page_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Untouched',
			)
		);

		$this->valid_save_post(
			array(
				'partner_id'   => $page_id,
				'partner_name' => 'Hijacked',
			)
		);

		$location = $this->run( array( $this->admin, 'handle_save' ) );

		$this->assertStringContainsString( 'pd_notice=error', $location );
		$this->assertSame( 'Untouched', get_post( $page_id )->post_title );
	}

	public function test_save_creates_new_term_when_user_can_manage_categories(): void {
		$this->valid_save_post( array( 'partner_new_category' => 'Healthcare' ) );

		$this->run( array( $this->admin, 'handle_save' ) );

		$term = get_term_by( 'name', 'Healthcare', CPT::TAXONOMY );
		$this->assertNotFalse( $term );
	}

	public function test_save_does_not_create_term_for_user_without_manage_caps(): void {
		// Editors do not have manage_partner_categories by default.
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		// Grant just enough to clear the partner edit gate.
		$role = get_role( 'editor' );
		$role->add_cap( 'edit_partners' );
		$role->add_cap( 'publish_partners' );
		wp_set_current_user( $editor );

		$this->valid_save_post( array( 'partner_new_category' => 'Sneaky' ) );

		$this->run( array( $this->admin, 'handle_save' ) );

		$this->assertFalse( get_term_by( 'name', 'Sneaky', CPT::TAXONOMY ) );

		// Cleanup so role state doesn't leak between tests.
		$role->remove_cap( 'edit_partners' );
		$role->remove_cap( 'publish_partners' );
	}

	// --- Delete handler -----------------------------------------------------

	public function test_delete_rejects_request_without_valid_nonce(): void {
		$partner_id = self::factory()->post->create( array( 'post_type' => CPT::POST_TYPE ) );
		$_GET       = array(
			'partner'  => $partner_id,
			'_wpnonce' => 'wrong',
		);

		$location = $this->run( array( $this->admin, 'handle_delete' ) );

		$this->assertStringContainsString( 'pd_notice=error', $location );
		$this->assertNotNull( get_post( $partner_id ) );
	}

	public function test_delete_rejects_user_without_capability(): void {
		$partner_id = self::factory()->post->create( array( 'post_type' => CPT::POST_TYPE ) );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		$_GET = array(
			'partner'  => $partner_id,
			// Nonce must be generated under the subscriber's session to be
			// considered valid for them.
			'_wpnonce' => wp_create_nonce( 'partner_directory_delete_nonce_' . $partner_id ),
		);

		$location = $this->run( array( $this->admin, 'handle_delete' ) );

		$this->assertStringContainsString( 'pd_notice=denied', $location );
		$this->assertNotNull( get_post( $partner_id ) );
	}

	public function test_delete_refuses_to_delete_non_partner_posts(): void {
		// Even with a "valid" partner-delete nonce a non-partner post must be
		// rejected; the handler should never delete arbitrary content.
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$_GET = array(
			'partner'  => $page_id,
			'_wpnonce' => wp_create_nonce( 'partner_directory_delete_nonce_' . $page_id ),
		);

		$location = $this->run( array( $this->admin, 'handle_delete' ) );

		$this->assertStringContainsString( 'pd_notice=error', $location );
		$this->assertNotNull( get_post( $page_id ) );
	}

	public function test_delete_removes_the_partner_on_a_valid_request(): void {
		$partner_id = self::factory()->post->create( array( 'post_type' => CPT::POST_TYPE ) );

		$_GET = array(
			'partner'  => $partner_id,
			'_wpnonce' => wp_create_nonce( 'partner_directory_delete_nonce_' . $partner_id ),
		);

		$location = $this->run( array( $this->admin, 'handle_delete' ) );

		$this->assertStringContainsString( 'pd_notice=deleted', $location );
		$this->assertNull( get_post( $partner_id ) );
	}
}
