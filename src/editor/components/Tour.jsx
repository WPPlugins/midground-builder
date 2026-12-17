/**
 * Help: a short guided tour of the editor (shown once per user, and from the
 * Help menu), the Help menu itself, and the link to the user guide.
 */
import { useEffect, useLayoutEffect, useRef, useState, createPortal } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useStore } from '../store.js';
import { MenuButton, Button, IconButton } from './ui.jsx';
import { api } from '../api.js';

const cfg = () => window.MidgroundEditorConfig;

/**
 * Tour steps. Each points at a part of the editor; steps whose part is not on
 * screen (for example the side panels on a phone) are skipped.
 */
function steps( narrow ) {
	const client = !! cfg().contentOnly;
	return [
		{
			title: __( 'Welcome to Midground', 'midground-builder' ),
			text: __( 'A one-minute tour of the editor. You can take it again at any time from the Help menu (the question mark at the top).', 'midground-builder' ),
		},
		{
			target: narrow ? '.mg-bottombar' : '.mg-rail',
			title: client ? __( 'Find your way', 'midground-builder' ) : __( 'Add, arrange and design', 'midground-builder' ),
			text: client
				? __( 'Layers lists everything on the page. Page holds the title, the address and the search engine text.', 'midground-builder' )
				: __( 'Add elements and ready-made sections, see every layer, and set colours and fonts for the whole site under Design. The header and footer are under Site.', 'midground-builder' ),
		},
		{
			target: '.mg-stage',
			title: __( 'Your page, as visitors see it', 'midground-builder' ),
			text: client
				? __( 'Click a text or picture to change it. Double-click text to write directly on the page.', 'midground-builder' )
				: __( 'Click to select an element, double-click text to write on the page, and drag the edges of a selected element to change its size or spacing. Drag elements from Add onto the page.', 'midground-builder' ),
		},
		{
			target: narrow ? '.mg-bottombar' : '.mg-inspector',
			title: __( 'Settings for what you select', 'midground-builder' ),
			text: [
				narrow ? __( 'Tap Settings to change the selected element.', 'midground-builder' ) : '',
				client
					? __( 'The content of the selected element: its text, pictures and links.', 'midground-builder' )
					: __( 'Content, Style and Motion for the selected element. A green dot shows that a screen size has its own value, so the phone can differ from the desktop.', 'midground-builder' ),
			]
				.filter( Boolean )
				.join( ' ' ),
		},
		{
			target: '.mg-topbar__center',
			title: __( 'Screen sizes and motion', 'midground-builder' ),
			text: __( 'Switch between desktop, tablet and phone, undo and redo, and pause motion while you edit.', 'midground-builder' ),
		},
		{
			target: '.mg-topbar__right',
			title: __( 'Save and publish', 'midground-builder' ),
			text: __( 'Changes are kept as a draft while you work. Publish or Update when you want visitors to see them.', 'midground-builder' ),
		},
		{
			target: '.mg-help-btn',
			title: __( 'Help is always here', 'midground-builder' ),
			text: __( 'The user guide, keyboard shortcuts and this tour. Press ? to see the shortcuts.', 'midground-builder' ),
		},
	];
}

function rectOf( selector ) {
	if ( ! selector ) {
		return null;
	}
	const el = document.querySelector( selector );
	if ( ! el ) {
		return null;
	}
	const r = el.getBoundingClientRect();
	return r.width && r.height ? r : null;
}

/** Place the card beside the highlighted part, inside the window. */
function place( r, card ) {
	const vw = window.innerWidth;
	const vh = window.innerHeight;
	const w = Math.min( 360, vw - 24 );
	const h = card ? card.offsetHeight : 200;
	if ( ! r ) {
		return { left: ( vw - w ) / 2, top: Math.max( 12, ( vh - h ) / 2 ), width: w };
	}
	const gap = 14;
	const candidates = [
		{ left: r.right + gap, top: r.top }, // right
		{ left: r.left - gap - w, top: r.top }, // left
		{ left: r.left, top: r.bottom + gap }, // below
		{ left: r.left, top: r.top - gap - h }, // above
	];
	const fits = ( c ) => c.left >= 12 && c.left + w <= vw - 12 && c.top >= 12 && c.top + h <= vh - 12;
	const clamp = ( c ) => ( {
		left: Math.min( Math.max( 12, c.left ), vw - w - 12 ),
		top: Math.min( Math.max( 12, c.top ), vh - h - 12 ),
		width: w,
	} );
	const best = candidates.find( fits ) || candidates.find( ( c ) => c.top + h <= vh - 12 && c.top >= 12 ) || { left: ( vw - w ) / 2, top: vh - h - 12 };
	return clamp( best );
}

export function Tour( { onDone } ) {
	const narrow = useStore( ( s ) => s.narrow );
	// Only parts that are on screen now (side panels are hidden on a phone).
	const all = steps( narrow ).filter( ( s ) => ! s.target || rectOf( s.target ) );
	const [ i, setI ] = useState( 0 );
	const [ pos, setPos ] = useState( null );
	const card = useRef( null );
	const step = all[ Math.min( i, all.length - 1 ) ];
	const last = i >= all.length - 1;

	useLayoutEffect( () => {
		const update = () => {
			const r = rectOf( step.target );
			setPos( { r, box: place( r, card.current ) } );
		};
		update();
		window.addEventListener( 'resize', update );
		return () => window.removeEventListener( 'resize', update );
	}, [ i, narrow ] );

	useEffect( () => {
		const previous = document.activeElement;
		const focus = () => card.current && card.current.focus();
		focus();
		// The editor (or the page preview) may still take focus while it settles; the tour keeps it.
		const later = window.setTimeout( focus, 300 );
		const keep = ( e ) => {
			if ( card.current && ! card.current.contains( e.target ) ) {
				focus();
			}
		};
		const back = () => window.setTimeout( focus, 0 );
		document.addEventListener( 'focusin', keep );
		window.addEventListener( 'blur', back );
		return () => {
			window.clearTimeout( later );
			document.removeEventListener( 'focusin', keep );
			window.removeEventListener( 'blur', back );
			if ( previous && previous.focus ) {
				previous.focus();
			}
		};
	}, [] );

	const finish = () => onDone();
	// Keys belong to the tour while it is open: the editor's shortcuts wait.
	const keys = useRef( null );
	keys.current = ( e ) => {
		if ( e.key === 'Escape' ) {
			finish();
		} else if ( e.key === 'ArrowRight' ) {
			if ( ! last ) {
				setI( i + 1 );
			}
		} else if ( e.key === 'ArrowLeft' ) {
			if ( i > 0 ) {
				setI( i - 1 );
			}
		} else if ( e.key === 'Tab' || e.key === 'Enter' || e.key === ' ' ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
	};
	useEffect( () => {
		const onDocKey = ( e ) => keys.current( e );
		document.addEventListener( 'keydown', onDocKey, true );
		return () => document.removeEventListener( 'keydown', onDocKey, true );
	}, [] );
	const onKey = ( e ) => {
		if ( e.key === 'Tab' ) {
			// Keep focus inside the card.
			const list = Array.from( card.current.querySelectorAll( 'button' ) );
			const idx = list.indexOf( document.activeElement );
			if ( e.shiftKey && idx <= 0 ) {
				e.preventDefault();
				list[ list.length - 1 ].focus();
			} else if ( ! e.shiftKey && idx === list.length - 1 ) {
				e.preventDefault();
				list[ 0 ].focus();
			}
		}
	};

	const r = pos && pos.r;
	return createPortal(
		<div className="mg-tour" onKeyDown={ onKey }>
			{ r ? (
				<div className="mg-tour__spot" style={ { left: r.left - 6, top: r.top - 6, width: r.width + 12, height: r.height + 12 } } aria-hidden="true" />
			) : (
				<div className="mg-tour__dim" aria-hidden="true" />
			) }
			<div
				ref={ card }
				className="mg-tour__card"
				role="dialog"
				aria-modal="true"
				aria-labelledby="mg-tour-title"
				aria-describedby="mg-tour-text"
				tabIndex={ -1 }
				style={ pos ? { left: pos.box.left, top: pos.box.top, width: pos.box.width } : { visibility: 'hidden' } }
			>
				<header className="mg-tour__head">
					<p className="mg-tour__count">{ sprintf( /* translators: 1: step, 2: number of steps */ __( '%1$d of %2$d', 'midground-builder' ), i + 1, all.length ) }</p>
					<IconButton icon="x" label={ __( 'Close the tour', 'midground-builder' ) } onClick={ finish } />
				</header>
				<h2 id="mg-tour-title">{ step.title }</h2>
				<p id="mg-tour-text">{ step.text }</p>
				<footer className="mg-tour__foot">
					{ i > 0 ? (
						<Button variant="ghost" onClick={ () => setI( i - 1 ) }>
							{ __( 'Back', 'midground-builder' ) }
						</Button>
					) : (
						<Button variant="ghost" onClick={ finish }>
							{ __( 'Skip the tour', 'midground-builder' ) }
						</Button>
					) }
					<Button variant="primary" onClick={ () => ( last ? finish() : setI( i + 1 ) ) }>
						{ last ? __( 'Start building', 'midground-builder' ) : __( 'Next', 'midground-builder' ) }
					</Button>
				</footer>
			</div>
		</div>,
		document.body
	);
}

/** Help menu in the top bar. */
export function HelpMenu( { onShowShortcuts, onStartTour } ) {
	const guide = cfg().help && cfg().help.guide;
	const feedback = cfg().help && cfg().help.feedback;
	return (
		<span className="mg-help-btn">
			<MenuButton
				label={ __( 'Help', 'midground-builder' ) }
				icon="circle-help"
				items={ [
					guide && { label: __( 'User guide', 'midground-builder' ), icon: 'book-open', onClick: () => window.open( guide, '_blank', 'noopener' ) },
					{ label: __( 'Take the tour', 'midground-builder' ), icon: 'route', onClick: onStartTour },
					{ label: __( 'Keyboard shortcuts', 'midground-builder' ), icon: 'keyboard', onClick: onShowShortcuts, shortcut: '?' },
					feedback && { label: __( 'Send feedback', 'midground-builder' ), icon: 'message-square', onClick: () => window.open( feedback, '_blank', 'noopener' ) },
				] }
			/>
		</span>
	);
}

/** Remember that this person has seen the tour. */
export function markTourDone() {
	if ( cfg().help ) {
		cfg().help.tour = false;
	}
	return api.tourDone().catch( () => {} );
}
