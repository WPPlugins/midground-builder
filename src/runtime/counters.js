/**
 * Numbers in icon boxes count up when they come into view. The final number
 * is already in the page (written the site language's way), so without
 * JavaScript or with reduced motion nothing changes.
 */

const DURATION = 1400;

function format( value, decimals, lang ) {
	try {
		return new Intl.NumberFormat( lang || undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals } ).format( value );
	} catch ( e ) {
		return value.toFixed( decimals );
	}
}

function run( el, lang ) {
	const target = parseFloat( el.getAttribute( 'data-mg-count' ) );
	const decimals = parseInt( el.getAttribute( 'data-mg-decimals' ) || '0', 10 ) || 0;
	const final = el.textContent;
	const start = performance.now();
	const step = ( now ) => {
		const t = Math.min( 1, ( now - start ) / DURATION );
		const eased = 1 - Math.pow( 1 - t, 3 );
		el.textContent = t < 1 ? format( target * eased, decimals, lang ) : final;
		if ( t < 1 ) {
			window.requestAnimationFrame( step );
		}
	};
	window.requestAnimationFrame( step );
}

/**
 * @param {ParentNode} root    Scope.
 * @param {boolean}    reduced Reduced motion.
 */
export function initCounters( root, reduced ) {
	const els = root.querySelectorAll( '[data-mg-count]:not([data-mg-counted])' );
	// Not in the editor preview: the number would restart after every change.
	if ( ! els.length || reduced || document.body.classList.contains( 'mg-canvas' ) || ! ( 'IntersectionObserver' in window ) ) {
		return;
	}
	const lang = document.documentElement.lang;
	const io = new IntersectionObserver(
		( entries ) => {
			for ( const entry of entries ) {
				if ( entry.isIntersecting ) {
					io.unobserve( entry.target );
					run( entry.target, lang );
				}
			}
		},
		{ threshold: 0.6 }
	);
	els.forEach( ( el ) => {
		el.setAttribute( 'data-mg-counted', '' );
		// Reserve the final width so the text around it does not move while counting.
		el.style.display = 'inline-block';
		el.style.minWidth = el.getBoundingClientRect().width + 'px';
		io.observe( el );
	} );
}
