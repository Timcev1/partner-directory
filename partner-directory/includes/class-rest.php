<?php
/**
 * Custom REST API endpoint for partner data.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes `GET /wp-json/custom/v1/partners`.
 *
 * Design notes:
 * - Read access is public. Partner directories are public marketing data, and
 *   the endpoint only ever returns published posts via a fixed query shape, so
 *   there is no row the visitor could not already see on the site. Write
 *   access is intentionally not exposed here.
	 * - Responses are cached in a transient. The cache key embeds a version
	 *   counter that is bumped whenever partner posts, website URLs, logos or
	 *   categories change, so edits are reflected immediately without scanning
	 *   the options table for keys.
	 * - A lightweight per-IP rate limit protects the public endpoint from being
	 *   hammered. It is best-effort and non-atomic, not a security boundary.
 */
class REST {

	public const REST_NAMESPACE = 'custom/v1';

	private const CACHE_TTL         = 5 * MINUTE_IN_SECONDS;
	private const CACHE_VERSION_OPT = 'partner_directory_cache_version';
	private const RATE_LIMIT_MAX    = 60;
	private const RATE_LIMIT_WINDOW = MINUTE_IN_SECONDS;

	/**
	 * Register WordPress hooks.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'save_post_' . CPT::POST_TYPE, array( $this, 'bump_cache_version' ) );
		add_action( 'deleted_post', array( $this, 'on_deleted_post' ), 10, 2 );
		add_action( 'added_post_meta', array( $this, 'on_post_meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_post_meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'on_post_meta_changed' ), 10, 3 );
		add_action( 'set_object_terms', array( $this, 'on_object_terms_changed' ), 10, 4 );
		add_action( 'edited_terms', array( $this, 'on_term_changed' ), 10, 3 );
		add_action( 'delete_term', array( $this, 'on_term_changed' ), 10, 3 );
	}

	/**
	 * Register the `/partners` route.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/partners',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_partners' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'args'                => array(
					'category' => array(
						'description'       => __( 'Filter by partner category slug.', 'partner-directory' ),
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_title',
					),
					'page'     => array(
						'description'       => __( 'Page of results to return.', 'partner-directory' ),
						'type'              => 'integer',
						'required'          => false,
						'default'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => static function ( $value ): bool {
							return is_numeric( $value ) && (int) $value >= 1;
						},
					),
					'per_page' => array(
						'description'       => __( 'Number of partners per page (1-100).', 'partner-directory' ),
						'type'              => 'integer',
						'required'          => false,
						'default'           => 20,
						'sanitize_callback' => 'absint',
						'validate_callback' => static function ( $value ): bool {
							$value = (int) $value;
							return $value >= 1 && $value <= 100;
						},
					),
				),
			)
		);
	}

	/**
	 * Permission gate for the endpoint.
	 *
	 * Read access is public by default — partner directories are public
	 * marketing data. Deployments that need the data gated can return false
	 * (or a capability check) via the `partner_directory_rest_read_permission`
	 * filter without touching plugin code.
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return (bool) apply_filters( 'partner_directory_rest_read_permission', true );
	}

	/**
	 * Handle a request for partner data.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_partners( \WP_REST_Request $request ) {
		if ( ! $this->within_rate_limit() ) {
			return new \WP_Error(
				'partner_directory_rate_limited',
				__( 'Too many requests. Please slow down and try again shortly.', 'partner-directory' ),
				array( 'status' => 429 )
			);
		}

		$category = (string) $request->get_param( 'category' );
		$page     = (int) $request->get_param( 'page' );
		$per_page = (int) $request->get_param( 'per_page' );

		$cache_key = $this->cache_key( $category, $page, $per_page );
		$payload   = get_transient( $cache_key );

		if ( false === $payload ) {
			$payload = $this->build_payload( $category, $page, $per_page );
			set_transient( $cache_key, $payload, self::CACHE_TTL );
		}

		$response    = new \WP_REST_Response( $payload['items'], 200 );
		$total       = (int) $payload['total'];
		$total_pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;

		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) $total_pages );
		$response->header( 'Cache-Control', 'public, max-age=' . self::CACHE_TTL );

		return $response;
	}

	/**
	 * Query partners and shape them into a serialisable payload.
	 *
	 * @param string $category Category slug filter (may be empty).
	 * @param int    $page     Requested page.
	 * @param int    $per_page Results per page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	private function build_payload( string $category, int $page, int $per_page ): array {
		$args = array(
			'post_type'      => CPT::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'title',
			'order'          => 'ASC',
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

		$query = new \WP_Query( $args );
		$items = array();

		foreach ( $query->posts as $post ) {
			$items[] = $this->prepare_partner( $post );
		}

		return array(
			'items' => $items,
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Convert a partner post into the public response shape.
	 *
	 * @param \WP_Post $post Partner post.
	 * @return array<string,mixed>
	 */
	private function prepare_partner( \WP_Post $post ): array {
		$logo_id    = get_post_thumbnail_id( $post );
		$logo_url   = $logo_id ? wp_get_attachment_image_url( (int) $logo_id, 'medium' ) : false;
		$categories = array();

		$terms = get_the_terms( $post, CPT::TAXONOMY );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$categories[] = array(
					'slug' => $term->slug,
					'name' => $term->name,
				);
			}
		}

		return array(
			'id'          => $post->ID,
			'name'        => get_the_title( $post ),
			'website'     => (string) get_post_meta( $post->ID, Meta::META_WEBSITE, true ),
			'logo'        => $logo_url ? $logo_url : null,
			// Always a string so consumers don't need to null-check before
			// piping it into an alt attribute. Empty only if there is no logo
			// to describe and no title to fall back to.
			'logo_alt'    => $logo_url ? Meta::resolve_logo_alt( $post ) : '',
			'description' => wp_strip_all_tags( get_the_excerpt( $post ) ),
			'categories'  => $categories,
		);
	}

	/**
	 * Build a cache key that is invalidated whenever partner data changes.
	 *
	 * @param string $category Category filter.
	 * @param int    $page     Page number.
	 * @param int    $per_page Results per page.
	 */
	private function cache_key( string $category, int $page, int $per_page ): string {
		$version = (int) get_option( self::CACHE_VERSION_OPT, 1 );
		$hash    = md5( (string) wp_json_encode( array( $version, $category, $page, $per_page ) ) );

		return 'partner_directory_rest_' . $hash;
	}

	/**
	 * Invalidate every cached response by advancing the version counter.
	 *
	 * Stale transients are not deleted explicitly; they simply stop being
	 * referenced and expire on their own TTL.
	 */
	public function bump_cache_version(): void {
		$version = (int) get_option( self::CACHE_VERSION_OPT, 1 );
		update_option( self::CACHE_VERSION_OPT, $version + 1, false );
	}

	/**
	 * Invalidate the cache when a partner is permanently deleted.
	 *
	 * `deleted_post` fires for every post type, so the type is checked here to
	 * avoid pointless cache churn on unrelated content.
	 *
	 * @param int           $post_id Deleted post ID.
	 * @param \WP_Post|null $post    Deleted post object.
	 */
	public function on_deleted_post( int $post_id, $post = null ): void {
		if ( $post instanceof \WP_Post && CPT::POST_TYPE === $post->post_type ) {
			$this->bump_cache_version();
		}
	}

	/**
	 * Invalidate the cache when partner-specific response meta changes.
	 *
	 * @param mixed  $meta_id  Meta row ID, or IDs when deleting.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	public function on_post_meta_changed( $meta_id, int $post_id, string $meta_key ): void {
		unset( $meta_id );

		if (
			CPT::POST_TYPE === get_post_type( $post_id )
			&& in_array( $meta_key, array( Meta::META_WEBSITE, Meta::META_LOGO_ALT, '_thumbnail_id' ), true )
		) {
			$this->bump_cache_version();
		}
	}

	/**
	 * Invalidate the cache when a partner's category assignments change.
	 *
	 * @param int    $object_id Object ID.
	 * @param mixed  $terms     Assigned terms.
	 * @param int[]  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy name.
	 */
	public function on_object_terms_changed( int $object_id, $terms, array $tt_ids, string $taxonomy ): void {
		unset( $terms, $tt_ids );

		if ( CPT::TAXONOMY === $taxonomy && CPT::POST_TYPE === get_post_type( $object_id ) ) {
			$this->bump_cache_version();
		}
	}

	/**
	 * Invalidate the cache when partner category names/slugs are edited or deleted.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy name.
	 */
	public function on_term_changed( int $term_id, int $tt_id, string $taxonomy ): void {
		unset( $term_id, $tt_id );

		if ( CPT::TAXONOMY === $taxonomy ) {
			$this->bump_cache_version();
		}
	}

	/**
	 * Best-effort per-IP rate limiter backed by a transient counter.
	 *
	 * The transient increment is intentionally lightweight and not atomic; for
	 * high-traffic or multi-server deployments this should be moved to a shared
	 * atomic store such as Redis or the edge layer.
	 *
	 * @return bool True if the request is allowed.
	 */
	private function within_rate_limit(): bool {
		$ip = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: 'unknown';

		$key  = 'partner_directory_rl_' . md5( $ip );
		$hits = (int) get_transient( $key );

		if ( $hits >= self::RATE_LIMIT_MAX ) {
			return false;
		}

		set_transient( $key, $hits + 1, self::RATE_LIMIT_WINDOW );
		return true;
	}
}
