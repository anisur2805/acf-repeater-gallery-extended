<?php

declare( strict_types = 1 );

namespace ARGE\Options;

/**
 * ACF location type: "Options Page".
 *
 * ACF free ships no Options Page location rule, so a field group cannot be
 * assigned to one out of the box. ACF 6 exposes a first-class extension point
 * for this — `acf_register_location_type( $class_name )` with a class extending
 * `ACF_Location` (includes/locations.php, since 5.9) — which is what we use
 * instead of the legacy `acf/location/rule_types` + `rule_values/*` +
 * `rule_match/*` filter trio. See decisions/0012.
 *
 * With the type registered:
 *  - the field-group editor shows "Options Page" under the Forms category, with
 *    every registered page as a value;
 *  - `acf_get_field_groups( [ 'options_page' => $slug ] )` returns the groups
 *    assigned to that page, because ACF builds the screen args from that filter
 *    and calls match() below.
 *
 * The class name is namespaced on purpose — acf_register_location_type() only
 * needs a class-string, so PSR-4 autoloading works.
 */
class OptionsPageLocation extends \ACF_Location {

	/** The location rule name; also the screen arg key ACF matches against. */
	public const NAME = 'options_page';

	/**
	 * Set the location type's props.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->name        = self::NAME;
		$this->label       = __( 'Options Page', 'acf-repeater-gallery-extended' );
		$this->category    = 'forms';
		$this->object_type = 'options_page';
	}

	/**
	 * Match the rule against the current screen args.
	 *
	 * Only screens that explicitly declare an `options_page` can match, so a
	 * group located to an options page never leaks onto a post edit screen.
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
	 * Values for the rule's dropdown: every registered options page.
	 *
	 * @param array<string, mixed> $rule A location rule.
	 * @return array<string, string>
	 */
	public function get_values( $rule ) {
		$choices = [ 'all' => __( 'All', 'acf-repeater-gallery-extended' ) ];

		foreach ( OptionsPageRegistry::instance()->all() as $slug => $page ) {
			$title = '' !== (string) $page['page_title']
				? (string) $page['page_title']
				: (string) $slug;

			$choices[ (string) $slug ] = $title;
		}

		return $choices;
	}
}
