/**
 * Convert existing block/classic content into Midground elements, with a
 * report and a preview on the canvas before anything is saved.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import { Dialog, Button } from './ui.jsx';
import { api, errorMessage } from '../api.js';
import * as A from '../actions.js';

export function ImportDialog( { onClose } ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	const store = window.MidgroundEditor.store;
	useEffect( () => {
		api.importPreview( store.get().post.id ).then( setData ).catch( ( e ) => setError( errorMessage( e ) ) );
	}, [] );
	const apply = () => {
		const hadContent = store.get().doc.content.length > 0;
		store.change( ( doc ) => ( { ...doc, content: data.doc.content } ), { selection: [] } );
		store.set( { importBanner: { report: data.report, replaced: hadContent } } );
		A.notify( __( 'Converted content is shown on the canvas. Nothing is saved yet.', 'midground-builder' ), 'success' );
		onClose();
	};
	const report = data && data.report;
	return (
		<Dialog
			title={ __( 'Convert existing content', 'midground-builder' ) }
			onClose={ onClose }
			size="l"
			actions={
				<>
					<Button onClick={ onClose }>{ __( 'Cancel', 'midground-builder' ) }</Button>
					<Button variant="primary" disabled={ ! data || ! data.doc.content.length } onClick={ apply }>
						{ __( 'Show the converted page', 'midground-builder' ) }
					</Button>
				</>
			}
		>
			{ ! data && ! error && <p role="status">{ __( 'Reading the content…', 'midground-builder' ) }</p> }
			{ error && <p className="mg-warning">{ error }</p> }
			{ report && (
				<div className="mg-import-report">
					<p>
						{ report.source === 'blocks' ? __( 'The page uses the block editor.', 'midground-builder' ) : __( 'The page uses classic (HTML) content.', 'midground-builder' ) }{ ' ' }
						{ __( 'The original content is stored when you first save, and can be restored under Page → Original content.', 'midground-builder' ) }
					</p>
					<h3>{ __( 'Becomes editable elements', 'midground-builder' ) }</h3>
					{ report.converted.length ? (
						<ul className="mg-report-list">
							{ report.converted.map( ( c ) => (
								<li key={ c.label }>
									<span>{ c.label }</span> <strong>{ c.count }</strong>
								</li>
							) ) }
						</ul>
					) : (
						<p className="mg-muted">{ __( 'Nothing could be converted.', 'midground-builder' ) }</p>
					) }
					<h3>{ __( 'Kept exactly as before', 'midground-builder' ) }</h3>
					{ report.kept.length ? (
						<>
							<ul className="mg-report-list">
								{ report.kept.map( ( k ) => (
									<li key={ k.label }>
										<span>{ k.label }</span> <strong>{ k.count }</strong>
									</li>
								) ) }
							</ul>
							<p className="mg-field__help">{ __( 'These are shown by WordPress as before inside a “Kept content” element. You can move and style that element, but edit its inside in the block editor or replace it with Midground elements.', 'midground-builder' ) }</p>
						</>
					) : (
						<p className="mg-muted">{ __( 'Nothing — everything became editable.', 'midground-builder' ) }</p>
					) }
					{ report.warnings && report.warnings.length > 0 && (
						<ul className="mg-warning">
							{ report.warnings.map( ( w, i ) => (
								<li key={ i }>{ w }</li>
							) ) }
						</ul>
					) }
					{ store.get().doc.content.length > 0 && <p className="mg-warning">{ __( 'The current Midground content in the editor will be replaced by the converted content. Undo brings it back.', 'midground-builder' ) }</p> }
				</div>
			) }
		</Dialog>
	);
}
