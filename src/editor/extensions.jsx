/**
 * Extra content controls for composite elements. Registered on
 * MidgroundEditor.contentExtensions[type]; third-party elements can add their
 * own the same way (see docs/utvikler.md).
 */
import { __, sprintf } from '@wordpress/i18n';
import { Button, Field } from './components/ui.jsx';
import { Icon } from './icons.js';
import { useStore } from './store.js';
import * as Ops from '../shared/doc-ops.js';
import * as A from './actions.js';

const cfg = () => window.MidgroundEditorConfig;
const S = () => window.MidgroundEditor.store;

function addChild( parent, type, over = {} ) {
	const taken = Ops.allIds( A.content() );
	const child = Ops.createNode( cfg().elements, type, taken, over );
	S().change( ( doc ) => ( { ...doc, content: Ops.insertNode( doc.content, parent.id, ( parent.children || [] ).length, child ) } ), { selection: [ child.id ] } );
	return child;
}

/* ---------- Columns: proportions and count ---------- */

const LAYOUTS = [
	[ '1fr', [ 1 ] ],
	[ '1fr 1fr', [ 1, 1 ] ],
	[ '2fr 1fr', [ 2, 1 ] ],
	[ '1fr 2fr', [ 1, 2 ] ],
	[ '3fr 2fr', [ 3, 2 ] ],
	[ '1fr 1fr 1fr', [ 1, 1, 1 ] ],
	[ '1fr 2fr 1fr', [ 1, 2, 1 ] ],
	[ '1fr 1fr 1fr 1fr', [ 1, 1, 1, 1 ] ],
];

function ColumnsExtension( { node } ) {
	const device = useStore( ( s ) => s.device );
	const current = Ops.styleValue( node, 'columnsLayout', device ).value || '1fr 1fr';
	const apply = ( layout, parts ) => {
		const count = parts.length;
		const kids = node.children || [];
		const bucket = Ops.bucketFor( device );
		S().change( ( doc ) => {
			let content = Ops.updateNode( doc.content, node.id, ( n ) => Ops.setStyle( n, bucket, 'columnsLayout', layout ) );
			// Only the desktop layout decides how many columns exist.
			if ( bucket === 'base' ) {
				const taken = Ops.allIds( content );
				if ( kids.length < count ) {
					for ( let i = kids.length; i < count; i++ ) {
						content = Ops.insertNode( content, node.id, i, Ops.createNode( cfg().elements, 'column', taken ) );
					}
				} else if ( kids.length > count ) {
					const extra = kids.slice( count );
					const filled = extra.filter( ( c ) => c.children && c.children.length );
					if ( filled.length && ! window.confirm( __( 'The columns you remove contain content. Move that content into the last remaining column?', 'midground-builder' ) ) ) {
						return doc;
					}
					const last = kids[ count - 1 ];
					for ( const c of extra ) {
						for ( const g of c.children || [] ) {
							content = Ops.moveNode( content, g.id, last.id, null );
						}
						content = Ops.removeNode( content, c.id ).nodes;
					}
				}
			}
			return { ...doc, content };
		}, {} );
	};
	return (
		<Field label={ __( 'Column layout', 'midground-builder' ) } help={ device === 'desktop' ? __( 'Desktop layout also sets the number of columns. On tablet and phone you choose how they stack.', 'midground-builder' ) : __( 'Layout for this screen size only.', 'midground-builder' ) }>
			<div className="mg-colpick" role="radiogroup" aria-label={ __( 'Column layout', 'midground-builder' ) }>
				{ LAYOUTS.map( ( [ layout, parts ] ) => (
					<button key={ layout } type="button" role="radio" aria-checked={ current === layout } className={ current === layout ? 'is-active' : '' } onClick={ () => apply( layout, parts ) } title={ layout }>
						{ parts.map( ( p, i ) => (
							<span key={ i } style={ { flex: p } } />
						) ) }
						<span className="screen-reader-text">{ layout }</span>
					</button>
				) ) }
			</div>
		</Field>
	);
}

/* ---------- Tabs, accordion, grids: add items ---------- */

function AddItem( { node, type, label, over } ) {
	return (
		<Button size="s" icon="plus" onClick={ () => addChild( node, type, over ? over( node ) : {} ) }>
			{ label }
		</Button>
	);
}

export function registerExtensions( ext ) {
	ext.columns = ( { node } ) => <ColumnsExtension node={ node } />;
	ext.tabs = ( { node } ) => <AddItem node={ node } type="tab-panel" label={ __( 'Add tab', 'midground-builder' ) } over={ ( n ) => ( { props: { title: sprintf( /* translators: %d: tab number */ __( 'Tab %d', 'midground-builder' ), ( n.children || [] ).length + 1 ) }, children: [ { type: 'text' } ] } ) } />;
	ext.accordion = ( { node } ) => <AddItem node={ node } type="accordion-item" label={ __( 'Add question', 'midground-builder' ) } over={ () => ( { props: { title: __( 'New question', 'midground-builder' ) }, children: [ { type: 'text' } ] } ) } />;
	ext.grid = ( { node } ) => <AddItem node={ node } type="card" label={ __( 'Add card', 'midground-builder' ) } />;
}

export { Icon };
