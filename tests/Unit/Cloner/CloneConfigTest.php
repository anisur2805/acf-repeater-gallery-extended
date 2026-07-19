<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Cloner;

use ARGE\Cloner\CloneConfig;
use PHPUnit\Framework\TestCase;

final class CloneConfigTest extends TestCase {

	public function test_sanitize_targets_accepts_array_and_string_forms(): void {
		$this->assertSame(
			[
				[
					'type' => 'group',
					'id'   => 'group_abc',
				],
				[
					'type' => 'field',
					'id'   => 'field_123',
				],
			],
			CloneConfig::sanitizeTargets(
				[
					'group:group_abc',
					[
						'type' => 'FIELD',
						'id'   => ' field_123 ',
					],
				]
			)
		);
	}

	public function test_sanitize_targets_drops_unknown_types_and_bad_ids(): void {
		$this->assertSame(
			[],
			CloneConfig::sanitizeTargets(
				[
					'post:12',                 // Unknown type.
					'group:',                  // Empty id.
					'group',                   // No separator.
					[ 'type' => 'group' ],     // Missing id.
					[ 'id' => 'field_1' ],     // Missing type.
					'field:bad key!',          // Illegal characters.
					42,                        // Not a target at all.
				]
			)
		);
	}

	public function test_sanitize_targets_dedupes_and_caps(): void {
		$this->assertSame(
			[
				[
					'type' => 'group',
					'id'   => 'group_a',
				],
			],
			CloneConfig::sanitizeTargets( [ 'group:group_a', 'group:group_a' ] )
		);

		$many = [];
		for ( $i = 0; $i < 10; $i++ ) {
			$many[] = 'field:field_' . $i;
		}

		$this->assertCount( 3, CloneConfig::sanitizeTargets( $many, 3 ) );
	}

	public function test_sanitize_targets_rejects_non_array(): void {
		$this->assertSame( [], CloneConfig::sanitizeTargets( null ) );
		$this->assertSame( [], CloneConfig::sanitizeTargets( 'group:group_a' ) );
	}

	public function test_resolve_mode_defaults_to_group(): void {
		$this->assertSame( CloneConfig::MODE_GROUP, CloneConfig::resolveMode( [] ) );
		$this->assertSame( CloneConfig::MODE_GROUP, CloneConfig::resolveMode( [ 'display' => 'nonsense' ] ) );
		$this->assertSame( CloneConfig::MODE_GROUP, CloneConfig::resolveMode( [ 'display' => 'group' ] ) );
	}

	public function test_resolve_mode_returns_seamless_when_set(): void {
		$this->assertSame( CloneConfig::MODE_SEAMLESS, CloneConfig::resolveMode( [ 'display' => 'seamless' ] ) );
		$this->assertSame( CloneConfig::MODE_SEAMLESS, CloneConfig::resolveMode( [ 'display' => ' Seamless ' ] ) );
	}

	public function test_prefix_flags_default_name_on_label_off(): void {
		$this->assertTrue( CloneConfig::prefixName( [] ) );
		$this->assertFalse( CloneConfig::prefixLabel( [] ) );

		$this->assertFalse( CloneConfig::prefixName( [ 'prefix_name' => 0 ] ) );
		$this->assertFalse( CloneConfig::prefixName( [ 'prefix_name' => '0' ] ) );
		$this->assertTrue( CloneConfig::prefixLabel( [ 'prefix_label' => '1' ] ) );
		$this->assertTrue( CloneConfig::prefixLabel( [ 'prefix_label' => true ] ) );
	}

	public function test_prefixed_name(): void {
		$this->assertSame( 'hero_title', CloneConfig::prefixedName( 'hero', 'title' ) );
		$this->assertSame( 'title', CloneConfig::prefixedName( '', 'title' ) );
		$this->assertSame( '', CloneConfig::prefixedName( 'hero', '' ) );
	}

	public function test_output_name_honours_prefix_flag(): void {
		$this->assertSame( 'hero_title', CloneConfig::outputName( 'hero', 'title', true ) );
		$this->assertSame( 'title', CloneConfig::outputName( 'hero', 'title', false ) );
	}

	public function test_stores_unprefixed_only_in_seamless_with_prefix_off(): void {
		$this->assertTrue( CloneConfig::storesUnprefixed( CloneConfig::MODE_SEAMLESS, false ) );
		$this->assertFalse( CloneConfig::storesUnprefixed( CloneConfig::MODE_SEAMLESS, true ) );
		$this->assertFalse( CloneConfig::storesUnprefixed( CloneConfig::MODE_GROUP, false ) );
		$this->assertFalse( CloneConfig::storesUnprefixed( CloneConfig::MODE_GROUP, true ) );
	}

	public function test_storage_name_resolves_mode_and_prefix_flag(): void {
		// Seamless + prefix off is the ONLY unprefixed-storage combination.
		$this->assertSame( 'title', CloneConfig::storageName( 'hero', 'title', CloneConfig::MODE_SEAMLESS, false ) );
		$this->assertSame( 'hero_title', CloneConfig::storageName( 'hero', 'title', CloneConfig::MODE_SEAMLESS, true ) );
		$this->assertSame( 'hero_title', CloneConfig::storageName( 'hero', 'title', CloneConfig::MODE_GROUP, false ) );
		$this->assertSame( 'hero_title', CloneConfig::storageName( 'hero', 'title', CloneConfig::MODE_GROUP, true ) );
		$this->assertSame( 'title', CloneConfig::storageName( 'hero', ' title ', CloneConfig::MODE_SEAMLESS, false ) );
	}

	public function test_legacy_storage_name_only_for_unprefixed_storage(): void {
		// Unprefixed storage falls back to the historical prefixed key.
		$this->assertSame( 'hero_title', CloneConfig::legacyStorageName( 'hero', 'title', CloneConfig::MODE_SEAMLESS, false ) );

		// Prefixed storage never falls back — reading an unprefixed key there
		// could pick up a real sibling field's value.
		$this->assertNull( CloneConfig::legacyStorageName( 'hero', 'title', CloneConfig::MODE_SEAMLESS, true ) );
		$this->assertNull( CloneConfig::legacyStorageName( 'hero', 'title', CloneConfig::MODE_GROUP, false ) );
		$this->assertNull( CloneConfig::legacyStorageName( 'hero', 'title', CloneConfig::MODE_GROUP, true ) );

		// A blank clone name collapses both keys into one — nothing to fall back to.
		$this->assertNull( CloneConfig::legacyStorageName( '', 'title', CloneConfig::MODE_SEAMLESS, false ) );
	}

	public function test_prefixed_label(): void {
		$this->assertSame( 'Hero Title', CloneConfig::prefixedLabel( 'Hero', 'Title' ) );
		$this->assertSame( 'Title', CloneConfig::prefixedLabel( '', 'Title' ) );
		$this->assertSame( 'Hero', CloneConfig::prefixedLabel( 'Hero', '' ) );
	}

	public function test_clone_key_is_unique_per_clone_field(): void {
		$this->assertSame( 'field_clone_a_field_src', CloneConfig::cloneKey( 'field_clone_a', 'field_src' ) );
		$this->assertNotSame(
			CloneConfig::cloneKey( 'field_clone_a', 'field_src' ),
			CloneConfig::cloneKey( 'field_clone_b', 'field_src' )
		);
		$this->assertSame( 'field_src', CloneConfig::cloneKey( '', 'field_src' ) );
	}
}
