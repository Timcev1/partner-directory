<?php
/**
 * Script dependency manifest for the Partner Directory block editor script.
 *
 * `register_block_type()` automatically loads this file alongside `index.js`.
 * It is declared by hand because the block ships as plain ES5 (no JSX, no
 * build step), so there is no bundler to generate it. Keeping the block
 * build-free means the plugin runs straight from a clean clone.
 *
 * @package PartnerDirectory
 */

return array(
	'dependencies' => array(
		'wp-blocks',
		'wp-element',
		'wp-block-editor',
		'wp-components',
		'wp-data',
		'wp-i18n',
		'wp-server-side-render',
	),
	'version'      => '1.1.0',
);
