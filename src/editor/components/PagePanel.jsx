/**
 * Page settings, revisions and the original (pre-Midground) content.
 * For templates: type, display conditions, priority and preview content.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useStore } from '../store.js';
import { Section, Button, IconButton, Dialog } from './ui.jsx';
import { SelectControl, SegmentedControl, ToggleControl, ColorControl, TextControl, TextareaControl, MediaControl, RangeControl, PostPicker, TermsControl } from './controls.jsx';
import { api, errorMessage } from '../api.js';
import * as A from '../actions.js';

const cfg = () => window.MidgroundEditorConfig;

export function RevisionsList( { onClose } ) {
	const post = useStore( ( s ) => s.post );
	const [ list, setList ] = useState( null );
	const [ busy, setBusy ] = useState( null );
	useEffect( () => {
		api.revisions( post.id ).then( setList ).catch( ( e ) => {
			setList( [] );
			A.notify( errorMessage( e ), 'error' );
		} );
	}, [] );
	const restore = async ( rev ) => {
		setBusy( rev.id );
		try {
			const res = await api.revision( post.id, rev.id );
			const store = window.MidgroundEditor.store;
			store.change( () => res.doc, { selection: [] } );
			A.notify( __( 'Revision loaded into the editor. Save or publish to keep it; undo to go back.', 'midground-builder' ), 'success' );
			onClose && onClose();
		} catch ( e ) {
			A.notify( errorMessage( e ), 'error' );
		} finally {
			setBusy( null );
		}
	};
	if ( ! list ) {
		return <p className="mg-muted">{ __( 'Loading revisions…', 'midground-builder' ) }</p>;
	}
	if ( ! list.length ) {
		return <p className="mg-muted">{ __( 'No revisions yet. A revision is stored every time you save.', 'midground-builder' ) }</p>;
	}
	return (
		<ol className="mg-revisions">
			{ list.map( ( r ) => (
				<li key={ r.id }>
					<div>
						<strong>{ new Date( r.date * 1000 ).toLocaleString() }</strong>
						<span className="mg-muted">
							{ r.author }
							{ r.autosave ? ' · ' + __( 'autosave', 'midground-builder' ) : '' }
						</span>
					</div>
					{ r.hasDoc ? (
						<Button size="s" disabled={ busy === r.id } onClick={ () => restore( r ) }>
							{ __( 'Load', 'midground-builder' ) }
						</Button>
					) : (
						<span className="mg-muted">{ __( 'Made outside Midground', 'midground-builder' ) }</span>
					) }
				</li>
			) ) }
		</ol>
	);
}

function OriginalContent() {
	const { original, post, hasContent, changedOutside } = useStore( ( s ) => ( { original: s.original, post: s.post, hasContent: s.hasContent, changedOutside: s.changedOutside } ) );
	const [ confirm, setConfirm ] = useState( false );
	if ( ! original && ! hasContent ) {
		return <p className="mg-muted">{ __( 'This page was created with Midground. There is no earlier content to restore.', 'midground-builder' ) }</p>;
	}
	return (
		<div className="mg-original">
			{ changedOutside && <p className="mg-warning">{ __( 'The content was changed outside Midground since the last save. Open the import to bring those changes in, or keep working here.', 'midground-builder' ) }</p> }
			{ original ? (
				<>
					<p>
						{ sprintf( /* translators: %s: date */ __( 'The content from before Midground was kept on %s.', 'midground-builder' ), new Date( original.time * 1000 ).toLocaleString() ) }
					</p>
					<Button size="s" icon="rotate-ccw" onClick={ () => setConfirm( true ) }>
						{ __( 'Restore original content', 'midground-builder' ) }
					</Button>
				</>
			) : (
				<p>{ __( 'When you first save, the current content is kept so it can be restored later.', 'midground-builder' ) }</p>
			) }
			<Button size="s" icon="download" onClick={ () => window.MidgroundEditor.openImport() }>
				{ __( 'Convert existing content…', 'midground-builder' ) }
			</Button>
			{ confirm && (
				<Dialog
					title={ __( 'Restore the original content?', 'midground-builder' ) }
					onClose={ () => setConfirm( false ) }
					actions={
						<>
							<Button onClick={ () => setConfirm( false ) }>{ __( 'Cancel', 'midground-builder' ) }</Button>
							<Button variant="danger" onClick={ () => ( window.location.href = cfg().restoreUrl ) }>
								{ __( 'Restore and leave Midground', 'midground-builder' ) }
							</Button>
						</>
					}
				>
					<p>{ __( 'The page will show its original content again and open in the normal editor. Your Midground version is not deleted: open the page in Midground again to continue with it.', 'midground-builder' ) }</p>
					{ window.MidgroundEditor.store.get().dirty && <p className="mg-warning">{ __( 'Unsaved changes in the editor will be lost.', 'midground-builder' ) }</p> }
				</Dialog>
			) }
		</div>
	);
}

function TemplateSettings() {
	const tpl = cfg().template;
	const [ info, setInfo ] = useState( tpl );
	const [ saving, setSaving ] = useState( false );
	const settings = useStore( ( s ) => s.doc.settings || {} );
	const catalog = info.catalog || [];
	const rules = info.conditions || [];
	const save = async ( patch ) => {
		setSaving( true );
		try {
			const res = await api.saveTemplate( window.MidgroundEditor.store.get().post.id, patch );
			setInfo( res );
			A.notify( __( 'Template settings saved', 'midground-builder' ), 'success' );
		} catch ( e ) {
			A.notify( errorMessage( e ), 'error' );
		} finally {
			setSaving( false );
		}
	};
	const setRules = ( next ) => {
		setInfo( { ...info, conditions: next } );
	};
	const ruleDef = ( key ) => catalog.find( ( c ) => c.rule === key );
	return (
		<>
			<Section title={ __( 'Template', 'midground-builder' ) } id="tpl-type">
				<SelectControl label={ __( 'Type', 'midground-builder' ) } value={ info.type } options={ Object.entries( info.types ).map( ( [ v, l ] ) => ( { value: v, label: l } ) ) } onChange={ ( v ) => save( { type: v } ).then( () => window.location.reload() ) } help={ __( 'Changing the type reloads the editor with matching preview content.', 'midground-builder' ) } />
				{ ( info.type === 'header' ) && <ToggleControl label={ __( 'Stick to the top while scrolling', 'midground-builder' ) } checked={ !! settings.sticky } onChange={ ( v ) => A.setSettings( 'sticky', v ) } /> }
			</Section>
			<Section title={ __( 'Where it is shown', 'midground-builder' ) } id="tpl-conditions">
				<p className="mg-field__help">{ __( 'A template is used where one of its “Show on” rules matches and no “Except” rule matches. More specific rules win. Priority decides between equally specific templates.', 'midground-builder' ) }</p>
				<ol className="mg-rules">
					{ rules.map( ( r, i ) => {
						const def = ruleDef( r.rule );
						return (
							<li key={ i } className="mg-rule">
								<SegmentedControl
									label={ __( 'Mode', 'midground-builder' ) }
									value={ r.mode }
									options={ [ { value: 'include', label: __( 'Show on', 'midground-builder' ) }, { value: 'exclude', label: __( 'Except', 'midground-builder' ) } ] }
									onChange={ ( v ) => setRules( rules.map( ( x, j ) => ( j === i ? { ...x, mode: v } : x ) ) ) }
								/>
								<SelectControl label={ __( 'Rule', 'midground-builder' ) } value={ r.rule } options={ catalog.map( ( c ) => ( { value: c.rule, label: c.label } ) ) } onChange={ ( v ) => setRules( rules.map( ( x, j ) => ( j === i ? { ...x, rule: v, value: 0 } : x ) ) ) } />
								{ def && def.picker && def.picker.kind === 'post' && <PostPicker label={ def.picker.label } value={ r.value || undefined } postType={ def.picker.postType } onChange={ ( v ) => setRules( rules.map( ( x, j ) => ( j === i ? { ...x, value: v || 0 } : x ) ) ) } /> }
								{ def && def.picker && def.picker.kind === 'term' && <TermsControl label={ def.picker.label || __( 'Term', 'midground-builder' ) } taxonomy={ def.picker.taxonomy } value={ r.value || undefined } single onChange={ ( v ) => setRules( rules.map( ( x, j ) => ( j === i ? { ...x, value: v || 0 } : x ) ) ) } /> }
								<IconButton icon="trash-2" label={ __( 'Remove rule', 'midground-builder' ) } onClick={ () => setRules( rules.filter( ( _, j ) => j !== i ) ) } />
							</li>
						);
					} ) }
				</ol>
				<div className="mg-row-actions">
					<Button size="s" icon="plus" onClick={ () => setRules( [ ...rules, { mode: 'include', rule: catalog[ 0 ] ? catalog[ 0 ].rule : 'site', value: 0 } ] ) }>
						{ __( 'Add rule', 'midground-builder' ) }
					</Button>
				</div>
				<RangeControl label={ __( 'Priority', 'midground-builder' ) } value={ info.priority || 0 } min={ 0 } max={ 99 } onChange={ ( v ) => setInfo( { ...info, priority: v } ) } help={ __( 'Higher wins when two templates are equally specific.', 'midground-builder' ) } />
				<Button variant="primary" size="s" disabled={ saving } onClick={ () => save( { conditions: info.conditions, priority: info.priority || 0 } ) }>
					{ __( 'Save conditions', 'midground-builder' ) }
				</Button>
				{ info.conflicts && info.conflicts.length > 0 && (
					<div className="mg-warning" role="note">
						<strong>{ __( 'Conflicts', 'midground-builder' ) }</strong>
						<ul>
							{ info.conflicts.map( ( c ) => (
								<li key={ c.id }>
									{ sprintf( /* translators: 1: template title, 2: rule */ __( '“%1$s” uses the same rule (%2$s) and priority. The most recently changed template is used. Change a priority to decide.', 'midground-builder' ), c.title, c.rule ) }
								</li>
							) ) }
						</ul>
					</div>
				) }
				{ window.MidgroundEditor.store.get().post.status !== 'publish' && <p className="mg-warning">{ __( 'Templates apply only when published.', 'midground-builder' ) }</p> }
			</Section>
			{ info.preview && info.preview.length > 0 && (
				<Section title={ __( 'Preview with', 'midground-builder' ) } id="tpl-preview">
					<SelectControl
						label={ __( 'Example content', 'midground-builder' ) }
						value={ settings.previewPost ? String( settings.previewPost ) : '' }
						allowEmpty={ __( 'Latest', 'midground-builder' ) }
						options={ info.preview.map( ( p ) => ( { value: String( p.id ), label: p.label } ) ) }
						onChange={ ( v ) => A.setSettings( 'previewPost', v ? Number( v ) : undefined ) }
						help={ __( 'Dynamic fields in the canvas show this content. Save, then reload to switch the whole preview page.', 'midground-builder' ) }
					/>
				</Section>
			) }
		</>
	);
}

function Count( { text, max } ) {
	const n = ( text || '' ).length;
	return <span className={ 'mg-count' + ( n > max ? ' is-over' : '' ) }>{ sprintf( /* translators: 1: characters used, 2: recommended maximum */ __( '%1$d / %2$d', 'midground-builder' ), n, max ) }</span>;
}

function SeoSettings( { seo, post } ) {
	const info = cfg().seo || {};
	if ( info.plugin ) {
		return <p className="mg-field__help">{ sprintf( /* translators: %s: SEO plugin name */ __( '%s is active, so it handles the search title, description and sharing image. Set them in the WordPress editor for this page; it reads Midground content.', 'midground-builder' ), info.plugin ) }</p>;
	}
	const set = ( k, v ) => {
		const next = { ...seo, [ k ]: v };
		if ( v === undefined || v === '' || v === false ) {
			delete next[ k ];
		}
		A.setSettings( 'seo', Object.keys( next ).length ? next : undefined );
	};
	const title = seo.title || post.title || '';
	const desc = seo.description || info.description || '';
	return (
		<div className="mg-seo">
			<div className="mg-seo__preview" aria-label={ __( 'Search result preview', 'midground-builder' ) } role="img">
				<span className="mg-seo__url">{ ( info.url || '' ).replace( /^https?:\/\//, '' ) }</span>
				<span className="mg-seo__title">{ title + ( info.site ? ' – ' + info.site : '' ) }</span>
				<span className="mg-seo__desc">{ desc || __( 'Add a description, or some text to the page.', 'midground-builder' ) }</span>
			</div>
			<TextControl label={ __( 'Title in search results', 'midground-builder' ) } value={ seo.title } placeholder={ post.title } onChange={ ( v ) => set( 'title', v ) } badge={ <Count text={ seo.title || post.title } max={ 60 } /> } />
			<TextareaControl label={ __( 'Description', 'midground-builder' ) } value={ seo.description } onChange={ ( v ) => set( 'description', v ) } rows={ 3 } badge={ <Count text={ desc } max={ 155 } /> } help={ seo.description ? null : __( 'Empty: the first sentences of the page are used.', 'midground-builder' ) } />
			<MediaControl label={ __( 'Image when shared', 'midground-builder' ) } value={ seo.image } onChange={ ( v ) => set( 'image', v ? { id: v.id, url: v.url } : undefined ) } help={ __( 'Empty: the featured image, or the first image on the page. 1200 × 630 px works everywhere.', 'midground-builder' ) } />
			<ToggleControl label={ __( 'Hide this page from search engines', 'midground-builder' ) } checked={ !! seo.noindex } onChange={ ( v ) => set( 'noindex', v || undefined ) } help={ __( 'Adds “noindex” and leaves the page out of the sitemap.', 'midground-builder' ) } />
		</div>
	);
}

export function PagePanel() {
	const { settings, post } = useStore( ( s ) => ( { settings: s.doc.settings || {}, post: s.post } ) );
	const globals = useStore( ( s ) => s.globals );
	const isTemplate = !! cfg().template;
	const isPartial = !! cfg().partial;
	return (
		<div className="mg-page-panel">
			{ isTemplate && <TemplateSettings /> }
			{ ! isTemplate && ! isPartial && ! cfg().contentOnly && (
				<Section title={ __( 'Page', 'midground-builder' ) } id="page">
					<SegmentedControl
						label={ __( 'Layout', 'midground-builder' ) }
						value={ settings.layout || 'full' }
						onChange={ ( v ) => A.setSettings( 'layout', v === 'full' ? undefined : v ) }
						options={ [
							{ value: 'full', label: __( 'Full width', 'midground-builder' ), title: __( 'Theme header and footer, content edge to edge', 'midground-builder' ) },
							{ value: 'default', label: __( 'Theme', 'midground-builder' ), title: __( 'Theme header, title and a readable column', 'midground-builder' ) },
							{ value: 'canvas', label: __( 'Canvas', 'midground-builder' ), title: __( 'No theme header or footer', 'midground-builder' ) },
						] }
						help={ __( 'Reload the preview (save first) to see layout changes around the content.', 'midground-builder' ) }
					/>
					<ToggleControl label={ __( 'Header over the first section (transparent header)', 'midground-builder' ) } checked={ !! settings.headerOverlay } onChange={ ( v ) => A.setSettings( 'headerOverlay', v ) } />
					<ColorControl label={ __( 'Page background', 'midground-builder' ) } value={ settings.background } globals={ globals } onChange={ ( v ) => A.setSettings( 'background', v ) } />
					<TextControl label={ __( 'Extra body classes', 'midground-builder' ) } value={ settings.bodyClass } onChange={ ( v ) => A.setSettings( 'bodyClass', v ) } />
				</Section>
			) }
			{ ! isTemplate && ! isPartial && (
				<Section title={ __( 'Search and sharing', 'midground-builder' ) } id="seo" initialOpen={ false }>
					<SeoSettings seo={ settings.seo || {} } post={ post } />
				</Section>
			) }
			<Section title={ __( 'Revisions', 'midground-builder' ) } id="revisions" initialOpen={ false }>
				<RevisionsList />
			</Section>
			{ ! isTemplate && ! isPartial && (
				<Section title={ __( 'Original content', 'midground-builder' ) } id="original" initialOpen={ false }>
					<OriginalContent />
				</Section>
			) }
			<p className="mg-muted mg-page-panel__meta">
				{ post.typeLabel } #{ post.id } · { post.status }
			</p>
		</div>
	);
}
