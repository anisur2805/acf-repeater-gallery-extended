<?php

declare( strict_types = 1 );

namespace ARGE\Blocks;

use InvalidArgumentException;

/**
 * Registry of ACF-style Gutenberg blocks (Slice D2).
 *
 * Pure: argument normalization, name sanitization/namespacing, render-target
 * resolution, the WP attribute schema, and the `$block` array handed to a
 * template. Zero WordPress calls — unit-testable in isolation. The WordPress
 * glue (register_block_type, the render callback, the value resolution, the
 * editor assets) lives in ARGE\Blocks\Blocks, which reads this registry.
 *
 * Blocks are registered in code (a theme's functions.php calls
 * `arge_register_block_type()`), never persisted to the database, so nothing
 * here writes an option row. See decisions/0013.
 */
final class BlockRegistry {

	/** Namespace prepended to an unqualified block name. */
	public const DEFAULT_NAMESPACE = 'arge';

	/** Block category used when the caller supplies none. */
	public const DEFAULT_CATEGORY = 'common';

	/** Dashicon (without the `dashicons-` prefix) used when none is supplied. */
	public const DEFAULT_ICON = 'admin-generic';

	/** Editor display modes, mirroring acf_register_block_type()'s `mode`. */
	public const MODES = [ 'auto', 'preview', 'edit' ];

	/** Default editor display mode. */
	public const DEFAULT_MODE = 'preview';

	/**
	 * Prefix of the synthetic ACF post_id used for a block instance.
	 *
	 * ACF's acf_decode_post_id() already understands `block_%s` (type `block`),
	 * and ACF free registers no meta location for that type — so a block post_id
	 * can never read from or write to the database. Values come from, and only
	 * from, the in-memory store seeded by acf_setup_meta(). See decisions/0013.
	 */
	public const POST_ID_PREFIX = 'block_';

	private static ?BlockRegistry $instance = null;

	/**
	 * Registered blocks, keyed by qualified name, in registration order.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $blocks = [];

	/**
	 * Monotonic counter making every rendered instance's post_id unique.
	 *
	 * Deliberately NOT rewound by reset(): ACF's `values` store lives for the
	 * whole PHP process and caches on "{post_id}:{field_name}", so an id that has
	 * already been used to render a block must never be minted a second time —
	 * the second render would read the first's cached values. See nextPostId().
	 */
	private int $sequence = 0;

	public static function instance(): BlockRegistry {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Drop every registered block. Test seam only.
	 *
	 * The instance counter is NOT rewound. Re-registering blocks does not undo the
	 * renders that already happened, and ACF's `values` store — process-global,
	 * keyed "{post_id}:{field_name}" — still holds their values. Rewinding the
	 * counter would re-mint an id that has already rendered, so the next render
	 * would read the previous one's cached values straight back out. That is the
	 * cross-instance bleed nextPostId() exists to prevent.
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->blocks = [];
	}

	/**
	 * Register a block. Re-registering the same name overwrites the previous
	 * definition (last call wins) rather than creating a duplicate.
	 *
	 * @param array<string, mixed> $args See normalize().
	 * @return array<string, mixed> The normalized block.
	 * @throws InvalidArgumentException When the args are unusable.
	 */
	public function add( array $args ): array {
		$block = self::normalize( $args );

		$this->blocks[ $block['name'] ] = $block;

		return $block;
	}

	/**
	 * @param string $name Qualified or unqualified block name.
	 * @return array<string, mixed>|null
	 */
	public function get( string $name ): ?array {
		if ( isset( $this->blocks[ $name ] ) ) {
			return $this->blocks[ $name ];
		}

		$qualified = self::qualifyName( $name );

		return $this->blocks[ $qualified ] ?? null;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		return $this->blocks;
	}

	/**
	 * A unique synthetic ACF post_id for one rendered block instance.
	 *
	 * Uniqueness matters: ACF caches loaded values in its `values` store keyed by
	 * "{post_id}:{field_name}", so two instances of the same block on one page
	 * must not share a post_id or the second would read the first's values.
	 *
	 * @param string $name Qualified block name.
	 * @return string e.g. `block_9f1c0e0b2a3d4c5e`
	 */
	public function nextPostId( string $name ): string {
		++$this->sequence;

		return self::POST_ID_PREFIX . substr( md5( $name . '|' . $this->sequence ), 0, 16 );
	}

	/**
	 * Ensure an id carries the `block_` prefix ACF's post_id decoder needs.
	 *
	 * @param string $id Raw id (e.g. a Gutenberg clientId).
	 * @return string
	 */
	public static function ensureBlockIdPrefix( string $id ): string {
		$id = trim( $id );

		if ( '' === $id ) {
			return '';
		}

		return str_starts_with( $id, self::POST_ID_PREFIX ) ? $id : self::POST_ID_PREFIX . $id;
	}

	/**
	 * Normalize + default the public args, mirroring acf_register_block_type().
	 *
	 * Keys: name, title, description, category, icon, keywords, post_types, mode,
	 * align, supports, render_template, render_callback, enqueue_style,
	 * enqueue_script, enqueue_assets, example.
	 *
	 * @param array<string, mixed> $args Raw args.
	 * @return array<string, mixed>
	 * @throws InvalidArgumentException When name, title, or a render target is missing/invalid.
	 */
	public static function normalize( array $args ): array {
		$name = self::sanitizeName( isset( $args['name'] ) ? (string) $args['name'] : '' );
		if ( '' === $name ) {
			throw new InvalidArgumentException( 'A block requires a "name".' );
		}

		$title = isset( $args['title'] ) ? trim( (string) $args['title'] ) : '';
		if ( '' === $title ) {
			throw new InvalidArgumentException( 'A block requires a "title".' );
		}

		// A render target is mandatory: a dynamic block with nothing to render is
		// a silent no-op on the front end, which is worse than a loud failure.
		$render_callback = $args['render_callback'] ?? null;
		if ( null !== $render_callback && ! is_callable( $render_callback ) ) {
			throw new InvalidArgumentException( 'Block "render_callback" must be callable.' );
		}

		$render_template = isset( $args['render_template'] ) ? trim( (string) $args['render_template'] ) : '';
		if ( null === $render_callback && '' === $render_template ) {
			throw new InvalidArgumentException( 'A block requires a "render_template" or a "render_callback".' );
		}

		$mode = isset( $args['mode'] ) ? (string) $args['mode'] : self::DEFAULT_MODE;
		if ( ! in_array( $mode, self::MODES, true ) ) {
			$mode = self::DEFAULT_MODE;
		}

		$enqueue_assets = $args['enqueue_assets'] ?? null;
		if ( null !== $enqueue_assets && ! is_callable( $enqueue_assets ) ) {
			throw new InvalidArgumentException( 'Block "enqueue_assets" must be callable.' );
		}

		// html => false is forced: this is a dynamic block, so no markup may be
		// serialized into post content (the render callback is the only source).
		$supports = isset( $args['supports'] ) && is_array( $args['supports'] ) ? $args['supports'] : [];
		$supports = array_merge(
			[
				'align'           => true,
				'anchor'          => true,
				'customClassName' => true,
			],
			$supports,
			[ 'html' => false ]
		);

		return [
			'name'            => self::qualifyName( $name ),
			'title'           => $title,
			'description'     => isset( $args['description'] ) ? (string) $args['description'] : '',
			'category'        => isset( $args['category'] ) && '' !== trim( (string) $args['category'] )
				? trim( (string) $args['category'] )
				: self::DEFAULT_CATEGORY,
			'icon'            => isset( $args['icon'] ) && '' !== trim( (string) $args['icon'] )
				? trim( (string) $args['icon'] )
				: self::DEFAULT_ICON,
			'keywords'        => self::stringList( $args['keywords'] ?? [] ),
			'post_types'      => self::stringList( $args['post_types'] ?? [] ),
			'mode'            => $mode,
			'align'           => isset( $args['align'] ) ? (string) $args['align'] : '',
			'supports'        => $supports,
			'render_template' => $render_template,
			'render_callback' => $render_callback,
			'enqueue_style'   => isset( $args['enqueue_style'] ) ? (string) $args['enqueue_style'] : '',
			'enqueue_script'  => isset( $args['enqueue_script'] ) ? (string) $args['enqueue_script'] : '',
			'enqueue_assets'  => $enqueue_assets,
			'example'         => isset( $args['example'] ) && is_array( $args['example'] ) ? $args['example'] : [],
		];
	}

	/**
	 * Which render target this block uses. `render_callback` wins when both are
	 * given, matching acf_register_block_type().
	 *
	 * @param array<string, mixed> $block A normalized block.
	 * @return string `callback`, `template`, or `none`.
	 */
	public static function renderTarget( array $block ): string {
		if ( isset( $block['render_callback'] ) && is_callable( $block['render_callback'] ) ) {
			return 'callback';
		}

		if ( isset( $block['render_template'] ) && '' !== (string) $block['render_template'] ) {
			return 'template';
		}

		return 'none';
	}

	/**
	 * Sanitize a block name: lowercase, spaces/underscores to hyphens, everything
	 * outside [a-z0-9/-] dropped. A namespace segment (`ns/name`) is preserved.
	 *
	 * Deliberately not sanitize_key() — this class must stay WordPress-free — but
	 * it produces a name WP's own block-name pattern (`^[a-z][a-z0-9-]*\/[a-z][a-z0-9-]*$`)
	 * accepts.
	 *
	 * @param string $name Raw name.
	 * @return string
	 */
	public static function sanitizeName( string $name ): string {
		$name = strtolower( trim( $name ) );
		$name = (string) preg_replace( '/[\s_]+/', '-', $name );
		$name = (string) preg_replace( '#[^a-z0-9/\-]#', '', $name );
		$name = (string) preg_replace( '#/+#', '/', $name );
		$name = (string) preg_replace( '/-+/', '-', $name );

		return trim( $name, '-/' );
	}

	/**
	 * Prefix an unqualified name with the plugin's block namespace.
	 *
	 * @param string $name   A sanitized name, with or without a namespace.
	 * @param string $prefix Namespace to prepend when the name has none.
	 * @return string
	 */
	public static function qualifyName( string $name, string $prefix = self::DEFAULT_NAMESPACE ): string {
		$name = self::sanitizeName( $name );

		if ( '' === $name ) {
			return '';
		}

		return str_contains( $name, '/' ) ? $name : $prefix . '/' . $name;
	}

	/**
	 * The WP block attribute schema for a block.
	 *
	 * `data` is the whole point: it holds the block instance's ACF values as a
	 * flat meta map (`{ heading: 'Hi', _heading: 'field_abc' }`) — the same shape
	 * ACF Pro serializes into the block comment delimiter, and exactly what
	 * acf_setup_meta() consumes.
	 *
	 * @param array<string, mixed> $block A normalized block.
	 * @return array<string, array<string, mixed>>
	 */
	public static function attributesSchema( array $block ): array {
		return [
			'data'  => [
				'type'    => 'object',
				'default' => [],
			],
			'mode'  => [
				'type'    => 'string',
				'default' => (string) $block['mode'],
			],
			'align' => [
				'type'    => 'string',
				'default' => (string) $block['align'],
			],
		];
	}

	/**
	 * The ACF value map carried by a block instance's attributes.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return array<string, mixed> Flat meta map, or [] when absent/malformed.
	 */
	public static function dataFromAttributes( array $attributes ): array {
		$data = $attributes['data'] ?? null;

		if ( ! is_array( $data ) ) {
			return [];
		}

		// Reject a list — ACF meta is always a string-keyed map. A list here means
		// the attribute was mangled in transit; loading it would corrupt lookups.
		$clean = [];
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && '' !== $key ) {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
	}

	/**
	 * True when the data map is keyed by ACF field keys (a raw form POST) rather
	 * than by field names (stored block data).
	 *
	 * Mirrors ACF_Local_Meta::is_request(), which decides whether acf_setup_meta()
	 * captures a simulated save or uses the map verbatim.
	 *
	 * @param array<string, mixed> $data Data map.
	 * @return bool
	 */
	public static function isFieldKeyed( array $data ): bool {
		if ( empty( $data ) ) {
			return false;
		}

		$first = (string) array_key_first( $data );

		return str_starts_with( $first, 'field_' );
	}

	/**
	 * The `$block` array exposed to a render_template / render_callback.
	 *
	 * @param array<string, mixed> $block      A normalized block.
	 * @param array<string, mixed> $attributes The instance's block attributes.
	 * @param string               $post_id    The synthetic ACF post_id.
	 * @param bool                 $is_preview True when rendering in the editor.
	 * @return array<string, mixed>
	 */
	public static function blockContext( array $block, array $attributes, string $post_id, bool $is_preview ): array {
		$mode = isset( $attributes['mode'] ) ? (string) $attributes['mode'] : '';
		if ( ! in_array( $mode, self::MODES, true ) ) {
			$mode = (string) $block['mode'];
		}

		return [
			'id'         => $post_id,
			'name'       => (string) $block['name'],
			'title'      => (string) $block['title'],
			'data'       => self::dataFromAttributes( $attributes ),
			'mode'       => $mode,
			'align'      => isset( $attributes['align'] ) ? (string) $attributes['align'] : (string) $block['align'],
			'className'  => isset( $attributes['className'] ) ? (string) $attributes['className'] : '',
			'anchor'     => isset( $attributes['anchor'] ) ? (string) $attributes['anchor'] : '',
			'is_preview' => $is_preview,
			'supports'   => $block['supports'],
		];
	}

	/**
	 * Coerce a value to a list of non-empty strings.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	private static function stringList( $value ): array {
		if ( is_string( $value ) ) {
			$value = [ $value ];
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		$out = [];
		foreach ( $value as $item ) {
			if ( is_string( $item ) && '' !== trim( $item ) ) {
				$out[] = trim( $item );
			}
		}

		return array_values( array_unique( $out ) );
	}
}
