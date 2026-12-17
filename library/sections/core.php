<?php
/**
 * Library sections: intros, features, content, social proof, pricing, questions and calls to action.
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$c = __( 'Intro', 'midground-builder' );
$f = __( 'Features', 'midground-builder' );
$t = __( 'Content', 'midground-builder' );
$s = __( 'Social proof', 'midground-builder' );
$p = __( 'Pricing', 'midground-builder' );
$a = __( 'Call to action', 'midground-builder' );
$q = __( 'Questions', 'midground-builder' );

return array(
	array(
		'id'       => 'hero-stage',
		'order'    => 1,
		'title'    => __( 'Hero with depth', 'midground-builder' ),
		'category' => $c,
		'keywords' => array( 'header', 'intro', 'parallax', 'full screen', 'banner' ),
		'nodes'    => array(
			midground_lib(
				'hero',
				array(
					'height'  => 'tall',
					'align'   => 'start',
					'valign'  => 'end',
					'media'   => midground_lib_img( 'stage-flats.svg' ),
					'overlay' => 20,
					'depth'   => 45,
				),
				array(
					midground_lib_eyebrow( __( 'Studio for light and objects', 'midground-builder' ) ),
					midground_lib_h( __( 'Made to be seen in every light', 'midground-builder' ), 'h1', array( 'typo' => 'display', 'maxWidth' => '13ch' ), midground_lib_appear( 'appear-rise' ) ),
					midground_lib_t( '<p>' . __( 'Say in one or two sentences what you do and who it is for. Keep it short enough to read on a phone.', 'midground-builder' ) . '</p>', array( 'typo' => 'lead', 'maxWidth' => '44ch' ), midground_lib_appear( 'appear-rise', 120 ) ),
					midground_lib(
						'stack',
						array( 'direction' => 'horizontal' ),
						array(
							midground_lib_b( __( 'See the work', 'midground-builder' ), '#work', 'solid', array( 'bgColor' => 'var(--mg-c-white)', 'color' => 'var(--mg-c-ink)', 'borderColor' => 'var(--mg-c-white)' ) ),
							midground_lib_b( __( 'Contact', 'midground-builder' ), '#contact', 'quiet', array( 'color' => 'var(--mg-c-white)' ) ),
						)
					),
				),
				array(
					'base'   => array(
						'paddingTop'    => 'var(--mg-s-9)',
						'paddingBottom' => 'var(--mg-s-8)',
					),
				)
			),
		),
	),

	array(
		'id'       => 'intro-split',
		'order'    => 2,
		'title'    => __( 'Split intro with image', 'midground-builder' ),
		'category' => $c,
		'keywords' => array( 'header', 'image', 'two columns' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib(
						'columns',
						array(),
						array(
							midground_lib(
								'column',
								array(),
								array(
									midground_lib_eyebrow( __( 'Architecture & interiors', 'midground-builder' ) ),
									midground_lib_h( __( 'Rooms that change with the day', 'midground-builder' ), 'h1' ),
									midground_lib_t( '<p>' . __( 'Two sentences about the offer, the approach and the result. Link to the most important page.', 'midground-builder' ) . '</p>', array( 'typo' => 'lead' ) ),
									midground_lib( 'stack', array( 'direction' => 'horizontal' ), array( midground_lib_b( __( 'Book a visit', 'midground-builder' ), '#contact' ) ) ),
								),
								array( 'justifyContent' => 'center' )
							),
							midground_lib( 'column', array(), array( midground_lib( 'image', array( 'image' => midground_lib_img( 'ridge-far.svg' ), 'alt' => '' ), null, array( 'radius' => 'var(--mg-r-l)', 'aspectRatio' => '4/5', 'objectFit' => 'cover' ), array( 'fx' => array( array( 'recipe' => \Midground\Plugin::recipes()->get( 'float-up' ) ? 'float-up' : 'appear-rise', 'intensity' => 50 ) ) ) ) ) ),
						),
						array(
							'base'   => array(
								'columnsLayout' => '1fr 1fr',
								'gap'           => 'var(--mg-s-7)',
								'alignItems'    => 'center',
							),
							'mobile' => array( 'columnsLayout' => '1fr' ),
						)
					),
				)
			),
		),
	),

	array(
		'id'       => 'features-three',
		'order'    => 10,
		'title'    => __( 'Three features', 'midground-builder' ),
		'category' => $f,
		'keywords' => array( 'benefits', 'services', 'icons', 'grid', 'usp' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib_eyebrow( __( 'Why us', 'midground-builder' ) ),
					midground_lib_h( __( 'Three things we do differently', 'midground-builder' ), 'h2', array( 'maxWidth' => '18ch' ) ),
					midground_lib(
						'grid',
						array(),
						array(
							midground_lib( 'feature', array( 'icon' => 'layers', 'title' => __( 'Built in layers', 'midground-builder' ), 'text' => __( 'We plan light, material and use together, so nothing is decided in isolation.', 'midground-builder' ) ), null, array(), midground_lib_appear( 'appear-rise', 0 ) ),
							midground_lib( 'feature', array( 'icon' => 'sun', 'title' => __( 'Daylight first', 'midground-builder' ), 'text' => __( 'Every project starts with where the sun comes from, hour by hour.', 'midground-builder' ) ), null, array(), midground_lib_appear( 'appear-rise', 100 ) ),
							midground_lib( 'feature', array( 'icon' => 'hand', 'title' => __( 'Made by hand', 'midground-builder' ), 'text' => __( 'Small series from local workshops. Repairable, not replaceable.', 'midground-builder' ) ), null, array(), midground_lib_appear( 'appear-rise', 200 ) ),
						),
						array(
							'base'   => array(
								'gridColumns' => 3,
								'gap'         => 'var(--mg-s-6)',
								'marginTop'   => 'var(--mg-s-5)',
							),
							'tablet' => array( 'gridColumns' => 2 ),
							'mobile' => array( 'gridColumns' => 1 ),
						)
					),
				)
			),
		),
	),

	array(
		'id'       => 'text-image',
		'order'    => 20,
		'title'    => __( 'Text beside image', 'midground-builder' ),
		'category' => $t,
		'keywords' => array( 'about', 'story', 'two columns', 'media' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib(
						'columns',
						array(),
						array(
							midground_lib( 'column', array(), array( midground_lib( 'image', array( 'image' => midground_lib_img( 'ridge-mid.svg' ), 'alt' => '' ), null, array( 'radius' => 'var(--mg-r-m)', 'aspectRatio' => '4/3', 'objectFit' => 'cover' ) ) ) ),
							midground_lib(
								'column',
								array(),
								array(
									midground_lib_h( __( 'A story in one heading', 'midground-builder' ), 'h2' ),
									midground_lib_t( '<p>' . __( 'Use this space to tell who you are and what you care about. Short paragraphs, concrete examples and one clear next step work best.', 'midground-builder' ) . '</p><p>' . __( 'A second paragraph can add detail for those who want it.', 'midground-builder' ) . '</p>' ),
									midground_lib_b( __( 'Read more', 'midground-builder' ), '#', 'outline' ),
								),
								array( 'justifyContent' => 'center' )
							),
						),
						array(
							'base'   => array(
								'columnsLayout' => '1fr 1fr',
								'gap'           => 'var(--mg-s-7)',
								'alignItems'    => 'center',
							),
							'mobile' => array( 'columnsLayout' => '1fr' ),
						)
					),
				)
			),
		),
	),

	array(
		'id'       => 'quote-large',
		'order'    => 30,
		'title'    => __( 'Large quote', 'midground-builder' ),
		'category' => $s,
		'keywords' => array( 'testimonial', 'review', 'citation' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib(
						'quote',
						array(
							'look'  => 'large',
							'quote' => __( 'The house feels bigger now, and we did not add a single square metre.', 'midground-builder' ),
							'name'  => __( 'Kari and Ola', 'midground-builder' ),
							'role'  => __( 'Renovation, 2025', 'midground-builder' ),
						),
						null,
						array(),
						midground_lib_appear( 'appear-fade' )
					),
				),
				array( 'bgColor' => 'var(--mg-c-paper)' ),
				'narrow'
			),
		),
	),

	array(
		'id'       => 'testimonials',
		'order'    => 31,
		'title'    => __( 'Three testimonials', 'midground-builder' ),
		'category' => $s,
		'keywords' => array( 'reviews', 'clients', 'quotes' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib_h( __( 'What clients say', 'midground-builder' ), 'h2' ),
					midground_lib(
						'grid',
						array(),
						array(
							midground_lib( 'quote', array( 'quote' => __( 'Clear process, no surprises on the invoice.', 'midground-builder' ), 'name' => __( 'Maria', 'midground-builder' ), 'role' => __( 'Café owner', 'midground-builder' ) ) ),
							midground_lib( 'quote', array( 'quote' => __( 'They listened more than they talked. It shows in the result.', 'midground-builder' ), 'name' => __( 'Jonas', 'midground-builder' ), 'role' => __( 'Private client', 'midground-builder' ) ) ),
							midground_lib( 'quote', array( 'quote' => __( 'Our office finally has light we like working in.', 'midground-builder' ), 'name' => __( 'Sara', 'midground-builder' ), 'role' => __( 'Studio lead', 'midground-builder' ) ) ),
						),
						array(
							'base'   => array( 'gridColumns' => 3, 'gap' => 'var(--mg-s-6)' ),
							'mobile' => array( 'gridColumns' => 1 ),
						)
					),
				)
			),
		),
	),

	array(
		'id'       => 'pricing-plans',
		'order'    => 40,
		'title'    => __( 'Plans', 'midground-builder' ),
		'category' => $p,
		'keywords' => array( 'prices', 'packages', 'plans', 'subscription' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib_h( __( 'Choose a starting point', 'midground-builder' ), 'h2', array( 'textAlign' => 'center' ) ),
					midground_lib(
						'pricelist',
						array(
							'layout'   => 'plans',
							'currency' => 'kr',
							'items'    => array(
								array( 'name' => __( 'Advice', 'midground-builder' ), 'price' => '1 450', 'description' => __( 'A visit and a written plan.', 'midground-builder' ), 'features' => __( "One visit\nLighting plan\nProduct list", 'midground-builder' ), 'button' => __( 'Book', 'midground-builder' ), 'link' => array( 'url' => '#contact' ) ),
								array( 'name' => __( 'Design', 'midground-builder' ), 'price' => '9 800', 'description' => __( 'Complete design for one room.', 'midground-builder' ), 'features' => __( "Two visits\n3D sketch\nCustom fittings", 'midground-builder' ), 'badge' => __( 'Most chosen', 'midground-builder' ), 'highlight' => true, 'button' => __( 'Start', 'midground-builder' ), 'link' => array( 'url' => '#contact' ) ),
								array( 'name' => __( 'Project', 'midground-builder' ), 'price' => __( 'From 38 000', 'midground-builder' ), 'description' => __( 'From idea to installed.', 'midground-builder' ), 'features' => __( "Project management\nInstallation\nOne year follow-up", 'midground-builder' ), 'button' => __( 'Talk to us', 'midground-builder' ), 'link' => array( 'url' => '#contact' ) ),
							),
						),
						null,
						array( 'marginTop' => 'var(--mg-s-6)' )
					),
				)
			),
		),
	),

	array(
		'id'       => 'price-list',
		'order'    => 41,
		'title'    => __( 'Price list', 'midground-builder' ),
		'category' => $p,
		'keywords' => array( 'services', 'menu', 'rates' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib_h( __( 'Services', 'midground-builder' ), 'h2' ),
					midground_lib( 'pricelist', array( 'layout' => 'list', 'currency' => 'kr' ) ),
				),
				array(),
				'narrow'
			),
		),
	),

	array(
		'id'       => 'faq',
		'order'    => 50,
		'title'    => __( 'Questions and answers', 'midground-builder' ),
		'category' => $q,
		'keywords' => array( 'faq', 'accordion', 'help' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib_h( __( 'Questions we often get', 'midground-builder' ), 'h2' ),
					midground_lib(
						'accordion',
						array( 'faq' => true ),
						array(
							midground_lib( 'accordion-item', array( 'title' => __( 'How long does it take?', 'midground-builder' ) ), array( midground_lib_t( '<p>' . __( 'Most projects take four to eight weeks from the first meeting.', 'midground-builder' ) . '</p>' ) ) ),
							midground_lib( 'accordion-item', array( 'title' => __( 'Do you work outside the city?', 'midground-builder' ) ), array( midground_lib_t( '<p>' . __( 'Yes. We travel for projects and offer online consultations.', 'midground-builder' ) . '</p>' ) ) ),
							midground_lib( 'accordion-item', array( 'title' => __( 'Can I buy the lamps separately?', 'midground-builder' ) ), array( midground_lib_t( '<p>' . __( 'All products are sold in the shop and delivered within a week.', 'midground-builder' ) . '</p>' ) ) ),
						)
					),
				),
				array(),
				'narrow'
			),
		),
	),

	array(
		'id'       => 'cta-band',
		'order'    => 60,
		'title'    => __( 'Call to action band', 'midground-builder' ),
		'category' => $a,
		'keywords' => array( 'contact', 'signup', 'booking' ),
		'nodes'    => array(
			midground_lib_section(
				array( midground_lib( 'cta' ) ),
				array(
					'paddingTop'    => 'var(--mg-s-7)',
					'paddingBottom' => 'var(--mg-s-7)',
				)
			),
		),
	),

	array(
		'id'       => 'contact',
		'order'    => 61,
		'title'    => __( 'Contact details', 'midground-builder' ),
		'category' => $a,
		'keywords' => array( 'address', 'phone', 'email', 'map' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib(
						'columns',
						array(),
						array(
							midground_lib( 'column', array(), array( midground_lib_h( __( 'Get in touch', 'midground-builder' ), 'h2' ), midground_lib_t( '<p>' . __( 'We answer within one working day.', 'midground-builder' ) . '</p>' ) ) ),
							midground_lib(
								'column',
								array(),
								array(
									midground_lib( 'feature', array( 'icon' => 'mail', 'title' => __( 'Email', 'midground-builder' ), 'text' => 'hello@example.com', 'layout' => 'side', 'link' => array( 'url' => 'mailto:hello@example.com' ), 'level' => 'p' ) ),
									midground_lib( 'feature', array( 'icon' => 'phone', 'title' => __( 'Phone', 'midground-builder' ), 'text' => '+47 00 00 00 00', 'layout' => 'side', 'link' => array( 'url' => 'tel:+4700000000' ), 'level' => 'p' ) ),
									midground_lib( 'feature', array( 'icon' => 'map-pin', 'title' => __( 'Visit', 'midground-builder' ), 'text' => __( 'Street 1, 5003 City', 'midground-builder' ), 'layout' => 'side', 'level' => 'p' ) ),
								)
							),
						),
						array(
							'base'   => array( 'columnsLayout' => '1fr 1fr', 'gap' => 'var(--mg-s-7)' ),
							'mobile' => array( 'columnsLayout' => '1fr' ),
						)
					),
				),
				array(),
				'contained',
				__( 'Contact', 'midground-builder' )
			),
		),
	),

	array(
		'id'       => 'latest-posts',
		'order'    => 70,
		'title'    => __( 'Latest posts', 'midground-builder' ),
		'category' => $t,
		'keywords' => array( 'blog', 'news', 'journal', 'articles' ),
		'nodes'    => array(
			midground_lib_section(
				array(
					midground_lib_h( __( 'From the journal', 'midground-builder' ), 'h2' ),
					midground_lib(
						'posts',
						array(),
						null,
						array(
							'base'   => array( 'gridColumns' => 3 ),
							'mobile' => array( 'gridColumns' => 1 ),
						)
					),
				)
			),
		),
	),
);
