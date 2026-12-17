/**
 * Rich text field for the settings panel: a formatting toolbar over an editable
 * area, with an HTML view. In Text elements, headings become Heading elements
 * of their own (see actions.splitTextHeadings) when you leave the field.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Field, IconButton, Popover } from './ui.jsx';
import { Icon } from '../icons.js';
import { colorTokens } from './controls.jsx';
import { sanitizeRich, hasHeadings } from '../richtext.js';

/** A colour no one picks on purpose, swapped for a design-colour token after execCommand. */
const MARKER = '#010203';

/**
 * Apply a text colour to the selection. Design colours are stored as their
 * token (var(--mg-c-…)) so the text follows later changes to the palette.
 *
 * @param {Document}    doc  Document holding the selection.
 * @param {HTMLElement} root Editable element.
 * @param {string}      c    Color value or token.
 */
export function applyColor( doc, root, c ) {
	try {
		doc.execCommand( 'styleWithCSS', false, true );
	} catch ( e ) {}
	if ( ! c.startsWith( 'var(' ) ) {
		doc.execCommand( 'foreColor', false, c );
		return;
	}
	doc.execCommand( 'foreColor', false, MARKER );
	root.querySelectorAll( '[style]' ).forEach( ( el ) => {
		if ( /^rgb\(1,\s*2,\s*3\)$|^#010203$/i.test( el.style.color ) ) {
			el.style.color = c;
		}
	} );
	root.querySelectorAll( 'font[color="#010203"]' ).forEach( ( el ) => {
		const span = doc.createElement( 'span' );
		span.style.color = c;
		while ( el.firstChild ) {
			span.appendChild( el.firstChild );
		}
		el.replaceWith( span );
	} );
}

/** CSS custom properties so design colours show in the settings panel too. */
function tokenVars( globals ) {
	const out = {};
	( ( globals && globals.colors ) || [] ).forEach( ( c ) => {
		out[ '--mg-c-' + c.slug ] = c.value;
	} );
	return out;
}

export function RichTextControl( { label, value, onChange, help, badge, headings = false, onCommit, globals } ) {
	const area = useRef( null );
	const colorBtn = useRef( null );
	const focused = useRef( false );
	const timer = useRef( 0 );
	const saved = useRef( null );
	const [ htmlMode, setHtmlMode ] = useState( false );
	const [ block, setBlock ] = useState( 'p' );
	const [ colorOpen, setColorOpen ] = useState( false );

	// Keep the editable area in sync when the value changes elsewhere (canvas, undo).
	useEffect( () => {
		const el = area.current;
		if ( el && ! focused.current && el.innerHTML !== ( value || '' ) ) {
			el.innerHTML = value || '';
		}
	}, [ value, htmlMode ] );

	const emit = () => {
		const el = area.current;
		if ( ! el ) {
			return;
		}
		const clean = sanitizeRich( el.innerHTML, true );
		if ( clean !== ( value || '' ) ) {
			onChange( clean );
		}
	};
	const emitSoon = () => {
		clearTimeout( timer.current );
		timer.current = setTimeout( emit, 200 );
	};
	const saveRange = () => {
		const s = document.getSelection();
		if ( s && s.rangeCount && area.current && area.current.contains( s.anchorNode ) ) {
			saved.current = s.getRangeAt( 0 ).cloneRange();
		}
	};
	// Put the caret back where it was before a toolbar control took focus.
	const focusArea = () => {
		const el = area.current;
		const s = document.getSelection();
		const inside = s && s.rangeCount && el.contains( s.anchorNode );
		el.focus();
		if ( ! inside && saved.current ) {
			s.removeAllRanges();
			s.addRange( saved.current );
		}
	};
	const trackBlock = () => {
		saveRange();
		const sel = document.getSelection();
		let n = sel && sel.anchorNode;
		while ( n && n !== area.current ) {
			if ( n.nodeType === 1 && /^(P|H[1-6]|BLOCKQUOTE|LI)$/.test( n.tagName ) ) {
				setBlock( n.tagName === 'LI' ? 'p' : n.tagName.toLowerCase() );
				return;
			}
			n = n.parentNode;
		}
		setBlock( 'p' );
	};
	const exec = ( cmd, arg = null ) => {
		focusArea();
		const css = cmd === 'foreColor' || cmd.startsWith( 'justify' );
		try {
			document.execCommand( 'styleWithCSS', false, css );
		} catch ( e ) {}
		document.execCommand( cmd, false, arg );
		clearTimeout( timer.current );
		emit();
		trackBlock();
		if ( cmd === 'formatBlock' && /^<h/i.test( arg || '' ) && headings && onCommit ) {
			// A heading was made: turn it into a Heading element straight away.
			setTimeout( onCommit, 0 );
		}
	};
	const link = () => {
		const url = window.prompt( __( 'Link address (https://…, /page, #section, mailto:)', 'midground-builder' ), 'https://' );
		if ( url && ! /^\s*(javascript|data|vbscript):/i.test( url ) ) {
			exec( 'createLink', url.trim() );
		}
	};
	const color = ( c ) => {
		setColorOpen( false );
		if ( ! c ) {
			exec( 'removeFormat' );
			return;
		}
		focusArea();
		applyColor( document, area.current, c );
		emit();
	};

	const blocks = [
		[ 'p', __( 'Paragraph', 'midground-builder' ) ],
		...( headings ? [ 1, 2, 3, 4, 5, 6 ].map( ( n ) => [ 'h' + n, __( 'Heading', 'midground-builder' ) + ' ' + n ] ) : [] ),
		[ 'blockquote', __( 'Quote', 'midground-builder' ) ],
	];
	const btn = ( icon, text, onClick, extra = {} ) => (
		<IconButton
			icon={ icon }
			size={ 15 }
			label={ text }
			onMouseDown={ ( e ) => e.preventDefault() }
			onClick={ onClick }
			disabled={ htmlMode && icon !== 'code' }
			{ ...extra }
		/>
	);
	const hasOldHeadings = headings && ! htmlMode && hasHeadings( value || '' );

	return (
		<Field label={ label } help={ help } badge={ badge }>
			<div className={ 'mg-rte' + ( htmlMode ? ' is-html' : '' ) }>
				<div className="mg-rte__bar" role="toolbar" aria-label={ __( 'Text formatting', 'midground-builder' ) }>
					<select
						className="mg-input mg-rte__block"
						value={ block }
						disabled={ htmlMode }
						aria-label={ __( 'Paragraph or heading', 'midground-builder' ) }
						onMouseDown={ saveRange }
						onChange={ ( e ) => exec( 'formatBlock', '<' + e.target.value + '>' ) }
					>
						{ blocks.map( ( [ v, l ] ) => (
							<option key={ v } value={ v }>
								{ l }
							</option>
						) ) }
					</select>
					{ btn( 'bold', __( 'Bold (Ctrl+B)', 'midground-builder' ), () => exec( 'bold' ) ) }
					{ btn( 'italic', __( 'Italic (Ctrl+I)', 'midground-builder' ), () => exec( 'italic' ) ) }
					{ btn( 'underline', __( 'Underline (Ctrl+U)', 'midground-builder' ), () => exec( 'underline' ) ) }
					{ btn( 'strikethrough', __( 'Strikethrough', 'midground-builder' ), () => exec( 'strikeThrough' ) ) }
					<span className="mg-rte__sep" aria-hidden="true" />
					{ btn( 'list', __( 'Bulleted list', 'midground-builder' ), () => exec( 'insertUnorderedList' ) ) }
					{ btn( 'list-ordered', __( 'Numbered list', 'midground-builder' ), () => exec( 'insertOrderedList' ) ) }
					{ btn( 'link', __( 'Link (Ctrl+K)', 'midground-builder' ), link ) }
					{ btn( 'unlink', __( 'Remove link', 'midground-builder' ), () => exec( 'unlink' ) ) }
					<span className="mg-rte__sep" aria-hidden="true" />
					{ btn( 'align-left', __( 'Align left', 'midground-builder' ), () => exec( 'justifyLeft' ) ) }
					{ btn( 'align-center', __( 'Center', 'midground-builder' ), () => exec( 'justifyCenter' ) ) }
					{ btn( 'align-right', __( 'Align right', 'midground-builder' ), () => exec( 'justifyRight' ) ) }
					<span ref={ colorBtn }>{ btn( 'baseline', __( 'Text color', 'midground-builder' ), () => setColorOpen( ! colorOpen ), { 'aria-expanded': colorOpen } ) }</span>
					{ btn( 'remove-formatting', __( 'Clear formatting', 'midground-builder' ), () => exec( 'removeFormat' ) ) }
					<span className="mg-rte__sep" aria-hidden="true" />
					<IconButton
						icon="code"
						size={ 15 }
						label={ htmlMode ? __( 'Back to the text editor', 'midground-builder' ) : __( 'Edit HTML', 'midground-builder' ) }
						pressed={ htmlMode }
						onClick={ () => {
							if ( ! htmlMode ) {
								emit();
							}
							setHtmlMode( ! htmlMode );
						} }
					/>
				</div>
				{ htmlMode ? (
					<textarea
						className="mg-input is-code mg-rte__html"
						rows={ 8 }
						value={ value || '' }
						aria-label={ label }
						spellCheck={ false }
						onChange={ ( e ) => onChange( e.target.value ) }
						onBlur={ () => headings && onCommit && onCommit() }
					/>
				) : (
					<div
						ref={ area }
						className="mg-rte__area"
						style={ tokenVars( globals ) }
						contentEditable
						suppressContentEditableWarning
						role="textbox"
						aria-multiline="true"
						aria-label={ label }
						spellCheck
						onFocus={ () => {
							focused.current = true;
							try {
								document.execCommand( 'defaultParagraphSeparator', false, 'p' );
							} catch ( e ) {}
						} }
						onBlur={ () => {
							saveRange();
							focused.current = false;
							clearTimeout( timer.current );
							emit();
							if ( headings && onCommit ) {
								setTimeout( onCommit, 0 );
							}
						} }
						onInput={ emitSoon }
						onKeyUp={ trackBlock }
						onMouseUp={ trackBlock }
						onKeyDown={ ( e ) => {
							const mod = e.ctrlKey || e.metaKey;
							if ( mod && e.key.toLowerCase() === 'k' ) {
								e.preventDefault();
								link();
							}
							if ( mod && e.key.toLowerCase() === 'u' ) {
								e.preventDefault();
								exec( 'underline' );
							}
							// Keep editor-wide shortcuts (undo, delete element…) out of the text field.
							e.stopPropagation();
						} }
						onPaste={ ( e ) => {
							e.preventDefault();
							const html = e.clipboardData.getData( 'text/html' );
							if ( html ) {
								document.execCommand( 'insertHTML', false, sanitizeRich( html, true ) );
							} else {
								document.execCommand( 'insertText', false, e.clipboardData.getData( 'text/plain' ) );
							}
						} }
					/>
				) }
				{ colorOpen && (
					<Popover anchor={ colorBtn.current } onClose={ () => setColorOpen( false ) } label={ __( 'Text color', 'midground-builder' ) } className="mg-color-pop">
						<div className="mg-swatches">
							{ colorTokens( globals || {} ).map( ( t ) => (
								<button key={ t.value } type="button" className="mg-swatch" style={ { background: t.color } } title={ t.label } aria-label={ t.label } onMouseDown={ ( e ) => e.preventDefault() } onClick={ () => color( t.value ) } />
							) ) }
						</div>
						<div className="mg-color__custom">
							<input type="color" aria-label={ __( 'Pick a color', 'midground-builder' ) } onChange={ ( e ) => color( e.target.value ) } />
							<button type="button" className="mg-link-btn" onMouseDown={ ( e ) => e.preventDefault() } onClick={ () => color( null ) }>
								{ __( 'Remove color', 'midground-builder' ) }
							</button>
						</div>
					</Popover>
				) }
				{ hasOldHeadings && (
					<div className="mg-warning mg-rte__note">
						<p>{ __( 'This text contains headings. Make them Heading elements to set their size, weight and color.', 'midground-builder' ) }</p>
						<button type="button" className="mg-link-btn" onClick={ onCommit }>
							<Icon name="heading" size={ 14 } /> { __( 'Make heading elements', 'midground-builder' ) }
						</button>
					</div>
				) }
			</div>
		</Field>
	);
}
