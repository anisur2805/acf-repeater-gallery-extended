<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Options;

use ARGE\Options\OptionsPageRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for the pure options-page registry (Slice D1): args
 * normalization, slug sanitization, parent/sub-page resolution, add/get.
 */
final class OptionsPageRegistryTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		OptionsPageRegistry::instance()->reset();
	}

	protected function tearDown(): void {
		OptionsPageRegistry::instance()->reset();
		parent::tearDown();
	}

	public function test_normalize_applies_defaults(): void {
		$page = OptionsPageRegistry::normalize( [ 'page_title' => 'Site Settings' ] );

		$this->assertSame( 'Site Settings', $page['page_title'] );
		$this->assertSame( 'Site Settings', $page['menu_title'], 'menu_title falls back to page_title.' );
		$this->assertSame( 'arge-options-site-settings', $page['menu_slug'] );
		$this->assertSame( 'edit_posts', $page['capability'] );
		$this->assertSame( 'dashicons-admin-generic', $page['icon_url'] );
		$this->assertNull( $page['position'] );
		$this->assertSame( '', $page['parent_slug'] );
		$this->assertTrue( $page['redirect'] );
	}

	public function test_normalize_keeps_explicit_values(): void {
		$page = OptionsPageRegistry::normalize(
			[
				'page_title' => 'Theme Options',
				'menu_title' => 'Theme',
				'menu_slug'  => 'theme-options',
				'capability' => 'manage_options',
				'position'   => '58',
				'icon_url'   => 'dashicons-admin-tools',
				'redirect'   => false,
			]
		);

		$this->assertSame( 'Theme', $page['menu_title'] );
		$this->assertSame( 'theme-options', $page['menu_slug'] );
		$this->assertSame( 'manage_options', $page['capability'] );
		$this->assertSame( 58, $page['position'], 'A numeric string position is cast to int.' );
		$this->assertSame( 'dashicons-admin-tools', $page['icon_url'] );
		$this->assertFalse( $page['redirect'] );
	}

	public function test_normalize_with_no_title_or_slug_uses_the_default_slug(): void {
		$page = OptionsPageRegistry::normalize( [] );

		$this->assertSame( 'arge-options', $page['menu_slug'] );
		$this->assertSame( '', $page['page_title'] );
	}

	/**
	 * @dataProvider slug_provider
	 */
	public function test_sanitize_slug( string $raw, string $expected ): void {
		$this->assertSame( $expected, OptionsPageRegistry::sanitizeSlug( $raw ) );
	}

	/**
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function slug_provider(): array {
		return [
			[ '  Site Settings  ', 'site-settings' ],
			[ 'Theme_Options', 'theme-options' ],
			[ 'a//b??c', 'abc' ],
			[ '--Weird--Slug--', 'weird-slug' ],
			[ '<script>x</script>', 'scriptxscript' ],
			[ '???', '' ],
		];
	}

	public function test_sanitize_slug_is_applied_to_a_supplied_menu_slug(): void {
		$page = OptionsPageRegistry::normalize( [ 'menu_slug' => 'My Page!' ] );

		$this->assertSame( 'my-page', $page['menu_slug'] );
	}

	public function test_parent_slug_keeps_core_admin_file_syntax(): void {
		$page = OptionsPageRegistry::normalize(
			[
				'page_title'  => 'Nested',
				'parent_slug' => 'options-general.php',
			]
		);

		$this->assertSame( 'options-general.php', $page['parent_slug'] );
	}

	public function test_a_page_cannot_be_its_own_parent(): void {
		$page = OptionsPageRegistry::normalize(
			[
				'menu_slug'   => 'loop',
				'parent_slug' => 'loop',
			]
		);

		$this->assertSame( '', $page['parent_slug'] );
	}

	public function test_add_and_get(): void {
		$registry = OptionsPageRegistry::instance();
		$registry->add( [ 'page_title' => 'Site Settings' ] );

		$page = $registry->get( 'arge-options-site-settings' );

		$this->assertIsArray( $page );
		$this->assertSame( 'Site Settings', $page['page_title'] );
		$this->assertNull( $registry->get( 'nope' ) );
		$this->assertCount( 1, $registry->all() );
	}

	public function test_re_registering_a_slug_overwrites_rather_than_duplicates(): void {
		$registry = OptionsPageRegistry::instance();
		$registry->add(
			[
				'page_title' => 'First',
				'menu_slug'  => 'dupe',
			]
		);
		$registry->add(
			[
				'page_title' => 'Second',
				'menu_slug'  => 'dupe',
			]
		);

		$this->assertCount( 1, $registry->all() );
		$this->assertSame( 'Second', $registry->get( 'dupe' )['page_title'] );
	}

	public function test_sub_page_inherits_the_first_top_level_page(): void {
		$registry = OptionsPageRegistry::instance();
		$registry->add(
			[
				'page_title' => 'Site Settings',
				'menu_slug'  => 'site-settings',
			]
		);
		$registry->add(
			[
				'page_title' => 'Other Top',
				'menu_slug'  => 'other-top',
			]
		);

		$sub = $registry->add( [ 'page_title' => 'Header' ], true );

		$this->assertSame( 'site-settings', $sub['parent_slug'] );
		$this->assertSame( [ 'arge-options-header' ], array_keys( $registry->children( 'site-settings' ) ) );
		$this->assertSame( [ 'site-settings', 'other-top' ], array_keys( $registry->topLevel() ) );
	}

	public function test_sub_page_honours_an_explicit_parent(): void {
		$registry = OptionsPageRegistry::instance();
		$registry->add(
			[
				'page_title' => 'Site Settings',
				'menu_slug'  => 'site-settings',
			]
		);

		$sub = $registry->add(
			[
				'page_title'  => 'Under Core',
				'parent_slug' => 'options-general.php',
			],
			true
		);

		$this->assertSame( 'options-general.php', $sub['parent_slug'] );
	}

	public function test_sub_page_with_no_parent_available_stays_top_level(): void {
		$sub = OptionsPageRegistry::instance()->add( [ 'page_title' => 'Orphan' ], true );

		$this->assertSame( '', $sub['parent_slug'], 'Never guess a parent — a wrong one hides the page.' );
		$this->assertCount( 1, OptionsPageRegistry::instance()->topLevel() );
	}

	public function test_first_top_level_slug_is_empty_when_only_sub_pages_exist(): void {
		$registry = OptionsPageRegistry::instance();
		$registry->add(
			[
				'page_title'  => 'Under Core',
				'menu_slug'   => 'under-core',
				'parent_slug' => 'options-general.php',
			]
		);

		$this->assertSame( '', $registry->firstTopLevelSlug() );
		$this->assertSame( [], $registry->topLevel() );
	}
}
