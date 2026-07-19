/**
 * Editor UI for the dynamic `arge/gallery` block.
 *
 * Hand-written against the `window.wp.*` globals (no @wordpress/* npm imports),
 * so the build works without the block-editor packages installed. The server
 * render (arge_render_gallery → GalleryRenderer) is the single source of truth;
 * here we only collect attributes and show a ServerSideRender preview.
 *
 * @param {Object} wp The global `window.wp` object.
 * @see decisions/0008-gallery-block-editor-script-strategy.md
 */
( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	const el = wp.element.createElement;
	const Fragment = wp.element.Fragment;
	const __ =
		( wp.i18n && wp.i18n.__ ) ||
		function ( s ) {
			return s;
		};
	const InspectorControls =
		( wp.blockEditor && wp.blockEditor.InspectorControls ) ||
		( wp.editor && wp.editor.InspectorControls );
	const c = wp.components || {};
	const ServerSideRender = wp.serverSideRender;

	function edit( props ) {
		const a = props.attributes;
		const set = props.setAttributes;

		const panel = el(
			c.PanelBody,
			{
				title: __(
					'Gallery settings',
					'acf-repeater-gallery-extended'
				),
				initialOpen: true,
			},
			el( c.TextControl, {
				label: __(
					'Gallery field name',
					'acf-repeater-gallery-extended'
				),
				help: __(
					'The name of a Gallery (Extended) field on the current post.',
					'acf-repeater-gallery-extended'
				),
				value: a.field || '',
				onChange( v ) {
					set( { field: v } );
				},
			} ),
			el( c.RangeControl, {
				label: __( 'Columns', 'acf-repeater-gallery-extended' ),
				value: a.columns,
				min: 1,
				max: 6,
				onChange( v ) {
					set( { columns: v } );
				},
			} ),
			el( c.ToggleControl, {
				label: __( 'Enable lightbox', 'acf-repeater-gallery-extended' ),
				checked: !! a.lightbox,
				onChange( v ) {
					set( { lightbox: v } );
				},
			} ),
			el( c.SelectControl, {
				label: __( 'Image size', 'acf-repeater-gallery-extended' ),
				value: a.size,
				options: [
					{
						label: __(
							'Thumbnail',
							'acf-repeater-gallery-extended'
						),
						value: 'thumbnail',
					},
					{
						label: __( 'Medium', 'acf-repeater-gallery-extended' ),
						value: 'medium',
					},
					{
						label: __( 'Large', 'acf-repeater-gallery-extended' ),
						value: 'large',
					},
					{
						label: __( 'Full', 'acf-repeater-gallery-extended' ),
						value: 'full',
					},
				],
				onChange( v ) {
					set( { size: v } );
				},
			} )
		);

		let preview;
		if ( ! a.field ) {
			preview = el( c.Placeholder || 'div', {
				icon: 'format-gallery',
				label: __(
					'ACF Gallery (Extended)',
					'acf-repeater-gallery-extended'
				),
				instructions: __(
					'Enter a gallery field name in the block settings to preview it.',
					'acf-repeater-gallery-extended'
				),
			} );
		} else if ( ServerSideRender ) {
			preview = el( ServerSideRender, {
				block: 'arge/gallery',
				attributes: a,
			} );
		} else {
			preview = el(
				'p',
				null,
				__(
					'This gallery renders on the frontend.',
					'acf-repeater-gallery-extended'
				)
			);
		}

		return el(
			Fragment,
			null,
			InspectorControls ? el( InspectorControls, null, panel ) : null,
			preview
		);
	}

	wp.blocks.registerBlockType( 'arge/gallery', {
		edit,
		save() {
			return null;
		},
	} );
} )( window.wp );
