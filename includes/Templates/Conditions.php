<?php
/**
 * Template condition rules: evaluation and specificity.
 *
 * The free builder knows one rule, "site" (the whole site), for headers and footers. Other
 * rules come from extensions (Midground Pro) through the midground/condition_* filters.
 *
 * A template has a list of rules {mode: include|exclude, rule: key, value}.
 * It applies to a request when at least one include rule matches and no
 * exclude rule matches. Its strength is the highest specificity among its
 * matching include rules. When several templates of the same location apply,
 * the strongest wins; equal strength is broken by the template's manual
 * priority (0–99), then by the most recently modified template. Templates that
 * tie on both are reported as conflicts in the admin and in the editor.
 *
 * @package Midground
 */

namespace Midground\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Condition engine.
 */
final class Conditions {

	/**
	 * Rule catalog for the editor, filtered by template type.
	 *
	 * @param string $template_type Template type.
	 */
	public static function catalog( string $template_type ): array {
		$rules = in_array( $template_type, array( 'header', 'footer' ), true ) ? array(
			array(
				'rule'  => 'site',
				'label' => __( 'Entire site', 'midground-builder' ),
				'group' => 'general',
			),
		) : array();
		/**
		 * Rules a template can be shown by (Midground Pro adds pages, post types, archives and
		 * more).
		 *
		 * @param array  $rules         Catalog.
		 * @param string $template_type Template type.
		 */
		return (array) apply_filters( 'midground/condition_catalog', $rules, $template_type );
	}

	/**
	 * Sanitize a rule list.
	 *
	 * @param mixed $rules Raw.
	 */
	public static function sanitize( $rules ): array {
		if ( ! is_array( $rules ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $rules, 0, 50 ) as $r ) {
			if ( ! is_array( $r ) || empty( $r['rule'] ) || ! is_string( $r['rule'] ) ) {
				continue;
			}
			/**
			 * Whether a rule key other than "site" is known (Midground Pro adds its rules).
			 *
			 * @param bool   $valid Valid.
			 * @param string $rule  Rule key.
			 */
			if ( 'site' !== $r['rule'] && ! apply_filters( 'midground/condition_rule_valid', false, $r['rule'] ) ) {
				continue;
			}
			$out[] = array(
				'mode'  => ( ( $r['mode'] ?? 'include' ) === 'exclude' ) ? 'exclude' : 'include',
				'rule'  => $r['rule'],
				'value' => absint( $r['value'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Specificity of a rule (higher = more specific).
	 *
	 * @param array $rule Rule.
	 */
	public static function specificity( array $rule ): int {
		if ( 'site' === $rule['rule'] ) {
			return 10;
		}
		/**
		 * Specificity of a rule other than "site" (higher = more specific).
		 *
		 * @param int   $specificity Specificity.
		 * @param array $rule        Rule.
		 */
		return (int) apply_filters( 'midground/condition_specificity', 0, $rule );
	}

	/**
	 * Request facts used for matching. Built from WordPress conditionals, or
	 * passed explicitly (tests, previews).
	 */
	public static function current_request(): array {
		/**
		 * Facts about the current request that rules are matched against.
		 *
		 * @param array $facts Facts.
		 */
		return (array) apply_filters( 'midground/condition_facts', array() );
	}

	/**
	 * Whether a rule matches the request.
	 *
	 * @param array $rule  Rule.
	 * @param array $facts Request facts.
	 */
	public static function matches( array $rule, array $facts ): bool {
		if ( 'site' === $rule['rule'] ) {
			return true;
		}
		/**
		 * Whether a rule other than "site" matches the request.
		 *
		 * @param bool  $matches Matches.
		 * @param array $rule    Rule.
		 * @param array $facts   Request facts.
		 */
		return (bool) apply_filters( 'midground/condition_matches', false, $rule, $facts );
	}

	/**
	 * Strength of a template for a request, or null when it does not apply.
	 *
	 * @param array $rules Rules.
	 * @param array $facts Facts.
	 */
	public static function strength( array $rules, array $facts ): ?int {
		$best = null;
		foreach ( $rules as $rule ) {
			if ( ! self::matches( $rule, $facts ) ) {
				continue;
			}
			if ( 'exclude' === $rule['mode'] ) {
				return null;
			}
			$s    = self::specificity( $rule );
			$best = null === $best ? $s : max( $best, $s );
		}
		return $best;
	}

	/**
	 * Pick the winning template among candidates.
	 *
	 * @param array $candidates List of {id, rules, priority, modified}.
	 * @param array $facts      Facts.
	 * @return array{winner: int|null, conflicts: int[]}
	 */
	public static function resolve( array $candidates, array $facts ): array {
		$scored = array();
		foreach ( $candidates as $c ) {
			$s = self::strength( (array) $c['rules'], $facts );
			if ( null === $s ) {
				continue;
			}
			$scored[] = array(
				'id'       => (int) $c['id'],
				'score'    => $s * 100 + (int) ( $c['priority'] ?? 0 ),
				'modified' => (int) ( $c['modified'] ?? 0 ),
			);
		}
		if ( ! $scored ) {
			return array(
				'winner'    => null,
				'conflicts' => array(),
			);
		}
		usort(
			$scored,
			static function ( $a, $b ) {
				return array( $b['score'], $b['modified'], $b['id'] ) <=> array( $a['score'], $a['modified'], $a['id'] );
			}
		);
		$top       = $scored[0];
		$conflicts = array();
		foreach ( array_slice( $scored, 1 ) as $s ) {
			if ( $s['score'] === $top['score'] ) {
				$conflicts[] = $s['id'];
			}
		}
		return array(
			'winner'    => $top['id'],
			'conflicts' => $conflicts,
		);
	}
}
