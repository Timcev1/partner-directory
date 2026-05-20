<?php
/**
 * Plugin Name:       Partner Directory
 * Plugin URI:        https://example.com/partner-directory
 * Description:       Manage and display a directory of partner organizations via a custom post type, a Gutenberg block, and a REST API endpoint.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Partner Directory Contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       partner-directory
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PARTNER_DIRECTORY_VERSION', '1.1.0' );
define( 'PARTNER_DIRECTORY_FILE', __FILE__ );
define( 'PARTNER_DIRECTORY_PATH', plugin_dir_path( __FILE__ ) );
define( 'PARTNER_DIRECTORY_URL', plugin_dir_url( __FILE__ ) );

require_once PARTNER_DIRECTORY_PATH . 'includes/class-plugin.php';
require_once PARTNER_DIRECTORY_PATH . 'includes/class-cpt.php';
require_once PARTNER_DIRECTORY_PATH . 'includes/class-roles.php';
require_once PARTNER_DIRECTORY_PATH . 'includes/class-meta.php';
require_once PARTNER_DIRECTORY_PATH . 'includes/class-admin.php';
require_once PARTNER_DIRECTORY_PATH . 'includes/class-renderer.php';
require_once PARTNER_DIRECTORY_PATH . 'includes/class-block.php';
require_once PARTNER_DIRECTORY_PATH . 'includes/class-rest.php';

register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

// Boot the plugin once all other plugins are loaded.
add_action( 'plugins_loaded', array( Plugin::class, 'init' ) );
