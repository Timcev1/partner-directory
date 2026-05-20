<?php
/**
 * Custom post type and taxonomy registration.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the `partner` post type and its `partner_category` taxonomy.
 *
 * Data-modelling decisions:
 * - The logo is stored as the post's featured image. This reuses WordPress'
 *   media library, alt-text handling and responsive image markup instead of
 *   re-implementing an image field.
 * - The category is a real taxonomy rather than a free-text meta field. This
 *   gives us an admin filter UI, archive queries and REST filtering for free,
 *   and keeps category names consistent across partners.
 * - The default WP admin screens are suppressed (`show_ui` = false) because
 *   the Admin component provides a dedicated table + modal UI tailored to the
 *   four required fields. The post type stays `public` so the frontend
 *   block, REST endpoint and `get_post_meta` calls keep working unchanged.
 */
class CPT {

	public const POST_TYPE = 'partner';
	public const TAXONOMY  = 'partner_category';

	/**
	 * Register WordPress hooks.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the post type and taxonomy.
	 */
	public function register(): void {
		$this->register_taxonomy();
		$this->register_post_type();
	}

	/**
	 * Register the `partner` post type.
	 */
	private function register_post_type(): void {
		$labels = array(
			'name'               => __( 'Partners', 'partner-directory' ),
			'singular_name'      => __( 'Partner', 'partner-directory' ),
			'add_new'            => __( 'Add New', 'partner-directory' ),
			'add_new_item'       => __( 'Add New Partner', 'partner-directory' ),
			'edit_item'          => __( 'Edit Partner', 'partner-directory' ),
			'new_item'           => __( 'New Partner', 'partner-directory' ),
			'view_item'          => __( 'View Partner', 'partner-directory' ),
			'search_items'       => __( 'Search Partners', 'partner-directory' ),
			'not_found'          => __( 'No partners found.', 'partner-directory' ),
			'not_found_in_trash' => __( 'No partners found in Trash.', 'partner-directory' ),
			'all_items'          => __( 'All Partners', 'partner-directory' ),
			'menu_name'          => __( 'Partners', 'partner-directory' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => $labels,
				'public'          => true,
				'has_archive'     => false,
				'show_in_rest'    => true,
				// Default admin screens are replaced by the Admin component's
				// custom page, so neither the menu item nor the edit/list
				// screens are registered.
				'show_ui'         => false,
				'show_in_menu'    => false,
				'supports'        => array( 'title', 'thumbnail' ),
				'rewrite'         => array( 'slug' => 'partners' ),
				// Custom capability set so partner access is independent of
				// regular posts. `map_meta_cap` resolves the per-object meta
				// caps; capabilities are granted by the Roles component.
				'capability_type' => array( 'partner', 'partners' ),
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Register the `partner_category` taxonomy.
	 */
	private function register_taxonomy(): void {
		$labels = array(
			'name'          => __( 'Partner Categories', 'partner-directory' ),
			'singular_name' => __( 'Partner Category', 'partner-directory' ),
			'search_items'  => __( 'Search Categories', 'partner-directory' ),
			'all_items'     => __( 'All Categories', 'partner-directory' ),
			'edit_item'     => __( 'Edit Category', 'partner-directory' ),
			'update_item'   => __( 'Update Category', 'partner-directory' ),
			'add_new_item'  => __( 'Add New Category', 'partner-directory' ),
			'new_item_name' => __( 'New Category Name', 'partner-directory' ),
			'menu_name'     => __( 'Categories', 'partner-directory' ),
		);

		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => $labels,
				'public'            => true,
				'hierarchical'      => true,
				'show_admin_column' => false,
				'show_in_rest'      => true,
				// Term management happens through the partner admin page; the
				// default term editor and menu item are suppressed.
				'show_ui'           => false,
				'show_in_menu'      => false,
				'rewrite'           => array( 'slug' => 'partner-category' ),
				// Custom capabilities, granted by the Roles component.
				'capabilities'      => array(
					'manage_terms' => 'manage_partner_categories',
					'edit_terms'   => 'edit_partner_categories',
					'delete_terms' => 'delete_partner_categories',
					'assign_terms' => 'assign_partner_categories',
				),
			)
		);
	}
}
