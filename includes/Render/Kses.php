<?php
/**
 * The HTML a rendered Midground document may contain, for wp_kses(): post HTML, plus the
 * media, form, dialog and SVG markup Midground's elements write, and the ARIA and data
 * attributes its runtime reads. Rendered documents are passed through it before they are
 * returned from the block and shortcode callbacks.
 *
 * @package Midground
 */

namespace Midground\Render;

use Midground\Model\Props;

defined( 'ABSPATH' ) || exit;

/**
 * Allowed HTML for rendered documents.
 */
final class Kses {

	/**
	 * Cached list.
	 *
	 * @var array|null
	 */
	private static ?array $tags = null;

	/**
	 * Attributes every allowed tag may carry.
	 */
	private const COMMON = array(
		'class', 'id', 'style', 'title', 'role', 'hidden', 'tabindex', 'inert', 'lang', 'dir', 'translate', 'draggable',
		'aria-atomic', 'aria-autocomplete', 'aria-busy', 'aria-checked', 'aria-controls', 'aria-current', 'aria-describedby',
		'aria-details', 'aria-disabled', 'aria-errormessage', 'aria-expanded', 'aria-haspopup', 'aria-hidden', 'aria-invalid',
		'aria-keyshortcuts', 'aria-label', 'aria-labelledby', 'aria-level', 'aria-live', 'aria-modal', 'aria-multiselectable',
		'aria-orientation', 'aria-owns', 'aria-placeholder', 'aria-posinset', 'aria-pressed', 'aria-readonly', 'aria-relevant',
		'aria-required', 'aria-roledescription', 'aria-selected', 'aria-setsize', 'aria-sort', 'aria-valuemax', 'aria-valuemin',
		'aria-valuenow', 'aria-valuetext', 'itemscope', 'itemtype', 'itemprop', 'itemid', 'data-*',
	);

	/**
	 * Tags and their own attributes (on top of the common ones).
	 */
	private const TAGS = array(
		// Sections and text.
		'main'           => array(),
		'search'         => array(),
		'hgroup'         => array(),
		'span'           => array(),
		'div'            => array(),
		'p'              => array(),
		'ol'             => array( 'start', 'reversed', 'type' ),
		'li'             => array( 'value' ),
		'a'              => array( 'href', 'target', 'rel', 'download', 'hreflang', 'type', 'referrerpolicy' ),
		'time'           => array( 'datetime' ),
		'data'           => array( 'value' ),
		'meter'          => array( 'value', 'min', 'max', 'low', 'high', 'optimum' ),
		'progress'       => array( 'value', 'max' ),
		'h1'             => array(),
		'h2'             => array(),
		'h3'             => array(),
		'h4'             => array(),
		'h5'             => array(),
		'h6'             => array(),
		// Media.
		'img'            => array( 'src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding', 'fetchpriority', 'crossorigin', 'referrerpolicy', 'usemap' ),
		'picture'        => array(),
		'source'         => array( 'src', 'srcset', 'sizes', 'media', 'type', 'width', 'height' ),
		'video'          => array( 'src', 'poster', 'width', 'height', 'preload', 'controls', 'controlslist', 'autoplay', 'muted', 'loop', 'playsinline', 'crossorigin', 'disablepictureinpicture', 'disableremoteplayback' ),
		'audio'          => array( 'src', 'preload', 'controls', 'controlslist', 'autoplay', 'muted', 'loop', 'crossorigin' ),
		'track'          => array( 'src', 'kind', 'srclang', 'label', 'default' ),
		'iframe'         => array( 'src', 'width', 'height', 'name', 'allow', 'allowfullscreen', 'frameborder', 'loading', 'referrerpolicy', 'sandbox' ),
		'canvas'         => array( 'width', 'height' ),
		'figure'         => array(),
		'figcaption'     => array(),
		'noscript'       => array(),
		// Forms (search, newsletter, booking and other forms).
		'form'           => array( 'action', 'method', 'name', 'target', 'enctype', 'autocomplete', 'novalidate', 'accept-charset' ),
		'input'          => array( 'type', 'name', 'value', 'placeholder', 'checked', 'disabled', 'readonly', 'required', 'min', 'max', 'step', 'minlength', 'maxlength', 'pattern', 'size', 'multiple', 'accept', 'autocomplete', 'autofocus', 'inputmode', 'enterkeyhint', 'list', 'form', 'spellcheck', 'autocapitalize' ),
		'select'         => array( 'name', 'disabled', 'required', 'multiple', 'size', 'autocomplete', 'form' ),
		'option'         => array( 'value', 'selected', 'disabled', 'label' ),
		'optgroup'       => array( 'label', 'disabled' ),
		'textarea'       => array( 'name', 'rows', 'cols', 'placeholder', 'disabled', 'readonly', 'required', 'minlength', 'maxlength', 'autocomplete', 'spellcheck', 'wrap', 'form' ),
		'button'         => array( 'type', 'name', 'value', 'disabled', 'form', 'popovertarget', 'popovertargetaction', 'commandfor', 'command' ),
		'label'          => array( 'for' ),
		'fieldset'       => array( 'disabled', 'name', 'form' ),
		'legend'         => array(),
		'output'         => array( 'for', 'name', 'form' ),
		'datalist'       => array(),
		// Disclosure and dialogs.
		'details'        => array( 'open', 'name' ),
		'summary'        => array(),
		'dialog'         => array( 'open' ),
		// SVG (icons, shapes, dividers).
		'svg'            => array( 'xmlns', 'xmlns:xlink', 'version', 'viewbox', 'width', 'height', 'x', 'y', 'preserveaspectratio', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'focusable', 'overflow', 'shape-rendering' ),
		'g'              => array( 'fill', 'stroke', 'stroke-width', 'transform', 'opacity', 'clip-path', 'mask', 'filter' ),
		'defs'           => array(),
		'symbol'         => array( 'viewbox', 'preserveaspectratio' ),
		'use'            => array( 'href', 'xlink:href', 'x', 'y', 'width', 'height' ),
		'path'           => array( 'd', 'pathlength' ),
		'circle'         => array( 'cx', 'cy', 'r', 'pathlength' ),
		'ellipse'        => array( 'cx', 'cy', 'rx', 'ry' ),
		'line'           => array( 'x1', 'y1', 'x2', 'y2' ),
		'polyline'       => array( 'points' ),
		'polygon'        => array( 'points' ),
		'rect'           => array( 'x', 'y', 'width', 'height', 'rx', 'ry' ),
		'text'           => array( 'x', 'y', 'dx', 'dy', 'rotate', 'text-anchor', 'dominant-baseline', 'font-family', 'font-size', 'font-style', 'font-weight', 'letter-spacing', 'word-spacing', 'textlength', 'lengthadjust' ),
		'tspan'          => array( 'x', 'y', 'dx', 'dy', 'rotate', 'text-anchor', 'dominant-baseline', 'font-family', 'font-size', 'font-style', 'font-weight', 'letter-spacing', 'word-spacing', 'textlength', 'lengthadjust' ),
		'textpath'       => array( 'href', 'startoffset', 'method', 'spacing', 'side' ),
		'lineargradient' => array( 'x1', 'y1', 'x2', 'y2', 'gradientunits', 'gradienttransform', 'spreadmethod', 'href' ),
		'radialgradient' => array( 'cx', 'cy', 'r', 'fx', 'fy', 'gradientunits', 'gradienttransform', 'spreadmethod', 'href' ),
		'stop'           => array( 'offset', 'stop-color', 'stop-opacity' ),
		'clippath'       => array( 'clippathunits' ),
		'mask'           => array( 'x', 'y', 'width', 'height', 'maskunits', 'maskcontentunits' ),
		'pattern'        => array( 'x', 'y', 'width', 'height', 'patternunits', 'patterncontentunits', 'patterntransform', 'viewbox' ),
		'filter'         => array( 'x', 'y', 'width', 'height', 'filterunits', 'primitiveunits' ),
		'fegaussianblur' => array( 'in', 'stddeviation', 'result' ),
		'feturbulence'   => array( 'type', 'basefrequency', 'numoctaves', 'seed', 'stitchtiles', 'result' ),
		'fedisplacementmap' => array( 'in', 'in2', 'scale', 'xchannelselector', 'ychannelselector', 'result' ),
		'fecolormatrix'  => array( 'in', 'type', 'values', 'result' ),
		'feoffset'       => array( 'in', 'dx', 'dy', 'result' ),
		'feblend'        => array( 'in', 'in2', 'mode', 'result' ),
		'fecomposite'    => array( 'in', 'in2', 'operator', 'k1', 'k2', 'k3', 'k4', 'result' ),
		'feflood'        => array( 'flood-color', 'flood-opacity', 'result' ),
		'femerge'        => array( 'result' ),
		'femergenode'    => array( 'in' ),
	);

	/**
	 * Presentation attributes any SVG shape may carry.
	 */
	private const SVG_PAINT = array( 'fill', 'fill-rule', 'fill-opacity', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-miterlimit', 'stroke-opacity', 'clip-rule', 'opacity', 'transform', 'vector-effect', 'clip-path', 'mask', 'filter' );

	/**
	 * Allowed tags and attributes, for wp_kses().
	 */
	public static function tags(): array {
		if ( null !== self::$tags ) {
			return self::$tags;
		}
		$tags   = Props::html_tags();
		$common = array_fill_keys( self::COMMON, true );
		$svg    = array( 'path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect', 'text', 'tspan', 'use', 'g', 'svg' );
		foreach ( self::TAGS as $tag => $attrs ) {
			$own = array_fill_keys( $attrs, true );
			if ( in_array( $tag, $svg, true ) ) {
				$own += array_fill_keys( self::SVG_PAINT, true );
			}
			$tags[ $tag ] = array_merge( $tags[ $tag ] ?? array(), $own );
		}
		/**
		 * Filter the HTML a rendered document may contain (an add-on whose elements write other
		 * tags or attributes adds them here; every tag also gets the common attributes).
		 *
		 * @param array $tags Tag => allowed attributes, as for wp_kses().
		 */
		$tags = (array) apply_filters( 'midground/allowed_html', $tags );
		foreach ( $tags as $tag => $attrs ) {
			$tags[ $tag ] = array_merge( is_array( $attrs ) ? $attrs : array(), $common );
		}
		if ( did_action( 'init' ) ) {
			self::$tags = $tags;
		}
		return $tags;
	}
}
