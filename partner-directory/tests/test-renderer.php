<?php
/**
 * Tests for the shared front-end renderer.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory\Tests;

use Partner_Directory\CPT;
use Partner_Directory\Renderer;

/**
 * @covers \Partner_Directory\Renderer
 */
class Test_Renderer extends \WP_UnitTestCase {

	private function create_partner( string $title ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => CPT::POST_TYPE,
				'post_title'  => $title,
				'post_status' => 'publish',
			)
		);
	}

	public function test_empty_state_is_rendered_when_there_are_no_partners(): void {
		$html = Renderer::render_grid();

		$this->assertStringContainsString( 'partner-directory__empty', $html );
	}

	public function test_partner_card_is_rendered(): void {
		$this->create_partner( 'Globex' );

		$html = Renderer::render_grid();

		$this->assertStringContainsString( 'partner-card', $html );
		$this->assertStringContainsString( 'Globex', $html );
	}

	public function test_column_count_is_clamped_to_the_maximum(): void {
		$this->create_partner( 'Acme' );

		$html = Renderer::render_grid( array( 'columns' => 999 ) );

		$this->assertStringContainsString( 'partner-directory--cols-6', $html );
	}

	public function test_partner_name_is_escaped(): void {
		$this->create_partner( '<script>alert(1)</script>' );

		$html = Renderer::render_grid();

		// The raw script tag must never reach the output unescaped.
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
	}

	public function test_filter_bar_is_rendered_when_enabled(): void {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => CPT::TAXONOMY,
				'name'     => 'Education',
			)
		);
		$partner = $this->create_partner( 'Schoolhouse' );
		wp_set_object_terms( $partner, array( $term_id ), CPT::TAXONOMY );

		$html = Renderer::render_grid( array( 'show_filter' => true ) );

		$this->assertStringContainsString( 'partner-filter', $html );
		$this->assertStringContainsString( 'Education', $html );
	}

	public function test_filter_bar_is_absent_by_default(): void {
		$this->create_partner( 'Acme' );

		$html = Renderer::render_grid();

		$this->assertStringNotContainsString( 'partner-filter', $html );
	}
}
