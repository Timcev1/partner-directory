<?php
/**
 * Shared front-end renderer for partner listings.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Produces the HTML for a partner grid.
 *
 * Kept separate from the block so the markup has a single source of truth.
 * If a shortcode or widget is added later it can call the same method and
 * the output stays consistent.
 *
 * Every method here returns an escaped string; callers can echo the result
 * directly.
 */
class Renderer {

	private const MAX_COLUMNS = 6;

	/**
	 * Query-string parameter used by the visitor-facing category filter.
	 *
	 * A plugin-specific name is used (rather than the taxonomy's own
	 * `partner_category` query var) so the filter never collides with
	 * WordPress' taxonomy-archive routing on the page it is embedded in.
	 */
	public const FILTER_PARAM = 'partner_filter';

	/**
	 * Render a grid of partners.
	 *
	 * @param array{category?:string,columns?:int,limit?:int,show_filter?:bool} $atts Display options.
	 * @return string Escaped HTML.
	 */
	public static function render_grid( array $atts = array() ): string {
		$category    = isset( $atts['category'] ) ? sanitize_title( (string) $atts['category'] ) : '';
		$columns     = isset( $atts['columns'] ) ? (int) $atts['columns'] : 3;
		$columns     = max( 1, min( self::MAX_COLUMNS, $columns ) );
		$limit       = isset( $atts['limit'] ) ? (int) $atts['limit'] : 24;
		$limit       = max( 1, min( 100, $limit ) );
		$show_filter = ! empty( $atts['show_filter'] );

		$filter_bar = '';
		if ( $show_filter ) {
			// A visitor-selected category from the query string overrides the
			// category configured on the block. Read-only navigation of public
			// data, so no nonce is required; the value is sanitised below.
			$requested = isset( $_GET[ self::FILTER_PARAM ] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? sanitize_title( wp_unslash( (string) $_GET[ self::FILTER_PARAM ] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: '';
			if ( '' !== $requested ) {
				$category = $requested;
			}
			$filter_bar = self::render_filter_bar( $category );
		}

		$query = self::query( $category, $limit );

		if ( ! $query->have_posts() ) {
			return $filter_bar
				. '<p class="partner-directory__empty">'
				. esc_html__( 'No partners to display yet.', 'partner-directory' )
				. '</p>';
		}

		$items = '';
		foreach ( $query->posts as $post ) {
			$items .= self::render_card( $post );
		}

		return $filter_bar . sprintf(
			'<ul class="partner-directory partner-directory--cols-%1$d">%2$s</ul>',
			$columns,
			$items
		);
	}

	/**
	 * Render the visitor-facing category filter bar.
	 *
	 * Each option is a plain link that reloads the current page with the
	 * filter query parameter set, so the filter works without JavaScript.
	 *
	 * @param string $active Currently active category slug ('' = all).
	 * @return string Escaped HTML.
	 */
	private static function render_filter_bar( string $active ): string {
		$terms = get_terms(
			array(
				'taxonomy'   => CPT::TAXONOMY,
				'hide_empty' => true,
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return '';
		}

		$base  = remove_query_arg( self::FILTER_PARAM );
		$links = sprintf(
			'<li><a class="partner-filter__link%1$s" href="%2$s">%3$s</a></li>',
			'' === $active ? ' is-active' : '',
			esc_url( $base ),
			esc_html__( 'All', 'partner-directory' )
		);

		foreach ( $terms as $term ) {
			$links .= sprintf(
				'<li><a class="partner-filter__link%1$s" href="%2$s">%3$s</a></li>',
				$active === $term->slug ? ' is-active' : '',
				esc_url( add_query_arg( self::FILTER_PARAM, $term->slug, $base ) ),
				esc_html( $term->name )
			);
		}

		return '<ul class="partner-filter" aria-label="'
			. esc_attr__( 'Filter partners by category', 'partner-directory' )
			. '">' . $links . '</ul>';
	}

	/**
	 * Build the WP_Query for published partners.
	 *
	 * @param string $category Optional category slug filter.
	 * @param int    $limit    Maximum number of partners.
	 */
	private static function query( string $category, int $limit ): \WP_Query {
		$args = array(
			'post_type'      => CPT::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);

		if ( '' !== $category ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- intentional, user-facing filter.
				array(
					'taxonomy' => CPT::TAXONOMY,
					'field'    => 'slug',
					'terms'    => $category,
				),
			);
		}

		return new \WP_Query( $args );
	}

	/**
	 * Render a single partner card.
	 *
	 * @param \WP_Post $post Partner post.
	 * @return string Escaped HTML.
	 */
	private static function render_card( \WP_Post $post ): string {
		$name    = get_the_title( $post );
		$website = (string) get_post_meta( $post->ID, Meta::META_WEBSITE, true );
		$alt     = Meta::resolve_logo_alt( $post );

		$logo = get_the_post_thumbnail(
			$post,
			'medium',
			array(
				'class'   => 'partner-card__logo',
				'loading' => 'lazy',
				'alt'     => $alt,
			)
		);

		$inner  = '' !== $logo ? $logo : '<span class="partner-card__logo partner-card__logo--placeholder" aria-hidden="true"></span>';
		$inner .= '<span class="partner-card__name">' . esc_html( $name ) . '</span>';

		if ( '' !== $website ) {
			$body = sprintf(
				'<a class="partner-card__link" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text">%3$s</span></a>',
				esc_url( $website ),
				$inner,
				/* translators: %s: partner name. */
				esc_html( sprintf( __( 'Visit %s website', 'partner-directory' ), $name ) )
			);
		} else {
			$body = '<div class="partner-card__link partner-card__link--static">' . $inner . '</div>';
		}

		return '<li class="partner-card">' . $body . '</li>';
	}
}
