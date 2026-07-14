<?php

declare( strict_types = 1 );

namespace ARGE\Fields;

use ARGE\Flexible\LayoutStore;
use ARGE\Repeater\RowRules;

/**
 * Flexible Content (Extended) field type for ACF free.
 *
 * A repeater whose rows can each use a different named layout, every layout
 * owning its own subfields. Storage matches ACF Pro exactly (see
 * ARGE\Flexible\LayoutStore and decisions/0011), so `have_rows()`,
 * `get_row_layout()` and `get_sub_field()` work unchanged in templates.
 *
 * Layout definitions live in the per-field option
 * `arge_flexible_layouts_{field_key}` (ADR 0003), written by the nonce +
 * capability guarded `arge_save_flexible_layouts` AJAX endpoint, because ACF
 * free's field-group save pipeline does not reliably persist complex custom
 * settings. `resolve_layouts()` reads that option and is the single source of
 * truth for EVERY value-lifecycle method (render / load / update / format /
 * validate).
 */
final class FlexibleContentField extends \acf_field {

	/** Per-field option prefix holding the layout definitions. */
	public const LAYOUTS_OPTION_PREFIX = 'arge_flexible_layouts_';

	public function initialize(): void {
		$this->name     = 'flexible_ext';
		$this->label    = __( 'Flexible Content (Extended)', 'acf-repeater-gallery-extended' );
		$this->category = 'layout';
		$this->defaults = [
			'min'          => 0,
			'max'          => 0,
			'button_label' => __( 'Add Row', 'acf-repeater-gallery-extended' ),
			'layouts'      => [],
		];

		// Resolve a sub field within the CURRENT row's layout. ACF's default
		// resolver searches $field['sub_fields'] and stops at the first name
		// match, which would return the wrong layout's subfield (and therefore
		// the wrong key, and therefore a null value) whenever two layouts share
		// a subfield name — e.g. two layouts that both define `title`.
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- ACF core hook variation.
		add_filter( 'acf/get_sub_field/type=flexible_ext', [ $this, 'resolve_row_sub_field' ], 10, 3 );
	}

	public function render_field_settings( array $field ): void {
		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Minimum Layouts', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Minimum number of rows overall. Leave 0 for no minimum.', 'acf-repeater-gallery-extended' ),
				'type'         => 'number',
				'name'         => 'min',
				'min'          => 0,
				'step'         => 1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Maximum Layouts', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Maximum number of rows overall. Leave 0 for no limit.', 'acf-repeater-gallery-extended' ),
				'type'         => 'number',
				'name'         => 'max',
				'min'          => 0,
				'step'         => 1,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Button Label', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'text',
				'name'         => 'button_label',
				'placeholder'  => __( 'Add Row', 'acf-repeater-gallery-extended' ),
			]
		);

		$this->render_layouts_setting( $field );
	}

	/**
	 * Layouts editor. Each layout has a name, label, display mode, its own
	 * min/max, and its own subfields. Stored in a dedicated per-field option and
	 * saved instantly over AJAX (ADR 0003 — same approach as the repeater's
	 * subfield editor and the clone field's target picker).
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return void
	 */
	private function render_layouts_setting( array $field ): void {
		$field_key = (string) ( $field['key'] ?? '' );
		$layouts   = LayoutStore::normalizeLayouts(
			get_option( self::LAYOUTS_OPTION_PREFIX . $field_key, [] ),
			$field_key
		);
		?>
		<div class="acf-field arge-flexible-setting" data-name="arge_flexible_layouts">
			<div class="acf-label">
				<label><?php esc_html_e( 'Layouts', 'acf-repeater-gallery-extended' ); ?></label>
				<p class="description"><?php esc_html_e( 'Define the layouts a row can use, and the sub fields inside each one. Changes save instantly.', 'acf-repeater-gallery-extended' ); ?></p>
			</div>
			<div class="acf-input">
				<div class="arge-flexible-layouts" data-field-key="<?php echo esc_attr( $field_key ); ?>">
					<div class="arge-flexible-layouts__items"></div>
					<div class="arge-flexible-layouts__add">
						<input type="text" class="arge-flexible-layout-name" placeholder="<?php esc_attr_e( 'Layout Name', 'acf-repeater-gallery-extended' ); ?>" />
						<input type="text" class="arge-flexible-layout-label" placeholder="<?php esc_attr_e( 'Layout Label', 'acf-repeater-gallery-extended' ); ?>" />
						<button type="button" class="button button-primary arge-flexible-layout-add"><?php esc_html_e( 'Add Layout', 'acf-repeater-gallery-extended' ); ?></button>
					</div>
					<span class="arge-flexible-layouts__status" aria-live="polite"></span>
				</div>
				<script>
				(function(){
					var fieldKey = <?php echo wp_json_encode( $field_key ); ?>;
					var nonce    = <?php echo wp_json_encode( wp_create_nonce( 'arge_flexible_layouts' ) ); ?>;
					var layouts  = <?php echo wp_json_encode( $layouts ); ?> || [];
					var types    = <?php echo wp_json_encode( self::sub_field_types() ); ?>;
					var i18n     = <?php echo wp_json_encode( self::settings_strings() ); ?>;

					var container = document.querySelector('.arge-flexible-layouts[data-field-key="'+fieldKey+'"]');
					if(!container){ return; }
					var items  = container.querySelector('.arge-flexible-layouts__items');
					var status = container.querySelector('.arge-flexible-layouts__status');
					if(!items){ return; }

					function slug(value){
						return String(value).trim().toLowerCase().replace(/[^a-z0-9_]/g,'_').replace(/^(\d)/,'_$1');
					}

					function el(tag, cls, text){
						var node = document.createElement(tag);
						if(cls){ node.className = cls; }
						if(text !== undefined){ node.textContent = text; }
						return node;
					}

					function labelled(text, input){
						var wrap = el('label', 'arge-flexible-layouts__field');
						wrap.appendChild(el('span', null, text));
						wrap.appendChild(input);
						return wrap;
					}

					function numberInput(value, onChange){
						var input = document.createElement('input');
						input.type = 'number';
						input.min = '0';
						input.step = '1';
						input.value = String(value || 0);
						input.addEventListener('change', function(){
							onChange(Math.max(0, parseInt(input.value, 10) || 0));
							save();
						});
						return input;
					}

					function renderSubFields(layout, box){
						var list = el('ul', 'arge-flexible-layouts__subs');
						(layout.sub_fields || []).forEach(function(sub, index){
							var li = el('li');
							li.appendChild(el('strong', null, sub.label));
							li.appendChild(el('code', null, sub.name));
							li.appendChild(el('em', null, '(' + sub.type + ')'));
							var remove = el('button', 'button arge-flexible-sub-remove', '✕');
							remove.type = 'button';
							remove.setAttribute('aria-label', i18n.removeSubField);
							remove.addEventListener('click', function(){
								layout.sub_fields.splice(index, 1);
								render();
								save();
							});
							li.appendChild(remove);
							list.appendChild(li);
						});
						box.appendChild(list);

						var add  = el('div', 'arge-flexible-layouts__add-sub');
						var name = document.createElement('input');
						name.type = 'text';
						name.placeholder = i18n.subFieldName;
						var label = document.createElement('input');
						label.type = 'text';
						label.placeholder = i18n.subFieldLabel;
						var type = document.createElement('select');
						Object.keys(types).forEach(function(value){
							var option = document.createElement('option');
							option.value = value;
							option.textContent = types[value];
							type.appendChild(option);
						});
						var button = el('button', 'button arge-flexible-sub-add', i18n.addSubField);
						button.type = 'button';
						button.addEventListener('click', function(){
							var subName = slug(name.value);
							if(!subName){ name.focus(); return; }
							layout.sub_fields = layout.sub_fields || [];
							if(layout.sub_fields.some(function(s){ return s.name === subName; })){ name.value=''; name.focus(); return; }
							layout.sub_fields.push({
								name: subName,
								label: label.value.trim() || subName,
								type: type.value,
								key: ''
							});
							render();
							save();
						});
						add.appendChild(name);
						add.appendChild(label);
						add.appendChild(type);
						add.appendChild(button);
						box.appendChild(add);
					}

					function render(){
						items.replaceChildren();
						layouts.forEach(function(layout, index){
							var box = el('div', 'arge-flexible-layouts__item');

							var head = el('div', 'arge-flexible-layouts__head');
							head.appendChild(el('strong', null, layout.label));
							head.appendChild(el('code', null, layout.name));

							var display = document.createElement('select');
							[['block', i18n.block], ['table', i18n.table], ['row', i18n.row]].forEach(function(pair){
								var option = document.createElement('option');
								option.value = pair[0];
								option.textContent = pair[1];
								if(layout.display === pair[0]){ option.selected = true; }
								display.appendChild(option);
							});
							display.addEventListener('change', function(){
								layout.display = display.value;
								save();
							});
							head.appendChild(labelled(i18n.display, display));
							head.appendChild(labelled(i18n.min, numberInput(layout.min, function(v){ layout.min = v; })));
							head.appendChild(labelled(i18n.max, numberInput(layout.max, function(v){ layout.max = v; })));

							var remove = el('button', 'button arge-flexible-layout-remove', '✕');
							remove.type = 'button';
							remove.setAttribute('aria-label', i18n.removeLayout);
							remove.addEventListener('click', function(){
								layouts.splice(index, 1);
								render();
								save();
							});
							head.appendChild(remove);
							box.appendChild(head);

							renderSubFields(layout, box);
							items.appendChild(box);
						});
					}

					function save(){
						var fd = new FormData();
						fd.append('action', 'arge_save_flexible_layouts');
						fd.append('nonce', nonce);
						fd.append('field_key', fieldKey);
						fd.append('layouts', JSON.stringify(layouts));
						window.fetch(ajaxurl, {method:'POST', body:fd, credentials:'same-origin'})
							.then(function(r){ return r.json(); })
							.then(function(j){ if(status){ status.textContent = (j && j.success) ? i18n.saved : i18n.failed; } })
							.catch(function(){ if(status){ status.textContent = i18n.failed; } });
					}

					var addButton = container.querySelector('.arge-flexible-layout-add');
					if(addButton){
						addButton.addEventListener('click', function(){
							var nameInput  = container.querySelector('.arge-flexible-layout-name');
							var labelInput = container.querySelector('.arge-flexible-layout-label');
							var name = slug(nameInput.value);
							if(!name){ nameInput.focus(); return; }
							if(layouts.some(function(l){ return l.name === name; })){ nameInput.value=''; nameInput.focus(); return; }
							layouts.push({
								name: name,
								label: labelInput.value.trim() || name,
								display: 'block',
								min: 0,
								max: 0,
								sub_fields: []
							});
							nameInput.value = '';
							labelInput.value = '';
							render();
							save();
						});
					}

					render();
				})();
				</script>
			</div>
		</div>
		<?php
	}

	/**
	 * Subfield types offered by the layouts editor. The AJAX endpoint enforces
	 * the same allowlist server-side — this list is only the UI.
	 *
	 * @return array<string, string>
	 */
	private static function sub_field_types(): array {
		return [
			'text'         => 'Text',
			'textarea'     => 'Textarea',
			'number'       => 'Number',
			'email'        => 'Email',
			'url'          => 'URL',
			'wysiwyg'      => 'WYSIWYG',
			'image'        => 'Image',
			'file'         => 'File',
			'select'       => 'Select',
			'checkbox'     => 'Checkbox',
			'radio'        => 'Radio',
			'true_false'   => 'True / False',
			'date_picker'  => 'Date Picker',
			'color_picker' => 'Color Picker',
		];
	}

	/**
	 * Translated strings for the inline layouts editor.
	 *
	 * @return array<string, string>
	 */
	private static function settings_strings(): array {
		return [
			'display'        => __( 'Display', 'acf-repeater-gallery-extended' ),
			'block'          => __( 'Block', 'acf-repeater-gallery-extended' ),
			'table'          => __( 'Table', 'acf-repeater-gallery-extended' ),
			'row'            => __( 'Row', 'acf-repeater-gallery-extended' ),
			'min'            => __( 'Min', 'acf-repeater-gallery-extended' ),
			'max'            => __( 'Max', 'acf-repeater-gallery-extended' ),
			'addSubField'    => __( 'Add Sub Field', 'acf-repeater-gallery-extended' ),
			'subFieldName'   => __( 'Field Name', 'acf-repeater-gallery-extended' ),
			'subFieldLabel'  => __( 'Field Label', 'acf-repeater-gallery-extended' ),
			'removeSubField' => __( 'Remove sub field', 'acf-repeater-gallery-extended' ),
			'removeLayout'   => __( 'Remove layout', 'acf-repeater-gallery-extended' ),
			'saved'          => __( 'Saved.', 'acf-repeater-gallery-extended' ),
			'failed'         => __( 'Could not save layouts.', 'acf-repeater-gallery-extended' ),
		];
	}

	public function render_field( array $field ): void {
		$layouts      = $this->resolve_layouts( $field );
		$rows         = is_array( $field['value'] ?? null ) ? $field['value'] : [];
		$button_label = ! empty( $field['button_label'] )
			? (string) $field['button_label']
			: __( 'Add Row', 'acf-repeater-gallery-extended' );

		printf(
			'<div class="arge-flexible" data-key="%s" data-min="%d" data-max="%d">',
			esc_attr( (string) ( $field['key'] ?? '' ) ),
			intval( $field['min'] ?? 0 ),
			intval( $field['max'] ?? 0 )
		);

		if ( empty( $layouts ) ) {
			printf(
				'<p class="arge-flexible__empty">%s</p>',
				esc_html__( 'No layouts defined yet. Add one in this field\'s settings.', 'acf-repeater-gallery-extended' )
			);
			echo '</div>';
			return;
		}

		echo '<div class="arge-flexible__controls">';
		printf(
			'<button type="button" class="button arge-flexible__collapse-all">%s</button>',
			esc_html__( 'Collapse all', 'acf-repeater-gallery-extended' )
		);
		printf(
			'<button type="button" class="button arge-flexible__expand-all">%s</button>',
			esc_html__( 'Expand all', 'acf-repeater-gallery-extended' )
		);
		echo '</div>';

		echo '<div class="arge-flexible__rows" role="list" aria-label="' . esc_attr__( 'Flexible content rows', 'acf-repeater-gallery-extended' ) . '">';

		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$layout = LayoutStore::findLayout( $layouts, LayoutStore::rowLayout( $row ) );
			if ( null === $layout ) {
				continue;
			}
			$this->render_row( $field, $layout, $row, (int) $index );
		}

		echo '</div>';

		// One row template per layout — the add-row menu clones the chosen one.
		foreach ( $layouts as $layout ) {
			printf(
				'<template id="arge-flexible-template-%s-%s">',
				esc_attr( (string) ( $field['key'] ?? '' ) ),
				esc_attr( (string) $layout['name'] )
			);
			$this->render_row( $field, $layout, [], '__INDEX__' );
			echo '</template>';
		}

		echo '<div class="arge-flexible__toolbar">';
		printf(
			'<button type="button" class="button button-primary arge-flexible__add-row" aria-expanded="false" aria-haspopup="true">%s</button>',
			esc_html( $button_label )
		);
		echo '<ul class="arge-flexible__menu" role="menu" hidden>';
		foreach ( $layouts as $layout ) {
			printf(
				'<li role="none"><button type="button" role="menuitem" class="arge-flexible__menu-item" data-layout="%s" data-max="%d">%s</button></li>',
				esc_attr( (string) $layout['name'] ),
				intval( $layout['max'] ),
				esc_html( (string) $layout['label'] )
			);
		}
		echo '</ul>';
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Render one row of a given layout.
	 *
	 * @param array<string, mixed> $field  Field config.
	 * @param array<string, mixed> $layout Layout definition (already resolved).
	 * @param array<string, mixed> $row    Row values (key-keyed raw row, or empty for the template).
	 * @param int|string           $index  Row index, or the template placeholder.
	 * @return void
	 */
	private function render_row( array $field, array $layout, array $row, $index ): void {
		$field_key   = (string) ( $field['key'] ?? '' );
		$prefix      = (string) ( $field['prefix'] ?? '' );
		$layout_name = (string) $layout['name'];
		$row_label   = sprintf(
			/* translators: 1: Layout label, 2: Row number. */
			__( '%1$s — Row %2$s', 'acf-repeater-gallery-extended' ),
			(string) $layout['label'],
			is_int( $index ) ? (string) ( $index + 1 ) : ''
		);

		printf(
			'<div class="arge-flexible__row arge-flexible__row--%s" role="listitem" data-index="%s" data-layout="%s" aria-label="%s">',
			esc_attr( (string) $layout['display'] ),
			esc_attr( (string) $index ),
			esc_attr( $layout_name ),
			esc_attr( $row_label )
		);

		echo '<div class="arge-flexible__row-handle" draggable="true" aria-hidden="true"></div>';

		echo '<div class="arge-flexible__row-main">';

		// The layout name travels with the row in the POST — ACF stores it as
		// the row's `acf_fc_layout`, which is what get_row_layout() reads back.
		printf(
			'<input type="hidden" name="%s[%s][%s][%s]" value="%s" />',
			esc_attr( $prefix ),
			esc_attr( $field_key ),
			esc_attr( (string) $index ),
			esc_attr( LayoutStore::LAYOUT_KEY ),
			esc_attr( $layout_name )
		);

		echo '<div class="arge-flexible__row-header">';
		printf(
			'<button type="button" class="arge-flexible__row-toggle" aria-expanded="true" aria-label="%s"><span class="arge-flexible__row-caret" aria-hidden="true"></span><span class="arge-flexible__row-label">%s</span></button>',
			esc_attr__( 'Toggle row', 'acf-repeater-gallery-extended' ),
			esc_html( $row_label )
		);
		echo '</div>';

		echo '<div class="arge-flexible__row-content">';
		foreach ( $layout['sub_fields'] as $sub_field ) {
			$sub_field['prefix'] = $prefix . '[' . $field_key . '][' . $index . ']';
			// Raw rows are key-keyed (ACF loop convention); accept name-keyed too.
			$sub_field['value'] = $row[ $sub_field['key'] ] ?? $row[ $sub_field['name'] ] ?? null;
			acf_render_field_wrap( $sub_field );
		}
		echo '</div>';

		echo '</div>';

		echo '<div class="arge-flexible__row-actions">';
		printf(
			'<button type="button" class="button arge-flexible__duplicate-row" aria-label="%s">%s</button>',
			esc_attr__( 'Duplicate row', 'acf-repeater-gallery-extended' ),
			esc_html__( 'Duplicate', 'acf-repeater-gallery-extended' )
		);
		printf(
			'<button type="button" class="button arge-flexible__move-up" aria-label="%s">%s</button>',
			esc_attr__( 'Move row up', 'acf-repeater-gallery-extended' ),
			'&#9650;'
		);
		printf(
			'<button type="button" class="button arge-flexible__move-down" aria-label="%s">%s</button>',
			esc_attr__( 'Move row down', 'acf-repeater-gallery-extended' ),
			'&#9660;'
		);
		printf(
			'<button type="button" class="button arge-flexible__remove-row" aria-label="%s">%s</button>',
			esc_attr__( 'Remove row', 'acf-repeater-gallery-extended' ),
			esc_html__( 'Remove', 'acf-repeater-gallery-extended' )
		);
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Expose the layouts (and a flattened union of their subfields) on the field
	 * config so ACF's own loop API can resolve subfields. Hooked automatically by
	 * the acf_field base class as acf/load_field/type=flexible_ext.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return array<string, mixed>
	 */
	public function load_field( array $field ): array {
		$layouts = $this->resolve_layouts( $field );

		$field['layouts'] = $layouts;

		// acf_get_sub_field() searches $field['sub_fields']; the union makes every
		// layout's subfield resolvable. resolve_row_sub_field() then narrows the
		// lookup to the current row's layout when a loop is active.
		$sub_fields = [];
		foreach ( $layouts as $layout ) {
			foreach ( $layout['sub_fields'] as $sub_field ) {
				$sub_fields[] = $sub_field;
			}
		}
		$field['sub_fields'] = $sub_fields;

		return $field;
	}

	/**
	 * Resolve a sub field against the layout of the row currently being looped,
	 * so `get_sub_field('title')` returns THIS row's layout's `title` even when
	 * another layout also defines one.
	 *
	 * While a loop of this field is on a row, the row's layout is the ONLY place a
	 * selector may resolve: a selector the layout does not define returns `false`,
	 * never the flat union's match from some other layout. That other layout's sub
	 * field carries a different key, which is absent from this row, so ACF's
	 * get_row_sub_value() would read back null — `get_sub_field('body')` on a hero
	 * row must be false (ACF Pro's flexible content returns false here too), not a
	 * null that a template cannot tell apart from an empty value.
	 *
	 * Outside a loop the union on $field['sub_fields'] still resolves (ADR 0011).
	 *
	 * Filter: acf/get_sub_field/type=flexible_ext.
	 *
	 * @param mixed                $sub_field Sub field found by ACF (array|false).
	 * @param string               $selector  Sub field name or key.
	 * @param array<string, mixed> $field     The flexible field.
	 * @return array<string, mixed>|false
	 */
	public function resolve_row_sub_field( $sub_field, $selector, $field ) {
		if ( ! is_array( $field ) ) {
			return $sub_field;
		}

		$layout_name = $this->active_row_layout( $field );
		if ( '' === $layout_name ) {
			return $sub_field;
		}

		$layout = LayoutStore::findLayout( $this->resolve_layouts( $field ), $layout_name );
		if ( null === $layout ) {
			return $sub_field;
		}

		foreach ( $layout['sub_fields'] as $candidate ) {
			if ( $candidate['name'] === $selector || $candidate['key'] === $selector ) {
				return $candidate;
			}
		}

		return false;
	}

	/**
	 * The layout name of the row the active ACF loop is currently on, or '' when
	 * no loop of THIS field is active.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return string
	 */
	private function active_row_layout( array $field ): string {
		if ( ! function_exists( 'acf_get_loop' ) ) {
			return '';
		}

		$loop = acf_get_loop( 'active' );
		if ( ! is_array( $loop ) || ! isset( $loop['field']['key'], $loop['value'], $loop['i'] ) ) {
			return '';
		}
		if ( $loop['field']['key'] !== ( $field['key'] ?? '' ) || ! is_array( $loop['value'] ) ) {
			return '';
		}

		$row = $loop['value'][ (int) $loop['i'] ] ?? null;

		return is_array( $row ) ? LayoutStore::rowLayout( $row ) : '';
	}

	/**
	 * Load the rows from ACF-compatible meta.
	 *
	 * The raw value is the ordered array of layout names; every subfield value
	 * lives in its own `{field}_{i}_{sub}` meta key. Rows are returned keyed by
	 * subfield KEY (ACF's loop API reads raw sub values by key) and each row
	 * carries its `acf_fc_layout` — which is exactly what get_row_layout() reads.
	 *
	 * @param mixed                $value   Raw meta value (array of layout names).
	 * @param int|string           $post_id Post id.
	 * @param array<string, mixed> $field   Field config.
	 * @return mixed
	 */
	public function load_value( $value, $post_id, array $field ): mixed {
		$layouts = $this->resolve_layouts( $field );
		if ( empty( $layouts ) || ! is_array( $value ) || empty( $value ) ) {
			return [];
		}

		$field_name = (string) ( $field['name'] ?? '' );
		$meta       = [ $field_name => array_values( $value ) ];

		foreach ( array_values( $value ) as $index => $layout_name ) {
			$layout = LayoutStore::findLayout( $layouts, is_scalar( $layout_name ) ? (string) $layout_name : '' );
			if ( null === $layout ) {
				continue;
			}
			foreach ( $layout['sub_fields'] as $sub_field ) {
				$meta_key          = "{$field_name}_{$index}_{$sub_field['name']}";
				$meta[ $meta_key ] = get_post_meta( $post_id, $meta_key, true );
			}
		}

		$rows = LayoutStore::fromMeta( $field_name, (string) ( $field['key'] ?? '' ), $meta, $layouts );

		$keyed = [];
		foreach ( $rows as $row ) {
			$layout = LayoutStore::findLayout( $layouts, LayoutStore::rowLayout( $row ) );
			if ( null === $layout ) {
				continue;
			}

			$keyed_row = [ LayoutStore::LAYOUT_KEY => $layout['name'] ];
			foreach ( $layout['sub_fields'] as $sub_field ) {
				$keyed_row[ $sub_field['key'] ] = $row[ $sub_field['name'] ] ?? null;
			}
			$keyed[] = $keyed_row;
		}

		return $keyed;
	}

	/**
	 * Persist the rows. Returns the ordered array of layout names, which ACF
	 * stores under `{field}` — the value load_value() reads back.
	 *
	 * @param mixed                $value   Posted rows.
	 * @param int|string           $post_id Post id.
	 * @param array<string, mixed> $field   Field config.
	 * @return mixed
	 */
	public function update_value( $value, $post_id, array $field ): mixed {
		$layouts = $this->resolve_layouts( $field );
		if ( empty( $layouts ) ) {
			return [];
		}

		$rows = $this->normalize_posted_rows( $value, $layouts );
		$rows = $this->sanitize_rows( $rows, $post_id, $layouts );

		$meta = LayoutStore::toMeta(
			(string) ( $field['name'] ?? '' ),
			(string) ( $field['key'] ?? '' ),
			$rows,
			$layouts
		);

		foreach ( $meta as $meta_key => $meta_value ) {
			if ( null === $meta_value ) {
				delete_post_meta( $post_id, $meta_key );
				continue;
			}
			update_post_meta( $post_id, $meta_key, $meta_value );
		}

		return $meta[ (string) ( $field['name'] ?? '' ) ] ?? [];
	}

	/**
	 * Convert posted rows into name-keyed rows carrying their layout name. Rows
	 * may arrive keyed by subfield key (admin POST) or by subfield name
	 * (programmatic update_field). Rows without a known layout are dropped.
	 *
	 * @param mixed                            $value   Posted value.
	 * @param array<int, array<string, mixed>> $layouts Layout definitions.
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize_posted_rows( $value, array $layouts ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$rows = [];
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$layout = LayoutStore::findLayout( $layouts, LayoutStore::rowLayout( $row ) );
			if ( null === $layout ) {
				continue;
			}

			$normalized = [ LayoutStore::LAYOUT_KEY => $layout['name'] ];
			foreach ( $layout['sub_fields'] as $sub_field ) {
				$name = (string) $sub_field['name'];
				$key  = (string) $sub_field['key'];

				if ( array_key_exists( $key, $row ) ) {
					$normalized[ $name ] = $row[ $key ];
				} elseif ( array_key_exists( $name, $row ) ) {
					$normalized[ $name ] = $row[ $name ];
				}
			}

			$rows[] = $normalized;
		}

		return $rows;
	}

	/**
	 * Run each subfield value through ACF's update_value filter chain so it is
	 * normalized/sanitized per ACF semantics before storage. Never call a field
	 * object's update_value() method directly — core field classes (text, …) do
	 * not define it and a direct call fatals.
	 *
	 * @param array<int, array<string, mixed>> $rows    Name-keyed rows.
	 * @param int|string                       $post_id Post id.
	 * @param array<int, array<string, mixed>> $layouts Layout definitions.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_rows( array $rows, $post_id, array $layouts ): array {
		foreach ( $rows as $i => $row ) {
			$layout = LayoutStore::findLayout( $layouts, LayoutStore::rowLayout( $row ) );
			if ( null === $layout ) {
				continue;
			}

			foreach ( $layout['sub_fields'] as $sub_field ) {
				$name = (string) $sub_field['name'];
				if ( ! array_key_exists( $name, $row ) ) {
					continue;
				}
				// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- ACF core hook.
				$rows[ $i ][ $name ] = apply_filters( 'acf/update_value', $row[ $name ], $post_id, $sub_field, $row[ $name ] );
			}
		}

		return $rows;
	}

	/**
	 * Format rows for template use: name-keyed values (each run through its own
	 * field type's format_value) plus the row's `acf_fc_layout`, matching ACF
	 * Pro's flexible content output.
	 *
	 * @param mixed                $value   Loaded (key-keyed) rows.
	 * @param int|string           $post_id Post id.
	 * @param array<string, mixed> $field   Field config.
	 * @return mixed
	 */
	public function format_value( $value, $post_id, array $field ): mixed {
		if ( ! is_array( $value ) || empty( $value ) ) {
			return $value;
		}

		$layouts = $this->resolve_layouts( $field );
		if ( empty( $layouts ) ) {
			return $value;
		}

		$field_name = (string) ( $field['name'] ?? '' );

		$formatted = [];
		foreach ( $value as $i => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$layout = LayoutStore::findLayout( $layouts, LayoutStore::rowLayout( $row ) );
			if ( null === $layout ) {
				continue;
			}

			$out = [ LayoutStore::LAYOUT_KEY => $layout['name'] ];
			foreach ( $layout['sub_fields'] as $sub_field ) {
				$name = (string) $sub_field['name'];
				$raw  = $row[ $sub_field['key'] ] ?? $row[ $name ] ?? null;

				// acf_format_value() memoizes per "{$post_id}:{$field_name}:formatted".
				// Two layouts routinely share a subfield NAME (e.g. both a hero and a
				// quote define `title`), so without a row-scoped name the first row's
				// formatted value would be served for every later row. ACF Pro's
				// flexible content — and ACF core's own get_row_sub_field() — rename
				// the subfield to exactly this "{field}_{i}_{sub}" meta key, so the
				// two read paths also share one cache entry per cell.
				$sub_field['name'] = "{$field_name}_{$i}_{$name}";

				$out[ $name ] = acf_format_value( $raw, $post_id, $sub_field );
			}

			$formatted[] = $out;
		}

		return $formatted;
	}

	/**
	 * Server-side min/max validation — overall row count first, then each
	 * layout's own min/max. Returns an ACF validation error; never truncates.
	 *
	 * @param mixed                $valid Current validity.
	 * @param mixed                $value Posted value.
	 * @param array<string, mixed> $field Field config.
	 * @param string               $input Input name.
	 * @return mixed
	 */
	public function validate_value( $valid, $value, $field, $input ): mixed {
		unset( $input );

		if ( true !== $valid ) {
			return $valid;
		}

		$layouts = $this->resolve_layouts( $field );
		$rows    = $this->normalize_posted_rows( $value, $layouts );

		$min = isset( $field['min'] ) ? (int) $field['min'] : 0;
		$max = isset( $field['max'] ) ? (int) $field['max'] : 0;

		$error = RowRules::validateCount( $rows, $min, $max );
		if ( 'below_min' === $error ) {
			return sprintf(
				/* translators: %d: Minimum row count. */
				_n( 'Minimum %d row required.', 'Minimum %d rows required.', $min, 'acf-repeater-gallery-extended' ),
				$min
			);
		}
		if ( 'above_max' === $error ) {
			return sprintf(
				/* translators: %d: Maximum row count. */
				_n( 'Maximum %d row allowed.', 'Maximum %d rows allowed.', $max, 'acf-repeater-gallery-extended' ),
				$max
			);
		}

		$layout_error = LayoutStore::validateLayoutCounts( $rows, $layouts );
		if ( null === $layout_error ) {
			return $valid;
		}

		if ( 'below_min' === $layout_error['error'] ) {
			return sprintf(
				/* translators: 1: Minimum row count, 2: Layout label. */
				_n( 'Minimum %1$d "%2$s" row required.', 'Minimum %1$d "%2$s" rows required.', $layout_error['limit'], 'acf-repeater-gallery-extended' ),
				$layout_error['limit'],
				$layout_error['label']
			);
		}

		return sprintf(
			/* translators: 1: Maximum row count, 2: Layout label. */
			_n( 'Maximum %1$d "%2$s" row allowed.', 'Maximum %1$d "%2$s" rows allowed.', $layout_error['limit'], 'acf-repeater-gallery-extended' ),
			$layout_error['limit'],
			$layout_error['label']
		);
	}

	public function input_admin_enqueue_scripts(): void {
		// Assets are enqueued centrally by ARGE\Admin\Assets.
	}

	/**
	 * Resolve the effective layouts for EVERY lifecycle method (render / load /
	 * update / format / validate). Single source of truth.
	 *
	 * The per-field option written by the settings editor wins; `layouts` on the
	 * field config is only a fallback, so a stale copy persisted into the field
	 * definition can never shadow it (ADR 0003). Subfields are hydrated with the
	 * field type's own defaults via acf_validate_field(), so ACF's render/format
	 * callbacks find every setting they expect.
	 *
	 * @param array<string, mixed> $field Flexible field config.
	 * @return array<int, array<string, mixed>>
	 */
	private function resolve_layouts( array $field ): array {
		$field_key = (string) ( $field['key'] ?? '' );

		$defs = [];
		if ( '' !== $field_key ) {
			$defs = LayoutStore::normalizeLayouts(
				get_option( self::LAYOUTS_OPTION_PREFIX . $field_key, [] ),
				$field_key
			);
		}

		if ( empty( $defs ) ) {
			$defs = LayoutStore::normalizeLayouts( $field['layouts'] ?? [], $field_key );
		}

		if ( empty( $defs ) ) {
			return [];
		}

		foreach ( $defs as $i => $layout ) {
			$sub_fields = [];
			foreach ( $layout['sub_fields'] as $order => $def ) {
				$sub_field = [
					'key'        => $def['key'],
					'name'       => $def['name'],
					'label'      => $def['label'],
					'type'       => $def['type'],
					'parent'     => $field_key,
					'prefix'     => (string) ( $field['prefix'] ?? '' ),
					'value'      => null,
					'menu_order' => $order,
				];

				if ( function_exists( 'acf_validate_field' ) ) {
					$sub_field = acf_validate_field( $sub_field );
				}

				$sub_fields[] = $sub_field;
			}

			$defs[ $i ]['sub_fields'] = $sub_fields;
		}

		return $defs;
	}
}
