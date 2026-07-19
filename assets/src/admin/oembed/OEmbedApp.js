/**
 * oEmbed (Extended) admin UI controller.
 *
 * The server render (OEmbedField::render_field → wp_oembed_get) is the source
 * of truth on load. On blur/change of the URL input this refreshes the preview
 * through the nonce + capability guarded `arge_oembed_preview` endpoint. The
 * returned markup is WordPress's own trusted oEmbed provider HTML.
 */
import './OEmbedField.scss';

class OEmbedController {
	constructor( root ) {
		this.root = root;
		this.input = root.querySelector( '.arge-oembed__url' );
		this.preview = root.querySelector( '.arge-oembed__preview' );
		this.postId = parseInt( root.dataset.postId, 10 ) || 0;
		this.width = parseInt( root.dataset.width, 10 ) || 0;
		this.height = parseInt( root.dataset.height, 10 ) || 0;
		this.lastRequested = this.input ? this.input.value.trim() : '';

		this.bindEvents();
	}

	get config() {
		return window.argeOembedAdmin || {};
	}

	get strings() {
		return this.config.strings || {};
	}

	bindEvents() {
		if ( ! this.input ) {
			return;
		}
		this.input.addEventListener( 'change', () => this.refresh() );
		this.input.addEventListener( 'blur', () => this.refresh() );
	}

	async refresh() {
		const url = this.input.value.trim();
		if ( url === this.lastRequested ) {
			return;
		}
		this.lastRequested = url;

		if ( url === '' ) {
			this.setPreview(
				`<p class="arge-oembed__empty">${ this.escape(
					this.strings.empty || ''
				) }</p>`
			);
			return;
		}

		const config = this.config;
		if ( ! config.ajaxUrl || ! config.nonce ) {
			return;
		}

		this.setPreview(
			`<p class="arge-oembed__empty">${ this.escape(
				this.strings.loading || 'Loading…'
			) }</p>`
		);

		const body = new FormData();
		body.append( 'action', 'arge_oembed_preview' );
		body.append( 'nonce', config.nonce );
		body.append( 'post_id', this.postId );
		body.append( 'url', url );
		body.append( 'width', this.width );
		body.append( 'height', this.height );

		try {
			const response = await window.fetch( config.ajaxUrl, {
				method: 'POST',
				body,
				credentials: 'same-origin',
			} );
			const json = await response.json();
			// A newer edit superseded this request; ignore the stale response.
			if ( url !== this.lastRequested ) {
				return;
			}
			const html =
				json && json.success && json.data ? json.data.html : '';
			if ( html ) {
				this.setPreview( html );
			} else {
				this.setPreview(
					`<p class="arge-oembed__empty">${ this.escape(
						this.strings.notEmbeddable || ''
					) }</p>`
				);
			}
		} catch ( e ) {
			if ( url === this.lastRequested ) {
				this.setPreview(
					`<p class="arge-oembed__empty">${ this.escape(
						this.strings.notEmbeddable || ''
					) }</p>`
				);
			}
		}
	}

	setPreview( html ) {
		if ( this.preview ) {
			this.preview.innerHTML = html;
		}
	}

	escape( text ) {
		const div = document.createElement( 'div' );
		div.textContent = String( text );
		return div.innerHTML;
	}
}

function initOEmbeds() {
	document.querySelectorAll( '.arge-oembed' ).forEach( ( root ) => {
		if ( ! root.dataset.argeInit ) {
			root.dataset.argeInit = '1';
			new OEmbedController( root );
		}
	} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initOEmbeds );
} else {
	initOEmbeds();
}
