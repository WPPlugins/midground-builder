/**
 * Drag handles on the selected element: resize (width in %, height in px) and
 * spacing (padding on all sides, margin above and below). Values go into the
 * style bucket of the screen size being edited, like changes in the Style tab.
 *
 * Snapping: widths snap to whole percent and to common fractions, pixel values
 * to a 4px grid. Hold Shift for free values, Alt to change both opposite sides.
 * Double-click a handle to remove that value for the current screen size.
 */
import { __, sprintf } from '@wordpress/i18n';
import * as Ops from '../shared/doc-ops.js';
import * as A from './actions.js';
import { keyTarget } from './computed.js';

/** Set a style only when it changes (the handles are redrawn often; see canvas.js). */
function setStyle( el, prop, value ) {
	const last = el.__mgStyle || ( el.__mgStyle = {} );
	if ( last[ prop ] !== value ) {
		last[ prop ] = value;
		el.style[ prop ] = value;
	}
}

/** Elements whose height handle sets a fixed height (others get a minimum height). */
const FIXED_HEIGHT = new Set( [ 'image', 'video', 'spacer', 'model3d', 'featured-image' ] );
const FRACTIONS = [ 25, 100 / 3, 50, 200 / 3, 75, 100 ];
const SIDES = [ 'top', 'right', 'bottom', 'left' ];
const cap = ( s ) => s[ 0 ].toUpperCase() + s.slice( 1 );

function labels() {
	return {
		width: __( 'Width', 'midground-builder' ),
		maxWidth: __( 'Max width', 'midground-builder' ),
		height: __( 'Height', 'midground-builder' ),
		minHeight: __( 'Min height', 'midground-builder' ),
		paddingTop: __( 'Padding top', 'midground-builder' ),
		paddingRight: __( 'Padding right', 'midground-builder' ),
		paddingBottom: __( 'Padding bottom', 'midground-builder' ),
		paddingLeft: __( 'Padding left', 'midground-builder' ),
		marginTop: __( 'Margin top', 'midground-builder' ),
		marginBottom: __( 'Margin bottom', 'midground-builder' ),
	};
}

const px = ( v ) => parseFloat( v ) || 0;
const snapPx = ( v, free ) => ( free ? Math.round( v ) : Math.round( v / 4 ) * 4 );

function snapPercent( v, free ) {
	if ( free ) {
		return Math.round( v * 10 ) / 10;
	}
	for ( const f of FRACTIONS ) {
		if ( Math.abs( v - f ) < 1.5 ) {
			return Math.round( f * 100 ) / 100;
		}
	}
	return Math.round( v );
}

export class Handles {
	constructor( canvas ) {
		this.canvas = canvas;
		this.drag = null;
		this.frame = 0;
	}

	/** Build the handle elements inside the selection box. */
	mount( sel, ov ) {
		const doc = sel.ownerDocument;
		const box = doc.createElement( 'div' );
		box.className = 'mg-ov__handles';
		box.innerHTML =
			'<div class="mg-ov__space is-padding"></div><div class="mg-ov__space is-margin"></div>' +
			'<span class="mg-ov__h is-w" data-key="w"></span>' +
			'<span class="mg-ov__h is-h" data-key="h"></span>' +
			'<span class="mg-ov__h is-wh" data-key="wh"></span>' +
			SIDES.map( ( s ) => `<span class="mg-ov__sp is-pad is-${ s }" data-key="padding${ cap( s ) }"></span>` ).join( '' ) +
			'<span class="mg-ov__sp is-mar is-top" data-key="marginTop"></span>' +
			'<span class="mg-ov__sp is-mar is-bottom" data-key="marginBottom"></span>';
		sel.appendChild( box );
		const tip = doc.createElement( 'div' );
		tip.className = 'mg-ov__tip';
		tip.hidden = true;
		ov.appendChild( tip );
		this.box = box;
		this.tip = tip;
		this.padBox = box.querySelector( '.is-padding' );
		this.marBox = box.querySelector( '.is-margin' );
		const titles = {
			w: __( 'Drag to change the width (Shift: free, double-click: reset)', 'midground-builder' ),
			h: __( 'Drag to change the height (Shift: free, double-click: reset)', 'midground-builder' ),
			wh: __( 'Drag to change width and height', 'midground-builder' ),
		};
		box.querySelectorAll( '[data-key]' ).forEach( ( h ) => {
			h.title = titles[ h.dataset.key ] || sprintf(
				/* translators: %s: e.g. "Padding top" */
				__( '%s: drag to change (Alt: both sides, Shift: free, double-click: reset)', 'midground-builder' ),
				labels()[ h.dataset.key ]
			);
			h.addEventListener( 'pointerdown', ( e ) => this.start( e, h.dataset.key ) );
			h.addEventListener( 'dblclick', ( e ) => this.reset( e, h.dataset.key ) );
		} );
		box.addEventListener( 'pointerover', ( e ) => {
			const k = e.target.dataset && e.target.dataset.key;
			box.classList.toggle( 'show-padding', !! k && k.startsWith( 'padding' ) );
			box.classList.toggle( 'show-margin', !! k && k.startsWith( 'margin' ) );
		} );
		box.addEventListener( 'pointerout', () => {
			if ( ! this.drag ) {
				box.classList.remove( 'show-padding', 'show-margin' );
			}
		} );
	}

	/**
	 * Place handles and spacing areas for the selected element (called on each overlay draw).
	 *
	 * @param {?Object}      node Selected node (null hides the handles).
	 * @param {?HTMLElement} el   Its element in the canvas.
	 * @param {?DOMRect}     rect Its box.
	 */
	draw( node, el, rect ) {
		const box = this.box;
		if ( ! box ) {
			return;
		}
		const c = this.canvas;
		const state = c.store.get();
		const show = node && el && rect && ! node.locked && ! c.editing && ! state.canvasMode && state.selection.length === 1 && ! c.config.contentOnly;
		if ( box.hidden !== ! show ) {
			box.hidden = ! show;
		}
		if ( ! show ) {
			return;
		}
		const cs = c.win.getComputedStyle( el );
		const top = Ops.locate( state.doc.content, node.id );
		box.classList.toggle( 'is-top', !! top && top.parentId === 'root' );
		// Padding handles need room next to the resize handles.
		const k = 1 / ( c.uiScale || 1 );
		box.classList.toggle( 'is-small', rect.width < 90 * k || rect.height < 70 * k );
		const pad = SIDES.map( ( s ) => px( cs[ 'padding' + cap( s ) ] ) );
		const mar = [ px( cs.marginTop ), px( cs.marginBottom ) ];
		setStyle( this.padBox, 'borderWidth', pad.map( ( v ) => v + 'px' ).join( ' ' ) );
		setStyle( this.marBox, 'top', -mar[ 0 ] + 'px' );
		setStyle( this.marBox, 'bottom', -mar[ 1 ] + 'px' );
		setStyle( this.marBox, 'borderWidth', `${ mar[ 0 ] }px 0 ${ mar[ 1 ] }px` );
		// Padding handles sit on the inner edge of the padding, margin handles on the outer edge of the margin.
		const q = ( k ) => box.querySelector( `[data-key="${ k }"]` );
		setStyle( q( 'paddingTop' ), 'top', pad[ 0 ] + 'px' );
		setStyle( q( 'paddingRight' ), 'right', pad[ 1 ] + 'px' );
		setStyle( q( 'paddingBottom' ), 'bottom', pad[ 2 ] + 'px' );
		setStyle( q( 'paddingLeft' ), 'left', pad[ 3 ] + 'px' );
		setStyle( q( 'marginTop' ), 'top', -mar[ 0 ] + 'px' );
		setStyle( q( 'marginBottom' ), 'bottom', -mar[ 1 ] + 'px' );
	}

	/** Which size key a handle edits for this element. */
	sizeKeys( node, el, which ) {
		const cs = this.canvas.win.getComputedStyle( el );
		const device = this.canvas.store.get().device;
		const out = [];
		if ( which.includes( 'w' ) ) {
			// Keep an existing max width model (for example a 900px content column).
			const hasMax = Ops.styleValue( node, 'maxWidth', device ).value !== undefined || cs.maxWidth !== 'none';
			const hasWidth = Ops.styleValue( node, 'width', device ).value !== undefined;
			out.push( hasMax && ! hasWidth ? 'maxWidth' : 'width' );
		}
		if ( which.includes( 'h' ) ) {
			out.push( FIXED_HEIGHT.has( node.type ) ? 'height' : 'minHeight' );
		}
		return out;
	}

	start( e, handle ) {
		const c = this.canvas;
		const id = c.store.get().selection[ 0 ];
		const node = id && Ops.findNode( c.store.get().doc.content, id );
		const el = id && c.els.get( id );
		if ( ! node || ! el || node.locked ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		e.target.setPointerCapture( e.pointerId );
		const def = c.defs[ node.type ] || {};
		const spec = ( c.config.styleSpec || {} ).keys || {};
		const keys = handle === 'w' || handle === 'h' || handle === 'wh' ? this.sizeKeys( node, el, handle ) : [ handle ];
		const measure = keys.map( ( key ) => {
			const ks = spec[ key ] || {};
			const target = keyTarget( el, key, ks, def ).target || el;
			const r = target.getBoundingClientRect();
			const cs = c.win.getComputedStyle( target );
			const m = { key, target };
			if ( key === 'width' || key === 'maxWidth' ) {
				const parent = target.parentElement;
				const pcs = c.win.getComputedStyle( parent );
				const pr = parent.getBoundingClientRect();
				m.parentWidth = Math.max( 1, pr.width - px( pcs.paddingLeft ) - px( pcs.paddingRight ) - px( pcs.borderLeftWidth ) - px( pcs.borderRightWidth ) );
				// A centered element grows on both sides: move the edge with the pointer.
				const left = r.left - pr.left - px( pcs.paddingLeft );
				const right = pr.right - px( pcs.paddingRight ) - r.right;
				m.factor = left > 2 && Math.abs( left - right ) < 2 ? 2 : 1;
				m.extra = cs.boxSizing === 'content-box' ? px( cs.paddingLeft ) + px( cs.paddingRight ) + px( cs.borderLeftWidth ) + px( cs.borderRightWidth ) : 0;
				m.start = r.width;
			} else if ( key === 'height' || key === 'minHeight' ) {
				m.extra = cs.boxSizing === 'content-box' ? px( cs.paddingTop ) + px( cs.paddingBottom ) + px( cs.borderTopWidth ) + px( cs.borderBottomWidth ) : 0;
				m.start = r.height;
			} else {
				m.start = px( cs.getPropertyValue( ks.prop || '' ) );
			}
			return m;
		} );
		this.drag = { id, handle, measure, x: e.clientX, y: e.clientY, values: {} };
		this.box.classList.add( 'is-dragging' );
		this.box.classList.toggle( 'show-padding', handle.startsWith( 'padding' ) );
		this.box.classList.toggle( 'show-margin', handle.startsWith( 'margin' ) );
		c.doc.documentElement.classList.add( 'mg-is-resizing' );
		const move = ( ev ) => this.move( ev );
		const up = ( ev ) => {
			e.target.removeEventListener( 'pointermove', move );
			e.target.removeEventListener( 'pointerup', up );
			e.target.removeEventListener( 'pointercancel', up );
			this.end( ev );
		};
		e.target.addEventListener( 'pointermove', move );
		e.target.addEventListener( 'pointerup', up );
		e.target.addEventListener( 'pointercancel', up );
	}

	move( e ) {
		const d = this.drag;
		if ( ! d ) {
			return;
		}
		const dx = e.clientX - d.x;
		const dy = e.clientY - d.y;
		const free = e.shiftKey;
		const values = {};
		for ( const m of d.measure ) {
			switch ( m.key ) {
				case 'width': {
					const w = Math.max( 16, m.start + dx * m.factor - m.extra );
					values.width = Math.min( 100, Math.max( 5, snapPercent( ( w / m.parentWidth ) * 100, free ) ) ) + '%';
					break;
				}
				case 'maxWidth':
					values.maxWidth = Math.max( 40, free ? Math.round( m.start + dx * m.factor - m.extra ) : Math.round( ( m.start + dx * m.factor - m.extra ) / 10 ) * 10 ) + 'px';
					break;
				case 'height':
				case 'minHeight':
					values[ m.key ] = Math.max( 0, snapPx( m.start + dy - m.extra, free ) ) + 'px';
					break;
				default: {
					const side = m.key.replace( /^(padding|margin)/, '' ).toLowerCase();
					const delta = { top: dy, bottom: -dy, left: dx, right: -dx }[ side ];
					// Margin handles sit outside the element: dragging away from it adds space.
					const sign = m.key.startsWith( 'margin' ) ? -1 : 1;
					const v = Math.max( 0, snapPx( m.start + delta * sign, free ) ) + 'px';
					values[ m.key ] = v;
					if ( e.altKey ) {
						const opposite = { top: 'Bottom', bottom: 'Top', left: 'Right', right: 'Left' }[ side ];
						values[ m.key.replace( /(Top|Bottom|Left|Right)$/, opposite ) ] = v;
					}
				}
			}
		}
		d.values = values;
		this.showTip( e, values );
		if ( ! this.frame ) {
			this.frame = this.canvas.win.requestAnimationFrame( () => {
				this.frame = 0;
				this.apply();
			} );
		}
	}

	apply() {
		const d = this.drag;
		if ( ! d ) {
			return;
		}
		const node = Ops.findNode( this.canvas.store.get().doc.content, d.id );
		const device = this.canvas.store.get().device;
		for ( const [ key, value ] of Object.entries( d.values ) ) {
			if ( ! node || node.style?.[ Ops.bucketFor( device ) ]?.[ key ] !== value ) {
				A.setStyle( d.id, key, value );
			}
		}
	}

	end() {
		if ( ! this.drag ) {
			return;
		}
		if ( this.frame ) {
			this.canvas.win.cancelAnimationFrame( this.frame );
			this.frame = 0;
		}
		this.apply();
		this.drag = null;
		this.tip.hidden = true;
		this.box.classList.remove( 'is-dragging', 'show-padding', 'show-margin' );
		this.canvas.doc.documentElement.classList.remove( 'mg-is-resizing' );
		// One drag is one undo step.
		this.canvas.store.seal();
		// The click that ends a drag must not select what is under the pointer.
		this.canvas.suppressClick = true;
		setTimeout( () => {
			this.canvas.suppressClick = false;
		}, 0 );
	}

	reset( e, handle ) {
		e.preventDefault();
		e.stopPropagation();
		const c = this.canvas;
		const id = c.store.get().selection[ 0 ];
		const node = id && Ops.findNode( c.store.get().doc.content, id );
		const el = id && c.els.get( id );
		if ( ! node || ! el || node.locked ) {
			return;
		}
		const keys = handle === 'w' || handle === 'h' || handle === 'wh' ? this.sizeKeys( node, el, handle ) : [ handle ];
		const bucket = Ops.bucketFor( c.store.get().device );
		keys.filter( ( k ) => node.style?.[ bucket ]?.[ k ] !== undefined ).forEach( ( k ) => A.setStyle( id, k, undefined ) );
		c.store.seal();
	}

	showTip( e, values ) {
		const names = labels();
		const device = this.canvas.store.get().device;
		const where = { tablet: __( 'Tablet', 'midground-builder' ), mobile: __( 'Phone', 'midground-builder' ) }[ device ];
		const text = Object.entries( values )
			.map( ( [ k, v ] ) => ( names[ k ] || k ) + ' ' + v )
			.join( ' · ' );
		this.tip.textContent = where ? text + ' · ' + where : text;
		this.tip.hidden = false;
		const k = 1 / ( this.canvas.uiScale || 1 );
		const w = this.tip.offsetWidth * k;
		const left = Math.min( e.clientX + 14, this.canvas.win.innerWidth - w - 8 );
		this.tip.style.transform = `translate(${ Math.round( left ) }px, ${ Math.round( e.clientY + 16 ) }px)` + ( k !== 1 ? ` scale(${ k })` : '' );
	}
}
