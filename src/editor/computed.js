/**
 * Effective values of style keys, read from the element in the canvas.
 *
 * Shown greyed in empty fields so people see what applies now (from the theme,
 * design values, element defaults or a wider screen size) before they change it.
 */
import { styleTarget } from '../shared/style-compiler.js';

const SKIP = new Set( [ 'typo', 'bgImage', 'bgGradient', 'bgOverlay', 'bgOverlayOpacity', 'gridColumns', 'gridMinColumn', 'gridColumnSpan', 'gridRowSpan' ] );

function hex2( n ) {
	return Math.max( 0, Math.min( 255, Math.round( n ) ) ).toString( 16 ).padStart( 2, '0' );
}

/**
 * rgb()/rgba() to #rrggbb, keeping transparency as rgba().
 *
 * @param {string} v Computed color.
 */
export function colorText( v ) {
	const m = /^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:[,\s/]+([\d.]+%?))?\s*\)$/.exec( v || '' );
	if ( ! m ) {
		return v || '';
	}
	let a = m[ 4 ] === undefined ? 1 : parseFloat( m[ 4 ] ) / ( String( m[ 4 ] ).endsWith( '%' ) ? 100 : 1 );
	if ( a === 0 ) {
		return 'transparent';
	}
	a = Math.round( a * 100 ) / 100;
	const hex = '#' + hex2( m[ 1 ] ) + hex2( m[ 2 ] ) + hex2( m[ 3 ] );
	return a < 1 ? `rgba(${ Math.round( m[ 1 ] ) }, ${ Math.round( m[ 2 ] ) }, ${ Math.round( m[ 3 ] ) }, ${ a })` : hex;
}

function roundPx( v ) {
	return String( v ).replace( /(-?\d*\.?\d+)px/g, ( _, n ) => ( Math.round( parseFloat( n ) * 10 ) / 10 ) + 'px' );
}

/**
 * Read computed values for style keys of a node.
 *
 * @param {Object}   canvas Canvas controller.
 * @param {Object}   node   Node.
 * @param {string[]} keys   Style keys.
 * @param {Object}   def    Element definition (editor export).
 * @param {Object}   spec   Style spec.
 * @return {Object} key => display string.
 */
/**
 * The element (and pseudo-element) a style key is applied to inside a node.
 *
 * @param {HTMLElement} el  Node element in the canvas.
 * @param {string}      k   Style key.
 * @param {Object}      ks  Key spec.
 * @param {Object}      def Element definition.
 * @return {{target: ?HTMLElement, pseudo: ?string}} Target.
 */
export function keyTarget( el, k, ks, def ) {
	const suffix = styleTarget( k, ks, def ) + ( ks.sel || '' );
	let target = el;
	let pseudo = null;
	const pm = /::?(before|after)$/.exec( suffix );
	const rest = pm ? suffix.slice( 0, pm.index ) : suffix;
	if ( pm ) {
		pseudo = '::' + pm[ 1 ];
	}
	if ( rest.trim() || rest.startsWith( '.' ) || rest.startsWith( ':' ) ) {
		try {
			target = el.querySelector( ':scope' + rest ) || ( el.matches( '*' + rest.trim() ) ? el : null );
		} catch ( e ) {
			target = null;
		}
	}
	return { target, pseudo };
}

export function readComputed( canvas, node, keys, def, spec ) {
	const el = canvas && canvas.els && canvas.els.get( node.id );
	if ( ! el || ! el.isConnected ) {
		return {};
	}
	const win = el.ownerDocument.defaultView;
	const out = {};
	for ( const k of keys ) {
		const ks = spec.keys[ k ] || ( def.styleVars || {} )[ k ];
		if ( ! ks || ! ks.prop || SKIP.has( k ) || ks.state || ks.format ) {
			continue;
		}
		const { target, pseudo } = keyTarget( el, k, ks, def );
		if ( ! target ) {
			continue;
		}
		const cs = win.getComputedStyle( target, pseudo );
		let v = cs.getPropertyValue( ks.prop ).trim();
		if ( ! v ) {
			continue;
		}
		switch ( ks.kind ) {
			case 'color':
				v = colorText( v );
				break;
			case 'font':
				v = v.split( ',' )[ 0 ].replace( /["']/g, '' ).trim();
				break;
			case 'length':
				if ( k === 'lineHeight' ) {
					const fs = parseFloat( cs.fontSize );
					v = v === 'normal' ? 'normal' : String( Math.round( ( parseFloat( v ) / fs ) * 100 ) / 100 );
				} else if ( k === 'letterSpacing' && v === 'normal' ) {
					v = '0px';
				} else {
					v = roundPx( v );
				}
				break;
			default:
				v = roundPx( v );
		}
		out[ k ] = v;
	}
	return out;
}
