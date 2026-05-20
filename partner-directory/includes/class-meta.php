<?php
/**
 * Partner meta field (website URL) registration.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the single custom meta field for a partner: the website URL.
 *
 * Editing happens in the Admin component's custom page, not in a meta box,
 * so this class only registers the meta key. Registration is still required:
 * it attaches the sanitisation callback and per-object capability gate so
 * the value is safe whether it is written by the Admin handler, the REST API,
 * or any other code path (e.g. WP-CLI).
 */
class Meta {

	/**
	 * Meta keys. Underscore-prefixed so WordPress treats them as protected
	 * and hides them from the generic "Custom Fields" UI.
	 */
	public const META_WEBSITE  = '_partner_website_url';
	public const META_LOGO_ALT = '_partner_logo_alt';

	/**
	 * Register WordPress hooks.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Register the meta fields so they have sanitisation callbacks and a
	 * capability gate, regardless of which code path writes to them.
	 */
	public function register_meta(): void {
		$auth_callback = static function (
			bool $allowed,
			string $meta_key,
			int $object_id,
			int $user_id
		): bool {
			unset( $allowed, $meta_key );

			return user_can( $user_id, 'edit_post', $object_id );
		};

		register_post_meta(
			CPT::POST_TYPE,
			self::META_WEBSITE,
			array(
				'type'              => 'string',
				'description'       => __( 'Partner website URL.', 'partner-directory' ),
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => 'esc_url_raw',
				'auth_callback'     => $auth_callback,
			)
		);

		register_post_meta(
			CPT::POST_TYPE,
			self::META_LOGO_ALT,
			array(
				'type'              => 'string',
				'description'       => __( 'Accessible alt text for the partner logo.', 'partner-directory' ),
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => $auth_callback,
			)
		);
	}

	/**
	 * Resolve the alt text to render for a partner's logo.
	 *
	 * Fallback chain, from most specific to least:
	 *   1. The partner-level alt text (the field in the admin modal).
	 *   2. The attachment's own alt set in the media library.
	 *   3. The partner's title — so the image is never alt-less if the post
	 *      has a name.
	 *
	 * Returns an empty string only when none of the sources yield anything.
	 *
	 * @param \WP_Post $post Partner post.
	 */
	public static function resolve_logo_alt( \WP_Post $post ): string {
		$custom = (string) get_post_meta( $post->ID, self::META_LOGO_ALT, true );
		if ( '' !== trim( $custom ) ) {
			return $custom;
		}

		$thumb_id = (int) get_post_thumbnail_id( $post );
		if ( $thumb_id > 0 ) {
			$library = (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true );
			if ( '' !== trim( $library ) ) {
				return $library;
			}
		}

		return (string) get_the_title( $post );
	}
}
