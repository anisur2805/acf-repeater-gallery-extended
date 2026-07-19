/**
 * Repeater admin UI controller.
 */
import './RepeaterField.scss';

class RepeaterController {
	/**
	 * @param {HTMLElement} root - The repeater container.
	 */
	constructor( root ) {
		this.root = root;
		this.rowsContainer = root.querySelector( '.arge-repeater__rows' );
		this.template = root.querySelector(
			`#arge-repeater-row-template-${ root.dataset.key }`
		);
		this.min = parseInt( root.dataset.min, 10 ) || 0;
		this.max = parseInt( root.dataset.max, 10 ) || 0;
		// Layout mode: grid keyboard/paste editing is only meaningful for 'table'.
		this.layout = root.dataset.layout || 'table';
		// Rows per page (0 = show every row). Admin-only visibility paging;
		// every row stays in the DOM so the saved value is never truncated.
		this.pageSize = parseInt( root.dataset.pageSize, 10 ) || 0;
		this.currentPage = 0;
		// True while a filter query is active; pagination yields to the filter.
		this.filterActive = false;
		// Subfield key whose value labels a collapsed row ('' = none).
		this.collapsedKey = root.dataset.collapsed || '';

		this.bindEvents();
		if ( this.layout === 'table' ) {
			this.bindGridEvents();
		}
		if ( this.pageSize > 0 ) {
			this.setupPagination();
		}
		this.updateIndices();
		this.updateToolbar();
	}

	bindEvents() {
		this.root.addEventListener( 'click', ( event ) => {
			const button = event.target.closest( 'button' );
			if ( ! button ) {
				return;
			}

			if ( button.classList.contains( 'arge-repeater__add-row' ) ) {
				event.preventDefault();
				this.addRow();
			} else if (
				button.classList.contains( 'arge-repeater__remove-row' )
			) {
				event.preventDefault();
				const row = button.closest( '.arge-repeater__row' );
				if ( row ) {
					this.removeRow( row );
				}
			} else if (
				button.classList.contains( 'arge-repeater__duplicate-row' )
			) {
				event.preventDefault();
				const row = button.closest( '.arge-repeater__row' );
				if ( row ) {
					this.duplicateRow( row );
				}
			} else if (
				button.classList.contains( 'arge-repeater__row-toggle' )
			) {
				event.preventDefault();
				const row = button.closest( '.arge-repeater__row' );
				if ( row ) {
					this.toggleRow( row );
				}
			} else if (
				button.classList.contains( 'arge-repeater__collapse-all' )
			) {
				event.preventDefault();
				this.setAllCollapsed( true );
			} else if (
				button.classList.contains( 'arge-repeater__expand-all' )
			) {
				event.preventDefault();
				this.setAllCollapsed( false );
			} else if (
				button.classList.contains( 'arge-repeater__move-up' )
			) {
				event.preventDefault();
				const row = button.closest( '.arge-repeater__row' );
				if ( row ) {
					this.moveRow( row, -1 );
				}
			} else if (
				button.classList.contains( 'arge-repeater__move-down' )
			) {
				event.preventDefault();
				const row = button.closest( '.arge-repeater__row' );
				if ( row ) {
					this.moveRow( row, 1 );
				}
			}
		} );

		// Live-update the collapsed label as the driving subfield changes.
		if ( this.collapsedKey ) {
			this.rowsContainer.addEventListener( 'input', ( event ) => {
				const row = event.target.closest( '.arge-repeater__row' );
				if ( row && this.isLabelInput( event.target ) ) {
					this.updateRowLabel( row );
				}
			} );
		}

		const search = this.root.querySelector( '.arge-repeater__search' );
		if ( search ) {
			search.addEventListener( 'input', () => {
				this.filterRows( search.value );
			} );
		}

		this.bindDragEvents();
	}

	bindDragEvents() {
		let draggedRow = null;

		this.rowsContainer.addEventListener( 'dragstart', ( event ) => {
			const row = event.target.closest( '.arge-repeater__row' );
			if ( ! row ) {
				return;
			}
			draggedRow = row;
			row.classList.add( 'arge-repeater__row--dragging' );
			event.dataTransfer.effectAllowed = 'move';
		} );

		this.rowsContainer.addEventListener( 'dragend', ( event ) => {
			const row = event.target.closest( '.arge-repeater__row' );
			if ( ! row ) {
				return;
			}
			row.classList.remove( 'arge-repeater__row--dragging' );
			draggedRow = null;
			this.updateIndices();
		} );

		this.rowsContainer.addEventListener( 'dragover', ( event ) => {
			event.preventDefault();
			const targetRow = event.target.closest( '.arge-repeater__row' );
			if ( ! targetRow || targetRow === draggedRow ) {
				return;
			}

			const rows = Array.from( this.rowsContainer.children );
			const draggedIndex = rows.indexOf( draggedRow );
			const targetIndex = rows.indexOf( targetRow );

			if ( draggedIndex < targetIndex ) {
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
	 * Append a new row.
	 *
	 * @param {boolean} focus - Whether to focus/reveal the new row (skipped
	 *                        during multi-cell paste, which adds many at once).
	 * @return {HTMLElement|null} The created row, or null when capped.
	 */
	addRow( focus = true ) {
		if ( this.max > 0 && this.getRowCount() >= this.max ) {
			return null;
		}

		const html = this.template.innerHTML.replace(
			/__INDEX__/g,
			this.getRowCount()
		);
		const wrapper = document.createElement( 'div' );
		wrapper.innerHTML = html.trim();
		const newRow = wrapper.firstChild;

		this.rowsContainer.appendChild( newRow );
		this.updateIndices();
		this.updateToolbar();

		if ( focus ) {
			// Jump to the last page so the new row is visible before focusing.
			if ( this.pageSize > 0 && ! this.filterActive ) {
				this.goToPage( this.pageCount() - 1 );
			}
			const firstInput = newRow.querySelector(
				'input, textarea, select'
			);
			if ( firstInput ) {
				firstInput.focus();
			}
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

		if ( this.pageSize > 0 && ! this.filterActive ) {
			this.renderPagination();
		}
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

		const clone = row.cloneNode( true );
		this.copyFieldValues( row, clone );
		clone.classList.remove( 'arge-repeater__row--dragging' );
		row.after( clone );

		this.updateIndices();
		this.updateToolbar();
	}

	/**
	 * Copy live values of every form control from a source row to a clone.
	 * Controls line up by document order because the markup is identical.
	 *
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
	 * Toggle a single row's collapsed state.
	 *
	 * @param {HTMLElement} row - The row to toggle.
	 */
	toggleRow( row ) {
		this.setRowCollapsed( row, ! row.classList.contains( 'is-collapsed' ) );
	}

	/**
	 * @param {HTMLElement} row       - The row.
	 * @param {boolean}     collapsed - Desired collapsed state.
	 */
	setRowCollapsed( row, collapsed ) {
		row.classList.toggle( 'is-collapsed', collapsed );
		const toggle = row.querySelector( '.arge-repeater__row-toggle' );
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
		this.rowsContainer
			.querySelectorAll( '.arge-repeater__row' )
			.forEach( ( row ) => this.setRowCollapsed( row, collapsed ) );
	}

	/**
	 * Hide rows whose text content does not contain the query (case-insensitive).
	 *
	 * @param {string} query - The filter text.
	 */
	filterRows( query ) {
		const needle = query.trim().toLowerCase();
		this.filterActive = needle !== '';
		this.rowsContainer
			.querySelectorAll( '.arge-repeater__row' )
			.forEach( ( row ) => {
				const match =
					needle === '' ||
					( row.textContent || '' ).toLowerCase().includes( needle );
				row.classList.toggle( 'is-filtered-hidden', ! match );
			} );

		// While filtering, show every match and step aside for pagination;
		// restore paging when the query clears.
		if ( this.pageSize > 0 ) {
			if ( this.filterActive ) {
				this.rowsContainer
					.querySelectorAll( '.arge-repeater__row' )
					.forEach( ( row ) =>
						row.classList.remove( 'is-paged-hidden' )
					);
				if ( this.pager ) {
					this.pager.hidden = true;
				}
			} else {
				if ( this.pager ) {
					this.pager.hidden = false;
				}
				this.renderPagination();
			}
		}
	}

	/**
	 * @param {HTMLElement} el - A form control.
	 * @return {boolean} Whether it drives the collapsed label.
	 */
	isLabelInput( el ) {
		const name = el.getAttribute( 'name' ) || '';
		return name.endsWith( `[${ this.collapsedKey }]` );
	}

	/**
	 * Recompute a row's collapsed label from its driving subfield input,
	 * falling back to "Row N" when empty.
	 *
	 * @param {HTMLElement} row - The row.
	 */
	updateRowLabel( row ) {
		const labelEl = row.querySelector( '.arge-repeater__row-label' );
		if ( ! labelEl ) {
			return;
		}

		const fallback = `${
			( window.argeRepeaterAdmin &&
				window.argeRepeaterAdmin.strings.row ) ||
			'Row'
		} ${ parseInt( row.dataset.index, 10 ) + 1 }`;

		let text = fallback;
		if ( this.collapsedKey ) {
			const input = row.querySelector(
				`[name$="[${ this.collapsedKey }]"]`
			);
			const value = input ? String( input.value ).trim() : '';
			if ( value !== '' ) {
				text = value;
			}
		}

		labelEl.textContent = text;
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
	}

	getRowCount() {
		return this.rowsContainer.children.length;
	}

	updateToolbar() {
		const addButton = this.root.querySelector( '.arge-repeater__add-row' );
		if ( addButton ) {
			addButton.disabled = this.max > 0 && this.getRowCount() >= this.max;
		}

		this.rowsContainer
			.querySelectorAll( '.arge-repeater__row' )
			.forEach( ( row ) => {
				const removeButton = row.querySelector(
					'.arge-repeater__remove-row'
				);
				if ( removeButton ) {
					removeButton.disabled = this.getRowCount() <= this.min;
				}
			} );
	}

	updateIndices() {
		const key = this.root.dataset.key;
		this.rowsContainer
			.querySelectorAll( '.arge-repeater__row' )
			.forEach( ( row, index ) => {
				row.dataset.index = index;
				row.setAttribute(
					'aria-label',
					`${ window.argeRepeaterAdmin.strings.row || 'Row' } ${
						index + 1
					}`
				);

				// Rewrite the row-index segment in all name/id/for attributes.
				// Server-rendered rows use numeric indices ([0], [1], ...);
				// template rows use __INDEX__. Both must be rewritten to the
				// correct sequential index on every reorder/add/remove.
				row.querySelectorAll( '[name], [id], [for]' ).forEach(
					( el ) => {
						[ 'name', 'id', 'for' ].forEach( ( attr ) => {
							const val = el.getAttribute( attr );
							if ( ! val ) {
								return;
							}
							el.setAttribute(
								attr,
								val.replace(
									new RegExp(
										`(\\[${ key }\\]\\[)(?:\\d+|__INDEX__)(\\])`,
										'g'
									),
									`$1${ index }$2`
								)
							);
						} );
					}
				);

				this.updateRowLabel( row );
			} );

		if ( this.pageSize > 0 && this.pager && ! this.filterActive ) {
			this.applyPagination();
		}
	}

	// --- Table-grid keyboard editing + multi-cell paste (table layout only) ---

	bindGridEvents() {
		this.rowsContainer.addEventListener( 'keydown', ( event ) =>
			this.handleGridKeydown( event )
		);
		this.rowsContainer.addEventListener( 'paste', ( event ) =>
			this.handleGridPaste( event )
		);
	}

	/**
	 * @param {EventTarget} el - Event target.
	 * @return {boolean} Whether el is an editable grid cell control.
	 */
	isGridCell( el ) {
		return (
			this.layout === 'table' &&
			el instanceof HTMLElement &&
			el.matches( 'input, textarea, select' ) &&
			!! el.closest( '.arge-repeater__row-content' )
		);
	}

	/**
	 * Column index of a control = position of its `.acf-field` in the row.
	 *
	 * @param {HTMLElement} el - A grid cell control.
	 * @return {number} Zero-based column index, or -1.
	 */
	cellColumnIndex( el ) {
		const field = el.closest( '.acf-field' );
		const content = el.closest( '.arge-repeater__row-content' );
		if ( ! field || ! content ) {
			return -1;
		}
		return Array.from(
			content.querySelectorAll( ':scope > .acf-field' )
		).indexOf( field );
	}

	/**
	 * @param {HTMLElement} row - A repeater row.
	 * @return {NodeList|Array} The row's column `.acf-field` elements.
	 */
	rowFields( row ) {
		const content = row.querySelector( '.arge-repeater__row-content' );
		return content ? content.querySelectorAll( ':scope > .acf-field' ) : [];
	}

	/**
	 * Rows currently visible (not hidden by filter or pagination) — the set
	 * keyboard navigation steps through.
	 *
	 * @return {HTMLElement[]} Visible rows in document order.
	 */
	visibleRows() {
		return Array.from( this.rowsContainer.children ).filter(
			( row ) =>
				row.classList &&
				row.classList.contains( 'arge-repeater__row' ) &&
				! row.classList.contains( 'is-filtered-hidden' ) &&
				! row.classList.contains( 'is-paged-hidden' )
		);
	}

	/**
	 * Focus a specific cell, expanding a collapsed row first.
	 *
	 * @param {HTMLElement} row      - Target row.
	 * @param {number}      colIndex - Target column index.
	 * @return {boolean} Whether a cell was focused.
	 */
	focusCell( row, colIndex ) {
		const field = this.rowFields( row )[ colIndex ];
		if ( ! field ) {
			return false;
		}
		const input = field.querySelector( 'input, textarea, select' );
		if ( ! input ) {
			return false;
		}
		this.setRowCollapsed( row, false );
		input.focus();
		if (
			typeof input.select === 'function' &&
			input.tagName !== 'SELECT' &&
			input.type !== 'checkbox' &&
			input.type !== 'radio'
		) {
			try {
				input.select();
			} catch ( e ) {
				// Some input types disallow select(); ignore.
			}
		}
		return true;
	}

	/**
	 * @param {HTMLElement} row - Current row.
	 * @param {number}      col - Current column.
	 * @param {number}      dir - -1 (up) or 1 (down).
	 * @return {boolean} Whether focus moved.
	 */
	moveToAdjacentRow( row, col, dir ) {
		const rows = this.visibleRows();
		const target = rows[ rows.indexOf( row ) + dir ];
		return target ? this.focusCell( target, col ) : false;
	}

	/**
	 * Move to the previous/next cell, wrapping across row boundaries. Returns
	 * false at the grid edge so the browser's native Tab can leave the field.
	 *
	 * @param {HTMLElement} row      - Current row.
	 * @param {number}      col      - Current column.
	 * @param {boolean}     backward - Move backward (Shift+Tab / Left).
	 * @return {boolean} Whether focus moved within the grid.
	 */
	moveTab( row, col, backward ) {
		const colCount = this.rowFields( row ).length;
		const nextCol = col + ( backward ? -1 : 1 );
		if ( nextCol >= 0 && nextCol < colCount ) {
			return this.focusCell( row, nextCol );
		}
		const rows = this.visibleRows();
		const idx = rows.indexOf( row );
		if ( backward ) {
			const prev = rows[ idx - 1 ];
			return prev ? this.focusCell( prev, colCount - 1 ) : false;
		}
		const next = rows[ idx + 1 ];
		return next ? this.focusCell( next, 0 ) : false;
	}

	/**
	 * Copy the active cell's value down its column to every row below it
	 * (within the currently visible rows). Fires input/change so labels and
	 * ACF listeners update.
	 *
	 * @param {HTMLElement} row    - Row of the active cell.
	 * @param {number}      col    - Column of the active cell.
	 * @param {HTMLElement} source - The active cell control.
	 */
	fillDown( row, col, source ) {
		const rows = this.visibleRows();
		const start = rows.indexOf( row );
		if ( start < 0 ) {
			return;
		}
		for ( let i = start + 1; i < rows.length; i++ ) {
			const field = this.rowFields( rows[ i ] )[ col ];
			const target = field
				? field.querySelector( 'input, textarea, select' )
				: null;
			if ( target ) {
				this.copyControlValue( source, target );
			}
		}
	}

	/**
	 * @param {HTMLElement} source - Source control.
	 * @param {HTMLElement} target - Target control.
	 */
	copyControlValue( source, target ) {
		if ( source.type === 'checkbox' || source.type === 'radio' ) {
			target.checked = source.checked;
		} else {
			target.value = source.value;
		}
		target.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	handleGridKeydown( event ) {
		const el = event.target;
		if ( ! this.isGridCell( el ) ) {
			return;
		}
		const row = el.closest( '.arge-repeater__row' );
		const col = this.cellColumnIndex( el );
		if ( ! row || col < 0 ) {
			return;
		}

		// Fill-down: Ctrl/Cmd+D.
		if (
			( event.metaKey || event.ctrlKey ) &&
			( event.key === 'd' || event.key === 'D' )
		) {
			event.preventDefault();
			this.fillDown( row, col, el );
			return;
		}

		if ( event.metaKey || event.ctrlKey || event.altKey ) {
			return;
		}

		const isTextarea = el.tagName === 'TEXTAREA';
		const isSelect = el.tagName === 'SELECT';

		switch ( event.key ) {
			case 'ArrowDown':
				// Leave textarea/select arrows to their native behaviour.
				if (
					! isTextarea &&
					! isSelect &&
					this.moveToAdjacentRow( row, col, 1 )
				) {
					event.preventDefault();
				}
				break;
			case 'ArrowUp':
				if (
					! isTextarea &&
					! isSelect &&
					this.moveToAdjacentRow( row, col, -1 )
				) {
					event.preventDefault();
				}
				break;
			case 'Enter':
				// Move down; never submit the form from within the grid.
				if ( ! isTextarea && ! isSelect ) {
					event.preventDefault();
					this.moveToAdjacentRow( row, col, 1 );
				}
				break;
			case 'Tab':
				if ( this.moveTab( row, col, event.shiftKey ) ) {
					event.preventDefault();
				}
				break;
			case 'ArrowLeft':
			case 'ArrowRight':
				this.handleHorizontalArrow( event, el, row, col );
				break;
			default:
				break;
		}
	}

	/**
	 * Left/Right only jump cells when the caret sits at the input edge, so
	 * ordinary in-cell caret movement is never hijacked.
	 *
	 * @param {KeyboardEvent} event - The key event.
	 * @param {HTMLElement}   el    - The cell control.
	 * @param {HTMLElement}   row   - The row.
	 * @param {number}        col   - The column.
	 */
	handleHorizontalArrow( event, el, row, col ) {
		if ( el.tagName !== 'INPUT' ) {
			return;
		}
		let start = null;
		let end = null;
		try {
			start = el.selectionStart;
			end = el.selectionEnd;
		} catch ( e ) {
			// Inputs like number/email throw on selectionStart; skip nav.
			return;
		}
		if ( start === null ) {
			return;
		}
		const len = el.value.length;
		if ( event.key === 'ArrowLeft' && start === 0 && end === 0 ) {
			if ( this.moveTab( row, col, true ) ) {
				event.preventDefault();
			}
		} else if (
			event.key === 'ArrowRight' &&
			start === len &&
			end === len
		) {
			if ( this.moveTab( row, col, false ) ) {
				event.preventDefault();
			}
		}
	}

	handleGridPaste( event ) {
		const el = event.target;
		if ( ! this.isGridCell( el ) ) {
			return;
		}
		const clip = event.clipboardData || window.clipboardData;
		if ( ! clip ) {
			return;
		}
		const text = clip.getData( 'text/plain' );
		// Single-value paste (no tabs/newlines) falls through to native paste.
		if (
			text === '' ||
			( text.indexOf( '\t' ) === -1 &&
				text.indexOf( '\n' ) === -1 &&
				text.indexOf( '\r' ) === -1 )
		) {
			return;
		}
		event.preventDefault();

		const grid = this.parsePasteBlock( text );
		if ( ! grid.length ) {
			return;
		}
		const startRow = el.closest( '.arge-repeater__row' );
		const startCol = this.cellColumnIndex( el );
		if ( ! startRow || startCol < 0 ) {
			return;
		}
		this.applyPaste( grid, startRow, startCol );
	}

	/**
	 * Split a spreadsheet block into a 2-D array of string cells. Mirrors the
	 * pure PHP PasteMapper (rows on CRLF/CR/LF, cells on tab, trailing blank
	 * line dropped). Column pad/truncate is handled at placement time against
	 * the live grid, so cells outside the pasted block are left untouched.
	 *
	 * @param {string} text - Raw clipboard text.
	 * @return {string[][]} Rows of cells.
	 */
	parsePasteBlock( text ) {
		const lines = text.split( /\r\n|\r|\n/ );
		while ( lines.length && lines[ lines.length - 1 ] === '' ) {
			lines.pop();
		}
		return lines.map( ( line ) => line.split( '\t' ) );
	}

	/**
	 * Write a parsed block into the grid starting at (startRow, startCol),
	 * creating rows up to Max (overflow ignored) and truncating cells past the
	 * last column.
	 *
	 * @param {string[][]}  grid     - Parsed paste block.
	 * @param {HTMLElement} startRow - Row of the focused cell.
	 * @param {number}      startCol - Column of the focused cell.
	 */
	applyPaste( grid, startRow, startCol ) {
		const colCount = this.rowFields( startRow ).length;
		const domRows = () => Array.from( this.rowsContainer.children );
		const startIdx = domRows().indexOf( startRow );
		if ( startIdx < 0 ) {
			return;
		}

		for ( let r = 0; r < grid.length; r++ ) {
			let target = domRows()[ startIdx + r ];
			if ( ! target ) {
				target = this.addRow( false ); // Append; respects Max.
				if ( ! target ) {
					break; // Hit Max — ignore remaining overflow rows.
				}
			}
			const cells = grid[ r ];
			const fields = this.rowFields( target );
			for ( let c = 0; c < cells.length; c++ ) {
				const targetCol = startCol + c;
				if ( targetCol >= colCount || targetCol >= fields.length ) {
					break; // Truncate to the grid's columns.
				}
				const input = fields[ targetCol ].querySelector(
					'input, textarea, select'
				);
				if ( ! input ) {
					continue;
				}
				input.value = cells[ c ];
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}

		this.updateIndices();
		this.updateToolbar();
		if ( this.pageSize > 0 && ! this.filterActive ) {
			this.renderPagination();
		}
	}

	// --- Admin-only visibility pagination (rows stay in the DOM and POST) ---

	setupPagination() {
		this.pager = this.root.querySelector( '.arge-repeater__pager' );
		this.currentPage = 0;
		if ( this.pager ) {
			this.pager.addEventListener( 'click', ( event ) => {
				const button = event.target.closest( 'button' );
				if ( ! button ) {
					return;
				}
				event.preventDefault();
				if ( button.classList.contains( 'arge-repeater__page-prev' ) ) {
					this.goToPage( this.currentPage - 1 );
				} else if (
					button.classList.contains( 'arge-repeater__page-next' )
				) {
					this.goToPage( this.currentPage + 1 );
				} else if ( button.dataset.page !== undefined ) {
					this.goToPage( parseInt( button.dataset.page, 10 ) );
				}
			} );
		}
		this.renderPagination();
	}

	/**
	 * @return {number} Total pages for the current row count (min 1).
	 */
	pageCount() {
		if ( this.pageSize <= 0 ) {
			return 1;
		}
		return Math.max( 1, Math.ceil( this.getRowCount() / this.pageSize ) );
	}

	/**
	 * @param {number} page - Zero-based target page (clamped to range).
	 */
	goToPage( page ) {
		const last = this.pageCount() - 1;
		this.currentPage = Math.min( Math.max( page, 0 ), last );
		this.applyPagination();
		this.renderPagination();
	}

	/**
	 * Toggle row visibility so only the current page's rows are shown. Filtered
	 * rows are left to the filter; nothing is removed from the DOM.
	 */
	applyPagination() {
		if ( this.pageSize <= 0 || this.filterActive ) {
			return;
		}
		const from = this.currentPage * this.pageSize;
		const to = from + this.pageSize;
		let visibleIndex = 0;
		Array.from( this.rowsContainer.children ).forEach( ( row ) => {
			if (
				! row.classList ||
				! row.classList.contains( 'arge-repeater__row' )
			) {
				return;
			}
			const onPage = visibleIndex >= from && visibleIndex < to;
			row.classList.toggle( 'is-paged-hidden', ! onPage );
			visibleIndex++;
		} );
	}

	/**
	 * Build the pager controls (Prev / "Page X of Y" / Next) and apply the
	 * current page. Clamps the page when the row count shrinks.
	 */
	renderPagination() {
		if ( ! this.pager ) {
			return;
		}
		if ( this.filterActive ) {
			this.pager.hidden = true;
			return;
		}

		const pages = this.pageCount();
		if ( this.currentPage > pages - 1 ) {
			this.currentPage = pages - 1;
		}

		this.pager.hidden = pages <= 1;
		this.applyPagination();

		if ( pages <= 1 ) {
			this.pager.replaceChildren();
			return;
		}

		const strings =
			( window.argeRepeaterAdmin && window.argeRepeaterAdmin.strings ) ||
			{};
		const prevLabel = strings.prevPage || 'Previous';
		const nextLabel = strings.nextPage || 'Next';
		const pageWord = strings.page || 'Page';
		const ofWord = strings.of || 'of';

		this.pager.replaceChildren();

		const prev = document.createElement( 'button' );
		prev.type = 'button';
		prev.className = 'button arge-repeater__page-prev';
		prev.textContent = prevLabel;
		prev.disabled = this.currentPage <= 0;

		const status = document.createElement( 'span' );
		status.className = 'arge-repeater__page-status';
		status.setAttribute( 'aria-live', 'polite' );
		status.textContent = `${ pageWord } ${
			this.currentPage + 1
		} ${ ofWord } ${ pages }`;

		const next = document.createElement( 'button' );
		next.type = 'button';
		next.className = 'button arge-repeater__page-next';
		next.textContent = nextLabel;
		next.disabled = this.currentPage >= pages - 1;

		this.pager.appendChild( prev );
		this.pager.appendChild( status );
		this.pager.appendChild( next );
	}
}

function initRepeaters() {
	document.querySelectorAll( '.arge-repeater' ).forEach( ( repeater ) => {
		new RepeaterController( repeater );
	} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initRepeaters );
} else {
	initRepeaters();
}
