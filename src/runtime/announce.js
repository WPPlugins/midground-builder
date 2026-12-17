/**
 * Closable announcement bars: a closed bar stays closed for the days it asks for.
 */
import { readMap, writeMap } from './store.js';

const DISMISSED = 'mg-dismissed';

/**
 * @param {ParentNode} root Scope.
 */
export function initAnnouncements( root ) {
	root.querySelectorAll( '[data-mg-announce]:not([data-mg-ready])' ).forEach( ( bar ) => {
		bar.setAttribute( 'data-mg-ready', '' );
		const btn = bar.querySelector( '.mg-announcement__close' );
		if ( ! btn ) {
			return;
		}
		btn.addEventListener( 'click', () => {
			if ( document.body.classList.contains( 'mg-canvas' ) ) {
				return;
			}
			const m = readMap( window.localStorage, DISMISSED );
			const now = Date.now();
			// Forget expired entries while here.
			Object.keys( m ).forEach( ( k ) => m[ k ] < now && delete m[ k ] );
			m[ bar.getAttribute( 'data-mg-announce' ) ] = now + Number( bar.getAttribute( 'data-mg-days' ) || 30 ) * 86400000;
			writeMap( window.localStorage, DISMISSED, m );
			bar.hidden = true;
		} );
	} );
}
