/**
 * Flexible Content (Extended) admin UI controller.
 *
 * Mirrors the interaction patterns already proven in the repeater
 * (RepeaterApp.js): drag + keyboard reorder, collapse/expand, duplicate with
 * live value copy, and index rewriting on every mutation. The one new axis is
 * the layout: every row belongs to a named layout, chosen from the Add Row menu,
 * and each row carries a hidden `acf_fc_layout` input that travels with it.
 */
import './FlexibleField.scss';

class FlexibleController {
	/**
	 * @param {HTMLElement} root - The flexible content container.
	 */
	constructor( root ) {
		this.root = root;
		this.key = root.dataset.key;
		this.rowsContainer = root.querySelector( '.arge-flexible__rows' );
		this.menu = root.querySelector( '.arge-flexible__menu' );
		this.addButton = root.querySelector( '.arge-flexible__add-row' );
		this.min = parseInt( root.dataset.min, 10 ) || 0;
		this.max = parseInt( root.dataset.max, 10 ) || 0;

		if ( ! this.rowsContainer ) {
			return;
		}

		this.bindEvents();
		this.bindDragEvents();
		this.updateIndices();
		this.updateToolbar();
	}

	bindEvents() {
		this.root.addEventListener( 'click', ( event ) => {
			const button = event.target.closest( 'button' );
			if ( ! button ) {
				return;
			}

			if ( button.classList.contains( 'arge-flexible__add-row' ) ) {
				event.preventDefault();
				this.toggleMenu();
			} else if (
				button.classList.contains( 'arge-flexible__menu-item' )
			) {
				event.preventDefault();
				this.addRow( button.dataset.layout );
				this.toggleMenu( false );
			} else if (
				button.classList.contains( 'arge-flexible__remove-row' )
			) {
				event.preventDefault();
				this.withRow( button, ( row ) => this.removeRow( row ) );
			} else if (
				button.classList.contains( 'arge-flexible__duplicate-row' )
			) {
				event.preventDefault();
				this.withRow( button, ( row ) => this.duplicateRow( row ) );
			} else if (
				button.classList.contains( 'arge-flexible__row-toggle' )
			) {
				event.preventDefault();
				this.withRow( button, ( row ) =>
					this.setRowCollapsed(
						row,
						! row.classList.contains( 'is-collapsed' )
					)
				);
			} else if (
				button.classList.contains( 'arge-flexible__move-up' )
			) {
				event.preventDefault();
				this.withRow( button, ( row ) => this.moveRow( row, -1 ) );
			} else if (
				button.classList.contains( 'arge-flexible__move-down' )
			) {
				event.preventDefault();
				this.withRow( button, ( row ) => this.moveRow( row, 1 ) );
			} else if (
				button.classList.contains( 'arge-flexible__collapse-all' )
			) {
				event.preventDefault();
				this.setAllCollapsed( true );
			} else if (
				button.classList.contains( 'arge-flexible__expand-all' )
			) {
				event.preventDefault();
				this.setAllCollapsed( false );
			}
		} );

		// Close the layout menu on Escape / outside click.
		this.root.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' && this.menu && ! this.menu.hidden ) {
				this.toggleMenu( false );
				if ( this.addButton ) {
					this.addButton.focus();
				}
			}
		} );
		document.addEventListener( 'click', ( event ) => {
			if (
				this.menu &&
				! this.menu.hidden &&
				! this.root.contains( event.target )
			) {
				this.toggleMenu( false );
			}
		} );
	}

	/**
	 * @param {HTMLElement} button   - A clicked row button.
	 * @param {Function}    callback - Called with the button's row, if any.
	 */
	withRow( button, callback ) {
		const row = button.closest( '.arge-flexible__row' );
		if ( row ) {
			callback( row );
		}
	}

	bindDragEvents() {
		let draggedRow = null;

		this.rowsContainer.addEventListener( 'dragstart', ( event ) => {
			const row = event.target.closest( '.arge-flexible__row' );
			if ( ! row ) {
				return;
			}
			draggedRow = row;
			row.classList.add( 'arge-flexible__row--dragging' );
			event.dataTransfer.effectAllowed = 'move';
		} );

		this.rowsContainer.addEventListener( 'dragend', ( event ) => {
			const row = event.target.closest( '.arge-flexible__row' );
			if ( ! row ) {
				return;
			}
			row.classList.remove( 'arge-flexible__row--dragging' );
			draggedRow = null;
			this.updateIndices();
		} );

		this.rowsContainer.addEventListener( 'dragover', ( event ) => {
			event.preventDefault();
			const targetRow = event.target.closest( '.arge-flexible__row' );
			if ( ! targetRow || ! draggedRow || targetRow === draggedRow ) {
				return;
			}

			const rows = Array.from( this.rowsContainer.children );
			if ( rows.indexOf( draggedRow ) < rows.indexOf( targetRow ) ) {
				this.rowsContainer.insertBefore(
					draggedRow,
					targetRow.nextSibling
				);
			} else {
				this.rowsContainer.insertBefore( draggedRow, targetRow );
			}
		} );

		this.rowsContainer.addEventListener( 'dragenter', ( event ) => {
			event.preventDefault();
		} );
	}

	/**
	 * @param {boolean} [force] - Desired open state; toggles when omitted.
	 */
	toggleMenu( force ) {
		if ( ! this.menu || ! this.addButton ) {
			return;
		}
		const open = force === undefined ? this.menu.hidden : force;
		this.menu.hidden = ! open;
		this.addButton.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open ) {
			const first = this.menu.querySelector(
				'.arge-flexible__menu-item:not([disabled])'
			);
			if ( first ) {
				first.focus();
			}
		}
	}

	/**
	 * Append a row of the given layout, cloned from that layout's template.
	 *
	 * @param {string} layout - Layout name.
	 * @return {HTMLElement|null} The created row, or null when capped.
	 */
	addRow( layout ) {
		if ( ! layout || ( this.max > 0 && this.getRowCount() >= this.max ) ) {
			return null;
		}
		if ( this.layoutAtMax( layout ) ) {
			return null;
		}

		const template = this.root.querySelector(
			`#arge-flexible-template-${ this.key }-${ layout }`
		);
		if ( ! template ) {
			return null;
		}

		const wrapper = document.createElement( 'div' );
		wrapper.innerHTML = template.innerHTML
			.replace( /__INDEX__/g, String( this.getRowCount() ) )
			.trim();
		const newRow = wrapper.firstChild;
		if ( ! newRow ) {
			return null;
		}

		this.rowsContainer.appendChild( newRow );
		this.updateIndices();
		this.updateToolbar();

		const firstInput = newRow.querySelector(
			'input:not([type="hidden"]), textarea, select'
		);
		if ( firstInput ) {
			firstInput.focus();
		}

		return newRow;
	}

	removeRow( row ) {
		if ( this.getRowCount() <= this.min ) {
			return;
		}
		row.remove();
		this.updateIndices();
		this.updateToolbar();
	}

	/**
	 * Deep-copy a row into a new adjacent row (i → i+1), shifting later rows.
	 * cloneNode does not carry live form values, so they are copied explicitly.
	 *
	 * @param {HTMLElement} row - The row to duplicate.
	 */
	duplicateRow( row ) {
		if ( this.max > 0 && this.getRowCount() >= this.max ) {
			return;
		}
		if ( this.layoutAtMax( row.dataset.layout ) ) {
			return;
		}

		const clone = row.cloneNode( true );
		this.copyFieldValues( row, clone );
		clone.classList.remove( 'arge-flexible__row--dragging' );
		row.after( clone );

		this.updateIndices();
		this.updateToolbar();
	}

	/**
	 * @param {HTMLElement} source - Source row.
	 * @param {HTMLElement} clone  - Cloned row.
	 */
	copyFieldValues( source, clone ) {
		const selector = 'input, textarea, select';
		const sources = source.querySelectorAll( selector );
		const clones = clone.querySelectorAll( selector );

		sources.forEach( ( sourceEl, index ) => {
			const cloneEl = clones[ index ];
			if ( ! cloneEl ) {
				return;
			}
			if ( sourceEl.type === 'checkbox' || sourceEl.type === 'radio' ) {
				cloneEl.checked = sourceEl.checked;
			} else {
				cloneEl.value = sourceEl.value;
			}
		} );
	}

	/**
	 * @param {HTMLElement} row       - The row.
	 * @param {boolean}     collapsed - Desired collapsed state.
	 */
	setRowCollapsed( row, collapsed ) {
		row.classList.toggle( 'is-collapsed', collapsed );
		const toggle = row.querySelector( '.arge-flexible__row-toggle' );
		if ( toggle ) {
			toggle.setAttribute(
				'aria-expanded',
				collapsed ? 'false' : 'true'
			);
		}
	}

	/**
	 * @param {boolean} collapsed - Collapse (true) or expand (false) every row.
	 */
	setAllCollapsed( collapsed ) {
		this.rows().forEach( ( row ) =>
			this.setRowCollapsed( row, collapsed )
		);
	}

	moveRow( row, direction ) {
		if ( direction === -1 && row.previousElementSibling ) {
			this.rowsContainer.insertBefore( row, row.previousElementSibling );
		} else if ( direction === 1 && row.nextElementSibling ) {
			this.rowsContainer.insertBefore(
				row,
				row.nextElementSibling.nextSibling
			);
		}
		this.updateIndices();
		// Keyboard reorder: keep focus on the moved row's control.
		const button = row.querySelector(
			direction === -1
				? '.arge-flexible__move-up'
				: '.arge-flexible__move-down'
		);
		if ( button ) {
			button.focus();
		}
	}

	/**
	 * @return {HTMLElement[]} All rows in document order.
	 */
	rows() {
		return Array.from(
			this.rowsContainer.querySelectorAll( '.arge-flexible__row' )
		);
	}

	getRowCount() {
		return this.rows().length;
	}

	/**
	 * @param {string} layout - Layout name.
	 * @return {number} How many rows currently use that layout.
	 */
	layoutCount( layout ) {
		return this.rows().filter( ( row ) => row.dataset.layout === layout )
			.length;
	}

	/**
	 * @param {string} layout - Layout name.
	 * @return {boolean} Whether that layout has hit its own Max.
	 */
	layoutAtMax( layout ) {
		const item = this.menu
			? this.menu.querySelector(
					`.arge-flexible__menu-item[data-layout="${ layout }"]`
			  )
			: null;
		const max = item ? parseInt( item.dataset.max, 10 ) || 0 : 0;
		return max > 0 && this.layoutCount( layout ) >= max;
	}

	updateToolbar() {
		const atMax = this.max > 0 && this.getRowCount() >= this.max;
		if ( this.addButton ) {
			this.addButton.disabled = atMax;
		}

		if ( this.menu ) {
			this.menu
				.querySelectorAll( '.arge-flexible__menu-item' )
				.forEach( ( item ) => {
					item.disabled =
						atMax || this.layoutAtMax( item.dataset.layout );
				} );
		}

		const atMin = this.getRowCount() <= this.min;
		this.rows().forEach( ( row ) => {
			const removeButton = row.querySelector(
				'.arge-flexible__remove-row'
			);
			if ( removeButton ) {
				removeButton.disabled = atMin;
			}
		} );
	}

	/**
	 * Rewrite the row-index segment of every name/id/for attribute so the POST
	 * always carries sequential indices — including the hidden acf_fc_layout
	 * input, which shares the same `[{key}][{index}]` prefix.
	 */
	updateIndices() {
		const pattern = new RegExp(
			`(\\[${ this.key }\\]\\[)(?:\\d+|__INDEX__)(\\])`,
			'g'
		);

		this.rows().forEach( ( row, index ) => {
			row.dataset.index = index;

			row.querySelectorAll( '[name], [id], [for]' ).forEach( ( el ) => {
				[ 'name', 'id', 'for' ].forEach( ( attr ) => {
					const value = el.getAttribute( attr );
					if ( ! value ) {
						return;
					}
					el.setAttribute(
						attr,
						value.replace( pattern, `$1${ index }$2` )
					);
				} );
			} );
		} );
	}
}

function initFlexibles() {
	document.querySelectorAll( '.arge-flexible' ).forEach( ( root ) => {
		if ( root.dataset.argeInit ) {
			return;
		}
		root.dataset.argeInit = '1';
		new FlexibleController( root );
	} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initFlexibles );
} else {
	initFlexibles();
}
