/**
 * Style settings: the same groups for every element, per screen size.
 *
 * Values set on Desktop apply everywhere unless Tablet or Phone have their own.
 * Empty fields show the value that applies now (read from the canvas), and every
 * field shows which screen sizes have their own value.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Section, IconButton, Field } from './ui.jsx';
import { LengthControl, SelectControl, SegmentedControl, ColorControl, MediaControl, RangeControl, TextControl } from './controls.jsx';
import { styleValue, bucketFor } from '../../shared/doc-ops.js';
import { readComputed } from '../computed.js';
import { Icon } from '../icons.js';
import { useStore } from '../store.js';
import * as A from '../actions.js';
import { BackgroundVideo } from './BackgroundVideo.jsx';

const cfg = () => window.MidgroundEditorConfig;

const DEVICE_LABEL = () => ( { base: __( 'all devices', 'midground-builder' ), tablet: __( 'tablet and phone', 'midground-builder' ), mobile: __( 'phone', 'midground-builder' ) } );

/** Screen sizes: style bucket, device key, icon, name. */
export const BUCKETS = () => [
	[ 'base', 'desktop', 'monitor', __( 'Desktop', 'midground-builder' ) ],
	[ 'tablet', 'tablet', 'tablet', __( 'Tablet', 'midground-builder' ) ],
	[ 'mobile', 'mobile', 'smartphone', __( 'Phone', 'midground-builder' ) ],
];

/** Screen sizes where a node has its own style values (tablet/phone overrides). */
export function overrideBuckets( node ) {
	const s = ( node && node.style ) || {};
	return [ 'tablet', 'mobile' ].filter( ( b ) => s[ b ] && Object.keys( s[ b ] ).length );
}

function spaceTokens( globals ) {
	return Object.keys( globals.space || {} ).map( ( k ) => ( { value: `var(--mg-s-${ k })`, label: sprintf( /* translators: %s: step */ __( 'Space %s', 'midground-builder' ), k ) } ) );
}

function radiusTokens( globals ) {
	return Object.keys( globals.radius || {} ).map( ( k ) => ( { value: `var(--mg-r-${ k })`, label: k } ) );
}

function kv( node, k, device ) {
	return styleValue( node, k, device ).value;
}

/**
 * Which screen sizes have their own value for a key: green = set there.
 * Click a screen size to go there; reset clears the value for the current size.
 */
export function DeviceDots( { node, k, keys, device } ) {
	const s = node.style || {};
	const bucket = bucketFor( device );
	const list = keys || [ k ];
	const valueIn = ( b ) => {
		const found = list.filter( ( x ) => s[ b ] && s[ b ][ x ] !== undefined );
		return found.length ? found.map( ( x ) => s[ b ][ x ] ) : undefined;
	};
	const setIn = BUCKETS().filter( ( [ b ] ) => valueIn( b ) !== undefined );
	if ( ! setIn.length ) {
		return null;
	}
	const store = window.MidgroundEditor.store;
	return (
		<span className="mg-devdots">
			{ BUCKETS().map( ( [ b, dev, icon, name ] ) => {
				const vals = valueIn( b );
				const has = vals !== undefined;
				const text = has
					? sprintf( /* translators: 1: screen size, 2: value */ __( 'Own value for %1$s: %2$s (show)', 'midground-builder' ), name.toLowerCase(), vals.map( ( v ) => ( typeof v === 'object' ? '…' : String( v ) ) ).join( ' / ' ) )
					: sprintf( /* translators: %s: screen size */ __( 'No own value for %s (show)', 'midground-builder' ), name.toLowerCase() );
				return (
					<button
						key={ b }
						type="button"
						className={ 'mg-devdot' + ( has ? ' is-set' : '' ) + ( dev === device ? ' is-current' : '' ) }
						title={ text }
						aria-label={ text }
						aria-pressed={ dev === device }
						onClick={ () => store.set( { device: dev } ) }
					>
						<Icon name={ icon } size={ 11 } />
					</button>
				);
			} ) }
			{ valueIn( bucket ) !== undefined && (
				<IconButton
					icon="rotate-ccw"
					size={ 12 }
					label={ bucket === 'base' ? __( 'Clear', 'midground-builder' ) : sprintf( /* translators: %s: screen size */ __( 'Reset %s to the wider value', 'midground-builder' ), BUCKETS().find( ( x ) => x[ 0 ] === bucket )[ 3 ] ) }
					onClick={ () => list.forEach( ( x ) => A.setStyle( node.id, x, undefined, device ) ) }
				/>
			) }
		</span>
	);
}

const STYLE_LABELS = () => ( {
	display: __( 'Display', 'midground-builder' ),
	flexDirection: __( 'Direction', 'midground-builder' ),
	flexWrap: __( 'Wrap', 'midground-builder' ),
	justifyContent: __( 'Distribute', 'midground-builder' ),
	alignItems: __( 'Align items', 'midground-builder' ),
	alignContent: __( 'Align rows', 'midground-builder' ),
	gap: __( 'Gap', 'midground-builder' ),
	rowGap: __( 'Row gap', 'midground-builder' ),
	columnGap: __( 'Column gap', 'midground-builder' ),
	gridColumns: __( 'Columns', 'midground-builder' ),
	gridMinColumn: __( 'Auto columns, minimum width', 'midground-builder' ),
	alignSelf: __( 'Align self', 'midground-builder' ),
	justifySelf: __( 'Justify self', 'midground-builder' ),
	flexGrow: __( 'Grow', 'midground-builder' ),
	flexShrink: __( 'Shrink', 'midground-builder' ),
	flexBasis: __( 'Basis', 'midground-builder' ),
	order: __( 'Order', 'midground-builder' ),
	gridColumnSpan: __( 'Span columns', 'midground-builder' ),
	gridRowSpan: __( 'Span rows', 'midground-builder' ),
	width: __( 'Width', 'midground-builder' ),
	minWidth: __( 'Min width', 'midground-builder' ),
	maxWidth: __( 'Max width', 'midground-builder' ),
	height: __( 'Height', 'midground-builder' ),
	minHeight: __( 'Min height', 'midground-builder' ),
	maxHeight: __( 'Max height', 'midground-builder' ),
	aspectRatio: __( 'Aspect ratio', 'midground-builder' ),
	objectFit: __( 'Image fit', 'midground-builder' ),
	objectPosition: __( 'Image focus', 'midground-builder' ),
	typo: __( 'Text style', 'midground-builder' ),
	fontFamily: __( 'Font', 'midground-builder' ),
	fontSize: __( 'Size', 'midground-builder' ),
	fontWeight: __( 'Weight', 'midground-builder' ),
	lineHeight: __( 'Line height', 'midground-builder' ),
	letterSpacing: __( 'Letter spacing', 'midground-builder' ),
	textAlign: __( 'Alignment', 'midground-builder' ),
	textTransform: __( 'Case', 'midground-builder' ),
	fontStyle: __( 'Style', 'midground-builder' ),
	textDecoration: __( 'Decoration', 'midground-builder' ),
	textWrap: __( 'Line breaking', 'midground-builder' ),
	color: __( 'Text color', 'midground-builder' ),
	linkColor: __( 'Link color', 'midground-builder' ),
	bgColor: __( 'Background color', 'midground-builder' ),
	bgImage: __( 'Background image', 'midground-builder' ),
	bgSize: __( 'Image size', 'midground-builder' ),
	bgPosition: __( 'Image position', 'midground-builder' ),
	bgRepeat: __( 'Repeat', 'midground-builder' ),
	bgGradient: __( 'Gradient', 'midground-builder' ),
	bgOverlay: __( 'Overlay color', 'midground-builder' ),
	bgOverlayOpacity: __( 'Overlay opacity', 'midground-builder' ),
	borderWidth: __( 'Border width', 'midground-builder' ),
	borderStyle: __( 'Border style', 'midground-builder' ),
	borderColor: __( 'Border color', 'midground-builder' ),
	radius: __( 'Corner radius', 'midground-builder' ),
	position: __( 'Positioning', 'midground-builder' ),
	top: __( 'Top', 'midground-builder' ),
	right: __( 'Right', 'midground-builder' ),
	bottom: __( 'Bottom', 'midground-builder' ),
	left: __( 'Left', 'midground-builder' ),
	zIndex: __( 'Stack order (z-index)', 'midground-builder' ),
	opacity: __( 'Opacity', 'midground-builder' ),
	boxShadow: __( 'Shadow', 'midground-builder' ),
	overflow: __( 'Overflow', 'midground-builder' ),
	hoverColor: __( 'Text color on hover', 'midground-builder' ),
	hoverBgColor: __( 'Background on hover', 'midground-builder' ),
	hoverBorderColor: __( 'Border on hover', 'midground-builder' ),
	hoverLift: __( 'Lift on hover', 'midground-builder' ),
} );

/** Slider ranges per unit, by kind of key. */
const R = {
	fontSize: { px: [ 8, 160 ], rem: [ 0.5, 10 ], em: [ 0.5, 6 ], vw: [ 0.5, 15 ] },
	lineHeight: { '': [ 0.8, 3 ], px: [ 8, 200 ], em: [ 0.8, 3 ] },
	letterSpacing: { px: [ -5, 20 ], em: [ -0.2, 0.5 ], rem: [ -0.2, 0.5 ] },
	space: { px: [ 0, 240 ], rem: [ 0, 15 ], em: [ 0, 15 ], '%': [ 0, 30 ], vw: [ 0, 20 ], vh: [ 0, 20 ] },
	margin: { px: [ -240, 240 ], rem: [ -15, 15 ], em: [ -15, 15 ], '%': [ -30, 30 ], vw: [ -20, 20 ] },
	width: { '%': [ 0, 100 ], px: [ 0, 1920 ], vw: [ 0, 100 ], rem: [ 0, 120 ], ch: [ 10, 120 ] },
	height: { px: [ 0, 1200 ], vh: [ 0, 100 ], '%': [ 0, 100 ], rem: [ 0, 80 ] },
	radius: { px: [ 0, 120 ], '%': [ 0, 50 ], rem: [ 0, 8 ] },
	borderWidth: { px: [ 0, 20 ] },
	offset: { px: [ -500, 500 ], '%': [ -100, 100 ], vw: [ -50, 50 ], vh: [ -50, 50 ] },
};

export function rangesFor( k ) {
	if ( R[ k ] ) {
		return R[ k ];
	}
	if ( /^margin/.test( k ) ) {
		return R.margin;
	}
	if ( /^(padding|gap|rowGap|columnGap)/.test( k ) ) {
		return R.space;
	}
	if ( /width$|^flexBasis$|^gridMinColumn$/i.test( k ) ) {
		return R.width;
	}
	if ( /height$/i.test( k ) ) {
		return R.height;
	}
	if ( /^(top|right|bottom|left)$/.test( k ) ) {
		return R.offset;
	}
	return null;
}

export function StyleKey( { node, k, device, globals, label, placeholder, computed } ) {
	const spec = cfg().styleSpec.keys[ k ] || ( cfg().elements[ node.type ]?.styleVars || {} )[ k ];
	if ( ! spec ) {
		return null;
	}
	// Simple fields show only this screen size's own value; the value that applies
	// (inherited from a wider size, the theme or design values) is shown greyed.
	const simple = [ 'length', 'color', 'keyword', 'integer', 'number', 'ratio', 'font' ].includes( spec.kind );
	const inherited = kv( node, k, device );
	const own = ( ( node.style || {} )[ bucketFor( device ) ] || {} )[ k ];
	const value = simple ? own : inherited;
	if ( simple && ( computed === undefined || computed === '' ) && inherited !== undefined && typeof inherited !== 'object' ) {
		computed = String( inherited );
	}
	const onChange = ( v ) => A.setStyle( node.id, k, v, device );
	const badge = <DeviceDots node={ node } k={ k } device={ device } />;
	const text = label || STYLE_LABELS()[ k ] || spec.label || k;
	switch ( spec.kind ) {
		case 'length': {
			let tokens = null;
			if ( /^(margin|padding|gap|rowGap|columnGap)/.test( k ) ) {
				tokens = spaceTokens( globals );
			}
			if ( k === 'radius' ) {
				tokens = radiusTokens( globals );
			}
			return <LengthControl label={ text } value={ value } onChange={ onChange } badge={ badge } tokens={ tokens } unitless={ !! spec.unitless } allowAuto={ ! spec.noAuto } placeholder={ placeholder } computed={ computed } ranges={ spec.ranges || rangesFor( k ) } />;
		}
		case 'color':
			return <ColorControl label={ text } value={ value } onChange={ onChange } globals={ globals } badge={ badge } computed={ computed } />;
		case 'keyword':
			return <SelectControl label={ text } value={ value } allowEmpty computed={ computed } options={ spec.options.map( ( o ) => ( { value: o, label: o } ) ) } onChange={ onChange } badge={ badge } />;
		case 'integer':
		case 'number': {
			if ( spec.ui === 'percent' ) {
				return <RangeControl label={ text } value={ value } defaultValue={ spec.default ?? 100 } min={ spec.min ?? 0 } max={ spec.max ?? 100 } unit="%" onChange={ onChange } badge={ badge } />;
			}
			const step = spec.kind === 'integer' ? 1 : 0.05;
			const fromCanvas = computed !== undefined && computed !== '' && ! isNaN( parseFloat( computed ) ) ? parseFloat( computed ) : undefined;
			const at = value ?? fromCanvas ?? spec.min ?? 0;
			return (
				<Field label={ text } badge={ badge }>
					<div className="mg-range">
						<input type="range" className={ value === undefined ? 'is-computed' : '' } min={ spec.min ?? 0 } max={ spec.max ?? 12 } step={ step } value={ at } aria-label={ sprintf( /* translators: %s: field name */ __( '%s (slider)', 'midground-builder' ), text ) } onChange={ ( e ) => onChange( Number( e.target.value ) ) } />
						<input className="mg-input mg-range__num" type="number" min={ spec.min } max={ spec.max } step={ step } value={ value ?? '' } placeholder={ computed ?? '' } aria-label={ text } onChange={ ( e ) => onChange( e.target.value === '' ? undefined : Number( e.target.value ) ) } />
					</div>
				</Field>
			);
		}
		case 'ratio':
			return <SelectControl label={ text } value={ value } allowEmpty computed={ computed } options={ [ 'auto', '1', '4/3', '3/2', '16/9', '21/9', '3/4', '2/3', '9/16' ].map( ( o ) => ( { value: o, label: o } ) ) } onChange={ onChange } badge={ badge } />;
		case 'shadow':
			return (
				<SelectControl
					label={ text }
					value={ value }
					allowEmpty={ __( 'None', 'midground-builder' ) }
					options={ [
						{ value: 'var(--mg-shadow-s)', label: __( 'Subtle', 'midground-builder' ) },
						{ value: 'var(--mg-shadow-m)', label: __( 'Medium', 'midground-builder' ) },
						{ value: 'var(--mg-shadow-l)', label: __( 'Deep', 'midground-builder' ) },
						...( value && ! /^var/.test( value ) ? [ { value, label: value } ] : [] ),
					] }
					onChange={ onChange }
					badge={ badge }
				/>
			);
		case 'font':
			return (
				<SelectControl
					label={ text }
					value={ value }
					allowEmpty
					computed={ computed }
					options={ [
						{ value: 'var(--mg-font-heading)', label: __( 'Heading font', 'midground-builder' ) },
						{ value: 'var(--mg-font-body)', label: __( 'Body font', 'midground-builder' ) },
						{ value: 'var(--mg-font-ui)', label: __( 'Interface font', 'midground-builder' ) },
						...( window.MidgroundEditor.store.get().fonts || cfg().fonts || [] ).map( ( f ) => ( { value: f.value, label: f.label } ) ),
					] }
					onChange={ onChange }
					badge={ badge }
				/>
			);
		case 'preset':
			return (
				<SelectControl
					label={ text }
					value={ value }
					allowEmpty
					options={ [ 'display', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'lead', 'body', 'small', 'eyebrow' ].map( ( p ) => ( { value: p, label: p === 'display' ? __( 'Display', 'midground-builder' ) : p === 'lead' ? __( 'Lead', 'midground-builder' ) : p === 'body' ? __( 'Body', 'midground-builder' ) : p === 'small' ? __( 'Small', 'midground-builder' ) : p === 'eyebrow' ? __( 'Eyebrow', 'midground-builder' ) : p.toUpperCase() } ) ) }
					onChange={ onChange }
					badge={ badge }
				/>
			);
		case 'image':
			return <MediaControl label={ text } value={ value } onChange={ onChange } badge={ badge } />;
		case 'gradient': {
			const g = value || {};
			const set = ( patch ) => {
				const next = { angle: 180, from: 'var(--mg-c-paper)', to: 'var(--mg-c-line)', ...g, ...patch };
				onChange( next );
			};
			return (
				<Field label={ text } badge={ badge }>
					{ value ? (
						<div className="mg-gradient">
							<ColorControl label={ __( 'From', 'midground-builder' ) } value={ g.from } globals={ globals } onChange={ ( v ) => v && set( { from: v } ) } />
							<ColorControl label={ __( 'To', 'midground-builder' ) } value={ g.to } globals={ globals } onChange={ ( v ) => v && set( { to: v } ) } />
							<RangeControl label={ __( 'Angle', 'midground-builder' ) } value={ g.angle } min={ 0 } max={ 360 } unit="°" onChange={ ( v ) => set( { angle: v } ) } />
							<button type="button" className="mg-link-btn" onClick={ () => onChange( undefined ) }>
								{ __( 'Remove gradient', 'midground-builder' ) }
							</button>
						</div>
					) : (
						<button type="button" className="mg-link-btn" onClick={ () => set( {} ) }>
							{ __( 'Add a gradient', 'midground-builder' ) }
						</button>
					) }
				</Field>
			);
		}
		default:
			return null;
	}
}

const SIDES = [ 'Top', 'Right', 'Bottom', 'Left' ];

function BoxSides( { node, device, prefix, label, globals, computed } ) {
	const own = ( node.style || {} )[ bucketFor( device ) ] || {};
	const values = SIDES.map( ( s ) => own[ prefix + s ] );
	const same = values.every( ( v ) => v === values[ 0 ] );
	const setAll = ( v ) => SIDES.forEach( ( s ) => A.setStyle( node.id, prefix + s, v, device ) );
	const comp = SIDES.map( ( s ) => computed[ prefix + s ] ?? kv( node, prefix + s, device ) );
	const compSame = comp.every( ( v ) => v === comp[ 0 ] );
	const sideLabels = [ __( 'Top', 'midground-builder' ), __( 'Right', 'midground-builder' ), __( 'Bottom', 'midground-builder' ), __( 'Left', 'midground-builder' ) ];
	return (
		<div className="mg-box">
			<div className="mg-box__head">
				<span className="mg-box__label">{ label }</span>
				<DeviceDots node={ node } keys={ SIDES.map( ( s ) => prefix + s ) } device={ device } />
			</div>
			<div className="mg-box__grid">
				{ SIDES.map( ( s, i ) => (
					<div key={ s } className={ 'mg-box__side is-' + s.toLowerCase() }>
						<LengthControl compact label={ sideLabels[ i ] } value={ values[ i ] } computed={ comp[ i ] } tokens={ spaceTokens( globals ) } allowAuto={ prefix === 'margin' } onChange={ ( v ) => A.setStyle( node.id, prefix + s, v, device ) } />
					</div>
				) ) }
			</div>
			<div className="mg-box__all">
				<LengthControl compact label={ __( 'All sides', 'midground-builder' ) } value={ same ? values[ 0 ] : '' } placeholder={ same ? ( compSame ? comp[ 0 ] : '' ) : __( 'mixed', 'midground-builder' ) } tokens={ spaceTokens( globals ) } allowAuto={ prefix === 'margin' } onChange={ setAll } />
			</div>
		</div>
	);
}

const GROUP_KEYS = {
	layout: [ 'display', 'flexDirection', 'flexWrap', 'justifyContent', 'alignItems', 'gap', 'rowGap', 'columnGap', 'gridColumns', 'gridMinColumn', 'alignContent' ],
	child: [ 'alignSelf', 'justifySelf', 'flexGrow', 'flexShrink', 'flexBasis', 'order', 'gridColumnSpan', 'gridRowSpan' ],
	size: [ 'width', 'maxWidth', 'height', 'minHeight', 'minWidth', 'maxHeight', 'aspectRatio', 'objectFit', 'objectPosition' ],
	typography: [ 'typo', 'fontSize', 'color', 'fontWeight', 'fontFamily', 'lineHeight', 'letterSpacing', 'textAlign', 'textTransform', 'fontStyle', 'textDecoration', 'textWrap', 'linkColor' ],
	background: [ 'bgColor', 'bgImage', 'bgSize', 'bgPosition', 'bgRepeat', 'bgOverlay', 'bgOverlayOpacity', 'bgGradient' ],
	border: [ 'borderWidth', 'borderStyle', 'borderColor', 'radius' ],
	position: [ 'position', 'top', 'right', 'bottom', 'left', 'zIndex' ],
	appearance: [ 'opacity', 'boxShadow', 'overflow' ],
	hover: [ 'hoverColor', 'hoverBgColor', 'hoverBorderColor', 'hoverLift' ],
};

const MEDIA = [ 'image', 'video', 'gallery', 'model3d', 'product-gallery' ];

/**
 * Order of the style groups for an element: what people change most comes first
 * (text: typography; boxes: layout, spacing and background; media: size).
 *
 * @param {string} type Element type.
 * @param {Object} def  Element definition.
 */
export function groupOrder( type, def ) {
	const groups = def.style || [];
	if ( def.styleOrder ) {
		return def.styleOrder;
	}
	if ( MEDIA.includes( type ) ) {
		return [ 'size', 'border', 'spacing', 'appearance', 'typography', 'background', 'position', 'hover', 'layout', 'child' ];
	}
	if ( def.children ) {
		return [ 'layout', 'spacing', 'background', 'size', 'border', 'typography', 'appearance', 'position', 'hover', 'child' ];
	}
	if ( groups.includes( 'typography' ) ) {
		return [ 'typography', 'spacing', 'background', 'border', 'size', 'hover', 'appearance', 'position', 'layout', 'child' ];
	}
	return [ 'size', 'spacing', 'background', 'border', 'typography', 'appearance', 'position', 'hover', 'layout', 'child' ];
}

/**
 * Everything that differs between screen sizes on this element, with resets.
 */
function Differences( { node } ) {
	const s = node.style || {};
	const keys = [ ...new Set( [ 'tablet', 'mobile' ].flatMap( ( b ) => Object.keys( s[ b ] || {} ) ) ) ];
	const hide = node.hideOn || [];
	if ( ! keys.length && ! hide.length ) {
		return null;
	}
	const show = ( v ) => ( v === undefined ? '–' : typeof v === 'object' ? '…' : String( v ) );
	const labels = STYLE_LABELS();
	const count = keys.length + ( hide.length ? 1 : 0 );
	return (
		<Section title={ sprintf( /* translators: %d: number of settings */ __( 'Differences between screen sizes (%d)', 'midground-builder' ), count ) } id="differences" initialOpen={ false }>
			<table className="mg-diff">
				<thead>
					<tr>
						<th scope="col">{ __( 'Setting', 'midground-builder' ) }</th>
						{ BUCKETS().map( ( [ b, , icon, name ] ) => (
							<th key={ b } scope="col" title={ name }>
								<Icon name={ icon } size={ 13 } />
								<span className="screen-reader-text">{ name }</span>
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ keys.map( ( k ) => (
						<tr key={ k }>
							<th scope="row">{ labels[ k ] || k }</th>
							{ BUCKETS().map( ( [ b, dev, , name ] ) => {
								const v = s[ b ] ? s[ b ][ k ] : undefined;
								return (
									<td key={ b } className={ v !== undefined ? 'is-set' : '' }>
										<span>{ show( v ) }</span>
										{ v !== undefined && b !== 'base' && (
											<IconButton icon="x" size={ 11 } label={ sprintf( /* translators: 1: setting, 2: screen size */ __( 'Remove %1$s for %2$s', 'midground-builder' ), labels[ k ] || k, name ) } onClick={ () => A.setStyle( node.id, k, undefined, dev ) } />
										) }
									</td>
								);
							} ) }
						</tr>
					) ) }
					{ hide.length > 0 && (
						<tr>
							<th scope="row">{ __( 'Hidden', 'midground-builder' ) }</th>
							{ BUCKETS().map( ( [ b, dev ] ) => (
								<td key={ b } className={ hide.includes( dev ) ? 'is-set' : '' }>
									{ hide.includes( dev ) ? __( 'yes', 'midground-builder' ) : '–' }
								</td>
							) ) }
						</tr>
					) }
				</tbody>
			</table>
		</Section>
	);
}

/**
 * Values that apply now, read from the canvas after it has updated.
 *
 * @param {Object}   node   Node.
 * @param {string}   device Device.
 * @param {string[]} keys   Keys.
 */
function useComputed( node, device, keys ) {
	const revision = useStore( ( s ) => s.revision );
	const globalsRev = useStore( ( s ) => s.globals );
	const [ computed, setComputed ] = useState( {} );
	const def = cfg().elements[ node.type ] || {};
	const keyList = keys.join( ',' );
	useEffect( () => {
		let alive = true;
		const read = () => {
			if ( alive && window.MidgroundEditor ) {
				setComputed( readComputed( window.MidgroundEditor.canvas, node, keys, def, cfg().styleSpec ) );
			}
		};
		// After the canvas re-renders, and again after the device width transition.
		const t1 = setTimeout( read, 80 );
		const t2 = setTimeout( read, 420 );
		return () => {
			alive = false;
			clearTimeout( t1 );
			clearTimeout( t2 );
		};
	}, [ node.id, device, revision, globalsRev, keyList ] );
	return computed;
}

export function StylePanel( { node, device, globals } ) {
	const def = cfg().elements[ node.type ] || {};
	const groups = def.style || [];
	const vars = def.styleVars || {};
	const varsIn = ( g ) => Object.entries( vars ).filter( ( [ , v ] ) => v.group === g ).map( ( [ k ] ) => k );
	const deviceName = DEVICE_LABEL()[ bucketFor( device ) ];
	const has = ( g ) => {
		if ( g === 'child' ) {
			return true;
		}
		if ( g === 'layout' ) {
			return !! def.children || varsIn( 'layout' ).length > 0;
		}
		return groups.includes( g ) || varsIn( g ).length > 0;
	};
	const titles = {
		layout: __( 'Layout', 'midground-builder' ),
		child: __( 'In its parent', 'midground-builder' ),
		spacing: __( 'Spacing', 'midground-builder' ),
		size: __( 'Size', 'midground-builder' ),
		typography: __( 'Typography', 'midground-builder' ),
		background: __( 'Background', 'midground-builder' ),
		border: __( 'Border & radius', 'midground-builder' ),
		position: __( 'Position', 'midground-builder' ),
		appearance: __( 'Appearance', 'midground-builder' ),
		hover: __( 'Hover & focus', 'midground-builder' ),
	};
	const order = groupOrder( node.type, def ).filter( has );
	const keysOf = ( g ) => {
		if ( g === 'spacing' ) {
			return SIDES.flatMap( ( s ) => [ 'margin' + s, 'padding' + s ] );
		}
		let own = [];
		if ( g === 'layout' ) {
			own = def.children ? GROUP_KEYS.layout : [];
		} else if ( g === 'child' ) {
			own = GROUP_KEYS.child;
		} else if ( groups.includes( g ) ) {
			own = GROUP_KEYS[ g ] || [];
		}
		return [ ...own, ...varsIn( g ) ];
	};
	const computed = useComputed( node, device, order.flatMap( keysOf ) );
	const bucket = bucketFor( device );
	const icon = BUCKETS().find( ( x ) => x[ 0 ] === bucket )[ 2 ];
	return (
		<div className="mg-style-panel">
			<p className={ 'mg-device-note is-' + bucket }>
				<Icon name={ icon } size={ 13 } />
				<span>
					{ bucket === 'base'
						? __( 'Changes apply to all screen sizes, unless tablet or phone have their own value.', 'midground-builder' )
						: sprintf( /* translators: %s: devices */ __( 'Changes apply to %s only. Green marks show where a setting has its own value.', 'midground-builder' ), deviceName ) }
				</span>
			</p>
			<Differences node={ node } />
			{ order.map( ( g, i ) => (
				<Section key={ g } title={ titles[ g ] } id={ g } initialOpen={ g !== 'child' && i < 2 }>
					{ g === 'spacing' ? (
						<>
							<BoxSides node={ node } device={ device } prefix="padding" label={ __( 'Padding (inside)', 'midground-builder' ) } globals={ globals } computed={ computed } />
							<BoxSides node={ node } device={ device } prefix="margin" label={ __( 'Margin (outside)', 'midground-builder' ) } globals={ globals } computed={ computed } />
						</>
					) : (
						<>
							{ keysOf( g ).map( ( k ) => <StyleKey key={ k } node={ node } k={ k } device={ device } globals={ globals } computed={ computed[ k ] } /> ) }
							{ g === 'background' && groups.includes( 'background' ) && <BackgroundVideo node={ node } /> }
						</>
					) }
				</Section>
			) ) }
		</div>
	);
}

export function AdvancedPanel( { node } ) {
	const def = cfg().elements[ node.type ] || {};
	const attrs = node.attrs || {};
	const setAttr = ( k, v ) => {
		const next = { ...attrs };
		if ( v ) {
			next[ k ] = v;
		} else {
			delete next[ k ];
		}
		A.setNodeField( node.id, 'attrs', Object.keys( next ).length ? next : undefined );
	};
	const hide = node.hideOn || [];
	const toggleHide = ( d ) => A.setNodeField( node.id, 'hideOn', hide.includes( d ) ? hide.filter( ( x ) => x !== d ) : [ ...hide, d ], false );
	return (
		<div className="mg-advanced">
			<Section title={ __( 'Visibility', 'midground-builder' ) } id="visibility">
				<p className="mg-field__help">{ __( 'Hide on some screen sizes. Hidden elements are still in the page source for other devices.', 'midground-builder' ) }</p>
				<div className="mg-checklist">
					{ [ [ 'desktop', __( 'Hide on desktop', 'midground-builder' ) ], [ 'tablet', __( 'Hide on tablet', 'midground-builder' ) ], [ 'mobile', __( 'Hide on phone', 'midground-builder' ) ] ].map( ( [ d, l ] ) => (
						<label key={ d }>
							<input type="checkbox" checked={ hide.includes( d ) } onChange={ () => toggleHide( d ) } /> { l }
						</label>
					) ) }
				</div>
				<label className="mg-check">
					<input type="checkbox" checked={ !! node.hidden } onChange={ () => A.toggleHidden( node.id ) } /> { __( 'Disable (keep, but do not publish)', 'midground-builder' ) }
				</label>
			</Section>
			<Section title={ __( 'HTML', 'midground-builder' ) } id="html">
				{ def.tags && (
					<SelectControl label={ __( 'HTML tag', 'midground-builder' ) } value={ attrs.tag } allowEmpty options={ def.tags.map( ( t ) => ( { value: t, label: '<' + t + '>' } ) ) } onChange={ ( v ) => setAttr( 'tag', v ) } help={ __( 'Pick the element that describes the content: for example <header>, <nav> or <article>.', 'midground-builder' ) } />
				) }
				<TextControl label={ __( 'Anchor (HTML id)', 'midground-builder' ) } value={ attrs.anchor } onChange={ ( v ) => setAttr( 'anchor', v.replace( /[^A-Za-z0-9_-]/g, '' ) ) } help={ __( 'Link to this element with #anchor.', 'midground-builder' ) } />
				<TextControl label={ __( 'CSS classes', 'midground-builder' ) } value={ attrs.classes } onChange={ ( v ) => setAttr( 'classes', v ) } />
				<TextControl label={ __( 'Accessible label (aria-label)', 'midground-builder' ) } value={ attrs.ariaLabel } onChange={ ( v ) => setAttr( 'ariaLabel', v ) } help={ __( 'Only when the visible text does not describe the element well enough.', 'midground-builder' ) } />
			</Section>
			<Section title={ __( 'Name in layers', 'midground-builder' ) } id="name">
				<TextControl label={ __( 'Name', 'midground-builder' ) } value={ node.name } placeholder={ def.label } onChange={ ( v ) => A.setNodeField( node.id, 'name', v ) } />
				<p className="mg-field__help">
					{ __( 'Element id', 'midground-builder' ) }: <code>{ node.id }</code>
				</p>
			</Section>
		</div>
	);
}
