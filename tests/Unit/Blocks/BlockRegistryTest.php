<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Blocks;

use ARGE\Blocks\BlockRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the pure block registry (Slice D2).
 *
 * @covers \ARGE\Blocks\BlockRegistry
 */
final class BlockRegistryTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		BlockRegistry::instance()->reset();
	}

	/** Minimal valid args. */
	private function args( array $overrides = [] ): array {
		return array_merge(
			[
				'name'            => 'testimonial',
				'title'           => 'Testimonial',
				'render_template' => 'blocks/testimonial.php',
			],
			$overrides
		);
	}

	// ── Name sanitization / namespacing ──────────────────────────────────────

	public function test_sanitize_name_lowercases_and_hyphenates(): void {
		$this->assertSame( 'my-block', BlockRegistry::sanitizeName( '  My Block  ' ) );
		$this->assertSame( 'my-block', BlockRegistry::sanitizeName( 'my_block' ) );
	}

	public function test_sanitize_name_drops_illegal_characters_but_keeps_namespace(): void {
		$this->assertSame( 'theme/hero', BlockRegistry::sanitizeName( 'Theme/He<>ro!' ) );
		$this->assertSame( 'hero', BlockRegistry::sanitizeName( '--hero--' ) );
		$this->assertSame( '', BlockRegistry::sanitizeName( '///' ) );
	}

	public function test_qualify_name_adds_the_default_namespace_only_when_missing(): void {
		$this->assertSame( 'arge/testimonial', BlockRegistry::qualifyName( 'testimonial' ) );
		$this->assertSame( 'acme/testimonial', BlockRegistry::qualifyName( 'acme/testimonial' ) );
		$this->assertSame( '', BlockRegistry::qualifyName( '!!!' ) );
	}

	// ── Defaults ─────────────────────────────────────────────────────────────

	public function test_normalize_applies_defaults(): void {
		$block = BlockRegistry::normalize( $this->args() );

		$this->assertSame( 'arge/testimonial', $block['name'] );
		$this->assertSame( 'Testimonial', $block['title'] );
		$this->assertSame( BlockRegistry::DEFAULT_CATEGORY, $block['category'] );
		$this->assertSame( BlockRegistry::DEFAULT_ICON, $block['icon'] );
		$this->assertSame( BlockRegistry::DEFAULT_MODE, $block['mode'] );
		$this->assertSame( [], $block['keywords'] );
		$this->assertSame( [], $block['post_types'] );
		$this->assertNull( $block['render_callback'] );
	}

	public function test_normalize_forces_html_support_off_so_no_markup_is_serialized(): void {
		$args             = $this->args();
		$args['supports'] = [
			'html'  => true,
			'align' => false,
		];

		$block = BlockRegistry::normalize( $args );

		$this->assertFalse( $block['supports']['html'] );
		// Caller-supplied values other than `html` are respected.
		$this->assertFalse( $block['supports']['align'] );
	}

	public function test_normalize_falls_back_to_the_default_mode_for_an_unknown_mode(): void {
		$block = BlockRegistry::normalize( $this->args( [ 'mode' => 'nonsense' ] ) );

		$this->assertSame( BlockRegistry::DEFAULT_MODE, $block['mode'] );
	}

	public function test_normalize_coerces_keywords_and_post_types_to_unique_string_lists(): void {
		$block = BlockRegistry::normalize(
			$this->args(
				[
					'keywords'   => [ 'quote', 'quote', '', 'review', 5 ],
					'post_types' => 'page',
				]
			)
		);

		$this->assertSame( [ 'quote', 'review' ], $block['keywords'] );
		$this->assertSame( [ 'page' ], $block['post_types'] );
	}

	// ── Invalid args rejected ────────────────────────────────────────────────

	public function test_normalize_rejects_a_missing_name(): void {
		$this->expectException( InvalidArgumentException::class );
		BlockRegistry::normalize(
            [
				'title' => 'X',
				'render_template' => 'a.php',
			] 
            );
	}

	public function test_normalize_rejects_a_missing_title(): void {
		$this->expectException( InvalidArgumentException::class );
		BlockRegistry::normalize(
            [
				'name' => 'x',
				'render_template' => 'a.php',
			] 
            );
	}

	public function test_normalize_rejects_a_block_with_no_render_target(): void {
		$this->expectException( InvalidArgumentException::class );
		BlockRegistry::normalize(
            [
				'name' => 'x',
				'title' => 'X',
			] 
            );
	}

	public function test_normalize_rejects_a_non_callable_render_callback(): void {
		$this->expectException( InvalidArgumentException::class );
		BlockRegistry::normalize(
            [
				'name' => 'x',
				'title' => 'X',
				'render_callback' => 'not_a_real_function_xyz',
			] 
            );
	}

	public function test_normalize_rejects_a_non_callable_enqueue_assets(): void {
		$this->expectException( InvalidArgumentException::class );
		BlockRegistry::normalize( $this->args( [ 'enqueue_assets' => 'not_a_real_function_xyz' ] ) );
	}

	// ── render_template vs render_callback resolution ────────────────────────

	public function test_render_target_prefers_the_callback_when_both_are_given(): void {
		$block = BlockRegistry::normalize(
			$this->args( [ 'render_callback' => static fn (): string => 'x' ] )
		);

		$this->assertSame( 'callback', BlockRegistry::renderTarget( $block ) );
	}

	public function test_render_target_is_template_when_only_a_template_is_given(): void {
		$this->assertSame( 'template', BlockRegistry::renderTarget( BlockRegistry::normalize( $this->args() ) ) );
	}

	public function test_render_target_is_none_for_a_block_with_neither(): void {
		$this->assertSame(
			'none',
			BlockRegistry::renderTarget(
                [
					'render_callback' => null,
					'render_template' => '',
				] 
                )
		);
	}

	// ── Registry add/get/all ─────────────────────────────────────────────────

	public function test_add_and_get_round_trip_by_qualified_or_short_name(): void {
		$registry = BlockRegistry::instance();
		$registry->add( $this->args() );

		$this->assertNotNull( $registry->get( 'arge/testimonial' ) );
		$this->assertNotNull( $registry->get( 'testimonial' ) );
		$this->assertNull( $registry->get( 'arge/nope' ) );
	}

	public function test_re_registering_the_same_name_overwrites_rather_than_duplicating(): void {
		$registry = BlockRegistry::instance();
		$registry->add( $this->args() );
		$registry->add( $this->args( [ 'title' => 'Testimonial v2' ] ) );

		$this->assertCount( 1, $registry->all() );
		$this->assertSame( 'Testimonial v2', $registry->get( 'arge/testimonial' )['title'] );
	}

	public function test_next_post_id_is_block_prefixed_and_unique_per_call(): void {
		$registry = BlockRegistry::instance();

		$a = $registry->nextPostId( 'arge/testimonial' );
		$b = $registry->nextPostId( 'arge/testimonial' );

		$this->assertStringStartsWith( BlockRegistry::POST_ID_PREFIX, $a );
		// Two instances of one block on a page must not share ACF's value cache.
		$this->assertNotSame( $a, $b );
	}

	public function test_ensure_block_id_prefix(): void {
		$this->assertSame( 'block_abc', BlockRegistry::ensureBlockIdPrefix( 'abc' ) );
		$this->assertSame( 'block_abc', BlockRegistry::ensureBlockIdPrefix( 'block_abc' ) );
		$this->assertSame( '', BlockRegistry::ensureBlockIdPrefix( '  ' ) );
	}

	// ── Attribute ↔ field mapping ────────────────────────────────────────────

	public function test_attributes_schema_declares_data_mode_and_align(): void {
		$args          = $this->args();
		$args['mode']  = 'edit';
		$args['align'] = 'wide';

		$block  = BlockRegistry::normalize( $args );
		$schema = BlockRegistry::attributesSchema( $block );

		$this->assertSame( 'object', $schema['data']['type'] );
		$this->assertSame( [], $schema['data']['default'] );
		$this->assertSame( 'edit', $schema['mode']['default'] );
		$this->assertSame( 'wide', $schema['align']['default'] );
	}

	public function test_data_from_attributes_returns_the_flat_meta_map(): void {
		$data = BlockRegistry::dataFromAttributes(
			[
				'data' => [
					'heading'  => 'Hi',
					'_heading' => 'field_abc',
				],
			]
		);

		$this->assertSame(
            [
				'heading' => 'Hi',
				'_heading' => 'field_abc',
			],
			$data 
            );
	}

	public function test_data_from_attributes_is_empty_when_absent_or_malformed(): void {
		$this->assertSame( [], BlockRegistry::dataFromAttributes( [] ) );
		$this->assertSame( [], BlockRegistry::dataFromAttributes( [ 'data' => 'nope' ] ) );
		// A list (integer keys) is not an ACF meta map — dropped, never loaded.
		$this->assertSame( [], BlockRegistry::dataFromAttributes( [ 'data' => [ 'a', 'b' ] ] ) );
	}

	public function test_is_field_keyed_detects_a_raw_form_post(): void {
		$this->assertTrue( BlockRegistry::isFieldKeyed( [ 'field_abc' => 'Hi' ] ) );
		$this->assertFalse( BlockRegistry::isFieldKeyed( [ 'heading' => 'Hi' ] ) );
		$this->assertFalse( BlockRegistry::isFieldKeyed( [] ) );
	}

	public function test_block_context_exposes_the_acf_pro_template_contract(): void {
		$block   = BlockRegistry::normalize( $this->args( [ 'mode' => 'preview' ] ) );
		$context = BlockRegistry::blockContext(
			$block,
			[
				'data'      => [
					'heading' => 'Hi',
					'_heading' => 'field_abc',
				],
				'mode'      => 'edit',
				'align'     => 'full',
				'className' => 'is-fancy',
				'anchor'    => 'top',
			],
			'block_deadbeef',
			true
		);

		$this->assertSame( 'block_deadbeef', $context['id'] );
		$this->assertSame( 'arge/testimonial', $context['name'] );
		$this->assertSame(
            [
				'heading' => 'Hi',
				'_heading' => 'field_abc',
			],
			$context['data'] 
            );
		$this->assertSame( 'edit', $context['mode'] );
		$this->assertSame( 'full', $context['align'] );
		$this->assertSame( 'is-fancy', $context['className'] );
		$this->assertSame( 'top', $context['anchor'] );
		$this->assertTrue( $context['is_preview'] );
	}

	public function test_block_context_falls_back_to_the_registered_mode(): void {
		$block   = BlockRegistry::normalize( $this->args( [ 'mode' => 'auto' ] ) );
		$context = BlockRegistry::blockContext( $block, [ 'mode' => 'bogus' ], 'block_1', false );

		$this->assertSame( 'auto', $context['mode'] );
		$this->assertSame( [], $context['data'] );
		$this->assertFalse( $context['is_preview'] );
	}
}
