<?php

declare( strict_types = 1 );

namespace ARGE\Gallery;

/**
 * Renders a gallery of attachment IDs to escaped, responsive HTML.
 *
 * Single source of truth shared by the template function, shortcode, and
 * (future) Gutenberg block so all frontends emit identical markup.
 */
final class GalleryRenderer {

	/**
	 * @param array<int, int|string> $ids  Ordered attachment IDs.
	 * @param array<string, mixed>   $args columns (int), lightbox (bool), size (string), link_size (string).
	 * @return string Escaped HTML, or '' when nothing to render.
	 */
	public static function render( array $ids, array $args = [] ): string {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( empty( $ids ) ) {
			return '';
		}

		$columns   = max( 1, (int) ( $args['columns'] ?? 3 ) );
		$lightbox  = ! empty( $args['lightbox'] );
		$size      = is_string( $args['size'] ?? null ) ? $args['size'] : 'large';
		$link_size = is_string( $args['link_size'] ?? null ) ? $args['link_size'] : 'full';

		$classes = 'arge-gallery-fe';
		if ( $lightbox ) {
			$classes .= ' arge-gallery-fe--lightbox';
		}

		$html  = sprintf(
			'<div class="%s" style="--arge-gallery-columns:%d">',
			esc_attr( $classes ),
			$columns
		);

		foreach ( $ids as $id ) {
			$image = wp_get_attachment_image(
				$id,
				$size,
				false,
				[
					'class'   => 'arge-gallery-fe__image',
					'loading' => 'lazy',
				]
			);

			if ( '' === $image ) {
				continue;
			}

			$full    = wp_get_attachment_image_url( $id, $link_size );
			$caption = wp_get_attachment_caption( $id );

			$html .= '<figure class="arge-gallery-fe__item">';

			if ( $full ) {
				$html .= sprintf(
					'<a class="arge-gallery-fe__link" href="%s"%s>%s</a>',
					esc_url( $full ),
					$lightbox ? ' data-arge-lightbox' : '',
					$image // Safe: built by wp_get_attachment_image.
				);
			} else {
				$html .= $image;
			}

			if ( '' !== (string) $caption ) {
				$html .= '<figcaption class="arge-gallery-fe__caption">' . esc_html( $caption ) . '</figcaption>';
			}

			$html .= '</figure>';
		}

		$html .= '</div>';

		return self::assets( $lightbox ) . $html;
	}

	/**
	 * Grid CSS once + dependency-free lightbox CSS/JS once when enabled.
	 *
	 * @param bool $lightbox Whether lightbox assets are needed.
	 * @return string
	 */
	private static function assets( bool $lightbox ): string {
		static $grid_done     = false;
		static $lightbox_done = false;

		$out = '';

		if ( ! $grid_done ) {
			$grid_done = true;
			$out      .= '<style>.arge-gallery-fe{display:grid;grid-template-columns:repeat(var(--arge-gallery-columns,3),1fr);gap:12px}.arge-gallery-fe__item{margin:0}.arge-gallery-fe__image{width:100%;height:auto;display:block}.arge-gallery-fe__caption{font-size:.85em;opacity:.8;margin-top:4px}</style>';
		}

		if ( $lightbox && ! $lightbox_done ) {
			$lightbox_done = true;
			$out          .= '<style>.arge-lb{position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;background:rgba(0,0,0,.9)}.arge-lb.is-open{display:flex}.arge-lb img{max-width:92vw;max-height:92vh}.arge-lb__btn{position:absolute;top:0;color:#fff;background:none;border:0;font-size:40px;cursor:pointer;padding:16px}.arge-lb__close{right:8px}.arge-lb__prev{left:8px;top:50%;transform:translateY(-50%)}.arge-lb__next{right:8px;top:50%;transform:translateY(-50%)}</style>';
			$out          .= self::lightbox_script();
		}

		return $out;
	}

	/**
	 * Dependency-free, keyboard-navigable lightbox (Esc / arrows).
	 *
	 * @return string
	 */
	private static function lightbox_script(): string {
		$js = <<<'JS'
(function(){
var links=[],i=0,box,img;
function build(){
box=document.createElement('div');box.className='arge-lb';
box.innerHTML='<button class="arge-lb__btn arge-lb__close" aria-label="Close">×</button><button class="arge-lb__btn arge-lb__prev" aria-label="Previous">‹</button><button class="arge-lb__btn arge-lb__next" aria-label="Next">›</button><img alt="">';
img=box.querySelector('img');
box.querySelector('.arge-lb__close').addEventListener('click',close);
box.querySelector('.arge-lb__prev').addEventListener('click',function(e){e.stopPropagation();step(-1);});
box.querySelector('.arge-lb__next').addEventListener('click',function(e){e.stopPropagation();step(1);});
box.addEventListener('click',function(e){if(e.target===box)close();});
document.body.appendChild(box);
}
function open(n){if(!box)build();i=n;img.src=links[i].href;box.classList.add('is-open');}
function close(){box.classList.remove('is-open');}
function step(d){i=(i+d+links.length)%links.length;img.src=links[i].href;}
document.addEventListener('keydown',function(e){
if(!box||!box.classList.contains('is-open'))return;
if(e.key==='Escape')close();else if(e.key==='ArrowLeft')step(-1);else if(e.key==='ArrowRight')step(1);
});
function init(){
links=[].slice.call(document.querySelectorAll('a[data-arge-lightbox]'));
links.forEach(function(a,n){a.addEventListener('click',function(e){e.preventDefault();open(n);});});
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
JS;
		return '<script>' . $js . '</script>';
	}
}
