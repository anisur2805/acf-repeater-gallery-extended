<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

use ARGE\Blocks\BlockLocation;
use ARGE\Blocks\BlockRegistry;
use ARGE\Blocks\Blocks;

/**
 * Integration coverage for the ACF Blocks framework (Slice D2).
 *
 * Asserts the five things that define the feature:
 *  1. `arge_register_block_type()` registers a real dynamic WP block
 *     (WP_Block_Type_Registry, with a render_callback and html support off);
 *  2. the `block` ACF location type is registered and a field group bound to a
 *     block resolves through `acf_get_field_groups( [ 'block' => … ] )` — and
 *     does NOT leak onto a post edit screen;
 *  3. rendering a block instance whose attributes carry saved field data makes
 *     `get_field( 'x' )` inside the render template return THOSE values (the
 *     whole point of the slice — see decisions/0013);
 *  4. a second instance on the same page gets its own values (no cross-instance
 *     bleed through ACF's value cache);
 *  5. an instance with no data renders empty, and any echoed attribute is escaped.
 *
 * Written for wp-env; Docker was unavailable in the slice environment, so these
 * have NOT been executed. `composer run test:integration` inside `npx wp-env`.
 */
class BlocksTest extends \WP_UnitTestCase {

	private const BLOCK_NAME = 'arge/test-testimonial';
	private const GROUP_KEY  = 'group_arge_block_test';
	private const FIELD_KEY  = 'field_arge_block_quote';
	private const FIELD_NAME = 'arge_test_quote';

	/** Absolute path of the render template written in set_up(). */
	private string $template = '';

	public function set_up(): void {
		parent::set_up();

		BlockRegistry::instance()->reset();

		$this->template = get_temp_dir() . 'arge-test-testimonial.php';
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture on the local filesystem; WP_Filesystem is not bootstrapped in the test suite.
			$this->template,
			'<?php /* Test render template — mirrors the documented contract. */ ?>' . "\n"
			. '<blockquote class="arge-test" data-mode="<?php echo esc_attr( $block[\'mode\'] ); ?>">'
			. '<?php echo esc_html( (string) get_field( \'' . self::FIELD_NAME . '\' ) ); ?>'
			. '</blockquote>'
		);

		arge_register_block_type(
			[
				'name'            => 'test-testimonial',
				'title'           => 'ARGE Test Testimonial',
				'category'        => 'widgets',
				'render_template' => $this->template,
			]
		);

		acf_add_local_field_group(
			[
				'key'      => self::GROUP_KEY,
				'title'    => 'ARGE Block Fields',
				'fields'   => [
					[
						'key'   => self::FIELD_KEY,
						'label' => 'Quote',
						'name'  => self::FIELD_NAME,
						'type'  => 'text',
					],
				],
				'location' => [
					[
						[
							'param'    => BlockLocation::NAME,
							'operator' => '==',
							'value'    => self::BLOCK_NAME,
						],
					],
				],
			]
		);

		$blocks = new Blocks();
		$blocks->register_location_type();
		$blocks->register_blocks();
	}

	public function tear_down(): void {
		if ( '' !== $this->template && file_exists( $this->template ) ) {
			unlink( $this->template ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
		}

		\WP_Block_Type_Registry::get_instance()->unregister( self::BLOCK_NAME );
		acf_remove_local_field_group( self::GROUP_KEY );
		BlockRegistry::instance()->reset();

		parent::tear_down();
	}

	/** The saved `data` attribute an editor would produce for one instance. */
	private function data( string $quote ): array {
		return [
			self::FIELD_NAME         => $quote,
			'_' . self::FIELD_NAME   => self::FIELD_KEY,
		];
	}

	// ── 1. Registration ──────────────────────────────────────────────────────

	public function test_arge_register_block_type_registers_a_dynamic_block(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK_NAME );

		$this->assertNotNull( $type, 'The block should be in WP_Block_Type_Registry.' );
		$this->assertTrue( $type->is_dynamic(), 'The block must be server-rendered.' );
		$this->assertSame( 'ARGE Test Testimonial', $type->title );
		$this->assertSame( 'widgets', $type->category );
		$this->assertArrayHasKey( 'data', $type->attributes );
		$this->assertSame( 'object', $type->attributes['data']['type'] );
		// Dynamic block: no markup may be serialized into post content.
		$this->assertFalse( $type->supports['html'] );
	}

	public function test_registering_invalid_args_is_rejected_and_registers_nothing(): void {
		$before = count( BlockRegistry::instance()->all() );

		// No title and no render target.
		$this->setExpectedIncorrectUsage( 'arge_register_block_type' );
		$result = arge_register_block_type( [ 'name' => 'broken' ] );

		$this->assertFalse( $result );
		$this->assertCount( $before, BlockRegistry::instance()->all() );
	}

	// ── 2. Field group binding via the location rule ─────────────────────────

	public function test_block_location_type_is_registered(): void {
		$this->assertNotNull( acf_get_location_type( BlockLocation::NAME ) );
	}

	public function test_a_field_group_bound_to_the_block_resolves(): void {
		$groups = acf_get_field_groups( [ BlockLocation::NAME => self::BLOCK_NAME ] );
		$keys   = wp_list_pluck( $groups, 'key' );

		$this->assertContains( self::GROUP_KEY, $keys );
	}

	public function test_a_block_field_group_does_not_leak_onto_a_post_screen(): void {
		$post_id = self::factory()->post->create();
		$groups  = acf_get_field_groups( [ 'post_id' => $post_id ] );
		$keys    = wp_list_pluck( $groups, 'key' );

		$this->assertNotContains( self::GROUP_KEY, $keys );
	}

	public function test_a_block_field_group_does_not_resolve_for_another_block(): void {
		$groups = acf_get_field_groups( [ BlockLocation::NAME => 'arge/some-other-block' ] );
		$keys   = wp_list_pluck( $groups, 'key' );

		$this->assertNotContains( self::GROUP_KEY, $keys );
	}

	// ── 3. get_field() inside the template resolves to block attribute values ─

	public function test_render_resolves_get_field_to_the_block_attribute_values(): void {
		$html = render_block(
			[
				'blockName'    => self::BLOCK_NAME,
				'attrs'        => [ 'data' => $this->data( 'Values live in the attributes.' ) ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);

		$this->assertStringContainsString( 'Values live in the attributes.', $html );
		$this->assertStringContainsString( '<blockquote class="arge-test"', $html );
	}

	public function test_render_does_not_read_or_write_post_meta(): void {
		$post_id = self::factory()->post->create();
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );

		render_block(
			[
				'blockName'    => self::BLOCK_NAME,
				'attrs'        => [ 'data' => $this->data( 'From the block.' ) ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);

		wp_reset_postdata();

		// A block_* post_id has no ACF meta location, so nothing can be persisted.
		$this->assertSame( '', (string) get_post_meta( $post_id, self::FIELD_NAME, true ) );
		$this->assertSame( '', (string) get_post_meta( $post_id, '_' . self::FIELD_NAME, true ) );
	}

	// ── 4. No cross-instance bleed ───────────────────────────────────────────

	public function test_two_instances_on_one_page_keep_their_own_values(): void {
		$render = function ( string $quote ): string {
			return render_block(
				[
					'blockName'    => self::BLOCK_NAME,
					'attrs'        => [ 'data' => $this->data( $quote ) ],
					'innerBlocks'  => [],
					'innerHTML'    => '',
					'innerContent' => [],
				]
			);
		};

		$first  = $render( 'First instance.' );
		$second = $render( 'Second instance.' );

		$this->assertStringContainsString( 'First instance.', $first );
		$this->assertStringContainsString( 'Second instance.', $second );
		$this->assertStringNotContainsString( 'First instance.', $second );
	}

	// ── 5. Empty data + escaping ─────────────────────────────────────────────

	public function test_render_is_empty_when_the_block_has_no_data(): void {
		$html = render_block(
			[
				'blockName'    => self::BLOCK_NAME,
				'attrs'        => [],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);

		$this->assertStringContainsString( '<blockquote class="arge-test"', $html );
		// No field value → nothing between the tags.
		$this->assertStringContainsString( '></blockquote>', str_replace( ' ', '', $html ) );
	}

	public function test_attribute_values_echoed_by_the_template_are_escaped(): void {
		$data                     = $this->data( '<script>alert(1)</script>' );
		$html                     = render_block(
			[
				'blockName'    => self::BLOCK_NAME,
				'attrs'        => [
					'data' => $data,
					'mode' => '"><script>alert(2)</script>',
				],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	// ── Render-target boundary ───────────────────────────────────────────────

	public function test_an_unresolvable_render_template_renders_nothing_on_the_front_end(): void {
		BlockRegistry::instance()->reset();
		arge_register_block_type(
			[
				'name'            => 'test-missing-template',
				'title'           => 'Missing Template',
				'render_template' => '/definitely/not/a/file.php',
			]
		);

		$blocks = new Blocks();
		$html   = $blocks->render( 'arge/test-missing-template', [] );

		// Never include an unresolved path; never fatal.
		$this->assertSame( '', $html );
	}

	public function test_a_render_callback_receives_the_block_context_and_resolves_get_field(): void {
		BlockRegistry::instance()->reset();

		$seen = [];
		arge_register_block_type(
			[
				'name'            => 'test-callback',
				'title'           => 'Callback Block',
				'render_callback' => function ( $block, $content, $is_preview, $post_id ) use ( &$seen ): void {
					$seen = [
						'id'         => $block['id'],
						'post_id'    => $post_id,
						'is_preview' => $is_preview,
						'value'      => get_field( self::FIELD_NAME ),
					];
					echo '<p>' . esc_html( (string) get_field( self::FIELD_NAME ) ) . '</p>';
				},
			]
		);

		acf_add_local_field_group(
			[
				'key'      => 'group_arge_block_cb',
				'title'    => 'CB',
				'fields'   => [
					[
						'key'   => self::FIELD_KEY,
						'label' => 'Quote',
						'name'  => self::FIELD_NAME,
						'type'  => 'text',
					],
				],
				'location' => [
					[
						[
							'param'    => BlockLocation::NAME,
							'operator' => '==',
							'value'    => 'arge/test-callback',
						],
					],
				],
			]
		);

		$blocks = new Blocks();
		$html   = $blocks->render( 'arge/test-callback', [ 'data' => $this->data( 'Callback value.' ) ] );

		$this->assertStringContainsString( 'Callback value.', $html );
		$this->assertSame( 'Callback value.', $seen['value'] );
		$this->assertSame( $seen['id'], $seen['post_id'] );
		$this->assertStringStartsWith( BlockRegistry::POST_ID_PREFIX, (string) $seen['post_id'] );
		$this->assertFalse( $seen['is_preview'] );

		acf_remove_local_field_group( 'group_arge_block_cb' );
	}

	// ── The AJAX save shape (what the editor stores in `data`) ───────────────

	public function test_acf_setup_meta_capture_produces_the_stored_attribute_shape(): void {
		// This is exactly what Ajax::block_save() does: a field-key-keyed form POST
		// is run through ACF's update_value pipeline with the DB writes captured,
		// yielding the flat { name: value, _name: field_key } map stored in `data`.
		$post_id = BlockRegistry::instance()->nextPostId( self::BLOCK_NAME );
		$data    = acf_setup_meta( [ self::FIELD_KEY => 'Typed in the editor.' ], $post_id );
		acf_reset_meta( $post_id );

		$this->assertSame( 'Typed in the editor.', $data[ self::FIELD_NAME ] );
		$this->assertSame( self::FIELD_KEY, $data[ '_' . self::FIELD_NAME ] );

		// And that map, fed back to a render, is what get_field() reads.
		$html = ( new Blocks() )->render( self::BLOCK_NAME, [ 'data' => $data ] );
		$this->assertStringContainsString( 'Typed in the editor.', $html );
	}
}
