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
			] 
            );

		$this->enqueue_script_set(
            'arge-gallery-admin',
            'gallery-admin',
            [
				'addImages'   => __( 'Add to Gallery', 'acf-repeater-gallery-extended' ),
				'select'      => __( 'Select Images', 'acf-repeater-gallery-extended' ),
				'removeImage' => __( 'Remove image', 'acf-repeater-gallery-extended' ),
			],
			[ 'media-editor', 'media-views' ] 
            );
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
	 * @param array<string, mixed> $localize     Data to localize.
	 * @param string[]             $dependencies Script dependencies.
	 * @return void
	 */
	private function enqueue_script_set( string $handle, string $file, array $localize = [], array $dependencies = [] ): void {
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

		if ( ! empty( $localize ) ) {
			wp_localize_script(
                $handle,
                $this->camelize( $handle ) . 'Admin',
                [
					'strings' => $localize,
				] 
                );
		}
	}
}
