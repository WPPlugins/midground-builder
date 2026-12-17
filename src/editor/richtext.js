/**
 * Rich text helpers shared by the settings-panel editor and in-place editing:
 * cleaning edited HTML, and turning headings written inside a Text element
 * into Heading elements of their own (so they can be styled like any heading).
 */

const INLINE = /^(BR|STRONG|B|EM|I|U|S|DEL|A|CODE|MARK|SUB|SUP|SPAN|SMALL)$/;
const RICH = /^(P|BR|STRONG|B|EM|I|U|S|DEL|A|UL|OL|LI|H1|H2|H3|H4|H5|H6|BLOCKQUOTE|CODE|MARK|SUB|SUP|SPAN|SMALL)$/;
const BLOCKS_WITH_ALIGN = /^(P|H1|H2|H3|H4|H5|H6|LI|BLOCKQUOTE)$/;

/** Only these inline styles survive (the server applies the same rule through kses). */
function cleanStyle( el ) {
	const keep = [];
	const align = el.style.textAlign;
	if ( align && BLOCKS_WITH_ALIGN.test( el.tagName ) && /^(left|center|right|justify)$/.test( align ) ) {
		keep.push( 'text-align:' + align );
	}
	const color = el.style.color;
	if ( color && el.tagName === 'SPAN' && /^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|var\(--mg-c-[a-z0-9-]+\))$/i.test( color.trim() ) ) {
		keep.push( 'color:' + color.trim() );
	}
	return keep.join( ';' );
}

/**
 * Clean HTML produced by a contenteditable.
 *
 * @param {string}  html HTML.
 * @param {boolean} rich Block-level content allowed (paragraphs, lists, headings).
 */
export function sanitizeRich( html, rich ) {
	const tpl = document.createElement( 'template' );
	tpl.innerHTML = html;
	const allowed = rich ? RICH : INLINE;
	const walk = ( parent ) => {
		for ( const node of Array.from( parent.childNodes ) ) {
			if ( node.nodeType === 1 ) {
				if ( node.tagName === 'DIV' && rich ) {
					const p = document.createElement( 'p' );
					while ( node.firstChild ) {
						p.appendChild( node.firstChild );
					}
					const style = node.getAttribute( 'style' );
					if ( style ) {
						p.setAttribute( 'style', style );
					}
					node.replaceWith( p );
					walk( p );
					continue;
				}
				if ( node.tagName === 'STRIKE' ) {
					// execCommand('strikeThrough') in some browsers.
					const s = document.createElement( 's' );
					while ( node.firstChild ) {
						s.appendChild( node.firstChild );
					}
					node.replaceWith( s );
					walk( s );
					continue;
				}
				if ( node.tagName === 'FONT' ) {
					// execCommand('foreColor') without styleWithCSS: turn into a span.
					const span = document.createElement( 'span' );
					if ( node.getAttribute( 'color' ) ) {
						span.style.color = node.getAttribute( 'color' );
					}
					while ( node.firstChild ) {
						span.appendChild( node.firstChild );
					}
					node.replaceWith( span );
					walk( span );
					continue;
				}
				if ( ! allowed.test( node.tagName ) ) {
					node.replaceWith( document.createTextNode( node.textContent ) );
					continue;
				}
				const style = cleanStyle( node );
				for ( const attr of Array.from( node.attributes ) ) {
					const keep = node.tagName === 'A' && [ 'href', 'target', 'rel' ].includes( attr.name );
					if ( ! keep ) {
						node.removeAttribute( attr.name );
					}
				}
				if ( style ) {
					node.setAttribute( 'style', style );
				}
				if ( node.tagName === 'A' && /^\s*(javascript|data|vbscript):/i.test( node.getAttribute( 'href' ) || '' ) ) {
					node.removeAttribute( 'href' );
				}
				if ( node.tagName === 'SPAN' && ! node.attributes.length ) {
					// Empty spans left behind by editing.
					const frag = document.createDocumentFragment();
					while ( node.firstChild ) {
						frag.appendChild( node.firstChild );
					}
					const kids = Array.from( frag.childNodes );
					node.replaceWith( frag );
					kids.forEach( ( k ) => k.nodeType === 1 && walk( k ) );
					continue;
				}
				walk( node );
			} else if ( node.nodeType !== 3 ) {
				node.remove();
			}
		}
	};
	walk( tpl.content );
	return tpl.innerHTML.replace( /&nbsp;/g, ' ' ).trim();
}

/**
 * Split rich HTML into text runs and headings (top level only).
 *
 * @param {string} html Clean rich HTML.
 * @return {Array<{kind:string, html:string, level?:string}>} Parts; one text part when there are no headings.
 */
export function splitHeadings( html ) {
	const tpl = document.createElement( 'template' );
	tpl.innerHTML = html || '';
	const parts = [];
	let run = [];
	const flush = () => {
		const text = run.join( '' ).trim();
		if ( text ) {
			parts.push( { kind: 'text', html: text } );
		}
		run = [];
	};
	for ( const node of Array.from( tpl.content.childNodes ) ) {
		if ( node.nodeType === 1 && /^H[1-6]$/.test( node.tagName ) ) {
			flush();
			const inner = sanitizeRich( node.innerHTML, false );
			if ( inner.trim() ) {
				parts.push( { kind: 'heading', level: node.tagName.toLowerCase(), html: inner } );
			}
			continue;
		}
		run.push( node.nodeType === 1 ? node.outerHTML : node.textContent );
	}
	flush();
	return parts;
}

/** Whether rich HTML has headings at the top level. */
export function hasHeadings( html ) {
	return splitHeadings( html ).some( ( p ) => p.kind === 'heading' );
}
