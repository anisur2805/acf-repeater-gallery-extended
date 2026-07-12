<?php

declare( strict_types = 1 );

namespace ARGE\Fields;

use ARGE\Repeater\RowRules;
use ARGE\Repeater\RowStore;

/**
 * Extended Repeater field type for ACF free.
 */
final class RepeaterField extends \acf_field {

    public function initialize(): void {
        $this->name     = 'repeater_ext';
        $this->label    = __( 'Repeater (Extended)', 'acf-repeater-gallery-extended' );
        $this->category = 'layout';
        $this->defaults = [
            'min'           => 0,
            'max'           => 0,
            'layout'        => 'table',
            'button_label'  => __( 'Add Row', 'acf-repeater-gallery-extended' ),
            'sub_fields'    => [],
            'collapsed'     => '',
            'editor_subfields' => '[]',
        ];
    }

    public function render_field_settings( array $field ): void {
        // Subfields section — read from dedicated option (not field config).
        $field_key    = $field['key'] ?? '';
        $option_key   = 'arge_repeater_subfields_' . $field_key;
        $defs_current = get_option( $option_key, [] );
        $subfields_json = is_array( $defs_current ) ? wp_json_encode( $defs_current ) : '[]';
        ?>
        <style>
            .arge-subfield-list__items{list-style:none;margin:0 0 10px;padding:0}
            .arge-subfield-list__items li{background:#f9f9f9;border:1px solid #ddd;border-radius:3px;padding:6px 10px;margin-bottom:4px;display:flex;align-items:center;gap:12px;font-size:13px}
            .arge-subfield-list__items li code{background:#e8e8e8;padding:1px 5px;border-radius:2px;font-size:12px}
            .arge-subfield-list__items li em{color:#666;font-style:normal}
            .arge-subfield-list__items li .arge-subfield-remove{margin-left:auto;color:#a00;border-color:#a00;min-width:28px;padding:2px 6px}
            .arge-subfield-list__add{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
            .arge-subfield-list__add input,.arge-subfield-list__add select{min-width:120px}
        </style>
        <tr class="acf-field acf-field-setting-sub_fields">
            <td class="acf-label">
                <label><?php esc_html_e( 'Sub Fields', 'acf-repeater-gallery-extended' ); ?></label>
                <p class="description"><?php esc_html_e( 'Add fields inside this repeater.', 'acf-repeater-gallery-extended' ); ?></p>
            </td>
            <td>
                <div class="arge-subfield-list" data-field-key="<?php echo esc_attr( $field['key'] ); ?>">
                    <ul class="arge-subfield-list__items"></ul>
                    <div class="arge-subfield-list__add">
                        <input type="text" class="arge-subfield-name-input" placeholder="<?php esc_attr_e( 'Field Name', 'acf-repeater-gallery-extended' ); ?>" />
                        <input type="text" class="arge-subfield-label-input" placeholder="<?php esc_attr_e( 'Field Label', 'acf-repeater-gallery-extended' ); ?>" />
                        <select class="arge-subfield-type-select">
                            <?php
                            $types = [
                                'text'    => 'Text',
                                'textarea' => 'Textarea',
                                'number'  => 'Number',
                                'email'   => 'Email',
                                'url'     => 'URL',
                                'wysiwyg' => 'WYSIWYG',
                                'image'   => 'Image',
                                'file'    => 'File',
                                'select'  => 'Select',
                                'checkbox' => 'Checkbox',
                                'radio'   => 'Radio',
                                'true_false' => 'True / False',
                                'date_picker' => 'Date Picker',
                                'color_picker' => 'Color Picker',
                                'gallery' => 'Gallery',
                                'repeater' => 'Repeater',
                            ];
                            foreach ( $types as $type_value => $type_label ) :
                                ?>
                                <option value="<?php echo esc_attr( $type_value ); ?>"><?php echo esc_html( $type_label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button button-primary arge-subfield-add"><?php esc_html_e( 'Add Sub Field', 'acf-repeater-gallery-extended' ); ?></button>
                    </div>
                </div>
                <textarea name="acf_fields[<?php echo esc_attr( $field['key'] ); ?>][editor_subfields]"
                            class="arge-subfield-json"
                            data-field-key="<?php echo esc_attr( $field['key'] ); ?>"
                            style="display:none"><?php echo esc_textarea( $subfields_json ); ?></textarea>
                <script>
                (function(){
                    var fieldKey = '<?php echo esc_js( $field['key'] ); ?>';
                    var nonce    = '<?php echo esc_js( wp_create_nonce( 'arge_subfields' ) ); ?>';

                    // Find elements by data-attribute to avoid DOM-tree
                    // issues caused by ACF wrapping our <tr><td> output
                    // inside its own <tr><td> (invalid nesting).
                    var container = document.querySelector('.arge-subfield-list[data-field-key="'+fieldKey+'"]');
                    if(!container){ return; }
                    var textarea = document.querySelector('.arge-subfield-json[data-field-key="'+fieldKey+'"]');
                    if(!textarea){ return; }
                    var items = container.querySelector('.arge-subfield-list__items');
                    if(!items){ return; }

                    var defs = [];
                    try { defs = JSON.parse(textarea.value || '[]'); } catch(e){ defs = []; }

                    function render(){
                        items.replaceChildren();
                        defs.forEach(function(d, i){
                            var li = document.createElement('li');
                            li.className = 'arge-subfield-item';
                            var strong = document.createElement('strong');
                            strong.textContent = d.label;
                            var code = document.createElement('code');
                            code.textContent = d.name;
                            var em = document.createElement('em');
                            em.textContent = '('+d.type+')';
                            var btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'button arge-subfield-remove';
                            btn.dataset.index = i;
                            btn.textContent = '✕';
                            li.appendChild(strong);
                            li.appendChild(code);
                            li.appendChild(em);
                            li.appendChild(btn);
                            items.appendChild(li);
                        });
                        textarea.value = JSON.stringify(defs);
                        saveToServer();
                    }

                    function saveToServer(){
                        var fd = new FormData();
                        fd.append('action', 'arge_save_subfields');
                        fd.append('nonce', nonce);
                        fd.append('field_key', fieldKey);
                        fd.append('defs', textarea.value);
                        fetch(ajaxurl, {method:'POST', body:fd, credentials:'same-origin'});
                    }

                    var addButton = container.querySelector('.arge-subfield-add');
                    if (addButton) {
                        addButton.addEventListener('click', function(){
                            var nameInput = container.querySelector('.arge-subfield-name-input');
                            var labelInput = container.querySelector('.arge-subfield-label-input');
                            var typeSelect = container.querySelector('.arge-subfield-type-select');
                            var name = nameInput.value.trim().replace(/[^a-z0-9_]/gi,'_').replace(/^(\d)/,'_$1');
                            var label = labelInput.value.trim() || name;
                            var type = typeSelect.value;
                            if(!name){ nameInput.focus(); return; }
                            if(defs.some(function(d){ return d.name === name; })){ nameInput.value=''; nameInput.focus(); return; }
                            defs.push({name:name, label:label, type:type, key:'field_'+Date.now()+Math.random().toString(36).substr(2,4)});
                            nameInput.value = '';
                            labelInput.value = '';
                            render();
                        });
                    }

                    items.addEventListener('click', function(e){
                        var btn = e.target.closest('.arge-subfield-remove');
                        if(!btn) return;
                        defs.splice(parseInt(btn.dataset.index,10),1);
                        render();
                    });

                    render();
                })();
                </script>
            </td>
        </tr>
        <?php

        acf_render_field_wrap(
            [
                'label'        => __( 'Minimum Rows', 'acf-repeater-gallery-extended' ),
                'instructions' => '',
                'type'         => 'number',
                'name'         => 'min',
                'value'        => $field['min'] ?? 0,
                'min'          => 0,
                'step'         => 1,
            ],
            'tr'
        );

        acf_render_field_wrap(
            [
                'label'        => __( 'Maximum Rows', 'acf-repeater-gallery-extended' ),
                'instructions' => __( 'Leave 0 for no limit.', 'acf-repeater-gallery-extended' ),
                'type'         => 'number',
                'name'         => 'max',
                'value'        => $field['max'] ?? 0,
                'min'          => 0,
                'step'         => 1,
            ],
            'tr'
        );

        acf_render_field_wrap(
            [
                'label'        => __( 'Button Label', 'acf-repeater-gallery-extended' ),
                'instructions' => '',
                'type'         => 'text',
                'name'         => 'button_label',
                'value'        => $field['button_label'] ?? __( 'Add Row', 'acf-repeater-gallery-extended' ),
            ],
            'tr'
        );

        acf_render_field_wrap(
            [
                'label'        => __( 'Layout', 'acf-repeater-gallery-extended' ),
                'instructions' => '',
                'type'         => 'radio',
                'name'         => 'layout',
                'value'        => $field['layout'] ?? 'table',
                'choices'      => [
                    'table' => __( 'Table', 'acf-repeater-gallery-extended' ),
                    'block' => __( 'Block', 'acf-repeater-gallery-extended' ),
                    'row'   => __( 'Row', 'acf-repeater-gallery-extended' ),
                ],
                'layout'       => 'horizontal',
            ],
            'tr'
        );
    }

    public function render_field( array $field ): void {
        $rows      = is_array( $field['value'] ) ? $field['value'] : [];
        $sub_fields = ! empty( $field['sub_fields'] ) ? $field['sub_fields'] : [];
        // Merge in subfields defined via the field group settings editor.
        $sub_fields = $this->ensure_sub_fields( $field, $sub_fields );
        $button_label = ! empty( $field['button_label'] ) ? $field['button_label'] : __( 'Add Row', 'acf-repeater-gallery-extended' );

        $wrapper_class = 'arge-repeater arge-repeater--' . esc_attr( $field['layout'] ?? 'table' );

        printf( '<div class="%s" data-key="%s" data-min="%d" data-max="%d">', esc_attr( $wrapper_class ), esc_attr( $field['key'] ), intval( $field['min'] ), intval( $field['max'] ) );

        echo '<div class="arge-repeater__rows" role="list" aria-label="' . esc_attr__( 'Repeater rows', 'acf-repeater-gallery-extended' ) . '">';

        foreach ( $rows as $i => $row ) {
            $this->render_row( $field, $sub_fields, $row, $i );
        }

        echo '</div>';

        echo '<template id="arge-repeater-row-template-' . esc_attr( $field['key'] ) . '">';
        $this->render_row( $field, $sub_fields, [], '__INDEX__' );
        echo '</template>';

        echo '<div class="arge-repeater__toolbar">';
        printf(
            '<button type="button" class="button arge-repeater__add-row">%s</button>',
            esc_html( $button_label )
        );
        echo '</div>';

        echo '</div>';
    }

    /**
     * Render a single repeater row.
     *
     * @param array<string, mixed> $field      Field config.
     * @param array<int, array<string, mixed>> $sub_fields Subfield configs.
     * @param array<string, mixed> $row        Row values keyed by subfield name.
     * @param int|string           $index      Row index or template placeholder.
     * @return void
     */
    private function render_row( array $field, array $sub_fields, array $row, $index ): void {
        $row_label = sprintf(
            /* translators: %s: Row number. */
            __( 'Row %s', 'acf-repeater-gallery-extended' ),
            is_int( $index ) ? $index + 1 : ''
        );

        printf(
            '<div class="arge-repeater__row" role="listitem" data-index="%s" aria-label="%s">',
            esc_attr( (string) $index ),
            esc_attr( $row_label )
        );

        echo '<div class="arge-repeater__row-handle" draggable="true" aria-hidden="true"></div>';

        echo '<div class="arge-repeater__row-content">';
        foreach ( $sub_fields as $sub_field ) {
            $sub_field['prefix'] = $field['prefix'] . '[' . $field['key'] . '][' . $index . ']';
            $sub_field['value']  = $row[ $sub_field['name'] ] ?? null;
            acf_render_field_wrap( $sub_field );
        }
        echo '</div>';

        echo '<div class="arge-repeater__row-actions">';
        printf(
            '<button type="button" class="button arge-repeater__move-up" aria-label="%s">%s</button>',
            esc_attr__( 'Move row up', 'acf-repeater-gallery-extended' ),
            '▲'
        );
        printf(
            '<button type="button" class="button arge-repeater__move-down" aria-label="%s">%s</button>',
            esc_attr__( 'Move row down', 'acf-repeater-gallery-extended' ),
            '▼'
        );
        printf(
            '<button type="button" class="button arge-repeater__remove-row" aria-label="%s">%s</button>',
            esc_attr__( 'Remove row', 'acf-repeater-gallery-extended' ),
            esc_html__( 'Remove', 'acf-repeater-gallery-extended' )
        );
        echo '</div>';

        echo '</div>';
    }

    public function load_value( $value, $post_id, array $field ): mixed {
        $sub_fields = ! empty( $field['sub_fields'] ) ? $field['sub_fields'] : [];
        if ( empty( $sub_fields ) ) {
            return [];
        }

        $count = is_numeric( $value ) ? (int) $value : 0;
        $meta  = [ $field['name'] => $count ];

        for ( $i = 0; $i < $count; $i++ ) {
            foreach ( $sub_fields as $sub_field ) {
                $key             = "{$field['name']}_{$i}_{$sub_field['name']}";
                $meta[ $key ]    = get_post_meta( $post_id, $key, true );
            }
        }

        return RowStore::fromMeta( $field['name'], $field['key'], $meta, $sub_fields );
    }

    public function update_value( $value, $post_id, array $field ): mixed {
        $sub_fields = ! empty( $field['sub_fields'] ) ? $field['sub_fields'] : [];

        // Map posted subfield keys to subfield names for storage.
        $rows = $this->normalize_posted_rows( $value, $sub_fields );

        // Normalize/sanitize each subfield value through its own field type
        // before storage, so values are stored per ACF semantics (FR-SEC-1)
        // rather than persisted raw.
        $rows = $this->sanitize_rows( $rows, $post_id, $sub_fields );

        $meta = RowStore::toMeta( $field['name'], $field['key'], $rows, $sub_fields );

        foreach ( $meta as $key => $meta_value ) {
            if ( $meta_value === null ) {
                delete_post_meta( $post_id, $key );
                continue;
            }
            update_post_meta( $post_id, $key, $meta_value );
        }

        return count( $rows );
    }

    /**
     * Convert posted rows keyed by subfield key into rows keyed by subfield name.
     *
     * @param mixed                            $value      Posted value.
     * @param array<int, array<string, mixed>> $sub_fields Subfield configs.
     * @return array<int, array<string, mixed>>
     */
    private function normalize_posted_rows( $value, array $sub_fields ): array {
        if ( ! is_array( $value ) ) {
            return [];
        }

        $key_to_name = [];
        $valid_names = [];
        foreach ( $sub_fields as $sub_field ) {
            $key_to_name[ $sub_field['key'] ] = $sub_field['name'];
            $valid_names[ $sub_field['name'] ] = true;
        }

        $rows = [];
        foreach ( $value as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            // Rows may arrive keyed by subfield key (admin POST) or by
            // subfield name (programmatic update_field / acf_update_value).
            $normalized = [];
            foreach ( $row as $sub_key => $sub_value ) {
                if ( isset( $key_to_name[ $sub_key ] ) ) {
                    $normalized[ $key_to_name[ $sub_key ] ] = $sub_value;
                } elseif ( isset( $valid_names[ $sub_key ] ) ) {
                    $normalized[ $sub_key ] = $sub_value;
                }
            }

            $rows[] = $normalized;
        }

        return $rows;
    }

    /**
     * Run each subfield value through its own field type's update_value so it
     * is normalized/sanitized per ACF semantics before storage.
     *
     * @param array<int, array<string, mixed>> $rows       Rows keyed by subfield name.
     * @param int|string                       $post_id    Target post id.
     * @param array<int, array<string, mixed>> $sub_fields Subfield configs.
     * @return array<int, array<string, mixed>>
     */
    private function sanitize_rows( array $rows, $post_id, array $sub_fields ): array {
        foreach ( $rows as $i => $row ) {
            foreach ( $sub_fields as $sub_field ) {
                $name = $sub_field['name'];
                if ( ! array_key_exists( $name, $row ) ) {
                    continue;
                }
                $type = acf_get_field_type( $sub_field['type'] );
                if ( $type instanceof \acf_field ) {
                    $rows[ $i ][ $name ] = $type->update_value( $row[ $name ], $post_id, $sub_field );
                }
            }
        }

        return $rows;
    }

    /**
     * Format subfield values for template use so have_rows()/get_sub_field()
     * return formatted values, matching ACF's own repeater behaviour.
     *
     * @param mixed                $value   Loaded rows.
     * @param int|string           $post_id Post id.
     * @param array<string, mixed> $field   Field config.
     * @return mixed
     */
    public function format_value( $value, $post_id, array $field ): mixed {
        if ( ! is_array( $value ) || empty( $value ) ) {
            return $value;
        }

        $sub_fields = ! empty( $field['sub_fields'] ) ? $field['sub_fields'] : [];
        if ( empty( $sub_fields ) ) {
            return $value;
        }

        foreach ( $value as $i => $row ) {
            foreach ( $sub_fields as $sub_field ) {
                $name = $sub_field['name'];
                if ( ! is_array( $row ) || ! array_key_exists( $name, $row ) ) {
                    continue;
                }
                // Scope the cache key per row so acf_format_value does not
                // return the first row's formatted value for every row.
                $scoped         = $sub_field;
                $scoped['name'] = "{$field['name']}_{$i}_{$name}";
                $value[ $i ][ $name ] = acf_format_value( $row[ $name ], $post_id, $scoped );
            }
        }

        return $value;
    }

    public function validate_value( $valid, $value, $field, $input ): mixed {
        if ( true !== $valid ) {
            return $valid;
        }

        $rows = is_array( $value ) ? $value : [];
        $min  = isset( $field['min'] ) ? (int) $field['min'] : 0;
        $max  = isset( $field['max'] ) ? (int) $field['max'] : 0;

        $error = RowRules::validateCount( $rows, $min, $max );

        if ( null === $error ) {
            return $valid;
        }

        if ( 'below_min' === $error ) {
            return sprintf(
                /* translators: %d: Minimum row count. */
                _n( 'Minimum %d row required.', 'Minimum %d rows required.', $min, 'acf-repeater-gallery-extended' ),
                $min
            );
        }

        return sprintf(
            /* translators: %d: Maximum row count. */
            _n( 'Maximum %d row allowed.', 'Maximum %d rows allowed.', $max, 'acf-repeater-gallery-extended' ),
            $max
        );
    }

    public function input_admin_enqueue_scripts(): void {
        // Assets are enqueued centrally by ARGE\Admin\Assets.
    }

    /**
     * Parse editor_subfields JSON and return sub_fields array for render_field.
     * Registers each with ACF so it renders and saves correctly.
     *
     * @param array<string, mixed> $field       Repeater field config.
     * @param array<int, array<string, mixed>> $existing   Already-loaded sub_fields (from database).
     * @return array<int, array<string, mixed>>
     */
    /**
     * Parse editor_subfields JSON and return sub_fields array for render_field.
     * Reads from a dedicated option keyed by field key, not from the field
     * config itself (ACF's save handler doesn't persist custom field settings
     * through its data pipeline reliably).
     *
     * @param array<string, mixed> $field       Repeater field config.
     * @param array<int, array<string, mixed>> $existing   Already-loaded sub_fields (from database).
     * @return array<int, array<string, mixed>>
     */
    private function ensure_sub_fields( array $field, array $existing ): array {
        if ( ! empty( $existing ) ) {
            return $existing;
        }

        $field_key = $field['key'] ?? '';
        if ( '' === $field_key ) {
            return [];
        }

        $option_key = 'arge_repeater_subfields_' . $field_key;
        $defs       = get_option( $option_key, [] );
        if ( ! is_array( $defs ) || empty( $defs ) ) {
            return [];
        }

        $result = [];
        foreach ( $defs as $def ) {
            $name  = $def['name'] ?? '';
            $label = $def['label'] ?? $name;
            $type  = $def['type'] ?? 'text';
            $key   = $def['key'] ?? 'field_' . md5( $field_key . $name );

            if ( '' === $name ) {
                continue;
            }

            $result[] = [
                'key'        => $key,
                'name'       => $name,
                'label'      => $label,
                'type'       => $type,
                'parent'     => $field_key,
                'prefix'     => $field['prefix'] ?? '',
                'value'      => null,
                'menu_order' => count( $result ),
            ];
        }

        return $result;
    }
}
