<?php
/**
 * What Midground Pro adds, by name only: its elements and effects, so the editor can say where
 * an element in a layout comes from and list what Pro offers. No Pro code is here.
 *
 * @package Midground
 */

namespace Midground\Elements;

defined( 'ABSPATH' ) || exit;

/**
 * Names of Midground Pro's elements and effects.
 */
final class Pro_Catalog {

	/**
	 * Pro elements whose content still shows without Pro, as a plain stack (only the depth,
	 * motion or slides go). Popups are not here: their content stays hidden.
	 */
	public const OPEN_CONTAINERS = array( 'depth-group', 'layer', 'scene', 'hscroll', 'motion', 'slider' );

	/**
	 * Pro's elements: type => label, category, icon, description, and whether the palette hides it
	 * (layers are added inside a depth group, components from the library).
	 *
	 * @return array<string, array{label: string, category: string, icon: string, description: string, hidden: bool}>
	 */
	public static function elements(): array {
		$list = array(
'products' => array( __( 'Products', 'midground-builder' ), 'commerce', 'shopping-bag', __( 'Product grid with prices and buy buttons, or the products of the shop page being viewed.', 'midground-builder' ) ),
			'product-field' => array( __( 'Product info', 'midground-builder' ), 'commerce', 'tag', __( 'One piece of product information: title, description, stock, rating, attributes …', 'midground-builder' ) ),
			'product-price' => array( __( 'Price', 'midground-builder' ), 'commerce', 'badge-dollar-sign', __( 'Product price, including sale and range prices.', 'midground-builder' ) ),
			'add-to-cart' => array( __( 'Buy buttons', 'midground-builder' ), 'commerce', 'shopping-cart', __( 'Quantity, options for variable products and the add-to-cart button, powered by WooCommerce.', 'midground-builder' ) ),
			'product-gallery' => array( __( 'Product images', 'midground-builder' ), 'commerce', 'images', __( 'WooCommerce product gallery with zoom and lightbox. Variation images switch automatically.', 'midground-builder' ) ),
			'product-tabs' => array( __( 'Product details tabs', 'midground-builder' ), 'commerce', 'panels-top-left', __( 'Description, additional information and reviews, as WooCommerce tabs.', 'midground-builder' ) ),
			'cart' => array( __( 'Cart link', 'midground-builder' ), 'commerce', 'shopping-cart', __( 'Cart icon with a live item count, for headers.', 'midground-builder' ) ),
			'archive-header' => array( __( 'Archive header', 'midground-builder' ), 'dynamic', 'layout-template', __( 'Title and description of the category, tag, author or search being shown.', 'midground-builder' ) ),
			'booking' => array( __( 'Booking', 'midground-builder' ), 'utility', 'calendar-check', __( 'Let visitors book: a button to your booking page, the booking page in a window or on the page, or a WordPress booking plugin.', 'midground-builder' ) ),
			'popup' => array( __( 'Popup', 'midground-builder' ), 'navigate', 'app-window', __( 'A window over the page with any content. Opens from a link, after a while, when scrolled or when leaving.', 'midground-builder' ) ),
			'langswitch' => array( __( 'Language switcher', 'midground-builder' ), 'navigate', 'languages', __( 'Links to this page in the site’s other languages (with WPML or Polylang).', 'midground-builder' ) ),
			'depth-group' => array( __( 'Depth group', 'midground-builder' ), 'motion', 'layers', __( 'Stacked layers at different depths. Give each layer a depth; the parallax follows by itself.', 'midground-builder' ) ),
			'layer' => array( __( 'Layer', 'midground-builder' ), 'motion', 'square-stack', '', true ),
			'motion' => array( __( 'Scroll motion', 'midground-builder' ), 'motion', 'move-3d', __( 'A box whose contents move from a start state to an end state as you scroll.', 'midground-builder' ) ),
			'scene' => array( __( 'Pinned scene', 'midground-builder' ), 'motion', 'clapperboard', __( 'Holds its content on screen while you scroll, so elements inside can play a sequence.', 'midground-builder' ) ),
			'hscroll' => array( __( 'Horizontal sequence', 'midground-builder' ), 'motion', 'arrow-right-left', __( 'Panels that move sideways as you scroll down. On phones they become a swipeable row.', 'midground-builder' ) ),
			'model3d' => array( __( '3D model', 'midground-builder' ), 'motion', 'rotate-3d', __( 'Interactive 3D model (GLB). Shows the poster image until it is needed, and whenever 3D is not available.', 'midground-builder' ) ),
			'slider' => array( __( 'Slider', 'midground-builder' ), 'blocks', 'gallery-horizontal', __( 'Slides side by side that visitors swipe or step through. Each slide can hold anything: an image, text, a whole section.', 'midground-builder' ) ),
			'countdown' => array( __( 'Countdown', 'midground-builder' ), 'blocks', 'timer', __( 'Days, hours, minutes and seconds until a date – or a fixed time from each visitor’s first visit.', 'midground-builder' ) ),
			'marquee' => array( __( 'Logo band', 'midground-builder' ), 'blocks', 'infinity', __( 'Logos (or any images) gliding past in an endless band.', 'midground-builder' ) ),
			'textband' => array( __( 'Moving text band', 'midground-builder' ), 'motion', 'type-outline', __( 'A line of big text that slides sideways as the page scrolls.', 'midground-builder' ) ),
			'component' => array( __( 'Component', 'midground-builder' ), 'utility', 'component', __( 'A reusable component. Change it once, update it everywhere.', 'midground-builder' ), true ),
		);
		$out  = array();
		foreach ( $list as $type => $e ) {
			$out[ $type ] = array(
				'type'        => $type,
				'label'       => $e[0],
				'category'    => $e[1],
				'icon'        => $e[2],
				'description' => $e[3],
				'hidden'      => ! empty( $e[4] ),
			);
		}
		return $out;
	}

	/**
	 * Pro's effects: name => label, group.
	 *
	 * @return array<string, array{label: string, group: string}>
	 */
	public static function effects(): array {
		$list = array(
			'tilt-in' => array( __( 'Tilt up', 'midground-builder' ), 'enter' ),
			'swing-in' => array( __( 'Swing open', 'midground-builder' ), 'enter' ),
			'wipe-up' => array( __( 'Wipe reveal', 'midground-builder' ), 'enter' ),
			'float-up' => array( __( 'Float up', 'midground-builder' ), 'through' ),
			'glide-x' => array( __( 'Glide sideways', 'midground-builder' ), 'through' ),
			'turn' => array( __( 'Turn', 'midground-builder' ), 'through' ),
			'orbit' => array( __( 'Orbit in 3D', 'midground-builder' ), 'through' ),
			'grow' => array( __( 'Grow', 'midground-builder' ), 'through' ),
			'spotlight' => array( __( 'Spotlight (fade through)', 'midground-builder' ), 'through' ),
			'fade-out' => array( __( 'Fade out', 'midground-builder' ), 'exit' ),
			'lift-out' => array( __( 'Lift away', 'midground-builder' ), 'exit' ),
			'reveal-words' => array( __( 'Text: words rise in', 'midground-builder' ), 'text' ),
			'reveal-letters' => array( __( 'Text: letters rise in', 'midground-builder' ), 'text' ),
			'reveal-focus' => array( __( 'Text: words come into focus', 'midground-builder' ), 'text' ),
			'hover-tilt' => array( __( 'Hover: 3D tilt', 'midground-builder' ), 'hover' ),
			'hover-magnetic' => array( __( 'Hover: magnetic', 'midground-builder' ), 'hover' ),
			'tilt' => array( __( 'Tilt towards pointer', 'midground-builder' ), 'pointer' ),
			'magnet' => array( __( 'Drift with pointer', 'midground-builder' ), 'pointer' ),
		);
		$out  = array();
		foreach ( $list as $name => $e ) {
			$out[ $name ] = array(
				'name'  => $name,
				'label' => $e[0],
				'group' => $e[1],
			);
		}
		return $out;
	}
}
