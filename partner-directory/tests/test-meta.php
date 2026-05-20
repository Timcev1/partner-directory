<?php
/**
 * Tests for the website-URL meta field registration.
 *
 * The metabox save handler was retired when the dedicated admin page took
 * over editing; persistence is now covered by Test_Admin. These tests guard
 * the registration itself: the sanitisation callback, REST exposure and the
 * per-object capability gate that protect any code path writing the value.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory\Tests;

use Partner_Directory\CPT;
use Partner_Directory\Meta;

/**
 * @covers \Partner_Directory\Meta
 */
class Test_Meta extends \WP_UnitTestCase {

	private int $post_id;

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->post_id = self::factory()->post->create( array( 'post_type' => CPT::POST_TYPE ) );
	}

	public function test_meta_key_is_registered(): void {
		$registered = get_registered_meta_keys( 'post', CPT::POST_TYPE );

		$this->assertArrayHasKey( Meta::META_WEBSITE, $registered );
		$this->assertArrayHasKey( Meta::META_LOGO_ALT, $registered );
	}

	public function test_logo_alt_is_sanitised_as_plain_text(): void {
		// sanitize_text_field strips tags, so an attempt to inject markup
		// through the alt field can never reach the rendered output.
		update_post_meta( $this->post_id, Meta::META_LOGO_ALT, '<script>x</script>Acme logo' );

		$this->assertSame(
			'Acme logo',
			(string) get_post_meta( $this->post_id, Meta::META_LOGO_ALT, true )
		);
	}

	public function test_resolve_logo_alt_prefers_partner_value(): void {
		update_post_meta( $this->post_id, Meta::META_LOGO_ALT, 'Custom alt' );

		$this->assertSame( 'Custom alt', Meta::resolve_logo_alt( get_post( $this->post_id ) ) );
	}

	public function test_resolve_logo_alt_falls_back_to_media_library_alt(): void {
		// No partner-level alt set; the attachment carries its own alt text
		// from the media library, which is the next-best source.
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'logo.png',
				'post_mime_type' => 'image/png',
			)
		);
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', 'Library alt' );
		set_post_thumbnail( $this->post_id, $attachment_id );

		$this->assertSame( 'Library alt', Meta::resolve_logo_alt( get_post( $this->post_id ) ) );
	}

	public function test_resolve_logo_alt_falls_back_to_partner_title(): void {
		// Neither override is set, so the partner's name is used. This means
		// the image is never alt-less if it has any context at all.
		wp_update_post(
			array(
				'ID'         => $this->post_id,
				'post_title' => 'Acme Corp',
			)
		);

		$this->assertSame( 'Acme Corp', Meta::resolve_logo_alt( get_post( $this->post_id ) ) );
	}

	public function test_meta_is_not_exposed_in_rest(): void {
		// The custom /custom/v1/partners endpoint owns the public response
		// shape; exposing the meta key through the core REST routes too would
		// give us two shapes to keep in sync.
		$registered = get_registered_meta_keys( 'post', CPT::POST_TYPE );

		$this->assertFalse( $registered[ Meta::META_WEBSITE ]['show_in_rest'] );
	}

	public function test_registered_meta_auth_uses_post_specific_capability(): void {
		$registered      = get_registered_meta_keys( 'post', CPT::POST_TYPE );
		$auth_callback   = $registered[ Meta::META_WEBSITE ]['auth_callback'];
		$subscriber_id   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$current_user_id = get_current_user_id();

		$this->assertTrue(
			$auth_callback( false, Meta::META_WEBSITE, $this->post_id, $current_user_id )
		);
		$this->assertFalse(
			$auth_callback( false, Meta::META_WEBSITE, $this->post_id, $subscriber_id )
		);
	}

	public function test_sanitisation_strips_disallowed_protocols(): void {
		// update_post_meta() routes through the registered sanitize_callback
		// (esc_url_raw), so unsafe protocols never reach the database
		// regardless of which code path tries to write them.
		update_post_meta( $this->post_id, Meta::META_WEBSITE, 'javascript:alert(1)' );

		$this->assertSame( '', (string) get_post_meta( $this->post_id, Meta::META_WEBSITE, true ) );
	}

	public function test_sanitisation_keeps_valid_urls(): void {
		update_post_meta( $this->post_id, Meta::META_WEBSITE, 'https://example.org/team' );

		$this->assertSame(
			'https://example.org/team',
			(string) get_post_meta( $this->post_id, Meta::META_WEBSITE, true )
		);
	}
}
