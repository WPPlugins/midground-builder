<?php
/**
 * Library sections: motion (Midground Pro adds depth, scenes, 3D and the shop).
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$d = __( 'Depth & motion', 'midground-builder' );

return array(
	array(
		'id'       => 'parallax-statement',
		'order'    => 6,
		'title'    => __( 'Parallax statement', 'midground-builder' ),
		'category' => $d,
		'keywords' => array( 'background', 'quote', 'image', 'full width' ),
		'nodes'    => array(
			midground_lib(
				'parallax',
				array(
					'media'   => midground_lib_img( 'stage-flats.svg' ),
					'depth'   => 70,
					'overlay' => 15,
					'width'   => 'narrow',
				),
				array(
					midground_lib_h( __( 'Space is made of light and time', 'midground-builder' ), 'h2', array( 'typo' => 'display' ), array( 'fx' => array( array( 'recipe' => 'rise' ) ) ) ),
				),
				array(
					'base' => array(
						'minHeight'      => '80vh',
						'justifyContent' => 'center',
						'paddingTop'     => 'var(--mg-s-8)',
						'paddingBottom'  => 'var(--mg-s-8)',
					),
				)
			),
		),
	),
);
