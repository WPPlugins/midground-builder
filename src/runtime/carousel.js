/**
 * Carousels and sliders: a row that scrolls sideways (swipe, trackpad, arrow
 * keys when focused) with previous/next buttons, optional dots and optional
 * automatic change with a pause button. Without JavaScript it is a plain
 * scrolling row.
 */

const cfg = () => window.MidgroundRuntimeConfig || {};
const t = ( key, fallback ) => ( cfg().i18n || {} )[ key ] || fallback;

function metrics( track ) {
	const item = track.firstElementChild;
	const gap = parseFloat( getComputedStyle( track ).columnGap ) || 0;
	const step = item ? item.getBoundingClientRect().width + gap : track.clientWidth;
	const perPage = Math.max( 1, Math.floor( ( track.clientWidth + gap + 1 ) / step ) );
	const max = Math.max( 0, track.scrollWidth - track.clientWidth );
	const pages = max <= 2 ? 1 : Math.ceil( max / ( step * perPage ) - 0.05 ) + 1;
	return { step, perPage, max, pages };
}

function update( box ) {
	const track = box.querySelector( '.mg-carousel__track' );
	if ( ! track ) {
		return;
	}
	const { step, perPage, max, pages } = metrics( track );
	// Right-to-left pages scroll to negative positions.
	const pos = Math.abs( track.scrollLeft );
	const prev = box.querySelector( '[data-mg-prev]' );
	const next = box.querySelector( '[data-mg-next]' );
	if ( prev ) {
		prev.disabled = pos <= 2;
	}
	if ( next ) {
		next.disabled = pos >= max - 2;
	}
	box.classList.toggle( 'is-static', max <= 2 );
	const dots = box.querySelector( '.mg-carousel__dots' );
	if ( dots ) {
		if ( dots.children.length !== pages ) {
			dots.textContent = '';
			for ( let i = 0; i < pages; i++ ) {
				const b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'mg-carousel__dot';
				b.setAttribute( 'aria-label', t( 'goToSlide', 'Go to slide %d' ).replace( '%d', String( i + 1 ) ) );
				b.addEventListener( 'click', () => {
					const m = metrics( track );
					box.__mgGo( i * m.perPage * m.step, true );
				} );
				dots.appendChild( b );
			}
		}
		const current = pos >= max - 2 ? pages - 1 : Math.round( pos / ( step * perPage ) );
		Array.from( dots.children ).forEach( ( d, i ) => d.setAttribute( 'aria-current', i === current ? 'true' : 'false' ) );
	}
}

/**
 * @param {ParentNode} root    Scope.
 * @param {boolean}    reduced Reduced motion.
 */
export function initCarousels( root, reduced ) {
	root.querySelectorAll( '[data-mg-carousel]:not([data-mg-ready])' ).forEach( ( box ) => {
		box.setAttribute( 'data-mg-ready', '' );
		const track = box.querySelector( '.mg-carousel__track' );
		if ( ! track ) {
			return;
		}
		const rtl = getComputedStyle( track ).direction === 'rtl';
		const behavior = reduced ? 'auto' : 'smooth';
		box.__mgGo = ( left, absolute ) => {
			if ( absolute ) {
				track.scrollTo( { left: rtl ? -left : left, behavior } );
			} else {
				track.scrollBy( { left: rtl ? -left : left, behavior } );
			}
		};
		const go = ( dir ) => {
			const { step, perPage } = metrics( track );
			box.__mgGo( dir * step * perPage, false );
		};
		const prev = box.querySelector( '[data-mg-prev]' );
		const next = box.querySelector( '[data-mg-next]' );
		if ( prev ) {
			prev.addEventListener( 'click', () => go( -1 ) );
		}
		if ( next ) {
			next.addEventListener( 'click', () => go( 1 ) );
		}
		if ( box.hasAttribute( 'data-mg-dots' ) ) {
			const dots = document.createElement( 'div' );
			dots.className = 'mg-carousel__dots';
			box.insertBefore( dots, box.querySelector( '.mg-carousel__nav' ) );
		}

		// Automatic change: never with reduced motion or in the editor; holds on hover and focus.
		const seconds = parseInt( box.getAttribute( 'data-mg-autoplay' ) || '0', 10 );
		const pauseBtn = box.querySelector( '[data-mg-pause]' );
		if ( seconds > 0 && ! reduced && ! document.body.classList.contains( 'mg-canvas' ) ) {
			let stopped = false;
			let hold = false;
			const tick = () => {
				if ( stopped || hold || document.hidden ) {
					return;
				}
				if ( Math.abs( track.scrollLeft ) >= metrics( track ).max - 2 ) {
					box.__mgGo( 0, true );
				} else {
					go( 1 );
				}
			};
			let timer = setInterval( tick, seconds * 1000 );
			const setStopped = ( value ) => {
				stopped = value;
				clearInterval( timer );
				if ( ! value ) {
					timer = setInterval( tick, seconds * 1000 );
				}
				if ( pauseBtn ) {
					pauseBtn.setAttribute( 'aria-pressed', value ? 'true' : 'false' );
					pauseBtn.setAttribute( 'aria-label', value ? t( 'playSlides', 'Play the slides' ) : t( 'pauseSlides', 'Pause the slides' ) );
				}
			};
			if ( pauseBtn ) {
				pauseBtn.addEventListener( 'click', () => setStopped( ! stopped ) );
			}
			box.addEventListener( 'pointerenter', () => ( hold = true ) );
			box.addEventListener( 'pointerleave', () => ( hold = false ) );
			box.addEventListener( 'focusin', () => ( hold = true ) );
			box.addEventListener( 'focusout', () => ( hold = false ) );
		} else if ( pauseBtn ) {
			pauseBtn.hidden = true;
		}

		track.addEventListener( 'scroll', () => update( box ), { passive: true } );
		if ( 'ResizeObserver' in window ) {
			new ResizeObserver( () => update( box ) ).observe( track );
		}
		update( box );
	} );
}
