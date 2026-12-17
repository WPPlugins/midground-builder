/**
 * Motion: pick a recipe, set its strength and see it immediately. The
 * timeline shows when the effect runs while the element crosses the screen,
 * the easing curve and a live playhead; drag on it to scrub.
 */
import { useEffect, useRef, useState, useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Section, Button, IconButton, Field } from './ui.jsx';
import { RangeControl, SelectControl, SegmentedControl, ToggleControl } from './controls.jsx';
import { Icon } from '../icons.js';
import { newId, ancestors } from '../../shared/doc-ops.js';
import * as A from '../actions.js';

const cfg = () => window.MidgroundEditorConfig;

const EASE = {
	linear: ( t ) => t,
	in: ( t ) => t * t * t,
	out: ( t ) => 1 - Math.pow( 1 - t, 3 ),
	'in-out': ( t ) => ( t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2 ),
	smooth: ( t ) => -( Math.cos( Math.PI * t ) - 1 ) / 2,
	back: ( t ) => {
		const c1 = 1.70158;
		const c3 = c1 + 1;
		return 1 + c3 * Math.pow( t - 1, 3 ) + c1 * Math.pow( t - 1, 2 );
	},
};

const CHANNEL_LABELS = () => ( {
	tx: __( 'Move sideways (px)', 'midground-builder' ),
	ty: __( 'Move up/down (px)', 'midground-builder' ),
	tz: __( 'Move in depth (px)', 'midground-builder' ),
	px: __( 'Drift sideways (screen widths)', 'midground-builder' ),
	py: __( 'Parallax (scroll distance)', 'midground-builder' ),
	rx: __( 'Tilt forward/back (°)', 'midground-builder' ),
	ry: __( 'Turn left/right (°)', 'midground-builder' ),
	rz: __( 'Rotate (°)', 'midground-builder' ),
	s: __( 'Scale (×)', 'midground-builder' ),
	o: __( 'Opacity (0–1)', 'midground-builder' ),
	cx: __( 'Clip from right (%)', 'midground-builder' ),
	cy: __( 'Clip from bottom (%)', 'midground-builder' ),
} );

/** CSS keyframes for the little recipe preview tiles. */
function previewKeyframes( name, recipe ) {
	const frames = [];
	if ( recipe.axes ) {
		const x = recipe.axes.x || {};
		const y = recipe.axes.y || {};
		const at = ( sx, sy ) => {
			const c = { tx: 0, ty: 0, rx: 0, ry: 0, rz: 0 };
			for ( const k in x ) {
				c[ k ] = ( c[ k ] || 0 ) + x[ k ] * sx;
			}
			for ( const k in y ) {
				c[ k ] = ( c[ k ] || 0 ) + y[ k ] * sy;
			}
			return c;
		};
		[ [ 0, 0, 0 ], [ 25, 1, -1 ], [ 50, 0, 1 ], [ 75, -1, 0 ], [ 100, 0, 0 ] ].forEach( ( [ p, sx, sy ] ) => frames.push( [ p, at( sx, sy ) ] ) );
	} else {
		const keys = recipe.keys || [];
		const s = ( recipe.start ?? 0 ) / 100;
		const e = ( recipe.end ?? 100 ) / 100;
		keys.forEach( ( [ at, ch ] ) => frames.push( [ Math.round( ( s + at * ( e - s ) ) * 80 ), ch ] ) );
		frames.push( [ 100, keys.length ? keys[ keys.length - 1 ][ 1 ] : {} ] );
	}
	const body = frames
		.map( ( [ p, c ] ) => {
			const tx = ( c.tx || 0 ) * 0.12 + ( c.px || 0 ) * 30;
			const ty = ( c.ty || 0 ) * 0.12 + ( c.py || 0 ) * 60;
			const t = `perspective(160px) translate(${ tx }px,${ ty }px) rotateX(${ c.rx || 0 }deg) rotateY(${ c.ry || 0 }deg) rotateZ(${ c.rz || 0 }deg) scale(${ c.s ?? 1 })`;
			const clip = c.cy || c.cx ? `clip-path:inset(0 ${ c.cx || 0 }% ${ c.cy || 0 }% 0);` : 'clip-path:inset(0 0 0 0);';
			return `${ p }%{transform:${ t };opacity:${ c.o ?? 1 };${ clip }}`;
		} )
		.join( '' );
	return `@keyframes mg-rp-${ name }{${ body }}`;
}

function RecipePreviews() {
	const css = useMemo( () => Object.entries( cfg().recipes ).map( ( [ n, r ] ) => previewKeyframes( n, r ) ).join( '' ), [] );
	return <style>{ css }</style>;
}

function RecipeGallery( { onPick } ) {
	const groups = cfg().recipeGroups;
	const pro = cfg().proCatalog;
	// Without Midground Pro, its effects are listed by name, marked Pro.
	const recipes = [ ...Object.values( cfg().recipes ), ...( pro ? Object.values( pro.effects ).map( ( r ) => ( { ...r, pro: true } ) ) : [] ) ];
	return (
		<div className="mg-recipes">
			<RecipePreviews />
			{ Object.entries( groups ).map( ( [ g, label ] ) => (
				<div key={ g } className="mg-recipes__group">
					<p className="mg-pop-title">{ label }</p>
					<div className="mg-recipes__grid">
						{ recipes
							.filter( ( r ) => r.group === g )
							.map( ( r ) =>
								r.pro ? (
									<a
										key={ r.name }
										className="mg-recipe is-pro"
										href={ pro.url }
										target="_blank"
										rel="noopener noreferrer"
										aria-label={ sprintf( /* translators: %s: effect */ __( '%s comes with Midground Pro (opens in a new tab)', 'midground-builder' ), r.label ) }
									>
										<span className="mg-recipe__stage" aria-hidden="true">
											<span className="mg-recipe__flat is-back" />
											<span className="mg-pro-badge">{ __( 'Pro', 'midground-builder' ) }</span>
										</span>
										<span className="mg-recipe__label">{ r.label }</span>
									</a>
								) : (
								<button key={ r.name } type="button" className="mg-recipe" onClick={ () => onPick( r ) }>
									<span className="mg-recipe__stage" aria-hidden="true">
										<span className="mg-recipe__flat is-back" />
										<span className="mg-recipe__box" style={ { animation: `mg-rp-${ r.name } 2.4s cubic-bezier(.3,.1,.3,1) infinite` } } />
									</span>
									<span className="mg-recipe__label">{ r.label }</span>
								</button>
								)
							) }
					</div>
				</div>
			) ) }
		</div>
	);
}

/**
 * Timeline control for start/end, easing and a live playhead.
 *
 * @param {Object} props fx, onChange, el (canvas element getter), index, canvas.
 */
export function Timeline( { fx, recipe, onChange, getEl, index, canvas, inScene } ) {
	const svgRef = useRef( null );
	const [ playhead, setPlayhead ] = useState( null );
	const [ scrub, setScrub ] = useState( null );
	const start = fx.start ?? recipe?.start ?? 0;
	const end = fx.end ?? recipe?.end ?? 100;
	const ease = EASE[ fx.ease || recipe?.ease || 'linear' ] || EASE.linear;
	const W = 300;
	const H = 116;
	const pad = 12;
	const x = ( p ) => pad + ( p / 100 ) * ( W - pad * 2 );
	const y = ( q ) => H - 26 - q * ( H - 50 );
	const trigger = fx.trigger || recipe?.trigger || 'view';

	// Live playhead from the canvas runtime.
	useEffect( () => {
		const t = setInterval( () => {
			const rt = canvas.runtime();
			const el = getEl();
			if ( ! rt || ! el ) {
				return;
			}
			const pr = rt.progressOf( el );
			const p = trigger === 'pin' ? pr.scene ?? pr.view : trigger === 'page' ? pr.page : pr.view;
			setPlayhead( Math.round( p * 1000 ) / 10 );
		}, 120 );
		return () => clearInterval( t );
	}, [ trigger, index ] );

	const toPercent = ( clientX ) => {
		const r = svgRef.current.getBoundingClientRect();
		const p = ( ( clientX - r.left ) / r.width ) * W;
		return Math.max( 0, Math.min( 100, Math.round( ( ( p - pad ) / ( W - pad * 2 ) ) * 100 ) ) );
	};

	const dragHandle = ( which ) => ( e ) => {
		e.preventDefault();
		e.stopPropagation();
		const el = e.currentTarget;
		el.setPointerCapture( e.pointerId );
		const move = ( ev ) => {
			const p = toPercent( ev.clientX );
			if ( which === 'start' ) {
				onChange( { start: Math.min( p, end - 1 ) } );
			} else {
				onChange( { end: Math.max( p, start + 1 ) } );
			}
		};
		const up = () => {
			el.removeEventListener( 'pointermove', move );
			el.removeEventListener( 'pointerup', up );
		};
		el.addEventListener( 'pointermove', move );
		el.addEventListener( 'pointerup', up );
	};

	const scrubAt = ( p ) => {
		const q = ease( Math.max( 0, Math.min( 1, ( p - start ) / Math.max( 1, end - start ) ) ) );
		setScrub( p );
		const rt = canvas.runtime();
		const el = getEl();
		if ( rt && el ) {
			rt.scrub( el, index, q );
		}
	};
	const releaseScrub = () => {
		setScrub( null );
		const rt = canvas.runtime();
		const el = getEl();
		if ( rt && el ) {
			rt.scrub( el, index, null );
		}
	};
	const onTrackDown = ( e ) => {
		const svg = svgRef.current;
		svg.setPointerCapture( e.pointerId );
		scrubAt( toPercent( e.clientX ) );
		const move = ( ev ) => scrubAt( toPercent( ev.clientX ) );
		const up = () => {
			svg.removeEventListener( 'pointermove', move );
			svg.removeEventListener( 'pointerup', up );
			releaseScrub();
		};
		svg.addEventListener( 'pointermove', move );
		svg.addEventListener( 'pointerup', up );
	};

	const play = () => {
		let t0 = null;
		const step = ( now ) => {
			if ( t0 === null ) {
				t0 = now;
			}
			const p = Math.min( 100, ( ( now - t0 ) / 2200 ) * 100 );
			scrubAt( p );
			if ( p < 100 ) {
				requestAnimationFrame( step );
			} else {
				setTimeout( releaseScrub, 400 );
			}
		};
		requestAnimationFrame( step );
	};

	const pts = [];
	for ( let i = 0; i <= 60; i++ ) {
		const p = ( i / 60 ) * 100;
		const q = ease( Math.max( 0, Math.min( 1, ( p - start ) / Math.max( 1, end - start ) ) ) );
		pts.push( `${ x( p ).toFixed( 1 ) },${ y( Math.max( -0.15, Math.min( 1.15, q ) ) ).toFixed( 1 ) }` );
	}
	const keyMarks = ( fx.keys || recipe?.keys || [] ).map( ( k ) => start + k[ 0 ] * ( end - start ) );
	const labels =
		trigger === 'pin'
			? [ __( 'scene starts', 'midground-builder' ), __( 'middle', 'midground-builder' ), __( 'scene ends', 'midground-builder' ) ]
			: trigger === 'page'
			? [ __( 'page top', 'midground-builder' ), __( 'middle', 'midground-builder' ), __( 'page end', 'midground-builder' ) ]
			: [ __( 'enters below', 'midground-builder' ), __( 'centered', 'midground-builder' ), __( 'leaves above', 'midground-builder' ) ];

	const keyHandle = ( which, value ) => ( e ) => {
		const delta = e.key === 'ArrowRight' || e.key === 'ArrowUp' ? 1 : e.key === 'ArrowLeft' || e.key === 'ArrowDown' ? -1 : 0;
		if ( ! delta ) {
			return;
		}
		e.preventDefault();
		const step = e.shiftKey ? 10 : 1;
		const next = Math.max( 0, Math.min( 100, value + delta * step ) );
		onChange( which === 'start' ? { start: Math.min( next, end - 1 ) } : { end: Math.max( next, start + 1 ) } );
	};

	return (
		<div className="mg-timeline">
			<svg ref={ svgRef } viewBox={ `0 0 ${ W } ${ H }` } className="mg-timeline__svg" onPointerDown={ onTrackDown } role="img" aria-label={ sprintf( /* translators: 1: start %, 2: end % */ __( 'Effect runs from %1$d%% to %2$d%% of the scroll range. Drag on the chart to preview.', 'midground-builder' ), start, end ) }>
				<rect x={ pad } y={ 8 } width={ W - pad * 2 } height={ H - 34 } className="mg-timeline__bg" />
				<rect x={ x( start ) } y={ 8 } width={ Math.max( 1, x( end ) - x( start ) ) } height={ H - 34 } className="mg-timeline__range" />
				<line x1={ x( 50 ) } x2={ x( 50 ) } y1={ 8 } y2={ H - 26 } className="mg-timeline__mid" />
				<polyline points={ pts.join( ' ' ) } className="mg-timeline__curve" />
				{ keyMarks.map( ( k, i ) => (
					<rect key={ i } x={ x( k ) - 3 } y={ H - 32 } width="6" height="6" transform={ `rotate(45 ${ x( k ) } ${ H - 29 })` } className="mg-timeline__key" />
				) ) }
				{ ( scrub ?? playhead ) !== null && <line x1={ x( scrub ?? playhead ) } x2={ x( scrub ?? playhead ) } y1={ 4 } y2={ H - 22 } className={ 'mg-timeline__playhead' + ( scrub !== null ? ' is-scrub' : '' ) } /> }
				<text x={ pad } y={ H - 6 } className="mg-timeline__label">
					{ labels[ 0 ] }
				</text>
				<text x={ W / 2 } y={ H - 6 } className="mg-timeline__label" textAnchor="middle">
					{ labels[ 1 ] }
				</text>
				<text x={ W - pad } y={ H - 6 } className="mg-timeline__label" textAnchor="end">
					{ labels[ 2 ] }
				</text>
			</svg>
			<div className="mg-timeline__handles" aria-hidden="false">
				<button
					type="button"
					className="mg-timeline__handle is-start"
					style={ { left: `calc(${ ( x( start ) / W ) * 100 }% - 8px)` } }
					role="slider"
					aria-label={ __( 'Effect start', 'midground-builder' ) }
					aria-valuemin={ 0 }
					aria-valuemax={ 100 }
					aria-valuenow={ start }
					aria-valuetext={ start + '%' }
					onPointerDown={ dragHandle( 'start' ) }
					onKeyDown={ keyHandle( 'start', start ) }
				/>
				<button
					type="button"
					className="mg-timeline__handle is-end"
					style={ { left: `calc(${ ( x( end ) / W ) * 100 }% - 8px)` } }
					role="slider"
					aria-label={ __( 'Effect end', 'midground-builder' ) }
					aria-valuemin={ 0 }
					aria-valuemax={ 100 }
					aria-valuenow={ end }
					aria-valuetext={ end + '%' }
					onPointerDown={ dragHandle( 'end' ) }
					onKeyDown={ keyHandle( 'end', end ) }
				/>
			</div>
			<div className="mg-timeline__foot">
				<span className="mg-mono">
					{ start }% → { end }%
				</span>
				<Button size="s" icon="play" onClick={ play }>
					{ __( 'Preview', 'midground-builder' ) }
				</Button>
			</div>
			{ inScene && trigger !== 'pin' && <p className="mg-field__help">{ __( 'This element is inside a pinned scene. “Scene progress” usually works best here.', 'midground-builder' ) }</p> }
		</div>
	);
}

function KeyframeEditor( { fx, recipe, onChange } ) {
	const keys = fx.keys || recipe?.keys || [];
	const channels = [ ...new Set( keys.flatMap( ( k ) => Object.keys( k[ 1 ] ) ) ) ];
	const labels = CHANNEL_LABELS();
	const setKeys = ( next ) => onChange( { keys: next.sort( ( a, b ) => a[ 0 ] - b[ 0 ] ) } );
	const [ add, setAdd ] = useState( '' );
	return (
		<div className="mg-keys">
			<p className="mg-field__help">{ __( 'Positions are within the effect range (0–100%). Values are at 100% strength.', 'midground-builder' ) }</p>
			<table className="mg-keys__table">
				<thead>
					<tr>
						<th scope="col">{ __( 'At', 'midground-builder' ) }</th>
						{ channels.map( ( c ) => (
							<th key={ c } scope="col" title={ labels[ c ] }>
								{ c }
							</th>
						) ) }
						<th scope="col">
							<span className="screen-reader-text">{ __( 'Actions', 'midground-builder' ) }</span>
						</th>
					</tr>
				</thead>
				<tbody>
					{ keys.map( ( k, i ) => (
						<tr key={ i }>
							<td>
								<input className="mg-input mg-input--mono" type="number" min="0" max="100" value={ Math.round( k[ 0 ] * 100 ) } aria-label={ __( 'Position in %', 'midground-builder' ) } onChange={ ( e ) => setKeys( keys.map( ( kk, j ) => ( j === i ? [ Math.max( 0, Math.min( 100, Number( e.target.value ) ) ) / 100, kk[ 1 ] ] : kk ) ) ) } />
							</td>
							{ channels.map( ( c ) => (
								<td key={ c }>
									<input
										className="mg-input mg-input--mono"
										type="number"
										step="any"
										value={ k[ 1 ][ c ] ?? '' }
										aria-label={ labels[ c ] }
										onChange={ ( e ) =>
											setKeys(
												keys.map( ( kk, j ) => {
													if ( j !== i ) {
														return kk;
													}
													const ch = { ...kk[ 1 ] };
													if ( e.target.value === '' ) {
														delete ch[ c ];
													} else {
														ch[ c ] = Number( e.target.value );
													}
													return [ kk[ 0 ], ch ];
												} )
											)
										}
									/>
								</td>
							) ) }
							<td>
								<IconButton icon="trash-2" size={ 13 } label={ __( 'Remove keyframe', 'midground-builder' ) } disabled={ keys.length <= 2 } onClick={ () => setKeys( keys.filter( ( _, j ) => j !== i ) ) } />
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
			<div className="mg-keys__actions">
				<Button size="s" icon="plus" onClick={ () => setKeys( [ ...keys, [ 0.5, { ...( keys[ 0 ] ? keys[ 0 ][ 1 ] : { o: 1 } ) } ] ] ) }>
					{ __( 'Add keyframe', 'midground-builder' ) }
				</Button>
				<select className="mg-input" value={ add } aria-label={ __( 'Add a property', 'midground-builder' ) } onChange={ ( e ) => setAdd( e.target.value ) }>
					<option value="">{ __( 'Add property…', 'midground-builder' ) }</option>
					{ Object.keys( labels )
						.filter( ( c ) => ! channels.includes( c ) )
						.map( ( c ) => (
							<option key={ c } value={ c }>
								{ labels[ c ] }
							</option>
						) ) }
				</select>
				<Button
					size="s"
					disabled={ ! add }
					onClick={ () => {
						const rest = [ 's', 'o' ].includes( add ) ? 1 : 0;
						setKeys( keys.map( ( k ) => [ k[ 0 ], { ...k[ 1 ], [ add ]: rest } ] ) );
						setAdd( '' );
					} }
				>
					{ __( 'Add', 'midground-builder' ) }
				</Button>
			</div>
		</div>
	);
}

function EffectEditor( { node, fx, index, update, remove, canvas, inScene } ) {
	const recipe = fx.recipe !== 'custom' ? cfg().recipes[ fx.recipe ] : null;
	const trigger = fx.trigger || recipe?.trigger || 'view';
	const motion = window.MidgroundEditor?.store.get().globals.motion || {};
	const devices = fx.devices || {};
	const pointer = trigger === 'pointer';
	const hover = trigger === 'hover';
	const reveal = trigger === 'reveal';
	const triggerOptions = [
		{ value: 'view', label: __( 'While it scrolls through the screen', 'midground-builder' ) },
		...( inScene ? [ { value: 'pin', label: __( 'Scene progress (pinned scene)', 'midground-builder' ) } ] : [] ),
		{ value: 'page', label: __( 'Whole page scroll', 'midground-builder' ) },
		{ value: 'appear', label: __( 'Play once when it appears', 'midground-builder' ) },
	];
	const getEl = () => canvas.els.get( node.id );
	const proFx = ! recipe && fx.recipe !== 'custom' && cfg().proCatalog && cfg().proCatalog.effects[ fx.recipe ];
	if ( proFx ) {
		return (
			<div className="mg-effect">
				<p className="mg-field__help">{ sprintf( /* translators: %s: effect */ __( '“%s” comes with Midground Pro. It does not run without Pro, and it is kept with the page.', 'midground-builder' ), proFx.label ) }</p>
				<div className="mg-effect__foot">
					<a className="mg-link-btn" href={ cfg().proCatalog.url } target="_blank" rel="noopener noreferrer">
						{ __( 'About Midground Pro', 'midground-builder' ) }
					</a>
					<Button size="s" variant="ghost" icon="trash-2" onClick={ remove }>
						{ __( 'Remove effect', 'midground-builder' ) }
					</Button>
				</div>
			</div>
		);
	}
	return (
		<div className="mg-effect">
			<RangeControl label={ __( 'Strength', 'midground-builder' ) } value={ fx.intensity ?? 100 } min={ 0 } max={ 200 } step={ 5 } unit="%" onChange={ ( v ) => update( { intensity: v }, 'intensity' ) } />
			{ reveal && (
				<>
					<SegmentedControl
						label={ __( 'One after another', 'midground-builder' ) }
						value={ fx.split || recipe?.split || 'words' }
						onChange={ ( v ) => update( { split: v } ) }
						options={ [
							{ value: 'words', label: __( 'Words', 'midground-builder' ) },
							{ value: 'letters', label: __( 'Letters', 'midground-builder' ) },
						] }
					/>
					<RangeControl label={ __( 'Time between them', 'midground-builder' ) } value={ fx.stagger ?? recipe?.stagger ?? 60 } min={ 0 } max={ 400 } step={ 5 } unit="ms" onChange={ ( v ) => update( { stagger: v }, 'stagger' ) } />
					<RangeControl label={ __( 'Duration', 'midground-builder' ) } value={ fx.duration ?? recipe?.duration ?? 650 } min={ 100 } max={ 3000 } step={ 50 } unit="ms" onChange={ ( v ) => update( { duration: v }, 'duration' ) } />
					<RangeControl label={ __( 'Delay', 'midground-builder' ) } value={ fx.delay ?? 0 } min={ 0 } max={ 2000 } step={ 50 } unit="ms" onChange={ ( v ) => update( { delay: v }, 'delay' ) } />
					<p className="mg-field__help">{ __( 'Plays once when the text comes into view. Screen readers read the whole text; with reduced motion it is simply shown.', 'midground-builder' ) }</p>
				</>
			) }
			{ ! pointer && ! hover && ! reveal && <SelectControl label={ __( 'Runs', 'midground-builder' ) } value={ trigger } options={ triggerOptions } onChange={ ( v ) => update( { trigger: v } ) } /> }
			{ pointer && <p className="mg-field__help">{ __( 'Follows the mouse on computers. On touch screens a gentle scroll movement is used instead.', 'midground-builder' ) }</p> }
			{ hover && <p className="mg-field__help">{ __( 'While the pointer is over the element or it has keyboard focus. Not on touch screens, and not with reduced motion.', 'midground-builder' ) }</p> }
			{ ! pointer && ! hover && ! reveal && trigger !== 'appear' && <Timeline fx={ fx } recipe={ recipe } index={ index } canvas={ canvas } getEl={ getEl } inScene={ inScene } onChange={ ( patch ) => update( patch, 'range' ) } /> }
			{ trigger === 'appear' && (
				<>
					<RangeControl label={ __( 'Duration', 'midground-builder' ) } value={ fx.duration ?? recipe?.duration ?? 700 } min={ 100 } max={ 3000 } step={ 50 } unit="ms" onChange={ ( v ) => update( { duration: v }, 'duration' ) } />
					<RangeControl label={ __( 'Delay', 'midground-builder' ) } value={ fx.delay ?? 0 } min={ 0 } max={ 2000 } step={ 50 } unit="ms" onChange={ ( v ) => update( { delay: v }, 'delay' ) } />
				</>
			) }
			{ ! pointer && ! reveal && (
				<SegmentedControl
					label={ __( 'Movement', 'midground-builder' ) }
					value={ fx.ease || recipe?.ease || 'linear' }
					onChange={ ( v ) => update( { ease: v } ) }
					options={ [
						{ value: 'linear', label: __( 'Even', 'midground-builder' ) },
						{ value: 'out', label: __( 'Settle', 'midground-builder' ) },
						{ value: 'in', label: __( 'Build', 'midground-builder' ) },
						{ value: 'in-out', label: __( 'Glide', 'midground-builder' ) },
						{ value: 'back', label: __( 'Spring', 'midground-builder' ) },
					] }
				/>
			) }
			<Section title={ __( 'Per device', 'midground-builder' ) } initialOpen={ false }>
				<p className="mg-field__help">{ __( 'Phones get a gentler version by default so the idea stays but the page remains calm to scroll. 0% turns the effect off.', 'midground-builder' ) }</p>
				<RangeControl label={ __( 'Desktop', 'midground-builder' ) } value={ devices.desktop ?? 100 } min={ 0 } max={ 150 } step={ 5 } unit="%" onChange={ ( v ) => update( { devices: { ...devices, desktop: v } }, 'dev-d' ) } />
				<RangeControl label={ __( 'Tablet', 'midground-builder' ) } value={ devices.tablet ?? motion.tabletScale ?? 85 } min={ 0 } max={ 150 } step={ 5 } unit="%" onChange={ ( v ) => update( { devices: { ...devices, tablet: v } }, 'dev-t' ) } />
				<RangeControl label={ __( 'Phone', 'midground-builder' ) } value={ devices.mobile ?? motion.mobileScale ?? 60 } min={ 0 } max={ 150 } step={ 5 } unit="%" onChange={ ( v ) => update( { devices: { ...devices, mobile: v } }, 'dev-m' ) } />
			</Section>
			{ ! pointer && ! reveal && (
				<Section title={ __( 'Keyframes (advanced)', 'midground-builder' ) } initialOpen={ false }>
					<KeyframeEditor fx={ fx } recipe={ recipe } onChange={ ( patch ) => update( patch, 'keys' ) } />
					{ fx.keys && recipe && (
						<button type="button" className="mg-link-btn" onClick={ () => update( { keys: undefined } ) }>
							{ sprintf( /* translators: %s: recipe name */ __( 'Reset to “%s”', 'midground-builder' ), recipe.label ) }
						</button>
					) }
					<SelectControl
						label={ __( 'Transform origin', 'midground-builder' ) }
						value={ fx.origin || recipe?.origin || 'center' }
						options={ [ 'center', 'top', 'bottom', 'left', 'right' ].map( ( o ) => ( { value: o, label: o } ) ) }
						onChange={ ( v ) => update( { origin: v } ) }
					/>
				</Section>
			) }
			<div className="mg-effect__foot">
				<ToggleControl label={ __( 'Enabled', 'midground-builder' ) } checked={ fx.enabled !== false } onChange={ ( v ) => update( { enabled: v ? undefined : false } ) } />
				<Button size="s" variant="ghost" icon="trash-2" onClick={ remove }>
					{ __( 'Remove effect', 'midground-builder' ) }
				</Button>
			</div>
		</div>
	);
}

export function MotionPanel( { node, canvas, doc } ) {
	const [ active, setActive ] = useState( 0 );
	const [ picking, setPicking ] = useState( false );
	const list = node.fx || [];
	const inScene = ancestors( doc.content, node.id ).some( ( a ) => a.type === 'scene' );
	useEffect( () => {
		setActive( 0 );
		setPicking( false );
	}, [ node.id ] );
	const update = ( i ) => ( patch, key ) => {
		const next = list.map( ( fx, j ) => {
			if ( j !== i ) {
				return fx;
			}
			const merged = { ...fx, ...patch };
			Object.keys( merged ).forEach( ( k ) => merged[ k ] === undefined && delete merged[ k ] );
			return merged;
		} );
		A.setFx( node.id, next, key ? `fx:${ node.id }:${ i }:${ key }` : null );
	};
	const add = ( recipe ) => {
		const fx = { id: newId(), recipe: recipe.name, intensity: 100, trigger: recipe.trigger === 'view' && inScene ? 'pin' : recipe.trigger };
		A.setFx( node.id, [ ...list, fx ] );
		setActive( list.length );
		setPicking( false );
	};
	return (
		<div className="mg-motion">
			{ list.length > 0 && (
				<ul className="mg-fxlist" aria-label={ __( 'Effects on this element', 'midground-builder' ) }>
					{ list.map( ( fx, i ) => {
						const r = cfg().recipes[ fx.recipe ];
						const proFx = ! r && cfg().proCatalog && cfg().proCatalog.effects[ fx.recipe ];
						return (
							<li key={ fx.id } className={ i === active ? 'is-active' : '' }>
								<button type="button" aria-expanded={ i === active } onClick={ () => setActive( i === active ? -1 : i ) }>
									<Icon name={ r && ( r.trigger === 'pointer' || r.trigger === 'hover' ) ? 'mouse-pointer-2' : r && r.trigger === 'reveal' ? 'type-outline' : r && r.trigger === 'appear' ? 'sparkles' : 'move-vertical' } size={ 14 } />
									<span>{ r ? r.label : proFx ? proFx.label : __( 'Custom motion', 'midground-builder' ) }</span>
									{ proFx && <span className="mg-pro-badge">{ __( 'Pro', 'midground-builder' ) }</span> }
									{ fx.keys && <em>{ __( 'customized', 'midground-builder' ) }</em> }
									{ fx.enabled === false && <em>{ __( 'off', 'midground-builder' ) }</em> }
									<span className="mg-mono">{ fx.intensity ?? 100 }%</span>
								</button>
							</li>
						);
					} ) }
				</ul>
			) }
			{ list[ active ] && ! picking && (
				<EffectEditor
					key={ list[ active ].id }
					node={ node }
					fx={ list[ active ] }
					index={ active }
					update={ update( active ) }
					remove={ () => {
						A.setFx( node.id, list.filter( ( _, j ) => j !== active ) );
						setActive( 0 );
					} }
					canvas={ canvas }
					inScene={ inScene }
				/>
			) }
			{ picking || ! list.length ? (
				<>
					{ ! list.length && <p className="mg-lead-text">{ __( 'Choose how this element moves. You can adjust strength and timing afterwards.', 'midground-builder' ) }</p> }
					<RecipeGallery onPick={ add } />
					{ list.length > 0 && (
						<Button size="s" variant="ghost" onClick={ () => setPicking( false ) }>
							{ __( 'Cancel', 'midground-builder' ) }
						</Button>
					) }
				</>
			) : (
				<Button icon="plus" onClick={ () => setPicking( true ) } disabled={ list.length >= 8 }>
					{ __( 'Combine with another effect', 'midground-builder' ) }
				</Button>
			) }
			{ list.length > 1 && <p className="mg-field__help">{ __( 'Combined effects add their movements and rotations and multiply their scale and opacity, so they never overwrite each other.', 'midground-builder' ) }</p> }
		</div>
	);
}
