/**
 * Field controls, generated from element prop schemas.
 */
import { useEffect, useRef, useState, useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Field, IconButton, Button, Popover, SearchInput, useId } from './ui.jsx';
import { Icon, allIconNames, useIconsLoaded } from '../icons.js';
import * as Css from '../../shared/css-values.js';
import { api } from '../api.js';
import * as A from '../actions.js';
import { RichTextControl } from './RichTextControl.jsx';

const cfg = () => window.MidgroundEditorConfig;

/** Touch-first device (phones, tablets): wording says tap instead of click. */
const touchUi = () => !! ( window.matchMedia && window.matchMedia( '(pointer: coarse)' ).matches );

export function TextControl( { label, value, onChange, help, placeholder, type = 'text', badge } ) {
	const id = useId();
	return (
		<Field label={ label } help={ help } id={ id } badge={ badge }>
			<input id={ id } className="mg-input" type={ type } value={ value ?? '' } placeholder={ placeholder } onChange={ ( e ) => onChange( e.target.value ) } />
		</Field>
	);
}

export function TextareaControl( { label, value, onChange, help, rows = 4, code = false, badge } ) {
	const id = useId();
	return (
		<Field label={ label } help={ help } id={ id } badge={ badge }>
			<textarea id={ id } className={ 'mg-input' + ( code ? ' is-code' : '' ) } rows={ rows } value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } spellCheck={ ! code } />
		</Field>
	);
}

export function SelectControl( { label, value, options, onChange, help, badge, allowEmpty, computed } ) {
	const id = useId();
	let empty = typeof allowEmpty === 'string' ? allowEmpty : __( 'Default', 'midground-builder' );
	if ( computed ) {
		const match = options.find( ( o ) => String( o.value ) === String( computed ) );
		/* translators: 1: "Default", 2: value that applies now */
		empty = sprintf( __( '%1$s (%2$s)', 'midground-builder' ), empty, match ? match.label : computed );
	}
	return (
		<Field label={ label } help={ help } id={ id } badge={ badge }>
			<select id={ id } className={ 'mg-input' + ( value === undefined || value === '' ? ' is-default' : '' ) } value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value === '' ? undefined : e.target.value ) }>
				{ allowEmpty && <option value="">{ empty }</option> }
				{ options.map( ( o ) => (
					<option key={ o.value } value={ o.value }>
						{ o.label }
					</option>
				) ) }
			</select>
		</Field>
	);
}

export function SegmentedControl( { label, value, options, onChange, help, badge } ) {
	const id = useId();
	const refs = useRef( [] );
	const current = options.findIndex( ( o ) => String( o.value ) === String( value ) );
	const onKey = ( e, i ) => {
		let next = null;
		if ( e.key === 'ArrowRight' || e.key === 'ArrowDown' ) {
			next = ( i + 1 ) % options.length;
		} else if ( e.key === 'ArrowLeft' || e.key === 'ArrowUp' ) {
			next = ( i - 1 + options.length ) % options.length;
		}
		if ( next !== null ) {
			e.preventDefault();
			onChange( options[ next ].value );
			refs.current[ next ]?.focus();
		}
	};
	return (
		<Field label={ label } help={ help } id={ id } badge={ badge }>
			<div className="mg-segmented" role="radiogroup" aria-labelledby={ id + '-l' } id={ id }>
				<span id={ id + '-l' } className="screen-reader-text">
					{ label }
				</span>
				{ options.map( ( o, i ) => (
					<button
						key={ o.value }
						ref={ ( el ) => ( refs.current[ i ] = el ) }
						type="button"
						role="radio"
						aria-checked={ i === current }
						tabIndex={ i === current || ( current < 0 && i === 0 ) ? 0 : -1 }
						className={ i === current ? 'is-active' : '' }
						onClick={ () => onChange( o.value ) }
						onKeyDown={ ( e ) => onKey( e, i ) }
						title={ o.title || o.label }
					>
						{ o.icon ? <Icon name={ o.icon } size={ 15 } /> : o.label }
						{ o.icon && <span className="screen-reader-text">{ o.label }</span> }
					</button>
				) ) }
			</div>
		</Field>
	);
}

export function ToggleControl( { label, checked, onChange, help } ) {
	const id = useId();
	return (
		<div className="mg-field mg-field--toggle">
			<button id={ id } type="button" role="switch" aria-checked={ !! checked } className={ 'mg-switch' + ( checked ? ' is-on' : '' ) } onClick={ () => onChange( ! checked ) }>
				<span className="mg-switch__track" aria-hidden="true">
					<span className="mg-switch__thumb" />
				</span>
				<span className="mg-switch__label">{ label }</span>
			</button>
			{ help && <p className="mg-field__help">{ help }</p> }
		</div>
	);
}

export function RangeControl( { label, value, onChange, min = 0, max = 100, step = 1, unit = '', help, badge, defaultValue } ) {
	const id = useId();
	const v = value ?? defaultValue ?? min;
	return (
		<Field label={ label } help={ help } id={ id } badge={ badge }>
			<div className="mg-range">
				<input id={ id } type="range" min={ min } max={ max } step={ step } value={ v } onChange={ ( e ) => onChange( Number( e.target.value ) ) } aria-valuetext={ v + unit } />
				<input className="mg-input mg-range__num" type="number" min={ min } max={ max } step={ step } value={ v } aria-label={ label } onChange={ ( e ) => e.target.value !== '' && onChange( Number( e.target.value ) ) } />
				{ unit && <span className="mg-range__unit">{ unit }</span> }
			</div>
		</Field>
	);
}

const UNIT_STEP = { px: 1, '%': 1, rem: 0.05, em: 0.05, vw: 0.5, vh: 0.5, ch: 1, '': 0.05 };

/** Number and unit of a simple length ("24px", "1.5", "50%"); null for clamp(), var() etc. */
export function parseLength( v ) {
	const m = /^(-?\d*\.?\d+)([a-z%]*)$/i.exec( String( v ?? '' ).trim() );
	return m ? { n: parseFloat( m[ 1 ] ), unit: m[ 2 ].toLowerCase() } : null;
}

function stepFor( unit, range ) {
	const span = Math.abs( range[ 1 ] - range[ 0 ] );
	if ( span <= 1 ) {
		return 0.005;
	}
	if ( span <= 4 && unit !== 'px' ) {
		return 0.01;
	}
	return UNIT_STEP[ unit ] ?? 1;
}

/**
 * Length input: free text validated like the server (px, rem, %, vh, clamp(), tokens),
 * with a slider and a unit picker. `computed` is the value that applies now; it is
 * shown greyed and is the slider's starting point until a value is set.
 */
export function LengthControl( { label, value, onChange, help, badge, placeholder, tokens = null, unitless = false, allowAuto = true, compact = false, computed, ranges } ) {
	const id = useId();
	const [ draft, setDraft ] = useState( value ?? '' );
	const [ invalid, setInvalid ] = useState( false );
	const parsed = parseLength( value );
	const comp = parseLength( computed );
	const units = ranges ? Object.keys( ranges ) : [];
	const pickUnit = () => {
		if ( parsed && units.includes( parsed.unit ) ) {
			return parsed.unit;
		}
		if ( comp && units.includes( comp.unit ) ) {
			return comp.unit;
		}
		return units[ 0 ] ?? 'px';
	};
	const [ unit, setUnit ] = useState( pickUnit );
	useEffect( () => {
		setDraft( value ?? '' );
		setInvalid( false );
		if ( parsed && units.includes( parsed.unit ) ) {
			setUnit( parsed.unit );
		}
	}, [ value ] );
	const commit = ( raw ) => {
		if ( raw === '' ) {
			setInvalid( false );
			onChange( undefined );
			return;
		}
		const v = Css.length( raw, { unitless, allowAuto } );
		setInvalid( v === null );
		if ( v !== null ) {
			onChange( v );
		}
	};
	const list = tokens ? id + '-tokens' : undefined;
	const input = (
		<>
			<input
				id={ id }
				className={ 'mg-input mg-input--mono' + ( invalid ? ' is-invalid' : '' ) }
				value={ draft }
				placeholder={ placeholder ?? computed ?? '' }
				list={ list }
				aria-invalid={ invalid }
				onChange={ ( e ) => {
					setDraft( e.target.value );
					const v = e.target.value === '' ? '' : Css.length( e.target.value, { unitless, allowAuto } );
					if ( v !== null && e.target.value !== '' && /[a-z%)]$/i.test( e.target.value.trim() ) ) {
						onChange( v );
						setInvalid( false );
					}
				} }
				onBlur={ ( e ) => commit( e.target.value.trim() ) }
				onKeyDown={ ( e ) => {
					if ( e.key === 'Enter' ) {
						commit( e.target.value.trim() );
					}
					if ( e.key === 'ArrowUp' || e.key === 'ArrowDown' ) {
						const m = parseLength( draft === '' ? computed : draft );
						if ( m ) {
							e.preventDefault();
							const step = e.shiftKey ? 10 : m.unit === 'rem' || m.unit === 'em' ? 0.125 : m.unit === '' ? 0.05 : 1;
							const n = Math.round( ( m.n + ( e.key === 'ArrowUp' ? step : -step ) ) * 1000 ) / 1000;
							const next = n + ( m.unit || ( unitless ? '' : 'px' ) );
							setDraft( next );
							commit( next );
						}
					}
				} }
			/>
			{ tokens && (
				<datalist id={ list }>
					{ tokens.map( ( t ) => (
						<option key={ t.value } value={ t.value }>
							{ t.label }
						</option>
					) ) }
				</datalist>
			) }
		</>
	);
	if ( compact ) {
		return (
			<div className="mg-length-compact">
				<label htmlFor={ id } className="mg-length-compact__label">
					{ label }
				</label>
				{ input }
			</div>
		);
	}
	const range = ranges ? ranges[ unit ] || ranges[ units[ 0 ] ] : null;
	let slider = null;
	if ( range ) {
		const step = stepFor( unit, range );
		const at = parsed && parsed.unit === unit ? parsed.n : comp && comp.unit === unit ? comp.n : range[ 0 ];
		const clamped = Math.min( range[ 1 ], Math.max( range[ 0 ], at ) );
		slider = (
			<input
				type="range"
				className={ 'mg-length__slider' + ( parsed ? '' : ' is-computed' ) }
				min={ range[ 0 ] }
				max={ range[ 1 ] }
				step={ step }
				value={ clamped }
				aria-label={ sprintf( /* translators: %s: field name */ __( '%s (slider)', 'midground-builder' ), label ) }
				aria-valuetext={ clamped + unit }
				onChange={ ( e ) => {
					const n = Math.round( Number( e.target.value ) / step ) * step;
					const next = String( Math.round( n * 1000 ) / 1000 ) + unit;
					setDraft( next );
					onChange( next );
				} }
			/>
		);
	}
	return (
		<Field label={ label } help={ invalid ? __( 'Use a number with a unit, like 24px, 1.5rem, 50% or clamp(…).', 'midground-builder' ) : help } id={ id } badge={ badge }>
			<div className={ 'mg-length' + ( slider ? ' has-slider' : '' ) }>
				{ slider }
				{ input }
				{ units.length > 1 && (
					<select
						className="mg-input mg-length__unit"
						value={ unit }
						aria-label={ sprintf( /* translators: %s: field */ __( 'Unit for %s', 'midground-builder' ), label ) }
						onChange={ ( e ) => {
							const u = e.target.value;
							setUnit( u );
							if ( parsed ) {
								const r = ranges[ u ];
								const n = Math.min( r[ 1 ], Math.max( r[ 0 ], parsed.n ) );
								const next = String( n ) + u;
								setDraft( next );
								onChange( next );
							}
						} }
					>
						{ units.map( ( u ) => (
							<option key={ u } value={ u }>
								{ u === '' ? '×' : u }
							</option>
						) ) }
					</select>
				) }
			</div>
		</Field>
	);
}

export function colorTokens( globals ) {
	return ( globals.colors || [] ).map( ( c ) => ( { value: `var(--mg-c-${ c.slug })`, label: c.name, color: c.value } ) );
}

function colorPreview( value, globals ) {
	if ( ! value ) {
		return null;
	}
	const m = /^var\(--mg-c-([a-z0-9-]+)\)$/.exec( value );
	if ( m ) {
		const c = ( globals.colors || [] ).find( ( x ) => x.slug === m[ 1 ] );
		return c ? c.value : null;
	}
	return value;
}

export function ColorControl( { label, value, onChange, globals, help, badge, computed } ) {
	const id = useId();
	const [ open, setOpen ] = useState( false );
	const [ draft, setDraft ] = useState( value || '' );
	const btn = useRef( null );
	useEffect( () => setDraft( value || '' ), [ value ] );
	const tokens = colorTokens( globals );
	const token = tokens.find( ( t ) => t.value === value );
	const preview = colorPreview( value, globals );
	const hex = preview && /^#[0-9a-f]{6}$/i.test( preview ) ? preview : '#000000';
	return (
		<Field label={ label } help={ help } id={ id } badge={ badge }>
			<div className="mg-color">
				<button ref={ btn } id={ id } type="button" className="mg-color__swatch-btn" aria-haspopup="dialog" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
					<span className={ 'mg-color__swatch' + ( preview ? '' : computed && computed !== 'transparent' ? ' is-computed' : ' is-empty' ) } style={ { background: preview || ( computed && computed !== 'transparent' ? computed : undefined ) } } />
					<span className={ 'mg-color__name' + ( value ? '' : ' is-computed' ) }>{ token ? token.label : value || ( computed && computed !== 'transparent' ? computed : __( 'None', 'midground-builder' ) ) }</span>
				</button>
				{ value && <IconButton icon="x" label={ __( 'Clear color', 'midground-builder' ) } onClick={ () => onChange( undefined ) } size={ 14 } /> }
			</div>
			{ open && (
				<Popover anchor={ btn.current } onClose={ () => setOpen( false ) } label={ label } className="mg-color-pop">
					<p className="mg-pop-title">{ __( 'Design colors', 'midground-builder' ) }</p>
					<div className="mg-swatches" role="listbox" aria-label={ __( 'Design colors', 'midground-builder' ) }>
						{ tokens.map( ( t ) => (
							<button
								key={ t.value }
								type="button"
								role="option"
								aria-selected={ t.value === value }
								className={ 'mg-swatch' + ( t.value === value ? ' is-active' : '' ) }
								style={ { background: t.color } }
								title={ t.label }
								aria-label={ t.label }
								onClick={ () => {
									onChange( t.value );
									setOpen( false );
								} }
							/>
						) ) }
					</div>
					<p className="mg-pop-title">{ __( 'Custom', 'midground-builder' ) }</p>
					<div className="mg-color__custom">
						<input type="color" value={ hex } aria-label={ __( 'Pick a color', 'midground-builder' ) } onChange={ ( e ) => onChange( e.target.value ) } />
						<input
							className="mg-input mg-input--mono"
							value={ draft }
							aria-label={ __( 'Color value', 'midground-builder' ) }
							placeholder="#1f6f66 / rgb(…)"
							onChange={ ( e ) => setDraft( e.target.value ) }
							onBlur={ () => {
								const v = Css.color( draft );
								if ( v ) {
									onChange( v );
								} else if ( draft === '' ) {
									onChange( undefined );
								}
							} }
							onKeyDown={ ( e ) => {
								if ( e.key === 'Enter' ) {
									const v = Css.color( draft );
									if ( v ) {
										onChange( v );
										setOpen( false );
									}
								}
							} }
						/>
					</div>
				</Popover>
			) }
		</Field>
	);
}

/* ---------- Media ---------- */

export function openMediaFrame( { title, type, multiple, onSelect, library } ) {
	const frame = window.wp.media( {
		title,
		multiple: !! multiple,
		library: library || ( type ? { type } : undefined ),
		button: { text: __( 'Use this', 'midground-builder' ) },
	} );
	frame.on( 'select', () => {
		const sel = frame.state().get( 'selection' ).toJSON();
		onSelect( multiple ? sel : sel[ 0 ] );
	} );
	frame.open();
	return frame;
}

export function mediaValue( att ) {
	if ( ! att ) {
		return undefined;
	}
	return { id: att.id, url: att.url, alt: att.alt || '', width: att.width, height: att.height };
}

export function MediaControl( { label, value, onChange, type = 'image', help, badge } ) {
	const id = useId();
	const src = value && ( value.url || '' );
	return (
		<Field label={ label } help={ help } id={ id } badge={ badge }>
			<div className="mg-media">
				{ src && type === 'image' ? <img src={ src } alt="" className="mg-media__thumb" /> : src ? <code className="mg-media__file">{ src.split( '/' ).pop() }</code> : null }
				<div className="mg-media__actions">
					<Button id={ id } size="s" icon="image" onClick={ () => openMediaFrame( { title: label, type, onSelect: ( att ) => onChange( mediaValue( att ) ) } ) }>
						{ value ? __( 'Replace', 'midground-builder' ) : __( 'Choose', 'midground-builder' ) }
					</Button>
					{ value && (
						<Button size="s" variant="ghost" onClick={ () => onChange( undefined ) }>
							{ __( 'Remove', 'midground-builder' ) }
						</Button>
					) }
				</div>
			</div>
		</Field>
	);
}

export function GalleryControl( { label, value, onChange, help } ) {
	const items = Array.isArray( value ) ? value : [];
	const move = ( i, d ) => {
		const next = items.slice();
		const [ it ] = next.splice( i, 1 );
		next.splice( i + d, 0, it );
		onChange( next );
	};
	return (
		<Field label={ label } help={ help }>
			<ul className="mg-gallery-list">
				{ items.map( ( m, i ) => (
					<li key={ ( m.id || m.url ) + '-' + i }>
						<img src={ m.url } alt="" />
						<div className="mg-gallery-list__actions">
							<IconButton icon="arrow-left" label={ __( 'Move earlier', 'midground-builder' ) } disabled={ i === 0 } onClick={ () => move( i, -1 ) } size={ 14 } />
							<IconButton icon="arrow-right" label={ __( 'Move later', 'midground-builder' ) } disabled={ i === items.length - 1 } onClick={ () => move( i, 1 ) } size={ 14 } />
							<IconButton icon="trash-2" label={ __( 'Remove image', 'midground-builder' ) } onClick={ () => onChange( items.filter( ( _, j ) => j !== i ) ) } size={ 14 } />
						</div>
					</li>
				) ) }
			</ul>
			<Button size="s" icon="plus" onClick={ () => openMediaFrame( { title: label, type: 'image', multiple: true, onSelect: ( list ) => onChange( [ ...items, ...list.map( mediaValue ) ] ) } ) }>
				{ __( 'Add images', 'midground-builder' ) }
			</Button>
		</Field>
	);
}

/* ---------- Link ---------- */

export function LinkControl( { label, value, onChange, help, badge } ) {
	const id = useId();
	const link = typeof value === 'string' ? { url: value } : value || {};
	const [ query, setQuery ] = useState( link.url || '' );
	const [ results, setResults ] = useState( [] );
	const timer = useRef( null );
	useEffect( () => setQuery( link.url || '' ), [ link.url ] );
	const search = ( q ) => {
		clearTimeout( timer.current );
		if ( ! q || /^(https?:|mailto:|tel:|#|\/)/i.test( q ) || q.length < 2 ) {
			setResults( [] );
			return;
		}
		timer.current = setTimeout( () => {
			api.searchPosts( q ).then( setResults ).catch( () => setResults( [] ) );
		}, 250 );
	};
	const set = ( patch ) => {
		const next = { ...link, ...patch };
		if ( ! next.url && ! next.postId ) {
			onChange( undefined );
			return;
		}
		onChange( next );
	};
	return (
		<Field label={ label } help={ help } id={ id } badge={ badge }>
			<div className="mg-link">
				<input
					id={ id }
					className="mg-input"
					value={ query }
					placeholder={ __( 'Search pages or paste a link', 'midground-builder' ) }
					onChange={ ( e ) => {
						setQuery( e.target.value );
						search( e.target.value );
					} }
					onBlur={ () => {
						if ( query !== ( link.url || '' ) ) {
							set( { url: query.trim(), postId: undefined } );
						}
					} }
					role="combobox"
					aria-expanded={ results.length > 0 }
					aria-autocomplete="list"
				/>
				{ results.length > 0 && (
					<ul className="mg-suggest" role="listbox">
						{ results.map( ( r ) => (
							<li key={ r.id } role="none">
								<button
									type="button"
									role="option"
									aria-selected="false"
									onMouseDown={ ( e ) => e.preventDefault() }
									onClick={ () => {
										set( { url: r.url, postId: r.id } );
										setQuery( r.url );
										setResults( [] );
									} }
								>
									<strong>{ r.title || __( '(no title)', 'midground-builder' ) }</strong>
									<span>{ r.subtype }</span>
								</button>
							</li>
						) ) }
					</ul>
				) }
				<div className="mg-link__opts">
					<label>
						<input type="checkbox" checked={ !! link.newTab } onChange={ ( e ) => set( { newTab: e.target.checked || undefined } ) } /> { __( 'Open in new tab', 'midground-builder' ) }
					</label>
					<label>
						<input type="checkbox" checked={ !! link.nofollow } onChange={ ( e ) => set( { nofollow: e.target.checked || undefined } ) } /> { __( 'nofollow', 'midground-builder' ) }
					</label>
				</div>
			</div>
		</Field>
	);
}

/* ---------- Icon picker ---------- */

export function IconControl( { label, value, onChange, help } ) {
	const [ open, setOpen ] = useState( false );
	const [ q, setQ ] = useState( '' );
	const btn = useRef( null );
	const loaded = useIconsLoaded();
	const [ tags, setTags ] = useState( null );
	useEffect( () => {
		if ( open && ! tags ) {
			window.fetch( cfg().assetsUrl + 'icons/icons-tags.json', { credentials: 'same-origin' } ).then( ( r ) => r.json() ).then( setTags ).catch( () => setTags( {} ) );
		}
	}, [ open ] );
	const names = useMemo( () => {
		const all = allIconNames();
		const needle = q.trim().toLowerCase();
		if ( ! needle ) {
			return all.slice( 0, 240 );
		}
		return all.filter( ( n ) => n.includes( needle ) || ( tags && tags[ n ] && tags[ n ].includes( needle ) ) ).slice( 0, 240 );
	}, [ q, loaded, tags ] );
	return (
		<Field label={ label } help={ help }>
			<div className="mg-iconpick">
				<button ref={ btn } type="button" className="mg-iconpick__btn" aria-haspopup="dialog" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
					{ value ? <Icon name={ value } size={ 20 } /> : <span className="mg-muted">{ __( 'None', 'midground-builder' ) }</span> }
					<span>{ value || __( 'Choose icon', 'midground-builder' ) }</span>
				</button>
				{ value && <IconButton icon="x" label={ __( 'Remove icon', 'midground-builder' ) } onClick={ () => onChange( '' ) } size={ 14 } /> }
			</div>
			{ open && (
				<Popover anchor={ btn.current } onClose={ () => setOpen( false ) } label={ label } className="mg-icon-pop">
					<SearchInput value={ q } onChange={ setQ } label={ __( 'Search icons', 'midground-builder' ) } autoFocus />
					<div className="mg-icongrid" role="listbox" aria-label={ __( 'Icons', 'midground-builder' ) }>
						{ names.map( ( n ) => (
							<button
								key={ n }
								type="button"
								role="option"
								aria-selected={ n === value }
								title={ n }
								aria-label={ n }
								className={ n === value ? 'is-active' : '' }
								onClick={ () => {
									onChange( n );
									setOpen( false );
								} }
							>
								<Icon name={ n } size={ 20 } />
							</button>
						) ) }
					</div>
					<p className="mg-field__help">{ sprintf( /* translators: %d: number */ __( 'Lucide icons (ISC license). Showing %d.', 'midground-builder' ), names.length ) }</p>
				</Popover>
			) }
		</Field>
	);
}

/* ---------- Dynamic data binding ---------- */

export function DynamicButton( { schema, value, onChange } ) {
	const [ open, setOpen ] = useState( false );
	const btn = useRef( null );
	if ( ! schema.dynamic ) {
		return null;
	}
	const types = schema.dynamic;
	const sources = ( cfg().dynamic || [] ).filter( ( s ) => types.includes( s.type ) || ( types.includes( 'text' ) && s.type === 'html' && schema.type !== 'inline' ) );
	const bound = value && typeof value === 'object' && value.dyn;
	return (
		<>
			<button
				ref={ btn }
				type="button"
				className={ 'mg-dynbtn' + ( bound ? ' is-bound' : '' ) }
				aria-label={ __( 'Use dynamic data', 'midground-builder' ) }
				title={ __( 'Use dynamic data', 'midground-builder' ) }
				aria-expanded={ open }
				onClick={ () => setOpen( ! open ) }
			>
				<Icon name="zap" size={ 13 } />
			</button>
			{ open && (
				<Popover anchor={ btn.current } onClose={ () => setOpen( false ) } label={ __( 'Dynamic data', 'midground-builder' ) } className="mg-dyn-pop">
					<p className="mg-pop-title">{ __( 'Fill from…', 'midground-builder' ) }</p>
					<ul className="mg-dyn-list">
						{ sources.map( ( s ) => (
							<li key={ s.key }>
								<button
									type="button"
									className={ bound && value.dyn === s.key ? 'is-active' : '' }
									onClick={ () => {
										onChange( { dyn: s.key, fallback: bound ? value.fallback : typeof value === 'string' ? value : undefined } );
										setOpen( false );
									} }
								>
									<span>{ s.label }</span>
									<small>{ s.group }</small>
								</button>
							</li>
						) ) }
					</ul>
				</Popover>
			) }
		</>
	);
}

function DynamicBound( { schema, value, onChange } ) {
	const source = ( cfg().dynamic || [] ).find( ( s ) => s.key === value.dyn );
	const args = source ? source.args || {} : {};
	return (
		<div className="mg-dynbound">
			<div className="mg-dynbound__chip">
				<Icon name="zap" size={ 13 } />
				<span>{ source ? source.label : value.dyn }</span>
				<IconButton icon="x" size={ 13 } label={ __( 'Stop using dynamic data', 'midground-builder' ) } onClick={ () => onChange( value.fallback ) } />
			</div>
			{ Object.entries( args ).map( ( [ k, a ] ) => (
				<TextControl
					key={ k }
					label={ a.label }
					value={ ( value.args || {} )[ k ] || '' }
					onChange={ ( v ) => onChange( { ...value, args: { ...( value.args || {} ), [ k ]: v } } ) }
				/>
			) ) }
			{ [ 'text', 'inline', 'richtext', 'textarea' ].includes( schema.type ) && (
				<TextControl label={ __( 'Fallback when empty', 'midground-builder' ) } value={ typeof value.fallback === 'string' ? value.fallback : '' } onChange={ ( v ) => onChange( { ...value, fallback: v || undefined } ) } />
			) }
		</div>
	);
}

/* ---------- Pickers ---------- */

export function PostPicker( { label, value, onChange, postType = 'any', help } ) {
	const [ q, setQ ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ title, setTitle ] = useState( '' );
	useEffect( () => {
		if ( ! q || q.length < 2 ) {
			setResults( [] );
			return;
		}
		const t = setTimeout( () => api.searchPosts( q, postType ).then( setResults ).catch( () => setResults( [] ) ), 250 );
		return () => clearTimeout( t );
	}, [ q ] );
	return (
		<Field label={ label } help={ help }>
			{ value ? (
				<div className="mg-dynbound__chip">
					<span>{ title || '#' + value }</span>
					<IconButton icon="x" size={ 13 } label={ __( 'Clear', 'midground-builder' ) } onClick={ () => onChange( undefined ) } />
				</div>
			) : (
				<div className="mg-link">
					<input className="mg-input" value={ q } placeholder={ __( 'Search…', 'midground-builder' ) } aria-label={ label } onChange={ ( e ) => setQ( e.target.value ) } />
					{ results.length > 0 && (
						<ul className="mg-suggest" role="listbox">
							{ results.map( ( r ) => (
								<li key={ r.id } role="none">
									<button
										type="button"
										role="option"
										aria-selected="false"
										onClick={ () => {
											onChange( r.id );
											setTitle( r.title );
											setResults( [] );
											setQ( '' );
										} }
									>
										<strong>{ r.title }</strong>
										<span>{ r.subtype }</span>
									</button>
								</li>
							) ) }
						</ul>
					) }
				</div>
			) }
		</Field>
	);
}

export function TermsControl( { label, taxonomy, value, onChange, single = false } ) {
	const [ terms, setTerms ] = useState( [] );
	useEffect( () => {
		if ( taxonomy ) {
			api.terms( taxonomy ).then( setTerms ).catch( () => setTerms( [] ) );
		}
	}, [ taxonomy ] );
	const selected = single ? ( value ? [ value ] : [] ) : value || [];
	if ( ! taxonomy ) {
		return null;
	}
	return (
		<Field label={ label }>
			<div className="mg-checklist">
				{ terms.length === 0 && <span className="mg-muted">{ __( 'No terms found.', 'midground-builder' ) }</span> }
				{ terms.map( ( t ) => (
					<label key={ t.id }>
						<input
							type={ single ? 'radio' : 'checkbox' }
							checked={ selected.includes( t.id ) }
							onChange={ ( e ) => {
								if ( single ) {
									onChange( t.id );
								} else {
									onChange( e.target.checked ? [ ...selected, t.id ] : selected.filter( ( x ) => x !== t.id ) );
								}
							} }
						/>{ ' ' }
						{ t.name } <span className="mg-muted">({ t.count })</span>
					</label>
				) ) }
			</div>
		</Field>
	);
}

export function QueryControl( { value, onChange, woo = false } ) {
	const q = { source: 'custom', postType: woo ? 'product' : 'post', perPage: 6, orderBy: 'date', order: 'DESC', ...( value || {} ) };
	const set = ( patch ) => onChange( { ...q, ...patch } );
	const [ types, setTypes ] = useState( [] );
	const [ taxes, setTaxes ] = useState( [] );
	useEffect( () => {
		api.postTypes().then( ( res ) => setTypes( Object.values( res ).filter( ( t ) => t.viewable && ! t.slug.startsWith( 'midground_' ) && ! [ 'attachment', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_font_family', 'wp_font_face', 'wp_global_styles' ].includes( t.slug ) ) ) ).catch( () => {} );
		api.taxonomies().then( ( res ) => setTaxes( Object.values( res ) ) ).catch( () => {} );
	}, [] );
	const taxOptions = taxes.filter( ( t ) => ( t.types || [] ).includes( q.postType ) );
	const orderOptions = [
		{ value: 'date', label: __( 'Date', 'midground-builder' ) },
		{ value: 'title', label: __( 'Title', 'midground-builder' ) },
		{ value: 'modified', label: __( 'Last updated', 'midground-builder' ) },
		{ value: 'menu_order', label: __( 'Manual order', 'midground-builder' ) },
		{ value: 'comment_count', label: __( 'Most comments', 'midground-builder' ) },
		{ value: 'rand', label: __( 'Random', 'midground-builder' ) },
	];
	if ( woo ) {
		orderOptions.push( { value: 'price', label: __( 'Price', 'midground-builder' ) }, { value: 'popularity', label: __( 'Popularity', 'midground-builder' ) }, { value: 'rating', label: __( 'Rating', 'midground-builder' ) } );
	}
	return (
		<div className="mg-query">
			<SegmentedControl
				label={ __( 'Show', 'midground-builder' ) }
				value={ q.source }
				onChange={ ( v ) => set( { source: v } ) }
				options={ [
					{ value: 'custom', label: __( 'Chosen', 'midground-builder' ) },
					{ value: 'current', label: __( 'Current page', 'midground-builder' ), title: __( 'The posts of the archive or search being viewed (use in templates)', 'midground-builder' ) },
					{ value: 'related', label: __( 'Related', 'midground-builder' ) },
				] }
			/>
			{ q.source === 'current' && <p className="mg-field__help">{ __( 'Lists what WordPress would show on this archive, category, tag or search page, with pagination.', 'midground-builder' ) }</p> }
			{ q.source !== 'current' && (
				<>
					{ ! woo && (
						<SelectControl label={ __( 'Content type', 'midground-builder' ) } value={ q.postType } onChange={ ( v ) => set( { postType: v, taxonomy: undefined, terms: undefined } ) } options={ types.map( ( t ) => ( { value: t.slug, label: t.name } ) ) } />
					) }
					<RangeControl label={ __( 'How many', 'midground-builder' ) } value={ q.perPage } min={ 1 } max={ 24 } onChange={ ( v ) => set( { perPage: v } ) } />
					<SelectControl label={ __( 'Order by', 'midground-builder' ) } value={ q.orderBy } onChange={ ( v ) => set( { orderBy: v } ) } options={ orderOptions } />
					<SegmentedControl label={ __( 'Direction', 'midground-builder' ) } value={ q.order } onChange={ ( v ) => set( { order: v } ) } options={ [ { value: 'DESC', label: __( 'Newest / Z–A', 'midground-builder' ) }, { value: 'ASC', label: __( 'Oldest / A–Z', 'midground-builder' ) } ] } />
					{ q.source === 'custom' && taxOptions.length > 0 && (
						<SelectControl label={ __( 'Filter by', 'midground-builder' ) } value={ q.taxonomy || '' } allowEmpty={ __( 'No filter', 'midground-builder' ) } onChange={ ( v ) => set( { taxonomy: v, terms: [] } ) } options={ taxOptions.map( ( t ) => ( { value: t.slug, label: t.name } ) ) } />
					) }
					{ q.taxonomy && <TermsControl label={ __( 'Terms', 'midground-builder' ) } taxonomy={ q.taxonomy } value={ q.terms } onChange={ ( v ) => set( { terms: v } ) } /> }
					<RangeControl label={ __( 'Skip first', 'midground-builder' ) } value={ q.offset || 0 } min={ 0 } max={ 20 } onChange={ ( v ) => set( { offset: v } ) } />
					<ToggleControl label={ __( 'Leave out the current post', 'midground-builder' ) } checked={ !! q.excludeCurrent } onChange={ ( v ) => set( { excludeCurrent: v || undefined } ) } />
					{ woo && (
						<>
							<ToggleControl label={ __( 'Only featured products', 'midground-builder' ) } checked={ !! q.featured } onChange={ ( v ) => set( { featured: v || undefined } ) } />
							<ToggleControl label={ __( 'Only products on sale', 'midground-builder' ) } checked={ !! q.onSale } onChange={ ( v ) => set( { onSale: v || undefined } ) } />
							<ToggleControl label={ __( 'Hide out-of-stock products', 'midground-builder' ) } checked={ !! q.inStock } onChange={ ( v ) => set( { inStock: v || undefined } ) } />
						</>
					) }
				</>
			) }
		</div>
	);
}

/* ---------- Repeater ---------- */

export function RepeaterControl( { label, value, schema, onChange, globals, help } ) {
	const items = Array.isArray( value ) ? value : [];
	const [ open, setOpen ] = useState( null );
	const fields = schema.fields || {};
	const titleKey = schema.titleField || Object.keys( fields )[ 0 ];
	const update = ( i, patch ) => onChange( items.map( ( it, j ) => ( j === i ? { ...it, ...patch } : it ) ) );
	const move = ( i, d ) => {
		const next = items.slice();
		const [ it ] = next.splice( i, 1 );
		next.splice( i + d, 0, it );
		onChange( next );
	};
	return (
		<Field label={ label } help={ help }>
			<ol className="mg-repeater">
				{ items.map( ( it, i ) => {
					const title = String( it[ titleKey ] || '' ).replace( /<[^>]+>/g, '' ) || sprintf( /* translators: %d: item number */ __( 'Item %d', 'midground-builder' ), i + 1 );
					const isOpen = open === ( it._id || i );
					return (
						<li key={ it._id || i } className={ isOpen ? 'is-open' : '' }>
							<div className="mg-repeater__head">
								<button type="button" className="mg-repeater__toggle" aria-expanded={ isOpen } onClick={ () => setOpen( isOpen ? null : it._id || i ) }>
									<Icon name={ isOpen ? 'chevron-down' : 'chevron-right' } size={ 14 } />
									<span>{ title }</span>
								</button>
								<IconButton icon="arrow-up" size={ 14 } label={ __( 'Move up', 'midground-builder' ) } disabled={ i === 0 } onClick={ () => move( i, -1 ) } />
								<IconButton icon="arrow-down" size={ 14 } label={ __( 'Move down', 'midground-builder' ) } disabled={ i === items.length - 1 } onClick={ () => move( i, 1 ) } />
								<IconButton icon="trash-2" size={ 14 } label={ __( 'Remove', 'midground-builder' ) } onClick={ () => onChange( items.filter( ( _, j ) => j !== i ) ) } />
							</div>
							{ isOpen && (
								<div className="mg-repeater__body">
									{ Object.entries( fields ).map( ( [ key, sub ] ) => (
										<PropControl key={ key } name={ key } schema={ sub } value={ it[ key ] } props={ it } schemas={ schema.fields } globals={ globals } onChange={ ( v ) => update( i, { [ key ]: v } ) } />
									) ) }
								</div>
							) }
						</li>
					);
				} ) }
			</ol>
			<Button
				size="s"
				icon="plus"
				onClick={ () => {
					const fresh = { _id: 'n' + Math.random().toString( 36 ).slice( 2, 9 ) };
					for ( const [ k, sub ] of Object.entries( fields ) ) {
						if ( sub.default !== undefined ) {
							fresh[ k ] = sub.default;
						}
					}
					onChange( [ ...items, fresh ] );
					setOpen( fresh._id );
				} }
			>
				{ schema.addLabel || __( 'Add item', 'midground-builder' ) }
			</Button>
		</Field>
	);
}

/* ---------- Other plugins (forms; extensions add their own) ---------- */

let integrationsCache = null;

export function useIntegrations() {
	const [ data, setData ] = useState( integrationsCache );
	useEffect( () => {
		if ( ! integrationsCache ) {
			api.integrations()
				.then( ( res ) => {
					integrationsCache = res;
					setData( res );
				} )
				.catch( () => setData( { forms: [] } ) );
		}
	}, [] );
	return data;
}

export function FormPicker( { label, value, onChange, help } ) {
	const data = useIntegrations();
	const v = value || {};
	if ( ! data ) {
		return <p className="mg-muted">{ __( 'Looking for form plugins…', 'midground-builder' ) }</p>;
	}
	if ( ! data.forms.length ) {
		return <p className="mg-warning">{ __( 'No form plugin is active. Midground works with Gravity Forms, Contact Form 7, WPForms, Fluent Forms and Ninja Forms.', 'midground-builder' ) }</p>;
	}
	const plugin = data.forms.find( ( p ) => p.slug === v.plugin ) || ( data.forms.length === 1 ? data.forms[ 0 ] : null );
	return (
		<>
			{ data.forms.length > 1 && (
				<SelectControl
					label={ __( 'Form plugin', 'midground-builder' ) }
					value={ plugin ? plugin.slug : '' }
					allowEmpty={ __( 'Choose…', 'midground-builder' ) }
					options={ data.forms.map( ( p ) => ( { value: p.slug, label: p.name } ) ) }
					onChange={ ( slug ) => onChange( slug ? { plugin: slug, id: '' } : undefined ) }
				/>
			) }
			{ plugin && (
				<SelectControl
					label={ label }
					value={ v.plugin === plugin.slug ? v.id || '' : '' }
					allowEmpty={ plugin.forms.length ? __( 'Choose a form…', 'midground-builder' ) : sprintf( /* translators: %s: plugin name */ __( 'No forms in %s yet', 'midground-builder' ), plugin.name ) }
					options={ plugin.forms.map( ( f ) => ( { value: f.id, label: f.title || '#' + f.id } ) ) }
					onChange={ ( id ) => onChange( id ? { plugin: plugin.slug, id } : undefined ) }
					help={ help }
				/>
			) }
		</>
	);
}

/* ---------- Place (address and coordinates) ---------- */

export function PlaceControl( { label, value, onChange, help } ) {
	const id = useId();
	const v = value || {};
	const [ address, setAddress ] = useState( v.address || '' );
	const [ busy, setBusy ] = useState( false );
	const [ found, setFound ] = useState( null );
	useEffect( () => setAddress( v.address || '' ), [ v.address ] );
	const find = async () => {
		setBusy( true );
		setFound( null );
		try {
			const res = await api.geocode( address );
			onChange( { address, lat: res.lat, lng: res.lng } );
			setFound( res.label );
		} catch ( e ) {
			setFound( { error: e.message || String( e ) } );
		} finally {
			setBusy( false );
		}
	};
	const setCoord = ( k, x ) => {
		const n = parseFloat( String( x ).replace( ',', '.' ) );
		onChange( { ...v, address, [ k ]: Number.isFinite( n ) ? n : undefined } );
	};
	return (
		<Field label={ label } help={ help } id={ id }>
			<div className="mg-place">
				<input
					id={ id }
					className="mg-input"
					value={ address }
					placeholder={ __( 'Street, number, town', 'midground-builder' ) }
					onChange={ ( e ) => setAddress( e.target.value ) }
					onBlur={ () => address !== ( v.address || '' ) && onChange( { ...v, address } ) }
					onKeyDown={ ( e ) => {
						if ( e.key === 'Enter' ) {
							e.preventDefault();
							find();
						}
					} }
				/>
				<Button size="s" icon="search" disabled={ busy || address.trim().length < 3 } onClick={ find }>
					{ busy ? __( 'Finding…', 'midground-builder' ) : __( 'Find', 'midground-builder' ) }
				</Button>
			</div>
			{ found && ( found.error ? <p className="mg-field__help mg-error-text">{ found.error }</p> : <p className="mg-field__help">{ sprintf( /* translators: %s: place name */ __( 'Found: %s', 'midground-builder' ), found ) }</p> ) }
			<div className="mg-two mg-place__coords">
				<TextControl label={ __( 'Latitude', 'midground-builder' ) } value={ v.lat !== undefined ? String( v.lat ) : '' } onChange={ ( x ) => setCoord( 'lat', x ) } />
				<TextControl label={ __( 'Longitude', 'midground-builder' ) } value={ v.lng !== undefined ? String( v.lng ) : '' } onChange={ ( x ) => setCoord( 'lng', x ) } />
			</div>
			<p className="mg-field__help">{ __( 'Find looks the address up with OpenStreetMap once, from your server. You can also type the coordinates.', 'midground-builder' ) }</p>
		</Field>
	);
}

/* ---------- Dispatcher ---------- */

/**
 * Whether a setting applies, given the other settings of the element (unset
 * settings count with their default value).
 *
 * @param {Object} schema  Prop schema (with `show`).
 * @param {Object} props   Current props.
 * @param {Object} schemas All prop schemas of the element (for defaults).
 */
export function shouldShow( schema, props, schemas = {} ) {
	if ( ! schema.show ) {
		return true;
	}
	return Object.entries( schema.show ).every( ( [ k, expected ] ) => {
		const v = props[ k ] !== undefined ? props[ k ] : schemas[ k ] && schemas[ k ].default;
		return Array.isArray( expected ) ? expected.includes( v ) : v === expected || ( expected === true && !! v );
	} );
}

export function PropControl( { name, schema, value, onChange, props, globals, node, schemas } ) {
	if ( ! shouldShow( schema, props || {}, schemas ) ) {
		return null;
	}
	const label = schema.label || name;
	const v = value === undefined ? schema.default : value;
	const bound = v && typeof v === 'object' && v.dyn;
	const textual = [ 'text', 'textarea', 'inline', 'richtext' ].includes( schema.type );
	const image = name === 'alt' && props && props.image && typeof props.image === 'object' ? props.image.url : undefined;
	const dyn = (
		<>
			<DynamicButton schema={ schema } value={ v } onChange={ onChange } />
			{ textual && window.MidgroundEditor.fieldTools.map( ( Tool, i ) => <Tool key={ i } value={ v } onChange={ onChange } rich={ schema.type === 'richtext' } image={ image } schema={ schema } /> ) }
		</>
	);
	if ( bound ) {
		return (
			<Field label={ label } badge={ dyn }>
				<DynamicBound schema={ schema } value={ v } onChange={ onChange } />
			</Field>
		);
	}
	const opts = ( schema.options || [] ).map( ( o ) => ( typeof o === 'object' ? o : { value: o, label: o } ) );
	switch ( schema.type ) {
		case 'text':
		case 'url':
		case 'key':
			return <TextControl label={ label } value={ v } onChange={ onChange } help={ schema.help } badge={ dyn } placeholder={ schema.placeholder } />;
		case 'textarea':
			return <TextareaControl label={ label } value={ v } onChange={ onChange } help={ schema.help } rows={ schema.rows || 4 } badge={ dyn } />;
		case 'inline':
			return <TextareaControl label={ label } value={ v } onChange={ onChange } help={ schema.help || ( touchUi() ? __( 'Tip: double-tap the text on the page to edit it in place.', 'midground-builder' ) : __( 'Tip: double-click the text on the page to edit it in place.', 'midground-builder' ) ) } rows={ 2 } badge={ dyn } />;
		case 'richtext': {
			const headings = !! node && node.type === 'text' && ! cfg().contentOnly;
			return (
				<RichTextControl
					label={ label }
					value={ v }
					onChange={ onChange }
					globals={ globals }
					headings={ headings }
					onCommit={ headings ? () => A.splitTextHeadings( node.id ) : undefined }
					help={ schema.help || ( touchUi() ? __( 'Double-tap the text on the page to edit it in place.', 'midground-builder' ) : __( 'Double-click the text on the page to edit it in place.', 'midground-builder' ) ) }
					badge={ dyn }
				/>
			);
		}
		case 'html':
			return <TextareaControl label={ label } value={ v } onChange={ onChange } help={ schema.help } rows={ schema.rows || 8 } code />;
		case 'formref':
			return <FormPicker label={ label } value={ v } onChange={ onChange } help={ schema.help } />;
		case 'place':
			return <PlaceControl label={ label } value={ v } onChange={ onChange } help={ schema.help } />;
		case 'datetime':
			return <TextControl label={ label } value={ v } type="datetime-local" onChange={ ( x ) => onChange( x || undefined ) } help={ schema.help } />;
		case 'select':
			return <SelectControl label={ label } value={ v } options={ opts } onChange={ onChange } help={ schema.help } />;
		case 'segmented':
			return <SegmentedControl label={ label } value={ v } options={ opts } onChange={ onChange } help={ schema.help } />;
		case 'toggle':
			return <ToggleControl label={ label } checked={ !! v } onChange={ onChange } help={ schema.help } />;
		case 'number':
		case 'range':
			return <RangeControl label={ label } value={ v } min={ schema.min ?? 0 } max={ schema.max ?? 100 } step={ schema.step ?? 1 } unit={ schema.unit || '' } onChange={ onChange } help={ schema.help } />;
		case 'color':
			return <ColorControl label={ label } value={ v } onChange={ onChange } globals={ globals } help={ schema.help } />;
		case 'length':
			return <LengthControl label={ label } value={ v } onChange={ onChange } help={ schema.help } />;
		case 'media':
			return <MediaControl label={ label } value={ v } onChange={ onChange } type={ schema.media || 'image' } help={ schema.help } badge={ dyn } />;
		case 'gallery':
			return <GalleryControl label={ label } value={ v } onChange={ onChange } help={ schema.help } />;
		case 'link':
			return <LinkControl label={ label } value={ v } onChange={ onChange } help={ schema.help } badge={ dyn } />;
		case 'icon':
			return <IconControl label={ label } value={ v } onChange={ onChange } help={ schema.help } />;
		case 'repeater':
			return <RepeaterControl label={ label } value={ v } schema={ schema } onChange={ onChange } globals={ globals } help={ schema.help } />;
		case 'query':
			return <QueryControl value={ v } onChange={ onChange } woo={ schema.woo } />;
		case 'post':
			return <PostPicker label={ label } value={ v } onChange={ onChange } postType={ schema.postType } help={ schema.help } />;
		case 'menu':
			return (
				<SelectControl
					label={ label }
					value={ v ? String( v ) : '' }
					allowEmpty={ __( 'Primary menu location', 'midground-builder' ) }
					options={ ( cfg().menus || [] ).map( ( m ) => ( { value: String( m.id ), label: m.name } ) ) }
					onChange={ ( x ) => onChange( x ? Number( x ) : undefined ) }
					help={ schema.help || ( ( cfg().menus || [] ).length ? null : __( 'Create menus under Appearance → Menus.', 'midground-builder' ) ) }
				/>
			);
		case 'term':
			return <TermsControl label={ label } taxonomy={ schema.taxonomy || ( props && props.taxonomy ) } value={ v } onChange={ onChange } single />;
		case 'terms':
			return <TermsControl label={ label } taxonomy={ schema.taxonomy || ( props && props.taxonomy ) } value={ v } onChange={ onChange } />;
		default: {
			// Field types an extension defines: MidgroundEditor.controls[ type ].
			const Custom = window.MidgroundEditor.controls[ schema.type ];
			return Custom ? <Custom label={ label } value={ v } onChange={ onChange } help={ schema.help } schema={ schema } props={ props } globals={ globals } node={ node } /> : null;
		}
	}
}
