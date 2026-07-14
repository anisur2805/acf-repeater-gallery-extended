/**
 * Editor UI for the dynamic `arge/gallery` block.
 *
 * Hand-written against the `window.wp.*` globals (no @wordpress/* npm imports),
 * so the build works without the block-editor packages installed. The server
 * render (arge_render_gallery → GalleryRenderer) is the single source of truth;
 * here we only collect attributes and show a ServerSideRender preview.
 *
 * @see decisions/0008-gallery-block-editor-script-strategy.md
 */
( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = ( wp.i18n && wp.i18n.__ ) || function ( s ) {
		return s;
	};
	var InspectorControls =
		( wp.blockEditor && wp.blockEditor.InspectorControls ) ||
		( wp.editor && wp.editor.InspectorControls );
	var c = wp.components || {};
	var ServerSideRender = wp.serverSideRender;
	var TEXT_DOMAIN = 'acf-repeater-gallery-extended';

	function edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;

		var panel = el(
			c.PanelBody,
			{ title: __( 'Gallery settings', TEXT_DOMAIN ), initialOpen: true },
			el( c.TextControl, {
				label: __( 'Gallery field name', TEXT_DOMAIN ),
				help: __(
					'The name of a Gallery (Extended) field on the current post.',
					TEXT_DOMAIN
				),
				value: a.field || '',
				onChange: function ( v ) {
					set( { field: v } );
				},
			} ),
			el( c.RangeControl, {
				label: __( 'Columns', TEXT_DOMAIN ),
				value: a.columns,
				min: 1,
				max: 6,
				onChange: function ( v ) {
					set( { columns: v } );
				},
			} ),
			el( c.ToggleControl, {
				label: __( 'Enable lightbox', TEXT_DOMAIN ),
				checked: !! a.lightbox,
				onChange: function ( v ) {
					set( { lightbox: v } );
				},
			} ),
			el( c.SelectControl, {
				label: __( 'Image size', TEXT_DOMAIN ),
				value: a.size,
				options: [
					{ label: __( 'Thumbnail', TEXT_DOMAIN ), value: 'thumbnail' },
					{ label: __( 'Medium', TEXT_DOMAIN ), value: 'medium' },
					{ label: __( 'Large', TEXT_DOMAIN ), value: 'large' },
					{ label: __( 'Full', TEXT_DOMAIN ), value: 'full' },
				],
				onChange: function ( v ) {
					set( { size: v } );
				},
			} )
		);

		var preview;
		if ( ! a.field ) {
			preview = el(
				c.Placeholder || 'div',
				{
					icon: 'format-gallery',
					label: __( 'ACF Gallery (Extended)', TEXT_DOMAIN ),
					instructions: __(
						'Enter a gallery field name in the block settings to preview it.',
						TEXT_DOMAIN
					),
				}
			);
		} else if ( ServerSideRender ) {
			preview = el( ServerSideRender, {
				block: 'arge/gallery',
				attributes: a,
			} );
		} else {
			preview = el(
				'p',
				null,
				__( 'This gallery renders on the frontend.', TEXT_DOMAIN )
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
		edit: edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
