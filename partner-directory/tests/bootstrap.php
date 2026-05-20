<?php
/**
 * PHPUnit bootstrap for the Partner Directory plugin.
 *
 * Loads the WordPress test suite installed by bin/install-wp-tests.sh,
 * registers the plugin so it is active during tests, and runs the activation
 * routine so custom roles and capabilities exist.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// Forward the PHPUnit Polyfills path to the WP test suite.
$_polyfills_path = getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
if ( false !== $_polyfills_path ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $_polyfills_path );
}

if ( ! file_exists( "{$_tests_dir}/includes/functions.php" ) ) {
	echo "Could not find {$_tests_dir}/includes/functions.php." . PHP_EOL;
	echo 'Have you run bin/install-wp-tests.sh ?' . PHP_EOL;
	exit( 1 );
}

require_once "{$_tests_dir}/includes/functions.php";

/**
 * Load the plugin into the test environment.
 */
function _partner_directory_load_plugin(): void {
	require dirname( __DIR__ ) . '/partner-directory.php';
}
tests_add_filter( 'muplugins_loaded', '_partner_directory_load_plugin' );

require "{$_tests_dir}/includes/bootstrap.php";

// The WordPress test suite installs the database in a separate process, so the
// plugin's activation hook never fires. Create the custom role and
// capabilities here, once, before the suite runs, so the role tests have a
// realistic environment.
\Partner_Directory\Roles::add();
