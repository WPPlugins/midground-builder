/**
 * Midground frontend runtime entry. Loaded only on pages that use motion,
 * 3D or interactive elements.
 *
 * Public API (used by the editor canvas):
 *   window.Midground.refresh(root)       re-scan after DOM changes
 *   window.Midground.setPaused(bool)     show everything at rest
 *   window.Midground.setReduced(bool)    simulate prefers-reduced-motion
 *   window.Midground.scrub(el, i, q)     force effect progress (null releases)
 *   window.Midground.progressOf(el)      current progress for the timeline
 *
 * Extensions (Midground Pro) add themselves with
 *   ( window.MidgroundExtensions = window.MidgroundExtensions || [] ).push( ext )
 * before or after the runtime starts. An extension has init( api ) and may have
 * refresh( scope, around ), measure(), setPaused( paused ) and setReduced( reduced ).
 */
import { FxEngine } from './fx.js';
import { initUI, listenOnce } from './ui.js';
import { initBackgroundVideos, initConsentImages, initMaps } from './media.js';
import { initCounters } from './counters.js';
import { initReveal } from './reveal.js';
import { initCarousels } from './carousel.js';
import { initAnnouncements } from './announce.js';

function boot() {
	const root = document.documentElement;
	const motionAttr = document.querySelector( '[data-mg-motion="reduced"], [data-mg-motion="off"]' );
	if ( motionAttr ) {
		root.classList.add( 'mg-reduce-motion' );
	}

	const engine = new FxEngine( window );
	const extensions = [];
	const each = ( method, ...args ) =>
		extensions.forEach( ( ext ) => {
			if ( typeof ext[ method ] === 'function' ) {
				try {
					ext[ method ]( ...args );
				} catch ( err ) {
					window.console && window.console.error( err ); // eslint-disable-line no-console
				}
			}
		} );

	listenOnce();
	try {
		engine.start( document );
	} catch ( err ) {
		engine.fail( err );
	}
	initUI( document, engine.reduced );
	initBackgroundVideos( document, engine.reduced );
	initConsentImages( document );
	initMaps( document );
	initCounters( document, engine.reduced );
	initReveal( document, engine.reduced );
	initCarousels( document, engine.reduced );
	initAnnouncements( document );
	root.classList.add( 'mg-js' );

	const api = {
		engine,
		refresh( scope ) {
			const target = scope || document;
			// The element itself may be one of those looked for, so search from its parent.
			const around = scope && scope.parentElement ? scope.parentElement : target;
			engine.refresh( target );
			initUI( target, engine.reduced );
			initBackgroundVideos( around, engine.reduced );
			initConsentImages( around );
			initMaps( around );
			initCounters( around, engine.reduced );
			initReveal( around, engine.reduced );
			initCarousels( around, engine.reduced );
			initAnnouncements( around );
			each( 'refresh', target, around );
		},
		measure() {
			engine.measure();
			each( 'measure' );
		},
		setPaused( paused ) {
			engine.setPaused( paused );
			each( 'setPaused', paused );
		},
		setReduced( reduced ) {
			root.classList.toggle( 'mg-reduce-motion', !! reduced );
			engine.setReduced( reduced );
			each( 'setReduced', reduced );
		},
		scrub( el, index, q ) {
			engine.scrub( el, index, q );
		},
		progressOf( el ) {
			return engine.progressOf( el );
		},
	};
	window.Midground = api;

	const use = ( ext ) => {
		if ( ! ext || extensions.includes( ext ) ) {
			return;
		}
		extensions.push( ext );
		try {
			ext.init( api );
		} catch ( err ) {
			window.console && window.console.error( err ); // eslint-disable-line no-console
		}
	};
	const waiting = Array.isArray( window.MidgroundExtensions ) ? window.MidgroundExtensions : [];
	window.MidgroundExtensions = { push: use };
	waiting.forEach( use );

	document.dispatchEvent( new CustomEvent( 'midground:ready', { detail: api } ) );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', boot, { once: true } );
} else {
	boot();
}
