<?php
/**
 * Server render for the `partner-directory/partners` block.
 *
 * Loaded by WordPress with these variables in scope:
 *
 * @var array    $attributes Block attributes (category, columns).
 * @var string   $content    Inner block content (unused; block has no inner blocks).
 * @var WP_Block $block      Block instance.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$partner_directory_grid = \Partner_Directory\Renderer::render_grid(
	array(
		'category'    => isset( $attributes['category'] ) ? (string) $attributes['category'] : '',
		'columns'     => isset( $attributes['columns'] ) ? (int) $attributes['columns'] : 3,
		'show_filter' => ! empty( $attributes['showFilter'] ),
	)
);

// $partner_directory_grid is already fully escaped by the renderer, and
// get_block_wrapper_attributes() returns safe markup.
printf(
	'<div %1$s>%2$s</div>',
	get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	$partner_directory_grid // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
);
