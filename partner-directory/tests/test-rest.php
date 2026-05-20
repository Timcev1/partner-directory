<?php
/**
 * Tests for the custom REST endpoint: routing, filtering, validation,
 * pagination headers and cache invalidation.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory\Tests;

use Partner_Directory\CPT;

/**
 * @covers \Partner_Directory\REST
 */
class Test_REST extends \WP_UnitTestCase {

	private \WP_REST_Server $server;

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	private function create_partner( string $title = 'Partner', string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => CPT::POST_TYPE,
				'post_title'  => $title,
				'post_status' => $status,
			)
		);
	}

	public function test_route_is_registered(): void {
		$this->assertArrayHasKey( '/custom/v1/partners', $this->server->get_routes() );
	}

	public function test_returns_published_partners_only(): void {
		$this->create_partner( 'Published Co' );
		$this->create_partner( 'Draft Co', 'draft' );

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $data );
		$this->assertSame( 'Published Co', $data[0]['name'] );
	}

	public function test_response_item_has_expected_shape(): void {
		$this->create_partner( 'Shape Co' );

		$data = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) )->get_data();

		$this->assertArrayHasKey( 'id', $data[0] );
		$this->assertArrayHasKey( 'name', $data[0] );
		$this->assertArrayHasKey( 'website', $data[0] );
		$this->assertArrayHasKey( 'logo', $data[0] );
		$this->assertArrayHasKey( 'categories', $data[0] );
	}

	public function test_category_parameter_filters_results(): void {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => CPT::TAXONOMY,
				'name'     => 'Nonprofit',
			)
		);
		$slug = get_term( $term_id )->slug;

		$in = $this->create_partner( 'In Category' );
		$this->create_partner( 'Out Of Category' );
		wp_set_object_terms( $in, array( $term_id ), CPT::TAXONOMY );

		$request = new \WP_REST_Request( 'GET', '/custom/v1/partners' );
		$request->set_param( 'category', $slug );
		$data = rest_do_request( $request )->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( 'In Category', $data[0]['name'] );
	}

	public function test_per_page_out_of_range_is_rejected(): void {
		$request = new \WP_REST_Request( 'GET', '/custom/v1/partners' );
		$request->set_param( 'per_page', 9999 );

		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	public function test_pagination_headers_are_present(): void {
		$this->create_partner();

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) );
		$headers  = $response->get_headers();

		$this->assertArrayHasKey( 'X-WP-Total', $headers );
		$this->assertArrayHasKey( 'X-WP-TotalPages', $headers );
		$this->assertSame( '1', (string) $headers['X-WP-Total'] );
	}

	public function test_cache_is_invalidated_when_a_partner_is_added(): void {
		// First call caches an empty result set.
		$first = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) );
		$this->assertCount( 0, $first->get_data() );

		// Creating a partner fires save_post_partner -> cache version bump.
		$this->create_partner( 'Fresh Co' );

		$second = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) );
		$this->assertCount( 1, $second->get_data() );
	}

	public function test_cache_is_invalidated_when_partner_website_changes(): void {
		$post_id = $this->create_partner( 'Website Co' );

		$first = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) );
		$this->assertSame( '', $first->get_data()[0]['website'] );

		update_post_meta( $post_id, \Partner_Directory\Meta::META_WEBSITE, 'https://example.org' );

		$second = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) );
		$this->assertSame( 'https://example.org', $second->get_data()[0]['website'] );
	}

	public function test_cache_is_invalidated_when_partner_category_term_changes(): void {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => CPT::TAXONOMY,
				'name'     => 'Education',
			)
		);
		$post_id = $this->create_partner( 'Category Co' );
		wp_set_object_terms( $post_id, array( $term_id ), CPT::TAXONOMY );

		$first = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) );
		$this->assertSame( 'Education', $first->get_data()[0]['categories'][0]['name'] );

		wp_update_term( $term_id, CPT::TAXONOMY, array( 'name' => 'Schools' ) );

		$second = rest_do_request( new \WP_REST_Request( 'GET', '/custom/v1/partners' ) );
		$this->assertSame( 'Schools', $second->get_data()[0]['categories'][0]['name'] );
	}
}
