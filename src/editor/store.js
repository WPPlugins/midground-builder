/**
 * Editor state: a small store with undo/redo history.
 *
 * History entries are whole-document snapshots. Because every change is an
 * immutable update with structural sharing, a snapshot costs only the changed
 * path. Rapid changes with the same `coalesce` key (typing, dragging a
 * slider) merge into one history step.
 */
import { useEffect, useState, useRef } from '@wordpress/element';

const HISTORY_LIMIT = 150;
const COALESCE_MS = 900;

export function createStore( initial ) {
	let state = initial;
	const listeners = new Set();
	const history = { past: [], future: [], lastKey: null, lastTime: 0 };

	const notify = () => listeners.forEach( ( fn ) => fn( state ) );

	const store = {
		get: () => state,

		set( partial ) {
			const next = typeof partial === 'function' ? partial( state ) : partial;
			state = { ...state, ...next };
			notify();
		},

		subscribe( fn ) {
			listeners.add( fn );
			return () => listeners.delete( fn );
		},

		/**
		 * Change the document.
		 *
		 * @param {Function} fn   (doc) => nextDoc.
		 * @param {Object}   meta coalesce (string), selection (array), skipRender (ids), label.
		 */
		change( fn, meta = {} ) {
			const prev = state.doc;
			const next = fn( prev );
			if ( ! next || next === prev ) {
				return false;
			}
			const now = Date.now();
			const merge = meta.coalesce && meta.coalesce === history.lastKey && now - history.lastTime < COALESCE_MS;
			if ( ! merge ) {
				history.past.push( { doc: prev, selection: state.selection } );
				if ( history.past.length > HISTORY_LIMIT ) {
					history.past.shift();
				}
			}
			history.future = [];
			history.lastKey = meta.coalesce || null;
			history.lastTime = now;
			state = {
				...state,
				doc: next,
				selection: meta.selection !== undefined ? meta.selection : state.selection,
				dirty: true,
				skipRender: meta.skipRender || null,
				revision: ( state.revision || 0 ) + 1,
				canUndo: true,
				canRedo: false,
			};
			notify();
			return true;
		},

		undo() {
			const entry = history.past.pop();
			if ( ! entry ) {
				return;
			}
			history.future.push( { doc: state.doc, selection: state.selection } );
			history.lastKey = null;
			state = { ...state, doc: entry.doc, selection: entry.selection, dirty: true, skipRender: null, revision: state.revision + 1, canUndo: history.past.length > 0, canRedo: true };
			notify();
		},

		redo() {
			const entry = history.future.pop();
			if ( ! entry ) {
				return;
			}
			history.past.push( { doc: state.doc, selection: state.selection } );
			history.lastKey = null;
			state = { ...state, doc: entry.doc, selection: entry.selection, dirty: true, skipRender: null, revision: state.revision + 1, canUndo: true, canRedo: history.future.length > 0 };
			notify();
		},

		/** Break coalescing so the next change starts a new history step. */
		seal() {
			history.lastKey = null;
		},

		/** Replace the document without history (load, restore). */
		reset( doc, extra = {} ) {
			history.past = [];
			history.future = [];
			history.lastKey = null;
			state = { ...state, doc, selection: [], skipRender: null, revision: ( state.revision || 0 ) + 1, canUndo: false, canRedo: false, ...extra };
			notify();
		},
	};
	return store;
}

let current = null;
export const setStore = ( s ) => {
	current = s;
};
export const getStore = () => current;

function shallowEqual( a, b ) {
	if ( a === b ) {
		return true;
	}
	if ( ! a || ! b || typeof a !== 'object' || typeof b !== 'object' ) {
		return false;
	}
	const ka = Object.keys( a );
	if ( ka.length !== Object.keys( b ).length ) {
		return false;
	}
	return ka.every( ( k ) => a[ k ] === b[ k ] );
}

/**
 * Subscribe a component to a slice of state.
 *
 * @param {Function} selector (state) => value.
 */
export function useStore( selector ) {
	const store = current;
	const [ value, setValue ] = useState( () => selector( store.get() ) );
	const ref = useRef( { selector, value } );
	ref.current.selector = selector;
	useEffect( () => {
		const check = () => {
			const next = ref.current.selector( store.get() );
			if ( ! shallowEqual( next, ref.current.value ) ) {
				ref.current.value = next;
				setValue( next );
			}
		};
		check();
		return store.subscribe( check );
	}, [ store ] );
	ref.current.value = value;
	return value;
}
