/**
 * Midground motion engine.
 *
 * Reads resolved effects from data-mg-fx and drives transform/opacity/clip
 * from scroll position, scene progress, time (appear) or the pointer.
 *
 * Performance rules:
 * - Positions are measured once (offsetTop chain, unaffected by transforms)
 *   and re-measured only on resize/content changes, never per frame.
 * - One passive scroll listener and one requestAnimationFrame loop.
 * - Styles are written only when they change; will-change is set only while
 *   an element is near the viewport.
 * - Nothing is hidden by CSS. Initial states are applied by this script, so
 *   content stays visible when JavaScript fails or motion is reduced.
 */

const EASE = {
	linear: ( t ) => t,
	in: ( t ) => t * t * t,
	out: ( t ) => 1 - Math.pow( 1 - t, 3 ),
	'in-out': ( t ) => ( t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2 ),
	smooth: ( t ) => -( Math.cos( Math.PI * t ) - 1 ) / 2,
	back: ( t ) => {
		const c1 = 1.70158;
		const c3 = c1 + 1;
		return 1 + c3 * Math.pow( t - 1, 3 ) + c1 * Math.pow( t - 1, 2 );
	},
};

const REST = { tx: 0, ty: 0, tz: 0, px: 0, py: 0, rx: 0, ry: 0, rz: 0, s: 1, o: 1, cx: 0, cy: 0 };
const ORIGINS = { top: 'center top', bottom: 'center bottom', left: 'left center', right: 'right center' };

const clamp01 = ( n ) => ( n < 0 ? 0 : n > 1 ? 1 : n );

/**
 * Build per-channel tracks from keyframes: { ch: [[at, v], ...] }.
 *
 * @param {Array} keys Keyframes [[at, {ch: v}], ...].
 */
export function buildTracks( keys ) {
	const tracks = {};
	for ( const [ at, channels ] of keys || [] ) {
		for ( const [ ch, v ] of Object.entries( channels ) ) {
			if ( ! ( ch in REST ) ) {
				continue;
			}
			( tracks[ ch ] = tracks[ ch ] || [] ).push( [ at, v ] );
		}
	}
	for ( const ch of Object.keys( tracks ) ) {
		tracks[ ch ].sort( ( a, b ) => a[ 0 ] - b[ 0 ] );
	}
	return tracks;
}

/**
 * Sample a track at q (0..1), holding the first/last value outside the range.
 *
 * @param {Array}  track [[at, v], ...].
 * @param {number} q     Progress.
 */
export function sample( track, q ) {
	if ( q <= track[ 0 ][ 0 ] ) {
		return track[ 0 ][ 1 ];
	}
	const last = track[ track.length - 1 ];
	if ( q >= last[ 0 ] ) {
		return last[ 1 ];
	}
	for ( let i = 0; i < track.length - 1; i++ ) {
		const a = track[ i ];
		const b = track[ i + 1 ];
		if ( q >= a[ 0 ] && q <= b[ 0 ] ) {
			const span = b[ 0 ] - a[ 0 ] || 1;
			return a[ 1 ] + ( b[ 1 ] - a[ 1 ] ) * ( ( q - a[ 0 ] ) / span );
		}
	}
	return last[ 1 ];
}

/**
 * Combine channel contributions. Translation/rotation add, scale/opacity
 * multiply, clip insets take the maximum.
 *
 * @param {Object} acc   Accumulator.
 * @param {Object} add   Contribution.
 */
export function combine( acc, add ) {
	for ( const ch in add ) {
		const v = add[ ch ];
		if ( ch === 's' || ch === 'o' ) {
			acc[ ch ] *= v;
		} else if ( ch === 'cx' || ch === 'cy' ) {
			acc[ ch ] = Math.max( acc[ ch ], v );
		} else {
			acc[ ch ] += v;
		}
	}
	return acc;
}

/**
 * Scale a value toward the channel rest value (device intensity).
 *
 * @param {string} ch Channel.
 * @param {number} v  Value.
 * @param {number} m  Multiplier.
 */
/**
 * Soften an effect value for smaller screens (motion strength per device).
 * Only movement is softened: opacity and clipping always reach their values,
 * otherwise elements meant to disappear (for example acts in a pinned scene)
 * stay half visible on top of each other.
 *
 * @param {string} ch Channel.
 * @param {number} v  Value.
 * @param {number} m  Strength 0–1.
 */
export function scaleTo( ch, v, m ) {
	if ( m === 1 || ch === 'o' || ch === 'cx' || ch === 'cy' ) {
		return v;
	}
	const rest = REST[ ch ];
	return rest + ( v - rest ) * m;
}

/**
 * Transform string from composed channels.
 *
 * @param {Object} c           Channels.
 * @param {number} perspective Perspective (px, 0 = none).
 */
export function toTransform( c, perspective ) {
	const parts = [];
	const hasRot = c.rx || c.ry || c.rz;
	if ( perspective && ( hasRot || c.tz ) ) {
		parts.push( `perspective(${ perspective }px)` );
	}
	if ( c.tx || c.ty || c.tz ) {
		parts.push( `translate3d(${ r2( c.tx ) }px,${ r2( c.ty ) }px,${ r2( c.tz ) }px)` );
	}
	if ( c.rx ) {
		parts.push( `rotateX(${ r2( c.rx ) }deg)` );
	}
	if ( c.ry ) {
		parts.push( `rotateY(${ r2( c.ry ) }deg)` );
	}
	if ( c.rz ) {
		parts.push( `rotateZ(${ r2( c.rz ) }deg)` );
	}
	if ( c.s !== 1 ) {
		parts.push( `scale(${ Math.round( c.s * 10000 ) / 10000 })` );
	}
	return parts.join( ' ' );
}

const r2 = ( n ) => Math.round( n * 100 ) / 100;

function docTop( el ) {
	let y = 0;
	let n = el;
	while ( n ) {
		y += n.offsetTop || 0;
		n = n.offsetParent;
	}
	return y;
}

function docLeft( el ) {
	let x = 0;
	let n = el;
	while ( n ) {
		x += n.offsetLeft || 0;
		n = n.offsetParent;
	}
	return x;
}

export class FxEngine {
	constructor( win = window ) {
		this.win = win;
		this.doc = win.document;
		this.items = [];
		this.scenes = new Map();
		this.scheduled = false;
		this.paused = false;
		this.reduced = false;
		this.failed = false;
		this.pointer = { x: 0, y: 0, active: false };
		this.hoverCapable = win.matchMedia( '(hover: hover) and (pointer: fine)' ).matches;
		this.vw = win.innerWidth;
		this.vh = win.innerHeight;
		this.scrubs = new Map();
		this.onScroll = () => this.schedule();
		this.onResize = () => this.handleResize();
		this.onPointer = ( e ) => {
			this.pointer.x = e.clientX;
			this.pointer.y = e.clientY;
			this.pointer.active = true;
			this.schedule();
		};
		this.onPointerLeave = () => {
			this.pointer.active = false;
			this.schedule();
		};
		this.tick = this.tick.bind( this );
	}

	start( root ) {
		const mq = this.win.matchMedia( '(prefers-reduced-motion: reduce)' );
		this.reduced = mq.matches || this.doc.documentElement.classList.contains( 'mg-reduce-motion' );
		const onMq = () => this.setReduced( mq.matches );
		if ( mq.addEventListener ) {
			mq.addEventListener( 'change', onMq );
		}
		this.win.addEventListener( 'scroll', this.onScroll, { passive: true } );
		this.win.addEventListener( 'resize', this.onResize, { passive: true } );
		if ( this.hoverCapable ) {
			this.doc.addEventListener( 'pointermove', this.onPointer, { passive: true } );
			this.doc.documentElement.addEventListener( 'pointerleave', this.onPointerLeave, { passive: true } );
		}
		if ( 'ResizeObserver' in this.win ) {
			this.ro = new this.win.ResizeObserver( () => this.handleResize( true ) );
			this.ro.observe( this.doc.body );
		}
		this.win.addEventListener( 'load', () => this.measure() );
		if ( this.doc.fonts && this.doc.fonts.ready ) {
			this.doc.fonts.ready.then( () => this.measure() );
		}
		this.appearObserver = 'IntersectionObserver' in this.win
			? new this.win.IntersectionObserver( ( entries ) => this.onAppear( entries ), { rootMargin: '0px 0px -8% 0px', threshold: 0.12 } )
			: null;
		this.refresh( root );
	}

	/**
	 * Scan for effect elements (again). Removed elements are dropped.
	 *
	 * @param {Element} root Root to scan (default document).
	 */
	refresh( root ) {
		const scope = root || this.doc;
		// Drop items whose elements left the document.
		this.items = this.items.filter( ( it ) => {
			if ( it.el.isConnected ) {
				return true;
			}
			if ( this.appearObserver ) {
				this.appearObserver.unobserve( it.el );
			}
			return false;
		} );
		const els = Array.from( scope.querySelectorAll ? scope.querySelectorAll( '[data-mg-fx]' ) : [] );
		if ( scope.matches && scope.matches( '[data-mg-fx]' ) ) {
			els.unshift( scope );
		}
		// (Re)create items for elements in scope; their effect data may have changed.
		for ( const el of els ) {
			const old = this.items.find( ( it ) => it.el === el );
			if ( old ) {
				this.clear( old );
				this.items = this.items.filter( ( it ) => it !== old );
			}
			const item = this.createItem( el );
			if ( item ) {
				this.items.push( item );
			}
		}
		this.scenes.clear();
		this.measure();
	}

	createItem( el ) {
		let list;
		try {
			list = JSON.parse( el.getAttribute( 'data-mg-fx' ) || '[]' );
		} catch ( e ) {
			return null;
		}
		if ( ! Array.isArray( list ) || ! list.length ) {
			return null;
		}
		const effects = [];
		let perspective = 0;
		let origin = null;
		for ( let fx of list ) {
			// Hover effects need a pointer that can hover; text reveal has its own module.
			if ( ( fx.t === 'hover' && ! this.hoverCapable ) || fx.t === 'reveal' ) {
				continue;
			}
			if ( fx.t === 'pointer' && ! this.hoverCapable ) {
				if ( ! fx.fb ) {
					continue;
				}
				fx = { ...fx.fb, m: fx.m, p: fx.p };
			}
			const eff = {
				t: fx.t,
				s: fx.s ?? 0,
				e: fx.e ?? 1,
				ease: EASE[ fx.ea ] || EASE.linear,
				m: Array.isArray( fx.m ) ? fx.m : [ 1, 1, 1 ],
				tracks: fx.k ? buildTracks( fx.k ) : null,
				ax: fx.ax || null,
				ay: fx.ay || null,
				d: fx.d || 700,
				dl: fx.dl || 0,
				r: fx.r || null,
				q: 0,
				appear: null,
				pointerNow: { x: 0, y: 0 },
			};
			if ( fx.p ) {
				perspective = Math.max( perspective, fx.p );
			}
			if ( fx.og && ORIGINS[ fx.og ] ) {
				origin = ORIGINS[ fx.og ];
			}
			effects.push( eff );
		}
		if ( ! effects.length ) {
			return null;
		}
		const item = {
			el,
			effects,
			perspective,
			origin,
			top: 0,
			left: 0,
			width: 0,
			height: 0,
			scene: el.parentElement ? el.parentElement.closest( '[data-mg-scene]' ) : null,
			// Depth layers measure progress on their group so all layers share one timeline.
			track: effects.some( ( e ) => e.r === 'depth' ) && el.parentElement ? el.parentElement.closest( '[data-mg-depth]' ) : null,
			last: '',
			lastO: '',
			lastClip: '',
			near: false,
		};
		el.style.transformOrigin = origin || '';
		if ( effects.some( ( e ) => e.t === 'appear' ) && this.appearObserver ) {
			this.appearObserver.observe( el );
		}
		if ( effects.some( ( e ) => e.t === 'hover' ) ) {
			item.hover = { on: false, x: 0, y: 0 };
			const at = ( e ) => {
				const r = el.getBoundingClientRect();
				item.hover.x = r.width ? Math.max( -1, Math.min( 1, ( ( e.clientX - r.left ) / r.width ) * 2 - 1 ) ) : 0;
				item.hover.y = r.height ? Math.max( -1, Math.min( 1, ( ( e.clientY - r.top ) / r.height ) * 2 - 1 ) ) : 0;
			};
			el.addEventListener( 'pointerenter', ( e ) => {
				item.hover.on = true;
				at( e );
				this.schedule();
			} );
			el.addEventListener( 'pointermove', ( e ) => {
				at( e );
				this.schedule();
			} );
			el.addEventListener( 'pointerleave', () => {
				item.hover.on = false;
				item.hover.x = 0;
				item.hover.y = 0;
				this.schedule();
			} );
			// Keyboard users get the same response when the element (or a link in it) has focus.
			el.addEventListener( 'focusin', () => {
				item.hover.on = true;
				this.schedule();
			} );
			el.addEventListener( 'focusout', () => {
				item.hover.on = false;
				this.schedule();
			} );
		}
		return item;
	}

	handleResize( contentOnly ) {
		const w = this.win.innerWidth;
		const h = this.win.innerHeight;
		// Ignore height-only changes from mobile browser toolbars (< 120px).
		if ( ! contentOnly && w === this.vw && Math.abs( h - this.vh ) < 120 ) {
			return;
		}
		this.vw = w;
		this.vh = h;
		clearTimeout( this.resizeTimer );
		this.resizeTimer = setTimeout( () => this.measure(), contentOnly ? 120 : 60 );
	}

	measure() {
		this.vw = this.win.innerWidth;
		this.vh = this.win.innerHeight;
		this.scenes.clear();
		for ( const it of this.items ) {
			it.top = docTop( it.el );
			it.left = docLeft( it.el );
			it.width = it.el.offsetWidth;
			it.height = it.el.offsetHeight;
			if ( it.track ) {
				it.trackTop = docTop( it.track );
				it.trackHeight = it.track.offsetHeight;
			}
			if ( it.scene && ! this.scenes.has( it.scene ) ) {
				this.scenes.set( it.scene, { top: docTop( it.scene ), height: it.scene.offsetHeight } );
			}
		}
		// Appear effects already in view on first measure are shown without animating.
		const sy = this.win.scrollY;
		for ( const it of this.items ) {
			for ( const eff of it.effects ) {
				if ( eff.t === 'appear' && eff.appear === null ) {
					eff.appear = it.top < sy + this.vh * 0.92 ? 'done' : 'waiting';
					eff.q = eff.appear === 'done' ? 1 : 0;
				}
			}
		}
		this.schedule();
	}

	device() {
		return this.vw < 768 ? 2 : this.vw < 1200 ? 1 : 0;
	}

	schedule() {
		if ( this.scheduled || this.failed ) {
			return;
		}
		this.scheduled = true;
		this.win.requestAnimationFrame( this.tick );
	}

	onAppear( entries ) {
		for ( const entry of entries ) {
			if ( ! entry.isIntersecting ) {
				continue;
			}
			const it = this.items.find( ( i ) => i.el === entry.target );
			if ( ! it ) {
				continue;
			}
			for ( const eff of it.effects ) {
				if ( eff.t === 'appear' && eff.appear === 'waiting' ) {
					eff.appear = 'playing';
					eff.startTime = performance.now() + eff.dl;
				}
			}
			this.appearObserver.unobserve( entry.target );
			this.schedule();
		}
	}

	tick( now ) {
		this.scheduled = false;
		if ( this.failed ) {
			return;
		}
		try {
			const keepGoing = this.frame( now || performance.now() );
			if ( keepGoing ) {
				this.schedule();
			}
		} catch ( err ) {
			this.fail( err );
		}
	}

	frame( now ) {
		const sy = this.win.scrollY;
		const vh = this.vh;
		const dev = this.device();
		let again = false;

		for ( const it of this.items ) {
			if ( this.paused || this.reduced ) {
				this.clear( it );
				continue;
			}
			const top = it.track ? it.trackTop : it.top;
			const height = it.track ? it.trackHeight : it.height;
			const near = top < sy + vh * 1.5 && top + height > sy - vh * 0.5;
			if ( near !== it.near ) {
				it.near = near;
				it.el.style.willChange = near ? 'transform, opacity' : '';
			}
			const viewP = clamp01( ( sy + vh - top ) / ( vh + height || 1 ) );
			let sceneP = viewP;
			if ( it.scene ) {
				const sc = this.scenes.get( it.scene );
				if ( sc ) {
					const dist = sc.height - vh;
					sceneP = dist > 0 ? clamp01( ( sy - sc.top ) / dist ) : viewP;
				}
			}

			const acc = { ...REST };
			for ( const eff of it.effects ) {
				const m = eff.m[ dev ] ?? 1;
				if ( m === 0 ) {
					continue;
				}
				if ( eff.t === 'pointer' ) {
					again = this.pointerEffect( it, eff, acc, m, sy ) || again;
					continue;
				}
				let q;
				if ( this.scrubs.has( eff ) ) {
					q = this.scrubs.get( eff );
				} else if ( eff.t === 'hover' ) {
					// Ease toward hovered (1) or not (0); pointer position eases too.
					const target = it.hover && it.hover.on ? 1 : 0;
					eff.q += ( target - eff.q ) * 0.18;
					const cur = eff.pointerNow;
					cur.x += ( ( it.hover ? it.hover.x : 0 ) - cur.x ) * 0.18;
					cur.y += ( ( it.hover ? it.hover.y : 0 ) - cur.y ) * 0.18;
					const settled = Math.abs( target - eff.q ) < 0.002 && Math.abs( cur.x - ( it.hover ? it.hover.x : 0 ) ) < 0.002 && Math.abs( cur.y - ( it.hover ? it.hover.y : 0 ) ) < 0.002;
					if ( settled ) {
						eff.q = target;
					} else {
						again = true;
					}
					q = eff.ease( eff.q );
					if ( eff.ax || eff.ay ) {
						const addAxes = {};
						for ( const ch in eff.ax || {} ) {
							addAxes[ ch ] = ( addAxes[ ch ] || 0 ) + scaleTo( ch, eff.ax[ ch ], m ) * cur.x * eff.q;
						}
						for ( const ch in eff.ay || {} ) {
							addAxes[ ch ] = ( addAxes[ ch ] || 0 ) + scaleTo( ch, eff.ay[ ch ], m ) * cur.y * eff.q;
						}
						combine( acc, addAxes );
					}
				} else if ( eff.t === 'appear' ) {
					if ( eff.appear === 'playing' ) {
						const t = ( now - eff.startTime ) / eff.d;
						eff.q = clamp01( t );
						if ( t >= 1 ) {
							eff.appear = 'done';
						} else {
							again = true;
						}
					}
					q = eff.ease( eff.q );
				} else {
					const p = eff.t === 'pin' ? sceneP : eff.t === 'page' ? this.pageProgress( sy ) : viewP;
					const span = eff.e - eff.s || 1;
					q = eff.ease( clamp01( ( p - eff.s ) / span ) );
				}
				if ( ! eff.tracks ) {
					continue;
				}
				const add = {};
				for ( const ch in eff.tracks ) {
					let v = scaleTo( ch, sample( eff.tracks[ ch ], q ), m );
					if ( ch === 'py' ) {
						add.ty = ( add.ty || 0 ) + v * ( vh + height );
						continue;
					}
					if ( ch === 'px' ) {
						add.tx = ( add.tx || 0 ) + v * this.vw;
						continue;
					}
					add[ ch ] = ( ch === 's' || ch === 'o' ) ? v : ( add[ ch ] || 0 ) + v;
				}
				combine( acc, add );
			}
			this.write( it, acc );
		}
		return again;
	}

	pageProgress( sy ) {
		const max = this.doc.documentElement.scrollHeight - this.vh;
		return max > 0 ? clamp01( sy / max ) : 0;
	}

	pointerEffect( it, eff, acc, m, sy ) {
		let tx = 0;
		let ty = 0;
		if ( this.pointer.active ) {
			const cx = it.left + it.width / 2;
			const cy = it.top - sy + it.height / 2;
			const rangeX = Math.max( it.width, this.vw * 0.5 ) / 2;
			const rangeY = Math.max( it.height, this.vh * 0.5 ) / 2;
			tx = Math.max( -1, Math.min( 1, ( this.pointer.x - cx ) / rangeX ) );
			ty = Math.max( -1, Math.min( 1, ( this.pointer.y - cy ) / rangeY ) );
		}
		// Ease toward the target for a calm response.
		const cur = eff.pointerNow;
		cur.x += ( tx - cur.x ) * 0.12;
		cur.y += ( ty - cur.y ) * 0.12;
		const add = {};
		for ( const ch in eff.ax || {} ) {
			add[ ch ] = ( add[ ch ] || 0 ) + scaleTo( ch, eff.ax[ ch ], m ) * cur.x;
		}
		for ( const ch in eff.ay || {} ) {
			add[ ch ] = ( add[ ch ] || 0 ) + scaleTo( ch, eff.ay[ ch ], m ) * cur.y;
		}
		combine( acc, add );
		return Math.abs( tx - cur.x ) > 0.002 || Math.abs( ty - cur.y ) > 0.002;
	}

	write( it, c ) {
		const t = toTransform( c, it.perspective );
		if ( t !== it.last ) {
			it.el.style.transform = t;
			it.last = t;
		}
		const o = c.o === 1 ? '' : String( Math.round( c.o * 1000 ) / 1000 );
		if ( o !== it.lastO ) {
			it.el.style.opacity = o;
			it.lastO = o;
		}
		const clip = c.cx || c.cy ? `inset(0 ${ r2( c.cx ) }% ${ r2( c.cy ) }% 0)` : '';
		if ( clip !== it.lastClip ) {
			it.el.style.clipPath = clip;
			it.lastClip = clip;
		}
	}

	clear( it ) {
		if ( ! it ) {
			return;
		}
		if ( it.last || it.lastO || it.lastClip || it.near ) {
			it.el.style.transform = '';
			it.el.style.opacity = '';
			it.el.style.clipPath = '';
			it.el.style.willChange = '';
			it.last = '';
			it.lastO = '';
			it.lastClip = '';
			it.near = false;
		}
	}

	setPaused( paused ) {
		this.paused = !! paused;
		this.schedule();
	}

	setReduced( reduced ) {
		this.reduced = !! reduced;
		this.schedule();
	}

	/**
	 * Force the progress of an element's effect (editor scrubbing). null releases.
	 *
	 * @param {Element}     el    Element.
	 * @param {number}      index Effect index.
	 * @param {number|null} q     Progress 0..1.
	 */
	scrub( el, index, q ) {
		const it = this.items.find( ( i ) => i.el === el );
		if ( ! it || ! it.effects[ index ] ) {
			return;
		}
		if ( q === null || q === undefined ) {
			this.scrubs.delete( it.effects[ index ] );
		} else {
			this.scrubs.set( it.effects[ index ], clamp01( q ) );
		}
		this.schedule();
	}

	/**
	 * Current view progress of an element (for the editor timeline playhead).
	 *
	 * @param {Element} el Element.
	 */
	progressOf( el ) {
		const it = this.items.find( ( i ) => i.el === el );
		const top = it ? ( it.track ? it.trackTop : it.top ) : docTop( el );
		const height = it ? ( it.track ? it.trackHeight : it.height ) : el.offsetHeight;
		const view = clamp01( ( this.win.scrollY + this.vh - top ) / ( this.vh + height || 1 ) );
		let scene = null;
		if ( it && it.scene && this.scenes.has( it.scene ) ) {
			const sc = this.scenes.get( it.scene );
			const dist = sc.height - this.vh;
			scene = dist > 0 ? clamp01( ( this.win.scrollY - sc.top ) / dist ) : view;
		}
		return { view, scene, page: this.pageProgress( this.win.scrollY ) };
	}

	fail( err ) {
		this.failed = true;
		for ( const it of this.items ) {
			this.clear( it );
		}
		if ( this.win.console ) {
			this.win.console.warn( 'Midground motion stopped; content is shown without effects.', err );
		}
	}

	destroy() {
		this.win.removeEventListener( 'scroll', this.onScroll );
		this.win.removeEventListener( 'resize', this.onResize );
		this.doc.removeEventListener( 'pointermove', this.onPointer );
		if ( this.ro ) {
			this.ro.disconnect();
		}
		if ( this.appearObserver ) {
			this.appearObserver.disconnect();
		}
		for ( const it of this.items ) {
			this.clear( it );
		}
		this.items = [];
	}
}
