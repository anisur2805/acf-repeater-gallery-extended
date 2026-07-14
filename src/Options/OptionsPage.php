<?php

declare( strict_types = 1 );

namespace ARGE\Options;

/**
 * Options Pages (Slice D1) — the WordPress glue around OptionsPageRegistry.
 *
 * Registers the ACF "Options Page" location type, adds an admin menu entry for
 * every page a theme registered with `arge_add_options_page()`, renders the
 * field groups located to that page, and saves the posted values through ACF's
 * own API with the post_id `options`.
 *
 * Storage (decisions/0012): saving routes through `acf_save_post( 'options' )`,
 * which calls `acf_update_value( …, 'options', $field )` per field. ACF stores
 * those in `wp_options` as `options_{field_name}` (value) + `_options_{field_name}`
 * (field-key reference), so `get_field( 'x', 'option' )` and
 * `the_field( 'x', 'option' )` read them back with no extra code — ACF's
 * `acf_get_valid_post_id()` already normalizes `option` to `options`. No option
 * row is ever written by hand.
 *
 * Security (FR-SEC-2 / FR-ADMIN-3): the declared capability gates the menu entry
 * (WordPress), the page render, and the save; the save additionally verifies a
 * per-page nonce before any value is touched.
 */
final class OptionsPage {

	/** Nonce action prefix; the page's menu slug is appended. */
	public const NONCE_ACTION_PREFIX = 'arge_save_options_';

	/** Nonce input name. */
	public const NONCE_NAME = 'arge_options_nonce';

	/** Query arg set after a successful save (post/redirect/get). */
	public const SAVED_ARG = 'arge-options-saved';

	/** ACF post_id every options page saves to and reads from. */
	public const POST_ID = 'options';

	/**
	 * Validation errors from the current request's save attempt, if any.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $errors = [];

	/**
	 * Wire the hooks. Called from ARGE\Plugin::init().
	 *
	 * @return void
	 */
	public function register(): void {
		// acf/init guarantees ACF_Location exists before the subclass autoloads.
		add_action( 'acf/init', [ $this, 'register_location_type' ] );

		if ( is_admin() ) {
			// Late, so a theme's functions.php has already registered its pages.
			add_action( 'admin_menu', [ $this, 'add_menu_pages' ], 99 );
		}
	}

	/**
	 * Register the "Options Page" ACF location type.
	 *
	 * Skipped when a location type named `options_page` already exists (ACF Pro
	 * ships one) — registering a duplicate name triggers _doing_it_wrong().
	 *
	 * @return void
	 */
	public function register_location_type(): void {
		if ( ! function_exists( 'acf_register_location_type' ) || ! class_exists( 'ACF_Location' ) ) {
			return;
		}

		if ( function_exists( 'acf_get_location_type' ) && null !== acf_get_location_type( OptionsPageLocation::NAME ) ) {
			return;
		}

		acf_register_location_type( OptionsPageLocation::class );
	}

	/**
	 * Add an admin menu entry per registered page, gated by its capability.
	 *
	 * @return void
	 */
	public function add_menu_pages(): void {
		foreach ( OptionsPageRegistry::instance()->all() as $page ) {
			$hook = '' === $page['parent_slug']
				? add_menu_page(
					$page['page_title'],
					$page['menu_title'],
					$page['capability'],
					$page['menu_slug'],
					[ $this, 'render' ],
					$page['icon_url'],
					$page['position']
				)
				: add_submenu_page(
					$page['parent_slug'],
					$page['page_title'],
					$page['menu_title'],
					$page['capability'],
					$page['menu_slug'],
					[ $this, 'render' ],
					$page['position']
				);

			if ( is_string( $hook ) && '' !== $hook ) {
				add_action( 'load-' . $hook, [ $this, 'handle_load' ] );
			}
		}
	}

	/**
	 * Fires on `load-{$hook}` for one of our pages: capability gate, parent →
	 * first-child redirect, ACF asset enqueue, and the POST save.
	 *
	 * @return void
	 */
	public function handle_load(): void {
		$page = $this->current_page();
		if ( null === $page ) {
			return;
		}

		if ( ! current_user_can( (string) $page['capability'] ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to access this page.', 'acf-repeater-gallery-extended' ),
				403
			);
		}

		if ( $this->maybe_redirect_to_child( $page ) ) {
			return;
		}

		// Loads ACF's input JS/CSS (and fires acf/input/admin_enqueue_scripts, so
		// this plugin's own field assets come along) — same call ACF's user and
		// front-end forms make from their load hooks.
		if ( function_exists( 'acf_enqueue_scripts' ) ) {
			acf_enqueue_scripts( [ 'uploader' => true ] );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			: 'GET';

		if ( 'POST' === $method ) {
			$this->save( $page );
		}
	}

	/**
	 * Verify, validate and save the posted values through ACF.
	 *
	 * @param array<string, mixed> $page The normalized page.
	 * @return void
	 */
	private function save( array $page ): void {
		// Dies on a missing/expired/forged nonce before anything is written.
		check_admin_referer( self::NONCE_ACTION_PREFIX . $page['menu_slug'], self::NONCE_NAME );

		// Capability re-checked after the nonce: a valid nonce is not authority.
		if ( ! current_user_can( (string) $page['capability'] ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to save this page.', 'acf-repeater-gallery-extended' ),
				403
			);
		}

		// ACF's own validation (required fields, per-field-type rules). On failure
		// nothing is saved and the errors are rendered as a notice.
		if ( ! acf_validate_save_post() ) {
			$errors       = acf_get_validation_errors();
			$this->errors = is_array( $errors ) ? $errors : [];
			return;
		}

		// Routes every value through acf_update_value() with post_id 'options',
		// which is what makes get_field( 'x', 'option' ) work.
		acf_save_post( self::POST_ID );

		$url = menu_page_url( (string) $page['menu_slug'], false );
		if ( is_string( $url ) && '' !== $url ) {
			wp_safe_redirect( add_query_arg( self::SAVED_ARG, '1', $url ) );
			exit;
		}
	}

	/**
	 * Render the page: heading, notices, and one postbox per field group located
	 * to this page.
	 *
	 * @return void
	 */
	public function render(): void {
		$page = $this->current_page();

		if ( null === $page || ! current_user_can( (string) $page['capability'] ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to access this page.', 'acf-repeater-gallery-extended' ),
				403
			);
		}

		$slug         = (string) $page['menu_slug'];
		$field_groups = acf_get_field_groups( [ OptionsPageLocation::NAME => $slug ] );

		echo '<div class="wrap arge-options-page">';
		printf( '<h1>%s</h1>', esc_html( (string) $page['page_title'] ) );

		$this->render_notices();

		if ( empty( $field_groups ) ) {
			printf(
				'<div class="notice notice-info"><p>%s</p></div></div>',
				esc_html__( 'No field groups are assigned to this options page yet. Edit a field group and set its location rule to "Options Page".', 'acf-repeater-gallery-extended' )
			);
			return;
		}

		printf(
			'<form method="post" id="post" class="arge-options-form" action="%s">',
			esc_url( (string) menu_page_url( $slug, false ) )
		);

		// ACF's own hidden inputs (screen/post_id/nonce) — enables ACF's
		// client-side validation and tells its JS which post_id it is editing.
		acf_form_data(
			[
				'screen'     => self::POST_ID,
				'post_id'    => self::POST_ID,
				'validation' => true,
			]
		);

		// Our own server-side nonce; verified in save() before any write.
		wp_nonce_field( self::NONCE_ACTION_PREFIX . $slug, self::NONCE_NAME );

		foreach ( $field_groups as $field_group ) {
			$fields = acf_get_fields( $field_group );

			echo '<div class="postbox acf-postbox">';
			printf(
				'<div class="postbox-header"><h2 class="hndle">%s</h2></div>',
				esc_html( (string) ( $field_group['title'] ?? '' ) )
			);
			echo '<div class="inside acf-fields -top">';
			acf_render_fields( $fields, self::POST_ID, 'div', 'label' );
			echo '</div></div>';
		}

		submit_button( __( 'Update', 'acf-repeater-gallery-extended' ) );

		echo '</form></div>';
	}

	/**
	 * Success / validation-error notices.
	 *
	 * @return void
	 */
	private function render_notices(): void {
		foreach ( $this->errors as $error ) {
			$message = isset( $error['message'] ) ? (string) $error['message'] : '';
			if ( '' === $message ) {
				continue;
			}

			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( $message )
			);
		}

		if ( ! empty( $this->errors ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag set by our own post-save redirect; nothing is written here.
		if ( isset( $_GET[ self::SAVED_ARG ] ) ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html__( 'Options updated.', 'acf-repeater-gallery-extended' )
			);
		}
	}

	/**
	 * Redirect a parent page that has sub-pages to its first sub-page (ACF's
	 * `redirect` arg). Returns true when a redirect was issued.
	 *
	 * @param array<string, mixed> $page The normalized page.
	 * @return bool
	 */
	private function maybe_redirect_to_child( array $page ): bool {
		if ( ! $page['redirect'] || '' !== $page['parent_slug'] ) {
			return false;
		}

		$children = OptionsPageRegistry::instance()->children( (string) $page['menu_slug'] );
		if ( empty( $children ) ) {
			return false;
		}

		$first = (string) array_key_first( $children );
		$url   = menu_page_url( $first, false );

		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * The registered page for the current admin screen, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private function current_page(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen identity only; the write path in save() verifies a nonce + capability.
		$slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( '' === $slug ) {
			return null;
		}

		return OptionsPageRegistry::instance()->get( $slug );
	}
}
