<?php
/**
 * Page layouts built from library sections (Midground Pro adds more, and template layouts).
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$lib = \Midground\Plugin::get( 'library' );
$by  = array();
foreach ( $lib->items( 'sections' ) as $section ) {
	$by[ $section['id'] ] = $section['nodes'];
}
$pick = static function ( array $ids ) use ( $by ): array {
	$nodes = array();
	foreach ( $ids as $id ) {
		foreach ( $by[ $id ] ?? array() as $n ) {
			$nodes[] = $n;
		}
	}
	return $nodes;
};

$layouts = array(
	array(
		'id'       => 'page-business',
		'order'    => 1,
		'title'    => __( 'Business front page', 'midground-builder' ),
		'category' => __( 'Pages', 'midground-builder' ),
		'keywords' => array( 'home', 'company', 'services' ),
		'nodes'    => $pick( array( 'intro-split', 'features-three', 'text-image', 'testimonials', 'faq', 'cta-band' ) ),
	),
);

return $layouts;
