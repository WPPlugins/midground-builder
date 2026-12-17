/**
 * Layers: the document as a tree (WAI-ARIA tree). Rename, hide, lock, drag,
 * and keyboard moves (Alt + arrows) as an alternative to dragging.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useStore } from '../store.js';
import { IconButton, EmptyState } from './ui.jsx';
import { Icon } from '../icons.js';
import * as Ops from '../../shared/doc-ops.js';
import * as A from '../actions.js';
import { overrideBuckets } from './StylePanel.jsx';

const cfg = () => window.MidgroundEditorConfig;

function flatten( nodes, expanded, depth = 1, out = [], parentId = 'root' ) {
	nodes.forEach( ( n, i ) => {
		out.push( { node: n, depth, parentId, index: i, setSize: nodes.length } );
		if ( n.children && n.children.length && expanded.has( n.id ) ) {
			flatten( n.children, expanded, depth + 1, out, n.id );
		}
	} );
	return out;
}

export function LayersPanel( { dnd } ) {
	const { doc, selection } = useStore( ( s ) => ( { doc: s.doc, selection: s.selection } ) );
	const [ expanded, setExpanded ] = useState( () => new Set() );
	const [ renaming, setRenaming ] = useState( null );
	const [ indicator, setIndicator ] = useState( null );
	const treeRef = useRef( null );
	const rowRefs = useRef( {} );
	const selectedId = selection[ 0 ];

	// Reveal the selected element.
	useEffect( () => {
		if ( ! selectedId ) {
			return;
		}
		const anc = Ops.ancestors( doc.content, selectedId );
		if ( anc.some( ( a ) => ! expanded.has( a.id ) ) ) {
			const next = new Set( expanded );
			anc.forEach( ( a ) => next.add( a.id ) );
			setExpanded( next );
		}
		const row = rowRefs.current[ selectedId ];
		if ( row ) {
			row.scrollIntoView( { block: 'nearest' } );
		}
	}, [ selectedId ] );

	// Expand top-level sections initially.
	useEffect( () => {
		if ( ! expanded.size && doc.content.length ) {
			setExpanded( new Set( doc.content.map( ( n ) => n.id ) ) );
		}
	}, [] );

	const rows = flatten( doc.content, expanded );

	// Keep keyboard focus on an element after it moved (the row is re-rendered in its
	// new place, possibly inside a parent that has to be expanded first).
	const pendingFocus = useRef( null );
	useEffect( () => {
		const id = pendingFocus.current;
		if ( ! id ) {
			return;
		}
		const anc = Ops.ancestors( doc.content, id );
		if ( anc.some( ( a ) => ! expanded.has( a.id ) ) ) {
			const next = new Set( expanded );
			anc.forEach( ( a ) => next.add( a.id ) );
			setExpanded( next );
			return;
		}
		pendingFocus.current = null;
		focusRow( id );
	} );

	// Drop zone for dragging inside the tree.
	useEffect( () => {
		const zone = {
			contains: ( x, y ) => {
				const r = treeRef.current && treeRef.current.getBoundingClientRect();
				return !! r && x >= r.left && x <= r.right && y >= r.top && y <= r.bottom;
			},
			targetAt: ( x, y, type, movingId ) => {
				const content = window.MidgroundEditor.store.get().doc.content;
				const els = Array.from( treeRef.current.querySelectorAll( '[data-row-id]' ) );
				for ( const el of els ) {
					const r = el.getBoundingClientRect();
					if ( y < r.top || y > r.bottom ) {
						continue;
					}
					const id = el.getAttribute( 'data-row-id' );
					if ( movingId && ( id === movingId || Ops.isDescendant( content, movingId, id ) ) ) {
						return null;
					}
					const node = Ops.findNode( content, id );
					const def = cfg().elements[ node.type ];
					const third = r.height / 3;
					if ( def && def.children && y > r.top + third && y < r.bottom - third && Ops.accepts( cfg().elements, node.type, type ) ) {
						return { parentId: id, index: ( node.children || [] ).length, rowId: id, pos: 'inside' };
					}
					const loc = Ops.locate( content, id );
					const parentType = loc.parentId === 'root' ? 'root' : Ops.findNode( content, loc.parentId ).type;
					if ( ! Ops.accepts( cfg().elements, parentType, type ) ) {
						return null;
					}
					const after = y > r.top + r.height / 2;
					return { parentId: loc.parentId, index: loc.index + ( after ? 1 : 0 ), rowId: id, pos: after ? 'after' : 'before' };
				}
				// Below the last row: end of the page.
				return { parentId: 'root', index: content.length, rowId: null, pos: 'end' };
			},
			show: ( t ) => setIndicator( t ),
		};
		return dnd.addZone( zone );
	}, [ dnd ] );

	const toggle = ( id ) => {
		const next = new Set( expanded );
		if ( next.has( id ) ) {
			next.delete( id );
		} else {
			next.add( id );
		}
		setExpanded( next );
	};

	const focusRow = ( id ) => {
		const el = rowRefs.current[ id ];
		if ( el ) {
			el.focus();
		}
	};

	const onKey = ( e, row, i ) => {
		const { node } = row;
		const hasKids = node.children && node.children.length;
		const mod = e.ctrlKey || e.metaKey;
		if ( renaming ) {
			return;
		}
		if ( e.altKey && e.key === 'ArrowUp' ) {
			e.preventDefault();
			A.nudge( node.id, -1 );
			pendingFocus.current = node.id;
			return;
		}
		if ( e.altKey && e.key === 'ArrowDown' ) {
			e.preventDefault();
			A.nudge( node.id, 1 );
			pendingFocus.current = node.id;
			return;
		}
		if ( e.altKey && e.key === 'ArrowLeft' ) {
			e.preventDefault();
			A.outdent( node.id );
			pendingFocus.current = node.id;
			return;
		}
		if ( e.altKey && e.key === 'ArrowRight' ) {
			e.preventDefault();
			const prev = rows.find( ( r ) => r.parentId === row.parentId && r.index === row.index - 1 );
			A.indent( node.id );
			if ( prev ) {
				setExpanded( new Set( [ ...expanded, prev.node.id ] ) );
			}
			pendingFocus.current = node.id;
			return;
		}
		switch ( e.key ) {
			case 'ArrowDown':
				e.preventDefault();
				if ( rows[ i + 1 ] ) {
					focusRow( rows[ i + 1 ].node.id );
				}
				break;
			case 'ArrowUp':
				e.preventDefault();
				if ( rows[ i - 1 ] ) {
					focusRow( rows[ i - 1 ].node.id );
				}
				break;
			case 'ArrowRight':
				e.preventDefault();
				if ( hasKids && ! expanded.has( node.id ) ) {
					toggle( node.id );
				} else if ( hasKids ) {
					focusRow( node.children[ 0 ].id );
				}
				break;
			case 'ArrowLeft':
				e.preventDefault();
				if ( hasKids && expanded.has( node.id ) ) {
					toggle( node.id );
				} else if ( row.parentId !== 'root' ) {
					focusRow( row.parentId );
				}
				break;
			case 'Home':
				e.preventDefault();
				if ( rows[ 0 ] ) {
					focusRow( rows[ 0 ].node.id );
				}
				break;
			case 'End':
				e.preventDefault();
				if ( rows.length ) {
					focusRow( rows[ rows.length - 1 ].node.id );
				}
				break;
			case 'Enter':
			case ' ':
				e.preventDefault();
				A.select( node.id );
				break;
			case 'F2':
				e.preventDefault();
				setRenaming( node.id );
				break;
			case 'Delete':
			case 'Backspace':
				e.preventDefault();
				A.removeElement( node.id );
				break;
			case 'd':
				if ( mod ) {
					e.preventDefault();
					A.duplicateElement( node.id );
				}
				break;
			default:
		}
	};

	if ( ! doc.content.length ) {
		return <EmptyState icon="layers" title={ __( 'The page is empty', 'midground-builder' ) }>{ __( 'Add elements from the Add panel or a ready-made section from the Library.', 'midground-builder' ) }</EmptyState>;
	}

	return (
		<div className="mg-layers">
			<p className="mg-field__help">{ __( 'Arrow keys move through the tree. Alt + arrows move the element. F2 renames.', 'midground-builder' ) }</p>
			<ul className="mg-tree" role="tree" aria-label={ __( 'Page layers', 'midground-builder' ) } ref={ treeRef } aria-multiselectable="false">
				{ rows.map( ( row, i ) => {
					const { node, depth } = row;
					const def = cfg().elements[ node.type ] || {};
					const hasKids = node.children && node.children.length > 0;
					const isSel = node.id === selectedId;
					const focusable = isSel || ( ! selectedId && i === 0 );
					const ind = indicator && indicator.rowId === node.id ? indicator.pos : null;
					return (
						<li
							key={ node.id }
							ref={ ( el ) => ( rowRefs.current[ node.id ] = el ) }
							role="treeitem"
							aria-level={ depth }
							aria-setsize={ row.setSize }
							aria-posinset={ row.index + 1 }
							aria-selected={ isSel }
							aria-expanded={ hasKids ? expanded.has( node.id ) : undefined }
							tabIndex={ focusable ? 0 : -1 }
							data-row-id={ node.id }
							className={ `mg-tree__row ${ isSel ? 'is-selected' : '' } ${ node.hidden ? 'is-hidden' : '' } ${ node.locked ? 'is-locked' : '' } ${ ind ? 'drop-' + ind : '' }` }
							style={ { '--depth': depth - 1 } }
							onKeyDown={ ( e ) => e.target === e.currentTarget && onKey( e, row, i ) }
							onClick={ () => A.select( node.id ) }
							onMouseEnter={ () => window.MidgroundEditor.store.set( { hoverRequest: node.id } ) }
							onMouseLeave={ () => window.MidgroundEditor.store.set( { hoverRequest: null } ) }
							onPointerDown={ ( e ) => {
								if ( e.target.closest( 'button, input' ) || node.locked ) {
									return;
								}
								dnd.press( e, { kind: 'move', id: node.id }, null );
							} }
						>
							<span className="mg-tree__indent" aria-hidden="true" />
							{ hasKids ? (
								<button
									type="button"
									className="mg-tree__toggle"
									tabIndex={ -1 }
									aria-label={ expanded.has( node.id ) ? __( 'Collapse', 'midground-builder' ) : __( 'Expand', 'midground-builder' ) }
									onClick={ ( e ) => {
										e.stopPropagation();
										toggle( node.id );
									} }
								>
									<Icon name={ expanded.has( node.id ) ? 'chevron-down' : 'chevron-right' } size={ 13 } />
								</button>
							) : (
								<span className="mg-tree__toggle" aria-hidden="true" />
							) }
							<Icon name={ def.icon || 'square' } size={ 15 } className="mg-tree__icon" />
							{ renaming === node.id ? (
								<input
									className="mg-input mg-tree__rename"
									defaultValue={ node.name || '' }
									placeholder={ def.label }
									aria-label={ __( 'Layer name', 'midground-builder' ) }
									autoFocus
									onClick={ ( e ) => e.stopPropagation() }
									onKeyDown={ ( e ) => {
										if ( e.key === 'Enter' ) {
											A.renameNode( node.id, e.target.value );
											setRenaming( null );
											focusRow( node.id );
										}
										if ( e.key === 'Escape' ) {
											setRenaming( null );
											focusRow( node.id );
										}
									} }
									onBlur={ ( e ) => {
										A.renameNode( node.id, e.target.value );
										setRenaming( null );
									} }
								/>
							) : (
								<span className="mg-tree__name" onDoubleClick={ () => setRenaming( node.id ) }>
									{ A.nodeLabel( node ) }
									{ node.fx && node.fx.length ? <Icon name="move-vertical" size={ 12 } className="mg-tree__fx" /> : null }
									{ overrideBuckets( node ).length || ( node.hideOn && node.hideOn.length ) ? (
										<span className="mg-tree__devmark" title={ __( 'Has its own settings for tablet or phone', 'midground-builder' ) }>
											<Icon name={ overrideBuckets( node ).includes( 'mobile' ) || ( node.hideOn || [] ).includes( 'mobile' ) ? 'smartphone' : 'tablet' } size={ 11 } />
											<span className="screen-reader-text">{ __( 'Has its own settings for tablet or phone', 'midground-builder' ) }</span>
										</span>
									) : null }
								</span>
							) }
							<span className="mg-tree__actions">
								<IconButton
									icon={ node.hidden ? 'eye-off' : 'eye' }
									size={ 14 }
									tabIndex={ -1 }
									pressed={ !! node.hidden }
									label={ node.hidden ? sprintf( /* translators: %s: element */ __( 'Show %s', 'midground-builder' ), A.nodeLabel( node ) ) : sprintf( /* translators: %s: element */ __( 'Hide %s', 'midground-builder' ), A.nodeLabel( node ) ) }
									onClick={ ( e ) => {
										e.stopPropagation();
										A.toggleHidden( node.id );
									} }
								/>
								<IconButton
									icon={ node.locked ? 'lock' : 'lock-open' }
									size={ 14 }
									tabIndex={ -1 }
									pressed={ !! node.locked }
									label={ node.locked ? sprintf( /* translators: %s: element */ __( 'Unlock %s', 'midground-builder' ), A.nodeLabel( node ) ) : sprintf( /* translators: %s: element */ __( 'Lock %s', 'midground-builder' ), A.nodeLabel( node ) ) }
									onClick={ ( e ) => {
										e.stopPropagation();
										A.toggleLocked( node.id );
									} }
								/>
							</span>
						</li>
					);
				} ) }
			</ul>
			{ indicator && indicator.pos === 'end' && <div className="mg-tree__end-drop" aria-hidden="true" /> }
		</div>
	);
}
