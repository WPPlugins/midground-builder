/**
 * Midground editor entry.
 */
import { createRoot, render } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { createStore, setStore } from './store.js';
import { Canvas } from './canvas.js';
import { DragDrop } from './dnd.js';
import { App } from './components/App.jsx';
import { api, errorMessage } from './api.js';
import { loadIcons } from './icons.js';
import * as A from './actions.js';
import { registerExtensions } from './extensions.jsx';
import * as UI from './components/ui.jsx';
import * as Controls from './components/controls.jsx';
import { Icon } from './icons.js';
import { useStore } from './store.js';
import * as Ops from '../shared/doc-ops.js';

const config = window.MidgroundEditorConfig;

function isTyping( e ) {
	const t = e.target;
	if ( ! t ) {
		return false;
	}
	const tag = ( t.tagName || '' ).toLowerCase();
	return tag === 'input' || tag === 'textarea' || tag === 'select' || t.isContentEditable;
}

function handleKey( e, store ) {
	// Keys already handled by a focused widget (layers tree, dialogs, menus).
	if ( e.defaultPrevented ) {
		return;
	}
	const mod = e.ctrlKey || e.metaKey;
	const key = e.key.toLowerCase();
	const s = store.get();
	if ( s.readOnly ) {
		return;
	}
	if ( mod && key === 's' ) {
		e.preventDefault();
		const published = [ 'publish', 'private', 'future' ].includes( s.post.status );
		A.save( published ? 'publish' : 'draft' ).catch( () => {} );
		return;
	}
	if ( isTyping( e ) ) {
		return;
	}
	if ( mod && key === 'z' && ! e.shiftKey ) {
		e.preventDefault();
		store.undo();
		return;
	}
	if ( ( mod && key === 'z' && e.shiftKey ) || ( mod && key === 'y' ) ) {
		e.preventDefault();
		store.redo();
		return;
	}
	const id = s.selection[ 0 ];
	if ( mod && key === 'v' ) {
		e.preventDefault();
		A.pasteElement();
		return;
	}
	if ( e.key === '?' ) {
		e.preventDefault();
		window.MidgroundEditor.showShortcuts();
		return;
	}
	if ( ! mod && ! e.altKey && [ '1', '2', '3' ].includes( e.key ) ) {
		store.set( { device: { 1: 'desktop', 2: 'tablet', 3: 'mobile' }[ e.key ] } );
		return;
	}
	if ( ! id ) {
		return;
	}
	// Extensions' shortcuts for the selected element.
	for ( const fn of window.MidgroundEditor.keys ) {
		if ( fn( e, { mod, key, id } ) ) {
			e.preventDefault();
			return;
		}
	}
	if ( mod && key === 'd' ) {
		e.preventDefault();
		A.duplicateElement( id );
	} else if ( mod && key === 'c' ) {
		e.preventDefault();
		A.copyElement( id );
	} else if ( mod && key === 'x' ) {
		e.preventDefault();
		A.cutElement( id );
	} else if ( e.key === 'Delete' || e.key === 'Backspace' ) {
		e.preventDefault();
		A.removeElement( id );
	} else if ( e.key === 'Escape' ) {
		e.preventDefault();
		const before = store.get().selection[ 0 ];
		A.selectParent();
		if ( store.get().selection[ 0 ] === before ) {
			A.select( null );
		}
	} else if ( e.altKey && e.key === 'ArrowUp' ) {
		e.preventDefault();
		A.nudge( id, -1 );
	} else if ( e.altKey && e.key === 'ArrowDown' ) {
		e.preventDefault();
		A.nudge( id, 1 );
	}
}

async function boot() {
	const mount = document.getElementById( 'midground-editor' );
	let data;
	try {
		data = await api.getDocument( config.post.id );
	} catch ( err ) {
		mount.innerHTML = '';
		const p = document.createElement( 'p' );
		p.className = 'mg-boot-error';
		p.textContent = __( 'The editor could not load this page: ', 'midground-builder' ) + errorMessage( err );
		mount.appendChild( p );
		return;
	}
	loadIcons();

	const backup = A.readLocalBackup( config.post.id );
	const narrowMq = window.matchMedia( '(max-width: 959px)' );
	const store = createStore( {
		doc: data.doc,
		post: data.post,
		title: data.post.title,
		selection: [],
		device: narrowMq.matches ? 'mobile' : 'desktop',
		leftTab: narrowMq.matches ? null : config.contentOnly ? 'layers' : 'add',
		inspectorTab: 'content',
		saveState: 'saved',
		dirty: false,
		revision: 0,
		globals: config.globals,
		globalsDirty: false,
		// Font families for pickers (grows when fonts are added in the Design panel).
		fonts: config.fonts || [],
		// Header, footer and templates (null without the right to change them).
		site: config.site || null,
		motionPreview: 'live',
		notices: [],
		enabled: data.enabled,
		hasDoc: data.hasDoc,
		hasContent: data.hasContent,
		original: data.original,
		changedOutside: data.changedOutside,
		lock: data.lock,
		readOnly: !! data.lock,
		pendingAutosave: data.autosave,
		pendingBackup: backup && ( ! data.post.modified || backup.time > data.post.modified * 1000 ) && JSON.stringify( backup.doc ) !== JSON.stringify( data.doc ) ? backup : null,
		narrow: narrowMq.matches,
		rightOpen: false,
		canvasReady: false,
		zoom: 1,
		// Templates preview real content: the post their dynamic fields show.
		contextPost: config.template ? config.template.contextPost || 0 : 0,
	} );
	setStore( store );

	const canvas = new Canvas( store, config );
	const dnd = new DragDrop( store, canvas );
	canvas.dnd = dnd;
	canvas.onKeyDown = ( e ) => handleKey( e, store );

	window.MidgroundEditor = {
		store,
		canvas,
		dnd,
		actions: A,
		// Extension points (docs/developer.md, "The editor"). Add to them on `midground:editor-ready`.
		contentExtensions: {},
		controls: {},
		fieldTools: [],
		libraryTabs: [],
		elementMenu: [],
		topbarMenu: [],
		overlays: [],
		keys: [],
		shortcutHelp: [],
		// Building blocks for extensions: the editor's own components and helpers.
		ui: { ...UI, ...Controls, Icon },
		useStore,
		Ops,
		api,
		errorMessage,
		openImport: () => store.set( { importOpen: true } ),
		keepOriginalAsBlock: async () => {
			try {
				const res = await apiFetch( { path: `/${ config.restNamespace }/import/${ config.post.id }/preview?mode=keep`, method: 'POST' } );
				store.change( ( doc ) => ( { ...doc, content: res.doc.content } ), { selection: [] } );
				A.notify( __( 'The existing content is kept as one block. Add new elements around it.', 'midground-builder' ), 'success' );
			} catch ( err ) {
				A.notify( errorMessage( err ), 'error' );
			}
		},
		showShortcuts: () => {},
	};
	registerExtensions( window.MidgroundEditor.contentExtensions );
	// Let extensions add custom content controls: MidgroundEditor.contentExtensions[type] = ({node}) => element.
	document.dispatchEvent( new CustomEvent( 'midground:editor-ready', { detail: window.MidgroundEditor } ) );

	narrowMq.addEventListener( 'change', () => store.set( { narrow: narrowMq.matches } ) );

	document.addEventListener( 'keydown', ( e ) => handleKey( e, store ) );

	// Autosave: 3 s after the last change, at most every 15 s.
	let timer = null;
	let lastAuto = 0;
	let backupTimer = null;
	let lastRev = store.get().revision;
	store.subscribe( ( s ) => {
		if ( s.revision === lastRev ) {
			return;
		}
		lastRev = s.revision;
		if ( ! s.dirty || s.readOnly ) {
			return;
		}
		if ( s.saveState !== 'saving' && s.saveState !== 'autosaving' && s.saveState !== 'dirty' ) {
			store.set( { saveState: 'dirty' } );
		}
		clearTimeout( timer );
		timer = setTimeout( () => {
			const wait = Math.max( 0, 15000 - ( Date.now() - lastAuto ) );
			setTimeout( () => {
				lastAuto = Date.now();
				A.autosave();
			}, wait );
		}, 3000 );
		clearTimeout( backupTimer );
		backupTimer = setTimeout( () => A.writeLocalBackup(), 1500 );
	} );

	// Protect against losing unsaved work.
	window.addEventListener( 'beforeunload', ( e ) => {
		const s = store.get();
		if ( s.dirty && s.saveState !== 'autosaved' ) {
			A.writeLocalBackup();
			e.preventDefault();
			e.returnValue = '';
		}
	} );
	window.addEventListener( 'online', () => {
		if ( store.get().saveState === 'error' ) {
			A.autosave();
		}
	} );

	mount.innerHTML = '';
	const app = <App canvas={ canvas } dnd={ dnd } />;
	if ( createRoot ) {
		createRoot( mount ).render( app );
	} else {
		render( app, mount );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', boot );
} else {
	boot();
}
