/**
 * Gallery admin UI controller.
 */
import './GalleryField.scss';

class GalleryController {
	constructor( root ) {
		this.root = root;
		this.input = root.querySelector( '.arge-gallery__ids' );
		this.preview = root.querySelector( '.arge-gallery__preview' );
		this.fieldKey = root.dataset.key || '';
		this.fieldName = root.dataset.name || '';
		this.postId = parseInt( root.dataset.postId, 10 ) || 0;
		this.min = parseInt( root.dataset.min, 10 ) || 0;
		this.max = parseInt( root.dataset.max, 10 ) || 0;
		this.insert = root.dataset.insert === 'prepend' ? 'prepend' : 'append';
		this.filter = this.readFilter();

		this.buildBulkToolbar();
		this.bindEvents();
		// The server-rendered preview items are the source of truth on load.
		this.preview
			.querySelectorAll( '.arge-gallery__item' )
			.forEach( ( item ) => this.addSelectControl( item ) );
		this.syncInput();
		this.updateToolbar();
	}

	get config() {
		return window.argeGalleryAdmin || {};
	}

	readFilter() {
		let mimes = [];
		try {
			mimes = JSON.parse( this.root.dataset.mimes || '[]' );
		} catch ( e ) {
			mimes = [];
		}
		return {
			mimes: Array.isArray( mimes ) ? mimes : [],
			minSize: parseInt( this.root.dataset.minSize, 10 ) || 0,
			maxSize: parseInt( this.root.dataset.maxSize, 10 ) || 0,
			minWidth: parseInt( this.root.dataset.minWidth, 10 ) || 0,
			maxWidth: parseInt( this.root.dataset.maxWidth, 10 ) || 0,
			minHeight: parseInt( this.root.dataset.minHeight, 10 ) || 0,
			maxHeight: parseInt( this.root.dataset.maxHeight, 10 ) || 0,
		};
	}

	get strings() {
		return (
			( window.argeGalleryAdmin && window.argeGalleryAdmin.strings ) || {}
		);
	}

	bindEvents() {
		this.root
			.querySelector( '.arge-gallery__add' )
			.addEventListener( 'click', () => {
				this.openMediaFrame();
			} );

		this.root
			.querySelector( '.arge-gallery__clear' )
			.addEventListener( 'click', () => {
				this.preview.replaceChildren();
				this.syncInput();
				this.updateToolbar();
			} );

		this.preview.addEventListener( 'click', ( event ) => {
			const editButton = event.target.closest( '.arge-gallery__edit' );
			if ( editButton ) {
				this.toggleMeta( editButton );
				return;
			}

			const removeButton = event.target.closest(
				'.arge-gallery__remove'
			);
			if ( ! removeButton ) {
				return;
			}
			const item = removeButton.closest( '.arge-gallery__item' );
			if ( item ) {
				item.remove();
				this.syncInput();
				this.updateToolbar();
			}
		} );

		this.bindDragEvents();
	}

	toggleMeta( button ) {
		const item = button.closest( '.arge-gallery__item' );
		if ( ! item ) {
			return;
		}
		const panel = item.querySelector( '.arge-gallery__meta' );
		if ( ! panel ) {
			return;
		}
		const isHidden = panel.hasAttribute( 'hidden' );
		if ( isHidden ) {
			panel.removeAttribute( 'hidden' );
		} else {
			panel.setAttribute( 'hidden', '' );
		}
		button.setAttribute( 'aria-expanded', isHidden ? 'true' : 'false' );
	}

	bindDragEvents() {
		let draggedItem = null;

		this.preview.addEventListener( 'dragstart', ( event ) => {
			const item = event.target.closest( '.arge-gallery__item' );
			if ( ! item ) {
				return;
			}
			draggedItem = item;
			item.classList.add( 'arge-gallery__item--dragging' );
			event.dataTransfer.effectAllowed = 'move';
		} );

		this.preview.addEventListener( 'dragend', ( event ) => {
			const item = event.target.closest( '.arge-gallery__item' );
			if ( ! item ) {
				return;
			}
			item.classList.remove( 'arge-gallery__item--dragging' );
			draggedItem = null;
			this.syncInput();
		} );

		this.preview.addEventListener( 'dragover', ( event ) => {
			event.preventDefault();
			const targetItem = event.target.closest( '.arge-gallery__item' );
			if ( ! targetItem || targetItem === draggedItem ) {
				return;
			}

			const items = Array.from( this.preview.children );
			const draggedIndex = items.indexOf( draggedItem );
			const targetIndex = items.indexOf( targetItem );

			if ( draggedIndex < targetIndex ) {
				this.preview.insertBefore(
					draggedItem,
					targetItem.nextSibling
				);
			} else {
				this.preview.insertBefore( draggedItem, targetItem );
			}
		} );
	}

	openMediaFrame() {
		const library = {
			type: this.filter.mimes.length ? this.filter.mimes : 'image',
		};

		const frame = wp.media( {
			title: this.strings.addImages,
			button: { text: this.strings.select },
			multiple: true,
			library,
		} );

		frame.on( 'select', () => {
			const selection = frame.state().get( 'selection' ).toJSON();

			// New selections respect the insert setting: append after existing
			// items, or prepend before the first one (keeping selection order).
			const additions =
				this.insert === 'prepend'
					? selection.slice().reverse()
					: selection;
			let rejected = 0;

			additions.forEach( ( attachment ) => {
				if ( this.max > 0 && this.getIds().length >= this.max ) {
					return;
				}
				if ( this.hasItem( attachment.id ) ) {
					return;
				}
				if ( ! this.attachmentPasses( attachment ) ) {
					rejected += 1;
					return;
				}
				this.insertItem( attachment );
			} );

			if ( rejected > 0 && this.strings.filterRejected ) {
				// eslint-disable-next-line no-alert
				window.alert(
					this.strings.filterRejected.replace( '%d', rejected )
				);
			}

			this.syncInput();
			this.updateToolbar();
		} );

		frame.open();
	}

	attachmentPasses( att ) {
		const f = this.filter;
		const mime = ( att.mime || '' ).toLowerCase();

		if (
			f.mimes.length &&
			! f.mimes.map( ( m ) => m.toLowerCase() ).includes( mime )
		) {
			return false;
		}

		const size = parseInt( att.filesizeInBytes, 10 ) || 0;
		if ( f.minSize > 0 && size > 0 && size < f.minSize ) {
			return false;
		}
		if ( f.maxSize > 0 && size > f.maxSize ) {
			return false;
		}

		const width = parseInt( att.width, 10 ) || 0;
		const height = parseInt( att.height, 10 ) || 0;
		if ( f.minWidth > 0 && width > 0 && width < f.minWidth ) {
			return false;
		}
		if ( f.maxWidth > 0 && width > f.maxWidth ) {
			return false;
		}
		if ( f.minHeight > 0 && height > 0 && height < f.minHeight ) {
			return false;
		}
		if ( f.maxHeight > 0 && height > f.maxHeight ) {
			return false;
		}

		return true;
	}

	thumbUrl( attachment ) {
		return (
			attachment?.sizes?.thumbnail?.url ||
			attachment?.sizes?.medium?.url ||
			attachment?.url ||
			attachment?.icon ||
			''
		);
	}

	hasItem( id ) {
		return !! this.preview.querySelector(
			`.arge-gallery__item[data-id="${ id }"]`
		);
	}

	/**
	 * Build one gallery item (thumb + edit/remove buttons + metadata panel)
	 * and insert it per the field's insert setting.
	 * @param {Object} attachment Media attachment model attributes.
	 */
	insertItem( attachment ) {
		const id = attachment.id;
		const item = document.createElement( 'div' );
		item.className = 'arge-gallery__item';
		item.dataset.id = id;
		item.dataset.filename = attachment.filename || '';
		item.dataset.date = attachment.dateFormatted || attachment.date || '';
		item.setAttribute( 'role', 'listitem' );
		item.setAttribute( 'draggable', 'true' );

		const img = document.createElement( 'img' );
		img.className = 'arge-gallery__thumb';
		img.src = this.thumbUrl( attachment );
		img.alt = '';

		const edit = document.createElement( 'button' );
		edit.type = 'button';
		edit.className = 'arge-gallery__edit';
		edit.setAttribute( 'aria-expanded', 'false' );
		edit.setAttribute(
			'aria-label',
			this.strings.editImage || 'Edit image details'
		);
		edit.textContent = '✎';

		const remove = document.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'arge-gallery__remove';
		remove.setAttribute(
			'aria-label',
			this.strings.removeImage || 'Remove image'
		);
		remove.textContent = '×';

		item.appendChild( img );
		item.appendChild( edit );
		item.appendChild( remove );
		item.appendChild( this.buildMetaPanel( attachment ) );
		this.addSelectControl( item );

		if ( this.insert === 'prepend' ) {
			this.preview.insertBefore( item, this.preview.firstChild );
		} else {
			this.preview.appendChild( item );
		}
	}

	/**
	 * Add a selection checkbox to a gallery item (idempotent).
	 * @param {HTMLElement} item Gallery item element.
	 */
	addSelectControl( item ) {
		if ( item.querySelector( '.arge-gallery__select' ) ) {
			return;
		}
		const checkbox = document.createElement( 'input' );
		checkbox.type = 'checkbox';
		checkbox.className = 'arge-gallery__select';
		checkbox.setAttribute( 'aria-label', this.strings.select || 'Select' );
		item.insertBefore( checkbox, item.firstChild );
	}

	buildMetaPanel( attachment ) {
		const id = attachment.id;
		const base = `arge_gallery_meta[${ this.fieldKey }][${ id }]`;
		const panel = document.createElement( 'div' );
		panel.className = 'arge-gallery__meta';
		panel.setAttribute( 'hidden', '' );

		panel.appendChild(
			this.buildField(
				'text',
				this.strings.title || 'Title',
				`${ base }[title]`,
				attachment.title || ''
			)
		);
		panel.appendChild(
			this.buildField(
				'textarea',
				this.strings.caption || 'Caption',
				`${ base }[caption]`,
				attachment.caption || ''
			)
		);
		panel.appendChild(
			this.buildField(
				'text',
				this.strings.alt || 'Alternative Text',
				`${ base }[alt]`,
				attachment.alt || ''
			)
		);
		panel.appendChild(
			this.buildField(
				'textarea',
				this.strings.description || 'Description',
				`${ base }[description]`,
				attachment.description || ''
			)
		);
		panel.appendChild(
			this.buildField(
				'url',
				this.strings.link || 'Link',
				`${ base }[link]`,
				''
			)
		);

		return panel;
	}

	buildField( type, labelText, name, value ) {
		const label = document.createElement( 'label' );
		label.className = 'arge-gallery__field';

		const span = document.createElement( 'span' );
		span.textContent = labelText;
		label.appendChild( span );

		let control;
		if ( type === 'textarea' ) {
			control = document.createElement( 'textarea' );
			control.rows = 2;
			control.value = value;
		} else {
			control = document.createElement( 'input' );
			control.type = type;
			control.value = value;
		}
		control.name = name;
		label.appendChild( control );

		return label;
	}

	getIds() {
		return Array.from(
			this.preview.querySelectorAll( '.arge-gallery__item' )
		).map( ( item ) => parseInt( item.dataset.id, 10 ) );
	}

	syncInput() {
		this.input.value = this.getIds().join( ',' );
	}

	updateToolbar() {
		const count = this.getIds().length;
		const addButton = this.root.querySelector( '.arge-gallery__add' );
		if ( addButton ) {
			addButton.disabled = this.max > 0 && count >= this.max;
		}
	}

	/**
	 * Build the bulk-operations toolbar: select-all, caption/alt/link inputs
	 * with an Apply-to-selected action, sort buttons, and a status region.
	 */
	buildBulkToolbar() {
		const s = this.strings;
		const bar = document.createElement( 'div' );
		bar.className = 'arge-gallery__bulk';

		const heading = document.createElement( 'strong' );
		heading.className = 'arge-gallery__bulk-heading';
		heading.textContent = s.bulkHeading || 'Bulk edit selected';
		bar.appendChild( heading );

		const selectAll = document.createElement( 'label' );
		selectAll.className = 'arge-gallery__bulk-all';
		this.selectAllInput = document.createElement( 'input' );
		this.selectAllInput.type = 'checkbox';
		this.selectAllInput.className = 'arge-gallery__select-all';
		selectAll.appendChild( this.selectAllInput );
		const selectAllText = document.createElement( 'span' );
		selectAllText.textContent = s.selectAll || 'Select all';
		selectAll.appendChild( selectAllText );
		bar.appendChild( selectAll );

		this.bulkInputs = {
			caption: this.buildBulkInput( 'textarea', s.caption || 'Caption' ),
			alt: this.buildBulkInput( 'text', s.alt || 'Alternative Text' ),
			link: this.buildBulkInput( 'url', s.link || 'Link' ),
		};
		bar.appendChild( this.bulkInputs.caption.wrap );
		bar.appendChild( this.bulkInputs.alt.wrap );
		bar.appendChild( this.bulkInputs.link.wrap );

		const apply = document.createElement( 'button' );
		apply.type = 'button';
		apply.className = 'button arge-gallery__bulk-apply';
		apply.textContent = s.applyToSelected || 'Apply to selected';
		this.bulkApplyButton = apply;
		bar.appendChild( apply );

		const sortWrap = document.createElement( 'div' );
		sortWrap.className = 'arge-gallery__bulk-sort';
		sortWrap.appendChild(
			this.buildSortButton(
				'filename',
				s.sortFilename || 'Sort by filename'
			)
		);
		sortWrap.appendChild(
			this.buildSortButton( 'date', s.sortDate || 'Sort by date' )
		);
		sortWrap.appendChild(
			this.buildSortButton( 'reverse', s.reverseOrder || 'Reverse order' )
		);
		bar.appendChild( sortWrap );

		this.bulkStatus = document.createElement( 'p' );
		this.bulkStatus.className = 'arge-gallery__bulk-status';
		this.bulkStatus.setAttribute( 'role', 'status' );
		this.bulkStatus.setAttribute( 'aria-live', 'polite' );
		bar.appendChild( this.bulkStatus );

		this.root.appendChild( bar );

		this.selectAllInput.addEventListener( 'change', () => {
			const checked = this.selectAllInput.checked;
			this.preview
				.querySelectorAll( '.arge-gallery__select' )
				.forEach( ( cb ) => {
					cb.checked = checked;
				} );
		} );

		apply.addEventListener( 'click', () => this.applyBulk() );
	}

	buildBulkInput( type, labelText ) {
		const wrap = document.createElement( 'label' );
		wrap.className = 'arge-gallery__bulk-field';
		const span = document.createElement( 'span' );
		span.textContent = labelText;
		wrap.appendChild( span );

		let control;
		if ( type === 'textarea' ) {
			control = document.createElement( 'textarea' );
			control.rows = 1;
		} else {
			control = document.createElement( 'input' );
			control.type = type;
		}
		control.className = 'arge-gallery__bulk-input';
		wrap.appendChild( control );
		return { wrap, control };
	}

	buildSortButton( mode, labelText ) {
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'button arge-gallery__bulk-sort-btn';
		button.dataset.sort = mode;
		button.textContent = labelText;
		button.addEventListener( 'click', () => this.sortItems( mode ) );
		return button;
	}

	/**
	 * Deterministically reorder items. Mirrors the pure PHP
	 * Gallery\MetadataBatch::sort (natural filename, string date, reverse) with
	 * a stable original-index tie-break.
	 * @param {string} mode One of 'filename', 'date', 'reverse'.
	 */
	sortItems( mode ) {
		const items = Array.from(
			this.preview.querySelectorAll( '.arge-gallery__item' )
		);
		const decorated = items.map( ( el, index ) => ( {
			el,
			index,
			filename: ( el.dataset.filename || '' ).toLowerCase(),
			date: el.dataset.date || '',
		} ) );

		let ordered;
		if ( mode === 'reverse' ) {
			ordered = decorated.slice().reverse();
		} else if ( mode === 'filename' ) {
			ordered = decorated.slice().sort(
				( a, b ) =>
					a.filename.localeCompare( b.filename, undefined, {
						numeric: true,
						sensitivity: 'base',
					} ) || a.index - b.index
			);
		} else if ( mode === 'date' ) {
			ordered = decorated.slice().sort( ( a, b ) => {
				if ( a.date < b.date ) {
					return -1;
				}
				if ( a.date > b.date ) {
					return 1;
				}
				return a.index - b.index;
			} );
		} else {
			return;
		}

		ordered.forEach( ( d ) => this.preview.appendChild( d.el ) );
		this.syncInput();
	}

	getSelectedIds() {
		return Array.from(
			this.preview.querySelectorAll( '.arge-gallery__item' )
		)
			.filter( ( item ) => {
				const cb = item.querySelector( '.arge-gallery__select' );
				return cb && cb.checked;
			} )
			.map( ( item ) => parseInt( item.dataset.id, 10 ) );
	}

	/**
	 * Apply the filled caption/alt/link fields across every selected image via
	 * the bulk AJAX endpoint, then reflect the per-image outcome in the UI.
	 */
	async applyBulk() {
		const s = this.strings;
		const ids = this.getSelectedIds();
		if ( ! ids.length ) {
			this.setBulkStatus(
				s.noSelection || 'Select at least one image first.'
			);
			return;
		}

		const changes = {};
		const caption = this.bulkInputs.caption.control.value;
		const alt = this.bulkInputs.alt.control.value;
		const link = this.bulkInputs.link.control.value;
		if ( caption.trim() !== '' ) {
			changes.caption = caption;
		}
		if ( alt.trim() !== '' ) {
			changes.alt = alt;
		}
		if ( link.trim() !== '' ) {
			changes.link = link;
		}

		if ( ! Object.keys( changes ).length ) {
			this.setBulkStatus(
				s.noChanges || 'Enter a caption, alt text, or link to apply.'
			);
			return;
		}

		const config = this.config;
		if ( ! config.ajaxUrl || ! config.nonce ) {
			this.setBulkStatus(
				s.bulkError || 'Bulk update failed. Please try again.'
			);
			return;
		}

		const body = new FormData();
		body.append( 'action', 'arge_gallery_bulk' );
		body.append( 'nonce', config.nonce );
		body.append( 'post_id', this.postId );
		body.append( 'field_name', this.fieldName );
		ids.forEach( ( id ) => body.append( 'ids[]', id ) );
		Object.entries( changes ).forEach( ( [ key, value ] ) =>
			body.append( `changes[${ key }]`, value )
		);

		this.bulkApplyButton.disabled = true;
		try {
			const response = await window.fetch( config.ajaxUrl, {
				method: 'POST',
				body,
				credentials: 'same-origin',
			} );
			const json = await response.json();
			if ( ! json || ! json.success || ! json.data ) {
				this.setBulkStatus(
					( json && json.data && json.data.message ) ||
						s.bulkError ||
						'Bulk update failed.'
				);
				return;
			}
			this.renderBulkReport( json.data.report || [], changes );
			const summary = json.data.summary || { applied: 0, failed: 0 };
			const template = s.bulkResult || '%1$d updated, %2$d failed.';
			this.setBulkStatus(
				template
					.replace( '%1$d', summary.applied )
					.replace( '%2$d', summary.failed )
			);
		} catch ( e ) {
			this.setBulkStatus(
				s.bulkError || 'Bulk update failed. Please try again.'
			);
		} finally {
			this.bulkApplyButton.disabled = false;
		}
	}

	/**
	 * Mark each item per its report outcome, and — crucially — mirror applied
	 * values into the item's inline metadata inputs so the normal field save
	 * does not clobber the freshly bulk-applied values.
	 * @param {Array}  report  Per-image outcome rows from the endpoint.
	 * @param {Object} changes The changeset that was applied.
	 */
	renderBulkReport( report, changes ) {
		report.forEach( ( row ) => {
			const item = this.preview.querySelector(
				`.arge-gallery__item[data-id="${ row.id }"]`
			);
			if ( ! item ) {
				return;
			}
			item.classList.remove(
				'arge-gallery__item--applied',
				'arge-gallery__item--failed'
			);
			item.classList.add(
				row.success
					? 'arge-gallery__item--applied'
					: 'arge-gallery__item--failed'
			);
			if ( row.message ) {
				item.setAttribute( 'title', row.message );
			}
			if ( row.success ) {
				this.syncItemInputs( item, changes );
			}
		} );
	}

	syncItemInputs( item, changes ) {
		const setValue = ( prop, value ) => {
			const control = item.querySelector( `[name$="[${ prop }]"]` );
			if ( control ) {
				control.value = value;
			}
		};
		if ( Object.prototype.hasOwnProperty.call( changes, 'caption' ) ) {
			setValue( 'caption', changes.caption );
		}
		if ( Object.prototype.hasOwnProperty.call( changes, 'alt' ) ) {
			setValue( 'alt', changes.alt );
		}
		if ( Object.prototype.hasOwnProperty.call( changes, 'link' ) ) {
			setValue( 'link', changes.link );
		}
	}

	setBulkStatus( message ) {
		if ( this.bulkStatus ) {
			this.bulkStatus.textContent = message;
		}
	}
}

function initGalleries() {
	document.querySelectorAll( '.arge-gallery' ).forEach( ( gallery ) => {
		new GalleryController( gallery );
	} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initGalleries );
} else {
	initGalleries();
}
