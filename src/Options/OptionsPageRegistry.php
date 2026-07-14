<?php

declare( strict_types = 1 );

namespace ARGE\Options;

/**
 * Registry of options pages (Slice D1).
 *
 * Pure: argument normalization, slug sanitization, parent/sub-page resolution
 * and storage of the registered pages. Zero WordPress calls — unit-testable in
 * isolation. The WordPress glue (admin menu, form render, save) lives in
 * ARGE\Options\OptionsPage, which reads this registry.
 *
 * Pages are registered in code (a theme's functions.php calls
 * `arge_add_options_page()`), never persisted to the database, so nothing here
 * writes an option row. See decisions/0012.
 */
final class OptionsPageRegistry {

	/** Default capability, matching acf_add_options_page()'s default. */
	public const DEFAULT_CAPABILITY = 'edit_posts';

	/** Dashicon used when the caller supplies no icon. */
	public const DEFAULT_ICON = 'dashicons-admin-generic';

	/** Slug used when the caller supplies neither a slug nor a page title. */
	public const DEFAULT_SLUG = 'arge-options';

	private static ?OptionsPageRegistry $instance = null;

	/**
	 * Registered pages, keyed by menu slug, in registration order.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $pages = [];

	public static function instance(): OptionsPageRegistry {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Drop every registered page. Test seam only — nothing in the plugin's
	 * runtime path unregisters a page.
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->pages = [];
	}

	/**
	 * Register an options page.
	 *
	 * A sub-page with no explicit `parent_slug` inherits the first registered
	 * top-level options page. If none exists yet, it stays top-level rather than
	 * being attached to a guessed parent (a wrong parent would hide the page).
	 *
	 * Re-registering the same slug overwrites the previous definition (last call
	 * wins) instead of silently creating a duplicate menu entry.
	 *
	 * @param array<string, mixed> $args    Page args (see normalize()).
	 * @param bool                 $sub     True when called from arge_add_options_sub_page().
	 * @return array<string, mixed> The normalized page.
	 */
	public function add( array $args, bool $sub = false ): array {
		$default_parent = $sub ? $this->firstTopLevelSlug() : '';
		$page           = self::normalize( $args, $default_parent );

		$this->pages[ $page['menu_slug'] ] = $page;

		return $page;
	}

	/**
	 * @param string $slug Menu slug.
	 * @return array<string, mixed>|null
	 */
	public function get( string $slug ): ?array {
		return $this->pages[ $slug ] ?? null;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		return $this->pages;
	}

	/**
	 * Pages with no parent — rendered with add_menu_page().
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function topLevel(): array {
		return array_filter(
			$this->pages,
			static fn ( array $page ): bool => '' === $page['parent_slug']
		);
	}

	/**
	 * Pages whose parent is $parent_slug, in registration order.
	 *
	 * @param string $parent_slug Parent menu slug.
	 * @return array<string, array<string, mixed>>
	 */
	public function children( string $parent_slug ): array {
		return array_filter(
			$this->pages,
			static fn ( array $page ): bool => $parent_slug === $page['parent_slug']
		);
	}

	/**
	 * Menu slug of the first registered top-level page, or '' when there is none.
	 *
	 * @return string
	 */
	public function firstTopLevelSlug(): string {
		foreach ( $this->pages as $slug => $page ) {
			if ( '' === $page['parent_slug'] ) {
				return (string) $slug;
			}
		}

		return '';
	}

	/**
	 * Normalize + default the public args, mirroring acf_add_options_page().
	 *
	 * Keys: page_title, menu_title, menu_slug, capability, position, icon_url,
	 * parent_slug, redirect.
	 *
	 * @param array<string, mixed> $args           Raw args.
	 * @param string               $default_parent Parent to inherit when none is given.
	 * @return array<string, mixed>
	 */
	public static function normalize( array $args, string $default_parent = '' ): array {
		$page_title = isset( $args['page_title'] ) ? trim( (string) $args['page_title'] ) : '';
		$menu_title = isset( $args['menu_title'] ) && '' !== trim( (string) $args['menu_title'] )
			? trim( (string) $args['menu_title'] )
			: $page_title;

		$menu_slug = self::sanitizeSlug( isset( $args['menu_slug'] ) ? (string) $args['menu_slug'] : '' );
		if ( '' === $menu_slug ) {
			$from_title = self::sanitizeSlug( $page_title );
			$menu_slug  = '' === $from_title
				? self::DEFAULT_SLUG
				: self::DEFAULT_SLUG . '-' . $from_title;
		}

		$capability = isset( $args['capability'] ) && '' !== trim( (string) $args['capability'] )
			? trim( (string) $args['capability'] )
			: self::DEFAULT_CAPABILITY;

		$icon_url = isset( $args['icon_url'] ) && '' !== trim( (string) $args['icon_url'] )
			? trim( (string) $args['icon_url'] )
			: self::DEFAULT_ICON;

		$parent_slug = self::sanitizeParentSlug(
			isset( $args['parent_slug'] ) ? (string) $args['parent_slug'] : ''
		);
		if ( '' === $parent_slug ) {
			$parent_slug = self::sanitizeParentSlug( $default_parent );
		}

		// A page cannot be its own parent — that would recurse in the menu.
		if ( $parent_slug === $menu_slug ) {
			$parent_slug = '';
		}

		return [
			'page_title'  => $page_title,
			'menu_title'  => $menu_title,
			'menu_slug'   => $menu_slug,
			'capability'  => $capability,
			'position'    => isset( $args['position'] ) && is_numeric( $args['position'] )
				? (int) $args['position']
				: null,
			'icon_url'    => $icon_url,
			'parent_slug' => $parent_slug,
			'redirect'    => ! isset( $args['redirect'] ) || (bool) $args['redirect'],
		];
	}

	/**
	 * Sanitize a menu slug: lowercase, spaces/underscores to hyphens, everything
	 * outside [a-z0-9_-] dropped, hyphens collapsed and trimmed.
	 *
	 * Deliberately not sanitize_key()/sanitize_title() — this class must stay
	 * WordPress-free — but it produces the same shape for realistic input.
	 *
	 * @param string $slug Raw slug or title.
	 * @return string
	 */
	public static function sanitizeSlug( string $slug ): string {
		$slug = strtolower( trim( $slug ) );
		$slug = (string) preg_replace( '/[\s_]+/', '-', $slug );
		$slug = (string) preg_replace( '/[^a-z0-9\-]/', '', $slug );
		$slug = (string) preg_replace( '/-+/', '-', $slug );

		return trim( $slug, '-' );
	}

	/**
	 * Sanitize a parent slug.
	 *
	 * A parent may be one of OUR slugs *or* a core admin file such as
	 * `options-general.php` or `edit.php?post_type=page`, so `.`, `?` and `=`
	 * survive here where sanitizeSlug() would strip them.
	 *
	 * @param string $slug Raw parent slug.
	 * @return string
	 */
	public static function sanitizeParentSlug( string $slug ): string {
		$slug = trim( $slug );

		return (string) preg_replace( '/[^A-Za-z0-9_\-.?=]/', '', $slug );
	}
}
