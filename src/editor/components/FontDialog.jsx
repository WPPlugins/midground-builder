/**
 * Add fonts from the Google Fonts catalog. The files are copied to the site's
 * own server (WordPress Font Library): visitors never contact Google. The
 * previews are images from WordPress.org.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Dialog, Button, SearchInput } from './ui.jsx';
import { api, errorMessage } from '../api.js';
import * as A from '../actions.js';

const WEIGHTS = {
	100: __( 'Thin', 'midground-builder' ),
	200: __( 'Extra light', 'midground-builder' ),
	300: __( 'Light', 'midground-builder' ),
	400: __( 'Regular', 'midground-builder' ),
	500: __( 'Medium', 'midground-builder' ),
	600: __( 'Semibold', 'midground-builder' ),
	700: __( 'Bold', 'midground-builder' ),
	800: __( 'Extra bold', 'midground-builder' ),
	900: __( 'Black', 'midground-builder' ),
};

const faceLabel = ( f ) => ( WEIGHTS[ f.weight ] || f.weight ) + ( f.style === 'italic' ? ' ' + __( 'italic', 'midground-builder' ) : '' );
const DEFAULTS = [ '400:normal', '400:italic', '600:normal', '700:normal', '700:italic' ];

function defaultFaces( faces ) {
	const keys = faces.map( ( f ) => f.weight + ':' + f.style );
	const pick = DEFAULTS.filter( ( k ) => keys.includes( k ) );
	return pick.length ? pick : keys.slice( 0, 1 );
}

function FontRow( { item, onInstalled } ) {
	const [ open, setOpen ] = useState( false );
	const [ chosen, setChosen ] = useState( () => defaultFaces( item.faces ) );
	const [ busy, setBusy ] = useState( false );
	const [ done, setDone ] = useState( item.installed );
	const install = async () => {
		setBusy( true );
		try {
			const faces = chosen.map( ( k ) => ( { weight: k.split( ':' )[ 0 ], style: k.split( ':' )[ 1 ] } ) );
			const res = await api.installFont( item.slug, faces );
			setDone( true );
			onInstalled( res );
			A.notify( sprintf( /* translators: %s: font name */ __( '%s was added. Choose it under Fonts or in an element’s Typography.', 'midground-builder' ), item.name ), 'success' );
		} catch ( e ) {
			A.notify( errorMessage( e ), 'error' );
		} finally {
			setBusy( false );
		}
	};
	return (
		<li className="mg-fontrow">
			<div className="mg-fontrow__main">
				<div className="mg-fontrow__name">
					{ item.preview ? <img src={ item.preview } alt={ item.name } loading="lazy" height="26" /> : <strong>{ item.name }</strong> }
					<span className="mg-muted">
						<span className="mg-fontrow__cat">{ item.category }</span> · { sprintf( /* translators: %d: number of styles */ _n( '%d style', '%d styles', item.faces.length, 'midground-builder' ), item.faces.length ) }
					</span>
				</div>
				{ done ? (
					<span className="mg-fontrow__done">{ __( 'Added', 'midground-builder' ) }</span>
				) : (
					<>
						<Button size="s" variant="ghost" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
							{ __( 'Styles', 'midground-builder' ) }
						</Button>
						<Button size="s" variant="primary" disabled={ busy || ! chosen.length } onClick={ install } aria-label={ sprintf( /* translators: %s: font name */ __( 'Add %s', 'midground-builder' ), item.name ) }>
							{ busy ? __( 'Adding…', 'midground-builder' ) : __( 'Add', 'midground-builder' ) }
						</Button>
					</>
				) }
			</div>
			{ open && ! done && (
				<fieldset className="mg-fontrow__faces">
					<legend className="screen-reader-text">{ sprintf( /* translators: %s: font name */ __( 'Styles of %s', 'midground-builder' ), item.name ) }</legend>
					{ item.faces.map( ( f ) => {
						const k = f.weight + ':' + f.style;
						return (
							<label key={ k }>
								<input type="checkbox" checked={ chosen.includes( k ) } onChange={ ( e ) => setChosen( e.target.checked ? [ ...chosen, k ] : chosen.filter( ( x ) => x !== k ) ) } /> { faceLabel( f ) }
							</label>
						);
					} ) }
					<p className="mg-field__help">{ __( 'Each style is a file visitors may download. Fewer styles load faster.', 'midground-builder' ) }</p>
				</fieldset>
			) }
		</li>
	);
}

export function FontDialog( { onClose, onInstalled } ) {
	const [ search, setSearch ] = useState( '' );
	const [ category, setCategory ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	const timer = useRef( 0 );
	useEffect( () => {
		clearTimeout( timer.current );
		timer.current = setTimeout( () => {
			api.fontCatalog( { search, category, page } )
				.then( ( res ) => {
					setData( res );
					setError( null );
				} )
				.catch( ( e ) => setError( errorMessage( e ) ) );
		}, search ? 250 : 0 );
		return () => clearTimeout( timer.current );
	}, [ search, category, page ] );
	return (
		<Dialog title={ __( 'Add fonts', 'midground-builder' ) } onClose={ onClose } size="l">
			<p className="mg-field__help">{ __( 'Fonts from the Google Fonts catalog are copied to your own server, so visitors never contact Google. Previews are shown from WordPress.org.', 'midground-builder' ) }</p>
			<div className="mg-fontdialog__filters">
				<SearchInput
					value={ search }
					onChange={ ( v ) => {
						setSearch( v );
						setPage( 1 );
					} }
					label={ __( 'Search fonts', 'midground-builder' ) }
					placeholder={ __( 'Search 1,900+ fonts…', 'midground-builder' ) }
					autoFocus
				/>
				<select
					className="mg-input"
					value={ category }
					aria-label={ __( 'Category', 'midground-builder' ) }
					onChange={ ( e ) => {
						setCategory( e.target.value );
						setPage( 1 );
					} }
				>
					<option value="">{ __( 'All categories', 'midground-builder' ) }</option>
					{ ( ( data && data.categories ) || [] ).map( ( c ) => (
						<option key={ c.slug } value={ c.slug }>
							{ c.name }
						</option>
					) ) }
				</select>
			</div>
			{ error && <p className="mg-warning">{ error }</p> }
			{ ! data && ! error && <p className="mg-muted">{ __( 'Loading the font list…', 'midground-builder' ) }</p> }
			{ data && (
				<>
					<p className="mg-muted" role="status">
						{ sprintf( /* translators: %d: number of fonts */ _n( '%d font', '%d fonts', data.total, 'midground-builder' ), data.total ) }
					</p>
					<ul className="mg-fontlist">
						{ data.items.map( ( item ) => (
							<FontRow key={ item.slug } item={ item } onInstalled={ onInstalled } />
						) ) }
					</ul>
					{ data.pages > 1 && (
						<div className="mg-fontdialog__pages">
							<Button size="s" disabled={ page <= 1 } onClick={ () => setPage( page - 1 ) }>
								{ __( 'Previous', 'midground-builder' ) }
							</Button>
							<span>{ sprintf( /* translators: 1: page, 2: pages */ __( 'Page %1$d of %2$d', 'midground-builder' ), page, data.pages ) }</span>
							<Button size="s" disabled={ page >= data.pages } onClick={ () => setPage( page + 1 ) }>
								{ __( 'Next', 'midground-builder' ) }
							</Button>
						</div>
					) }
				</>
			) }
		</Dialog>
	);
}
