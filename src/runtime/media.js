/**
 * Background videos and consent for media from other services.
 *
 * Files (media library or a link) play muted in a loop while on screen.
 * YouTube and Vimeo load only after consent: Midground's own small notice, or –
 * when the site owner chose to – the site's cookie plugin (WP Consent API,
 * Complianz, Cookiebot or CookieYes). Reduced motion, phones set to "poster"
 * and data saver get the poster image only.
 */

const cfg = () => window.MidgroundRuntimeConfig || {};
const consentCfg = () => cfg().consent || { mode: 'builtin', category: 'marketing' };
const PHONE = '(max-width: 767.98px)';
const KEY = 'mg-consent-media';
const NO_FOR = 30 * 24 * 3600 * 1000;

/* ---------- Consent ---------- */

const waiting = new Set();
let cmpListening = false;
let bar = null;

function stored() {
	try {
		const v = JSON.parse( window.localStorage.getItem( KEY ) || 'null' );
		if ( ! v || ( v.v === 'no' && Date.now() - v.t > NO_FOR ) ) {
			return null;
		}
		return v.v;
	} catch ( e ) {
		return null;
	}
}

function remember( value ) {
	try {
		window.localStorage.setItem( KEY, JSON.stringify( { v: value, t: Date.now() } ) );
	} catch ( e ) {}
}

/** Consent as reported by the site's cookie plugin. */
function cmpAllows() {
	const w = window;
	const category = consentCfg().category || 'marketing';
	try {
		if ( typeof w.wp_has_consent === 'function' ) {
			return !! w.wp_has_consent( category );
		}
		if ( w.Cookiebot && w.Cookiebot.consent ) {
			return !! w.Cookiebot.consent.marketing;
		}
		if ( typeof w.cmplz_has_consent === 'function' ) {
			return !! w.cmplz_has_consent( category );
		}
		if ( typeof w.getCkyConsent === 'function' ) {
			const c = w.getCkyConsent();
			return !! ( c && c.categories && c.categories.advertisement );
		}
	} catch ( e ) {}
	return false;
}

export function mediaAllowed() {
	const mode = consentCfg().mode;
	if ( mode === 'off' ) {
		return true;
	}
	if ( mode === 'cmp' ) {
		return cmpAllows();
	}
	return stored() === 'yes';
}

function grant() {
	const fns = Array.from( waiting );
	waiting.clear();
	fns.forEach( ( fn ) => fn() );
	if ( bar ) {
		bar.remove();
		bar = null;
	}
}

function listenCmp() {
	if ( cmpListening ) {
		return;
	}
	cmpListening = true;
	const check = () => {
		if ( cmpAllows() ) {
			grant();
		}
	};
	document.addEventListener( 'wp_listen_for_consent_change', check );
	window.addEventListener( 'CookiebotOnAccept', check );
	document.addEventListener( 'cmplz_enable_category', check );
	document.addEventListener( 'cookieyes_consent_update', check );
}

const NAMES = { youtube: 'YouTube', vimeo: 'Vimeo' };
const providers = new Set();

/** Midground's own consent notice (one for the page, naming the services). */
function showBar( provider ) {
	providers.add( NAMES[ provider ] || provider );
	const t = consentCfg().text || {};
	const list = Array.from( providers ).join( ', ' );
	if ( bar ) {
		bar.querySelector( '.mg-consent__text' ).textContent = ( t.message || 'This page shows videos from %s. They load only if you allow it.' ).replace( '%s', list );
		return;
	}
	bar = document.createElement( 'div' );
	bar.className = 'mg-consent';
	bar.setAttribute( 'role', 'region' );
	bar.setAttribute( 'aria-label', t.label || 'Videos from other services' );
	const p = document.createElement( 'p' );
	p.className = 'mg-consent__text';
	p.textContent = ( t.message || 'This page shows videos from %s. They load only if you allow it.' ).replace( '%s', list );
	bar.appendChild( p );
	if ( consentCfg().privacy ) {
		const a = document.createElement( 'a' );
		a.href = consentCfg().privacy;
		a.textContent = t.privacy || 'Privacy policy';
		a.className = 'mg-consent__link';
		bar.appendChild( a );
	}
	const actions = document.createElement( 'div' );
	actions.className = 'mg-consent__actions';
	const yes = document.createElement( 'button' );
	yes.type = 'button';
	yes.className = 'mg-consent__yes';
	yes.textContent = t.allow || 'Allow videos';
	yes.addEventListener( 'click', () => {
		remember( 'yes' );
		grant();
	} );
	const no = document.createElement( 'button' );
	no.type = 'button';
	no.className = 'mg-consent__no';
	no.textContent = t.deny || 'Not now';
	no.addEventListener( 'click', () => {
		remember( 'no' );
		bar.remove();
		bar = null;
	} );
	actions.append( yes, no );
	bar.appendChild( actions );
	document.body.appendChild( bar );
}

/**
 * Run fn once media from other services may load.
 *
 * @param {Function} fn       Callback.
 * @param {string}   provider youtube|vimeo.
 */
export function whenMediaAllowed( fn, provider ) {
	if ( mediaAllowed() ) {
		fn();
		return;
	}
	waiting.add( fn );
	const mode = consentCfg().mode;
	if ( mode === 'cmp' ) {
		listenCmp();
	} else if ( stored() !== 'no' ) {
		showBar( provider );
	}
}

// A link to #mg-consent (for example in the privacy policy) shows the notice again.
document.addEventListener( 'click', ( e ) => {
	const a = e.target.closest && e.target.closest( 'a[href="#mg-consent"]' );
	if ( ! a ) {
		return;
	}
	e.preventDefault();
	try {
		window.localStorage.removeItem( KEY );
	} catch ( err ) {}
	if ( waiting.size || providers.size ) {
		showBar( Array.from( providers )[ 0 ] || 'YouTube' );
	}
} );

/* ---------- Background videos ---------- */

let io = null;

/**
 * Video files start downloading only after the page has loaded, so they never hold up
 * the page (Safari waits for media that starts loading earlier before it finishes the page).
 *
 * @param {Function} fn Callback.
 */
function afterLoad( fn ) {
	if ( document.readyState === 'complete' ) {
		fn();
	} else {
		window.addEventListener( 'load', fn, { once: true } );
	}
}

/**
 * Give a background video its file (once) and play it.
 *
 * @param {HTMLVideoElement} el Video.
 */
function startVideo( el ) {
	afterLoad( () => {
		if ( ! el.getAttribute( 'src' ) ) {
			el.src = el.getAttribute( 'data-src' );
		}
		if ( el.__mgVisible === false ) {
			return;
		}
		const p = el.play();
		if ( p && p.catch ) {
			p.catch( () => {} );
		}
	} );
}

function observer() {
	if ( io || ! ( 'IntersectionObserver' in window ) ) {
		return io;
	}
	io = new IntersectionObserver(
		( entries ) => {
			for ( const entry of entries ) {
				const el = entry.target;
				if ( entry.isIntersecting ) {
					if ( el.tagName === 'VIDEO' ) {
						el.__mgVisible = true;
						startVideo( el );
					} else if ( el.__mgLoad ) {
						el.__mgLoad();
						el.__mgLoad = null;
						io.unobserve( el );
					}
				} else if ( el.tagName === 'VIDEO' ) {
					el.__mgVisible = false;
					el.pause();
				}
			}
		},
		{ rootMargin: '200px 0px' }
	);
	return io;
}

function saveData() {
	const c = navigator.connection;
	return !! ( c && c.saveData );
}

function embedUrl( data ) {
	const start = Math.max( 0, data.start | 0 );
	if ( data.source === 'youtube' ) {
		const q = new URLSearchParams( { autoplay: '1', mute: '1', controls: '0', loop: '1', playlist: data.id, playsinline: '1', rel: '0', modestbranding: '1', disablekb: '1', iv_load_policy: '3' } );
		if ( start ) {
			q.set( 'start', String( start ) );
		}
		return 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent( data.id ) + '?' + q;
	}
	const q = new URLSearchParams( { background: '1', autoplay: '1', muted: '1', loop: '1', dnt: '1', autopause: '0' } );
	return 'https://player.vimeo.com/video/' + encodeURIComponent( data.id ) + '?' + q + ( start ? '#t=' + start + 's' : '' );
}

function embed( box, data ) {
	const iframe = document.createElement( 'iframe' );
	iframe.className = 'mg-bgvideo__frame';
	iframe.src = embedUrl( data );
	iframe.title = ( cfg().i18n || {} ).bgVideo || 'Background video';
	iframe.tabIndex = -1;
	iframe.setAttribute( 'allow', 'autoplay; encrypted-media; picture-in-picture' );
	iframe.setAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );
	iframe.style.opacity = '0';
	iframe.addEventListener( 'load', () => {
		// Give the player a moment to start before hiding the poster underneath.
		setTimeout( () => {
			iframe.style.transition = 'opacity .6s';
			iframe.style.opacity = '1';
		}, 400 );
	} );
	box.appendChild( iframe );
}

/**
 * Start the background videos inside a root.
 *
 * @param {ParentNode} root    Scope.
 * @param {boolean}    reduced Reduced motion.
 */
export function initBackgroundVideos( root, reduced ) {
	const boxes = root.querySelectorAll( '.mg-bgvideo[data-mg-bgvideo]:not([data-mg-ready])' );
	if ( ! boxes.length ) {
		return;
	}
	const phone = window.matchMedia( PHONE ).matches;
	boxes.forEach( ( box ) => {
		box.setAttribute( 'data-mg-ready', '' );
		let data;
		try {
			data = JSON.parse( box.getAttribute( 'data-mg-bgvideo' ) );
		} catch ( e ) {
			return;
		}
		if ( phone && data.mobile === 'none' ) {
			box.classList.add( 'is-off' );
			return;
		}
		// Poster only.
		if ( reduced || saveData() || ( phone && data.mobile !== 'video' ) ) {
			box.classList.add( 'is-poster' );
			return;
		}
		const obs = observer();
		if ( data.source === 'file' || data.source === 'url' ) {
			const video = box.querySelector( 'video' );
			if ( ! video ) {
				return;
			}
			video.muted = true;
			video.defaultMuted = true;
			if ( obs ) {
				obs.observe( video );
			} else {
				startVideo( video );
			}
			return;
		}
		if ( ! data.id ) {
			return;
		}
		whenMediaAllowed( () => {
			if ( obs ) {
				box.__mgLoad = () => embed( box, data );
				obs.observe( box );
			} else {
				embed( box, data );
			}
		}, data.source );
	} );
}

/**
 * Show thumbnails from video services only when allowed (their address tells
 * the service who is visiting). Until then the play button stands alone.
 *
 * @param {ParentNode} root Scope.
 */
export function initConsentImages( root ) {
	const imgs = root.querySelectorAll( 'img[data-mg-consent-src]' );
	if ( ! imgs.length ) {
		return;
	}
	const show = () => imgs.forEach( ( img ) => {
		img.src = img.getAttribute( 'data-mg-consent-src' );
		img.removeAttribute( 'data-mg-consent-src' );
	} );
	if ( mediaAllowed() ) {
		show();
	} else if ( consentCfg().mode === 'cmp' ) {
		waiting.add( show );
		listenCmp();
	} else {
		waiting.add( show );
	}
}

/* ---------- Maps ---------- */

function loadMap( el ) {
	if ( el.classList.contains( 'is-loaded' ) ) {
		return;
	}
	el.classList.add( 'is-loaded' );
	const iframe = document.createElement( 'iframe' );
	iframe.className = 'mg-map__frame';
	iframe.src = el.getAttribute( 'data-mg-map' );
	iframe.title = el.getAttribute( 'data-mg-title' ) || 'Map';
	iframe.loading = 'lazy';
	iframe.setAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );
	el.appendChild( iframe );
}

/**
 * Maps load when media from other services is allowed, or when the visitor
 * presses "Show map" (that map only).
 *
 * @param {ParentNode} root Scope.
 */
export function initMaps( root ) {
	root.querySelectorAll( '[data-mg-map]:not([data-mg-ready])' ).forEach( ( el ) => {
		el.setAttribute( 'data-mg-ready', '' );
		const btn = el.querySelector( '[data-mg-map-load]' );
		if ( btn ) {
			btn.addEventListener( 'click', () => loadMap( el ) );
		}
		if ( mediaAllowed() ) {
			loadMap( el );
			return;
		}
		waiting.add( () => loadMap( el ) );
		if ( consentCfg().mode === 'cmp' ) {
			listenCmp();
		}
	} );
}
