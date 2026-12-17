/**
 * CSS value validators. JavaScript twin of includes/Core/Css.php.
 * Both are checked against tests/fixtures/css-values.json.
 */

const UNITS = 'px|rem|em|%|vh|vw|vmin|vmax|svh|lvh|dvh|svw|dvw|ch|ex|fr';
const TOKEN = /^var\(--mg-[a-z0-9-]{1,40}\)$/;
const MATH = /^(calc|clamp|min|max)\([0-9a-z%.+\-*/(), ]{1,120}\)$/;
const MATH_BAD = /\/\*|\*\/|url|expression|var\((?!--mg-)/i;
const NUM = /^-?(\d+(\.\d+)?|\.\d+)$/;
const LEN = new RegExp( '^-?(\\d+(\\.\\d+)?|\\.\\d+)(' + UNITS + ')$' );

export function isToken( value ) {
	return TOKEN.test( value );
}

function balanced( value ) {
	let depth = 0;
	for ( const ch of value ) {
		if ( ch === '(' ) {
			depth++;
		} else if ( ch === ')' ) {
			depth--;
			if ( depth < 0 ) {
				return false;
			}
		}
	}
	return depth === 0;
}

export function length( raw, opts = {} ) {
	if ( raw === null || raw === undefined || typeof raw === 'boolean' || typeof raw === 'object' ) {
		return null;
	}
	const value = String( raw ).trim().toLowerCase();
	if ( value === '' || value.length > 140 ) {
		return null;
	}
	if ( value === 'auto' || value === 'none' ) {
		return opts.allowAuto === false ? null : value;
	}
	if ( isToken( value ) ) {
		return value;
	}
	if ( LEN.test( value ) ) {
		return value;
	}
	if ( NUM.test( value ) ) {
		if ( opts.unitless ) {
			return value;
		}
		return parseFloat( value ) === 0 ? '0' : value + 'px';
	}
	if ( MATH.test( value ) && ! MATH_BAD.test( value ) && balanced( value ) ) {
		return value;
	}
	return null;
}

export function color( raw ) {
	if ( typeof raw !== 'string' ) {
		return null;
	}
	const v = raw.trim().toLowerCase();
	if ( v === '' || v.length > 80 ) {
		return null;
	}
	if ( v === 'transparent' || v === 'currentcolor' || v === 'inherit' ) {
		return v;
	}
	if ( /^#([0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/.test( v ) ) {
		return v;
	}
	if ( isToken( v ) ) {
		return v;
	}
	if ( /^(rgb|rgba|hsl|hsla|oklch|oklab)\([0-9.%, /+\-deg]{3,60}\)$/.test( v ) ) {
		return v;
	}
	if ( /^color-mix\(in (srgb|oklch|oklab), (var\(--mg-[a-z0-9-]{1,40}\)|#[0-9a-f]{3,8}|transparent)( \d{1,3}%)?, (var\(--mg-[a-z0-9-]{1,40}\)|#[0-9a-f]{3,8}|transparent)( \d{1,3}%)?\)$/.test( v ) ) {
		return v;
	}
	return null;
}

export function number( raw, opts = {} ) {
	let value = raw;
	if ( typeof value === 'string' ) {
		value = value.trim();
		if ( ! NUM.test( value ) ) {
			return null;
		}
		value = parseFloat( value );
	}
	if ( typeof value !== 'number' || ! Number.isFinite( value ) ) {
		return null;
	}
	if ( opts.min !== undefined ) {
		value = Math.max( opts.min, value );
	}
	if ( opts.max !== undefined ) {
		value = Math.min( opts.max, value );
	}
	return value;
}

export function ratio( raw ) {
	if ( typeof raw !== 'string' && typeof raw !== 'number' ) {
		return null;
	}
	const v = String( raw ).trim().toLowerCase();
	if ( v === 'auto' ) {
		return v;
	}
	const m = /^(\d{1,4}(\.\d{1,3})?)\s*(\/\s*(\d{1,4}(\.\d{1,3})?))?$/.exec( v );
	if ( ! m ) {
		return null;
	}
	if ( parseFloat( m[ 1 ] ) === 0 || ( m[ 4 ] !== undefined && parseFloat( m[ 4 ] ) === 0 ) ) {
		return null;
	}
	return m[ 4 ] !== undefined ? m[ 1 ] + '/' + m[ 4 ] : m[ 1 ];
}

export function shadow( raw ) {
	if ( typeof raw !== 'string' ) {
		return null;
	}
	const v = raw.trim().toLowerCase();
	if ( v === 'none' || isToken( v ) ) {
		return v;
	}
	const parts = v.split( /\s+(?![^(]*\))/ );
	if ( parts.length < 3 || parts.length > 6 ) {
		return null;
	}
	let inset = false;
	if ( parts[ 0 ] === 'inset' ) {
		inset = true;
		parts.shift();
	}
	const c = parts.pop();
	if ( color( c ) === null ) {
		return null;
	}
	if ( parts.length < 2 || parts.length > 4 ) {
		return null;
	}
	for ( const p of parts ) {
		if ( ! /^-?(\d+(\.\d+)?|\.\d+)(px|rem|em)?$/.test( p ) ) {
			return null;
		}
	}
	return ( inset ? 'inset ' : '' ) + parts.join( ' ' ) + ' ' + color( c );
}

export function fontFamily( raw ) {
	if ( typeof raw !== 'string' ) {
		return null;
	}
	const v = raw.trim();
	if ( isToken( v.toLowerCase() ) ) {
		return v.toLowerCase();
	}
	if ( /^[a-zA-Z0-9 ,\-"]{1,120}$/.test( v ) && ( v.split( '"' ).length - 1 ) % 2 === 0 ) {
		return v;
	}
	return null;
}

/**
 * Validate by kind. Mirrors Css::validate().
 *
 * @param {*}      value Value.
 * @param {string} kind  Kind.
 * @param {Object} opts  Options (min, max, options).
 */
export function validate( value, kind, opts = {} ) {
	if ( typeof value === 'boolean' || value === null || value === undefined || typeof value === 'object' ) {
		return null;
	}
	switch ( kind ) {
		case 'length':
			return length( String( value ), opts );
		case 'color':
			return color( String( value ) );
		case 'number':
			return number( value, opts );
		case 'integer': {
			const n = number( value, opts );
			return n === null ? null : Math.round( n );
		}
		case 'ratio':
			return ratio( String( value ) );
		case 'keyword':
			return ( opts.options || [] ).includes( String( value ) ) ? String( value ) : null;
		case 'shadow':
			return shadow( String( value ) );
		case 'font':
			return fontFamily( String( value ) );
		default:
			return null;
	}
}
