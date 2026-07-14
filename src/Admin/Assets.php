<?php

declare( strict_types = 1 );

namespace ARGE\Admin;

/**
 * Enqueue admin assets for ACF field screens.
 */
final class Assets {

	public function init(): void {
		add_action( 'acf/input/admin_enqueue_scripts', [ $this, 'enqueue_field_assets' ] );
		add_action( 'acf/field_group/admin_enqueue_scripts', [ $this, 'enqueue_field_assets' ] );
	}

	/**
	 * Enqueue repeater and gallery admin assets.
	 *
	 * @return void
	 */
	public function enqueue_field_assets(): void {
		$this->enqueue_script_set(
            'arge-repeater-admin',
            'repeater-admin',
            [
				'addRow'    => __( 'Add Row', 'acf-repeater-gallery-extended' ),
				'removeRow' => __( 'Remove Row', 'acf-repeater-gallery-extended' ),
				'moveUp'    => __( 'Move Up', 'acf-repeater-gallery-extended' ),
				'moveDown'  => __( 'Move Down', 'acf-repeater-gallery-extended' ),
				'row'       => __( 'Row', 'acf-repeater-gallery-extended' ),
				'prevPage'  => __( 'Previous', 'acf-repeater-gallery-extended' ),
				'nextPage'  => __( 'Next', 'acf-repeater-gallery-extended' ),
				'page'      => __( 'Page', 'acf-repeater-gallery-extended' ),
				'of'        => __( 'of', 'acf-repeater-gallery-extended' ),
			]
            );

		$this->enqueue_script_set(
            'arge-gallery-admin',
            'gallery-admin',
            [
				'addImages'   => __( 'Add to Gallery', 'acf-repeater-gallery-extended' ),
				'select'      => __( 'Select Images', 'acf-repeater-gallery-extended' ),
				'removeImage' => __( 'Remove image', 'acf-repeater-gallery-extended' ),
				'editImage'   => __( 'Edit image details', 'acf-repeater-gallery-extended' ),
				'title'       => __( 'Title', 'acf-repeater-gallery-extended' ),
				'caption'     => __( 'Caption', 'acf-repeater-gallery-extended' ),
				'alt'         => __( 'Alternative Text', 'acf-repeater-gallery-extended' ),
				'description' => __( 'Description', 'acf-repeater-gallery-extended' ),
				'link'        => __( 'Link', 'acf-repeater-gallery-extended' ),
				/* translators: %d: Number of images skipped by the field filter. */
				'filterRejected' => __( '%d image(s) were skipped because they do not meet this field\'s library filter.', 'acf-repeater-gallery-extended' ),
				'bulkHeading'    => __( 'Bulk edit selected', 'acf-repeater-gallery-extended' ),
				'selectAll'      => __( 'Select all', 'acf-repeater-gallery-extended' ),
				'applyToSelected' => __( 'Apply to selected', 'acf-repeater-gallery-extended' ),
				'sortFilename'   => __( 'Sort by filename', 'acf-repeater-gallery-extended' ),
				'sortDate'       => __( 'Sort by date', 'acf-repeater-gallery-extended' ),
				'reverseOrder'   => __( 'Reverse order', 'acf-repeater-gallery-extended' ),
				'noSelection'    => __( 'Select at least one image first.', 'acf-repeater-gallery-extended' ),
				'noChanges'      => __( 'Enter a caption, alt text, or link to apply.', 'acf-repeater-gallery-extended' ),
				'bulkError'      => __( 'Bulk update failed. Please try again.', 'acf-repeater-gallery-extended' ),
				/* translators: 1: number of images updated, 2: number that failed. */
				'bulkResult'     => __( '%1$d updated, %2$d failed.', 'acf-repeater-gallery-extended' ),
			],
			[ 'media-editor', 'media-views' ],
			[
				'nonce'   => wp_create_nonce( 'arge_gallery_bulk' ),
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			]
            );

		$this->enqueue_script_set(
			'arge-oembed-admin',
			'oembed-admin',
			[
				'loading'      => __( 'Loading preview…', 'acf-repeater-gallery-extended' ),
				'empty'        => __( 'No embed yet. Paste a URL above to preview it.', 'acf-repeater-gallery-extended' ),
				'notEmbeddable' => __( 'This URL could not be embedded.', 'acf-repeater-gallery-extended' ),
			],
			[],
			[
				'nonce'   => wp_create_nonce( 'arge_oembed_preview' ),
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			]
		);

		// Clone (Extended): the cloned subfields are real ACF fields rendered
		// server-side, so the only client behaviour is the group-mode collapse
		// toggle — no localized strings needed.
		$this->enqueue_script_set( 'arge-clone-admin', 'clone-admin' );

		// Flexible Content (Extended): rows are cloned from server-rendered
		// per-layout templates, so the UI needs no localized strings — every
		// label is already in the markup.
		$this->enqueue_script_set( 'arge-flexible-admin', 'flexible-admin' );
	}

	/**
	 * Enqueue a JS/CSS pair from the build directory.
	 *
	 * @param string               $handle       Script/style handle.
	 * @param string               $file         Base filename (without extension).
	 * @param array<string, mixed> $localize     Data to localize.
	 * @param string[]             $dependencies Script dependencies.
	 * @return void
	 */
	/**
	 * Convert a kebab-case handle to camelCase.
	 *
	 * @param string $handle Handle to convert.
	 * @return string
	 */
	private function camelize( string $handle ): string {
		return lcfirst( str_replace( ' ', '', ucwords( str_replace( '-', ' ', $handle ) ) ) );
	}

	/**
	 * Enqueue a JS/CSS pair from the build directory.
	 *
	 * @param string               $handle       Script/style handle.
	 * @param string               $file         Base filename (without extension).
	 * @param array<string, mixed> $localize     Data to localize under 'strings'.
	 * @param string[]             $dependencies Script dependencies.
	 * @param array<string, mixed> $extra        Extra top-level localized data
	 *        (e.g. nonce, ajaxUrl) merged alongside 'strings'.
	 * @return void
	 */
	private function enqueue_script_set( string $handle, string $file, array $localize = [], array $dependencies = [], array $extra = [] ): void {
		$asset_file = ARGE_PLUGIN_DIR . 'build/' . $file . '.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			$handle,
			ARGE_PLUGIN_URL . 'build/' . $file . '.js',
			array_merge( $dependencies, $asset['dependencies'] ?? [] ),
			$asset['version'] ?? ARGE_VERSION,
			true
		);

		wp_enqueue_style(
			$handle,
			ARGE_PLUGIN_URL . 'build/' . $file . '.css',
			[],
			$asset['version'] ?? ARGE_VERSION
		);

		if ( ! empty( $localize ) || ! empty( $extra ) ) {
			wp_localize_script(
                $handle,
                $this->camelize( $handle ),
                array_merge( [ 'strings' => $localize ], $extra )
                );
		}
	}
}
