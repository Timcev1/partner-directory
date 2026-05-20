<?php
/**
 * Plugin bootstrap.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the plugin components together and handles activation lifecycle.
 *
 * Each feature lives in its own class with a single responsibility; this
 * class is the only place that knows about all of them, which keeps the
 * components decoupled and individually testable.
 */
final class Plugin {

	/**
	 * Default category terms seeded on activation. Mirrors the spec's example
	 * categories so the dropdown is never empty for a fresh install.
	 *
	 * @return string[]
	 */
	private static function default_categories(): array {
		return array( 'Education', 'Nonprofit', 'Corporate' );
	}

	/**
	 * Instantiate every component and register its hooks.
	 */
	public static function init(): void {
		( new CPT() )->register_hooks();
		( new Meta() )->register_hooks();
		( new Admin() )->register_hooks();
		( new Block() )->register_hooks();
		( new REST() )->register_hooks();
	}

	/**
	 * Runs on activation.
	 *
	 * The post type and taxonomy must be registered before flushing rewrite
	 * rules, otherwise the `partners` permalink structure will 404 until the
	 * next manual permalink save. Custom roles and capabilities are written
	 * here so an administrator can manage partners immediately, and the
	 * sample category terms are inserted so the modal dropdown is populated
	 * out of the box.
	 */
	public static function activate(): void {
		( new CPT() )->register();
		Roles::add();
		self::seed_categories();
		flush_rewrite_rules();
	}

	/**
	 * Insert the default partner categories. Existing terms with matching
	 * names are left alone, so re-activating the plugin never duplicates them.
	 */
	private static function seed_categories(): void {
		foreach ( self::default_categories() as $name ) {
			if ( ! term_exists( $name, CPT::TAXONOMY ) ) {
				wp_insert_term( $name, CPT::TAXONOMY );
			}
		}
	}

	/**
	 * Runs on deactivation. Clears the rewrite rules added for the CPT.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
