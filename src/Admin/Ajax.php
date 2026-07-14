<?php

declare( strict_types = 1 );

namespace ARGE\Admin;

use ARGE\Blocks\BlockRegistry;
use ARGE\Blocks\Blocks;
use ARGE\Cloner\CloneConfig;
use ARGE\Fields\CloneField;
use ARGE\Fields\FlexibleContentField;
use ARGE\Flexible\LayoutStore;
use ARGE\Gallery\MetadataBatch;

/**
 * Nonce + capability guarded admin AJAX endpoints.
 *
 * Consolidates every admin-ajax write behind one class (see decisions/0007):
 *  - `arge_save_subfields`        — persist repeater subfield definitions (migrated
 *    verbatim from ARGE\Plugin; identical action/nonce/cap/sanitization).
 *  - `arge_gallery_bulk`          — apply a metadata change set across many gallery
 *    images in one request and return a per-image success/failure report.
 *  - `arge_oembed_preview`        — return trusted oEmbed provider HTML for a URL.
 *  - `arge_save_clone_targets`    — persist the Clone (Extended) field's selected
 *    clone targets (same security shape as `arge_save_subfields`).
 *  - `arge_save_flexible_layouts` — persist the Flexible Content (Extended) field's
 *    layout definitions (same security shape as `arge_save_subfields`).
 *  - `arge_block_form`            — render the ACF field form for a block instance
 *    (Slice D2), pre-filled from the instance's block attributes.
 *  - `arge_block_save`            — turn a posted block field form into the flat
 *    ACF meta map stored in the block's `data` attribute (Slice D2).
 */
final class Ajax {

	/**
	 * Post-meta prefix for the field-scoped per-image link map, mirroring
	 * ARGE\Fields\GalleryField so bulk writes land in the same place as inline
	 * edits.
	 */
	private const LINK_META_PREFIX = '_arge_gallery_links_';

	/** Subfield types an option-backed field definition may declare. */
	private const ALLOWED_SUB_FIELD_TYPES = [
		'text',
		'textarea',
		'number',
		'email',
		'url',
		'select',
		'checkbox',
		'radio',
		'true_false',
		'date_picker',
		'color_picker',
		'wysiwyg',
		'image',
		'file',
	];

	/** Hard caps for the flexible-content layouts editor. */
	private const MAX_LAYOUTS           = 20;
	private const MAX_LAYOUT_SUB_FIELDS = 50;

	/**
	 * Register the AJAX handlers. Called from ARGE\Plugin::init() inside the
	 * admin guard.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_arge_save_subfields', [ $this, 'save_subfields' ] );
		add_action( 'wp_ajax_arge_gallery_bulk', [ $this, 'bulk_apply' ] );
		add_action( 'wp_ajax_arge_oembed_preview', [ $this, 'oembed_preview' ] );
		add_action( 'wp_ajax_arge_save_clone_targets', [ $this, 'save_clone_targets' ] );
		add_action( 'wp_ajax_arge_save_flexible_layouts', [ $this, 'save_flexible_layouts' ] );
		add_action( 'wp_ajax_arge_block_form', [ $this, 'block_form' ] );
		add_action( 'wp_ajax_arge_block_save', [ $this, 'block_save' ] );
	}

	/**
	 * AJAX endpoint (Slice D2): render the ACF field form for one block instance.
	 *
	 * The form is ACF's own server-rendered field markup (`acf_render_fields()`),
	 * pre-filled from the instance's current `data` attribute by seeding ACF's
	 * in-memory meta store with `acf_setup_meta()` — the exact same value
	 * resolution the front-end render uses (see ARGE\Blocks\Blocks and
	 * decisions/0013). Nothing is read from or written to the database.
	 *
	 * Security: `arge_block_editor` nonce + `edit_posts` (block editing is an
	 * authoring capability; the block-renderer REST route WordPress uses for the
	 * preview gates on the same capability).
	 *
	 * @return void
	 */
	public function block_form(): void {
		check_ajax_referer( Blocks::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to edit blocks.', 'acf-repeater-gallery-extended' ) ], 403 );
		}

		$block = $this->requested_block();
		$name  = (string) $block['name'];

		$field_groups = acf_get_field_groups( [ \ARGE\Blocks\BlockLocation::NAME => $name ] );
		if ( empty( $field_groups ) ) {
			wp_send_json_success(
				[
					'html'   => '',
					'fields' => false,
				]
			);
		}

		$post_id = BlockRegistry::instance()->nextPostId( $name );
		$data    = $this->posted_block_data();

		acf_setup_meta( $data, $post_id, true );

		ob_start();
		foreach ( $field_groups as $field_group ) {
			$fields = acf_get_fields( $field_group );
			echo '<div class="acf-fields -top">';
			acf_render_fields( $fields, $post_id, 'div', 'label' );
			echo '</div>';
		}
		$html = (string) ob_get_clean();

		acf_reset_meta( $post_id );

		wp_send_json_success(
			[
				// ACF's own field markup, produced by acf_render_fields(): the same
				// trusted HTML the post edit screen renders. Not user input.
				'html'   => $html,
				'fields' => true,
			]
		);
	}

	/**
	 * AJAX endpoint (Slice D2): convert a posted block field form into the flat
	 * ACF meta map that the editor stores in the block's `data` attribute.
	 *
	 * `acf_setup_meta()` detects a field-key-keyed map (a raw `acf[field_xxx]`
	 * POST) and *simulates* a save — running every value through the normal
	 * `acf/update_value` pipeline (so each field type sanitizes its own value)
	 * while capturing the resulting meta writes in memory instead of committing
	 * them. It returns exactly the `{ name: value, _name: field_key }` map that
	 * block attributes carry and that the render path feeds back to ACF. No
	 * database row is written: a `block_*` post_id has no ACF meta location.
	 *
	 * Security: `arge_block_editor` nonce + `edit_posts`. The `acf` payload is the
	 * same shape and trust level ACF's own `acf_save_post()` consumes from
	 * `$_POST['acf']` — every leaf is sanitized by its field type's update_value.
	 *
	 * @return void
	 */
	public function block_save(): void {
		check_ajax_referer( Blocks::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to edit blocks.', 'acf-repeater-gallery-extended' ) ], 403 );
		}

		$block = $this->requested_block();

		$values = isset( $_POST['acf'] ) && is_array( $_POST['acf'] )
			? wp_unslash( $_POST['acf'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Same payload shape ACF's own acf_save_post() consumes; every leaf is sanitized by its field type's acf/update_value filter inside the acf_setup_meta() capture below.
			: [];

		$post_id = BlockRegistry::instance()->nextPostId( (string) $block['name'] );

		// Capture-mode: runs acf_update_values() with the DB writes intercepted,
		// returning the flat meta map. Values are sanitized per field type on the way.
		$data = acf_setup_meta( $values, $post_id );
		acf_reset_meta( $post_id );

		wp_send_json_success( [ 'data' => $data ] );
	}

	/**
	 * The registered block named by the request, or a 400/404 JSON error.
	 *
	 * @return array<string, mixed> The normalized block.
	 */
	private function requested_block(): array {
		$name = isset( $_POST['block'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Both callers verify the nonce before calling this.
			? sanitize_text_field( wp_unslash( $_POST['block'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Ditto.
			: '';

		$block = '' === $name ? null : BlockRegistry::instance()->get( $name );

		if ( null === $block ) {
			wp_send_json_error( [ 'message' => __( 'Unknown block.', 'acf-repeater-gallery-extended' ) ], 404 );
		}

		return (array) $block;
	}

	/**
	 * The block instance's current `data` attribute, as posted by the editor.
	 *
	 * Keys are ACF field names (plus `_name` reference keys); values are whatever
	 * that field type stores. Nothing here is echoed or executed — the map is
	 * handed straight to `acf_setup_meta()`, which routes every read back through
	 * ACF's own load pipeline.
	 *
	 * @return array<string, mixed>
	 */
	private function posted_block_data(): array {
		$raw = isset( $_POST['data'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Caller verifies the nonce first.
			? wp_unslash( $_POST['data'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- JSON decoded and key-filtered below; values are re-loaded through ACF's own field pipeline.
			: '';

		if ( ! is_string( $raw ) || '' === $raw ) {
			return [];
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? BlockRegistry::dataFromAttributes( [ 'data' => $decoded ] ) : [];
	}

	/**
	 * AJAX endpoint: save the Flexible Content (Extended) field's layout
	 * definitions to the per-field option `arge_flexible_layouts_{field_key}`
	 * (ADR 0003), bypassing ACF's field save pipeline exactly like
	 * `save_subfields` does.
	 *
	 * Security: same shape as `save_subfields` — `arge_flexible_layouts` nonce,
	 * `manage_options` capability (field-group settings are an admin-only screen),
	 * sanitized inputs (layout/subfield names through `sanitize_key`, labels
	 * through `sanitize_text_field`, subfield types through an allowlist), and
	 * hard caps on both the number of layouts and the subfields per layout.
	 *
	 * @return void
	 */
	public function save_flexible_layouts(): void {
		check_ajax_referer( 'arge_flexible_layouts', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$field_key = isset( $_POST['field_key'] )
			? sanitize_text_field( wp_unslash( $_POST['field_key'] ) )
			: '';
		$raw_json  = isset( $_POST['layouts'] )
			? wp_unslash( $_POST['layouts'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every leaf sanitized below before any write.
			: '[]';
		$layouts   = json_decode( $raw_json, true );

		if ( '' === $field_key || ! is_array( $layouts ) ) {
			wp_send_json_error();
		}

		$cleaned = [];
		foreach ( array_slice( $layouts, 0, self::MAX_LAYOUTS ) as $layout ) {
			if ( ! is_array( $layout ) ) {
				continue;
			}

			$name = isset( $layout['name'] ) ? sanitize_key( $layout['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}

			$label   = isset( $layout['label'] ) && '' !== $layout['label']
				? sanitize_text_field( $layout['label'] )
				: $name;
			$display = isset( $layout['display'] ) && in_array( $layout['display'], [ 'block', 'table', 'row' ], true )
				? $layout['display']
				: 'block';

			$sub_fields = [];
			$raw_subs   = isset( $layout['sub_fields'] ) && is_array( $layout['sub_fields'] )
				? array_slice( $layout['sub_fields'], 0, self::MAX_LAYOUT_SUB_FIELDS )
				: [];

			foreach ( $raw_subs as $sub ) {
				if ( ! is_array( $sub ) ) {
					continue;
				}

				$sub_name = isset( $sub['name'] ) ? sanitize_key( $sub['name'] ) : '';
				if ( '' === $sub_name ) {
					continue;
				}

				$sub_label = isset( $sub['label'] ) && '' !== $sub['label']
					? sanitize_text_field( $sub['label'] )
					: $sub_name;
				$sub_type  = isset( $sub['type'] ) && in_array( $sub['type'], self::ALLOWED_SUB_FIELD_TYPES, true )
					? $sub['type']
					: 'text';
				$sub_key   = isset( $sub['key'] ) && is_string( $sub['key'] ) && preg_match( '/^field_[a-z0-9]+$/', $sub['key'] )
					? $sub['key']
					: LayoutStore::subFieldKey( $field_key, $name, $sub_name );

				$sub_fields[] = [
					'name'  => $sub_name,
					'label' => $sub_label,
					'type'  => $sub_type,
					'key'   => $sub_key,
				];
			}

			$cleaned[] = [
				'name'       => $name,
				'label'      => $label,
				'display'    => $display,
				'min'        => isset( $layout['min'] ) ? absint( $layout['min'] ) : 0,
				'max'        => isset( $layout['max'] ) ? absint( $layout['max'] ) : 0,
				'sub_fields' => $sub_fields,
			];
		}

		// Final pass through the pure normalizer: drops nameless/duplicate layouts
		// and duplicate subfield names, and fills any missing key deterministically.
		$cleaned = LayoutStore::normalizeLayouts( $cleaned, $field_key );

		update_option( FlexibleContentField::LAYOUTS_OPTION_PREFIX . $field_key, $cleaned );
		wp_send_json_success( [ 'layouts' => $cleaned ] );
	}

	/**
	 * AJAX endpoint: save the Clone (Extended) field's selected clone targets to
	 * the per-field option `arge_clone_targets_{field_key}` (ADR 0003), bypassing
	 * ACF's field save pipeline exactly like `save_subfields` does.
	 *
	 * Security: same shape as `save_subfields` — `arge_clone_targets` nonce,
	 * `manage_options` capability (field-group settings are an admin-only screen),
	 * sanitized inputs, and a hard cap on the number of targets.
	 *
	 * @return void
	 */
	public function save_clone_targets(): void {
		check_ajax_referer( 'arge_clone_targets', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$field_key = isset( $_POST['field_key'] )
			? sanitize_text_field( wp_unslash( $_POST['field_key'] ) )
			: '';
		$raw_json  = isset( $_POST['targets'] )
			? wp_unslash( $_POST['targets'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each entry sanitized by CloneConfig::sanitizeTargets() below.
			: '[]';
		$targets   = json_decode( $raw_json, true );

		if ( '' === $field_key || ! is_array( $targets ) ) {
			wp_send_json_error();
		}

		// Pure sanitizer: drops anything that is not a `group`/`field` target with
		// a key-shaped id, dedupes, and caps the list at CloneConfig::MAX_TARGETS.
		$cleaned = CloneConfig::sanitizeTargets( $targets, CloneConfig::MAX_TARGETS );

		update_option( CloneField::TARGETS_OPTION_PREFIX . $field_key, $cleaned );
		wp_send_json_success( [ 'targets' => $cleaned ] );
	}

	/**
	 * AJAX endpoint: save repeater subfield definitions to an option.
	 * Called directly by the field settings JS on every add/remove,
	 * completely bypassing ACF's field save pipeline.
	 *
	 * Migrated unchanged from ARGE\Plugin::ajax_save_subfields — same action,
	 * nonce (`arge_subfields`), `manage_options` capability, 50-def cap, and
	 * name/label/type/key sanitization.
	 *
	 * @return void
	 */
	public function save_subfields(): void {
		check_ajax_referer( 'arge_subfields', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$field_key = isset( $_POST['field_key'] )
			? sanitize_text_field( wp_unslash( $_POST['field_key'] ) )
			: '';
		$raw_json  = isset( $_POST['defs'] )
			? wp_unslash( $_POST['defs'] )  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: '[]';
		$defs      = json_decode( $raw_json, true );

		if ( '' === $field_key || ! is_array( $defs ) ) {
			wp_send_json_error();
		}

		// Sanitize and whitelist each subfield definition.
		$allowed_types = [
			'text',
			'textarea',
			'number',
			'email',
			'url',
			'select',
			'checkbox',
			'radio',
			'true_false',
			'date_picker',
			'color_picker',
			'wysiwyg',
			'image',
			'file',
		];
		$sanitized = array_slice( $defs, 0, 50 ); // Cap at 50 subfields.
		$cleaned   = [];

		foreach ( $sanitized as $def ) {
			if ( ! is_array( $def ) ) {
				continue;
			}
			$name  = isset( $def['name'] ) ? sanitize_key( $def['name'] ) : '';
			$label = isset( $def['label'] ) ? sanitize_text_field( $def['label'] ) : $name;
			$type  = isset( $def['type'] ) && in_array( $def['type'], $allowed_types, true )
				? $def['type']
				: 'text';
			$key   = isset( $def['key'] ) && preg_match( '/^field_[a-z0-9]+$/', $def['key'] )
				? $def['key']
				: 'field_' . substr( md5( $field_key . $name ), 0, 16 );

			if ( '' === $name ) {
				continue;
			}

			$cleaned[] = compact( 'name', 'label', 'type', 'key' );
		}

		update_option( 'arge_repeater_subfields_' . $field_key, $cleaned );
		wp_send_json_success();
	}

	/**
	 * AJAX endpoint: apply a metadata change set across many gallery images.
	 *
	 * Security (FR-SEC-2 / FR-ADMIN-3 / FR-GAL-6):
	 *  - verifies the `arge_gallery_bulk` nonce;
	 *  - verifies `current_user_can( 'edit_post', $post_id )` for the edited post;
	 *  - verifies `current_user_can( 'edit_post', $attachment_id )` per image
	 *    before writing that attachment's shared native metadata — images the
	 *    user cannot edit are skipped and reported as failures, never written.
	 *
	 * The pure MetadataBatch builds the plan and the report shape; this glue
	 * performs the WordPress writes and fills in each image's outcome. The full
	 * per-image report is always returned (apply-all, report-per-image; no
	 * silent half-apply — see decisions/0007).
	 *
	 * @return void
	 */
	public function bulk_apply(): void {
		check_ajax_referer( 'arge_gallery_bulk', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to edit this item.', 'acf-repeater-gallery-extended' ) ], 403 );
		}

		$field_name = isset( $_POST['field_name'] )
			? sanitize_key( wp_unslash( $_POST['field_name'] ) )
			: '';

		$raw_ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] )
			? wp_unslash( $_POST['ids'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to int in plan().
			: [];

		$raw_changes = isset( $_POST['changes'] ) && is_array( $_POST['changes'] )
			? wp_unslash( $_POST['changes'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each leaf sanitized below before any write.
			: [];

		$changeset = [];
		foreach ( MetadataBatch::ALLOWED_FIELDS as $key ) {
			if ( array_key_exists( $key, $raw_changes ) ) {
				$changeset[ $key ] = (string) $raw_changes[ $key ];
			}
		}

		$plan = MetadataBatch::plan( $raw_ids, $changeset );
		if ( empty( $plan ) ) {
			wp_send_json_error( [ 'message' => __( 'Nothing to apply.', 'acf-repeater-gallery-extended' ) ], 400 );
		}

		$outcomes  = [];
		$link_edits = []; // attachment_id => sanitized url (post-scoped link map).

		foreach ( $plan as $entry ) {
			$id      = (int) $entry['id'];
			$changes = $entry['changes'];

			if ( ! get_post( $id ) || 'attachment' !== get_post_type( $id ) ) {
				$outcomes[ $id ] = [
					'success' => false,
					'message' => __( 'Attachment not found.', 'acf-repeater-gallery-extended' ),
				];
				continue;
			}

			// The field-scoped link travels with the field value on the edited
			// post (not the shared attachment), so it is guarded by the edited
			// post's edit_post cap, already verified above — not the attachment's.
			if ( array_key_exists( 'link', $changes ) ) {
				$link_edits[ $id ] = esc_url_raw( $changes['link'] );
			}

			$native = array_intersect_key(
				$changes,
				array_flip( [ 'title', 'caption', 'alt', 'description' ] )
			);

			if ( ! empty( $native ) ) {
				// Native attachment metadata is shared across every use of the
				// attachment, so writing it requires the per-attachment edit
				// capability (FR-SEC-2 / FR-ADMIN-3).
				if ( ! current_user_can( 'edit_post', $id ) ) {
					$outcomes[ $id ] = [
						'success' => false,
						'message' => __( 'You are not allowed to edit this attachment.', 'acf-repeater-gallery-extended' ),
					];
					continue;
				}

				$postarr = [ 'ID' => $id ];
				$update  = false;

				if ( isset( $native['title'] ) ) {
					$postarr['post_title'] = sanitize_text_field( $native['title'] );
					$update                = true;
				}
				if ( isset( $native['caption'] ) ) {
					$postarr['post_excerpt'] = sanitize_textarea_field( $native['caption'] );
					$update                  = true;
				}
				if ( isset( $native['description'] ) ) {
					$postarr['post_content'] = wp_kses_post( $native['description'] );
					$update                  = true;
				}
				if ( $update ) {
					wp_update_post( $postarr );
				}
				if ( isset( $native['alt'] ) ) {
					update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $native['alt'] ) );
				}
			}

			$outcomes[ $id ] = [
				'success' => true,
				'message' => '',
			];
		}

		$this->persist_link_edits( $post_id, $field_name, $link_edits );

		$report  = MetadataBatch::report( $plan, $outcomes );
		$summary = MetadataBatch::summarize( $report );

		wp_send_json_success(
			[
				'report'  => $report,
				'summary' => $summary,
			]
		);
	}

	/**
	 * Merge bulk link edits into the field-scoped link map on the edited post.
	 * An empty URL clears that image's link; an empty resulting map deletes the
	 * meta so no orphaned entry is left behind.
	 *
	 * @param int                 $post_id    Edited post ID.
	 * @param string              $field_name Sanitized field name.
	 * @param array<int, string>  $link_edits Map of attachment ID => URL.
	 * @return void
	 */
	private function persist_link_edits( int $post_id, string $field_name, array $link_edits ): void {
		if ( empty( $link_edits ) || '' === $field_name ) {
			return;
		}

		$meta_key = self::LINK_META_PREFIX . $field_name;
		$existing = get_post_meta( $post_id, $meta_key, true );
		$existing = is_array( $existing ) ? $existing : [];

		$map = [];
		foreach ( $existing as $id => $url ) {
			$map[ (int) $id ] = (string) $url;
		}

		foreach ( $link_edits as $id => $url ) {
			if ( '' === $url ) {
				unset( $map[ $id ] );
			} else {
				$map[ $id ] = $url;
			}
		}

		if ( ! empty( $map ) ) {
			update_post_meta( $post_id, $meta_key, $map );
		} else {
			delete_post_meta( $post_id, $meta_key );
		}
	}

	/**
	 * AJAX endpoint: return the oEmbed preview HTML for a URL so the field editor
	 * can refresh its live preview on blur without reloading the post.
	 *
	 * Security (FR-SEC-2 / FR-ADMIN-3): verifies the `arge_oembed_preview` nonce
	 * and `current_user_can( 'edit_post', $post_id )` for the edited post (or
	 * `edit_posts` in the field-group editor context where no post exists). The
	 * returned HTML is WordPress's own trusted oEmbed provider markup — the same
	 * value format_value/render_field produce server-side.
	 *
	 * @return void
	 */
	public function oembed_preview(): void {
		check_ajax_referer( 'arge_oembed_preview', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( $post_id > 0 ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				wp_send_json_error( [ 'message' => __( 'You are not allowed to edit this item.', 'acf-repeater-gallery-extended' ) ], 403 );
			}
		} elseif ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to preview embeds.', 'acf-repeater-gallery-extended' ) ], 403 );
		}

		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		if ( '' === $url ) {
			wp_send_json_success( [ 'html' => '' ] );
		}

		$args   = [];
		$width  = isset( $_POST['width'] ) ? absint( wp_unslash( $_POST['width'] ) ) : 0;
		$height = isset( $_POST['height'] ) ? absint( wp_unslash( $_POST['height'] ) ) : 0;
		if ( $width > 0 ) {
			$args['width'] = $width;
		}
		if ( $height > 0 ) {
			$args['height'] = $height;
		}

		$html = wp_oembed_get( $url, $args );

		wp_send_json_success( [ 'html' => is_string( $html ) ? $html : '' ] );
	}
}
