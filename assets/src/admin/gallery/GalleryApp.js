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
		this.inputName = root.dataset.input;

		this.bindEvents();
		this.updateToolbar();
	}

	bindEvents() {
		this.root.querySelector('.arge-gallery__add').addEventListener('click', () => {
			this.openMediaFrame();
		});

		this.root.querySelector('.arge-gallery__clear').addEventListener('click', () => {
			this.setIds([]);
		});

		this.preview.addEventListener('click', (event) => {
			const removeButton = event.target.closest('.arge-gallery__remove');
			if (!removeButton) {
				return;
			}
			const item = removeButton.closest('.arge-gallery__item');
			if (item) {
				this.removeId(parseInt(item.dataset.id, 10));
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
			this.updateInput();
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
		const remaining = this.max > 0 ? this.max - this.getIds().length : 0;

		const frame = wp.media({
			title: window.argeGalleryAdmin.strings.addImages,
			button: { text: window.argeGalleryAdmin.strings.select },
			multiple: true,
			library: { type: 'image' },
		});

		frame.on('select', () => {
			const selection = frame.state().get('selection').toJSON();
			const currentIds = this.getIds();
			const combined = [...currentIds];

			selection.forEach((attachment) => {
				if (this.max > 0 && combined.length >= this.max) {
					return;
				}
				combined.push(attachment.id);
			});

			this.setIds(combined, selection);
		});

		frame.open();
	}

	getIds() {
		const value = this.input.value.trim();
		if (!value) {
			return [];
		}
		return value.split(',').map((id) => parseInt(id, 10)).filter(Boolean);
	}

	setIds(ids, attachments = []) {
		this.input.value = ids.join(',');
		this.renderPreview(ids, attachments);
		this.updateToolbar();
	}

	removeId(id) {
		const ids = this.getIds().filter((existing) => existing !== id);
		this.setIds(ids);
	}

	updateInput() {
		const ids = Array.from(this.preview.querySelectorAll('.arge-gallery__item')).map(
			(item) => parseInt(item.dataset.id, 10)
		);
		this.input.value = ids.join(',');
	}

	renderPreview(ids, attachments = []) {
		this.preview.innerHTML = '';
		ids.forEach((id) => {
			const attachment = attachments.find((a) => a.id === id);
			const thumbnail = attachment?.sizes?.thumbnail?.url || '';

			const item = document.createElement('div');
			item.className = 'arge-gallery__item';
			item.dataset.id = id;
			item.setAttribute('role', 'listitem');
			item.setAttribute('draggable', 'true');

			const img = document.createElement('img');
			img.className = 'arge-gallery__thumb';
			img.src = thumbnail;
			img.alt = '';

			const remove = document.createElement('button');
			remove.type = 'button';
			remove.className = 'arge-gallery__remove';
			remove.setAttribute('aria-label', window.argeGalleryAdmin.strings.removeImage);
			remove.innerHTML = '&times;';

			item.appendChild(img);
			item.appendChild(remove);
			this.preview.appendChild(item);
		});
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
