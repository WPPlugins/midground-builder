<?php
/**
 * Library sections for headers and footers.
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$site = __( 'Header & footer', 'midground-builder' );

$brand = midground_lib(
	'heading',
	array(
		'text'  => array(
			'dyn'      => 'site.title',
			'fallback' => get_bloginfo( 'name' ),
		),
		'level' => 'p',
		'link'  => array( 'dyn' => 'site.url' ),
	),
	null,
	array( 'typo' => 'h5', 'fontWeight' => '800', 'marginTop' => '0', 'marginBottom' => '0' ),
	array( 'name' => __( 'Site name', 'midground-builder' ) )
);

$header_items = array(
	$brand,
	midground_lib( 'menu', array( 'label' => __( 'Main', 'midground-builder' ), 'collapse' => 'tablet' ) ),
);
if ( class_exists( 'WooCommerce' ) && \Midground\Plugin::elements()->get( 'cart' ) ) {
	$header_items[] = midground_lib( 'cart' );
}

return array(
	array(
		'id'       => 'header-bar',
		'order'    => 90,
		'title'    => __( 'Header bar', 'midground-builder' ),
		'category' => $site,
		'keywords' => array( 'header', 'navigation', 'menu', 'logo' ),
		'nodes'    => array(
			midground_lib(
				'section',
				array( 'width' => 'contained' ),
				array(
					midground_lib(
						'stack',
						array( 'direction' => 'horizontal', 'wrap' => false ),
						$header_items,
						array( 'justifyContent' => 'space-between', 'alignItems' => 'center', 'gap' => 'var(--mg-s-5)' )
					),
				),
				array(
					'paddingTop'        => 'var(--mg-s-3)',
					'paddingBottom'     => 'var(--mg-s-3)',
					'bgColor'           => 'var(--mg-c-paper)',
					'borderColor'       => 'var(--mg-c-line)',
					'borderStyle'       => 'solid',
					'borderWidth'       => '0',
				),
				array( 'name' => __( 'Header', 'midground-builder' ), 'attrs' => array( 'tag' => 'div' ) )
			),
		),
	),

	array(
		'id'       => 'footer-simple',
		'order'    => 91,
		'title'    => __( 'Simple footer', 'midground-builder' ),
		'category' => $site,
		'keywords' => array( 'footer', 'copyright', 'links' ),
		'nodes'    => array(
			midground_lib(
				'section',
				array( 'width' => 'contained' ),
				array(
					midground_lib(
						'stack',
						array( 'direction' => 'horizontal', 'wrap' => true ),
						array(
							midground_lib(
								'stack',
								array(),
								array(
									$brand,
									midground_lib( 'text', array( 'content' => array( 'dyn' => 'site.tagline', 'fallback' => '' ) ), null, array( 'color' => 'var(--mg-c-stone)', 'fontSize' => '0.95rem' ) ),
								),
								array( 'gap' => 'var(--mg-s-2)' )
							),
							midground_lib( 'menu', array( 'label' => __( 'Footer', 'midground-builder' ), 'collapse' => 'never', 'depth' => '1' ), null, array(), array( 'name' => 'footer-menu' ) ),
						),
						array( 'justifyContent' => 'space-between', 'alignItems' => 'center', 'gap' => 'var(--mg-s-5)' )
					),
					midground_lib( 'divider', array(), null, array( 'base' => array( 'marginTop' => 'var(--mg-s-5)' ) ) ),
					midground_lib( 'heading', array( 'text' => array( 'dyn' => 'site.copyright' ), 'level' => 'p' ), null, array( 'typo' => 'small', 'color' => 'var(--mg-c-stone)' ) ),
				),
				array(
					'paddingTop'    => 'var(--mg-s-7)',
					'paddingBottom' => 'var(--mg-s-6)',
				),
				array( 'name' => __( 'Footer', 'midground-builder' ), 'attrs' => array( 'tag' => 'div' ) )
			),
		),
	),

	array(
		'id'       => 'footer-columns',
		'order'    => 91,
		'title'    => __( 'Footer with columns', 'midground-builder' ),
		'category' => $site,
		'keywords' => array( 'footer', 'contact', 'links', 'copyright' ),
		'nodes'    => array(
			midground_lib(
				'section',
				array( 'width' => 'contained' ),
				array(
					midground_lib(
						'columns',
						array(),
						array(
							midground_lib(
								'column',
								array(),
								array(
									$brand,
									midground_lib( 'text', array( 'content' => array( 'dyn' => 'site.tagline', 'fallback' => '<p>' . __( 'A short line about what you do.', 'midground-builder' ) . '</p>' ) ), null, array( 'color' => '#c9c3b8' ) ),
								)
							),
							midground_lib(
								'column',
								array(),
								array(
									midground_lib_h( __( 'Explore', 'midground-builder' ), 'p', array( 'typo' => 'eyebrow', 'color' => '#a9a398' ) ),
									midground_lib( 'menu', array( 'label' => __( 'Footer', 'midground-builder' ), 'direction' => 'column', 'collapse' => 'never', 'depth' => '1' ) ),
								)
							),
							midground_lib(
								'column',
								array(),
								array(
									midground_lib_h( __( 'Contact', 'midground-builder' ), 'p', array( 'typo' => 'eyebrow', 'color' => '#a9a398' ) ),
									midground_lib_t( '<p><a href="mailto:hello@example.com">hello@example.com</a><br>+47 00 00 00 00</p>' ),
								)
							),
						),
						array(
							'base'   => array( 'columnsLayout' => '2fr 1fr 1fr', 'gap' => 'var(--mg-s-6)' ),
							'mobile' => array( 'columnsLayout' => '1fr' ),
						)
					),
					midground_lib( 'divider', array(), null, array( 'base' => array( 'lineColor' => 'rgb(255 255 255 / 0.14)', 'marginTop' => 'var(--mg-s-6)' ) ) ),
					midground_lib( 'heading', array( 'text' => array( 'dyn' => 'site.copyright' ), 'level' => 'p' ), null, array( 'typo' => 'small', 'color' => '#a9a398' ) ),
				),
				array(
					'paddingTop'    => 'var(--mg-s-8)',
					'paddingBottom' => 'var(--mg-s-6)',
					'bgColor'       => 'var(--mg-c-night)',
					'color'         => '#e8e3d9',
					// The accent colour is too dark on night: links get a light tint (contrast above 7:1).
					'linkColor'     => '#f2b8a0',
				),
				array( 'name' => __( 'Footer', 'midground-builder' ), 'attrs' => array( 'tag' => 'div' ) )
			),
		),
	),
);
