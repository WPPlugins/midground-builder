/**
 * Element palette: searchable, grouped by category. Drag a tile onto the
 * page, or click/tap it (Enter/Space with the keyboard) to insert after the
 * current selection. Without Midground Pro, its elements are listed too, marked
 * Pro, as links to what Pro is.
 */
import { useState, useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SearchInput, EmptyState } from './ui.jsx';
import { Icon, useIconsLoaded } from '../icons.js';
import * as A from '../actions.js';

const cfg = () => window.MidgroundEditorConfig;

export function AddPanel( { dnd } ) {
	const [ q, setQ ] = useState( '' );
	useIconsLoaded();
	const pro = cfg().proCatalog;
	const elements = [ ...Object.values( cfg().elements ).filter( ( e ) => ! e.hidden ), ...( pro ? pro.elements.map( ( e ) => ( { ...e, pro: true } ) ) : [] ) ];
	const needle = q.trim().toLowerCase();
	const matches = useMemo(
		() =>
			elements.filter( ( e ) => {
				if ( ! needle ) {
					return true;
				}
				const hay = [ e.label, e.type, e.description, ...( e.keywords || [] ) ].join( ' ' ).toLowerCase();
				return needle.split( /\s+/ ).every( ( w ) => hay.includes( w ) );
			} ),
		[ needle ]
	);
	const cats = cfg().categories;
	return (
		<div className="mg-add">
			<SearchInput value={ q } onChange={ setQ } label={ __( 'Search elements', 'midground-builder' ) } placeholder={ __( 'Search: heading, 3D, parallax…', 'midground-builder' ) } />
			<p className="mg-field__help mg-add__hint">{ __( 'Drag onto the page, or press to add after the selected element.', 'midground-builder' ) }</p>
			{ matches.length === 0 && <EmptyState icon="search" title={ __( 'No elements match', 'midground-builder' ) } /> }
			{ Object.entries( cats ).map( ( [ cat, label ] ) => {
				const list = matches.filter( ( e ) => e.category === cat );
				if ( ! list.length ) {
					return null;
				}
				return (
					<section key={ cat } className="mg-add__cat" aria-label={ label }>
						<h3 className="mg-add__title">{ label }</h3>
						<ul className="mg-tiles">
							{ list.map( ( e ) =>
								e.pro ? (
									<li key={ e.type }>
										<a
											className="mg-tile is-pro"
											href={ pro.url }
											target="_blank"
											rel="noopener noreferrer"
											title={ e.description || e.label }
											aria-label={ sprintf( /* translators: %s: element */ __( '%s comes with Midground Pro (opens in a new tab)', 'midground-builder' ), e.label ) }
										>
											<Icon name={ e.icon } size={ 22 } />
											<span>{ e.label }</span>
											<span className="mg-pro-badge">{ __( 'Pro', 'midground-builder' ) }</span>
										</a>
									</li>
								) : (
								<li key={ e.type }>
									<button
										type="button"
										className="mg-tile"
										data-type={ e.type }
										title={ e.description || e.label }
										aria-label={ sprintf( /* translators: %s: element */ __( 'Add %s', 'midground-builder' ), e.label ) }
										onPointerDown={ ( ev ) => dnd.press( ev, { kind: 'new', type: e.type }, () => A.addElement( e.type ) ) }
										onKeyDown={ ( ev ) => {
											if ( ev.key === 'Enter' || ev.key === ' ' ) {
												ev.preventDefault();
												A.addElement( e.type );
											}
										} }
										onClick={ ( ev ) => {
											// Pointer clicks are handled by press(); this covers assistive tech that fires click without pointer events.
											if ( ev.detail === 0 ) {
												A.addElement( e.type );
											}
										} }
									>
										<Icon name={ e.icon } size={ 22 } />
										<span>{ e.label }</span>
									</button>
								</li>
								)
							) }
						</ul>
					</section>
				);
			} ) }
		</div>
	);
}
