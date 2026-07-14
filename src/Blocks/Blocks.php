<?php

declare( strict_types = 1 );

namespace ARGE\Blocks;

/**
 * ACF Blocks framework (Slice D2) — the WordPress glue around BlockRegistry.
 *
 * Registers each block a theme declared with `arge_register_block_type()` as a
 * real dynamic Gutenberg block, binds ACF field groups to it through the `block`
 * location rule, and — the whole point — makes `get_field( 'x' )` inside the
 * block's render_template / render_callback return **that block instance's own
 * values**, which live in the block's attributes (post content), not post meta.
 *
 * ## How get_field() resolves to block attribute values (decisions/0013)
 *
 * Block values are stored in the `data` attribute as a flat ACF meta map:
 *
 *     [ 'heading' => 'Hello', '_heading' => 'field_abc123' ]
 *
 * i.e. the value rows plus the `_`-prefixed field-key reference rows ACF would
 * otherwise write to post meta. On render we mint a synthetic post_id of the
 * form `block_{hash}` and hand the map to ACF:
 *
 *     acf_setup_meta( $data, $post_id, true );   // is_main = true
 *     … include the template …
 *     acf_reset_meta( $post_id );
 *
 * `acf_setup_meta()` stores the map in ACF's `ACF_Local_Meta` instance, which
 * hooks three filters (includes/local-meta.php):
 *
 *  - `acf/pre_load_post_id`  → `acf_get_valid_post_id( false )` returns our
 *    `block_{hash}` when no post_id is passed. This is what makes a bare
 *    `get_field( 'heading' )` inside the template resolve against the block.
 *  - `acf/pre_load_metadata` (with $hidden = true) → `acf_get_reference()` finds
 *    `_heading` = `field_abc123`, so `acf_maybe_get_field()` can turn the *name*
 *    `heading` into the real field array without touching the database.
 *  - `acf/pre_load_metadata` (with $hidden = false) → `acf_get_value()` reads
 *    `heading` from the same in-memory map instead of the database.
 *
 * Two properties fall out of this and both matter:
 *
 *  - **A block can never read from or write to the database.** ACF's
 *    `acf_decode_post_id()` maps `block_%s` to the meta type `block`, and ACF
 *    free registers meta locations for post/term/user/comment/option only — so
 *    `acf_get_meta_instance( 'block' )` is null and every DB path short-circuits
 *    to null/false. The in-memory map is the only source of truth.
 *  - **Each instance needs a unique post_id.** ACF caches loaded values in its
 *    `values` store keyed by "{post_id}:{field_name}", so two instances of the
 *    same block on one page must not share one. BlockRegistry::nextPostId()
 *    guarantees that.
 *
 * Everything ACF layers on top of `get_field()` therefore works unchanged inside
 * a block template: `the_field()`, `get_sub_field()`, `have_rows()`, and this
 * plugin's own repeater / gallery / flexible / clone / oEmbed field types.
 */
final class Blocks {

	/** Editor script handle. */
	public const EDITOR_HANDLE = 'arge-blocks-editor';

	/** Nonce action for the two editor AJAX endpoints (form render + value save). */
	public const NONCE_ACTION = 'arge_block_editor';

	/**
	 * Wire the hooks. Called from ARGE\Plugin::init().
	 *
	 * @return void
	 */
	public function register(): void {
		// acf/init guarantees ACF_Location exists before the subclass autoloads.
		add_action( 'acf/init', [ $this, 'register_location_type' ] );

		// Late on `init`, so a theme's functions.php has already registered its
		// blocks (functions.php runs on `after_setup_theme`, before `init`).
		add_action( 'init', [ $this, 'register_blocks' ], 20 );

		add_filter( 'allowed_block_types_all', [ $this, 'filter_allowed_block_types' ], 10, 2 );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );
	}

	/**
	 * Register the "Block" ACF location type.
	 *
	 * Skipped when a location type named `block` already exists (ACF Pro ships
	 * one) — registering a duplicate name triggers _doing_it_wrong().
	 *
	 * @return void
	 */
	public function register_location_type(): void {
		if ( ! function_exists( 'acf_register_location_type' ) || ! class_exists( 'ACF_Location' ) ) {
			return;
		}

		if ( function_exists( 'acf_get_location_type' ) && null !== acf_get_location_type( BlockLocation::NAME ) ) {
			return;
		}

		acf_register_location_type( BlockLocation::class );
	}

	/**
	 * Register every declared block as a dynamic WP block type.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		foreach ( BlockRegistry::instance()->all() as $name => $block ) {
			if ( \WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
				continue;
			}

			$args = [
				'api_version'     => 2,
				'title'           => $block['title'],
				'description'     => $block['description'],
				'category'        => $block['category'],
				'icon'            => $block['icon'],
				'keywords'        => $block['keywords'],
				'supports'        => $block['supports'],
				'attributes'      => BlockRegistry::attributesSchema( $block ),
				'render_callback' => function ( $attributes, $content = '', $wp_block = null ) use ( $name ) {
					return $this->render( (string) $name, is_array( $attributes ) ? $attributes : [], (string) $content, $wp_block );
				},
			];

			if ( ! empty( $block['example'] ) ) {
				$args['example'] = $block['example'];
			}

			// WordPress's docblock types `api_version` as a string, but core's
			// block.json parser and its REST schema both use an integer.
			register_block_type( $name, $args ); // @phpstan-ignore-line
		}
	}

	/**
	 * Render callback for every registered block.
	 *
	 * @param string               $name       Qualified block name.
	 * @param array<string, mixed> $attributes Block attributes (incl. `data`).
	 * @param string               $content    InnerBlocks content (unused — no InnerBlocks support).
	 * @param mixed                $wp_block   The WP_Block instance, when available.
	 * @return string The rendered HTML, or '' when there is nothing to render.
	 */
	public function render( string $name, array $attributes, string $content = '', $wp_block = null ): string {
		$block = BlockRegistry::instance()->get( $name );
		if ( null === $block ) {
			return '';
		}

		$is_preview = $this->is_preview();
		$post_id    = BlockRegistry::instance()->nextPostId( $name );
		$context    = BlockRegistry::blockContext( $block, $attributes, $post_id, $is_preview );

		$this->enqueue_block_assets( $block, $context );

		$target = BlockRegistry::renderTarget( $block );
		$file   = 'template' === $target ? $this->resolve_template( (string) $block['render_template'] ) : '';

		if ( 'callback' !== $target && '' === $file ) {
			// A misconfigured block renders nothing on the front end and says so
			// (escaped) in the editor, rather than fataling on an include.
			return $is_preview ? $this->notice( __( 'This block has no readable render template.', 'acf-repeater-gallery-extended' ) ) : '';
		}

		// ── The value-resolution window ──────────────────────────────────────
		// Everything between setup and reset sees the block's own ACF values.
		acf_setup_meta( $context['data'], $post_id, true );

		ob_start();

		try {
			if ( 'callback' === $target ) {
				/**
				 * Theme-author PHP, exactly like acf_register_block_type()'s.
				 * Args mirror ACF Pro's: ( $block, $content, $is_preview, $post_id, $wp_block ).
				 */
				$returned = call_user_func( $block['render_callback'], $context, $content, $is_preview, $post_id, $wp_block );

				if ( is_string( $returned ) && '' !== $returned ) {
					echo $returned; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme-author template output, like ACF Pro's render_callback; escaping is the template's responsibility.
				}
			} else {
				$this->include_template( $file, $context, $content, $is_preview, $post_id );
			}
		} finally {
			// Always close the window, even if the template threw — a leaked
			// is_main post_id would silently redirect the *page's* get_field()
			// calls to this block.
			acf_reset_meta( $post_id );
		}

		$html = (string) ob_get_clean();

		return $html;
	}

	/**
	 * Include a validated template file.
	 *
	 * The four locals below ARE the documented template contract (same names as
	 * ACF Pro): `$block`, `$content`, `$is_preview`, `$post_id`.
	 *
	 * `$arge_template_file` is ALWAYS derived from the PHP registration args
	 * (never from block attributes / post content), and resolve_template() has
	 * already verified it is an existing, readable `.php` file. That boundary is
	 * what keeps this from being a local-file-inclusion sink.
	 *
	 * @param string               $arge_template_file Absolute, validated template path.
	 * @param array<string, mixed> $block              The block context.
	 * @param string               $content            InnerBlocks content.
	 * @param bool                 $is_preview         True in the editor.
	 * @param string               $post_id            Synthetic ACF post_id.
	 * @return void
	 */
	private function include_template( string $arge_template_file, array $block, string $content, bool $is_preview, string $post_id ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $block/$content/$is_preview/$post_id ARE the template's variable scope; the template consumes them.
		require $arge_template_file;
	}

	/**
	 * Resolve a `render_template` to an absolute, readable PHP file.
	 *
	 * An absolute path is used as-is. A relative path is resolved against the
	 * child theme then the parent theme, mirroring acf_register_block_type().
	 * Anything that is not an existing, readable `.php` file resolves to ''.
	 *
	 * @param string $template Path from the block's registration args.
	 * @return string Absolute path, or '' when it does not resolve.
	 */
	private function resolve_template( string $template ): string {
		$template = trim( $template );

		if ( '' === $template || 'php' !== strtolower( (string) pathinfo( $template, PATHINFO_EXTENSION ) ) ) {
			return '';
		}

		$candidates = [];

		if ( str_starts_with( $template, '/' ) || 1 === preg_match( '/^[A-Za-z]:[\\\\\/]/', $template ) ) {
			$candidates[] = $template;
		} else {
			$candidates[] = trailingslashit( get_stylesheet_directory() ) . ltrim( $template, '/' );
			$candidates[] = trailingslashit( get_template_directory() ) . ltrim( $template, '/' );
		}

		foreach ( $candidates as $candidate ) {
			if ( is_file( $candidate ) && is_readable( $candidate ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * Enqueue the block's declared assets, mirroring acf_register_block_type().
	 *
	 * @param array<string, mixed> $block   The normalized block.
	 * @param array<string, mixed> $context The block context passed to templates.
	 * @return void
	 */
	private function enqueue_block_assets( array $block, array $context ): void {
		$handle = 'arge-block-' . sanitize_key( str_replace( '/', '-', (string) $block['name'] ) );

		if ( '' !== (string) $block['enqueue_style'] ) {
			wp_enqueue_style( $handle, esc_url_raw( (string) $block['enqueue_style'] ), [], ARGE_VERSION );
		}

		if ( '' !== (string) $block['enqueue_script'] ) {
			wp_enqueue_script( $handle, esc_url_raw( (string) $block['enqueue_script'] ), [], ARGE_VERSION, true );
		}

		if ( null !== $block['enqueue_assets'] && is_callable( $block['enqueue_assets'] ) ) {
			call_user_func( $block['enqueue_assets'], $context );
		}
	}

	/**
	 * Restrict blocks that declared `post_types` to those post types.
	 *
	 * WordPress has no per-block post-type arg, so the restriction is applied by
	 * subtracting the disallowed blocks from the editor's allowed list — the same
	 * approach ACF Pro takes.
	 *
	 * @param bool|string[]         $allowed Allowed block types, or true for all.
	 * @param mixed                 $context WP_Block_Editor_Context (WP >= 5.8).
	 * @return bool|string[]
	 */
	public function filter_allowed_block_types( $allowed, $context = null ) {
		$restricted = array_filter(
			BlockRegistry::instance()->all(),
			static fn ( array $block ): bool => ! empty( $block['post_types'] )
		);

		if ( empty( $restricted ) ) {
			return $allowed;
		}

		$post_type = '';
		if ( is_object( $context ) && isset( $context->post ) && $context->post instanceof \WP_Post ) {
			$post_type = (string) $context->post->post_type;
		}

		$deny = [];
		foreach ( $restricted as $name => $block ) {
			if ( ! in_array( $post_type, $block['post_types'], true ) ) {
				$deny[] = (string) $name;
			}
		}

		if ( empty( $deny ) ) {
			return $allowed;
		}

		if ( ! is_array( $allowed ) ) {
			$allowed = array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() );
		}

		return array_values( array_diff( $allowed, $deny ) );
	}

	/**
	 * Register + enqueue the block editor script and hand it the block configs.
	 *
	 * Reuses the "hand-written against the `window.wp.*` globals" strategy proven
	 * in Slice B3 (decisions/0008): the `@wordpress/*` npm packages are not
	 * installed, so the required script handles are declared explicitly here.
	 *
	 * `acf_enqueue_scripts()` is called so ACF's own input JS/CSS are present in
	 * the block editor — the field-editing UI is ACF's real, server-rendered form,
	 * so it needs ACF's field JS to initialize.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$blocks = BlockRegistry::instance()->all();
		if ( empty( $blocks ) ) {
			return;
		}

		$asset_file = ARGE_PLUGIN_DIR . 'build/blocks-editor.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;
		$deps  = array_merge(
			[ 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render', 'jquery' ],
			$asset['dependencies'] ?? []
		);

		wp_enqueue_script(
			self::EDITOR_HANDLE,
			ARGE_PLUGIN_URL . 'build/blocks-editor.js',
			array_values( array_unique( $deps ) ),
			$asset['version'] ?? ARGE_VERSION,
			true
		);

		wp_enqueue_style(
			self::EDITOR_HANDLE,
			ARGE_PLUGIN_URL . 'build/blocks-editor.css',
			[],
			$asset['version'] ?? ARGE_VERSION
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( self::EDITOR_HANDLE, 'acf-repeater-gallery-extended' );
		}

		// ACF's input assets: the editor form is ACF's own server-rendered field
		// markup, so ACF's field JS must be present to initialize it.
		if ( function_exists( 'acf_enqueue_scripts' ) ) {
			acf_enqueue_scripts( [ 'uploader' => true ] );
		}

		wp_localize_script(
			self::EDITOR_HANDLE,
			'argeBlocksEditor',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'blocks'  => array_values( array_map( [ $this, 'editor_config' ], $blocks ) ),
				'strings' => [
					'edit'      => __( 'Edit', 'acf-repeater-gallery-extended' ),
					'preview'   => __( 'Preview', 'acf-repeater-gallery-extended' ),
					'loading'   => __( 'Loading fields…', 'acf-repeater-gallery-extended' ),
					'noFields'  => __( 'No field group is assigned to this block yet. Edit a field group and set its location rule to "Block".', 'acf-repeater-gallery-extended' ),
					'formError' => __( 'The block fields could not be loaded.', 'acf-repeater-gallery-extended' ),
					'saveError' => __( 'The block values could not be saved.', 'acf-repeater-gallery-extended' ),
					'noJquery'  => __( 'jQuery is unavailable, so this block cannot be edited here.', 'acf-repeater-gallery-extended' ),
				],
			]
		);
	}

	/**
	 * The JSON-safe subset of a block handed to the editor script.
	 *
	 * Callables (render_callback / enqueue_assets) and filesystem paths
	 * (render_template) are deliberately NOT exposed to the client.
	 *
	 * @param array<string, mixed> $block A normalized block.
	 * @return array<string, mixed>
	 */
	private function editor_config( array $block ): array {
		return [
			'name'        => $block['name'],
			'title'       => $block['title'],
			'description' => $block['description'],
			'category'    => $block['category'],
			'icon'        => $block['icon'],
			'keywords'    => $block['keywords'],
			'supports'    => $block['supports'],
			'attributes'  => BlockRegistry::attributesSchema( $block ),
			'mode'        => $block['mode'],
		];
	}

	/**
	 * True when the current render is the editor's server-side preview.
	 *
	 * ServerSideRender fetches `/wp/v2/block-renderer/{name}?context=edit`, and
	 * that route is already capability-gated (edit_post / edit_posts) by
	 * WP_REST_Block_Renderer_Controller. Read-only signal; nothing is written.
	 *
	 * @return bool
	 */
	private function is_preview(): bool {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only render-context signal on a capability-gated core REST route; nothing is written.
		$context = isset( $_GET['context'] ) ? sanitize_key( wp_unslash( $_GET['context'] ) ) : '';

		return 'edit' === $context;
	}

	/**
	 * An escaped editor-only notice.
	 *
	 * @param string $message Message text.
	 * @return string
	 */
	private function notice( string $message ): string {
		return sprintf(
			'<div class="arge-block-notice">%s</div>',
			esc_html( $message )
		);
	}
}
