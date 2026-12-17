/**
 * REST client (wp.apiFetch adds the wp_rest nonce).
 */
import apiFetch from '@wordpress/api-fetch';

const cfg = () => window.MidgroundEditorConfig;
const ns = () => '/' + cfg().restNamespace;

export const api = {
	// Any route under Midground's namespace (for extensions): api.fetch( { path: '/things' } ).
	fetch: ( opts ) => apiFetch( { ...opts, path: ns() + opts.path } ),
	getDocument: ( id ) => apiFetch( { path: `${ ns() }/documents/${ id }` } ),
	saveDocument: ( id, doc, status, title ) =>
		apiFetch( { path: `${ ns() }/documents/${ id }`, method: 'PUT', data: { doc, status, title } } ),
	autosave: ( id, doc ) => apiFetch( { path: `${ ns() }/documents/${ id }/autosave`, method: 'POST', data: { doc } } ),
	discardAutosave: ( id ) => apiFetch( { path: `${ ns() }/documents/${ id }/autosave`, method: 'DELETE' } ),
	takeLock: ( id ) => apiFetch( { path: `${ ns() }/documents/${ id }/lock`, method: 'POST' } ),
	revisions: ( id ) => apiFetch( { path: `${ ns() }/documents/${ id }/revisions` } ),
	revision: ( id, rev ) => apiFetch( { path: `${ ns() }/documents/${ id }/revisions/${ rev }` } ),
	render: ( post, context, nodes ) => apiFetch( { path: `${ ns() }/render`, method: 'POST', data: { post, context, nodes } } ),
	saveGlobals: ( globals ) => apiFetch( { path: `${ ns() }/globals`, method: 'PUT', data: { globals } } ),
	library: () => apiFetch( { path: `${ ns() }/library` } ),
	template: ( id ) => apiFetch( { path: `${ ns() }/templates/${ id }` } ),
	createSitePart: ( type ) => apiFetch( { path: `${ ns() }/site-parts/${ type }`, method: 'POST' } ),
	fontCatalog: ( { search = '', category = '', page = 1 } ) => apiFetch( { path: `${ ns() }/fonts/catalog?${ new URLSearchParams( { search, category, page: String( page ) } ) }` } ),
	installFont: ( slug, faces ) => apiFetch( { path: `${ ns() }/fonts`, method: 'POST', data: { slug, faces } } ),
	removeFont: ( id ) => apiFetch( { path: `${ ns() }/fonts/${ id }`, method: 'DELETE' } ),
	integrations: () => apiFetch( { path: `${ ns() }/integrations` } ),
	geocode: ( q ) => apiFetch( { path: `${ ns() }/geocode?${ new URLSearchParams( { q } ) }` } ),
	tourDone: () => apiFetch( { path: `${ ns() }/tour`, method: 'POST' } ),
	saveTemplate: ( id, data ) => apiFetch( { path: `${ ns() }/templates/${ id }`, method: 'PUT', data } ),
	importPreview: ( id ) => apiFetch( { path: `${ ns() }/import/${ id }/preview`, method: 'POST' } ),
	restoreOriginal: ( id ) => apiFetch( { path: `${ ns() }/import/${ id }/restore`, method: 'POST' } ),
	searchPosts: ( search, type = 'any' ) =>
		apiFetch( { path: `/wp/v2/search?${ new URLSearchParams( { search, per_page: '12', type: 'post', subtype: type } ) }` } ),
	terms: ( taxonomy, search = '' ) => {
		const base = taxonomy === 'category' ? 'categories' : taxonomy === 'post_tag' ? 'tags' : taxonomy;
		return apiFetch( { path: `/wp/v2/${ base }?${ new URLSearchParams( { search, per_page: '30' } ) }` } );
	},
	taxonomies: () => apiFetch( { path: '/wp/v2/taxonomies' } ),
	postTypes: () => apiFetch( { path: '/wp/v2/types' } ),
	media: ( id ) => apiFetch( { path: `/wp/v2/media/${ id }` } ),
	uploadMedia: ( blob, filename ) => {
		const body = new window.FormData();
		body.append( 'file', blob, filename );
		return apiFetch( { path: '/wp/v2/media', method: 'POST', body } );
	},
};

export function errorMessage( err ) {
	if ( ! err ) {
		return '';
	}
	if ( err.message ) {
		return err.message;
	}
	if ( typeof err === 'string' ) {
		return err;
	}
	return JSON.stringify( err );
}
