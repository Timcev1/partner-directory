<?php
/**
 * Uninstall routine for the Partner Directory plugin.
 *
 * Runs only when the plugin is deleted from the WordPress admin. It removes
 * the plugin's own options but deliberately leaves partner posts, categories
 * and uploaded logos in place — that is user content, and silently destroying
 * it on uninstall would be surprising and unrecoverable.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'partner_directory_cache_version' );

// Remove the custom role and revoke the capabilities granted on activation.
require_once plugin_dir_path( __FILE__ ) . 'includes/class-roles.php';
\Partner_Directory\Roles::remove();
