/**
 * Top bar: exit, title, device preview, undo/redo, motion preview, save state and publish.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useStore } from '../store.js';
import { IconButton, MenuButton, Button } from './ui.jsx';
import { Icon } from '../icons.js';
import * as A from '../actions.js';
import * as Ops from '../../shared/doc-ops.js';
import { overrideBuckets } from './StylePanel.jsx';
import { HelpMenu } from './Tour.jsx';

const cfg = () => window.MidgroundEditorConfig;

function timeAgo( ts ) {
	if ( ! ts ) {
		return '';
	}
	const d = new Date( ts );
	return d.toLocaleTimeString( undefined, { hour: '2-digit', minute: '2-digit' } );
}

function SaveState() {
	const { state, lastSaved, lastAutosave, error, dirty, rendering } = useStore( ( s ) => ( {
		state: s.saveState,
		lastSaved: s.lastSaved,
		lastAutosave: s.lastAutosave,
		error: s.saveError,
		dirty: s.dirty,
		rendering: s.rendering,
	} ) );
	let label;
	let tone = 'ok';
	switch ( state ) {
		case 'saving':
			label = __( 'Saving…', 'midground-builder' );
			tone = 'busy';
			break;
		case 'autosaving':
			label = __( 'Autosaving…', 'midground-builder' );
			tone = 'busy';
			break;
		case 'autosaved':
			/* translators: %s: time */
			label = sprintf( __( 'Draft autosaved %s · not published', 'midground-builder' ), timeAgo( lastAutosave ) );
			tone = 'draft';
			break;
		case 'error':
			label = __( 'Not saved', 'midground-builder' );
			tone = 'error';
			break;
		case 'dirty':
			label = __( 'Unsaved changes', 'midground-builder' );
			tone = 'draft';
			break;
		default:
			label = lastSaved ? sprintf( /* translators: %s: time */ __( 'Saved %s', 'midground-builder' ), timeAgo( lastSaved ) ) : dirty ? __( 'Unsaved changes', 'midground-builder' ) : __( 'All changes saved', 'midground-builder' );
			tone = dirty ? 'draft' : 'ok';
	}
	return (
		<div className={ 'mg-savestate is-' + tone } role="status" aria-live="polite" title={ error || label }>
			<span className="mg-savestate__dot" aria-hidden="true" />
			<span className="mg-savestate__text">{ label }</span>
			{ rendering && <span className="screen-reader-text">{ __( 'Updating preview', 'midground-builder' ) }</span> }
			{ state === 'error' && (
				<button type="button" className="mg-link-btn" onClick={ () => A.save( 'keep' ).catch( () => {} ) }>
					{ __( 'Retry', 'midground-builder' ) }
				</button>
			) }
		</div>
	);
}

export function Topbar( { onShowShortcuts, onShowRevisions, onStartTour } ) {
	const { post, device, canUndo, canRedo, motionPreview, title, dirty, readOnly, saveState } = useStore( ( s ) => ( {
		post: s.post,
		device: s.device,
		canUndo: s.canUndo,
		canRedo: s.canRedo,
		motionPreview: s.motionPreview,
		title: s.title,
		dirty: s.dirty,
		readOnly: s.readOnly,
		saveState: s.saveState,
	} ) );
	// Screen sizes where the selected element has its own values (green dot on the button).
	const own = useStore( ( s ) => {
		const node = s.selection[ 0 ] ? Ops.findNode( s.doc.content, s.selection[ 0 ] ) : null;
		const b = overrideBuckets( node );
		if ( node && node.hideOn ) {
			node.hideOn.forEach( ( d ) => b.push( d === 'desktop' ? 'base' : d ) );
		}
		return b.join( ',' );
	} );
	const store = window.MidgroundEditor.store;
	const [ draftTitle, setDraftTitle ] = useState( title );
	useEffect( () => setDraftTitle( title ), [ title ] );
	const published = [ 'publish', 'private', 'future' ].includes( post.status );
	const devices = cfg().devices;
	const icons = { desktop: 'monitor', tablet: 'tablet', mobile: 'smartphone' };
	const isTemplate = !! cfg().template;
	const isPartial = !! cfg().partial;
	const busy = saveState === 'saving';

	return (
		<header className="mg-topbar">
			<div className="mg-topbar__left">
				<MenuButton
					label={ __( 'Midground menu', 'midground-builder' ) }
					icon="layers-2"
					items={ [
						{ label: __( 'Back to the list', 'midground-builder' ), icon: 'arrow-left', onClick: () => ( window.location.href = cfg().listUrl ) },
						{ label: __( 'Dashboard', 'midground-builder' ), icon: 'log-out', onClick: () => ( window.location.href = cfg().adminUrl ) },
						! isTemplate && ! isPartial && { label: __( 'View page', 'midground-builder' ), icon: 'external-link', onClick: () => window.open( post.link, '_blank', 'noopener' ) },
						{ separator: true },
						{ label: __( 'Revisions', 'midground-builder' ), icon: 'history', onClick: onShowRevisions },
						...window.MidgroundEditor.topbarMenu.map( ( fn ) => fn() ),
						{ label: __( 'Keyboard shortcuts', 'midground-builder' ), icon: 'keyboard', onClick: onShowShortcuts, shortcut: '?' },
					] }
				/>
				<div className="mg-topbar__title">
					<label htmlFor="mg-title" className="screen-reader-text">
						{ __( 'Title', 'midground-builder' ) }
					</label>
					<input
						id="mg-title"
						className="mg-title-input"
						value={ draftTitle || '' }
						placeholder={ __( 'Add a title', 'midground-builder' ) }
						onChange={ ( e ) => setDraftTitle( e.target.value ) }
						onBlur={ () => {
							if ( draftTitle !== title ) {
								store.set( { title: draftTitle, dirty: true, saveState: 'dirty' } );
							}
						} }
						onKeyDown={ ( e ) => e.key === 'Enter' && e.target.blur() }
						disabled={ readOnly }
					/>
					<span className="mg-topbar__type">{ isTemplate ? cfg().template.types[ cfg().template.type ] : post.typeLabel }</span>
				</div>
			</div>

			<div className="mg-topbar__center" role="group" aria-label={ __( 'Preview size', 'midground-builder' ) }>
				{ Object.entries( devices ).map( ( [ key, d ] ) => (
					<IconButton
						key={ key }
						icon={ icons[ key ] }
						className={ 'mg-devbtn' + ( own.split( ',' ).includes( key === 'desktop' ? 'base' : key ) ? ' has-own' : '' ) }
						label={
							own.split( ',' ).includes( key === 'desktop' ? 'base' : key )
								? sprintf( /* translators: 1: device, 2: width */ __( '%1$s (%2$dpx) – the selected element has its own settings here', 'midground-builder' ), d.label, d.width )
								: sprintf( /* translators: 1: device, 2: width */ __( '%1$s (%2$dpx)', 'midground-builder' ), d.label, d.width )
						}
						pressed={ device === key }
						onClick={ () => store.set( { device: key } ) }
					/>
				) ) }
				<span className="mg-topbar__sep" aria-hidden="true" />
				<IconButton icon="undo-2" label={ __( 'Undo (Ctrl+Z)', 'midground-builder' ) } disabled={ ! canUndo || readOnly } onClick={ () => store.undo() } />
				<IconButton icon="redo-2" className="mg-hide-phone" label={ __( 'Redo (Ctrl+Shift+Z)', 'midground-builder' ) } disabled={ ! canRedo || readOnly } onClick={ () => store.redo() } />
				<span className="mg-topbar__sep" aria-hidden="true" />
				<span className="mg-hide-phone">
				<MenuButton
					label={ __( 'Motion preview', 'midground-builder' ) }
					icon={ motionPreview === 'live' ? 'play' : motionPreview === 'paused' ? 'pause' : 'accessibility' }
					items={ [
						{ label: __( 'Show motion', 'midground-builder' ), icon: 'play', onClick: () => store.set( { motionPreview: 'live' } ) },
						{ label: __( 'Pause motion while editing', 'midground-builder' ), icon: 'pause', onClick: () => store.set( { motionPreview: 'paused' } ) },
						{ label: __( 'Preview with reduced motion', 'midground-builder' ), icon: 'accessibility', onClick: () => store.set( { motionPreview: 'reduced' } ) },
					] }
				/>
				</span>
			</div>

			<div className="mg-topbar__right">
				<HelpMenu onShowShortcuts={ onShowShortcuts } onStartTour={ onStartTour } />
				<SaveState />
				{ ! isTemplate && ! isPartial && (
					<IconButton
						icon="external-link"
						label={ __( 'Preview in a new tab', 'midground-builder' ) }
						onClick={ async () => {
							const win = window.open( 'about:blank', '_blank' );
							try {
								if ( dirty ) {
									await A.autosave();
								}
							} finally {
								if ( win ) {
									win.location.href = published && ! dirty ? post.link : post.previewUrl + ( post.previewUrl.includes( '?' ) ? '&' : '?' ) + 'midground_preview_autosave=1';
								}
							}
						} }
					/>
				) }
				{ published ? (
					<Button variant="primary" disabled={ busy || readOnly || ( ! dirty && saveState !== 'autosaved' ) } onClick={ () => A.save( 'publish' ).catch( () => {} ) }>
						{ busy ? __( 'Saving…', 'midground-builder' ) : __( 'Update', 'midground-builder' ) }
					</Button>
				) : (
					<>
						<Button variant="ghost" disabled={ busy || readOnly } onClick={ () => A.save( 'draft' ).catch( () => {} ) }>
							{ __( 'Save draft', 'midground-builder' ) }
						</Button>
						<Button variant="primary" disabled={ busy || readOnly } onClick={ () => A.save( 'publish' ).catch( () => {} ) }>
							{ post.canPublish ? __( 'Publish', 'midground-builder' ) : __( 'Submit for review', 'midground-builder' ) }
						</Button>
					</>
				) }
			</div>
		</header>
	);
}
