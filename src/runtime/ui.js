/**
 * Small interactive behaviours. Each works on server-rendered HTML that is
 * usable without JavaScript and is enhanced here.
 */

const cfg = () => window.MidgroundRuntimeConfig || { i18n: {} };
const t = ( key, fallback ) => ( cfg().i18n && cfg().i18n[ key ] ) || fallback;

/* ---------- Lightbox (native <dialog>: focus trap and Escape for free) ---------- */

let lightbox = null;

function ensureLightbox() {
	if ( lightbox ) {
		return lightbox;
	}
	const dialog = document.createElement( 'dialog' );
	dialog.className = 'mg-lightbox';
	dialog.setAttribute( 'aria-label', t( 'lightbox', 'Image viewer' ) );
	dialog.innerHTML =
		'<figure class="mg-lightbox__figure"><img alt=""><figcaption></figcaption></figure>' +
		'<button type="button" class="mg-lightbox__close"></button>' +
		'<button type="button" class="mg-lightbox__prev"></button>' +
		'<button type="button" class="mg-lightbox__next"></button>';
	dialog.querySelector( '.mg-lightbox__close' ).textContent = t( 'close', 'Close' );
	dialog.querySelector( '.mg-lightbox__prev' ).setAttribute( 'aria-label', t( 'previous', 'Previous image' ) );
	dialog.querySelector( '.mg-lightbox__next' ).setAttribute( 'aria-label', t( 'next', 'Next image' ) );
	document.body.appendChild( dialog );
	const state = { dialog, links: [], index: 0, opener: null };
	const show = ( i ) => {
		state.index = ( i + state.links.length ) % state.links.length;
		const link = state.links[ state.index ];
		const img = dialog.querySelector( 'img' );
		const thumb = link.querySelector( 'img' );
		img.src = link.getAttribute( 'href' );
		img.alt = thumb ? thumb.getAttribute( 'alt' ) || '' : '';
		const cap = link.closest( 'figure' ) && link.closest( 'figure' ).querySelector( 'figcaption' );
		dialog.querySelector( 'figcaption' ).textContent = cap ? cap.textContent : '';
		const many = state.links.length > 1;
		dialog.querySelector( '.mg-lightbox__prev' ).hidden = ! many;
		dialog.querySelector( '.mg-lightbox__next' ).hidden = ! many;
	};
	state.show = show;
	dialog.querySelector( '.mg-lightbox__close' ).addEventListener( 'click', () => dialog.close() );
	dialog.querySelector( '.mg-lightbox__prev' ).addEventListener( 'click', () => show( state.index - 1 ) );
	dialog.querySelector( '.mg-lightbox__next' ).addEventListener( 'click', () => show( state.index + 1 ) );
	dialog.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'ArrowLeft' ) {
			show( state.index - 1 );
		} else if ( e.key === 'ArrowRight' ) {
			show( state.index + 1 );
		}
	} );
	dialog.addEventListener( 'click', ( e ) => {
		if ( e.target === dialog ) {
			dialog.close();
		}
	} );
	dialog.addEventListener( 'close', () => {
		if ( state.opener ) {
			state.opener.focus();
		}
	} );
	lightbox = state;
	return state;
}

function onLightboxClick( e ) {
	const link = e.target.closest( '[data-mg-lightbox]' );
	if ( ! link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey ) {
		return;
	}
	if ( document.documentElement.classList.contains( 'mg-editing' ) ) {
		return;
	}
	const lb = ensureLightbox();
	if ( typeof lb.dialog.showModal !== 'function' ) {
		return; // Very old browser: follow the link to the full image.
	}
	e.preventDefault();
	const group = link.getAttribute( 'data-mg-lightbox' );
	lb.links = Array.from( document.querySelectorAll( `[data-mg-lightbox="${ CSS.escape( group ) }"]` ) );
	lb.opener = link;
	lb.show( lb.links.indexOf( link ) );
	lb.dialog.showModal();
}

/* ---------- Video facade: load the external player only on request ---------- */

function onVideoClick( e ) {
	const facade = e.target.closest( '.mg-video__facade[data-mg-embed]' );
	if ( ! facade || document.documentElement.classList.contains( 'mg-editing' ) ) {
		return;
	}
	e.preventDefault();
	const iframe = document.createElement( 'iframe' );
	iframe.src = facade.getAttribute( 'data-mg-embed' );
	iframe.title = facade.getAttribute( 'data-mg-title' ) || 'Video';
	iframe.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
	iframe.allowFullscreen = true;
	iframe.setAttribute( 'loading', 'eager' );
	facade.replaceWith( iframe );
	// A popup that closes puts the play button back (stopMedia in popups.js).
	iframe.__mgFacade = facade;
	iframe.focus();
}

/* Autoplaying background videos: pause off-screen and for reduced motion. */
function initAutoplayVideos( root, reduced ) {
	const videos = root.querySelectorAll( 'video[data-mg-motion="autoplay"]' );
	if ( ! videos.length ) {
		return;
	}
	if ( reduced ) {
		videos.forEach( ( v ) => {
			v.removeAttribute( 'autoplay' );
			v.pause();
			v.controls = true;
		} );
		return;
	}
	if ( ! ( 'IntersectionObserver' in window ) ) {
		return;
	}
	const io = new IntersectionObserver( ( entries ) => {
		for ( const entry of entries ) {
			const v = entry.target;
			if ( entry.isIntersecting ) {
				const p = v.play();
				if ( p && p.catch ) {
					p.catch( () => {} );
				}
			} else {
				v.pause();
			}
		}
	}, { threshold: 0.1 } );
	videos.forEach( ( v ) => io.observe( v ) );
}

/* ---------- Tabs (WAI-ARIA tabs pattern with automatic activation) ---------- */

function initTabs( root ) {
	root.querySelectorAll( '[data-mg-tabs]:not(.is-ready)' ).forEach( ( wrap ) => {
		const tabs = Array.from( wrap.querySelectorAll( ':scope > .mg-tabs__list [role="tab"]' ) );
		const panels = tabs.map( ( tab ) => wrap.querySelector( '#' + CSS.escape( tab.getAttribute( 'aria-controls' ) ) ) );
		const select = ( index, focus ) => {
			tabs.forEach( ( tab, i ) => {
				const on = i === index;
				tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				tab.tabIndex = on ? 0 : -1;
				if ( panels[ i ] ) {
					panels[ i ].hidden = ! on;
				}
			} );
			if ( focus ) {
				tabs[ index ].focus();
			}
			window.dispatchEvent( new Event( 'resize' ) );
		};
		tabs.forEach( ( tab, i ) => {
			tab.addEventListener( 'click', () => select( i, false ) );
			tab.addEventListener( 'keydown', ( e ) => {
				const last = tabs.length - 1;
				let next = null;
				if ( e.key === 'ArrowRight' || e.key === 'ArrowDown' ) {
					next = i === last ? 0 : i + 1;
				} else if ( e.key === 'ArrowLeft' || e.key === 'ArrowUp' ) {
					next = i === 0 ? last : i - 1;
				} else if ( e.key === 'Home' ) {
					next = 0;
				} else if ( e.key === 'End' ) {
					next = last;
				}
				if ( next !== null ) {
					e.preventDefault();
					select( next, true );
				}
			} );
		} );
		const initial = Math.max( 0, tabs.findIndex( ( tab ) => tab.getAttribute( 'aria-selected' ) === 'true' ) );
		select( initial, false );
		wrap.classList.add( 'is-ready' );
	} );
}

/* ---------- Menu element: disclosure on small screens ---------- */

function initMenus( root ) {
	root.querySelectorAll( '[data-mg-menu]:not(.is-ready)' ).forEach( ( nav ) => {
		const button = nav.querySelector( '.mg-menu__toggle' );
		const list = nav.querySelector( '.mg-menu__list' );
		if ( ! button || ! list ) {
			return;
		}
		const set = ( open ) => {
			nav.classList.toggle( 'is-open', open );
			button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			const label = button.querySelector( '.mg-menu__toggle-label' );
			if ( label ) {
				label.textContent = open ? t( 'closeMenu', 'Close menu' ) : t( 'menu', 'Menu' );
			}
		};
		button.addEventListener( 'click', () => set( ! nav.classList.contains( 'is-open' ) ) );
		nav.addEventListener( 'keydown', ( e ) => {
			if ( e.key === 'Escape' && nav.classList.contains( 'is-open' ) ) {
				set( false );
				button.focus();
			}
		} );
		document.addEventListener( 'click', ( e ) => {
			if ( nav.classList.contains( 'is-open' ) && ! nav.contains( e.target ) ) {
				set( false );
			}
		} );
		// Submenu toggles (buttons rendered next to parent links).
		nav.querySelectorAll( '.mg-menu__sub-toggle' ).forEach( ( btn ) => {
			btn.addEventListener( 'click', () => {
				const open = btn.getAttribute( 'aria-expanded' ) !== 'true';
				btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				btn.parentElement.classList.toggle( 'is-open', open );
			} );
		} );
		nav.classList.add( 'is-ready' );
	} );
}

/* ---------- Sticky header: "scrolled" state (solid over a hero) ---------- */

let headerBound = false;

function initHeader() {
	const header = document.querySelector( '.mg-location-header.is-sticky' );
	if ( headerBound || ! header ) {
		return;
	}
	headerBound = true;
	let queued = false;
	const update = () => {
		queued = false;
		header.classList.toggle( 'is-scrolled', window.scrollY > 8 );
	};
	window.addEventListener(
		'scroll',
		() => {
			if ( ! queued ) {
				queued = true;
				requestAnimationFrame( update );
			}
		},
		{ passive: true }
	);
	update();
}

export function initUI( root, reduced ) {
	initTabs( root );
	initMenus( root );
	initAutoplayVideos( root, reduced );
	initHeader();
}

let listening = false;
export function listenOnce() {
	if ( listening ) {
		return;
	}
	listening = true;
	document.addEventListener( 'click', onLightboxClick );
	document.addEventListener( 'click', onVideoClick );
}
