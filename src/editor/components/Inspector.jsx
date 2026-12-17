/**
 * Settings for the selected element: Content, Style, Motion, Advanced.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useStore } from '../store.js';
import { Tabs, IconButton, EmptyState, Button, MenuButton } from './ui.jsx';
import { PropControl } from './controls.jsx';
import { StylePanel, AdvancedPanel } from './StylePanel.jsx';
import { MotionPanel } from './MotionPanel.jsx';
import { findNode, ancestors } from '../../shared/doc-ops.js';
import { Icon } from '../icons.js';
import * as A from '../actions.js';

const cfg = () => window.MidgroundEditorConfig;

function Breadcrumbs( { node, doc } ) {
	const trail = ancestors( doc.content, node.id );
	return (
		<nav className="mg-crumbs" aria-label={ __( 'Element path', 'midground-builder' ) }>
			<ol>
				{ trail.map( ( a ) => (
					<li key={ a.id }>
						<button type="button" onClick={ () => A.select( a.id ) }>
							{ A.nodeLabel( a ) }
						</button>
					</li>
				) ) }
				<li aria-current="true">{ A.nodeLabel( node ) }</li>
			</ol>
		</nav>
	);
}

function ContentPanel( { node, globals } ) {
	const def = cfg().elements[ node.type ];
	if ( ! def ) {
		return <p>{ sprintf( /* translators: %s: element type */ __( 'The element type “%s” is not available. Its content is kept.', 'midground-builder' ), node.type ) }</p>;
	}
	if ( def.unavailable ) {
		return <p className="mg-warning">{ def.unavailable }</p>;
	}
	const entries = Object.entries( def.props || {} );
	const extra = window.MidgroundEditor.contentExtensions[ node.type ];
	return (
		<div className="mg-content-panel">
			{ def.description && <p className="mg-field__help">{ def.description }</p> }
			{ entries.length === 0 && ! extra && <p className="mg-muted">{ __( 'This element has no content settings. Use Style and Motion.', 'midground-builder' ) }</p> }
			{ entries.map( ( [ name, schema ] ) => (
				<PropControl key={ node.id + name } name={ name } schema={ schema } value={ node.props?.[ name ] } props={ node.props || {} } schemas={ def.props } globals={ globals } node={ node } onChange={ ( v ) => A.setProp( node.id, name, v ) } />
			) ) }
			{ extra && extra( { node, globals } ) }
		</div>
	);
}

export function Inspector( { canvas } ) {
	const { selection, doc, device, tab, globals, locked } = useStore( ( s ) => ( {
		selection: s.selection,
		doc: s.doc,
		device: s.device,
		tab: s.inspectorTab,
		globals: s.globals,
		locked: s.readOnly,
	} ) );
	const node = selection[ 0 ] ? findNode( doc.content, selection[ 0 ] ) : null;
	if ( ! node ) {
		return (
			<aside className="mg-inspector" aria-label={ __( 'Settings', 'midground-builder' ) }>
				<EmptyState icon="mouse-pointer-click" title={ __( 'Select an element', 'midground-builder' ) }>
					<p>{ __( 'Click something on the page or in Layers to change its content, style and motion.', 'midground-builder' ) }</p>
				</EmptyState>
			</aside>
		);
	}
	const def = cfg().elements[ node.type ] || { label: node.type };
	const tabs = cfg().contentOnly
		? [ { id: 'content', label: __( 'Content', 'midground-builder' ) } ]
		: [
				{ id: 'content', label: __( 'Content', 'midground-builder' ) },
				{ id: 'style', label: __( 'Style', 'midground-builder' ) },
				{ id: 'motion', label: __( 'Motion', 'midground-builder' ), badge: node.fx && node.fx.length ? node.fx.length : null },
				{ id: 'advanced', label: __( 'Advanced', 'midground-builder' ) },
		  ];
	const set = ( id ) => window.MidgroundEditor.store.set( { inspectorTab: id } );
	const current = tabs.some( ( t ) => t.id === tab ) ? tab : 'content';
	return (
		<aside className="mg-inspector" aria-label={ __( 'Settings', 'midground-builder' ) }>
			<header className="mg-inspector__head">
				<div className="mg-inspector__title">
					<Icon name={ def.icon || 'square' } size={ 18 } />
					<div>
						<h2>{ A.nodeLabel( node ) }</h2>
						{ node.name && <span className="mg-muted">{ def.label }</span> }
					</div>
					<IconButton icon={ node.locked ? 'lock' : 'lock-open' } label={ node.locked ? __( 'Unlock', 'midground-builder' ) : __( 'Lock', 'midground-builder' ) } pressed={ !! node.locked } onClick={ () => A.toggleLocked( node.id ) } />
					<MenuButton
						label={ __( 'Element actions', 'midground-builder' ) }
						items={ [
							{ label: __( 'Duplicate', 'midground-builder' ), icon: 'copy', shortcut: 'Ctrl+D', onClick: () => A.duplicateElement( node.id ) },
							{ label: __( 'Copy', 'midground-builder' ), icon: 'clipboard-copy', shortcut: 'Ctrl+C', onClick: () => A.copyElement( node.id ) },
							{ label: __( 'Paste after', 'midground-builder' ), icon: 'clipboard-paste', shortcut: 'Ctrl+V', onClick: () => A.pasteElement() },
							{ separator: true },
							{ label: __( 'Move up', 'midground-builder' ), icon: 'arrow-up', shortcut: 'Alt+↑', onClick: () => A.nudge( node.id, -1 ) },
							{ label: __( 'Move down', 'midground-builder' ), icon: 'arrow-down', shortcut: 'Alt+↓', onClick: () => A.nudge( node.id, 1 ) },
							{ label: __( 'Move out of parent', 'midground-builder' ), icon: 'corner-left-up', onClick: () => A.outdent( node.id ) },
							{ label: node.hidden ? __( 'Enable', 'midground-builder' ) : __( 'Disable (hide everywhere)', 'midground-builder' ), icon: node.hidden ? 'eye' : 'eye-off', onClick: () => A.toggleHidden( node.id ) },
							{ separator: true },
							...window.MidgroundEditor.elementMenu.map( ( fn ) => fn( node ) ),
							{ label: __( 'Delete', 'midground-builder' ), icon: 'trash-2', danger: true, shortcut: 'Del', onClick: () => A.removeElement( node.id ) },
						] }
					/>
					<IconButton icon="x" label={ __( 'Deselect', 'midground-builder' ) } onClick={ () => A.select( null ) } />
				</div>
				<Breadcrumbs node={ node } doc={ doc } />
				<Tabs tabs={ tabs } value={ current } onChange={ set } label={ __( 'Element settings', 'midground-builder' ) } className="mg-tabs--inspector" />
			</header>
			<div className="mg-inspector__body" role="tabpanel" id={ `mg-tabpanel-${ current }` } aria-labelledby={ `mg-tab-${ current }` }>
				{ node.locked || locked ? (
					<div className="mg-locked-note">
						<Icon name="lock" />
						<p>{ locked ? __( 'Someone else is editing this page. Changes are disabled.', 'midground-builder' ) : __( 'This element is locked, so it cannot be moved or changed by accident.', 'midground-builder' ) }</p>
						{ ! locked && (
							<Button size="s" onClick={ () => A.toggleLocked( node.id ) }>
								{ __( 'Unlock', 'midground-builder' ) }
							</Button>
						) }
					</div>
				) : (
					<>
						{ current === 'content' && <ContentPanel node={ node } globals={ globals } /> }
						{ current === 'style' && <StylePanel node={ node } device={ device } globals={ globals } /> }
						{ current === 'motion' && <MotionPanel node={ node } canvas={ canvas } doc={ doc } /> }
						{ current === 'advanced' && <AdvancedPanel node={ node } /> }
					</>
				) }
			</div>
		</aside>
	);
}
