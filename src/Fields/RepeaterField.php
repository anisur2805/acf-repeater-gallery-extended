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
            'min'          => 0,
            'max'          => 0,
            'layout'       => 'table',
            'button_label' => __( 'Add Row', 'acf-repeater-gallery-extended' ),
            'sub_fields'   => [],
            'collapsed'    => '',
            'page_size'    => 0,
        ];
    }

    public function render_field_settings( array $field ): void {
        // Standard settings first — acf_render_field_setting() prefixes the
        // input names with acf_fields[{key}] so ACF persists them into the
        // field config through its own save pipeline.
        acf_render_field_setting(
            $field,
            [
                'label'        => __( 'Minimum Rows', 'acf-repeater-gallery-extended' ),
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
                'label'        => __( 'Maximum Rows', 'acf-repeater-gallery-extended' ),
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
                'label'        => __( 'Rows Per Page', 'acf-repeater-gallery-extended' ),
                'instructions' => __( 'Paginate the editor when a repeater grows large. Leave 0 to show every row. Admin editing only — the saved value and frontend reads always stay complete.', 'acf-repeater-gallery-extended' ),
                'type'         => 'number',
                'name'         => 'page_size',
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

        acf_render_field_setting(
            $field,
            [
                'label'        => __( 'Layout', 'acf-repeater-gallery-extended' ),
                'instructions' => '',
                'type'         => 'radio',
                'name'         => 'layout',
                'choices'      => [
                    'table' => __( 'Table', 'acf-repeater-gallery-extended' ),
                    'block' => __( 'Block', 'acf-repeater-gallery-extended' ),
                    'row'   => __( 'Row', 'acf-repeater-gallery-extended' ),
                ],
                'layout'       => 'horizontal',
            ]
        );

        // Collapsed: pick the subfield whose value labels a collapsed row.
        // Choices come from resolve_sub_fields() (the source of truth), keyed
        // by subfield key to match the key-keyed raw rows used at render time.
        $collapsed_choices = [];
        foreach ( $this->resolve_sub_fields( $field ) as $sub_field ) {
            $sub_key   = (string) ( $sub_field['key'] ?? '' );
            $sub_label = (string) ( $sub_field['label'] ?? ( $sub_field['name'] ?? '' ) );
            if ( '' === $sub_key ) {
                continue;
            }
            $collapsed_choices[ $sub_key ] = '' === $sub_label ? $sub_key : $sub_label;
        }

        acf_render_field_setting(
            $field,
            [
                'label'        => __( 'Collapsed', 'acf-repeater-gallery-extended' ),
                'instructions' => __( 'Select a sub field to label rows when collapsed.', 'acf-repeater-gallery-extended' ),
                'type'         => 'select',
                'name'         => 'collapsed',
                'choices'      => $collapsed_choices,
                'allow_null'   => 1,
                'ui'           => 1,
            ]
        );

        // Subfields editor — stored in a dedicated option, saved over AJAX.
        // Rendered as a div-based ACF setting row (the settings container is
        // div-based in ACF 6; <tr> markup here breaks the DOM).
        $field_key    = $field['key'] ?? '';
        $defs_current = get_option( 'arge_repeater_subfields_' . $field_key, [] );
        $defs_current = is_array( $defs_current ) ? array_values( $defs_current ) : [];
        ?>
        <style>
            .arge-subfield-setting{border-top:1px solid #eaecf0;padding:16px 0 6px;margin-top:8px}
            .arge-subfield-setting .acf-label label{font-weight:600}
            .arge-subfield-list__items{list-style:none;margin:0 0 12px;padding:0}
            .arge-subfield-list__items:empty{display:none}
            .arge-subfield-list__items li{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:8px 12px;margin-bottom:6px;display:flex;align-items:center;gap:10px;font-size:13px}
            .arge-subfield-list__items li code{background:#f0f0f1;padding:2px 6px;border-radius:3px;font-size:12px}
            .arge-subfield-list__items li em{color:#787c82;font-style:normal}
            .arge-subfield-list__items li .arge-subfield-remove{margin-left:auto;color:#b32d2e;border-color:#b32d2e;min-width:30px;padding:0 8px;line-height:2}
            .arge-subfield-list__add{display:flex;gap:8px;align-items:center;flex-wrap:wrap;background:#f6f7f7;border:1px dashed #c3c4c7;border-radius:4px;padding:12px}
            .arge-subfield-list__add input[type="text"],.arge-subfield-list__add select{min-width:150px;margin:0}
        </style>
        <div class="acf-field arge-subfield-setting" data-name="arge_sub_fields">
            <div class="acf-label">
                <label><?php esc_html_e( 'Sub Fields', 'acf-repeater-gallery-extended' ); ?></label>
                <p class="description"><?php esc_html_e( 'Add fields inside this repeater. Changes save instantly.', 'acf-repeater-gallery-extended' ); ?></p>
            </div>
            <div class="acf-input">
                <div class="arge-subfield-list" data-field-key="<?php echo esc_attr( $field_key ); ?>">
                    <ul class="arge-subfield-list__items"></ul>
                    <div class="arge-subfield-list__add">
                        <input type="text" class="arge-subfield-name-input" placeholder="<?php esc_attr_e( 'Field Name', 'acf-repeater-gallery-extended' ); ?>" />
                        <input type="text" class="arge-subfield-label-input" placeholder="<?php esc_attr_e( 'Field Label', 'acf-repeater-gallery-extended' ); ?>" />
                        <select class="arge-subfield-type-select">
                            <?php
                            $types = [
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
                            foreach ( $types as $type_value => $type_label ) :
                                ?>
                                <option value="<?php echo esc_attr( $type_value ); ?>"><?php echo esc_html( $type_label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button button-primary arge-subfield-add"><?php esc_html_e( 'Add Sub Field', 'acf-repeater-gallery-extended' ); ?></button>
                    </div>
                </div>
                <script>
                (function(){
                    var fieldKey = '<?php echo esc_js( $field_key ); ?>';
                    var nonce    = '<?php echo esc_js( wp_create_nonce( 'arge_subfields' ) ); ?>';
                    var defs     = <?php echo wp_json_encode( $defs_current ); ?> || [];

                    var container = document.querySelector('.arge-subfield-list[data-field-key="'+fieldKey+'"]');
                    if(!container){ return; }
                    var items = container.querySelector('.arge-subfield-list__items');
                    if(!items){ return; }

                    function renderList(){
                        items.replaceChildren();
                        defs.forEach(function(d, i){
                            var li = document.createElement('li');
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
                    }

                    function saveToServer(){
                        var fd = new FormData();
                        fd.append('action', 'arge_save_subfields');
                        fd.append('nonce', nonce);
                        fd.append('field_key', fieldKey);
                        fd.append('defs', JSON.stringify(defs));
                        fetch(ajaxurl, {method:'POST', body:fd, credentials:'same-origin'});
                    }

                    var addButton = container.querySelector('.arge-subfield-add');
                    if (addButton) {
                        addButton.addEventListener('click', function(){
                            var nameInput  = container.querySelector('.arge-subfield-name-input');
                            var labelInput = container.querySelector('.arge-subfield-label-input');
                            var typeSelect = container.querySelector('.arge-subfield-type-select');
                            var name  = nameInput.value.trim().toLowerCase().replace(/[^a-z0-9_]/g,'_').replace(/^(\d)/,'_$1');
                            var label = labelInput.value.trim() || name;
                            var type  = typeSelect.value;
                            if(!name){ nameInput.focus(); return; }
                            if(defs.some(function(d){ return d.name === name; })){ nameInput.value=''; nameInput.focus(); return; }
                            defs.push({name:name, label:label, type:type, key:'field_'+Date.now()+Math.random().toString(36).slice(2,6)});
                            nameInput.value  = '';
                            labelInput.value = '';
                            renderList();
                            saveToServer();
                        });
                    }

                    items.addEventListener('click', function(e){
                        var btn = e.target.closest('.arge-subfield-remove');
                        if(!btn) return;
                        defs.splice(parseInt(btn.dataset.index,10),1);
                        renderList();
                        saveToServer();
                    });

                    renderList();
                })();
                </script>
            </div>
        </div>
        <?php
    }

    public function render_field( array $field ): void {
        $rows       = is_array( $field['value'] ) ? $field['value'] : [];
        $sub_fields = $this->resolve_sub_fields( $field );
        $button_label = ! empty( $field['button_label'] ) ? $field['button_label'] : __( 'Add Row', 'acf-repeater-gallery-extended' );

        $layout        = (string) ( $field['layout'] ?? 'table' );
        $wrapper_class = 'arge-repeater arge-repeater--' . esc_attr( $layout );
        $collapsed_key = (string) ( $field['collapsed'] ?? '' );
        $page_size     = intval( $field['page_size'] ?? 0 );

        printf(
            '<div class="%s" data-key="%s" data-layout="%s" data-min="%d" data-max="%d" data-page-size="%d" data-collapsed="%s">',
            esc_attr( $wrapper_class ),
            esc_attr( $field['key'] ),
            esc_attr( $layout ),
            intval( $field['min'] ),
            intval( $field['max'] ),
            intval( $field['page_size'] ?? 0 ),
            esc_attr( $collapsed_key )
        );

        // Top controls bar: client-side row filter + collapse/expand-all.
        echo '<div class="arge-repeater__controls">';
        printf(
            '<input type="search" class="arge-repeater__search" placeholder="%s" aria-label="%s" />',
            esc_attr__( 'Filter rows…', 'acf-repeater-gallery-extended' ),
            esc_attr__( 'Filter rows', 'acf-repeater-gallery-extended' )
        );
        echo '<span class="arge-repeater__controls-spacer"></span>';
        printf(
            '<button type="button" class="button arge-repeater__collapse-all" aria-label="%1$s">%1$s</button>',
            esc_html__( 'Collapse all', 'acf-repeater-gallery-extended' )
        );
        printf(
            '<button type="button" class="button arge-repeater__expand-all" aria-label="%1$s">%1$s</button>',
            esc_html__( 'Expand all', 'acf-repeater-gallery-extended' )
        );
        echo '</div>';

        echo '<div class="arge-repeater__rows" role="list" aria-label="' . esc_attr__( 'Repeater rows', 'acf-repeater-gallery-extended' ) . '">';

        foreach ( $rows as $i => $row ) {
            $this->render_row( $field, $sub_fields, $row, $i );
        }

        echo '</div>';

        // Pager container — populated client-side when Rows Per Page is set.
        // All rows stay in the DOM (and POST) so nothing is truncated on save;
        // pagination only toggles visibility. See decisions/0005.
        if ( $page_size > 0 ) {
            echo '<div class="arge-repeater__pager" role="navigation" aria-label="' . esc_attr__( 'Repeater rows pagination', 'acf-repeater-gallery-extended' ) . '"></div>';
        }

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

        // Collapsed-label: value of the chosen subfield, else "Row N".
        // Resolver is pure (RowRules) so this stays thin glue.
        $collapsed_key   = (string) ( $field['collapsed'] ?? '' );
        $collapse_active = '' !== $collapsed_key;
        $label_text      = $collapse_active
            ? RowRules::collapsedLabel( $row, $collapsed_key, $row_label )
            : $row_label;

        printf(
            '<div class="arge-repeater__row%s" role="listitem" data-index="%s" aria-label="%s">',
            $collapse_active ? ' is-collapsed' : '',
            esc_attr( (string) $index ),
            esc_attr( $row_label )
        );

        echo '<div class="arge-repeater__row-handle" draggable="true" aria-hidden="true"></div>';

        echo '<div class="arge-repeater__row-main">';

        // Collapse header — toggle exposes/hides the row content and shows the
        // collapsed label. Always present so collapse/expand-all is available.
        echo '<div class="arge-repeater__row-header">';
        printf(
            '<button type="button" class="arge-repeater__row-toggle" aria-expanded="%s" aria-label="%s"><span class="arge-repeater__row-caret" aria-hidden="true"></span><span class="arge-repeater__row-label">%s</span></button>',
            $collapse_active ? 'false' : 'true',
            esc_attr__( 'Toggle row', 'acf-repeater-gallery-extended' ),
            esc_html( $label_text )
        );
        echo '</div>';

        echo '<div class="arge-repeater__row-content">';
        foreach ( $sub_fields as $sub_field ) {
            $sub_field['prefix'] = $field['prefix'] . '[' . $field['key'] . '][' . $index . ']';
            // Raw rows are key-keyed; accept name-keyed as fallback.
            $sub_field['value'] = $row[ $sub_field['key'] ] ?? $row[ $sub_field['name'] ] ?? null;
            acf_render_field_wrap( $sub_field );
        }
        echo '</div>';

        echo '</div>';

        echo '<div class="arge-repeater__row-actions">';
        printf(
            '<button type="button" class="button arge-repeater__duplicate-row" aria-label="%s">%s</button>',
            esc_attr__( 'Duplicate row', 'acf-repeater-gallery-extended' ),
            esc_html__( 'Duplicate', 'acf-repeater-gallery-extended' )
        );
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

    /**
     * Inject subfields into the field config at load time so ACF's own
     * loop API (have_rows/get_sub_field) can resolve subfields by name.
     *
     * Hooked automatically by the acf_field base class as
     * acf/load_field/type=repeater_ext because this method exists.
     *
     * @param array<string, mixed> $field Field config.
     * @return array<string, mixed>
     */
    public function load_field( array $field ): array {
        $field['sub_fields'] = $this->resolve_sub_fields( $field );

        return $field;
    }

    public function load_value( $value, $post_id, array $field ): mixed {
        $sub_fields = $this->resolve_sub_fields( $field );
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

        $rows = RowStore::fromMeta( $field['name'], $field['key'], $meta, $sub_fields );

        // ACF's loop API (get_sub_field → get_row_sub_value) reads raw row
        // values by subfield KEY, so the raw value must be key-keyed —
        // matching ACF Pro's repeater. format_value converts to name-keyed.
        $keyed = [];
        foreach ( $rows as $row ) {
            $keyed_row = [];
            foreach ( $sub_fields as $sub_field ) {
                if ( is_array( $row ) && array_key_exists( $sub_field['name'], $row ) ) {
                    $keyed_row[ $sub_field['key'] ] = $row[ $sub_field['name'] ];
                }
            }
            $keyed[] = $keyed_row;
        }

        return $keyed;
    }

    public function update_value( $value, $post_id, array $field ): mixed {
        $sub_fields = $this->resolve_sub_fields( $field );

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
                // Run the value through ACF's update_value filter chain
                // (type/name/key variations). Core field classes only
                // define update_value when they need it, so calling the
                // method directly fatals for e.g. acf_field_text.
                // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- ACF core hook.
                $rows[ $i ][ $name ] = apply_filters( 'acf/update_value', $row[ $name ], $post_id, $sub_field, $row[ $name ] );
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

        $sub_fields = $this->resolve_sub_fields( $field );
        if ( empty( $sub_fields ) ) {
            return $value;
        }

        // Raw rows are key-keyed (ACF loop convention); templates get
        // name-keyed rows with each value run through the subfield's own
        // format_value — matching ACF Pro's repeater output.
        $formatted = [];
        foreach ( $value as $i => $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $out = [];
            foreach ( $sub_fields as $sub_field ) {
                $name = (string) $sub_field['name'];
                $raw  = $row[ $sub_field['key'] ] ?? $row[ $name ] ?? null;

                // acf_format_value() memoizes per "{$post_id}:{$field_name}:formatted",
                // so every row must present the subfield under its own row-scoped meta
                // name — otherwise row 0's formatted value is served for every later
                // row (and leaks to any other field of the same name on this post).
                // ACF Pro's repeater and ACF core's own get_row_sub_field() both
                // rename the subfield to exactly this "{field}_{i}_{sub}" meta key,
                // which also means the two paths share one cache entry per cell.
                $sub_field['name'] = "{$field['name']}_{$i}_{$name}";

                $out[ $name ] = acf_format_value( $raw, $post_id, $sub_field );
            }
            $formatted[] = $out;
        }

        return $formatted;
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
     * Resolve the effective subfields for every lifecycle method
     * (render, load, update, format). Prefers sub_fields already present
     * on the field config, falls back to definitions stored in the
     * per-field option written by the settings editor.
     *
     * @param array<string, mixed> $field Repeater field config.
     * @return array<int, array<string, mixed>>
     */
    private function resolve_sub_fields( array $field ): array {
        // Option is the source of truth (the settings editor writes it);
        // sub_fields already on the config only serve as a fallback so a
        // stale copy saved into the field definition can never shadow it.
        $from_option = $this->ensure_sub_fields( $field, [] );
        if ( ! empty( $from_option ) ) {
            return $from_option;
        }

        return ! empty( $field['sub_fields'] ) && is_array( $field['sub_fields'] )
            ? $field['sub_fields']
            : [];
    }

    /**
     * Build sub_fields from the dedicated option keyed by field key. Stored
     * outside the field config because ACF's field-group save pipeline does
     * not persist custom complex settings reliably.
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

            $sub_field = [
                'key'        => $key,
                'name'       => $name,
                'label'      => $label,
                'type'       => $type,
                'parent'     => $field_key,
                'prefix'     => $field['prefix'] ?? '',
                'value'      => null,
                'menu_order' => count( $result ),
            ];

            // Merge in the field type's own defaults (e.g. textarea
            // new_lines) so ACF's render/format callbacks find every
            // setting they expect.
            if ( function_exists( 'acf_validate_field' ) ) {
                $sub_field = acf_validate_field( $sub_field );
            }

            $result[] = $sub_field;
        }

        return $result;
    }
}
