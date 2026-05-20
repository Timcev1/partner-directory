<?php
/**
 * Gutenberg block registration.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the `partner-directory/partners` block.
 *
 * The block is server-rendered: `block.json` points `render` at `render.php`,
 * so the saved post content stays empty and the partner grid is always built
 * from live data. The editor preview uses the core `ServerSideRender`
 * component, which reuses the exact same PHP renderer.
 */
class Block {

	/**
	 * Register WordPress hooks.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the block from its `block.json` metadata.
	 */
	public function register(): void {
		register_block_type( PARTNER_DIRECTORY_PATH . 'blocks/partners' );
	}
}
