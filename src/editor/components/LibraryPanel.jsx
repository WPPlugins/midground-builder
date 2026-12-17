/**
 * Library: ready-made sections and page layouts (extensions add tabs of their own).
 */
import { useEffect, useState, useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SearchInput, Tabs, EmptyState } from './ui.jsx';
import { api, errorMessage } from '../api.js';
import * as A from '../actions.js';

function Schematic( { nodes } ) {
	// A tiny structural sketch of the section (no screenshots needed).
	const draw = ( list, depth = 0 ) =>
		( list || [] ).slice( 0, 6 ).map( ( n, i ) => (
			<span key={ i } className={ 'mg-sketch__n is-' + n.type } style={ { '--d': depth } }>
				{ n.children && n.children.length ? draw( n.children, depth + 1 ) : null }
			</span>
		) );
	return (
		<span className="mg-sketch" aria-hidden="true">
			{ draw( nodes ) }
		</span>
	);
}

export function LibraryPanel() {
	const [ tab, setTab ] = useState( 'sections' );
	const [ q, setQ ] = useState( '' );
	const [ lib, setLib ] = useState( null );
	const [ error, setError ] = useState( null );
	useEffect( () => {
		api.library().then( setLib ).catch( ( e ) => setError( errorMessage( e ) ) );
	}, [] );
	const needle = q.trim().toLowerCase();
	const filter = ( items ) => ( items || [] ).filter( ( it ) => ! needle || [ it.title, it.category, ...( it.keywords || [] ) ].join( ' ' ).toLowerCase().includes( needle ) );
	const sections = useMemo( () => filter( lib && lib.sections ), [ lib, needle ] );
	const layouts = useMemo( () => filter( lib && lib.layouts ), [ lib, needle ] );

	const insertLayout = ( item ) => {
		const store = window.MidgroundEditor.store;
		if ( store.get().doc.content.length && ! window.confirm( __( 'Add this layout below the current content? (Undo removes it again.)', 'midground-builder' ) ) ) {
			return;
		}
		A.insertNodes( item.nodes, { parentId: 'root', index: store.get().doc.content.length } );
	};

	return (
		<div className="mg-library">
			<SearchInput value={ q } onChange={ setQ } label={ __( 'Search the library', 'midground-builder' ) } />
			<Tabs
				tabs={ [
					{ id: 'sections', label: __( 'Sections', 'midground-builder' ) },
					{ id: 'layouts', label: __( 'Pages', 'midground-builder' ) },
					...window.MidgroundEditor.libraryTabs.map( ( t ) => ( { id: t.id, label: t.label } ) ),
				] }
				value={ tab }
				onChange={ setTab }
				label={ __( 'Library', 'midground-builder' ) }
			/>
			<div role="tabpanel" id={ `mg-tabpanel-${ tab }` } aria-labelledby={ `mg-tab-${ tab }` }>
				{ error && <p className="mg-warning">{ error }</p> }
				{ ! lib && ! error && <p className="mg-muted">{ __( 'Loading…', 'midground-builder' ) }</p> }
				{ tab === 'sections' && lib && (
					<ul className="mg-libgrid">
						{ sections.map( ( s ) => (
							<li key={ s.id }>
								<button type="button" className="mg-libitem" onClick={ () => A.insertNodes( s.nodes ) }>
									<Schematic nodes={ s.nodes } />
									<span className="mg-libitem__title">{ s.title }</span>
									<span className="mg-libitem__cat">{ s.category }</span>
								</button>
							</li>
						) ) }
						{ ! sections.length && <EmptyState icon="search" title={ __( 'No sections match', 'midground-builder' ) } /> }
					</ul>
				) }
				{ tab === 'layouts' && lib && (
					<ul className="mg-libgrid">
						{ layouts.map( ( s ) => (
							<li key={ s.id }>
								<button type="button" className="mg-libitem" onClick={ () => insertLayout( s ) }>
									<Schematic nodes={ s.nodes } />
									<span className="mg-libitem__title">{ s.title }</span>
									<span className="mg-libitem__cat">{ sprintf( /* translators: %d: count */ __( '%d sections', 'midground-builder' ), s.nodes.length ) }</span>
								</button>
							</li>
						) ) }
						{ ! layouts.length && <EmptyState icon="search" title={ __( 'No pages match', 'midground-builder' ) } /> }
					</ul>
				) }
				{ window.MidgroundEditor.libraryTabs.filter( ( t ) => t.id === tab ).map( ( t ) => (
					<t.render key={ t.id } query={ needle } />
				) ) }
			</div>
		</div>
	);
}
