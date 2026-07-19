<?php

declare( strict_types = 1 );

namespace ARGE\Fields;

use ARGE\Cloner\CloneConfig;

/**
 * Clone (Extended) field type for ACF free.
 *
 * Reuses existing field groups / fields on demand. Selected targets live in the
 * per-field option `arge_clone_targets_{field_key}` (ADR 0003), written by the
 * nonce + capability guarded `arge_save_clone_targets` AJAX endpoint;
 * resolve_clone_fields() reads that option and is the single source of truth for
 * EVERY value-lifecycle method (render / load / update / format).
 *
 * Storage (decisions/0010, amended by Slice E1): cloned values are stored
 * self-contained and prefixed — `{clone_field_name}_{sub_field_name}` on the
 * edited post — EXCEPT in Seamless display mode with "Prefix Field Names" off,
 * where they are stored UNPREFIXED as parent-level siblings (`{sub_name}` +
 * `_{sub_name}`), so a plain `get_field( 'sub_name' )` resolves them like ACF
 * Pro seamless. Reads fall back from the unprefixed key to the historical
 * prefixed key (mode switches stay readable); old meta is never deleted.
 */
final class CloneField extends \acf_field {

	/** Per-field option prefix holding the selected clone targets. */
	public const TARGETS_OPTION_PREFIX = 'arge_clone_targets_';

	/**
	 * Source field types that cannot be cloned. Both keep their values across
	 * many meta keys derived from their OWN field name, which this field's
	 * prefixed storage cannot express — cloning them would silently read/write
	 * the wrong meta. Skipped at resolve time instead (see decisions/0010).
	 * `clone_ext` additionally guards against clone recursion.
	 */
	private const UNSUPPORTED_TYPES = [ 'repeater_ext', 'clone_ext' ];

	public function initialize(): void {
		$this->name     = 'clone_ext';
		$this->label    = __( 'Clone (Extended)', 'acf-repeater-gallery-extended' );
		$this->category = 'layout';
		$this->defaults = [
			'clone_targets' => [],
			'display'       => CloneConfig::MODE_GROUP,
			'prefix_label'  => 0,
			'prefix_name'   => 1,
		];
	}

	public function render_field_settings( array $field ): void {
		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Display', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Group renders the cloned fields inside a labelled group. Seamless renders them inline, as if they were direct fields of this field group; with "Prefix Field Names" off, seamless also stores the values under their own names, like real parent fields.', 'acf-repeater-gallery-extended' ),
				'type'         => 'radio',
				'name'         => 'display',
				'choices'      => [
					CloneConfig::MODE_GROUP    => __( 'Group', 'acf-repeater-gallery-extended' ),
					CloneConfig::MODE_SEAMLESS => __( 'Seamless', 'acf-repeater-gallery-extended' ),
				],
				'layout'       => 'horizontal',
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Prefix Field Labels', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Show cloned labels as "{this label} {cloned label}".', 'acf-repeater-gallery-extended' ),
				'type'         => 'true_false',
				'name'         => 'prefix_label',
				'ui'           => 1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Prefix Field Names', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Expose cloned values under "{this name}_{cloned name}" in the formatted value. Turn off to expose them under their own name. In Seamless display, turning this off also stores the values unprefixed, so get_field( \'cloned name\' ) resolves them directly.', 'acf-repeater-gallery-extended' ),
				'type'         => 'true_false',
				'name'         => 'prefix_name',
				'ui'           => 1,
			]
		);

		$this->render_targets_setting( $field );
	}

	/**
	 * Clone-target picker. Stored in a dedicated per-field option and saved over
	 * AJAX, because ACF free's field-group save pipeline does not reliably persist
	 * custom complex settings (ADR 0003 — same approach as the repeater's subfield
	 * editor).
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return void
	 */
	private function render_targets_setting( array $field ): void {
		$field_key = (string) ( $field['key'] ?? '' );
		$selected  = CloneConfig::sanitizeTargets( get_option( self::TARGETS_OPTION_PREFIX . $field_key, [] ) );

		$selected_values = [];
		foreach ( $selected as $target ) {
			$selected_values[] = $target['type'] . ':' . $target['id'];
		}

		$groups = function_exists( 'acf_get_field_groups' ) ? acf_get_field_groups() : [];
		?>
		<div class="acf-field arge-clone-setting" data-name="arge_clone_targets">
			<div class="acf-label">
				<label><?php esc_html_e( 'Clone Targets', 'acf-repeater-gallery-extended' ); ?></label>
				<p class="description"><?php esc_html_e( 'Select the field groups and/or individual fields to clone. Changes save instantly. Repeater (Extended) and Clone (Extended) fields cannot be cloned.', 'acf-repeater-gallery-extended' ); ?></p>
			</div>
			<div class="acf-input">
				<div class="arge-clone-targets" data-field-key="<?php echo esc_attr( $field_key ); ?>">
					<select class="arge-clone-targets__select" multiple size="10">
						<optgroup label="<?php esc_attr_e( 'Field Groups', 'acf-repeater-gallery-extended' ); ?>">
							<?php foreach ( $groups as $group ) : ?>
								<?php
								$group_key = (string) ( $group['key'] ?? '' );
								if ( '' === $group_key ) {
									continue;
								}
								$value = 'group:' . $group_key;
								?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( in_array( $value, $selected_values, true ) ); ?>>
									<?php echo esc_html( (string) ( $group['title'] ?? $group_key ) ); ?>
								</option>
							<?php endforeach; ?>
						</optgroup>
						<?php
						foreach ( $groups as $group ) :
							$group_key = (string) ( $group['key'] ?? '' );
							if ( '' === $group_key ) {
								continue;
							}
							$group_fields = function_exists( 'acf_get_fields' ) ? acf_get_fields( $group_key ) : [];
							if ( empty( $group_fields ) ) {
								continue;
							}
							?>
							<optgroup label="<?php echo esc_attr( (string) ( $group['title'] ?? $group_key ) ); ?>">
								<?php
								foreach ( $group_fields as $group_field ) :
									$source_key = (string) ( $group_field['key'] ?? '' );
									if ( '' === $source_key || $source_key === $field_key ) {
										continue;
									}
									if ( in_array( (string) ( $group_field['type'] ?? '' ), self::UNSUPPORTED_TYPES, true ) ) {
										continue;
									}
									$value = 'field:' . $source_key;
									?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( in_array( $value, $selected_values, true ) ); ?>>
										<?php echo esc_html( (string) ( $group_field['label'] ?? $source_key ) ); ?>
									</option>
								<?php endforeach; ?>
							</optgroup>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Hold Ctrl / Cmd to select more than one.', 'acf-repeater-gallery-extended' ); ?></p>
					<span class="arge-clone-targets__status" aria-live="polite"></span>
				</div>
				<script>
				(function(){
					var fieldKey = '<?php echo esc_js( $field_key ); ?>';
					var nonce    = '<?php echo esc_js( wp_create_nonce( 'arge_clone_targets' ) ); ?>';
					var saved    = '<?php echo esc_js( __( 'Saved.', 'acf-repeater-gallery-extended' ) ); ?>';
					var failed   = '<?php echo esc_js( __( 'Could not save clone targets.', 'acf-repeater-gallery-extended' ) ); ?>';

					var container = document.querySelector('.arge-clone-targets[data-field-key="'+fieldKey+'"]');
					if(!container){ return; }
					var select = container.querySelector('.arge-clone-targets__select');
					var status = container.querySelector('.arge-clone-targets__status');
					if(!select){ return; }

					select.addEventListener('change', function(){
						var targets = Array.prototype.slice.call(select.selectedOptions).map(function(o){ return o.value; });
						var fd = new FormData();
						fd.append('action', 'arge_save_clone_targets');
						fd.append('nonce', nonce);
						fd.append('field_key', fieldKey);
						fd.append('targets', JSON.stringify(targets));
						window.fetch(ajaxurl, {method:'POST', body:fd, credentials:'same-origin'})
							.then(function(r){ return r.json(); })
							.then(function(j){ if(status){ status.textContent = (j && j.success) ? saved : failed; } })
							.catch(function(){ if(status){ status.textContent = failed; } });
					});
				})();
				</script>
			</div>
		</div>
		<?php
	}

	public function render_field( array $field ): void {
		$sub_fields = $this->resolve_clone_fields( $field );
		$mode       = CloneConfig::resolveMode( $field );
		$values     = is_array( $field['value'] ?? null ) ? $field['value'] : [];

		printf(
			'<div class="arge-clone arge-clone--%1$s" data-key="%2$s" data-display="%1$s">',
			esc_attr( $mode ),
			esc_attr( (string) ( $field['key'] ?? '' ) )
		);

		if ( empty( $sub_fields ) ) {
			printf(
				'<p class="arge-clone__empty">%s</p>',
				esc_html__( 'No clone targets selected yet. Pick a field group or field in this field\'s settings.', 'acf-repeater-gallery-extended' )
			);
			echo '</div>';
			return;
		}

		if ( CloneConfig::MODE_GROUP === $mode ) {
			$group_label = (string) ( $field['label'] ?? '' );
			echo '<div class="arge-clone__header">';
			printf(
				'<button type="button" class="arge-clone__toggle" aria-expanded="true"><span class="arge-clone__caret" aria-hidden="true"></span><span class="arge-clone__label">%s</span></button>',
				esc_html( '' === $group_label ? __( 'Cloned fields', 'acf-repeater-gallery-extended' ) : $group_label )
			);
			echo '</div>';
		}

		echo '<div class="arge-clone__fields">';
		foreach ( $sub_fields as $sub_field ) {
			// Inputs post as acf[{clone_key}][{cloned_sub_key}] — the same prefix
			// mechanism the repeater uses for its subfields.
			$sub_field['prefix'] = ( $field['prefix'] ?? '' ) . '[' . ( $field['key'] ?? '' ) . ']';
			$sub_field['value']  = $values[ $sub_field['key'] ] ?? $values[ $sub_field['name'] ] ?? null;
			acf_render_field_wrap( $sub_field );
		}
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Load the cloned values from their storage meta keys (prefixed, or
	 * unprefixed in seamless-unprefixed mode). Routed through
	 * resolve_clone_fields() so the option stays the single source of truth.
	 *
	 * Returns an array keyed by cloned subfield KEY (matching the repeater's raw
	 * row convention); format_value converts to name-keyed output.
	 *
	 * @param mixed                $value   Raw meta value of the clone field itself.
	 * @param int|string           $post_id Post id.
	 * @param array<string, mixed> $field   Field config.
	 * @return mixed
	 */
	public function load_value( $value, $post_id, array $field ): mixed {
		$sub_fields = $this->resolve_clone_fields( $field );
		if ( empty( $sub_fields ) ) {
			return [];
		}

		$field_name  = (string) ( $field['name'] ?? '' );
		$mode        = CloneConfig::resolveMode( $field );
		$prefix_name = CloneConfig::prefixName( $field );
		$loaded      = [];

		foreach ( $sub_fields as $sub_field ) {
			$sub_name = (string) $sub_field['name'];
			$meta_key = CloneConfig::storageName( $field_name, $sub_name, $mode, $prefix_name );
			$raw      = get_post_meta( $post_id, $meta_key, true );

			// Migration-safe read (decisions/0010, E1 amendment): after a switch to
			// seamless-unprefixed storage, values saved under the historical
			// prefixed key stay readable. Old meta is never deleted.
			$legacy = CloneConfig::legacyStorageName( $field_name, $sub_name, $mode, $prefix_name );
			if ( null !== $legacy && ! metadata_exists( 'post', (int) $post_id, $meta_key ) ) {
				$raw = get_post_meta( $post_id, $legacy, true );
			}

			// Run the value through ACF's load_value filter chain so each cloned
			// field type normalizes its own stored value (the mirror image of the
			// acf/update_value filter used on save).
			// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- ACF core hook.
			$loaded[ $sub_field['key'] ] = apply_filters( 'acf/load_value', $raw, $post_id, $sub_field );
		}

		return $loaded;
	}

	/**
	 * Store each cloned value under its storage meta key — prefixed, or the
	 * plain subfield name in seamless-unprefixed mode (decisions/0010, E1).
	 * Values arrive keyed by cloned subfield key (admin POST) or by subfield
	 * name / prefixed name (programmatic update_field).
	 *
	 * @param mixed                $value   Posted value.
	 * @param int|string           $post_id Post id.
	 * @param array<string, mixed> $field   Field config.
	 * @return mixed Number of cloned values written.
	 */
	public function update_value( $value, $post_id, array $field ): mixed {
		$sub_fields = $this->resolve_clone_fields( $field );
		if ( empty( $sub_fields ) ) {
			return 0;
		}

		$posted      = is_array( $value ) ? $value : [];
		$field_name  = (string) ( $field['name'] ?? '' );
		$mode        = CloneConfig::resolveMode( $field );
		$prefix_name = CloneConfig::prefixName( $field );
		$unprefixed  = CloneConfig::storesUnprefixed( $mode, $prefix_name );
		$stored      = 0;

		foreach ( $sub_fields as $sub_field ) {
			$sub_key  = (string) $sub_field['key'];
			$sub_name = (string) $sub_field['name'];
			$meta_key = CloneConfig::storageName( $field_name, $sub_name, $mode, $prefix_name );

			$raw = null;
			foreach ( [ $sub_key, $sub_name, CloneConfig::prefixedName( $field_name, $sub_name ) ] as $candidate ) {
				if ( array_key_exists( $candidate, $posted ) ) {
					$raw = $posted[ $candidate ];
					break;
				}
			}

			if ( null === $raw ) {
				// Prefixed storage owns its meta namespace, so an un-posted
				// subfield's rows can be cleared. Unprefixed (seamless) storage
				// shares the post's top-level namespace with real fields — never
				// delete there: a real sibling of the same name may own the row,
				// and a save must never drop values the user didn't edit.
				if ( ! $unprefixed ) {
					delete_post_meta( $post_id, $meta_key );
					delete_post_meta( $post_id, '_' . $meta_key );
				}
				continue;
			}

			// Sanitize/normalize through ACF's update_value filter chain — never by
			// calling the field object's update_value() method, which core field
			// classes (text, etc.) do not define and which therefore fatals.
			// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- ACF core hook.
			$raw = apply_filters( 'acf/update_value', $raw, $post_id, $sub_field, $raw );

			update_post_meta( $post_id, $meta_key, $raw );
			update_post_meta( $post_id, '_' . $meta_key, $sub_key );
			++$stored;
		}

		return $stored;
	}

	/**
	 * Format the cloned values for template use. Keys are the prefixed name when
	 * "Prefix Field Names" is on, the plain cloned name otherwise.
	 *
	 * @param mixed                $value   Loaded (key-keyed) values.
	 * @param int|string           $post_id Post id.
	 * @param array<string, mixed> $field   Field config.
	 * @return mixed
	 */
	public function format_value( $value, $post_id, array $field ): mixed {
		$sub_fields = $this->resolve_clone_fields( $field );
		if ( empty( $sub_fields ) ) {
			return [];
		}

		$raw_values = is_array( $value ) ? $value : [];
		$field_name = (string) ( $field['name'] ?? '' );
		$prefix     = CloneConfig::prefixName( $field );

		$formatted = [];
		foreach ( $sub_fields as $sub_field ) {
			$sub_name = (string) $sub_field['name'];
			$raw      = $raw_values[ $sub_field['key'] ] ?? $raw_values[ $sub_name ] ?? null;
			$out_name = CloneConfig::outputName( $field_name, $sub_name, $prefix );

			$formatted[ $out_name ] = acf_format_value( $raw, $post_id, $sub_field );
		}

		return $formatted;
	}

	public function input_admin_enqueue_scripts(): void {
		// Assets are enqueued centrally by ARGE\Admin\Assets.
	}

	/**
	 * Resolve the effective cloned subfields for EVERY lifecycle method
	 * (render / load / update / format). Single source of truth.
	 *
	 * The per-field option written by the settings picker wins; `clone_targets`
	 * on the field config is only a fallback, so a stale copy persisted into the
	 * field definition can never shadow it (ADR 0003).
	 *
	 * @param array<string, mixed> $field Clone field config.
	 * @return array<int, array<string, mixed>>
	 */
	private function resolve_clone_fields( array $field ): array {
		$targets = $this->resolve_targets( $field );
		if ( empty( $targets ) ) {
			return [];
		}

		$clone_key    = (string) ( $field['key'] ?? '' );
		$clone_label  = (string) ( $field['label'] ?? '' );
		$prefix_label = CloneConfig::prefixLabel( $field );

		$resolved = [];
		$seen     = [];

		foreach ( $this->collect_source_fields( $targets ) as $source ) {
			$source_key  = (string) ( $source['key'] ?? '' );
			$source_name = (string) ( $source['name'] ?? '' );
			$source_type = (string) ( $source['type'] ?? '' );

			if ( '' === $source_key || '' === $source_name ) {
				continue;
			}
			// Never clone this field itself (a group containing the clone field may
			// legitimately be a target) and never clone an unsupported type.
			if ( $source_key === $clone_key || in_array( $source_type, self::UNSUPPORTED_TYPES, true ) ) {
				continue;
			}
			if ( isset( $seen[ $source_key ] ) ) {
				continue;
			}
			$seen[ $source_key ] = true;

			$source_label = (string) ( $source['label'] ?? $source_name );

			$sub_field           = $source;
			$sub_field['key']    = CloneConfig::cloneKey( $clone_key, $source_key );
			$sub_field['name']   = $source_name;
			$sub_field['label']  = $prefix_label
				? CloneConfig::prefixedLabel( $clone_label, $source_label )
				: $source_label;
			$sub_field['parent'] = $clone_key;
			$sub_field['prefix'] = (string) ( $field['prefix'] ?? '' );
			$sub_field['value']  = null;

			// Merge in the field type's own defaults so ACF's render/format
			// callbacks find every setting they expect (same as the repeater).
			if ( function_exists( 'acf_validate_field' ) ) {
				$sub_field = acf_validate_field( $sub_field );
			}

			$resolved[] = $sub_field;
		}

		return $resolved;
	}

	/**
	 * Expand clone targets into their source field configs.
	 *
	 * @param array<int, array{type: string, id: string}> $targets Sanitized targets.
	 * @return array<int, array<string, mixed>>
	 */
	private function collect_source_fields( array $targets ): array {
		$sources = [];

		foreach ( $targets as $target ) {
			if ( 'group' === $target['type'] ) {
				$group_fields = function_exists( 'acf_get_fields' ) ? acf_get_fields( $target['id'] ) : [];
				if ( ! is_array( $group_fields ) ) {
					continue;
				}
				foreach ( $group_fields as $group_field ) {
					if ( is_array( $group_field ) ) {
						$sources[] = $group_field;
					}
				}
				continue;
			}

			$source = function_exists( 'acf_get_field' ) ? acf_get_field( $target['id'] ) : null;
			if ( is_array( $source ) ) {
				$sources[] = $source;
			}
		}

		return $sources;
	}

	/**
	 * Read the clone targets: per-field option first (source of truth), field
	 * config second (fallback).
	 *
	 * @param array<string, mixed> $field Clone field config.
	 * @return array<int, array{type: string, id: string}>
	 */
	private function resolve_targets( array $field ): array {
		$field_key = (string) ( $field['key'] ?? '' );

		if ( '' !== $field_key ) {
			$from_option = CloneConfig::sanitizeTargets(
				get_option( self::TARGETS_OPTION_PREFIX . $field_key, [] )
			);
			if ( ! empty( $from_option ) ) {
				return $from_option;
			}
		}

		return CloneConfig::sanitizeTargets( $field['clone_targets'] ?? [] );
	}
}
