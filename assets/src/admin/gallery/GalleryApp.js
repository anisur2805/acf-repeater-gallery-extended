/**
 * Gallery admin UI controller.
 */
import './GalleryField.scss';

class GalleryController {
	constructor(root) {
		this.root = root;
		this.input = root.querySelector('.arge-gallery__ids');
		this.preview = root.querySelector('.arge-gallery__preview');
		this.min = parseInt(root.dataset.min, 10) || 0;
		this.max = parseInt(root.dataset.max, 10) || 0;

		this.bindEvents();
		// The server-rendered preview items are the source of truth on load.
		this.syncInput();
		this.updateToolbar();
	}

	bindEvents() {
		this.root.querySelector('.arge-gallery__add').addEventListener('click', () => {
			this.openMediaFrame();
		});

		this.root.querySelector('.arge-gallery__clear').addEventListener('click', () => {
			this.preview.replaceChildren();
			this.syncInput();
			this.updateToolbar();
		});

		this.preview.addEventListener('click', (event) => {
			const removeButton = event.target.closest('.arge-gallery__remove');
			if (!removeButton) {
				return;
			}
			const item = removeButton.closest('.arge-gallery__item');
			if (item) {
				item.remove();
				this.syncInput();
				this.updateToolbar();
			}
		});

		this.bindDragEvents();
	}

	bindDragEvents() {
		let draggedItem = null;

		this.preview.addEventListener('dragstart', (event) => {
			const item = event.target.closest('.arge-gallery__item');
			if (!item) {
				return;
			}
			draggedItem = item;
			item.classList.add('arge-gallery__item--dragging');
			event.dataTransfer.effectAllowed = 'move';
		});

		this.preview.addEventListener('dragend', (event) => {
			const item = event.target.closest('.arge-gallery__item');
			if (!item) {
				return;
			}
			item.classList.remove('arge-gallery__item--dragging');
			draggedItem = null;
			this.syncInput();
		});

		this.preview.addEventListener('dragover', (event) => {
			event.preventDefault();
			const targetItem = event.target.closest('.arge-gallery__item');
			if (!targetItem || targetItem === draggedItem) {
				return;
			}

			const items = Array.from(this.preview.children);
			const draggedIndex = items.indexOf(draggedItem);
			const targetIndex = items.indexOf(targetItem);

			if (draggedIndex < targetIndex) {
				this.preview.insertBefore(draggedItem, targetItem.nextSibling);
			} else {
				this.preview.insertBefore(draggedItem, targetItem);
			}
		});
	}

	openMediaFrame() {
		const frame = wp.media({
			title: window.argeGalleryAdmin.strings.addImages,
			button: { text: window.argeGalleryAdmin.strings.select },
			multiple: true,
			library: { type: 'image' },
		});

		frame.on('select', () => {
			const selection = frame.state().get('selection').toJSON();

			// Append only new selections; existing items keep their own
			// thumbnails so previously-added images never blank out.
			selection.forEach((attachment) => {
				if (this.max > 0 && this.getIds().length >= this.max) {
					return;
				}
				if (this.hasItem(attachment.id)) {
					return;
				}
				this.appendItem(attachment.id, this.thumbUrl(attachment));
			});

			this.syncInput();
			this.updateToolbar();
		});

		frame.open();
	}

	thumbUrl(attachment) {
		return (
			attachment?.sizes?.thumbnail?.url ||
			attachment?.sizes?.medium?.url ||
			attachment?.url ||
			attachment?.icon ||
			''
		);
	}

	hasItem(id) {
		return !!this.preview.querySelector(`.arge-gallery__item[data-id="${id}"]`);
	}

	appendItem(id, url) {
		const item = document.createElement('div');
		item.className = 'arge-gallery__item';
		item.dataset.id = id;
		item.setAttribute('role', 'listitem');
		item.setAttribute('draggable', 'true');

		const img = document.createElement('img');
		img.className = 'arge-gallery__thumb';
		img.src = url;
		img.alt = '';

		const remove = document.createElement('button');
		remove.type = 'button';
		remove.className = 'arge-gallery__remove';
		remove.setAttribute('aria-label', window.argeGalleryAdmin.strings.removeImage);
		remove.textContent = '×';

		item.appendChild(img);
		item.appendChild(remove);
		this.preview.appendChild(item);
	}

	getIds() {
		return Array.from(this.preview.querySelectorAll('.arge-gallery__item')).map((item) =>
			parseInt(item.dataset.id, 10)
		);
	}

	syncInput() {
		this.input.value = this.getIds().join(',');
	}

	updateToolbar() {
		const count = this.getIds().length;
		const addButton = this.root.querySelector('.arge-gallery__add');
		if (addButton) {
			addButton.disabled = this.max > 0 && count >= this.max;
		}
	}
}

function initGalleries() {
	document.querySelectorAll('.arge-gallery').forEach((gallery) => {
		new GalleryController(gallery);
	});
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', initGalleries);
} else {
	initGalleries();
}
