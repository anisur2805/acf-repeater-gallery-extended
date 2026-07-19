/**
 * Clone (Extended) admin UI controller.
 *
 * The field is entirely server-rendered — the cloned subfields are real ACF
 * fields rendered through acf_render_field_wrap(), so they bring their own
 * behaviour. The only client-side behaviour this field needs is collapsing the
 * labelled group in `group` display mode; `seamless` mode renders inline and has
 * no header, so there is nothing to toggle.
 */
import './CloneField.scss';

function bindGroupToggle( root ) {
	const toggle = root.querySelector( '.arge-clone__toggle' );
	const fields = root.querySelector( '.arge-clone__fields' );

	if ( ! toggle || ! fields ) {
		return;
	}

	toggle.addEventListener( 'click', () => {
		const collapsed = root.classList.toggle( 'is-collapsed' );
		toggle.setAttribute( 'aria-expanded', collapsed ? 'false' : 'true' );
	} );
}

function initClones() {
	document.querySelectorAll( '.arge-clone' ).forEach( ( root ) => {
		if ( root.dataset.argeInit ) {
			return;
		}
		root.dataset.argeInit = '1';

		if ( root.dataset.display === 'group' ) {
			bindGroupToggle( root );
		}
	} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initClones );
} else {
	initClones();
}
