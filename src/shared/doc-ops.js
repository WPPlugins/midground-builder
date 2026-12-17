/**
 * Pure, immutable operations on the document tree. Unchanged branches keep
 * their object identity, so history snapshots are cheap and the canvas can
 * tell exactly which nodes changed.
 */

const ALPHA = 'abcdefghijklmnopqrstuvwxyz';
const ALNUM = ALPHA + '0123456789';

export function newId( taken ) {
	let id;
	do {
		id = ALPHA[ Math.floor( Math.random() * 26 ) ];
		for ( let i = 0; i < 7; i++ ) {
			id += ALNUM[ Math.floor( Math.random() * 36 ) ];
		}
	} while ( taken && taken.has( id ) );
	if ( taken ) {
		taken.add( id );
	}
	return id;
}

export function walk( nodes, fn, parent = null, depth = 0 ) {
	for ( const node of nodes || [] ) {
		if ( fn( node, parent, depth ) === false ) {
			return false;
		}
		if ( node.children && walk( node.children, fn, node, depth + 1 ) === false ) {
			return false;
		}
	}
	return true;
}

export function findNode( nodes, id ) {
	let found = null;
	walk( nodes, ( n ) => {
		if ( n.id === id ) {
			found = n;
			return false;
		}
	} );
	return found;
}

/**
 * Location of a node: { parentId ('root' or id), index, parent (node|null) }.
 *
 * @param {Array}  nodes Root nodes.
 * @param {string} id    Node id.
 */
export function locate( nodes, id ) {
	const rootIndex = ( nodes || [] ).findIndex( ( n ) => n.id === id );
	if ( rootIndex >= 0 ) {
		return { parentId: 'root', index: rootIndex, parent: null };
	}
	let result = null;
	walk( nodes, ( n ) => {
		if ( n.children ) {
			const i = n.children.findIndex( ( c ) => c.id === id );
			if ( i >= 0 ) {
				result = { parentId: n.id, index: i, parent: n };
				return false;
			}
		}
	} );
	return result;
}

/**
 * Ancestors of a node, outermost first.
 *
 * @param {Array}  nodes Root nodes.
 * @param {string} id    Id.
 */
export function ancestors( nodes, id ) {
	const path = [];
	const search = ( list, trail ) => {
		for ( const n of list || [] ) {
			if ( n.id === id ) {
				path.push( ...trail );
				return true;
			}
			if ( n.children && search( n.children, [ ...trail, n ] ) ) {
				return true;
			}
		}
		return false;
	};
	search( nodes, [] );
	return path;
}

export function isDescendant( nodes, ancestorId, id ) {
	return ancestors( nodes, id ).some( ( a ) => a.id === ancestorId );
}

/**
 * Replace a node using fn(node) => node. Returns a new root array.
 *
 * @param {Array}    nodes Root nodes.
 * @param {string}   id    Id.
 * @param {Function} fn    Updater.
 */
export function updateNode( nodes, id, fn ) {
	let changed = false;
	const visit = ( list ) => {
		let out = null;
		for ( let i = 0; i < list.length; i++ ) {
			const n = list[ i ];
			let next = n;
			if ( n.id === id ) {
				next = fn( n );
				changed = true;
			} else if ( n.children ) {
				const kids = visit( n.children );
				if ( kids !== n.children ) {
					next = { ...n, children: kids };
				}
			}
			if ( next !== n ) {
				out = out || list.slice();
				out[ i ] = next;
			}
			if ( changed && next !== n ) {
				// Keep scanning is unnecessary once found; copy remaining as-is.
				return out;
			}
		}
		return out || list;
	};
	return visit( nodes );
}

export function removeNode( nodes, id ) {
	let removed = null;
	const visit = ( list ) => {
		const i = list.findIndex( ( n ) => n.id === id );
		if ( i >= 0 ) {
			removed = list[ i ];
			return [ ...list.slice( 0, i ), ...list.slice( i + 1 ) ];
		}
		let out = null;
		for ( let j = 0; j < list.length; j++ ) {
			const n = list[ j ];
			if ( n.children ) {
				const kids = visit( n.children );
				if ( kids !== n.children ) {
					out = list.slice();
					out[ j ] = { ...n, children: kids };
					return out;
				}
			}
		}
		return list;
	};
	const result = visit( nodes );
	return { nodes: result, removed };
}

export function insertNode( nodes, parentId, index, node ) {
	if ( parentId === 'root' ) {
		const out = nodes.slice();
		const i = index === undefined || index === null ? out.length : Math.max( 0, Math.min( index, out.length ) );
		out.splice( i, 0, node );
		return out;
	}
	return updateNode( nodes, parentId, ( parent ) => {
		const kids = ( parent.children || [] ).slice();
		const i = index === undefined || index === null ? kids.length : Math.max( 0, Math.min( index, kids.length ) );
		kids.splice( i, 0, node );
		return { ...parent, children: kids };
	} );
}

/**
 * Move a node. `index` is the position in the target list before removal.
 *
 * @param {Array}  nodes    Root nodes.
 * @param {string} id       Node id.
 * @param {string} parentId Target parent ('root' or id).
 * @param {number} index    Target index.
 */
export function moveNode( nodes, id, parentId, index ) {
	if ( id === parentId || ( parentId !== 'root' && isDescendant( nodes, id, parentId ) ) ) {
		return nodes;
	}
	const from = locate( nodes, id );
	if ( ! from ) {
		return nodes;
	}
	let target = index;
	if ( from.parentId === parentId && index !== undefined && index !== null && from.index < index ) {
		target = index - 1;
	}
	if ( from.parentId === parentId && from.index === target ) {
		return nodes;
	}
	const { nodes: without, removed } = removeNode( nodes, id );
	return insertNode( without, parentId, target, removed );
}

/**
 * Deep clone with fresh ids (node ids, effect ids, repeater item ids).
 *
 * @param {Object} node  Node.
 * @param {Set}    taken Ids in use.
 */
export function cloneFresh( node, taken ) {
	const copy = { ...node, id: newId( taken ) };
	if ( node.props ) {
		copy.props = freshRepeaterIds( node.props, taken );
	}
	if ( node.fx ) {
		copy.fx = node.fx.map( ( f ) => ( { ...f, id: newId( taken ) } ) );
	}
	if ( node.children ) {
		copy.children = node.children.map( ( c ) => cloneFresh( c, taken ) );
	}
	delete copy.locked;
	return copy;
}

function freshRepeaterIds( props, taken ) {
	const out = {};
	for ( const [ k, v ] of Object.entries( props ) ) {
		if ( Array.isArray( v ) && v.length && v.every( ( item ) => item && typeof item === 'object' && '_id' in item ) ) {
			out[ k ] = v.map( ( item ) => ( { ...item, _id: newId( taken ) } ) );
		} else {
			out[ k ] = v;
		}
	}
	return out;
}

export function allIds( nodes ) {
	const ids = new Set();
	walk( nodes, ( n ) => {
		ids.add( n.id );
		( n.fx || [] ).forEach( ( f ) => f.id && ids.add( f.id ) );
	} );
	return ids;
}

/**
 * Whether a parent type accepts a child type (mirrors Elements\Registry::accepts()).
 *
 * @param {Object} defs       Definitions.
 * @param {string} parentType Parent type or 'root'.
 * @param {string} childType  Child type.
 */
export function accepts( defs, parentType, childType ) {
	const child = defs[ childType ];
	if ( parentType === 'root' ) {
		return ! child || ! child.parent;
	}
	const def = defs[ parentType ];
	if ( ! def || ! def.children ) {
		return false;
	}
	if ( child && child.parent && ! child.parent.includes( parentType ) ) {
		return false;
	}
	if ( Array.isArray( def.children ) ) {
		return def.children.includes( childType );
	}
	return true;
}

/**
 * Create a node from a definition preset.
 *
 * @param {Object} defs  Definitions.
 * @param {string} type  Type.
 * @param {Set}    taken Ids in use.
 * @param {Object} over  Overrides {props, style, children}.
 */
export function createNode( defs, type, taken, over = {} ) {
	const def = defs[ type ];
	const preset = ( def && def.preset ) || {};
	const node = { id: newId( taken ), type, props: { ...( preset.props || {} ), ...( over.props || {} ) } };
	const style = over.style || preset.style;
	if ( style ) {
		node.style = JSON.parse( JSON.stringify( style ) );
	}
	if ( preset.fx ) {
		node.fx = preset.fx.map( ( f ) => ( { ...f, id: newId( taken ) } ) );
	}
	if ( def && def.children ) {
		const kids = over.children || preset.children || [];
		node.children = kids.map( ( k ) => ( k.id ? cloneFresh( k, taken ) : createNode( defs, k.type, taken, k ) ) );
	}
	if ( over.name ) {
		node.name = over.name;
	}
	return node;
}

/**
 * Materialize raw nodes (e.g. from a library section) with fresh ids.
 *
 * @param {Object} defs  Definitions.
 * @param {Array}  list  Raw nodes (ids optional).
 * @param {Set}    taken Ids in use.
 */
export function materialize( defs, list, taken ) {
	return ( list || [] ).map( ( raw ) => {
		const node = { ...raw, id: newId( taken ), props: { ...( raw.props || {} ) } };
		if ( raw.fx ) {
			node.fx = raw.fx.map( ( f ) => ( { ...f, id: newId( taken ) } ) );
		}
		if ( raw.children ) {
			node.children = materialize( defs, raw.children, taken );
		} else if ( defs[ raw.type ] && defs[ raw.type ].children ) {
			node.children = [];
		}
		return node;
	} );
}

/**
 * Effective style value for a device: mobile inherits tablet, which inherits base.
 *
 * @param {Object} node   Node.
 * @param {string} key    Key.
 * @param {string} device desktop|tablet|mobile.
 */
export function styleValue( node, key, device ) {
	const s = node.style || {};
	const order = device === 'mobile' ? [ 'mobile', 'tablet', 'base' ] : device === 'tablet' ? [ 'tablet', 'base' ] : [ 'base' ];
	for ( const b of order ) {
		if ( s[ b ] && s[ b ][ key ] !== undefined ) {
			return { value: s[ b ][ key ], from: b };
		}
	}
	return { value: undefined, from: null };
}

export const bucketFor = ( device ) => ( device === 'desktop' ? 'base' : device );

/**
 * Set or clear (value undefined) a style value in a bucket.
 *
 * @param {Object} node   Node.
 * @param {string} bucket base|tablet|mobile.
 * @param {string} key    Key.
 * @param {*}      value  Value or undefined to clear.
 */
export function setStyle( node, bucket, key, value ) {
	const style = { ...( node.style || {} ) };
	const b = { ...( style[ bucket ] || {} ) };
	if ( value === undefined || value === null || value === '' ) {
		delete b[ key ];
	} else {
		b[ key ] = value;
	}
	if ( Object.keys( b ).length ) {
		style[ bucket ] = b;
	} else {
		delete style[ bucket ];
	}
	const next = { ...node, style };
	if ( ! Object.keys( style ).length ) {
		delete next.style;
	}
	return next;
}

export function setProp( node, key, value ) {
	const props = { ...( node.props || {} ) };
	if ( value === undefined ) {
		delete props[ key ];
	} else {
		props[ key ] = value;
	}
	return { ...node, props };
}

export function countNodes( nodes ) {
	let n = 0;
	walk( nodes, () => {
		n++;
	} );
	return n;
}
