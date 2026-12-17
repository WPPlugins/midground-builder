/**
 * Text reveal: the words (or letters) of a text appear one after another when
 * it comes into view. The text is split into spans at runtime only; the page
 * itself keeps the plain text. Screen readers keep reading whole words (letter
 * splits are hidden from them and the text is given once as a whole).
 */

const SKIP = /^(SCRIPT|STYLE|SVG|TEXTAREA|INPUT|SELECT|BUTTON|IFRAME|VIDEO|CANVAS|MATH)$/;

function split( el, mode ) {
	const letters = mode === 'letters' && ! el.querySelector( 'a, button, input, select, textarea' );
	let i = 0;
	const walk = ( node ) => {
		for ( const child of Array.from( node.childNodes ) ) {
			if ( child.nodeType === 1 ) {
				if ( ! SKIP.test( child.tagName ) && ! child.classList.contains( 'screen-reader-text' ) ) {
					walk( child );
				}
				continue;
			}
			if ( child.nodeType !== 3 || ! child.nodeValue.trim() ) {
				continue;
			}
			const frag = document.createDocumentFragment();
			for ( const part of child.nodeValue.split( /(\s+)/ ) ) {
				if ( ! part ) {
					continue;
				}
				if ( /^\s+$/.test( part ) ) {
					frag.appendChild( document.createTextNode( part ) );
					continue;
				}
				const word = document.createElement( 'span' );
				word.className = 'mg-rv';
				if ( letters ) {
					word.classList.add( 'mg-rv--word' );
					for ( const ch of Array.from( part ) ) {
						const l = document.createElement( 'span' );
						l.className = 'mg-rv mg-rv--letter';
						l.style.setProperty( '--i', String( i++ ) );
						l.textContent = ch;
						word.appendChild( l );
					}
				} else {
					word.style.setProperty( '--i', String( i++ ) );
					word.textContent = part;
				}
				frag.appendChild( word );
			}
			child.replaceWith( frag );
		}
	};
	if ( letters ) {
		// Letters: screen readers get the whole text once, not letter by letter.
		const text = el.textContent.replace( /\s+/g, ' ' ).trim();
		const visual = document.createElement( 'span' );
		visual.setAttribute( 'aria-hidden', 'true' );
		while ( el.firstChild ) {
			visual.appendChild( el.firstChild );
		}
		const sr = document.createElement( 'span' );
		sr.className = 'screen-reader-text';
		sr.textContent = text;
		el.append( sr, visual );
		walk( visual );
	} else {
		walk( el );
	}
	return i;
}

/**
 * @param {ParentNode} root    Scope.
 * @param {boolean}    reduced Reduced motion.
 */
export function initReveal( root, reduced ) {
	if ( reduced || ! ( 'IntersectionObserver' in window ) ) {
		return;
	}
	const els = [];
	root.querySelectorAll( '[data-mg-fx]:not([data-mg-revealed])' ).forEach( ( el ) => {
		let list;
		try {
			list = JSON.parse( el.getAttribute( 'data-mg-fx' ) || '[]' );
		} catch ( e ) {
			return;
		}
		const fx = Array.isArray( list ) ? list.find( ( f ) => f.t === 'reveal' ) : null;
		if ( ! fx ) {
			return;
		}
		const dev = window.innerWidth < 768 ? 2 : window.innerWidth < 1200 ? 1 : 0;
		if ( Array.isArray( fx.m ) && fx.m[ dev ] === 0 ) {
			return;
		}
		el.setAttribute( 'data-mg-revealed', '' );
		split( el, fx.sp );
		el.classList.add( 'mg-reveal', 'mg-reveal--' + ( fx.v || 'rise' ) );
		el.style.setProperty( '--mg-rv-d', ( fx.d || 650 ) + 'ms' );
		el.style.setProperty( '--mg-rv-st', ( fx.st ?? 60 ) + 'ms' );
		el.style.setProperty( '--mg-rv-dl', ( fx.dl || 0 ) + 'ms' );
		els.push( el );
	} );
	if ( ! els.length ) {
		return;
	}
	const io = new IntersectionObserver(
		( entries ) => {
			for ( const entry of entries ) {
				if ( entry.isIntersecting ) {
					io.unobserve( entry.target );
					entry.target.classList.add( 'is-in' );
				}
			}
		},
		{ threshold: 0.25 }
	);
	// Start hidden, then watch: the first frame shows the starting state.
	window.requestAnimationFrame( () => els.forEach( ( el ) => io.observe( el ) ) );
}
