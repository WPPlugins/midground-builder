/**
 * Small maps kept in localStorage or sessionStorage (what a visitor closed or saw).
 * Storage can be off or full; then nothing is remembered.
 */

export function readMap( store, key ) {
	try {
		return JSON.parse( store.getItem( key ) || '{}' ) || {};
	} catch ( e ) {
		return {};
	}
}

export function writeMap( store, key, map ) {
	try {
		store.setItem( key, JSON.stringify( map ) );
	} catch ( e ) {}
}
