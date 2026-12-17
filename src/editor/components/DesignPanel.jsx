/**
 * Global design values: colors, fonts, text styles, spacing, radius, layout
 * and motion defaults. Shared by every page, template and the theme.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useStore } from '../store.js';
import { Section, Button, IconButton } from './ui.jsx';
import { SelectControl, SegmentedControl, RangeControl, LengthControl, TextControl } from './controls.jsx';
import { FontDialog } from './FontDialog.jsx';
import * as Css from '../../shared/css-values.js';
import { api, errorMessage } from '../api.js';
import * as A from '../actions.js';

const cfg = () => window.MidgroundEditorConfig;

export function DesignPanel() {
	const globals = useStore( ( s ) => s.globals );
	const dirty = useStore( ( s ) => s.globalsDirty );
	const fonts = useStore( ( s ) => s.fonts );
	const [ saving, setSaving ] = useState( false );
	const [ fontDialog, setFontDialog ] = useState( false );
	const store = window.MidgroundEditor.store;
	const canEdit = cfg().caps.designGlobals;
	const set = ( patch ) => store.set( { globals: { ...globals, ...patch }, globalsDirty: true } );

	const save = async () => {
		setSaving( true );
		try {
			const res = await api.saveGlobals( globals );
			store.set( { globals: res, globalsDirty: false } );
			A.notify( __( 'Design values saved for the whole site', 'midground-builder' ), 'success' );
		} catch ( e ) {
			A.notify( errorMessage( e ), 'error' );
		} finally {
			setSaving( false );
		}
	};

	if ( ! canEdit ) {
		return <p className="mg-muted">{ __( 'Only administrators can change the site’s design values.', 'midground-builder' ) }</p>;
	}
	const fontOptions = ( fonts || [] ).map( ( f ) => ( { value: f.value, label: f.label } ) );
	const libraryFonts = ( fonts || [] ).filter( ( f ) => f.library );
	const fontsChanged = ( res ) => {
		store.set( { fonts: res.fonts } );
		if ( res.css !== undefined && window.MidgroundEditor.canvas ) {
			window.MidgroundEditor.canvas.setFontCss( res.css );
		}
	};
	const removeFont = async ( f ) => {
		if ( Object.values( globals.fonts ).includes( f.value ) ) {
			A.notify( __( 'This font is in use above. Choose another font there first.', 'midground-builder' ), 'warning' );
			return;
		}
		try {
			fontsChanged( await api.removeFont( f.library ) );
			A.notify( sprintf( /* translators: %s: font name */ __( '%s was removed from the site.', 'midground-builder' ), f.label ), 'success' );
		} catch ( e ) {
			A.notify( errorMessage( e ), 'error' );
		}
	};
	const presetNames = {
		display: __( 'Display', 'midground-builder' ),
		h1: 'H1',
		h2: 'H2',
		h3: 'H3',
		h4: 'H4',
		h5: 'H5',
		h6: 'H6',
		lead: __( 'Lead', 'midground-builder' ),
		body: __( 'Body', 'midground-builder' ),
		small: __( 'Small', 'midground-builder' ),
		eyebrow: __( 'Eyebrow', 'midground-builder' ),
	};
	return (
		<div className="mg-design">
			<p className="mg-field__help">{ __( 'These values are used across the whole site. Elements refer to them, so changing a color here updates everywhere it is used.', 'midground-builder' ) }</p>
			<div className="mg-design__save">
				<Button variant="primary" size="s" disabled={ ! dirty || saving } onClick={ save }>
					{ saving ? __( 'Saving…', 'midground-builder' ) : __( 'Save design values', 'midground-builder' ) }
				</Button>
				{ dirty && <span className="mg-muted">{ __( 'Preview only until saved', 'midground-builder' ) }</span> }
			</div>
			<Section title={ __( 'Colors', 'midground-builder' ) } id="g-colors">
				<ul className="mg-palette">
					{ globals.colors.map( ( c, i ) => (
						<li key={ c.slug }>
							<input type="color" value={ /^#[0-9a-f]{6}$/i.test( c.value ) ? c.value : '#000000' } aria-label={ sprintf( /* translators: %s: color name */ __( 'Pick %s', 'midground-builder' ), c.name ) } onChange={ ( e ) => set( { colors: globals.colors.map( ( x, j ) => ( j === i ? { ...x, value: e.target.value } : x ) ) } ) } />
							<input className="mg-input" value={ c.name } aria-label={ __( 'Color name', 'midground-builder' ) } onChange={ ( e ) => set( { colors: globals.colors.map( ( x, j ) => ( j === i ? { ...x, name: e.target.value } : x ) ) } ) } />
							<input
								className="mg-input mg-input--mono"
								defaultValue={ c.value }
								key={ c.value }
								aria-label={ __( 'Color value', 'midground-builder' ) }
								onBlur={ ( e ) => {
									const v = Css.color( e.target.value );
									if ( v && ! v.startsWith( 'var(' ) ) {
										set( { colors: globals.colors.map( ( x, j ) => ( j === i ? { ...x, value: v } : x ) ) } );
									}
								} }
							/>
							<code className="mg-palette__slug" title={ __( 'Used as', 'midground-builder' ) }>
								--mg-c-{ c.slug }
							</code>
							<IconButton icon="trash-2" size={ 14 } label={ sprintf( /* translators: %s: color */ __( 'Remove %s', 'midground-builder' ), c.name ) } onClick={ () => set( { colors: globals.colors.filter( ( _, j ) => j !== i ) } ) } />
						</li>
					) ) }
				</ul>
				<Button
					size="s"
					icon="plus"
					onClick={ () => {
						let n = globals.colors.length + 1;
						while ( globals.colors.some( ( c ) => c.slug === 'color-' + n ) ) {
							n++;
						}
						set( { colors: [ ...globals.colors, { slug: 'color-' + n, name: sprintf( /* translators: %d: number */ __( 'Color %d', 'midground-builder' ), n ), value: '#888888' } ] } );
					} }
				>
					{ __( 'Add color', 'midground-builder' ) }
				</Button>
				<p className="mg-field__help">{ __( 'Removing a color that is in use makes those elements fall back to their default color.', 'midground-builder' ) }</p>
			</Section>
			<Section title={ __( 'Fonts', 'midground-builder' ) } id="g-fonts">
				{ [ [ 'heading', __( 'Headings', 'midground-builder' ) ], [ 'body', __( 'Body text', 'midground-builder' ) ], [ 'ui', __( 'Interface and labels', 'midground-builder' ) ] ].map( ( [ k, label ] ) => (
					<SelectControl key={ k } label={ label } value={ globals.fonts[ k ] } options={ fontOptions.some( ( f ) => f.value === globals.fonts[ k ] ) ? fontOptions : [ ...fontOptions, { value: globals.fonts[ k ], label: globals.fonts[ k ] } ] } onChange={ ( v ) => v && set( { fonts: { ...globals.fonts, [ k ]: v } } ) } />
				) ) }
				{ libraryFonts.length > 0 && (
					<ul className="mg-fontlib">
						{ libraryFonts.map( ( f ) => (
							<li key={ f.library }>
								<span style={ { fontFamily: f.value } }>{ f.label }</span>
								<IconButton icon="trash-2" size={ 14 } label={ sprintf( /* translators: %s: font name */ __( 'Remove %s', 'midground-builder' ), f.label ) } onClick={ () => removeFont( f ) } />
							</li>
						) ) }
					</ul>
				) }
				{ cfg().fontLibrary && (
					<Button size="s" icon="plus" onClick={ () => setFontDialog( true ) }>
						{ __( 'Add fonts', 'midground-builder' ) }
					</Button>
				) }
				<p className="mg-field__help">{ __( 'Over 1,900 fonts from Google Fonts, served from your own server. Fonts installed with the WordPress Font Library are listed here too.', 'midground-builder' ) }</p>
				{ fontDialog && <FontDialog onClose={ () => setFontDialog( false ) } onInstalled={ fontsChanged } /> }
			</Section>
			<Section title={ __( 'Text styles', 'midground-builder' ) } id="g-type" initialOpen={ false }>
				<p className="mg-field__help">{ __( 'Sizes grow smoothly from the phone size to the desktop size.', 'midground-builder' ) }</p>
				{ Object.entries( globals.type ).map( ( [ k, t ] ) => {
					const setT = ( patch ) => set( { type: { ...globals.type, [ k ]: { ...t, ...patch } } } );
					return (
						<fieldset key={ k } className="mg-typestyle">
							<legend style={ { fontFamily: `var(--mg-font-${ t.family })`, fontWeight: t.weight } }>{ presetNames[ k ] || k }</legend>
							<SegmentedControl label={ __( 'Font', 'midground-builder' ) } value={ t.family } options={ [ { value: 'heading', label: __( 'Heading', 'midground-builder' ) }, { value: 'body', label: __( 'Body', 'midground-builder' ) }, { value: 'ui', label: __( 'UI', 'midground-builder' ) } ] } onChange={ ( v ) => setT( { family: v } ) } />
							<div className="mg-two">
								<RangeControl label={ __( 'Phone size (rem)', 'midground-builder' ) } value={ t.min } min={ 0.5 } max={ 8 } step={ 0.025 } onChange={ ( v ) => setT( { min: v } ) } />
								<RangeControl label={ __( 'Desktop size (rem)', 'midground-builder' ) } value={ t.max } min={ 0.5 } max={ 10 } step={ 0.025 } onChange={ ( v ) => setT( { max: v } ) } />
							</div>
							<div className="mg-two">
								<SelectControl label={ __( 'Weight', 'midground-builder' ) } value={ t.weight } options={ [ '300', '400', '500', '600', '650', '700', '800', '900' ].map( ( w ) => ( { value: w, label: w } ) ) } onChange={ ( v ) => setT( { weight: v } ) } />
								<LengthControl label={ __( 'Line height', 'midground-builder' ) } value={ t.lh } unitless onChange={ ( v ) => v && setT( { lh: v } ) } />
							</div>
							<LengthControl label={ __( 'Letter spacing', 'midground-builder' ) } value={ t.ls } onChange={ ( v ) => v && setT( { ls: v } ) } />
						</fieldset>
					);
				} ) }
			</Section>
			<Section title={ __( 'Spacing scale', 'midground-builder' ) } id="g-space" initialOpen={ false }>
				{ Object.entries( globals.space ).map( ( [ k, v ] ) => (
					<LengthControl key={ k } label={ sprintf( /* translators: %s: step */ __( 'Step %s', 'midground-builder' ), k ) } value={ v } allowAuto={ false } onChange={ ( x ) => x && set( { space: { ...globals.space, [ k ]: x } } ) } />
				) ) }
			</Section>
			<Section title={ __( 'Corners & shadows', 'midground-builder' ) } id="g-radius" initialOpen={ false }>
				{ Object.entries( globals.radius ).map( ( [ k, v ] ) => (
					<LengthControl key={ k } label={ sprintf( /* translators: %s: size */ __( 'Radius %s', 'midground-builder' ), k ) } value={ v } allowAuto={ false } onChange={ ( x ) => x && set( { radius: { ...globals.radius, [ k ]: x } } ) } />
				) ) }
				{ Object.entries( globals.shadows ).map( ( [ k, v ] ) => (
					<TextControl key={ k } label={ sprintf( /* translators: %s: size */ __( 'Shadow %s', 'midground-builder' ), k ) } value={ v } onChange={ ( x ) => Css.shadow( x ) && set( { shadows: { ...globals.shadows, [ k ]: x } } ) } />
				) ) }
			</Section>
			<Section title={ __( 'Layout', 'midground-builder' ) } id="g-layout" initialOpen={ false }>
				<LengthControl label={ __( 'Content width', 'midground-builder' ) } value={ globals.layout.container } allowAuto={ false } onChange={ ( v ) => v && set( { layout: { ...globals.layout, container: v } } ) } />
				<LengthControl label={ __( 'Narrow width (reading)', 'midground-builder' ) } value={ globals.layout.narrow } allowAuto={ false } onChange={ ( v ) => v && set( { layout: { ...globals.layout, narrow: v } } ) } />
				<LengthControl label={ __( 'Side margins', 'midground-builder' ) } value={ globals.layout.gutter } allowAuto={ false } onChange={ ( v ) => v && set( { layout: { ...globals.layout, gutter: v } } ) } />
			</Section>
			<Section title={ __( 'Motion', 'midground-builder' ) } id="g-motion">
				<SegmentedControl
					label={ __( 'Site-wide motion', 'midground-builder' ) }
					value={ globals.motion.mode }
					options={ [ { value: 'full', label: __( 'Full', 'midground-builder' ) }, { value: 'reduced', label: __( 'Reduced for all', 'midground-builder' ) }, { value: 'off', label: __( 'Off', 'midground-builder' ) } ] }
					onChange={ ( v ) => set( { motion: { ...globals.motion, mode: v } } ) }
					help={ __( 'Visitors who ask their device for reduced motion always get the calm version.', 'midground-builder' ) }
				/>
				<SegmentedControl
					label={ __( 'Between pages', 'midground-builder' ) }
					value={ globals.motion.pages || 'none' }
					options={ [ { value: 'none', label: __( 'Instant', 'midground-builder' ) }, { value: 'fade', label: __( 'Fade', 'midground-builder' ) }, { value: 'slide', label: __( 'Slide', 'midground-builder' ) } ] }
					onChange={ ( v ) => set( { motion: { ...globals.motion, pages: v } } ) }
					help={ __( 'A smooth change when visitors go from page to page, in browsers that support it (Chrome, Edge, Safari 18.2 and newer). Never for visitors who ask for reduced motion.', 'midground-builder' ) }
				/>
				<RangeControl label={ __( 'Default strength on phones', 'midground-builder' ) } value={ globals.motion.mobileScale } min={ 0 } max={ 100 } unit="%" onChange={ ( v ) => set( { motion: { ...globals.motion, mobileScale: v } } ) } />
				<RangeControl label={ __( 'Default strength on tablets', 'midground-builder' ) } value={ globals.motion.tabletScale } min={ 0 } max={ 100 } unit="%" onChange={ ( v ) => set( { motion: { ...globals.motion, tabletScale: v } } ) } />
			</Section>
		</div>
	);
}
