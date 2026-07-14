<?php

declare( strict_types = 1 );

namespace ARGE\Blocks;

/**
 * ACF location type: "Block".
 *
 * Binds an ACF field group to a block registered with `arge_register_block_type()`.
 * Registered with `acf_register_location_type()` — the same ACF 6 class API used
 * for the Options Page rule in Slice D1 (see decisions/0012 and 0013) — rather
 * than the legacy `acf/location/rule_types` filter trio.
 *
 * With the type registered:
 *  - the field-group editor shows "Block" under the Forms category, with every
 *    registered block as a value;
 *  - `acf_get_field_groups( [ 'block' => 'arge/testimonial' ] )` returns the
 *    groups bound to that block, because ACF builds the screen args from that
 *    filter and calls match() below.
 */
class BlockLocation extends \ACF_Location {

	/** The location rule name; also the screen arg key ACF matches against. */
	public const NAME = 'block';

	/**
	 * Set the location type's props.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->name        = self::NAME;
		$this->label       = __( 'Block', 'acf-repeater-gallery-extended' );
		$this->category    = 'forms';
		$this->object_type = 'block';
	}

	/**
	 * Match the rule against the current screen args.
	 *
	 * Only screens that explicitly declare a `block` can match, so a group bound
	 * to a block never leaks onto a post edit screen.
	 *
	 * @param array<string, mixed> $rule        The location rule.
	 * @param array<string, mixed> $screen      The screen args.
	 * @param array<string, mixed> $field_group The field group settings.
	 * @return bool
	 */
	public function match( $rule, $screen, $field_group ) {
		if ( ! isset( $screen[ self::NAME ] ) ) {
			return false;
		}

		// compare_to_rule() handles the ==/!= operators and the "all" value.
		return $this->compare_to_rule( (string) $screen[ self::NAME ], $rule );
	}

	/**
	 * Values for the rule's dropdown: every registered block.
	 *
	 * @param array<string, mixed> $rule A location rule.
	 * @return array<string, string>
	 */
	public function get_values( $rule ) {
		$choices = [ 'all' => __( 'All', 'acf-repeater-gallery-extended' ) ];

		foreach ( BlockRegistry::instance()->all() as $name => $block ) {
			$choices[ (string) $name ] = (string) $block['title'];
		}

		return $choices;
	}
}
