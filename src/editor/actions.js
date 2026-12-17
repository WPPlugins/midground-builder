/**
 * Editor actions: every user operation goes through here so undo/redo,
 * selection and saving behave the same from the canvas, the layers panel,
 * keyboard shortcuts and menus.
 */
import { __, sprintf } from '@wordpress/i18n';
import { getStore } from './store.js';
import * as Ops from '../shared/doc-ops.js';
import { api, errorMessage } from './api.js';
import { splitHeadings } from './richtext.js';

const cfg = () => window.MidgroundEditorConfig;
const defs = () => cfg().elements;
const S = () => getStore();

export const content = () => S().get().doc.content;
export const selectedId = () => S().get().selection[ 0 ] || null;
export const selectedNode = () => {
	const id = selectedId();
	return id ? Ops.findNode( content(), id ) : null;
};

function setContent( fn, meta ) {
	return S().change( ( doc ) => {
		const next = fn( doc.content );
		return next === doc.content ? doc : { ...doc, content: next };
	}, meta );
}

/** Content only (config `contentOnly`): texts, images and links may change, nothing else. */
function contentOnlyBlocked() {
	if ( ! cfg().contentOnly ) {
		return false;
	}
	notify( __( 'You can change texts, images and links. Ask the site administrator to change the layout or design.', 'midground-builder' ) );
	return true;
}

export function notify( message, type = 'info', opts = {} ) {
	const id = Date.now() + Math.random();
	S().set( ( s ) => ( { notices: [ ...( s.notices || [] ), { id, message, type, ...opts } ] } ) );
	if ( ! opts.sticky ) {
		setTimeout( () => dismissNotice( id ), opts.timeout || 4000 );
	}
	// Also announce for screen readers.
	const live = document.getElementById( 'mg-live' );
	if ( live ) {
		live.textContent = '';
		setTimeout( () => {
			live.textContent = message;
		}, 30 );
	}
	return id;
}

/** Screen reader announcement only (for routine feedback that needs no toast). */
export function announce( message ) {
	const live = document.getElementById( 'mg-live' );
	if ( live ) {
		live.textContent = '';
		setTimeout( () => {
			live.textContent = message;
		}, 30 );
	}
}

export function dismissNotice( id ) {
	S().set( ( s ) => ( { notices: ( s.notices || [] ).filter( ( n ) => n.id !== id ) } ) );
}

export function select( id, opts = {} ) {
	const ids = id ? [ id ] : [];
	S().set( { selection: ids } );
	if ( id && opts.reveal !== false ) {
		S().set( { revealRequest: { id, t: Date.now() } } );
	}
}

export function selectParent() {
	const id = selectedId();
	if ( ! id ) {
		return;
	}
	const loc = Ops.locate( content(), id );
	if ( loc && loc.parentId !== 'root' ) {
		select( loc.parentId );
	}
}

/**
 * Where to insert a new element relative to the selection:
 * into the selected container (at the end), or after the selected element.
 *
 * @param {string} type Element type being inserted.
 */
export function insertionPoint( type ) {
	const nodes = content();
	const id = selectedId();
	if ( id ) {
		const node = Ops.findNode( nodes, id );
		if ( node && Ops.accepts( defs(), node.type, type ) && ! node.locked ) {
			return { parentId: node.id, index: ( node.children || [] ).length };
		}
		// Walk up until a parent accepts the type.
		let loc = Ops.locate( nodes, id );
		let childId = id;
		while ( loc ) {
			const parentType = loc.parentId === 'root' ? 'root' : Ops.findNode( nodes, loc.parentId ).type;
			if ( Ops.accepts( defs(), parentType, type ) ) {
				return { parentId: loc.parentId, index: loc.index + 1 };
			}
			if ( loc.parentId === 'root' ) {
				break;
			}
			childId = loc.parentId;
			loc = Ops.locate( nodes, childId );
		}
	}
	// At page level: layout elements go in directly; content gets a section around it
	// (parts placed inside other content are small by nature and are not wrapped).
	const layout = defs()[ type ] && defs()[ type ].category === 'layout';
	return { parentId: 'root', index: nodes.length, wrap: ! layout && ! cfg().partial && type !== 'section' };
}

export function addElement( type, target = null, over = {} ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const taken = Ops.allIds( content() );
	const node = Ops.createNode( defs(), type, taken, over );
	let toInsert = node;
	let point = target || insertionPoint( type );
	if ( point.wrap ) {
		// Content elements dropped on the page itself get a section around them.
		toInsert = Ops.createNode( defs(), 'section', taken );
		toInsert.children = [ node ];
		point = { parentId: 'root', index: point.index };
	}
	const parentType = point.parentId === 'root' ? 'root' : Ops.findNode( content(), point.parentId )?.type;
	if ( ! Ops.accepts( defs(), parentType, toInsert.type ) ) {
		notify( __( 'That element cannot go there.', 'midground-builder' ), 'warning' );
		return null;
	}
	const insertedId = node.id;
	setContent( ( nodes ) => Ops.insertNode( nodes, point.parentId, point.index, toInsert ), { selection: [ insertedId ] } );
	S().set( { revealRequest: { id: insertedId, t: Date.now() }, ...closeSheetOnPhone() } );
	/* translators: %s: element name */
	announce( sprintf( __( '%s added', 'midground-builder' ), defs()[ type ]?.label || type ) );
	return insertedId;
}

export function insertNodes( rawNodes, target = null ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const taken = Ops.allIds( content() );
	const nodes = Ops.materialize( defs(), rawNodes, taken );
	if ( ! nodes.length ) {
		return;
	}
	let point = target;
	if ( ! point ) {
		const id = selectedId();
		const top = id ? Ops.ancestors( content(), id )[ 0 ] || Ops.findNode( content(), id ) : null;
		const loc = top ? Ops.locate( content(), top.id ) : null;
		point = { parentId: 'root', index: loc ? loc.index + 1 : content().length };
	}
	setContent( ( list ) => {
		let out = list;
		nodes.forEach( ( n, i ) => {
			out = Ops.insertNode( out, point.parentId, point.index + i, n );
		} );
		return out;
	}, { selection: [ nodes[ 0 ].id ] } );
	S().set( { revealRequest: { id: nodes[ 0 ].id, t: Date.now() }, ...closeSheetOnPhone() } );
}

/** On a phone the panel is a sheet over the canvas: close it so the result is visible. */
function closeSheetOnPhone() {
	return S().get().narrow ? { leftTab: null } : {};
}

export function moveElement( id, parentId, index ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const nodes = content();
	const node = Ops.findNode( nodes, id );
	if ( ! node || node.locked ) {
		return false;
	}
	const parentType = parentId === 'root' ? 'root' : Ops.findNode( nodes, parentId )?.type;
	if ( ! parentType || ! Ops.accepts( defs(), parentType, node.type ) ) {
		notify( __( 'That element cannot go there.', 'midground-builder' ), 'warning' );
		return false;
	}
	return setContent( ( list ) => Ops.moveNode( list, id, parentId, index ), { selection: [ id ] } );
}

/** Keyboard/menu move: -1 up, +1 down among siblings. */
export function nudge( id, delta ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const loc = Ops.locate( content(), id );
	if ( ! loc ) {
		return;
	}
	const siblings = loc.parentId === 'root' ? content() : loc.parent.children;
	const target = loc.index + delta;
	if ( target < 0 || target >= siblings.length ) {
		return;
	}
	moveElement( id, loc.parentId, delta > 0 ? target + 1 : target );
	/* translators: 1: position, 2: total */
	announce( sprintf( __( 'Moved to position %1$d of %2$d', 'midground-builder' ), target + 1, siblings.length ) );
}

/** Move out of the parent (after it). */
export function outdent( id ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const loc = Ops.locate( content(), id );
	if ( ! loc || loc.parentId === 'root' ) {
		return;
	}
	const parentLoc = Ops.locate( content(), loc.parentId );
	moveElement( id, parentLoc.parentId, parentLoc.index + 1 );
}

/** Move into the previous sibling (at its end) when it accepts children. */
export function indent( id ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const loc = Ops.locate( content(), id );
	if ( ! loc || loc.index === 0 ) {
		return;
	}
	const siblings = loc.parentId === 'root' ? content() : loc.parent.children;
	const prev = siblings[ loc.index - 1 ];
	const node = siblings[ loc.index ];
	if ( ! Ops.accepts( defs(), prev.type, node.type ) ) {
		notify( __( 'The element above cannot contain this element.', 'midground-builder' ), 'warning' );
		return;
	}
	moveElement( id, prev.id, ( prev.children || [] ).length );
}

export function removeElement( id ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const node = Ops.findNode( content(), id );
	if ( ! node ) {
		return;
	}
	if ( node.locked ) {
		notify( __( 'Unlock the element before deleting it.', 'midground-builder' ), 'warning' );
		return;
	}
	const loc = Ops.locate( content(), id );
	setContent( ( list ) => Ops.removeNode( list, id ).nodes, { selection: [] } );
	// Select a sensible neighbour so keyboard users keep their place.
	const siblings = loc.parentId === 'root' ? content() : Ops.findNode( content(), loc.parentId )?.children || [];
	const next = siblings[ Math.min( loc.index, siblings.length - 1 ) ];
	S().set( { selection: next ? [ next.id ] : loc.parentId !== 'root' ? [ loc.parentId ] : [] } );
	/* translators: %s: element name */
	notify( sprintf( __( '%s deleted', 'midground-builder' ), nodeLabel( node ) ), 'info', { action: { label: __( 'Undo', 'midground-builder' ), onClick: () => S().undo() }, timeout: 6000 } );
}

export function duplicateElement( id ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const nodes = content();
	const node = Ops.findNode( nodes, id );
	if ( ! node ) {
		return;
	}
	const loc = Ops.locate( nodes, id );
	const copy = Ops.cloneFresh( node, Ops.allIds( nodes ) );
	setContent( ( list ) => Ops.insertNode( list, loc.parentId, loc.index + 1, copy ), { selection: [ copy.id ] } );
	announce( __( 'Duplicated', 'midground-builder' ) );
}

const CLIP_KEY = 'midground-clipboard';

export async function copyElement( id ) {
	const node = Ops.findNode( content(), id );
	if ( ! node ) {
		return;
	}
	const payload = JSON.stringify( { midground: 1, nodes: [ node ] } );
	S().set( { clipboard: node } );
	try {
		window.localStorage.setItem( CLIP_KEY, payload );
	} catch ( e ) {}
	try {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			await navigator.clipboard.writeText( payload );
		}
	} catch ( e ) {
		// The internal clipboard still works.
	}
	notify( __( 'Copied. Paste with Ctrl+V.', 'midground-builder' ) );
}

export function cutElement( id ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	copyElement( id );
	removeElement( id );
}

async function readClipboard() {
	try {
		if ( navigator.clipboard && navigator.clipboard.readText ) {
			const text = await navigator.clipboard.readText();
			const data = JSON.parse( text );
			if ( data && data.midground && Array.isArray( data.nodes ) ) {
				return data.nodes;
			}
		}
	} catch ( e ) {}
	try {
		const data = JSON.parse( window.localStorage.getItem( CLIP_KEY ) || 'null' );
		if ( data && Array.isArray( data.nodes ) ) {
			return data.nodes;
		}
	} catch ( e ) {}
	const internal = S().get().clipboard;
	return internal ? [ internal ] : null;
}

export async function pasteElement() {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const nodes = await readClipboard();
	if ( ! nodes || ! nodes.length ) {
		notify( __( 'Nothing to paste. Copy an element first.', 'midground-builder' ), 'warning' );
		return;
	}
	const taken = Ops.allIds( content() );
	const fresh = nodes.map( ( n ) => Ops.cloneFresh( n, taken ) );
	const target = insertionPoint( fresh[ 0 ].type );
	if ( target.wrap ) {
		target.wrap = false;
	}
	const parentType = target.parentId === 'root' ? 'root' : Ops.findNode( content(), target.parentId ).type;
	if ( ! Ops.accepts( defs(), parentType, fresh[ 0 ].type ) ) {
		notify( __( 'That element cannot be pasted here.', 'midground-builder' ), 'warning' );
		return;
	}
	setContent( ( list ) => {
		let out = list;
		fresh.forEach( ( n, i ) => {
			out = Ops.insertNode( out, target.parentId, target.index + i, n );
		} );
		return out;
	}, { selection: [ fresh[ 0 ].id ] } );
	announce( __( 'Pasted', 'midground-builder' ) );
}

export function updateNode( id, fn, meta = {} ) {
	return setContent( ( list ) => Ops.updateNode( list, id, fn ), meta );
}

export function setProp( id, key, value, meta = {} ) {
	return updateNode( id, ( n ) => Ops.setProp( n, key, value ), { coalesce: `prop:${ id }:${ key }`, ...meta } );
}

/**
 * Headings written inside a Text element become Heading elements of their own,
 * placed where they were, so they can be styled like any heading. Text before and
 * after stays in Text elements with the same style.
 *
 * @param {string} id Text element id.
 * @return {boolean} Whether anything was split.
 */
export function splitTextHeadings( id ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const nodes = content();
	const node = Ops.findNode( nodes, id );
	if ( ! node || node.type !== 'text' || node.locked || typeof ( node.props || {} ).content !== 'string' ) {
		return false;
	}
	const parts = splitHeadings( node.props.content );
	if ( ! parts.some( ( p ) => p.kind === 'heading' ) ) {
		return false;
	}
	const loc = Ops.locate( nodes, id );
	if ( ! loc ) {
		return false;
	}
	const parentType = loc.parentId === 'root' ? 'root' : Ops.findNode( nodes, loc.parentId )?.type;
	if ( ! Ops.accepts( defs(), parentType, 'heading' ) ) {
		return false;
	}
	const taken = Ops.allIds( nodes );
	let first = true;
	const created = parts.map( ( p ) => {
		if ( p.kind === 'heading' ) {
			return Ops.createNode( defs(), 'heading', taken, { props: { text: p.html, level: p.level } } );
		}
		if ( first ) {
			first = false;
			return { ...node, props: { ...node.props, content: p.html } };
		}
		const copy = Ops.cloneFresh( { ...node, props: { ...node.props, content: p.html } }, taken );
		delete copy.fx;
		delete copy.name;
		return copy;
	} );
	const heading = created.find( ( n ) => n.type === 'heading' );
	setContent(
		( list ) => {
			let out = Ops.removeNode( list, id ).nodes;
			created.forEach( ( n, i ) => {
				out = Ops.insertNode( out, loc.parentId, loc.index + i, n );
			} );
			return out;
		},
		{ selection: [ heading.id ] }
	);
	notify( __( 'The heading is now a Heading element of its own, so you can set its size, weight and color.', 'midground-builder' ), 'success' );
	return true;
}

export function setStyle( id, key, value, device ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const bucket = Ops.bucketFor( device || S().get().device );
	return updateNode( id, ( n ) => Ops.setStyle( n, bucket, key, value ), { coalesce: `style:${ id }:${ bucket }:${ key }` } );
}

export function setNodeField( id, field, value, coalesce = true ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	return updateNode(
		id,
		( n ) => {
			const next = { ...n };
			if ( value === undefined || value === false || value === '' || ( Array.isArray( value ) && ! value.length ) ) {
				delete next[ field ];
			} else {
				next[ field ] = value;
			}
			return next;
		},
		coalesce ? { coalesce: `field:${ id }:${ field }` } : {}
	);
}

export function toggleHidden( id ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const node = Ops.findNode( content(), id );
	if ( node ) {
		setNodeField( id, 'hidden', ! node.hidden, false );
	}
}

export function toggleLocked( id ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	const node = Ops.findNode( content(), id );
	if ( node ) {
		setNodeField( id, 'locked', ! node.locked, false );
	}
}

export function renameNode( id, name ) {
	setNodeField( id, 'name', ( name || '' ).trim().slice( 0, 80 ), false );
}

export function setFx( id, list, coalesce = null ) {
	if ( contentOnlyBlocked() ) {
		return false;
	}
	return updateNode( id, ( n ) => {
		const next = { ...n };
		if ( list && list.length ) {
			next.fx = list;
		} else {
			delete next.fx;
		}
		return next;
	}, coalesce ? { coalesce } : {} );
}

export function setSettings( key, value ) {
	if ( key !== 'seo' && contentOnlyBlocked() ) {
		return false;
	}
	S().change( ( doc ) => {
		const settings = { ...( doc.settings || {} ) };
		if ( value === undefined || value === '' || value === false ) {
			delete settings[ key ];
		} else {
			settings[ key ] = value;
		}
		return { ...doc, settings };
	}, { coalesce: 'settings:' + key } );
}

export function nodeLabel( node ) {
	if ( ! node ) {
		return '';
	}
	if ( node.name ) {
		return node.name;
	}
	const def = defs()[ node.type ];
	return def ? def.label : node.type;
}

/* ---------- Saving ---------- */

let saving = null;

export async function save( status = 'keep' ) {
	const s = S().get();
	if ( saving ) {
		return saving;
	}
	S().set( { saveState: 'saving', saveError: null } );
	const docAtSave = s.doc;
	const revisionAtSave = s.revision;
	saving = api
		.saveDocument( s.post.id, docAtSave, status, s.title )
		.then( ( res ) => {
			const now = S().get();
			const stillSame = now.revision === revisionAtSave;
			S().set( {
				post: res.post,
				saveState: stillSame ? 'saved' : 'dirty',
				dirty: ! stillSame,
				lastSaved: Date.now(),
				savedRevision: revisionAtSave,
				saveError: null,
			} );
			if ( stillSame && res.doc ) {
				// Adopt server-normalized ids/values without adding a history step.
				S().set( { doc: res.doc, skipRender: 'all' } );
			}
			clearLocalBackup( s.post.id );
			if ( res.warnings && res.warnings.some( ( w ) => w.startsWith( 'unknown_type' ) ) ) {
				notify( __( 'Some elements belong to a plugin that is not active. They were kept.', 'midground-builder' ), 'warning' );
			}
			const published = res.post.status === 'publish';
			notify( status === 'publish' ? ( published ? __( 'Published', 'midground-builder' ) : __( 'Submitted for review', 'midground-builder' ) ) : __( 'Saved', 'midground-builder' ), 'success' );
			return res;
		} )
		.catch( ( err ) => {
			S().set( { saveState: 'error', saveError: errorMessage( err ) } );
			writeLocalBackup();
			notify( sprintf( /* translators: %s: error */ __( 'Could not save: %s. Your changes are kept in this browser.', 'midground-builder' ), errorMessage( err ) ), 'error', { sticky: true } );
			throw err;
		} )
		.finally( () => {
			saving = null;
		} );
	return saving;
}

export async function autosave() {
	const s = S().get();
	if ( ! s.dirty || saving || s.saveState === 'saving' || s.readOnly ) {
		return;
	}
	const revisionAtSave = s.revision;
	S().set( { saveState: 'autosaving' } );
	try {
		await api.autosave( s.post.id, s.doc );
		const now = S().get();
		S().set( { saveState: now.revision === revisionAtSave ? 'autosaved' : 'dirty', lastAutosave: Date.now() } );
		clearLocalBackup( s.post.id );
	} catch ( err ) {
		S().set( { saveState: 'error', saveError: errorMessage( err ) } );
		writeLocalBackup();
		if ( err && err.code === 'midground_locked' ) {
			S().set( { lock: { name: '' }, readOnly: true } );
		}
	}
}

const backupKey = ( id ) => 'midground-backup-' + id;

export function writeLocalBackup() {
	const s = S().get();
	if ( ! s.dirty ) {
		// Saved in the meantime: nothing to keep.
		return;
	}
	try {
		window.localStorage.setItem( backupKey( s.post.id ), JSON.stringify( { time: Date.now(), doc: s.doc } ) );
	} catch ( e ) {}
}

export function readLocalBackup( id ) {
	try {
		const data = JSON.parse( window.localStorage.getItem( backupKey( id ) ) || 'null' );
		return data && data.doc ? data : null;
	} catch ( e ) {
		return null;
	}
}

export function clearLocalBackup( id ) {
	try {
		window.localStorage.removeItem( backupKey( id ) );
	} catch ( e ) {}
}

/* ---------- Header, footer and other documents ---------- */

const RETURN_KEY = 'midground-return';

/** The page to go back to after editing the header, footer or a template. */
export function returnTarget() {
	try {
		return JSON.parse( window.sessionStorage.getItem( RETURN_KEY ) || 'null' );
	} catch ( e ) {
		return null;
	}
}

/**
 * Open another document in the editor (or another admin page), saving first.
 *
 * @param {string} url Editor or admin URL.
 */
export async function openInEditor( url ) {
	const s = S().get();
	if ( s.dirty && ! s.readOnly ) {
		try {
			await save();
		} catch ( e ) {
			return;
		}
	}
	try {
		const target = Number( new URL( url, window.location.href ).searchParams.get( 'post' ) || 0 );
		const back = returnTarget();
		if ( back && target === back.id ) {
			window.sessionStorage.removeItem( RETURN_KEY );
		} else if ( target && ! cfg().template && ! cfg().partial ) {
			window.sessionStorage.setItem( RETURN_KEY, JSON.stringify( { id: s.post.id, url: window.location.href, title: s.title } ) );
		}
	} catch ( e ) {}
	window.location.assign( url );
}

/**
 * Edit the site header or footer, creating it first when the site has none.
 *
 * @param {string} type header|footer.
 */
export async function openSitePart( type ) {
	const site = S().get().site || cfg().site;
	const part = site && site.parts && site.parts[ type ];
	if ( part ) {
		return openInEditor( part.url );
	}
	try {
		const res = await api.createSitePart( type );
		S().set( { site: res.site } );
		notify( type === 'header' ? __( 'Header created. Opening it…', 'midground-builder' ) : __( 'Footer created. Opening it…', 'midground-builder' ), 'success' );
		return openInEditor( res.url );
	} catch ( e ) {
		notify( errorMessage( e ), 'error' );
	}
}
