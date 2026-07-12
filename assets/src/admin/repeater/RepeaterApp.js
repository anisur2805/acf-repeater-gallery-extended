/**
 * Repeater admin UI controller.
 */
import './RepeaterField.scss';

class RepeaterController {
	/**
	 * @param {HTMLElement} root - The repeater container.
	 */
	constructor(root) {
		this.root = root;
		this.rowsContainer = root.querySelector('.arge-repeater__rows');
		this.template = root.querySelector(
			`#arge-repeater-row-template-${root.dataset.key}`
		);
		this.min = parseInt(root.dataset.min, 10) || 0;
		this.max = parseInt(root.dataset.max, 10) || 0;

		this.bindEvents();
		this.updateIndices();
		this.updateToolbar();
	}

	bindEvents() {
		this.root.addEventListener('click', (event) => {
			const button = event.target.closest('button');
			if (!button) {
				return;
			}

			if (button.classList.contains('arge-repeater__add-row')) {
				event.preventDefault();
				this.addRow();
			} else if (button.classList.contains('arge-repeater__remove-row')) {
				event.preventDefault();
				const row = button.closest('.arge-repeater__row');
				if (row) {
					this.removeRow(row);
				}
			} else if (button.classList.contains('arge-repeater__move-up')) {
				event.preventDefault();
				const row = button.closest('.arge-repeater__row');
				if (row) {
					this.moveRow(row, -1);
				}
			} else if (button.classList.contains('arge-repeater__move-down')) {
				event.preventDefault();
				const row = button.closest('.arge-repeater__row');
				if (row) {
					this.moveRow(row, 1);
				}
			}
		});

		this.bindDragEvents();
	}

	bindDragEvents() {
		let draggedRow = null;

		this.rowsContainer.addEventListener('dragstart', (event) => {
			const row = event.target.closest('.arge-repeater__row');
			if (!row) {
				return;
			}
			draggedRow = row;
			row.classList.add('arge-repeater__row--dragging');
			event.dataTransfer.effectAllowed = 'move';
		});

		this.rowsContainer.addEventListener('dragend', (event) => {
			const row = event.target.closest('.arge-repeater__row');
			if (!row) {
				return;
			}
			row.classList.remove('arge-repeater__row--dragging');
			draggedRow = null;
			this.updateIndices();
		});

		this.rowsContainer.addEventListener('dragover', (event) => {
			event.preventDefault();
			const targetRow = event.target.closest('.arge-repeater__row');
			if (!targetRow || targetRow === draggedRow) {
				return;
			}

			const rows = Array.from(this.rowsContainer.children);
			const draggedIndex = rows.indexOf(draggedRow);
			const targetIndex = rows.indexOf(targetRow);

			if (draggedIndex < targetIndex) {
				this.rowsContainer.insertBefore(draggedRow, targetRow.nextSibling);
			} else {
				this.rowsContainer.insertBefore(draggedRow, targetRow);
			}
		});

		this.rowsContainer.addEventListener('dragenter', (event) => {
			event.preventDefault();
		});
	}

	addRow() {
		if (this.max > 0 && this.getRowCount() >= this.max) {
			return;
		}

		const html = this.template.innerHTML.replace(
			/__INDEX__/g,
			this.getRowCount()
		);
		const wrapper = document.createElement('div');
		wrapper.innerHTML = html.trim();
		const newRow = wrapper.firstChild;

		this.rowsContainer.appendChild(newRow);
		this.updateIndices();
		this.updateToolbar();

		const firstInput = newRow.querySelector('input, textarea, select');
		if (firstInput) {
			firstInput.focus();
		}
	}

	removeRow(row) {
		if (this.getRowCount() <= this.min) {
			return;
		}

		row.remove();
		this.updateIndices();
		this.updateToolbar();
	}

	moveRow(row, direction) {
		if (direction === -1 && row.previousElementSibling) {
			this.rowsContainer.insertBefore(row, row.previousElementSibling);
		} else if (direction === 1 && row.nextElementSibling) {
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
		const addButton = this.root.querySelector('.arge-repeater__add-row');
		if (addButton) {
			addButton.disabled = this.max > 0 && this.getRowCount() >= this.max;
		}

		this.rowsContainer.querySelectorAll('.arge-repeater__row').forEach((row) => {
			const removeButton = row.querySelector('.arge-repeater__remove-row');
			if (removeButton) {
				removeButton.disabled = this.getRowCount() <= this.min;
			}
		});
	}

	updateIndices() {
		const key = this.root.dataset.key;
		this.rowsContainer.querySelectorAll('.arge-repeater__row').forEach((row, index) => {
			row.dataset.index = index;
			row.setAttribute('aria-label', `${window.argeRepeaterAdmin.strings.row || 'Row'} ${index + 1}`);

			// Rewrite the row-index segment in all name/id/for attributes.
			// Server-rendered rows use numeric indices ([0], [1], ...);
			// template rows use __INDEX__. Both must be rewritten to the
			// correct sequential index on every reorder/add/remove.
			row.querySelectorAll('[name], [id], [for]').forEach((el) => {
				['name', 'id', 'for'].forEach((attr) => {
					const val = el.getAttribute(attr);
					if (!val) {
						return;
					}
					el.setAttribute(
						attr,
						val.replace(
							new RegExp(`(\\[${key}\\]\\[)(?:\\d+|__INDEX__)(\\])`, 'g'),
							`$1${index}$2`
						)
					);
				});
			});
		});
	}
}

function initRepeaters() {
	document.querySelectorAll('.arge-repeater').forEach((repeater) => {
		new RepeaterController(repeater);
	});
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', initRepeaters);
} else {
	initRepeaters();
}
