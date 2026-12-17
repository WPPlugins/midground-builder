/**
 * :root custom properties from global design values (mirrors Style\Globals::css()).
 */
const num = ( n ) => String( Math.round( n * 10000 ) / 10000 );

export function fluid( min, max ) {
	if ( Math.abs( max - min ) < 0.001 ) {
		return num( min ) + 'rem';
	}
	const lo = Math.min( min, max );
	const hi = Math.max( min, max );
	return `clamp(${ num( lo ) }rem, calc(${ num( min ) }rem + ${ num( max - min ) } * ((100vw - 22.5rem) / 57.5)), ${ num( hi ) }rem)`;
}

export function globalsCss( g ) {
	if ( ! g ) {
		return '';
	}
	const lines = [];
	for ( const c of g.colors || [] ) {
		lines.push( `--mg-c-${ c.slug }:${ c.value }` );
	}
	for ( const [ k, v ] of Object.entries( g.fonts || {} ) ) {
		lines.push( `--mg-font-${ k }:${ v }` );
	}
	for ( const [ k, t ] of Object.entries( g.type || {} ) ) {
		lines.push( `--mg-t-${ k }-family:var(--mg-font-${ t.family })` );
		lines.push( `--mg-t-${ k }-size:${ fluid( Number( t.min ), Number( t.max ) ) }` );
		lines.push( `--mg-t-${ k }-weight:${ t.weight }` );
		lines.push( `--mg-t-${ k }-lh:${ t.lh }` );
		lines.push( `--mg-t-${ k }-ls:${ t.ls }` );
	}
	for ( const [ k, v ] of Object.entries( g.space || {} ) ) {
		lines.push( `--mg-s-${ k }:${ v }` );
	}
	for ( const [ k, v ] of Object.entries( g.radius || {} ) ) {
		lines.push( `--mg-r-${ k }:${ v }` );
	}
	for ( const [ k, v ] of Object.entries( g.shadows || {} ) ) {
		lines.push( `--mg-shadow-${ k }:${ v }` );
	}
	for ( const [ k, v ] of Object.entries( g.layout || {} ) ) {
		lines.push( `--mg-${ k }:${ v }` );
	}
	return ':root{' + lines.join( ';' ) + '}';
}
