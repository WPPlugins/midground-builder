/**
 * Canvas controller: keeps the live page in the iframe in sync with the
 * document, draws selection and drop indicators, and handles clicks, inline
 * text editing and keyboard input inside the frame.
 *
 * HTML always comes from the server renderer. Style changes are compiled in
 * the browser (same compiler as the server) and applied instantly. Effect
 * changes are resolved in the browser and handed to the frontend runtime.
 */
import { __, sprintf } from '@wordpress/i18n';
import * as Ops from '../shared/doc-ops.js';
import { compileNodes } from '../shared/style-compiler.js';
import { resolveAll } from '../shared/recipes.js';
import { globalsCss } from './globals-css.js';
import { api, errorMessage } from './api.js';
import * as A from './actions.js';
import { uiIconSvg } from './icons.js';
import { sanitizeRich, hasHeadings } from './richtext.js';
import { applyColor } from './components/RichTextControl.jsx';
import { Handles } from './handles.js';

/*
 * The overlay is redrawn often (it follows scrolling and motion). Only real changes touch
 * the DOM: iPhones and iPads treat any change around a tap as a hover and skip the click.
 */
function setStyle( el, prop, value ) {
	const last = el.__mgStyle || ( el.__mgStyle = {} );
	if ( last[ prop ] !== value ) {
		last[ prop ] = value;
		el.style[ prop ] = value;
	}
}
function setText( el, text ) {
	if ( el && el.textContent !== text ) {
		el.textContent = text;
	}
}
function setHidden( el, hidden ) {
	if ( el.hidden !== hidden ) {
		el.hidden = hidden;
	}
}

const RENDER_FIELDS = [ 'type', 'props', 'attrs', 'hidden', 'overrides', 'bgVideo' ];

export class Canvas {
	constructor( store, config ) {
		this.store = store;
		this.config = config;
		this.defs = config.elements;
		this.iframe = null;
		this.win = null;
		this.doc = null;
		this.rootSlot = null;
		this.els = new Map();
		this.versions = new Map();
		this.queue = new Set();
		this.inflight = new Map();
		this.renderTimer = null;
		this.pending = 0;
		this.editing = null;
		this.hoverId = null;
		this.drop = null;
		this.overlayFrame = 0;
		this.prev = store.get();
		this.ready = false;
		this.unsub = store.subscribe( ( s ) => this.onState( s ) );
	}

	/* ---------- Setup ---------- */

	attach( iframe ) {
		this.iframe = iframe;
		iframe.addEventListener( 'load', () => this.onLoad() );
	}

	onLoad() {
		this.ready = false;
		this.win = this.iframe.contentWindow;
		this.doc = this.iframe.contentDocument;
		if ( ! this.doc ) {
			return;
		}
		const postId = String( this.store.get().post.id );
		const root = this.doc.querySelector( `[data-mg-root="${ postId }"]` );
		if ( ! root ) {
			this.store.set( { canvasError: __( 'This page’s template does not show the content area, so it cannot be edited here. Choose the “Default” or “Full width” layout under Page, or check the theme.', 'midground-builder' ) } );
			return;
		}
		this.rootEl = root;
		this.rootSlot = root.querySelector( '[data-mg-slot="root"]' ) || root;
		this.doc.documentElement.classList.add( 'mg-editing' );

		this.globalsStyle = this.addStyle( 'mg-live-globals' );
		this.style = this.addStyle( 'mg-live-css' );
		this.extraStyle = this.addStyle( 'mg-live-extra' );
		this.buildOverlay();
		this.bindEvents();
		this.indexElements( this.doc );
		this.applyGlobals();
		this.applyCss();

		const state = this.store.get();
		// The server rendered the saved document; re-render when the editor starts from another state (autosave, backup).
		if ( state.initialRenderNeeded ) {
			this.renderAll();
			this.store.set( { initialRenderNeeded: false } );
		} else {
			this.syncStructure( null, state.doc );
		}
		this.whenRuntime( ( rt ) => {
			rt.refresh( this.rootEl );
			this.applyMotionPreview();
		} );
		this.ready = true;
		this.prev = state;
		this.store.set( { canvasReady: true, canvasError: null } );
		this.updateOverlay();
	}

	addStyle( id ) {
		let el = this.doc.getElementById( id );
		if ( ! el ) {
			el = this.doc.createElement( 'style' );
			el.id = id;
			this.doc.head.appendChild( el );
		}
		return el;
	}

	whenRuntime( fn ) {
		if ( this.win && this.win.Midground ) {
			fn( this.win.Midground );
			return;
		}
		if ( this.doc ) {
			this.doc.addEventListener( 'midground:ready', ( e ) => fn( e.detail ), { once: true } );
		}
	}

	runtime() {
		return this.win && this.win.Midground ? this.win.Midground : null;
	}

	indexElements( scope ) {
		if ( scope === this.doc ) {
			this.els.clear();
		}
		const list = scope.querySelectorAll ? scope.querySelectorAll( '[data-mg-id]' ) : [];
		for ( const el of list ) {
			this.els.set( el.getAttribute( 'data-mg-id' ), el );
		}
		if ( scope.getAttribute && scope.getAttribute( 'data-mg-id' ) ) {
			this.els.set( scope.getAttribute( 'data-mg-id' ), scope );
		}
	}

	/* ---------- State sync ---------- */

	onState( state ) {
		const prev = this.prev;
		this.prev = state;
		if ( ! this.ready ) {
			return;
		}
		if ( state.doc !== prev.doc ) {
			this.syncDoc( prev, state );
		}
		if ( state.globals !== prev.globals ) {
			this.applyGlobals();
		}
		if ( state.device !== prev.device ) {
			setTimeout( () => {
				const rt = this.runtime();
				if ( rt ) {
					rt.measure();
				}
				this.updateOverlay();
			}, 260 );
		}
		if ( state.motionPreview !== prev.motionPreview ) {
			this.applyMotionPreview();
		}
		if ( state.selection !== prev.selection || state.revealRequest !== prev.revealRequest ) {
			if ( state.revealRequest && state.revealRequest !== prev.revealRequest ) {
				this.reveal( state.revealRequest.id );
			}
			if ( this.editing && state.selection[ 0 ] !== this.editing.id ) {
				this.stopInline();
			}
			this.updateOverlay();
		}
		if ( state.hoverRequest !== prev.hoverRequest ) {
			this.setHover( state.hoverRequest || null );
		}
	}

	syncDoc( prev, state ) {
		if ( state.skipRender === 'all' ) {
			this.applyCss();
			return;
		}
		this.syncStructure( prev.doc, state.doc, state.skipRender || [] );
		const before = prev.doc && prev.doc.settings ? prev.doc.settings.previewPost : undefined;
		const after = state.doc.settings ? state.doc.settings.previewPost : undefined;
		if ( before !== after ) {
			this.renderDynamic( state.doc );
		}
		this.applyCss();
		this.updateOverlay();
	}

	/**
	 * Re-render everything that shows dynamic data (the preview content changed).
	 *
	 * @param {Object} doc Document.
	 */
	renderDynamic( doc ) {
		const ids = [];
		const isDyn = ( v ) => v && typeof v === 'object' && ( v.dyn || Object.values( v ).some( isDyn ) );
		Ops.walk( doc.content, ( n ) => {
			const def = this.defs[ n.type ];
			if ( ( def && def.dynamic ) || Object.values( n.props || {} ).some( isDyn ) ) {
				ids.push( n.id );
			}
		} );
		if ( ids.length ) {
			this.render( ids );
		}
	}

	/**
	 * Work out what changed between two documents and update the DOM:
	 * re-render changed nodes, patch effects, move and remove elements.
	 *
	 * @param {Object|null} prevDoc Previous document.
	 * @param {Object}      nextDoc Next document.
	 * @param {Array}       skip    Ids whose DOM is already up to date (inline edits).
	 */
	syncStructure( prevDoc, nextDoc, skip = [] ) {
		const prevMap = new Map();
		if ( prevDoc ) {
			Ops.walk( prevDoc.content, ( n ) => {
				prevMap.set( n.id, n );
			} );
		}
		const nextMap = new Map();
		const parents = new Map();
		Ops.walk( nextDoc.content, ( n, parent ) => {
			nextMap.set( n.id, n );
			parents.set( n.id, parent ? parent.id : 'root' );
		} );

		const toRender = new Set();
		const fxPatch = new Set();
		for ( const [ id, node ] of nextMap ) {
			const old = prevMap.get( id );
			const el = this.els.get( id );
			if ( ! el || ! el.isConnected ) {
				toRender.add( id );
				continue;
			}
			if ( ! old || old === node ) {
				continue;
			}
			if ( skip.includes( id ) ) {
				continue;
			}
			if ( RENDER_FIELDS.some( ( f ) => old[ f ] !== node[ f ] ) ) {
				toRender.add( id );
			} else if ( old.fx !== node.fx ) {
				// Some elements merge their own effects with server-derived ones (depth layers).
				if ( this.defs[ node.type ] && this.defs[ node.type ].fxServer ) {
					toRender.add( id );
				} else {
					fxPatch.add( id );
				}
			}
			if ( old.locked !== node.locked ) {
				el.toggleAttribute( 'data-mg-locked', !! node.locked );
			}
		}

		// A node inside an element that is still waiting for its own render is rendered
		// with that ancestor instead: the pending response has the old subtree.
		for ( const id of [ ...toRender ] ) {
			let p = parents.get( id );
			let top = null;
			while ( p && p !== 'root' ) {
				const pel = this.els.get( p );
				if ( this.queue.has( p ) || this.inflight.has( p ) || ! pel || ! pel.isConnected || pel.classList.contains( 'mg-pending' ) ) {
					top = p;
				}
				p = parents.get( p );
			}
			if ( top ) {
				toRender.add( top );
			}
		}

		// Only render the outermost changed nodes; their subtree comes along.
		const outermost = new Set();
		for ( const id of toRender ) {
			let p = parents.get( id );
			let covered = false;
			while ( p && p !== 'root' ) {
				if ( toRender.has( p ) ) {
					covered = true;
					break;
				}
				p = parents.get( p );
			}
			if ( ! covered ) {
				outermost.add( id );
			}
		}

		// Placeholders for nodes that have no element yet, so they can be positioned now.
		for ( const id of outermost ) {
			const el = this.els.get( id );
			if ( ! el || ! el.isConnected ) {
				const ph = this.doc.createElement( 'div' );
				ph.className = 'mg-pending';
				ph.setAttribute( 'data-mg-id', id );
				ph.setAttribute( 'aria-busy', 'true' );
				this.els.set( id, ph );
			}
		}

		// Order children in every container (and the root).
		this.reorder( 'root', nextDoc.content );
		for ( const node of nextMap.values() ) {
			if ( node.children && ! outermost.has( node.id ) && ! this.insideAny( node.id, outermost, parents ) ) {
				this.reorder( node.id, node.children );
			}
		}

		// Remove elements of nodes that no longer exist.
		for ( const [ id, el ] of this.els ) {
			if ( ! nextMap.has( id ) ) {
				el.remove();
				this.els.delete( id );
			}
		}

		for ( const id of fxPatch ) {
			if ( ! outermost.has( id ) ) {
				this.patchFx( id, nextMap.get( id ), parents );
			}
		}
		if ( outermost.size ) {
			this.render( [ ...outermost ] );
		}
		const rt = this.runtime();
		if ( rt ) {
			rt.measure();
		}
	}

	insideAny( id, set, parents ) {
		let p = parents.get( id );
		while ( p && p !== 'root' ) {
			if ( set.has( p ) ) {
				return true;
			}
			p = parents.get( p );
		}
		return false;
	}

	slotFor( id ) {
		if ( id === 'root' ) {
			return this.rootSlot;
		}
		const el = this.els.get( id );
		if ( ! el ) {
			return null;
		}
		if ( el.getAttribute( 'data-mg-slot' ) === id ) {
			return el;
		}
		return el.querySelector( `[data-mg-slot="${ id }"]` );
	}

	reorder( parentId, children ) {
		const slot = this.slotFor( parentId );
		if ( ! slot ) {
			return;
		}
		const wanted = ( children || [] ).map( ( c ) => this.els.get( c.id ) ).filter( Boolean );
		let anchor = null;
		for ( let i = wanted.length - 1; i >= 0; i-- ) {
			const el = wanted[ i ];
			if ( el.parentNode !== slot || el.nextElementSibling !== anchor ) {
				slot.insertBefore( el, anchor );
			}
			anchor = el;
		}
	}

	patchFx( id, node, parents ) {
		const el = this.els.get( id );
		if ( ! el ) {
			return;
		}
		const inScene = this.hasAncestorType( id, 'scene', parents );
		const fx = resolveAll( node.fx || [], this.config.recipes, this.store.get().globals.motion, { inScene } );
		if ( fx.length ) {
			el.setAttribute( 'data-mg-fx', JSON.stringify( fx ) );
			el.classList.add( 'mg-fx' );
		} else {
			el.removeAttribute( 'data-mg-fx' );
			el.classList.remove( 'mg-fx' );
			el.style.transform = '';
			el.style.opacity = '';
			el.style.clipPath = '';
		}
		const rt = this.runtime();
		if ( rt ) {
			rt.refresh( el );
		}
	}

	hasAncestorType( id, type, parents ) {
		let p = parents.get( id );
		const content = this.store.get().doc.content;
		while ( p && p !== 'root' ) {
			const n = Ops.findNode( content, p );
			if ( n && n.type === type ) {
				return true;
			}
			p = parents.get( p );
		}
		return false;
	}

	/* ---------- Server rendering ---------- */

	renderAll() {
		const content = this.store.get().doc.content;
		this.rootSlot.innerHTML = '';
		this.els.clear();
		this.syncStructure( null, this.store.get().doc );
		if ( ! content.length ) {
			this.updateOverlay();
		}
	}

	render( ids ) {
		ids.forEach( ( id ) => this.queue.add( id ) );
		clearTimeout( this.renderTimer );
		this.renderTimer = setTimeout( () => this.flushRender(), 40 );
	}

	async flushRender() {
		const ids = [ ...this.queue ];
		this.queue.clear();
		if ( ! ids.length ) {
			return;
		}
		const state = this.store.get();
		const content = state.doc.content;
		const items = [];
		const sent = new Map();
		for ( const id of ids ) {
			const node = Ops.findNode( content, id );
			if ( ! node ) {
				continue;
			}
			const anc = Ops.ancestors( content, id );
			const depthGroup = [ ...anc ].reverse().find( ( a ) => a.type === 'depth-group' || a.type === 'parallax' );
			const version = ( this.versions.get( id ) || 0 ) + 1;
			this.versions.set( id, version );
			sent.set( id, version );
			const el = this.els.get( id );
			if ( el ) {
				el.classList.add( 'mg-is-rendering' );
			}
			items.push( {
				node,
				ancestors: anc.map( ( a ) => a.type ),
				depth: depthGroup ? { perspective: depthGroup.props?.perspective ?? 1000, intensity: depthGroup.props?.intensity ?? 100, pointer: depthGroup.props?.pointer ? 1 : 0 } : null,
			} );
		}
		if ( ! items.length ) {
			return;
		}
		this.pending++;
		this.store.set( { rendering: true } );
		for ( const id of sent.keys() ) {
			this.inflight.set( id, ( this.inflight.get( id ) || 0 ) + 1 );
		}
		try {
			const contextPost = ( state.doc.settings && state.doc.settings.previewPost ) || state.contextPost || state.post.id;
			const res = await api.render( state.post.id, contextPost, items );
			for ( const [ id, out ] of Object.entries( res.nodes || {} ) ) {
				const requested = out.requestedId || id;
				if ( sent.get( requested ) !== this.versions.get( requested ) ) {
					continue; // A newer render is on its way.
				}
				this.replaceElement( requested, out.html );
				if ( out.css ) {
					this.addExtraCss( requested, out.css );
				}
			}
		} catch ( err ) {
			A.notify( sprintf( /* translators: %s: error */ __( 'The preview could not be updated: %s', 'midground-builder' ), errorMessage( err ) ), 'error' );
			for ( const id of ids ) {
				const el = this.els.get( id );
				if ( el ) {
					el.classList.remove( 'mg-is-rendering' );
				}
			}
		} finally {
			for ( const id of sent.keys() ) {
				const n = ( this.inflight.get( id ) || 1 ) - 1;
				if ( n > 0 ) {
					this.inflight.set( id, n );
				} else {
					this.inflight.delete( id );
				}
			}
			this.pending--;
			if ( ! this.pending ) {
				this.store.set( { rendering: false } );
			}
		}
	}

	replaceElement( id, html ) {
		const old = this.els.get( id );
		const range = this.doc.createRange();
		range.selectNode( this.rootSlot );
		const frag = range.createContextualFragment( html );
		const el = frag.firstElementChild;
		if ( ! el ) {
			return;
		}
		// Keep ids consistent if the server returned a different root id (never expected).
		if ( el.getAttribute( 'data-mg-id' ) !== id ) {
			el.setAttribute( 'data-mg-id', id );
		}
		if ( old && old.isConnected ) {
			old.replaceWith( el );
		} else {
			// Position via the parent's slot.
			const content = this.store.get().doc.content;
			const loc = Ops.locate( content, id );
			const slot = loc ? this.slotFor( loc.parentId ) : this.rootSlot;
			if ( ! slot ) {
				// The parent is not on the page yet; its own render brings this node along.
				return;
			}
			slot.appendChild( el );
			if ( loc ) {
				this.reorder( loc.parentId, loc.parentId === 'root' ? content : loc.parent.children );
			}
		}
		// Drop stale map entries for the old subtree, then index the new one.
		for ( const [ key, value ] of this.els ) {
			if ( ! value.isConnected ) {
				this.els.delete( key );
			}
		}
		this.indexElements( el );
		// Children that were not part of this render (should not happen) are re-attached.
		const node = Ops.findNode( this.store.get().doc.content, id );
		if ( node && node.children ) {
			Ops.walk( node.children, ( n ) => {
				if ( n.children ) {
					this.reorder( n.id, n.children );
				}
			} );
			this.reorder( id, node.children );
		}
		const rt = this.runtime();
		if ( rt ) {
			rt.refresh( el );
		}
		this.updateOverlay();
		if ( this.store.get().selection[ 0 ] === id ) {
			this.store.set( { selectionRendered: Date.now() } );
		}
	}

	addExtraCss( key, css ) {
		this.extraCss = this.extraCss || new Map();
		this.extraCss.set( key, css );
		this.extraStyle.textContent = [ ...this.extraCss.values() ].join( '\n' );
	}

	applyCss() {
		if ( ! this.style ) {
			return;
		}
		const state = this.store.get();
		let css = compileNodes( state.doc.content, this.defs, this.config.styleSpec, { editor: true } );
		const settings = state.doc.settings || {};
		// As on the published page (Frontend::page_colors_css): the body, and the page's own ground
		// in the full and canvas layouts.
		if ( settings.background ) {
			css += `body.mg-canvas{background:${ settings.background };--mg-page-bg:${ settings.background }}`;
		}
		if ( settings.textColor ) {
			css += `body.mg-canvas{color:${ settings.textColor };--mg-page-text:${ settings.textColor }}`;
		}
		this.style.textContent = css;
	}

	/**
	 * @font-face rules for fonts added while the editor is open.
	 *
	 * @param {string} css CSS.
	 */
	setFontCss( css ) {
		if ( ! this.doc ) {
			return;
		}
		let el = this.doc.getElementById( 'mg-editor-font-faces' );
		if ( ! el ) {
			el = this.doc.createElement( 'style' );
			el.id = 'mg-editor-font-faces';
			this.doc.head.appendChild( el );
		}
		el.textContent = css;
	}

	applyGlobals() {
		if ( this.globalsStyle ) {
			this.globalsStyle.textContent = globalsCss( this.store.get().globals );
		}
	}

	applyMotionPreview() {
		const rt = this.runtime();
		if ( ! rt ) {
			return;
		}
		const mode = this.store.get().motionPreview;
		rt.setReduced( mode === 'reduced' );
		rt.setPaused( mode === 'paused' );
	}

	/* ---------- Overlay (selection, hover, drop) ---------- */

	buildOverlay() {
		const doc = this.doc;
		const ov = doc.createElement( 'div' );
		ov.className = 'mg-ov';
		// Selection boxes are visual only; the text toolbar stays reachable for assistive tech.
		ov.innerHTML =
			'<div class="mg-ov__hover" aria-hidden="true"><span class="mg-ov__tag"></span></div>' +
			'<div class="mg-ov__sel" aria-hidden="true"><div class="mg-ov__bar"><span class="mg-ov__name"></span>' +
			'<button type="button" data-act="drag" class="mg-ov__drag"></button>' +
			'<button type="button" data-act="parent"></button>' +
			'<button type="button" data-act="up"></button>' +
			'<button type="button" data-act="down"></button>' +
			'<button type="button" data-act="duplicate"></button>' +
			'<button type="button" data-act="delete"></button>' +
			'</div></div>' +
			'<div class="mg-ov__drop" aria-hidden="true"></div>' +
			'<div class="mg-ov__part" hidden><span class="mg-ov__part-label"></span><button type="button" class="mg-ov__part-btn"></button></div>' +
			'<div class="mg-ov__inline" role="toolbar" hidden>' +
			'<select class="mg-ov__block" data-rich></select>' +
			'<button type="button" data-cmd="bold"></button><button type="button" data-cmd="italic"></button>' +
			'<button type="button" data-cmd="underline"></button><button type="button" data-cmd="strikeThrough"></button>' +
			'<button type="button" data-cmd="link"></button><button type="button" data-cmd="unlink"></button>' +
			'<button type="button" data-cmd="insertUnorderedList" data-rich></button><button type="button" data-cmd="insertOrderedList" data-rich></button>' +
			'<button type="button" data-cmd="justifyLeft" data-rich></button><button type="button" data-cmd="justifyCenter" data-rich></button><button type="button" data-cmd="justifyRight" data-rich></button>' +
			'<button type="button" data-cmd="color"></button><button type="button" data-cmd="removeFormat"></button>' +
			'<button type="button" data-cmd="done" class="is-done"></button>' +
			'<div class="mg-ov__palette" hidden></div>' +
			'</div>';
		const labels = {
			drag: [ 'grip-vertical', __( 'Drag to move', 'midground-builder' ) ],
			parent: [ 'corner-left-up', __( 'Select parent', 'midground-builder' ) ],
			up: [ 'arrow-up', __( 'Move up', 'midground-builder' ) ],
			down: [ 'arrow-down', __( 'Move down', 'midground-builder' ) ],
			duplicate: [ 'copy', __( 'Duplicate', 'midground-builder' ) ],
			delete: [ 'trash-2', __( 'Delete', 'midground-builder' ) ],
		};
		ov.querySelectorAll( '[data-act]' ).forEach( ( b ) => {
			const [ icon, label ] = labels[ b.dataset.act ];
			b.innerHTML = uiIconSvg( icon );
			b.title = label;
			b.setAttribute( 'aria-label', label );
			b.tabIndex = -1;
		} );
		const cmds = {
			bold: [ 'bold', __( 'Bold', 'midground-builder' ) ],
			italic: [ 'italic', __( 'Italic', 'midground-builder' ) ],
			link: [ 'link', __( 'Link', 'midground-builder' ) ],
			unlink: [ 'unlink', __( 'Remove link', 'midground-builder' ) ],
			insertUnorderedList: [ 'list', __( 'Bulleted list', 'midground-builder' ) ],
			insertOrderedList: [ 'list-ordered', __( 'Numbered list', 'midground-builder' ) ],
			underline: [ 'underline', __( 'Underline', 'midground-builder' ) ],
			strikeThrough: [ 'strikethrough', __( 'Strikethrough', 'midground-builder' ) ],
			justifyLeft: [ 'align-left', __( 'Align left', 'midground-builder' ) ],
			justifyCenter: [ 'align-center', __( 'Center', 'midground-builder' ) ],
			justifyRight: [ 'align-right', __( 'Align right', 'midground-builder' ) ],
			color: [ 'baseline', __( 'Text color', 'midground-builder' ) ],
			removeFormat: [ 'remove-formatting', __( 'Clear formatting', 'midground-builder' ) ],
			done: [ 'check', __( 'Done editing', 'midground-builder' ) ],
		};
		ov.querySelectorAll( '[data-cmd]' ).forEach( ( b ) => {
			const [ icon, label ] = cmds[ b.dataset.cmd ];
			b.innerHTML = uiIconSvg( icon );
			b.title = label;
			b.setAttribute( 'aria-label', label );
		} );
		if ( this.config.contentOnly ) {
			// Client mode: the element bar only selects the parent.
			ov.classList.add( 'is-client' );
		}
		doc.body.appendChild( ov );
		this.ov = ov;
		this.setUiScale( this.uiScale || 1 );
		this.ovHover = ov.querySelector( '.mg-ov__hover' );
		this.ovSel = ov.querySelector( '.mg-ov__sel' );
		this.ovDrop = ov.querySelector( '.mg-ov__drop' );
		this.ovInline = ov.querySelector( '.mg-ov__inline' );
		this.handles = this.handles || new Handles( this );
		this.handles.mount( this.ovSel, ov );

		ov.querySelector( '.mg-ov__bar' ).addEventListener( 'pointerdown', ( e ) => {
			const btn = e.target.closest( '[data-act]' );
			if ( btn && btn.dataset.act === 'drag' ) {
				e.preventDefault();
				const id = this.store.get().selection[ 0 ];
				if ( id && this.dnd ) {
					this.dnd.startFromCanvas( e, id );
				}
			}
		} );
		ov.querySelector( '.mg-ov__bar' ).addEventListener( 'click', ( e ) => {
			const btn = e.target.closest( '[data-act]' );
			if ( ! btn ) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			const id = this.store.get().selection[ 0 ];
			if ( ! id ) {
				return;
			}
			switch ( btn.dataset.act ) {
				case 'parent':
					A.selectParent();
					break;
				case 'up':
					A.nudge( id, -1 );
					break;
				case 'down':
					A.nudge( id, 1 );
					break;
				case 'duplicate':
					A.duplicateElement( id );
					break;
				case 'delete':
					A.removeElement( id );
					break;
			}
		} );
		this.ovInline.setAttribute( 'aria-label', __( 'Text formatting', 'midground-builder' ) );
		this.ovPart = ov.querySelector( '.mg-ov__part' );
		this.ovPart.addEventListener( 'click', ( e ) => {
			if ( e.target.closest( '.mg-ov__part-btn' ) && this.partShown ) {
				A.openSitePart( this.partShown.type );
			}
		} );
		this.ovBlock = ov.querySelector( '.mg-ov__block' );
		this.ovBlock.setAttribute( 'aria-label', __( 'Paragraph or heading', 'midground-builder' ) );
		this.ovPalette = ov.querySelector( '.mg-ov__palette' );
		this.ovInline.addEventListener( 'mousedown', ( e ) => {
			if ( e.target.closest( 'select' ) ) {
				this.saveInlineRange();
			} else {
				e.preventDefault();
			}
		} );
		this.ovInline.addEventListener( 'click', ( e ) => {
			const swatch = e.target.closest( '[data-color]' );
			if ( swatch ) {
				this.inlineColor( swatch.dataset.color );
				return;
			}
			const btn = e.target.closest( '[data-cmd]' );
			if ( btn ) {
				this.inlineCommand( btn.dataset.cmd );
			}
		} );
		this.ovBlock.addEventListener( 'change', () => this.inlineBlock( this.ovBlock.value ) );
	}

	/**
	 * The preview may be scaled to fit; counter-scale the on-page controls.
	 *
	 * @param {number} scale Scale of the frame (1 = actual size).
	 */
	setUiScale( scale ) {
		this.uiScale = scale > 0 ? scale : 1;
		if ( this.ov ) {
			this.ov.style.setProperty( '--mg-ov-k', String( 1 / this.uiScale ) );
			this.updateOverlay();
		}
	}

	/**
	 * The site header or footer around the document at an element, if any
	 * (a Midground header/footer template, or the theme's own).
	 *
	 * @param {Element} target Element.
	 * @return {?{el: Element, type: string, template: number}} Part.
	 */
	partAt( target ) {
		const el = target && target.closest ? target.closest( '[data-mg-location="header"], [data-mg-location="footer"], #masthead, #colophon' ) : null;
		// Editing the header itself: it is the document, not something around it.
		if ( ! el || ! this.rootEl || el.contains( this.rootEl ) || ! this.config.site || ! this.config.site.supported ) {
			return null;
		}
		const type = el.matches( '[data-mg-location="footer"], #colophon' ) ? 'footer' : 'header';
		return { el, type, template: Number( el.getAttribute( 'data-mg-template' ) || 0 ) };
	}

	/** The "Edit header/footer" chip for a clicked part. */
	drawPart() {
		const p = this.partShown;
		if ( ! p || ! p.el.isConnected || ( this.store.get().selection[ 0 ] || null ) !== p.sel || this.editing ) {
			setHidden( this.ovPart, true );
			this.partShown = null;
			return;
		}
		const site = this.store.get().site || this.config.site || {};
		const exists = !! ( site.parts && site.parts[ p.type ] ) && !! p.template;
		const header = p.type === 'header';
		setText(
			this.ovPart.querySelector( '.mg-ov__part-label' ),
			exists
				? ( header ? __( 'Header · shown on every page', 'midground-builder' ) : __( 'Footer · shown on every page', 'midground-builder' ) )
				: ( header ? __( 'The theme’s header', 'midground-builder' ) : __( 'The theme’s footer', 'midground-builder' ) )
		);
		const btn = this.ovPart.querySelector( '.mg-ov__part-btn' );
		setText(
			btn,
			exists
				? ( header ? __( 'Edit header', 'midground-builder' ) : __( 'Edit footer', 'midground-builder' ) )
				: ( header ? __( 'Design your own header', 'midground-builder' ) : __( 'Design your own footer', 'midground-builder' ) )
		);
		const r = p.el.getBoundingClientRect();
		const k = 1 / ( this.uiScale || 1 );
		setHidden( this.ovPart, false );
		const h = this.ovPart.offsetHeight * k;
		const w = this.ovPart.offsetWidth * k;
		const top = header ? Math.max( 8, r.bottom - h / 2 ) : Math.max( 8, r.top - h / 2 );
		const left = Math.max( 8, Math.min( r.left + ( r.width - w ) / 2, this.win.innerWidth - w - 8 ) );
		setStyle( this.ovPart, 'transform', `translate(${ Math.round( left ) }px, ${ Math.round( Math.min( top, this.win.innerHeight - h - 8 ) ) }px)` + ( k !== 1 ? ` scale(${ k })` : '' ) );
	}

	setHover( id ) {
		this.hoverId = id;
		this.updateOverlay();
	}

	updateOverlay() {
		if ( this.overlayFrame || ! this.ov ) {
			return;
		}
		this.overlayFrame = this.win.requestAnimationFrame( () => {
			this.overlayFrame = 0;
			this.drawOverlay();
		} );
	}

	drawOverlay() {
		const state = this.store.get();
		const selId = state.selection[ 0 ];
		const place = ( box, el ) => {
			if ( ! el || ! el.isConnected ) {
				setStyle( box, 'display', 'none' );
				return null;
			}
			const r = el.getBoundingClientRect();
			if ( ! r.width && ! r.height ) {
				setStyle( box, 'display', 'none' );
				return null;
			}
			setStyle( box, 'display', 'block' );
			setStyle( box, 'transform', `translate(${ Math.round( r.left ) }px, ${ Math.round( r.top ) }px)` );
			setStyle( box, 'width', Math.round( r.width ) + 'px' );
			setStyle( box, 'height', Math.round( r.height ) + 'px' );
			return r;
		};
		const selEl = selId ? this.els.get( selId ) : null;
		const rect = place( this.ovSel, selEl );
		this.handles.draw( rect && Ops.findNode( state.doc.content, selId ), selEl, rect );
		if ( rect ) {
			const node = Ops.findNode( state.doc.content, selId );
			setText( this.ovSel.querySelector( '.mg-ov__name' ), A.nodeLabel( node ) );
			this.ovSel.classList.toggle( 'is-locked', !! ( node && node.locked ) );
			this.ovSel.classList.toggle( 'is-bottom', rect.top < 34 / ( this.uiScale || 1 ) );
			this.ovSel.classList.toggle( 'is-editing', !! this.editing );
		}
		const hoverEl = this.hoverId && this.hoverId !== selId ? this.els.get( this.hoverId ) : null;
		const partEl = ! hoverEl && this.hoverPart && ( ! this.partShown || this.partShown.el !== this.hoverPart.el ) ? this.hoverPart.el : null;
		const hr = place( this.ovHover, hoverEl || partEl );
		this.ovHover.classList.toggle( 'is-part', !! partEl );
		if ( hr && hoverEl ) {
			const node = Ops.findNode( state.doc.content, this.hoverId );
			setText( this.ovHover.querySelector( '.mg-ov__tag' ), A.nodeLabel( node ) );
		} else if ( hr && partEl ) {
			setText( this.ovHover.querySelector( '.mg-ov__tag' ), this.hoverPart.type === 'footer' ? __( 'Footer – click to edit', 'midground-builder' ) : __( 'Header – click to edit', 'midground-builder' ) );
		}
		this.drawPart();
		if ( this.editing && this.editing.el.isConnected ) {
			const r = this.editing.el.getBoundingClientRect();
			setHidden( this.ovInline, false );
			this.ovInline.classList.toggle( 'is-rich', this.editing.rich );
			const k = 1 / ( this.uiScale || 1 );
			const w = this.ovInline.offsetWidth * k;
			const h = this.ovInline.offsetHeight * k;
			const top = r.top > h + 12 ? r.top - h - 6 : r.bottom + 8;
			const left = Math.max( 8, Math.min( Math.round( r.left ), Math.round( this.win.innerWidth - w - 8 ) ) );
			setStyle( this.ovInline, 'transform', `translate(${ left }px, ${ Math.round( top ) }px)` + ( k !== 1 ? ` scale(${ k })` : '' ) );
		} else {
			setHidden( this.ovInline, true );
		}
		if ( this.drop ) {
			const d = this.drop;
			setStyle( this.ovDrop, 'display', 'block' );
			if ( this.ovDrop.className !== 'mg-ov__drop is-' + d.kind ) {
				this.ovDrop.className = 'mg-ov__drop is-' + d.kind;
			}
			setStyle( this.ovDrop, 'transform', `translate(${ Math.round( d.rect.left ) }px, ${ Math.round( d.rect.top ) }px)` );
			setStyle( this.ovDrop, 'width', Math.round( d.rect.width ) + 'px' );
			setStyle( this.ovDrop, 'height', Math.round( d.rect.height ) + 'px' );
		} else {
			setStyle( this.ovDrop, 'display', 'none' );
		}
	}

	reveal( id ) {
		const el = this.els.get( id );
		if ( ! el || ! el.isConnected ) {
			return;
		}
		const r = el.getBoundingClientRect();
		const vh = this.win.innerHeight;
		if ( r.top < 60 || r.top > vh - 80 ) {
			this.win.scrollTo( { top: this.win.scrollY + r.top - Math.min( 120, vh * 0.2 ), behavior: 'smooth' } );
		}
	}

	/* ---------- Events inside the frame ---------- */

	bindEvents() {
		const doc = this.doc;
		const win = this.win;
		win.addEventListener( 'scroll', () => this.updateOverlay(), { passive: true } );
		win.addEventListener( 'resize', () => this.updateOverlay(), { passive: true } );
		doc.addEventListener(
			'click',
			( e ) => this.onClick( e ),
			true
		);
		// iPhones and iPads turn a tap into a click only where a click listener sits on the
		// element or an ancestor below the document; this one lets taps select any element.
		if ( doc.body ) {
			doc.body.addEventListener( 'click', () => {} );
		}
		doc.addEventListener( 'dblclick', ( e ) => this.onDblClick( e ), true );
		// Touch screens get no hover outline: on iPhones and iPads a change on hover turns the
		// first tap into a hover, and the element would need a second tap to be selected.
		const pointer = ( e ) => {
			this.pointerType = e.pointerType;
		};
		doc.addEventListener( 'pointerdown', pointer, true );
		doc.addEventListener( 'pointermove', pointer, { capture: true, passive: true } );
		doc.addEventListener(
			'mousemove',
			( e ) => {
				if ( this.drop || this.pointerType === 'touch' ) {
					return;
				}
				const el = e.target.closest && e.target.closest( '[data-mg-id]' );
				const id = el && this.rootEl.contains( el ) ? el.getAttribute( 'data-mg-id' ) : null;
				const part = id ? null : this.partAt( e.target );
				if ( ( part && part.el ) !== ( this.hoverPart && this.hoverPart.el ) ) {
					this.hoverPart = part;
					this.updateOverlay();
				}
				if ( id !== this.hoverId ) {
					this.setHover( id );
				}
			},
			{ passive: true }
		);
		doc.addEventListener( 'mouseleave', () => this.setHover( null ) );
		doc.addEventListener( 'submit', ( e ) => {
			if ( ! this.editing ) {
				e.preventDefault();
			}
		}, true );
		doc.addEventListener( 'keydown', ( e ) => {
			// An extension's canvas mode (a special view of part of the page) ends with Escape.
			if ( e.key === 'Escape' && this.store.get().canvasMode ) {
				e.preventDefault();
				this.store.set( { canvasMode: null } );
				return;
			}
			if ( this.editing ) {
				this.onInlineKey( e );
				return;
			}
			// Forward shortcuts to the editor.
			if ( this.onKeyDown ) {
				this.onKeyDown( e );
			}
		} );
		// Keep overlay in sync while effects animate on scroll.
		const loop = () => {
			if ( ! this.win ) {
				return;
			}
			if ( this.store.get().selection.length || this.hoverId ) {
				this.drawOverlay();
			}
			this.loopTimer = setTimeout( () => win.requestAnimationFrame( loop ), 120 );
		};
		loop();
	}

	onClick( e ) {
		if ( this.ov && this.ov.contains( e.target ) ) {
			return;
		}
		if ( this.editing && this.editing.el.contains( e.target ) ) {
			return;
		}
		if ( this.suppressClick ) {
			this.suppressClick = false;
			e.preventDefault();
			e.stopPropagation();
			return;
		}
		const el = e.target.closest ? e.target.closest( '[data-mg-id]' ) : null;
		const inRoot = el && this.rootEl.contains( el );
		// Never follow links or trigger buttons while editing the page.
		if ( e.target.closest && e.target.closest( 'a, button, input[type=submit], summary, label' ) ) {
			e.preventDefault();
		}
		if ( this.editing ) {
			this.stopInline();
		}
		if ( inRoot ) {
			e.preventDefault();
			e.stopPropagation();
			A.select( el.getAttribute( 'data-mg-id' ), { reveal: false } );
		} else if ( this.rootEl.contains( e.target ) ) {
			A.select( null );
		} else {
			// Header/footer and theme areas are not part of this document.
			e.preventDefault();
			const part = this.partAt( e.target );
			if ( part ) {
				// Keep the selection: the chip goes away when something else is selected.
				this.partShown = { ...part, sel: this.store.get().selection[ 0 ] || null };
				this.updateOverlay();
				return;
			}
			if ( ! this.outsideHintShown ) {
				this.outsideHintShown = true;
				A.notify( __( 'That part is not in this document. Headers, footers and templates are in the Site panel.', 'midground-builder' ) );
			}
		}
	}

	onDblClick( e ) {
		const inline = e.target.closest && e.target.closest( '[data-mg-inline]' );
		if ( ! inline || ! this.rootEl.contains( inline ) ) {
			return;
		}
		const owner = inline.closest( '[data-mg-id]' );
		if ( ! owner ) {
			return;
		}
		e.preventDefault();
		this.startInline( owner.getAttribute( 'data-mg-id' ), inline, e );
	}

	/* ---------- Inline text editing ---------- */

	startInline( id, el, event ) {
		const node = Ops.findNode( this.store.get().doc.content, id );
		if ( ! node || node.locked ) {
			return;
		}
		const prop = el.getAttribute( 'data-mg-inline' );
		const def = this.defs[ node.type ];
		const schema = def && def.props[ prop ];
		if ( ! schema ) {
			return;
		}
		const value = node.props[ prop ];
		if ( value && typeof value === 'object' && value.dyn ) {
			A.notify( __( 'This text comes from dynamic data. Change the source in the settings panel.', 'midground-builder' ) );
			return;
		}
		A.select( id, { reveal: false } );
		const rich = schema.type === 'richtext';
		// Headings typed into a Text element become Heading elements (see stopInline).
		const headings = rich && node.type === 'text';
		this.editing = { id, el, prop, rich, headings, original: el.innerHTML };
		this.fillBlockSelect( headings );
		this.ovPalette.hidden = true;
		el.setAttribute( 'contenteditable', 'true' );
		el.setAttribute( 'spellcheck', 'true' );
		el.classList.add( 'mg-is-inline-editing' );
		try {
			this.doc.execCommand( 'defaultParagraphSeparator', false, 'p' );
		} catch ( err ) {}
		el.focus();
		// Place the caret where the user clicked.
		if ( event && this.doc.caretRangeFromPoint ) {
			const range = this.doc.caretRangeFromPoint( event.clientX, event.clientY );
			if ( range ) {
				const sel = this.win.getSelection();
				sel.removeAllRanges();
				sel.addRange( range );
			}
		}
		this.onInput = () => {
			clearTimeout( this.inlineTimer );
			this.inlineTimer = setTimeout( () => this.commitInline(), 250 );
		};
		this.onPaste = ( e ) => {
			e.preventDefault();
			const data = e.clipboardData || this.win.clipboardData;
			const html = rich ? data.getData( 'text/html' ) : '';
			if ( html ) {
				this.doc.execCommand( 'insertHTML', false, sanitizeRich( html, true ) );
			} else {
				this.doc.execCommand( 'insertText', false, data.getData( 'text/plain' ) );
			}
		};
		this.onCaret = () => this.trackInlineBlock();
		el.addEventListener( 'input', this.onInput );
		el.addEventListener( 'paste', this.onPaste );
		el.addEventListener( 'keyup', this.onCaret );
		el.addEventListener( 'mouseup', this.onCaret );
		this.onBlur = () => setTimeout( () => {
			if ( this.editing && this.doc.activeElement !== el && ! this.ovInline.contains( this.doc.activeElement ) ) {
				this.stopInline();
			}
		}, 150 );
		el.addEventListener( 'blur', this.onBlur );
		this.store.set( { inlineEditing: id } );
		this.updateOverlay();
	}

	commitInline() {
		if ( ! this.editing ) {
			return;
		}
		const { id, el, prop, rich } = this.editing;
		const html = sanitizeRich( el.innerHTML, rich );
		const node = Ops.findNode( this.store.get().doc.content, id );
		if ( node && node.props[ prop ] !== html ) {
			A.setProp( id, prop, html, { skipRender: [ id ], coalesce: 'inline:' + id + ':' + prop } );
		}
	}

	onInlineKey( e ) {
		if ( e.key === 'Escape' ) {
			e.preventDefault();
			this.stopInline();
			return;
		}
		if ( e.key === 'Enter' && ! this.editing.rich && ! e.shiftKey ) {
			e.preventDefault();
			this.stopInline();
			return;
		}
		const mod = e.ctrlKey || e.metaKey;
		if ( mod && ( e.key === 'b' || e.key === 'i' || e.key === 'u' ) ) {
			e.preventDefault();
			this.inlineCommand( { b: 'bold', i: 'italic', u: 'underline' }[ e.key ] );
		}
		if ( mod && e.key === 'k' ) {
			e.preventDefault();
			this.inlineCommand( 'link' );
		}
	}

	inlineCommand( cmd ) {
		if ( ! this.editing ) {
			return;
		}
		this.restoreInlineRange();
		if ( cmd === 'done' ) {
			this.stopInline();
			return;
		}
		if ( cmd === 'color' ) {
			this.togglePalette();
			return;
		}
		this.ovPalette.hidden = true;
		try {
			this.doc.execCommand( 'styleWithCSS', false, cmd.startsWith( 'justify' ) );
		} catch ( err ) {}
		if ( cmd === 'link' ) {
			const url = this.win.prompt( __( 'Link address (https://…, /page, #section, mailto:)', 'midground-builder' ), 'https://' );
			if ( url && ! /^\s*(javascript|data|vbscript):/i.test( url ) ) {
				this.doc.execCommand( 'createLink', false, url.trim() );
			}
		} else {
			this.doc.execCommand( cmd, false, null );
		}
		this.commitInline();
		this.trackInlineBlock();
	}

	/** Block format choices for the floating toolbar (headings only in Text elements). */
	fillBlockSelect( headings ) {
		const opts = [ [ 'p', __( 'Paragraph', 'midground-builder' ) ] ];
		if ( headings ) {
			for ( let n = 1; n <= 6; n++ ) {
				/* translators: %d: heading level 1–6 */
				opts.push( [ 'h' + n, sprintf( __( 'Heading %d', 'midground-builder' ), n ) ] );
			}
		}
		opts.push( [ 'blockquote', __( 'Quote', 'midground-builder' ) ] );
		this.ovBlock.innerHTML = '';
		opts.forEach( ( [ v, l ] ) => {
			const o = this.doc.createElement( 'option' );
			o.value = v;
			o.textContent = l;
			this.ovBlock.appendChild( o );
		} );
		this.ovBlock.value = 'p';
	}

	trackInlineBlock() {
		if ( ! this.editing ) {
			return;
		}
		this.saveInlineRange();
		const sel = this.win.getSelection();
		let n = sel && sel.anchorNode;
		let value = 'p';
		while ( n && n !== this.editing.el ) {
			if ( n.nodeType === 1 && /^(P|H[1-6]|BLOCKQUOTE)$/.test( n.tagName ) ) {
				value = n.tagName.toLowerCase();
				break;
			}
			n = n.parentNode;
		}
		if ( this.ovBlock.querySelector( `option[value="${ value }"]` ) ) {
			this.ovBlock.value = value;
		}
	}

	saveInlineRange() {
		const sel = this.win && this.win.getSelection();
		if ( this.editing && sel && sel.rangeCount && this.editing.el.contains( sel.anchorNode ) ) {
			this.inlineRange = sel.getRangeAt( 0 ).cloneRange();
		}
	}

	/** Focus the edited text and put the caret back if a toolbar control took it. */
	restoreInlineRange() {
		const el = this.editing.el;
		const sel = this.win.getSelection();
		const inside = sel && sel.rangeCount && el.contains( sel.anchorNode );
		el.focus();
		if ( ! inside && this.inlineRange && el.contains( this.inlineRange.startContainer ) ) {
			sel.removeAllRanges();
			sel.addRange( this.inlineRange );
		}
	}

	inlineBlock( tag ) {
		if ( ! this.editing || ! this.editing.rich ) {
			return;
		}
		this.restoreInlineRange();
		this.doc.execCommand( 'formatBlock', false, '<' + tag + '>' );
		this.commitInline();
		if ( /^h[1-6]$/.test( tag ) && this.editing.headings ) {
			// Becomes a Heading element right away, ready to be styled.
			this.stopInline();
			return;
		}
		this.trackInlineBlock();
	}

	togglePalette() {
		const pal = this.ovPalette;
		if ( ! pal.hidden ) {
			pal.hidden = true;
			return;
		}
		this.saveInlineRange();
		const colors = ( this.store.get().globals || {} ).colors || [];
		pal.innerHTML = '';
		colors.forEach( ( c ) => {
			const b = this.doc.createElement( 'button' );
			b.type = 'button';
			b.className = 'mg-ov__swatch';
			b.dataset.color = `var(--mg-c-${ c.slug })`;
			b.style.background = c.value;
			b.title = c.name;
			b.setAttribute( 'aria-label', c.name );
			pal.appendChild( b );
		} );
		const none = this.doc.createElement( 'button' );
		none.type = 'button';
		none.className = 'mg-ov__swatch is-none';
		none.dataset.color = '';
		none.title = __( 'Remove color', 'midground-builder' );
		none.setAttribute( 'aria-label', none.title );
		none.innerHTML = uiIconSvg( 'x' );
		pal.appendChild( none );
		pal.hidden = false;
	}

	inlineColor( color ) {
		if ( ! this.editing ) {
			return;
		}
		this.ovPalette.hidden = true;
		this.restoreInlineRange();
		if ( color ) {
			applyColor( this.doc, this.editing.el, color );
		} else {
			this.doc.execCommand( 'removeFormat', false, null );
		}
		this.commitInline();
	}

	stopInline() {
		if ( ! this.editing ) {
			return;
		}
		clearTimeout( this.inlineTimer );
		this.commitInline();
		const { el } = this.editing;
		el.removeAttribute( 'contenteditable' );
		el.classList.remove( 'mg-is-inline-editing' );
		el.removeEventListener( 'input', this.onInput );
		el.removeEventListener( 'paste', this.onPaste );
		el.removeEventListener( 'blur', this.onBlur );
		el.removeEventListener( 'keyup', this.onCaret );
		el.removeEventListener( 'mouseup', this.onCaret );
		const { id, prop, headings } = this.editing;
		this.editing = null;
		this.inlineRange = null;
		this.ovPalette.hidden = true;
		this.store.seal();
		this.store.set( { inlineEditing: null } );
		const node = Ops.findNode( this.store.get().doc.content, id );
		if ( headings && node && hasHeadings( node.props[ prop ] ) && A.splitTextHeadings( id ) ) {
			this.updateOverlay();
			return;
		}
		// Re-render once so the server-sanitized output replaces the edited DOM.
		this.render( [ id ] );
		this.updateOverlay();
	}

	/* ---------- Drop targets ---------- */

	/**
	 * Compute a drop target at frame coordinates.
	 *
	 * @param {number} x        X in frame viewport px.
	 * @param {number} y        Y in frame viewport px.
	 * @param {string} type     Element type being dragged.
	 * @param {string} movingId Id of the node being moved (null for new).
	 */
	dropAt( x, y, type, movingId ) {
		const content = this.store.get().doc.content;
		const hit = this.doc.elementFromPoint( x, y );
		let el = hit && hit.closest ? hit.closest( '[data-mg-id]' ) : null;
		if ( el && ! this.rootEl.contains( el ) ) {
			el = null;
		}
		if ( ! el ) {
			return this.rootDrop( y, type );
		}
		let id = el.getAttribute( 'data-mg-id' );
		// Never drop into the dragged element itself.
		if ( movingId && ( id === movingId || Ops.isDescendant( content, movingId, id ) ) ) {
			const loc = Ops.locate( content, movingId );
			if ( ! loc ) {
				return null;
			}
			id = movingId;
			el = this.els.get( movingId );
		}
		// Walk up until something can take the element.
		let node = Ops.findNode( content, id );
		while ( node ) {
			const def = this.defs[ node.type ];
			const nodeEl = this.els.get( node.id );
			const r = nodeEl ? nodeEl.getBoundingClientRect() : null;
			const edge = r ? Math.min( 14, r.height / 4 ) : 0;
			const inside = r && y > r.top + edge && y < r.bottom - edge;
			if ( def && def.children && inside && node.id !== movingId && Ops.accepts( this.defs, node.type, type ) && ! node.locked ) {
				return this.intoContainer( node, x, y, movingId );
			}
			const loc = Ops.locate( content, node.id );
			if ( ! loc ) {
				return null;
			}
			const parentType = loc.parentId === 'root' ? 'root' : Ops.findNode( content, loc.parentId ).type;
			if ( Ops.accepts( this.defs, parentType, type ) && r ) {
				const horizontal = this.isHorizontal( loc.parentId );
				const after = horizontal ? x > r.left + r.width / 2 : y > r.top + r.height / 2;
				return this.besideTarget( loc, r, after, horizontal );
			}
			node = loc.parentId === 'root' ? null : Ops.findNode( content, loc.parentId );
		}
		return this.rootDrop( y, type );
	}

	isHorizontal( parentId ) {
		const slot = this.slotFor( parentId );
		if ( ! slot ) {
			return false;
		}
		const cs = this.win.getComputedStyle( slot );
		if ( cs.display.includes( 'flex' ) ) {
			return cs.flexDirection.startsWith( 'row' );
		}
		if ( cs.display.includes( 'grid' ) ) {
			return cs.gridTemplateColumns.split( ' ' ).length > 1;
		}
		return false;
	}

	besideTarget( loc, r, after, horizontal ) {
		const index = loc.index + ( after ? 1 : 0 );
		const rect = horizontal
			? { left: after ? r.right - 2 : r.left - 2, top: r.top, width: 4, height: r.height }
			: { left: r.left, top: after ? r.bottom - 2 : r.top - 2, width: r.width, height: 4 };
		return { parentId: loc.parentId, index, rect, kind: horizontal ? 'vline' : 'line' };
	}

	intoContainer( node, x, y, movingId ) {
		const kids = ( node.children || [] ).filter( ( c ) => c.id !== movingId );
		const slot = this.slotFor( node.id ) || this.els.get( node.id );
		const sr = slot.getBoundingClientRect();
		if ( ! kids.length ) {
			return { parentId: node.id, index: 0, rect: sr, kind: 'box' };
		}
		const horizontal = this.isHorizontal( node.id );
		let index = node.children.length;
		let rect = null;
		for ( let i = 0; i < node.children.length; i++ ) {
			const child = node.children[ i ];
			if ( child.id === movingId ) {
				continue;
			}
			const el = this.els.get( child.id );
			if ( ! el ) {
				continue;
			}
			const r = el.getBoundingClientRect();
			const before = horizontal ? ( y < r.bottom && x < r.left + r.width / 2 ) || y < r.top : y < r.top + r.height / 2;
			if ( before ) {
				index = i;
				rect = horizontal ? { left: r.left - 2, top: r.top, width: 4, height: r.height } : { left: r.left, top: r.top - 2, width: r.width, height: 4 };
				break;
			}
			rect = horizontal ? { left: r.right - 2, top: r.top, width: 4, height: r.height } : { left: r.left, top: r.bottom - 2, width: r.width, height: 4 };
		}
		return { parentId: node.id, index, rect, kind: horizontal ? 'vline' : 'line' };
	}

	rootDrop( y, type ) {
		const content = this.store.get().doc.content;
		const slotRect = this.rootSlot.getBoundingClientRect();
		let index = content.length;
		let rect = { left: slotRect.left, top: slotRect.bottom - 2, width: slotRect.width, height: 4 };
		for ( let i = 0; i < content.length; i++ ) {
			const el = this.els.get( content[ i ].id );
			if ( ! el ) {
				continue;
			}
			const r = el.getBoundingClientRect();
			if ( y < r.top + r.height / 2 ) {
				index = i;
				rect = { left: r.left, top: r.top - 2, width: r.width, height: 4 };
				break;
			}
			rect = { left: r.left, top: r.bottom - 2, width: r.width, height: 4 };
		}
		if ( ! content.length ) {
			rect = { left: slotRect.left, top: slotRect.top, width: slotRect.width, height: Math.max( 80, slotRect.height ) };
			return { parentId: 'root', index: 0, rect, kind: 'box', wrap: this.defs[ type ] && this.defs[ type ].category !== 'layout' };
		}
		return { parentId: 'root', index, rect, kind: 'line', wrap: this.defs[ type ] && this.defs[ type ].category !== 'layout' };
	}

	showDrop( target ) {
		this.drop = target;
		this.updateOverlay();
	}

	/** Scroll the frame when dragging near its edges. */
	autoScroll( y ) {
		const vh = this.win.innerHeight;
		const zone = 70;
		let dy = 0;
		if ( y < zone ) {
			dy = -Math.ceil( ( zone - y ) / 4 );
		} else if ( y > vh - zone ) {
			dy = Math.ceil( ( y - ( vh - zone ) ) / 4 );
		}
		if ( dy ) {
			this.win.scrollBy( 0, dy );
		}
		return dy;
	}

	destroy() {
		this.unsub();
		clearTimeout( this.loopTimer );
	}
}
