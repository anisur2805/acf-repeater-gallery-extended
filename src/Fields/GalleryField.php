<?php

declare( strict_types = 1 );

namespace ARGE\Fields;

use ARGE\Gallery\GalleryValue;

/**
 * Extended Gallery field type for ACF free.
 */
final class GalleryField extends \acf_field {

	/**
	 * Post-meta prefix for the field-scoped per-image link map. The link is
	 * stored on the edited post (namespaced by field name), not on the shared
	 * attachment, so it can differ per field/post — see decisions/0006.
	 */
	private const LINK_META_PREFIX = '_arge_gallery_links_';

	public function initialize(): void {
		$this->name     = 'gallery_ext';
		$this->label    = __( 'Gallery (Extended)', 'acf-repeater-gallery-extended' );
		$this->category = 'content';
		$this->defaults = [
			'min'           => 0,
			'max'           => 0,
			'mime_types'    => '',
			'insert'        => 'append',
			'return_format' => 'array',
			'min_size'      => 0,
			'max_size'      => 0,
			'min_width'     => 0,
			'max_width'     => 0,
			'min_height'    => 0,
			'max_height'    => 0,
		];
	}

	public function render_field_settings( array $field ): void {
		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Minimum Selection', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'number',
				'name'         => 'min',
				'min'          => 0,
				'step'         => 1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Maximum Selection', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Leave 0 for no limit.', 'acf-repeater-gallery-extended' ),
				'type'         => 'number',
				'name'         => 'max',
				'min'          => 0,
				'step'         => 1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Return Format', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'radio',
				'name'         => 'return_format',
				'choices'      => [
					'array' => __( 'Image Array', 'acf-repeater-gallery-extended' ),
					'url'   => __( 'Image URL', 'acf-repeater-gallery-extended' ),
					'id'    => __( 'Image ID', 'acf-repeater-gallery-extended' ),
				],
				'layout'       => 'horizontal',
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Insert Position', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Where new selections are added.', 'acf-repeater-gallery-extended' ),
				'type'         => 'radio',
				'name'         => 'insert',
				'choices'      => [
					'append'  => __( 'Append', 'acf-repeater-gallery-extended' ),
					'prepend' => __( 'Prepend', 'acf-repeater-gallery-extended' ),
				],
				'layout'       => 'horizontal',
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Allowed File Types', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Comma-separated extensions or MIME types (e.g. jpg, png or image/webp). Blank allows all images.', 'acf-repeater-gallery-extended' ),
				'type'         => 'text',
				'name'         => 'mime_types',
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Minimum File Size (MB)', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Leave 0 for no minimum.', 'acf-repeater-gallery-extended' ),
				'type'         => 'number',
				'name'         => 'min_size',
				'min'          => 0,
				'step'         => 0.1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Maximum File Size (MB)', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Leave 0 for no maximum.', 'acf-repeater-gallery-extended' ),
				'type'         => 'number',
				'name'         => 'max_size',
				'min'          => 0,
				'step'         => 0.1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Minimum Width (px)', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'number',
				'name'         => 'min_width',
				'min'          => 0,
				'step'         => 1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Maximum Width (px)', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'number',
				'name'         => 'max_width',
				'min'          => 0,
				'step'         => 1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Minimum Height (px)', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'number',
				'name'         => 'min_height',
				'min'          => 0,
				'step'         => 1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Maximum Height (px)', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'number',
				'name'         => 'max_height',
				'min'          => 0,
				'step'         => 1,
			]
		);
	}

	public function render_field( array $field ): void {
		$ids   = is_array( $field['value'] ) ? array_map( 'intval', $field['value'] ) : [];
		$key   = (string) ( $field['key'] ?? '' );
		$input = $field['prefix'] . '[' . $field['key'] . ']';
		$links = $this->load_links( $this->current_post_id(), $field );

		printf(
			'<div class="arge-gallery" data-key="%s" data-name="%s" data-post-id="%d" data-min="%d" data-max="%d" data-input="%s" data-insert="%s" data-mimes="%s" data-min-size="%d" data-max-size="%d" data-min-width="%d" data-max-width="%d" data-min-height="%d" data-max-height="%d">',
			esc_attr( $field['key'] ),
			esc_attr( (string) ( $field['name'] ?? '' ) ),
			intval( $this->current_post_id() ),
			intval( $field['min'] ),
			intval( $field['max'] ),
			esc_attr( $input ),
			esc_attr( $this->insert_position( $field ) ),
			esc_attr( (string) wp_json_encode( array_values( $this->query_mime_types( $field ) ) ) ),
			intval( $this->size_bytes( $field['min_size'] ?? 0 ) ),
			intval( $this->size_bytes( $field['max_size'] ?? 0 ) ),
			intval( $field['min_width'] ?? 0 ),
			intval( $field['max_width'] ?? 0 ),
			intval( $field['min_height'] ?? 0 ),
			intval( $field['max_height'] ?? 0 )
		);

		printf(
			'<input type="hidden" name="%s" value="%s" class="arge-gallery__ids">',
			esc_attr( $input ),
			esc_attr( implode( ',', $ids ) )
		);

		echo '<div class="arge-gallery__preview" role="list" aria-label="' . esc_attr__( 'Selected images', 'acf-repeater-gallery-extended' ) . '">';
		foreach ( $ids as $id ) {
			$this->render_preview_item( $id, $key, $links[ $id ] ?? '' );
		}
		echo '</div>';

		echo '<div class="arge-gallery__toolbar">';
		printf(
			'<button type="button" class="button arge-gallery__add">%s</button>',
			esc_html__( 'Add to Gallery', 'acf-repeater-gallery-extended' )
		);
		printf(
			'<button type="button" class="button arge-gallery__clear">%s</button>',
			esc_html__( 'Clear Gallery', 'acf-repeater-gallery-extended' )
		);
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Render a single gallery preview item.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $key  Field key (used to namespace metadata input names).
	 * @param string $link Field-scoped link for this image.
	 * @return void
	 */
	private function render_preview_item( int $id, string $key, string $link ): void {
		$image    = wp_get_attachment_image( $id, 'thumbnail', false, [ 'class' => 'arge-gallery__thumb' ] );
		$filename = wp_basename( (string) get_attached_file( $id ) );
		$date     = (string) get_post_field( 'post_date', $id );

		// Show a placeholder for missing attachments so the user can
		// see and remove the broken entry from the gallery.
		if ( ! $image ) {
			printf(
				'<div class="arge-gallery__item arge-gallery__item--missing" data-id="%d" data-filename="%s" data-date="%s" role="listitem" draggable="true"><span class="arge-gallery__thumb arge-gallery__placeholder" aria-hidden="true"></span><button type="button" class="arge-gallery__remove" aria-label="%s">&times;</button></div>',
				intval( $id ),
				esc_attr( $filename ),
				esc_attr( $date ),
				esc_attr__( 'Remove image', 'acf-repeater-gallery-extended' )
			);
			return;
		}

		printf(
			'<div class="arge-gallery__item" data-id="%d" data-filename="%s" data-date="%s" role="listitem" draggable="true">%s<button type="button" class="arge-gallery__edit" aria-expanded="false" aria-label="%s">&#9998;</button><button type="button" class="arge-gallery__remove" aria-label="%s">&times;</button>',
			intval( $id ),
			esc_attr( $filename ),
			esc_attr( $date ),
			$image, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_attr__( 'Edit image details', 'acf-repeater-gallery-extended' ),
			esc_attr__( 'Remove image', 'acf-repeater-gallery-extended' )
		);

		$this->render_meta_panel( $id, $key, $link );

		echo '</div>';
	}

	/**
	 * Render the inline per-image metadata editor for one attachment.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $key  Field key.
	 * @param string $link Field-scoped link for this image.
	 * @return void
	 */
	private function render_meta_panel( int $id, string $key, string $link ): void {
		$title       = (string) get_the_title( $id );
		$caption     = wp_get_attachment_caption( $id );
		$caption     = is_string( $caption ) ? $caption : '';
		$alt         = get_post_meta( $id, '_wp_attachment_image_alt', true );
		$alt         = is_string( $alt ) ? $alt : '';
		$post        = get_post( $id );
		$description = $post instanceof \WP_Post ? (string) $post->post_content : '';

		$base = 'arge_gallery_meta[' . $key . '][' . $id . ']';

		echo '<div class="arge-gallery__meta" hidden>';

		printf(
			'<label class="arge-gallery__field"><span>%s</span><input type="text" name="%s" value="%s"></label>',
			esc_html__( 'Title', 'acf-repeater-gallery-extended' ),
			esc_attr( $base . '[title]' ),
			esc_attr( $title )
		);

		printf(
			'<label class="arge-gallery__field"><span>%s</span><textarea name="%s" rows="2">%s</textarea></label>',
			esc_html__( 'Caption', 'acf-repeater-gallery-extended' ),
			esc_attr( $base . '[caption]' ),
			esc_textarea( $caption )
		);

		printf(
			'<label class="arge-gallery__field"><span>%s</span><input type="text" name="%s" value="%s"></label>',
			esc_html__( 'Alternative Text', 'acf-repeater-gallery-extended' ),
			esc_attr( $base . '[alt]' ),
			esc_attr( $alt )
		);

		printf(
			'<label class="arge-gallery__field"><span>%s</span><textarea name="%s" rows="2">%s</textarea></label>',
			esc_html__( 'Description', 'acf-repeater-gallery-extended' ),
			esc_attr( $base . '[description]' ),
			esc_textarea( $description )
		);

		printf(
			'<label class="arge-gallery__field"><span>%s</span><input type="url" name="%s" value="%s"></label>',
			esc_html__( 'Link', 'acf-repeater-gallery-extended' ),
			esc_attr( $base . '[link]' ),
			esc_url( $link )
		);

		echo '</div>';
	}

	public function load_value( $value, $post_id, array $field ): mixed {
		// Always return the raw, ordered list of attachment IDs. The
		// return-format shaping happens in format_value so the admin
		// render_field (which needs IDs) and get_field (which needs the
		// configured format) share one stored representation.
		if ( is_string( $value ) ) {
			$value = '' === $value ? [] : explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		return GalleryValue::normalizeIds( $value );
	}

	public function format_value( $value, $post_id, array $field ): mixed {
		$ids    = is_array( $value ) ? $value : [];
		$format = (string) ( $field['return_format'] ?? 'array' );

		if ( 'id' === $format ) {
			return GalleryValue::shape( $ids, 'id' );
		}

		$ids    = GalleryValue::normalizeIds( $ids );
		$links  = ( 'array' === $format ) ? $this->load_links( $post_id, $field ) : [];
		$lookup = [];

		foreach ( $ids as $id ) {
			// Skip only IDs whose attachment no longer exists.
			if ( ! get_post( $id ) ) {
				continue;
			}

			if ( 'url' === $format ) {
				$url             = wp_get_attachment_url( $id );
				$lookup[ $id ]   = [ 'url' => is_string( $url ) ? $url : '' ];
				continue;
			}

			$src  = wp_get_attachment_image_src( $id, 'full' );
			$post = get_post( $id );
			// $post is guaranteed non-null here: the loop skips IDs whose
			// attachment does not exist via the get_post() guard above.
			$description = (string) $post->post_content;

			$lookup[ $id ] = [
				'url'         => $src ? $src[0] : (string) wp_get_attachment_url( $id ),
				'alt'         => get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'title'       => get_the_title( $id ),
				'caption'     => wp_get_attachment_caption( $id ),
				'description' => $description,
				'link'        => $links[ $id ] ?? '',
			];
		}

		return GalleryValue::shape( $ids, $format, $lookup );
	}

	public function update_value( $value, $post_id, array $field ): mixed {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		$ids = is_array( $value ) ? array_map( 'intval', array_filter( $value ) ) : [];

		$this->persist_metadata(
			$ids,
			$post_id,
			(string) ( $field['key'] ?? '' ),
			(string) ( $field['name'] ?? '' )
		);

		return $ids;
	}

	public function validate_value( $valid, $value, $field, $input ): mixed {
		if ( true !== $valid ) {
			return $valid;
		}

		$ids = is_array( $value ) ? $value : [];
		if ( is_string( $value ) ) {
			$ids = array_filter( explode( ',', $value ) );
		}

		$count = count( $ids );
		$min   = isset( $field['min'] ) ? (int) $field['min'] : 0;
		$max   = isset( $field['max'] ) ? (int) $field['max'] : 0;

		if ( $min > 0 && $count < $min ) {
			return sprintf(
				/* translators: %d: Minimum image count. */
				_n( 'Minimum %d image required.', 'Minimum %d images required.', $min, 'acf-repeater-gallery-extended' ),
				$min
			);
		}

		if ( $max > 0 && $count > $max ) {
			return sprintf(
				/* translators: %d: Maximum image count. */
				_n( 'Maximum %d image allowed.', 'Maximum %d images allowed.', $max, 'acf-repeater-gallery-extended' ),
				$max
			);
		}

		$filter = $this->filter_config( is_array( $field ) ? $field : [] );
		if ( $this->filter_active( $filter ) ) {
			foreach ( $ids as $raw_id ) {
				$id = (int) $raw_id;
				if ( $id <= 0 || ! get_post( $id ) ) {
					continue;
				}
				if ( ! GalleryValue::passesFilter( $this->attachment_facts( $id ), $filter ) ) {
					return sprintf(
						/* translators: %s: Image title. */
						__( '"%s" does not meet the library filter requirements for this field.', 'acf-repeater-gallery-extended' ),
						get_the_title( $id )
					);
				}
			}
		}

		return $valid;
	}

	/**
	 * Persist inline per-image metadata posted alongside the field value.
	 *
	 * Native attachment metadata (title/caption/alt/description) writes to the
	 * shared attachment post and is gated by the per-attachment edit
	 * capability. The field-scoped link is saved in namespaced post meta on the
	 * edited post. ACF verifies its own form nonce before update_value runs.
	 *
	 * @param array<int, int> $ids     Ordered attachment IDs kept in the gallery.
	 * @param int|string      $post_id Post the field value belongs to.
	 * @param string          $key     Field key.
	 * @param string          $name    Field name.
	 * @return void
	 */
	private function persist_metadata( array $ids, $post_id, string $key, string $name ): void {
		if ( '' === $key ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ACF verifies its form nonce before update_value runs.
		if ( ! isset( $_POST['arge_gallery_meta'][ $key ] ) || ! is_array( $_POST['arge_gallery_meta'][ $key ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce handled by ACF; each leaf is sanitized individually below.
		$raw = (array) wp_unslash( $_POST['arge_gallery_meta'][ $key ] );

		$links = [];

		foreach ( $ids as $raw_id ) {
			$id = (int) $raw_id;
			if ( $id <= 0 || ! isset( $raw[ $id ] ) || ! is_array( $raw[ $id ] ) ) {
				continue;
			}
			$entry = $raw[ $id ];

			// Field-scoped link travels with the field value on the edited
			// post, not the shared attachment, so no edit_post cap is needed.
			if ( isset( $entry['link'] ) ) {
				$link = esc_url_raw( (string) $entry['link'] );
				if ( '' !== $link ) {
					$links[ $id ] = $link;
				}
			}

			// Native attachment metadata is shared across every use of the
			// attachment, so writing it requires the per-attachment edit
			// capability (FR-SEC-2 / FR-ADMIN-3).
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}

			$postarr = [ 'ID' => $id ];
			$update  = false;

			if ( isset( $entry['title'] ) ) {
				$postarr['post_title'] = sanitize_text_field( (string) $entry['title'] );
				$update                = true;
			}
			if ( isset( $entry['caption'] ) ) {
				$postarr['post_excerpt'] = sanitize_textarea_field( (string) $entry['caption'] );
				$update                  = true;
			}
			if ( isset( $entry['description'] ) ) {
				$postarr['post_content'] = wp_kses_post( (string) $entry['description'] );
				$update                  = true;
			}
			if ( $update ) {
				wp_update_post( $postarr );
			}
			if ( isset( $entry['alt'] ) ) {
				update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $entry['alt'] ) );
			}
		}

		if ( '' === $name || ! is_numeric( $post_id ) || (int) $post_id <= 0 ) {
			return;
		}

		$meta_key = self::LINK_META_PREFIX . $name;
		if ( ! empty( $links ) ) {
			update_post_meta( (int) $post_id, $meta_key, $links );
		} else {
			delete_post_meta( (int) $post_id, $meta_key );
		}
	}

	/**
	 * Load the field-scoped per-image link map for the given post/field.
	 *
	 * @param int|string           $post_id Post the field value belongs to.
	 * @param array<string, mixed> $field   Field config.
	 * @return array<int, string> Map of attachment ID => link URL.
	 */
	private function load_links( $post_id, array $field ): array {
		$name = (string) ( $field['name'] ?? '' );
		if ( '' === $name || ! is_numeric( $post_id ) || (int) $post_id <= 0 ) {
			return [];
		}

		$meta = get_post_meta( (int) $post_id, self::LINK_META_PREFIX . $name, true );
		if ( ! is_array( $meta ) ) {
			return [];
		}

		$out = [];
		foreach ( $meta as $id => $link ) {
			$out[ (int) $id ] = (string) $link;
		}
		return $out;
	}

	/**
	 * Build the library-filter config consumed by GalleryValue::passesFilter().
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return array<string, mixed>
	 */
	private function filter_config( array $field ): array {
		return [
			'allowed_mimes' => $this->parse_mime_tokens( (string) ( $field['mime_types'] ?? '' ) ),
			'min_size'      => $this->size_bytes( $field['min_size'] ?? 0 ),
			'max_size'      => $this->size_bytes( $field['max_size'] ?? 0 ),
			'min_width'     => (int) ( $field['min_width'] ?? 0 ),
			'max_width'     => (int) ( $field['max_width'] ?? 0 ),
			'min_height'    => (int) ( $field['min_height'] ?? 0 ),
			'max_height'    => (int) ( $field['max_height'] ?? 0 ),
		];
	}

	/**
	 * Whether any library-filter constraint is set.
	 *
	 * @param array<string, mixed> $filter Filter config from filter_config().
	 * @return bool
	 */
	private function filter_active( array $filter ): bool {
		if ( ! empty( $filter['allowed_mimes'] ) ) {
			return true;
		}
		foreach ( [ 'min_size', 'max_size', 'min_width', 'max_width', 'min_height', 'max_height' ] as $key ) {
			if ( (int) ( $filter[ $key ] ?? 0 ) > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Collect the facts GalleryValue::passesFilter() needs for one attachment.
	 *
	 * @param int $id Attachment ID.
	 * @return array{mime: string, filesize: int, width: int, height: int}
	 */
	private function attachment_facts( int $id ): array {
		$meta     = wp_get_attachment_metadata( $id );
		$meta     = is_array( $meta ) ? $meta : [];
		$filesize = isset( $meta['filesize'] ) ? (int) $meta['filesize'] : 0;

		if ( $filesize <= 0 ) {
			$file = get_attached_file( $id );
			if ( is_string( $file ) && '' !== $file && file_exists( $file ) ) {
				$bytes    = filesize( $file );
				$filesize = is_int( $bytes ) ? $bytes : 0;
			}
		}

		return [
			'mime'     => (string) get_post_mime_type( $id ),
			'filesize' => $filesize,
			'width'    => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'height'   => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
		];
	}

	/**
	 * Parse the mime_types setting into lowercase tokens (extensions or MIME
	 * types) for the server-side filter predicate.
	 *
	 * @param string $raw Raw setting value.
	 * @return array<int, string>
	 */
	private function parse_mime_tokens( string $raw ): array {
		$parts = preg_split( '/[\s,|]+/', strtolower( trim( $raw ) ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return [];
		}
		return array_values( array_unique( $parts ) );
	}

	/**
	 * Resolve the mime_types setting into full MIME strings for the wp.media
	 * library query (which matches on real MIME types, not extensions).
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return array<int, string>
	 */
	private function query_mime_types( array $field ): array {
		$tokens = $this->parse_mime_tokens( (string) ( $field['mime_types'] ?? '' ) );
		if ( empty( $tokens ) ) {
			return [];
		}

		$mime_map = wp_get_mime_types();
		$out      = [];

		foreach ( $tokens as $token ) {
			if ( false !== strpos( $token, '/' ) ) {
				$out[] = $token;
				continue;
			}
			foreach ( $mime_map as $exts => $mime ) {
				if ( in_array( $token, explode( '|', $exts ), true ) ) {
					$out[] = $mime;
				}
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Convert a megabyte setting value to whole bytes.
	 *
	 * @param mixed $mb Megabytes (numeric).
	 * @return int
	 */
	private function size_bytes( $mb ): int {
		$mb = is_numeric( $mb ) ? (float) $mb : 0.0;
		if ( $mb <= 0 ) {
			return 0;
		}
		return (int) round( $mb * 1024 * 1024 );
	}

	/**
	 * Resolve the configured insert position, defaulting to append.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return string 'prepend' or 'append'.
	 */
	private function insert_position( array $field ): string {
		return 'prepend' === ( $field['insert'] ?? 'append' ) ? 'prepend' : 'append';
	}

	/**
	 * Current post ID from ACF form data (0 when not in a post context).
	 *
	 * @return int
	 */
	private function current_post_id(): int {
		$post_id = acf_get_form_data( 'post_id' );
		return is_numeric( $post_id ) ? (int) $post_id : 0;
	}

	public function input_admin_enqueue_scripts(): void {
		// Assets are enqueued centrally by ARGE\Admin\Assets.
	}
}
