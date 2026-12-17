/**
 * Editor layout. Wide screens: left panel, canvas, inspector. Narrow and
 * touch screens: canvas with bottom sheets for panels and settings.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useStore } from '../store.js';
import { Topbar } from './Topbar.jsx';
import { AddPanel } from './AddPanel.jsx';
import { LayersPanel } from './LayersPanel.jsx';
import { LibraryPanel } from './LibraryPanel.jsx';
import { PagePanel, RevisionsList } from './PagePanel.jsx';
import { DesignPanel } from './DesignPanel.jsx';
import { SitePanel } from './SitePanel.jsx';
import { Inspector } from './Inspector.jsx';
import { ImportDialog } from './ImportDialog.jsx';
import { Tour, markTourDone } from './Tour.jsx';
import { Notices, IconButton, Dialog, Button } from './ui.jsx';
import { Icon } from '../icons.js';
import * as A from '../actions.js';
import { api, errorMessage } from '../api.js';

const cfg = () => window.MidgroundEditorConfig;

function LeftPanel( { dnd } ) {
	const tab = useStore( ( s ) => s.leftTab );
	const store = window.MidgroundEditor.store;
	const tabs = [
		{ id: 'add', icon: 'plus', label: __( 'Add', 'midground-builder' ) },
		{ id: 'layers', icon: 'layers', label: __( 'Layers', 'midground-builder' ) },
		{ id: 'library', icon: 'library', label: __( 'Library', 'midground-builder' ) },
		{ id: 'page', icon: cfg().template ? 'layout-template' : 'file-cog', label: cfg().template ? __( 'Template', 'midground-builder' ) : __( 'Page', 'midground-builder' ) },
		...( cfg().site ? [ { id: 'site', icon: 'app-window', label: __( 'Site', 'midground-builder' ) } ] : [] ),
		{ id: 'design', icon: 'palette', label: __( 'Design', 'midground-builder' ) },
	];
	// Content only: the layers (to find things) and the page panel.
	if ( cfg().contentOnly ) {
		tabs.splice( 0, tabs.length, ...tabs.filter( ( t ) => t.id === 'layers' || t.id === 'page' ) );
	}
	const current = tabs.find( ( t ) => t.id === tab );
	return (
		<div className={ 'mg-left' + ( tab ? ' is-open' : '' ) + ( cfg().contentOnly ? ' is-client' : '' ) }>
			<nav className="mg-rail" aria-label={ __( 'Editor panels', 'midground-builder' ) }>
				{ tabs.map( ( t ) => (
					<button
						key={ t.id }
						type="button"
						className={ 'mg-rail__btn' + ( tab === t.id ? ' is-active' : '' ) }
						aria-pressed={ tab === t.id }
						aria-controls="mg-left-panel"
						onClick={ () => store.set( { leftTab: tab === t.id ? null : t.id } ) }
					>
						<Icon name={ t.icon } size={ 18 } />
						<span>{ t.label }</span>
					</button>
				) ) }
			</nav>
			{ tab && (
				<section id="mg-left-panel" className="mg-panel" aria-label={ current ? current.label : '' }>
					<header className="mg-panel__head">
						<h2>{ current ? current.label : '' }</h2>
						<IconButton icon="x" label={ __( 'Close panel', 'midground-builder' ) } onClick={ () => store.set( { leftTab: null } ) } />
					</header>
					<div className="mg-panel__body">
						{ tab === 'add' && <AddPanel dnd={ dnd } /> }
						{ tab === 'layers' && <LayersPanel dnd={ dnd } /> }
						{ tab === 'library' && <LibraryPanel /> }
						{ tab === 'page' && <PagePanel /> }
						{ tab === 'site' && <SitePanel /> }
						{ tab === 'design' && <DesignPanel /> }
					</div>
				</section>
			) }
		</div>
	);
}

function CanvasFrame( { canvas } ) {
	const { device, error, ready, zoom } = useStore( ( s ) => ( { device: s.device, error: s.canvasError, ready: s.canvasReady, zoom: s.zoom } ) );
	const ref = useRef( null );
	const wrap = useRef( null );
	const [ scale, setScale ] = useState( 1 );
	const width = cfg().devices[ device ].width;
	useEffect( () => {
		canvas.attach( ref.current );
		ref.current.src = cfg().canvasUrl;
	}, [] );
	useEffect( () => {
		const fit = () => {
			if ( ! wrap.current ) {
				return;
			}
			if ( device === 'desktop' ) {
				// Desktop styles start at the desktop breakpoint: a narrower stage shows the
				// page at that width, scaled down, so desktop rules are what you see.
				setScale( Math.min( 1, wrap.current.clientWidth / cfg().desktopMin ) );
				return;
			}
			const avail = wrap.current.clientWidth - 32;
			setScale( Math.min( 1, avail / width ) );
		};
		fit();
		const ro = new window.ResizeObserver( fit );
		ro.observe( wrap.current );
		return () => ro.disconnect();
	}, [ device ] );
	useEffect( () => canvas.setUiScale( scale ), [ scale ] );
	const desktop = device === 'desktop';
	let frameWidth = width + 'px';
	if ( desktop ) {
		frameWidth = scale < 1 ? cfg().desktopMin + 'px' : '100%';
	}
	const pad = desktop ? 0 : 24;
	return (
		<main className={ 'mg-stage is-' + device } ref={ wrap } aria-label={ __( 'Page preview', 'midground-builder' ) }>
			<div className="mg-stage__frame" style={ { width: frameWidth, transform: scale !== 1 ? `scale(${ scale })` : undefined, height: scale !== 1 ? `calc(${ 100 / scale }% - ${ pad / scale }px)` : undefined } }>
				<iframe ref={ ref } title={ __( 'Editable page preview', 'midground-builder' ) } className="mg-canvas" />
				{ ! ready && ! error && (
					<div className="mg-stage__loading" role="status">
						<span className="mg-boot__mark" aria-hidden="true">
							<i />
							<i />
							<i />
						</span>
						{ __( 'Loading the page…', 'midground-builder' ) }
					</div>
				) }
				{ error && (
					<div className="mg-stage__error" role="alert">
						<Icon name="triangle-alert" size={ 24 } />
						<p>{ error }</p>
					</div>
				) }
			</div>
		</main>
	);
}

const SHORTCUTS = () => [
	[ 'Ctrl + Z', __( 'Undo', 'midground-builder' ) ],
	[ 'Ctrl + Shift + Z / Ctrl + Y', __( 'Redo', 'midground-builder' ) ],
	[ 'Ctrl + S', __( 'Save (update or save draft)', 'midground-builder' ) ],
	[ 'Ctrl + D', __( 'Duplicate selected element', 'midground-builder' ) ],
	[ 'Ctrl + C / X / V', __( 'Copy, cut, paste element', 'midground-builder' ) ],
	[ 'Delete', __( 'Delete selected element', 'midground-builder' ) ],
	[ 'Alt + ↑ / ↓', __( 'Move selected element up or down', 'midground-builder' ) ],
	[ 'Alt + ← / →', __( 'Move out of / into the neighbouring container (Layers)', 'midground-builder' ) ],
	[ 'Esc', __( 'Select parent, or stop editing text', 'midground-builder' ) ],
	[ __( 'Double-click text', 'midground-builder' ), __( 'Edit text in place', 'midground-builder' ) ],
	[ 'Ctrl + B / I / K', __( 'Bold, italic, link while editing text', 'midground-builder' ) ],
	[ '1 / 2 / 3', __( 'Desktop / tablet / phone preview (outside text fields)', 'midground-builder' ) ],
	...window.MidgroundEditor.shortcutHelp,
	[ '?', __( 'Show this list', 'midground-builder' ) ],
];

function StartDialog() {
	const { autosave, backup, lock, changedOutside, enabled, hasContent, hasDoc } = useStore( ( s ) => ( {
		autosave: s.pendingAutosave,
		backup: s.pendingBackup,
		lock: s.lock,
		changedOutside: s.changedOutside,
		enabled: s.enabled,
		hasContent: s.hasContent,
		hasDoc: s.hasDoc,
	} ) );
	const store = window.MidgroundEditor.store;
	const [ dismissed, setDismissed ] = useState( false );
	if ( dismissed ) {
		return null;
	}
	if ( lock ) {
		return (
			<Dialog
				title={ __( 'Someone else is editing', 'midground-builder' ) }
				dismissible={ false }
				actions={
					<>
						<Button onClick={ () => ( window.location.href = cfg().listUrl ) }>{ __( 'Go back', 'midground-builder' ) }</Button>
						<Button
							variant="primary"
							onClick={ async () => {
								await api.takeLock( store.get().post.id );
								store.set( { lock: null, readOnly: false } );
								setDismissed( true );
							} }
						>
							{ __( 'Take over', 'midground-builder' ) }
						</Button>
					</>
				}
			>
				<p>{ sprintf( /* translators: %s: name */ __( '%s is working on this page. If you take over, they will not be able to save their changes.', 'midground-builder' ), lock.name || __( 'Another user', 'midground-builder' ) ) }</p>
			</Dialog>
		);
	}
	const recover = backup || autosave;
	if ( recover ) {
		const when = new Date( ( backup ? backup.time : autosave.time * 1000 ) ).toLocaleString();
		return (
			<Dialog
				title={ __( 'Continue where you left off?', 'midground-builder' ) }
				dismissible={ false }
				actions={
					<>
						<Button
							onClick={ () => {
								if ( autosave ) {
									api.discardAutosave( store.get().post.id ).catch( () => {} );
								}
								A.clearLocalBackup( store.get().post.id );
								store.set( { pendingAutosave: null, pendingBackup: null } );
							} }
						>
							{ __( 'Discard', 'midground-builder' ) }
						</Button>
						<Button
							variant="primary"
							onClick={ () => {
								store.change( () => recover.doc, { selection: [] } );
								store.set( { pendingAutosave: null, pendingBackup: null, saveState: 'dirty' } );
								A.notify( __( 'Unsaved changes restored. Save or publish to keep them.', 'midground-builder' ), 'success' );
							} }
						>
							{ __( 'Restore changes', 'midground-builder' ) }
						</Button>
					</>
				}
			>
				<p>
					{ backup
						? sprintf( /* translators: %s: date */ __( 'This browser kept changes from %s that could not be saved.', 'midground-builder' ), when )
						: sprintf( /* translators: %s: date */ __( 'There are autosaved changes from %s that were never published.', 'midground-builder' ), when ) }
				</p>
			</Dialog>
		);
	}
	if ( ! enabled && ! hasDoc && hasContent && ! cfg().template && ! cfg().partial ) {
		return (
			<Dialog
				title={ __( 'This page already has content', 'midground-builder' ) }
				onClose={ () => setDismissed( true ) }
				actions={
					<>
						<Button
							onClick={ () => {
								setDismissed( true );
								window.MidgroundEditor.keepOriginalAsBlock();
							} }
						>
							{ __( 'Keep it as one block', 'midground-builder' ) }
						</Button>
						<Button onClick={ () => setDismissed( true ) }>{ __( 'Start empty', 'midground-builder' ) }</Button>
						<Button
							variant="primary"
							onClick={ () => {
								setDismissed( true );
								window.MidgroundEditor.openImport();
							} }
						>
							{ __( 'Convert to editable elements…', 'midground-builder' ) }
						</Button>
					</>
				}
			>
				<p>{ __( 'Midground can turn headings, text, images, lists, quotes, buttons and columns into editable elements. Anything else is kept exactly as it was. The original stays stored and can be restored at any time.', 'midground-builder' ) }</p>
			</Dialog>
		);
	}
	if ( changedOutside ) {
		return (
			<Dialog
				title={ __( 'Edited outside Midground', 'midground-builder' ) }
				onClose={ () => setDismissed( true ) }
				actions={
					<>
						<Button onClick={ () => setDismissed( true ) }>{ __( 'Keep the Midground version', 'midground-builder' ) }</Button>
						<Button
							variant="primary"
							onClick={ () => {
								setDismissed( true );
								window.MidgroundEditor.openImport();
							} }
						>
							{ __( 'Review and import the changes…', 'midground-builder' ) }
						</Button>
					</>
				}
			>
				<p>{ __( 'The page content was changed in another editor after it was last saved here. Saving in Midground would replace those changes.', 'midground-builder' ) }</p>
			</Dialog>
		);
	}
	return null;
}

export function App( { canvas, dnd } ) {
	const { notices, rightOpen, selection, leftTab, narrow, importOpen } = useStore( ( s ) => ( {
		notices: s.notices,
		rightOpen: s.rightOpen,
		selection: s.selection,
		leftTab: s.leftTab,
		narrow: s.narrow,
		importOpen: s.importOpen,
	} ) );
	const [ showShortcuts, setShowShortcuts ] = useState( false );
	const [ showRevisions, setShowRevisions ] = useState( false );
	const canvasReady = useStore( ( s ) => s.canvasReady );
	// The tour starts by itself once per person, when the page is ready and no
	// other dialog (restore changes, someone else editing …) asks for attention.
	const [ tour, setTour ] = useState( false );
	useEffect( () => {
		if ( ! canvasReady || ! cfg().help || ! cfg().help.tour ) {
			return;
		}
		const timer = window.setInterval( () => {
			if ( ! document.querySelector( '.mg-modal' ) ) {
				window.clearInterval( timer );
				setTour( true );
			}
		}, 700 );
		return () => window.clearInterval( timer );
	}, [ canvasReady ] );
	const store = window.MidgroundEditor.store;
	window.MidgroundEditor.showShortcuts = () => setShowShortcuts( true );
	window.MidgroundEditor.startTour = () => setTour( true );
	const inspectorVisible = narrow ? rightOpen && selection.length > 0 : true;
	return (
		<div className={ 'mg-app' + ( narrow ? ' is-narrow' : '' ) + ( leftTab ? ' has-left' : '' ) + ( inspectorVisible ? ' has-right' : '' ) }>
			<div id="mg-live" className="screen-reader-text" aria-live="polite" />
			<Topbar onShowShortcuts={ () => setShowShortcuts( true ) } onShowRevisions={ () => setShowRevisions( true ) } onStartTour={ () => setTour( true ) } />
			<div className="mg-body">
				<LeftPanel dnd={ dnd } />
				<CanvasFrame canvas={ canvas } />
				{ inspectorVisible && <Inspector canvas={ canvas } /> }
			</div>
			{ narrow && (
				<nav className="mg-bottombar" aria-label={ __( 'Editor tools', 'midground-builder' ) }>
					<button type="button" onClick={ () => store.set( { leftTab: leftTab === 'add' ? null : 'add', rightOpen: false } ) } aria-pressed={ leftTab === 'add' }>
						<Icon name="plus" size={ 20 } />
						<span>{ __( 'Add', 'midground-builder' ) }</span>
					</button>
					<button type="button" onClick={ () => store.set( { leftTab: leftTab === 'layers' ? null : 'layers', rightOpen: false } ) } aria-pressed={ leftTab === 'layers' }>
						<Icon name="layers" size={ 20 } />
						<span>{ __( 'Layers', 'midground-builder' ) }</span>
					</button>
					<button type="button" disabled={ ! selection.length } onClick={ () => store.set( { rightOpen: ! rightOpen, leftTab: null } ) } aria-pressed={ !! rightOpen }>
						<Icon name="sliders-horizontal" size={ 20 } />
						<span>{ __( 'Settings', 'midground-builder' ) }</span>
					</button>
					<button type="button" onClick={ () => store.set( { leftTab: leftTab === 'page' ? null : 'page', rightOpen: false } ) } aria-pressed={ leftTab === 'page' }>
						<Icon name="file-cog" size={ 20 } />
						<span>{ __( 'Page', 'midground-builder' ) }</span>
					</button>
				</nav>
			) }
			<Notices notices={ notices } onDismiss={ A.dismissNotice } />
			<StartDialog />
			{ importOpen && <ImportDialog onClose={ () => store.set( { importOpen: false } ) } /> }
			{ showShortcuts && (
				<Dialog title={ __( 'Keyboard shortcuts', 'midground-builder' ) } onClose={ () => setShowShortcuts( false ) }>
					<dl className="mg-shortcuts">
						{ SHORTCUTS().map( ( [ k, v ] ) => (
							<div key={ k }>
								<dt>
									<kbd>{ k }</kbd>
								</dt>
								<dd>{ v }</dd>
							</div>
						) ) }
					</dl>
				</Dialog>
			) }
			{ showRevisions && (
				<Dialog title={ __( 'Revisions', 'midground-builder' ) } onClose={ () => setShowRevisions( false ) }>
					<RevisionsList onClose={ () => setShowRevisions( false ) } />
				</Dialog>
			) }
			{ window.MidgroundEditor.overlays.map( ( Overlay, i ) => (
				<Overlay key={ i } />
			) ) }
			{ tour && (
				<Tour
					onDone={ () => {
						setTour( false );
						markTourDone();
					} }
				/>
			) }
		</div>
	);
}
