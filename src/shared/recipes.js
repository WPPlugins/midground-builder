/**
 * Effect resolution. JavaScript twin of Effects\Recipes::resolve(), so the
 * editor can preview effect changes without a server round trip.
 */

export const CHANNELS = {
	tx: [ -3000, 3000, 0 ],
	ty: [ -3000, 3000, 0 ],
	tz: [ -3000, 3000, 0 ],
	px: [ -2, 2, 0 ],
	py: [ -2, 2, 0 ],
	rx: [ -1080, 1080, 0 ],
	ry: [ -1080, 1080, 0 ],
	rz: [ -1080, 1080, 0 ],
	s: [ 0, 6, 1 ],
	o: [ 0, 1, 1 ],
	cx: [ 0, 100, 0 ],
	cy: [ 0, 100, 0 ],
};

const round4 = ( n ) => Math.round( n * 10000 ) / 10000;

export function scaleChannels( channels, factor ) {
	const out = {};
	for ( const [ ch, v ] of Object.entries( channels || {} ) ) {
		if ( ! CHANNELS[ ch ] ) {
			continue;
		}
		const rest = CHANNELS[ ch ][ 2 ];
		let value = round4( rest + ( v - rest ) * factor );
		if ( ch === 'o' ) {
			value = Math.max( 0, Math.min( 1, value ) );
		}
		if ( ch === 's' ) {
			value = Math.max( 0, value );
		}
		out[ ch ] = value;
	}
	return out;
}

function scaledKeys( keys, factor ) {
	return ( keys || [] ).map( ( k ) => [ k[ 0 ], scaleChannels( k[ 1 ], factor ) ] );
}

/**
 * Resolve a stored effect into runtime data.
 *
 * @param {Object} fx      Stored effect.
 * @param {Object} recipes Recipe map (from the editor config).
 * @param {Object} motion  Global motion settings.
 * @param {Object} ctx     { inScene: bool }.
 */
export function resolveEffect( fx, recipes, motion = {}, ctx = {} ) {
	if ( fx.enabled === false ) {
		return null;
	}
	const recipe = fx.recipe === 'custom' ? null : recipes[ fx.recipe ] || null;
	if ( ! recipe && ! ( fx.keys && fx.keys.length ) ) {
		return null;
	}
	const factor = ( fx.intensity ?? 100 ) / 100;
	let trigger = fx.trigger || ( recipe && recipe.trigger ) || 'view';
	const devices = fx.devices || {};
	const out = {
		t: trigger,
		m: [
			round3( ( devices.desktop ?? 100 ) / 100 ),
			round3( ( devices.tablet ?? motion.tabletScale ?? 85 ) / 100 ),
			round3( ( devices.mobile ?? motion.mobileScale ?? 60 ) / 100 ),
		],
		ea: fx.ease || ( recipe && recipe.ease ) || 'linear',
	};
	const origin = fx.origin || ( recipe && recipe.origin ) || 'center';
	if ( origin !== 'center' ) {
		out.og = origin;
	}
	if ( recipe && recipe.perspective ) {
		out.p = recipe.perspective;
	}
	if ( trigger === 'pointer' && recipe && recipe.axes ) {
		out.ax = scaleChannels( recipe.axes.x || {}, factor );
		out.ay = scaleChannels( recipe.axes.y || {}, factor );
		if ( recipe.touch && recipes[ recipe.touch ] && recipes[ recipe.touch ].keys ) {
			const touch = recipes[ recipe.touch ];
			out.fb = {
				t: 'view',
				s: ( touch.start ?? 0 ) / 100,
				e: ( touch.end ?? 100 ) / 100,
				ea: touch.ease || 'linear',
				k: scaledKeys( touch.keys, factor * 0.6 ),
			};
		}
		return out;
	}
	if ( trigger === 'reveal' ) {
		out.v = recipe && [ 'rise', 'fade', 'blur' ].includes( recipe.reveal ) ? recipe.reveal : 'rise';
		out.sp = fx.split || ( recipe && recipe.split ) || 'words';
		out.st = fx.stagger ?? ( recipe && recipe.stagger ) ?? 60;
		out.d = fx.duration ?? ( recipe && recipe.duration ) ?? 650;
		out.dl = fx.delay ?? 0;
		return out;
	}
	if ( trigger === 'hover' ) {
		out.k = scaledKeys( fx.keys && fx.keys.length ? fx.keys : ( recipe && recipe.keys ) || [], factor );
		if ( recipe && recipe.axes ) {
			out.ax = scaleChannels( recipe.axes.x || {}, factor );
			out.ay = scaleChannels( recipe.axes.y || {}, factor );
		}
		return out;
	}
	if ( ctx.inScene && trigger === 'view' ) {
		trigger = 'pin';
		out.t = 'pin';
	}
	const keys = fx.keys && fx.keys.length ? fx.keys : ( recipe && recipe.keys ) || [];
	out.s = ( fx.start ?? ( recipe ? recipe.start : 0 ) ?? 0 ) / 100;
	out.e = ( fx.end ?? ( recipe ? recipe.end : 100 ) ?? 100 ) / 100;
	out.k = scaledKeys( keys, factor );
	if ( trigger === 'appear' ) {
		out.d = fx.duration ?? ( recipe && recipe.duration ) ?? 700;
		out.dl = fx.delay ?? 0;
	}
	return out;
}

function round3( n ) {
	return Math.round( n * 1000 ) / 1000;
}

export function resolveAll( list, recipes, motion, ctx ) {
	return ( list || [] ).map( ( fx ) => resolveEffect( fx, recipes, motion, ctx ) ).filter( Boolean );
}
