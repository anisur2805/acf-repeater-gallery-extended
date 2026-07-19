/**
 * Editor UI for blocks registered with arge_register_block_type() (Slice D2).
 *
 * Hand-written against the `window.wp.*` globals (no @wordpress/* npm imports),
 * reusing the strategy proven in Slice B3 — see decisions/0008 and 0013.
 *
 * Strategy:
 *  - Edit view: ACF's OWN server-rendered field form, fetched from the
 *    `arge_block_form` AJAX endpoint and initialized with `acf.doAction('append')`
 *    so every field type (including this plugin's repeater / gallery / flexible /
 *    clone / oEmbed) behaves exactly as it does on a post edit screen.
 *  - On change (debounced), the form inputs are serialized and POSTed to
 *    `arge_block_save`, which runs them through ACF's update_value pipeline and
 *    returns the flat meta map. That map becomes the block's `data` attribute.
 *  - Preview view: <ServerSideRender>, i.e. the real render_template output.
 *
 * The server render is the single source of truth; nothing is rendered twice.
 */
import './BlocksEditor.scss';

( function ( wp, config, $ ) {
	if ( ! wp || ! wp.blocks || ! wp.element || ! config || ! config.blocks ) {
		return;
	}

	const el = wp.element.createElement;
	const Fragment = wp.element.Fragment;
	const useState = wp.element.useState;
	const useEffect = wp.element.useEffect;
	const useRef = wp.element.useRef;
	const ServerSideRender = wp.serverSideRender;
	const BlockControls =
		( wp.blockEditor && wp.blockEditor.BlockControls ) ||
		( wp.editor && wp.editor.BlockControls );
	const c = wp.components || {};
	const strings = config.strings || {};
	const SAVE_DEBOUNCE_MS = 500;

	/**
	 * POST to admin-ajax with a urlencoded body.
	 *
	 * @param {string} body Already-encoded request body.
	 * @return {Promise<Object>} Resolves with the JSON `data` payload.
	 */
	function post( body ) {
		return fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type':
					'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body,
		} )
			.then( function ( res ) {
				return res.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( 'request-failed' );
				}
				return json.data || {};
			} );
	}

	function encode( params ) {
		return Object.keys( params )
			.map( function ( k ) {
				return (
					encodeURIComponent( k ) +
					'=' +
					encodeURIComponent( params[ k ] )
				);
			} )
			.join( '&' );
	}

	/**
	 * The ACF field form for one block instance.
	 *
	 * @param {Object}   props           Component props.
	 * @param {string}   props.blockName Qualified block name.
	 * @param {Object}   props.data      Current `data` attribute.
	 * @param {Function} props.onChange  Called with the new flat meta map.
	 * @return {Object} Element.
	 */
	function AcfBlockForm( props ) {
		const nodeRef = useRef( null );
		const state = useState( 'loading' );
		const status = state[ 0 ];
		const setStatus = state[ 1 ];

		// The latest data is held in a ref so the (once-only) mount effect never
		// re-fetches the form and blows away in-progress editing.
		const dataRef = useRef( props.data );
		dataRef.current = props.data;

		const onChangeRef = useRef( props.onChange );
		onChangeRef.current = props.onChange;

		useEffect(
			function () {
				if ( ! $ ) {
					setStatus( 'no-jquery' );
					return;
				}

				const node = nodeRef.current;
				let cancelled = false;
				let timer = null;

				post(
					encode( {
						action: 'arge_block_form',
						nonce: config.nonce,
						block: props.blockName,
						data: JSON.stringify( dataRef.current || {} ),
					} )
				)
					.then( function ( payload ) {
						if ( cancelled || ! node ) {
							return;
						}

						if ( ! payload.fields ) {
							setStatus( 'no-fields' );
							return;
						}

						// Trusted markup: ACF's own acf_render_fields() output.
						node.innerHTML = payload.html;
						setStatus( 'ready' );

						if ( window.acf && window.acf.doAction ) {
							window.acf.doAction( 'append', $( node ) );
						}
					} )
					.catch( function () {
						if ( ! cancelled ) {
							setStatus( 'error' );
						}
					} );

				function save() {
					if ( ! node ) {
						return;
					}

					const serialized = $( node ).find( ':input' ).serialize();

					post(
						serialized +
							'&' +
							encode( {
								action: 'arge_block_save',
								nonce: config.nonce,
								block: props.blockName,
							} )
					)
						.then( function ( payload ) {
							if ( ! cancelled && payload && payload.data ) {
								onChangeRef.current( payload.data );
							}
						} )
						.catch( function () {
							// Leave the previous attribute value intact: a failed
							// save must never blank out stored block data.
						} );
				}

				function schedule() {
					window.clearTimeout( timer );
					timer = window.setTimeout( save, SAVE_DEBOUNCE_MS );
				}

				$( node ).on( 'change.arge input.arge', ':input', schedule );
				// ACF fires these when rows/images/layouts change without an input event.
				if ( window.acf && window.acf.addAction ) {
					window.acf.addAction( 'append', schedule );
					window.acf.addAction( 'remove', schedule );
				}

				return function () {
					cancelled = true;
					window.clearTimeout( timer );
					if ( node ) {
						$( node ).off( '.arge' );
					}
					if ( window.acf && window.acf.removeAction ) {
						window.acf.removeAction( 'append', schedule );
						window.acf.removeAction( 'remove', schedule );
					}
				};
			},
			// Mount once per block instance; props are read through refs above.
			[ props.blockName ]
		);

		let message = null;
		if ( 'loading' === status ) {
			message = strings.loading;
		} else if ( 'no-fields' === status ) {
			message = strings.noFields;
		} else if ( 'error' === status ) {
			message = strings.formError;
		} else if ( 'no-jquery' === status ) {
			message = strings.noJquery;
		}

		return el(
			'div',
			{ className: 'arge-block-form' },
			message
				? el( 'p', { className: 'arge-block-form__notice' }, message )
				: null,
			el( 'div', {
				className: 'acf-block-fields acf-fields',
				ref: nodeRef,
			} )
		);
	}

	function makeEdit( block ) {
		return function Edit( props ) {
			const attributes = props.attributes || {};
			const mode = attributes.mode || block.mode || 'preview';

			// `auto` mirrors ACF Pro: edit while selected, preview otherwise.
			const editingState = useState( 'edit' === mode );
			const editing = editingState[ 0 ];
			const setEditing = editingState[ 1 ];

			const showForm =
				editing ||
				( 'auto' === mode && props.isSelected && 'preview' !== mode );

			const toolbar =
				BlockControls && c.ToolbarGroup && c.ToolbarButton
					? el(
							BlockControls,
							null,
							el(
								c.ToolbarGroup,
								null,
								el( c.ToolbarButton, {
									icon: showForm ? 'visibility' : 'edit',
									label: showForm
										? strings.preview
										: strings.edit,
									onClick() {
										setEditing( ! showForm );
									},
								} )
							)
					  )
					: null;

			let body;
			if ( showForm ) {
				body = el( AcfBlockForm, {
					blockName: block.name,
					data: attributes.data,
					onChange( data ) {
						props.setAttributes( { data } );
					},
				} );
			} else if ( ServerSideRender ) {
				body = el( ServerSideRender, {
					block: block.name,
					attributes,
				} );
			} else {
				body = el( 'p', null, block.title );
			}

			return el( Fragment, null, toolbar, body );
		};
	}

	config.blocks.forEach( function ( block ) {
		if ( wp.blocks.getBlockType && wp.blocks.getBlockType( block.name ) ) {
			return;
		}

		wp.blocks.registerBlockType( block.name, {
			apiVersion: 2,
			title: block.title,
			description: block.description,
			category: block.category,
			icon: block.icon,
			keywords: block.keywords,
			supports: block.supports,
			attributes: block.attributes,
			edit: makeEdit( block ),
			// Dynamic block: the server render is the only source of markup.
			save() {
				return null;
			},
		} );
	} );
} )( window.wp, window.argeBlocksEditor, window.jQuery );
