/**
 * Pointer-based drag and drop (mouse, touch and pen).
 *
 * Sources: palette tiles and layer rows (in the editor document) and the
 * selection handle (inside the canvas frame). Targets: the canvas (via the
 * canvas controller) and the layers tree. Touch drags start after a short
 * press so that panels still scroll with a finger. Escape cancels.
 */
import { __, sprintf } from '@wordpress/i18n';
import * as A from './actions.js';
import * as Ops from '../shared/doc-ops.js';

const MOVE_THRESHOLD = 5;
const TOUCH_DELAY = 280;

export class DragDrop {
	constructor( store, canvas ) {
		this.store = store;
		this.canvas = canvas;
		this.session = null;
		this.zones = new Set();
		this.onKey = ( e ) => {
			if ( e.key === 'Escape' && this.session ) {
				e.preventDefault();
				this.cancel();
			}
		};
	}

	/** Register an additional drop zone (layers panel). */
	addZone( zone ) {
		this.zones.add( zone );
		return () => this.zones.delete( zone );
	}

	/**
	 * Prepare a drag from an element in the editor document.
	 *
	 * @param {PointerEvent} e       Pointer down event.
	 * @param {Object}       payload { kind: 'new', type } | { kind: 'move', id }.
	 * @param {Function}     onClick Called instead when the pointer did not move (tap/click).
	 */
	press( e, payload, onClick ) {
		if ( e.button !== undefined && e.button !== 0 ) {
			return;
		}
		const source = e.currentTarget;
		const touch = e.pointerType === 'touch';
		const start = { x: e.clientX, y: e.clientY };
		let started = false;
		let timer = null;
		const pointerId = e.pointerId;

		const begin = () => {
			started = true;
			try {
				source.setPointerCapture( pointerId );
			} catch ( err ) {}
			this.begin( payload, source, start.x, start.y, 'editor' );
		};
		if ( touch ) {
			timer = setTimeout( begin, TOUCH_DELAY );
		}
		const move = ( ev ) => {
			if ( ev.pointerId !== pointerId ) {
				return;
			}
			if ( ! started ) {
				const dist = Math.hypot( ev.clientX - start.x, ev.clientY - start.y );
				if ( touch ) {
					if ( dist > 10 ) {
						// The finger is scrolling the panel.
						clearTimeout( timer );
						cleanup();
					}
					return;
				}
				if ( dist < MOVE_THRESHOLD ) {
					return;
				}
				begin();
			}
			ev.preventDefault();
			this.move( ev.clientX, ev.clientY, 'editor' );
		};
		const up = ( ev ) => {
			if ( ev.pointerId !== pointerId ) {
				return;
			}
			clearTimeout( timer );
			cleanup();
			if ( started ) {
				this.finish();
			} else if ( onClick && ev.type === 'pointerup' ) {
				onClick();
			}
		};
		const cleanup = () => {
			source.removeEventListener( 'pointermove', move );
			source.removeEventListener( 'pointerup', up );
			source.removeEventListener( 'pointercancel', up );
			window.removeEventListener( 'pointerup', up );
		};
		source.addEventListener( 'pointermove', move );
		source.addEventListener( 'pointerup', up );
		source.addEventListener( 'pointercancel', up );
		window.addEventListener( 'pointerup', up );
	}

	/** Drag started from the selection handle inside the canvas frame. */
	startFromCanvas( e, id ) {
		const handle = e.target.closest( 'button' ) || e.target;
		const node = A.selectedNode();
		if ( node && node.locked ) {
			A.notify( __( 'This element is locked.', 'midground-builder' ), 'warning' );
			return;
		}
		try {
			handle.setPointerCapture( e.pointerId );
		} catch ( err ) {}
		this.begin( { kind: 'move', id }, handle, e.clientX, e.clientY, 'frame' );
		const move = ( ev ) => {
			ev.preventDefault();
			this.move( ev.clientX, ev.clientY, 'frame' );
		};
		const up = () => {
			handle.removeEventListener( 'pointermove', move );
			handle.removeEventListener( 'pointerup', up );
			handle.removeEventListener( 'pointercancel', up );
			this.canvas.suppressClick = true;
			this.finish();
		};
		handle.addEventListener( 'pointermove', move );
		handle.addEventListener( 'pointerup', up );
		handle.addEventListener( 'pointercancel', up );
	}

	begin( payload, source, x, y, space ) {
		const type = payload.kind === 'new' ? payload.type : this.typeOf( payload.id );
		this.session = { payload, type, target: null, source, space };
		const ghost = document.createElement( 'div' );
		ghost.className = 'mg-drag-ghost';
		ghost.textContent = payload.kind === 'new' ? window.MidgroundEditorConfig.elements[ type ]?.label || type : A.nodeLabel( this.nodeOf( payload.id ) );
		document.body.appendChild( ghost );
		this.session.ghost = ghost;
		document.body.classList.add( 'mg-is-dragging' );
		document.addEventListener( 'keydown', this.onKey, true );
		this.store.set( { dragging: payload } );
		this.move( x, y, space );
	}

	nodeOf( id ) {
		return Ops.findNode( this.store.get().doc.content, id );
	}

	typeOf( id ) {
		const n = this.nodeOf( id );
		return n ? n.type : null;
	}

	move( x, y, space ) {
		const s = this.session;
		if ( ! s ) {
			return;
		}
		const iframe = this.canvas.iframe;
		const frameRect = iframe.getBoundingClientRect();
		const scale = frameRect.width / ( iframe.offsetWidth || frameRect.width ) || 1;
		// Convert to editor-document coordinates for the ghost.
		let ex = x;
		let ey = y;
		let fx = x;
		let fy = y;
		if ( space === 'frame' ) {
			ex = frameRect.left + x * scale;
			ey = frameRect.top + y * scale;
		} else {
			fx = ( x - frameRect.left ) / scale;
			fy = ( y - frameRect.top ) / scale;
		}
		s.ghost.style.transform = `translate(${ ex + 12 }px, ${ ey + 12 }px)`;

		let target = null;
		// Layers panel and other zones (editor space only).
		for ( const zone of this.zones ) {
			if ( zone.contains( ex, ey ) ) {
				target = zone.targetAt( ex, ey, s.type, s.payload.kind === 'move' ? s.payload.id : null );
				target = target ? { ...target, zone } : null;
				s.target = target;
				this.canvas.showDrop( null );
				this.zones.forEach( ( z ) => z !== zone && z.show( null ) );
				zone.show( target );
				return;
			}
		}
		this.zones.forEach( ( z ) => z.show( null ) );
		const inFrame = fx >= 0 && fy >= 0 && fx <= iframe.offsetWidth && fy <= iframe.offsetHeight;
		if ( inFrame && this.canvas.doc ) {
			this.canvas.autoScroll( fy );
			target = this.canvas.dropAt( fx, fy, s.type, s.payload.kind === 'move' ? s.payload.id : null );
		}
		s.target = target;
		this.canvas.showDrop( target );
		s.ghost.classList.toggle( 'is-invalid', ! target );
	}

	finish() {
		const s = this.session;
		if ( ! s ) {
			return;
		}
		this.cleanup();
		const t = s.target;
		if ( ! t ) {
			return;
		}
		if ( s.payload.kind === 'new' ) {
			A.addElement( s.type, { parentId: t.parentId, index: t.index, wrap: t.wrap } );
		} else {
			if ( t.wrap && t.parentId === 'root' ) {
				// Moving content to the page level keeps it as is; sections are added only for new elements.
				t.wrap = false;
			}
			if ( A.moveElement( s.payload.id, t.parentId, t.index ) ) {
				A.announce( sprintf( /* translators: %s: element name */ __( '%s moved', 'midground-builder' ), A.nodeLabel( this.nodeOf( s.payload.id ) ) ) );
			}
		}
	}

	cancel() {
		this.cleanup();
		A.notify( __( 'Drag cancelled', 'midground-builder' ) );
	}

	cleanup() {
		const s = this.session;
		this.session = null;
		if ( s && s.ghost ) {
			s.ghost.remove();
		}
		document.body.classList.remove( 'mg-is-dragging' );
		document.removeEventListener( 'keydown', this.onKey, true );
		this.canvas.showDrop( null );
		this.zones.forEach( ( z ) => z.show( null ) );
		this.store.set( { dragging: null } );
	}
}
