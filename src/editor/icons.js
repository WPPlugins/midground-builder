/**
 * Icons: interface icons are bundled; the full content icon set is fetched
 * once (for element tiles and the icon picker).
 */
import { useEffect, useState } from '@wordpress/element';
import UI from './ui-icons.json';

let full = null;
let loading = null;
const waiters = new Set();

export function loadIcons() {
	if ( full || loading ) {
		return loading;
	}
	loading = window
		.fetch( window.MidgroundEditorConfig.iconsUrl, { credentials: 'same-origin' } )
		.then( ( r ) => r.json() )
		.then( ( data ) => {
			full = data;
			waiters.forEach( ( fn ) => fn() );
			waiters.clear();
			return data;
		} )
		.catch( () => {
			full = {};
			return full;
		} );
	return loading;
}

export function iconInner( name ) {
	return UI[ name ] || ( full && full[ name ] ) || null;
}

export function allIconNames() {
	return full ? Object.keys( full ) : Object.keys( UI );
}

export function uiIconSvg( name ) {
	const inner = UI[ name ] || '';
	return `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${ inner }</svg>`;
}

export function useIconsLoaded() {
	const [ , set ] = useState( 0 );
	useEffect( () => {
		if ( full ) {
			return;
		}
		const fn = () => set( ( n ) => n + 1 );
		waiters.add( fn );
		loadIcons();
		return () => waiters.delete( fn );
	}, [] );
	return !! full;
}

/**
 * Icon component. Icon markup comes from the bundled Lucide set only.
 *
 * @param {Object} props name, size, className.
 */
export function Icon( { name, size = 16, className = '' } ) {
	useIconsLoaded();
	const inner = iconInner( name ) || iconInner( 'square-dashed' ) || '';
	return (
		<svg
			className={ 'mg-i ' + className }
			viewBox="0 0 24 24"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.8"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			dangerouslySetInnerHTML={ { __html: inner } }
		/>
	);
}
