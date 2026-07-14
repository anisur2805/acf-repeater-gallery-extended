<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

use ARGE\Options\OptionsPage;
use ARGE\Options\OptionsPageLocation;
use ARGE\Options\OptionsPageRegistry;

/**
 * Integration coverage for Options Pages (Slice D1).
 *
 * Asserts the four things that define the feature:
 *  1. registering a page adds the admin menu entry (top-level + sub-page);
 *  2. a field group located to the page (via the `options_page` location type we
 *     register with acf_register_location_type()) renders on it;
 *  3. saving posts values through acf_save_post( 'options' ), so they land in
 *     wp_options and read back with get_field( 'x', 'option' );
 *  4. the save rejects a bad nonce and a user without the page's capability.
 *
 * wp_die() and wp_safe_redirect() are captured with local handlers so the
 * rejection and post/redirect/get paths can be asserted without killing PHPUnit.
 */
class OptionsPageTest extends \WP_UnitTestCase {

	private const PAGE_SLUG   = 'arge-test-options';
	private const SUB_SLUG    = 'arge-test-options-header';
	private const GROUP_KEY   = 'group_arge_options_test';
	private const FIELD_KEY   = 'field_arge_options_tagline';
	private const FIELD_NAME  = 'arge_test_tagline';

	private OptionsPage $page;

	public function set_up(): void {
		parent::set_up();

		OptionsPageRegistry::instance()->reset();

		arge_add_options_page(
			[
				'page_title' => 'ARGE Test Options',
				'menu_slug'  => self::PAGE_SLUG,
				'capability' => 'manage_options',
				'redirect'   => false,
			]
		);

		arge_add_options_sub_page(
			[
				'page_title' => 'Header',
				'menu_slug'  => self::SUB_SLUG,
				'capability' => 'manage_options',
			]
		);

		acf_add_local_field_group(
			[
				'key'      => self::GROUP_KEY,
				'title'    => 'ARGE Options Fields',
				'fields'   => [
					[
						'key'   => self::FIELD_KEY,
						'label' => 'Tagline',
						'name'  => self::FIELD_NAME,
						'type'  => 'text',
					],
				],
				'location' => [
					[
						[
							'param'    => OptionsPageLocation::NAME,
							'operator' => '==',
							'value'    => self::PAGE_SLUG,
						],
					],
				],
			]
		);

		$this->page = new OptionsPage();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		acf_remove_local_field_group( self::GROUP_KEY );
		OptionsPageRegistry::instance()->reset();

		delete_option( 'options_' . self::FIELD_NAME );
		delete_option( '_options_' . self::FIELD_NAME );

		unset( $_GET['page'], $_POST['acf'], $_POST[ OptionsPage::NONCE_NAME ], $_SERVER['REQUEST_METHOD'] );
		$GLOBALS['menu']    = [];
		$GLOBALS['submenu'] = [];

		parent::tear_down();
	}

	/**
	 * Turn wp_die() into a catchable exception (the harness would otherwise die).
	 *
	 * @return void
	 */
	private function capture_wp_die(): void {
		add_filter(
			'wp_die_handler',
			static function (): callable {
				return static function ( $message ): void {
					throw new \RuntimeException( esc_html( 'wp_die: ' . wp_strip_all_tags( (string) $message ) ) );
				};
			}
		);
	}

	/**
	 * Turn wp_safe_redirect() into a catchable exception so the post/redirect/get
	 * path can be asserted without exit().
	 *
	 * @return void
	 */
	private function capture_redirect(): void {
		add_filter(
			'wp_redirect',
			static function ( $location ): string {
				throw new \RuntimeException( esc_html( 'redirect: ' . (string) $location ) );
			}
		);
	}

	/**
	 * Put the request into "POSTing the options page" shape.
	 *
	 * @param array<string, mixed> $acf   Values keyed by field key.
	 * @param string|null          $nonce Nonce value; null = a valid one.
	 * @param string               $slug  Page slug being posted to.
	 * @return void
	 */
	private function post_options( array $acf, ?string $nonce = null, string $slug = self::PAGE_SLUG ): void {
		$_SERVER['REQUEST_METHOD']        = 'POST';
		$_GET['page']                     = $slug;
		$_POST['acf']                     = $acf;
		$_POST[ OptionsPage::NONCE_NAME ] = $nonce ?? wp_create_nonce( OptionsPage::NONCE_ACTION_PREFIX . $slug );
		// check_admin_referer() reads the nonce off $_REQUEST.
		$_REQUEST = array_merge( $_GET, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- Test harness building the request under test.
	}

	public function test_location_type_is_registered_with_acf(): void {
		// Registered by OptionsPage::register_location_type() on acf/init.
		$type = acf_get_location_type( OptionsPageLocation::NAME );

		$this->assertNotNull( $type, 'ACF must know the options_page location type.' );
		$this->assertSame( 'forms', $type->category );
		$this->assertArrayHasKey( self::PAGE_SLUG, $type->get_values( [] ) );
	}

	public function test_registering_a_page_adds_the_admin_menu(): void {
		$this->page->add_menu_pages();

		$slugs = wp_list_pluck( $GLOBALS['menu'], 2 );
		$this->assertContains( self::PAGE_SLUG, $slugs, 'The top-level page must appear in the admin menu.' );

		$this->assertArrayHasKey( self::PAGE_SLUG, $GLOBALS['submenu'] );
		$sub_slugs = wp_list_pluck( $GLOBALS['submenu'][ self::PAGE_SLUG ], 2 );
		$this->assertContains( self::SUB_SLUG, $sub_slugs, 'The sub-page must be nested under it.' );

		// The menu entry is gated by the declared capability.
		foreach ( $GLOBALS['menu'] as $item ) {
			if ( self::PAGE_SLUG === $item[2] ) {
				$this->assertSame( 'manage_options', $item[1] );
			}
		}
	}

	public function test_field_group_located_to_the_page_renders(): void {
		$this->page->add_menu_pages();
		$_GET['page'] = self::PAGE_SLUG;

		ob_start();
		$this->page->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'ARGE Test Options', $html );
		$this->assertStringContainsString( 'ARGE Options Fields', $html, 'The field group title renders.' );
		$this->assertStringContainsString( 'acf[' . self::FIELD_KEY . ']', $html, 'The field input renders.' );
		$this->assertStringContainsString( OptionsPage::NONCE_NAME, $html, 'The save nonce is in the form.' );
	}

	public function test_a_group_located_to_this_page_does_not_leak_onto_other_screens(): void {
		$this->assertNotContains(
			self::GROUP_KEY,
			wp_list_pluck( acf_get_field_groups( [ 'post_type' => 'post' ] ), 'key' ),
			'An options-page group must not match a post edit screen.'
		);

		$groups = acf_get_field_groups( [ OptionsPageLocation::NAME => self::PAGE_SLUG ] );
		$this->assertSame( self::GROUP_KEY, $groups[0]['key'] );
	}

	public function test_saving_stores_values_readable_with_get_field_option(): void {
		$this->page->add_menu_pages();
		$this->capture_redirect();
		$this->post_options( [ self::FIELD_KEY => 'Hello options' ] );

		try {
			$this->page->handle_load();
			$this->fail( 'A successful save must redirect (post/redirect/get).' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( OptionsPage::SAVED_ARG, $e->getMessage() );
		}

		// ACF's own option semantics: options_{name} + the _options_{name} reference.
		$this->assertSame( 'Hello options', get_option( 'options_' . self::FIELD_NAME ) );
		$this->assertSame( self::FIELD_KEY, get_option( '_options_' . self::FIELD_NAME ) );

		// The contract that matters to theme authors.
		$this->assertSame( 'Hello options', get_field( self::FIELD_NAME, 'option' ) );
		$this->assertSame( 'Hello options', get_field( self::FIELD_NAME, 'options' ) );
	}

	public function test_save_rejects_a_bad_nonce(): void {
		$this->page->add_menu_pages();
		$this->capture_wp_die();
		$this->post_options( [ self::FIELD_KEY => 'Should not persist' ], 'not-a-real-nonce' );

		try {
			$this->page->handle_load();
			$this->fail( 'A bad nonce must not reach the save.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'wp_die', $e->getMessage() );
		}

		$this->assertFalse( get_option( 'options_' . self::FIELD_NAME ) );
	}

	public function test_save_rejects_a_user_without_the_capability(): void {
		$this->page->add_menu_pages();
		$this->capture_wp_die();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->post_options( [ self::FIELD_KEY => 'Should not persist' ] );

		try {
			$this->page->handle_load();
			$this->fail( 'A user without manage_options must not save the page.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'not allowed', $e->getMessage() );
		}

		$this->assertFalse( get_option( 'options_' . self::FIELD_NAME ) );
	}

	public function test_render_rejects_a_user_without_the_capability(): void {
		$this->capture_wp_die();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$_GET['page'] = self::PAGE_SLUG;

		$this->expectException( \RuntimeException::class );
		$this->page->render();
	}

	public function test_uninstall_never_deletes_options_page_field_values(): void {
		update_option( 'options_' . self::FIELD_NAME, 'user data' );
		update_option( '_options_' . self::FIELD_NAME, self::FIELD_KEY );
		update_option( 'arge_repeater_subfields_field_x', [ 'config' ] );

		arge_uninstall();

		$this->assertSame( 'user data', get_option( 'options_' . self::FIELD_NAME ), 'Uninstall must never delete field values.' );
		$this->assertSame( self::FIELD_KEY, get_option( '_options_' . self::FIELD_NAME ) );
		$this->assertFalse( get_option( 'arge_repeater_subfields_field_x' ), 'Plugin config options are removed.' );
		$this->assertFalse( get_option( 'arge_version' ) );
	}
}
