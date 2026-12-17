/**
 * Block editor bridge: registers the midground/document block (its saved HTML is
 * the readable snapshot) and offers "Edit with Midground".
 */
import { __ } from '@wordpress/i18n';

( function () {
	const wp = window.wp;
	const cfg = window.MidgroundBlockEditor || {};
	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}
	const { createElement: el, RawHTML } = wp.element;

	wp.blocks.registerBlockType( 'midground/document', {
		apiVersion: 3,
		title: __( 'Midground document', 'midground-builder' ),
		category: 'design',
		icon: 'layout',
		supports: { html: false, inserter: false, reusable: false, multiple: false },
		attributes: {
			id: { type: 'number' },
			hash: { type: 'string' },
			snapshot: { type: 'string', source: 'raw' },
		},
		edit: ( props ) =>
			el(
				'div',
				{ className: 'mg-block-placeholder', style: { border: '1px solid #d9d4ca', borderRadius: 8, padding: 24, background: '#f5f2ec', fontFamily: 'system-ui, sans-serif' } },
				el( 'p', { style: { margin: '0 0 12px', fontWeight: 600 } }, __( 'This content is built with Midground.', 'midground-builder' ) ),
				el( 'p', { style: { margin: '0 0 16px' } }, __( 'Edit it in Midground to keep depth, motion and layout intact. Changes made here are not used by Midground.', 'midground-builder' ) ),
				cfg.editorUrl && el( 'a', { className: 'components-button is-primary', href: cfg.editorUrl }, __( 'Edit with Midground', 'midground-builder' ) ),
				el( 'div', { style: { marginTop: 16, maxHeight: 220, overflow: 'hidden', opacity: 0.6, pointerEvents: 'none' } }, el( RawHTML, null, props.attributes.snapshot || '' ) )
			),
		save: ( props ) => el( RawHTML, null, props.attributes.snapshot || '' ),
	} );

	// A page or section built with Midground inside this content, rendered on the server with its
	// motion and 3D (includes/Frontend/Embed.php). Add-ons can add choices and a link for making more.
	const blockEditor = wp.blockEditor;
	const ui = wp.components;
	if ( blockEditor && blockEditor.useBlockProps && ui && ui.SelectControl ) {
		const choices = cfg.embeds || [];
		const option = ( c ) => ( { value: c.id, label: c.label || c.title } );
		wp.blocks.registerBlockType( 'midground/embed', {
			apiVersion: 3,
			title: __( 'Midground section', 'midground-builder' ),
			description: __( 'A page or section built with Midground, with its motion and 3D.', 'midground-builder' ),
			category: 'design',
			icon: 'layout',
			keywords: [ 'midground', __( 'section', 'midground-builder' ), 'motion', '3d', 'parallax' ],
			supports: { html: false, align: [ 'wide', 'full' ] },
			attributes: { id: { type: 'number', default: 0 } },
			edit: ( props ) => {
				const id = props.attributes.id || 0;
				const chosen = choices.find( ( c ) => c.id === id );
				const options = [ { value: 0, label: __( 'Choose…', 'midground-builder' ) } ].concat( choices.map( option ) );
				return el(
					'div',
					blockEditor.useBlockProps(),
					el(
						ui.Placeholder,
						{
							icon: 'layout',
							label: chosen ? __( 'Midground section', 'midground-builder' ) + ': ' + chosen.title : __( 'Midground section', 'midground-builder' ),
							instructions: chosen
								? __( 'The published page shows it with its motion and 3D.', 'midground-builder' )
								: __( 'Choose a published page or section built with Midground.', 'midground-builder' ),
						},
						el( ui.SelectControl, {
							label: __( 'Section', 'midground-builder' ),
							hideLabelFromVision: true,
							value: id,
							options,
							onChange: ( v ) => props.setAttributes( { id: parseInt( v, 10 ) || 0 } ),
							__nextHasNoMarginBottom: true,
						} ),
						chosen && cfg.editBase && el( ui.Button, { variant: 'secondary', href: cfg.editBase + id }, __( 'Edit in Midground', 'midground-builder' ) ),
						cfg.newLink && el( ui.Button, { variant: 'tertiary', href: cfg.newLink.url }, cfg.newLink.label )
					)
				);
			},
			save: () => null,
		} );
	}

	if ( ! cfg.supported || ! wp.plugins || ! wp.editor ) {
		return;
	}
	const Slot = wp.editor.PluginPostStatusInfo || ( wp.editPost && wp.editPost.PluginPostStatusInfo );
	if ( ! Slot ) {
		return;
	}
	wp.plugins.registerPlugin( 'midground-open', {
		render: () =>
			el(
				Slot,
				null,
				el(
					'a',
					{
						className: 'components-button is-secondary',
						href: cfg.editorUrl,
						style: { width: '100%', justifyContent: 'center' },
						onClick: ( e ) => {
							const dirty = wp.data.select( 'core/editor' ).isEditedPostDirty();
							if ( dirty && ! window.confirm( __( 'You have unsaved changes in the block editor. Leave anyway?', 'midground-builder' ) ) ) {
								e.preventDefault();
							}
						},
					},
					cfg.enabled ? __( 'Edit with Midground', 'midground-builder' ) : __( 'Open in Midground', 'midground-builder' )
				)
			),
	} );
}() );
