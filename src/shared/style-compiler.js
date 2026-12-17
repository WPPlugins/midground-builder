/**
 * Style compiler. JavaScript twin of includes/Style/Style_Compiler.php,
 * verified against the same fixtures (tests/fixtures/style-compiler.json).
 */
import * as Css from './css-values.js';

export const BUCKETS = [ 'base', 'tablet', 'mobile' ];
export const TYPE_PRESETS = [ 'display', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'lead', 'body', 'small', 'eyebrow' ];

/**
 * Format numbers the way PHP does (max 4 decimals, trailing zeros trimmed).
 *
 * @param {*} v Value.
 */
export function fmt( v ) {
	if ( typeof v === 'number' ) {
		if ( Number.isInteger( v ) ) {
			return String( v );
		}
		// Truncate (not round) to 4 decimals: identical in PHP and JS for IEEE doubles.
		const t = Math.trunc( v * 10000 ) / 10000;
		return t.toFixed( 4 ).replace( /0+$/, '' ).replace( /\.$/, '' );
	}
	return String( v );
}

export function keySpec( spec, key, def ) {
	if ( spec.keys[ key ] ) {
		return spec.keys[ key ];
	}
	if ( def && def.styleVars && def.styleVars[ key ] ) {
		return def.styleVars[ key ];
	}
	return null;
}

function media( value ) {
	if ( typeof value === 'number' ) {
		value = { id: value };
	}
	if ( ! value || typeof value !== 'object' ) {
		return null;
	}
	const out = {};
	if ( value.id ) {
		out.id = Math.abs( parseInt( value.id, 10 ) ) || undefined;
	}
	if ( value.url && /^https?:\/\//i.test( value.url ) ) {
		out.url = String( value.url );
	}
	if ( ! out.id && ! out.url ) {
		return null;
	}
	return out;
}

/**
 * Validate one style value.
 *
 * @param {*}      value Value.
 * @param {Object} spec  Key spec.
 */
export function validateStyle( value, spec ) {
	switch ( spec.kind ) {
		case 'preset':
			return typeof value === 'string' && TYPE_PRESETS.includes( value ) ? value : null;
		case 'image':
			return media( value );
		case 'gradient': {
			if ( ! value || typeof value !== 'object' ) {
				return null;
			}
			const from = Css.color( String( value.from || '' ) );
			const to = Css.color( String( value.to || '' ) );
			if ( ! from || ! to ) {
				return null;
			}
			const angle = Css.number( value.angle ?? 180, { min: 0, max: 360 } );
			return { angle: Math.trunc( angle ?? 180 ), from, to };
		}
		case 'bool':
			return !! value;
		case 'length':
			if ( value === null || value === undefined || typeof value === 'boolean' || typeof value === 'object' ) {
				return null;
			}
			return Css.length( String( value ), { allowAuto: ! spec.noAuto, unitless: !! spec.unitless } );
		default:
			return Css.validate( value, spec.kind, spec );
	}
}

/**
 * Sanitize a node style object.
 *
 * @param {Object} raw  Raw style.
 * @param {Object} spec Style spec.
 * @param {Object} def  Element definition (editor export).
 */
export function sanitizeStyle( raw, spec, def ) {
	const out = {};
	if ( ! raw || typeof raw !== 'object' ) {
		return out;
	}
	for ( const bucket of BUCKETS ) {
		const values = raw[ bucket ];
		if ( ! values || typeof values !== 'object' ) {
			continue;
		}
		const clean = {};
		for ( const [ key, value ] of Object.entries( values ) ) {
			const ks = keySpec( spec, key, def );
			if ( ! ks ) {
				continue;
			}
			const v = validateStyle( value, ks );
			if ( v !== null && v !== undefined ) {
				clean[ key ] = v;
			}
		}
		if ( Object.keys( clean ).length ) {
			out[ bucket ] = clean;
		}
	}
	return out;
}

function declarations( key, value, spec ) {
	if ( spec.kind === 'preset' ) {
		const p = value;
		return [
			`font-family:var(--mg-t-${ p }-family)`,
			`font-size:var(--mg-t-${ p }-size)`,
			`font-weight:var(--mg-t-${ p }-weight)`,
			`line-height:var(--mg-t-${ p }-lh)`,
			`letter-spacing:var(--mg-t-${ p }-ls)`,
		];
	}
	let v = fmt( value );
	if ( spec.format ) {
		v = spec.format.split( '{v}' ).join( v );
	}
	const prop = spec.var || spec.prop;
	return [ `${ prop }:${ v }` ];
}

/** Selector suffix a style key applies to (element style targets). */
export function styleTarget( key, ks, def ) {
	return target( key, ks, def );
}

function target( key, ks, def ) {
	const targets = ( def && def.styleTargets ) || {};
	if ( targets[ key ] !== undefined ) {
		return String( targets[ key ] );
	}
	if ( targets[ '@' + ( ks.group || '' ) ] !== undefined ) {
		return String( targets[ '@' + ks.group ] );
	}
	return '';
}

function cssUrl( url ) {
	if ( ! url || ! /^https?:\/\//i.test( url ) ) {
		return null;
	}
	return 'url("' + String( url ).replace( /["\\\n\r]/g, '' ) + '")';
}

/**
 * Compile one node's CSS (without children).
 *
 * @param {Object} node Node.
 * @param {Object} def  Definition.
 * @param {Object} spec Style spec.
 * @param {Object} opts scope (selector prefix), editor (bool), imageUrl (fn).
 */
export function compileNode( node, def, spec, opts = {} ) {
	const style = node.style || {};
	const base = ( opts.scope || '' ) + '.mg-' + node.id;
	let css = '';
	let merged = {};

	for ( const bucket of BUCKETS ) {
		const values = style[ bucket ] || {};
		merged = { ...merged, ...values };
		const rules = new Map();
		let bgChanged = false;

		const ordered = [];
		for ( const [ key, ks ] of Object.entries( spec.keys ) ) {
			if ( Object.prototype.hasOwnProperty.call( values, key ) ) {
				ordered.push( [ key, ks ] );
			}
		}
		for ( const [ key, ks ] of Object.entries( ( def && def.styleVars ) || {} ) ) {
			if ( Object.prototype.hasOwnProperty.call( values, key ) ) {
				ordered.push( [ key, ks ] );
			}
		}

		for ( const [ key, ks ] of ordered ) {
			if ( key === 'bgImage' || key === 'bgGradient' || key === 'bgOverlay' || key === 'bgOverlayOpacity' ) {
				bgChanged = true;
				continue;
			}
			// "sel": a descendant selector (for example links inside the element).
			const suffix = target( key, ks, def ) + ( ks.sel || '' );
			let selector = base + suffix;
			if ( ks.state === 'hover' ) {
				selector = base + suffix + ':hover,' + base + suffix + ':focus-visible';
			}
			if ( ! rules.has( selector ) ) {
				rules.set( selector, [] );
			}
			rules.get( selector ).push( ...declarations( key, values[ key ], ks ) );
		}

		if ( bgChanged ) {
			const layers = [];
			let overlay = null;
			if ( merged.bgOverlay ) {
				// Overlay opacity mixes the colour with transparency (the colour may be a design token).
				const op = merged.bgOverlayOpacity;
				overlay = op !== undefined && op < 100 ? `color-mix(in srgb,${ merged.bgOverlay } ${ op }%,transparent)` : merged.bgOverlay;
				layers.push( `linear-gradient(${ overlay },${ overlay })` );
			}
			if ( merged.bgGradient ) {
				const g = merged.bgGradient;
				layers.push( `linear-gradient(${ Math.trunc( g.angle ) }deg,${ g.from },${ g.to })` );
			}
			if ( merged.bgImage ) {
				const url = cssUrl( opts.imageUrl ? opts.imageUrl( merged.bgImage ) : merged.bgImage.url );
				if ( url ) {
					layers.push( url );
				}
			}
			const selector = base + target( 'bgImage', spec.keys.bgImage, def );
			if ( ! rules.has( selector ) ) {
				rules.set( selector, [] );
			}
			rules.get( selector ).push( 'background-image:' + ( layers.length ? layers.join( ',' ) : 'none' ) );
			if ( overlay ) {
				// Background videos draw the overlay on top of the video with this.
				rules.get( selector ).push( '--mg-overlay:' + overlay );
			}
		}

		if ( ! rules.size ) {
			continue;
		}
		let block = '';
		for ( const [ selector, decls ] of rules ) {
			block += selector + '{' + decls.join( ';' ) + '}';
		}
		css += bucket === 'base' ? block : '@media ' + spec.breakpoints[ bucket ] + '{' + block + '}';
	}

	if ( Array.isArray( node.hideOn ) ) {
		for ( const device of node.hideOn ) {
			const mq = spec.visibility[ device ];
			if ( ! mq ) {
				continue;
			}
			css += opts.editor
				? `@media ${ mq }{${ base }{opacity:.32!important;outline:1px dashed #c2401f;outline-offset:-1px}}`
				: `@media ${ mq }{${ base }{display:none!important}}`;
		}
	}
	return css;
}

/**
 * Compile CSS for a list of nodes (depth first), including component
 * instance style overrides (scoped to the instance).
 *
 * @param {Array}  nodes Nodes.
 * @param {Object} defs  Element definitions keyed by type.
 * @param {Object} spec  Style spec.
 * @param {Object} opts  Options passed to compileNode.
 */
export function compileNodes( nodes, defs, spec, opts = {} ) {
	let css = '';
	const walk = ( list ) => {
		for ( const node of list || [] ) {
			if ( ! node || node.hidden ) {
				continue;
			}
			css += compileNode( node, defs[ node.type ], spec, opts );
			// Overrides for the inner nodes of another document, scoped to the element showing it.
			if ( node.overrides && typeof node.overrides === 'object' ) {
				for ( const [ innerId, ov ] of Object.entries( node.overrides ) ) {
					if ( ov && ov.style ) {
						css += compileNode( { id: innerId, style: ov.style }, null, spec, { ...opts, scope: '.mg-' + node.id + ' ' } );
					}
				}
			}
			if ( node.children ) {
				walk( node.children );
			}
		}
	};
	walk( nodes );
	return css;
}
