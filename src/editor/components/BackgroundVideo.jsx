/**
 * Background video settings (Style → Background): a file from the media
 * library, a link to a video file, or YouTube/Vimeo, with a poster image and
 * what phones get. Stored on the node as `bgVideo`, the same on every screen
 * size (phones follow the "On phones" choice).
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { SegmentedControl, MediaControl, TextControl, RangeControl } from './controls.jsx';
import * as A from '../actions.js';

const cfg = () => window.MidgroundEditorConfig;

export function youtubeOrVimeo( url ) {
	if ( /(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/))[A-Za-z0-9_-]{6,20}/.test( url ) ) {
		return 'youtube';
	}
	if ( /vimeo\.com\/(?:video\/|channels\/[^/]+\/)?\d{5,12}/.test( url ) ) {
		return 'vimeo';
	}
	return null;
}

export function BackgroundVideo( { node } ) {
	const bg = node.bgVideo || null;
	const [ source, setSource ] = useState( bg ? bg.source : '' );
	const [ url, setUrl ] = useState( bg && bg.url ? bg.url : '' );
	useEffect( () => {
		setSource( bg ? bg.source : '' );
		setUrl( bg && bg.url ? bg.url : '' );
	}, [ node.id, bg && bg.source, bg && bg.url ] );

	const save = ( patch ) => {
		const next = { mobile: 'poster', ...( bg || {} ), source, ...patch };
		const complete = next.source === 'file' ? !! next.file : !! next.url;
		A.setNodeField( node.id, 'bgVideo', next.source && complete ? next : undefined );
	};
	const warn = source && ( source === 'youtube' || source === 'vimeo' ) && url && youtubeOrVimeo( url ) !== source;
	const consent = ( cfg().consent || {} ).mode || 'builtin';

	return (
		<div className="mg-bgvideo-control">
			<SegmentedControl
				label={ __( 'Background video', 'midground-builder' ) }
				value={ source }
				options={ [
					{ value: '', label: __( 'None', 'midground-builder' ) },
					{ value: 'file', label: __( 'File', 'midground-builder' ) },
					{ value: 'url', label: __( 'Link', 'midground-builder' ) },
					{ value: 'youtube', label: 'YouTube' },
					{ value: 'vimeo', label: 'Vimeo' },
				] }
				onChange={ ( v ) => {
					setSource( v );
					if ( ! v ) {
						A.setNodeField( node.id, 'bgVideo', undefined, false );
						return;
					}
					const complete = v === 'file' ? !! ( bg && bg.file ) : !! url;
					if ( complete ) {
						save( { source: v } );
					}
				} }
			/>
			{ source === 'file' && (
				<MediaControl
					label={ __( 'Video file', 'midground-builder' ) }
					type="video"
					value={ bg && bg.file }
					onChange={ ( v ) => save( { source: 'file', file: v ? { id: v.id, url: v.url } : undefined } ) }
					help={ __( 'MP4 (H.264) works everywhere. Keep it short and small: 5–15 seconds, under 5 MB, no sound.', 'midground-builder' ) }
				/>
			) }
			{ ( source === 'url' || source === 'youtube' || source === 'vimeo' ) && (
				<TextControl
					label={ source === 'url' ? __( 'Address of an MP4 or WebM file', 'midground-builder' ) : source === 'youtube' ? __( 'YouTube address', 'midground-builder' ) : __( 'Vimeo address', 'midground-builder' ) }
					value={ url }
					placeholder={ source === 'url' ? 'https://…/video.mp4' : source === 'youtube' ? 'https://www.youtube.com/watch?v=…' : 'https://vimeo.com/…' }
					onChange={ ( v ) => {
						setUrl( v );
						const auto = youtubeOrVimeo( v );
						// A YouTube/Vimeo link pasted under another source switches to it.
						save( { source: auto && source !== auto ? auto : source, url: v.trim() || undefined } );
						if ( auto && source !== auto ) {
							setSource( auto );
						}
					} }
					help={ warn ? __( 'This does not look like an address for this service.', 'midground-builder' ) : null }
				/>
			) }
			{ ( source === 'youtube' || source === 'vimeo' ) && (
				<>
					<RangeControl label={ __( 'Start at (seconds)', 'midground-builder' ) } value={ ( bg && bg.start ) || 0 } min={ 0 } max={ 600 } step={ 1 } onChange={ ( v ) => save( { start: v || undefined } ) } />
					<p className="mg-field__help">
						{ consent === 'off'
							? __( 'Loads for every visitor (consent is handled outside Midground, see Midground → Settings).', 'midground-builder' )
							: consent === 'cmp'
							? __( 'Loads when the visitor has accepted marketing cookies in your cookie plugin. Until then the poster image is shown.', 'midground-builder' )
							: __( 'Loads only after the visitor allows videos in a small notice. Until then the poster image is shown.', 'midground-builder' ) }
					</p>
				</>
			) }
			{ source && (
				<>
					<MediaControl
						label={ __( 'Poster image', 'midground-builder' ) }
						value={ bg && bg.poster }
						onChange={ ( v ) => save( { poster: v ? { id: v.id, url: v.url } : undefined } ) }
						help={ __( 'Shown while the video loads, with reduced motion, and where the video does not play.', 'midground-builder' ) }
					/>
					<SegmentedControl
						label={ __( 'On phones', 'midground-builder' ) }
						value={ ( bg && bg.mobile ) || 'poster' }
						options={ [
							{ value: 'video', label: __( 'Video', 'midground-builder' ) },
							{ value: 'poster', label: __( 'Poster', 'midground-builder' ) },
							{ value: 'none', label: __( 'Nothing', 'midground-builder' ) },
						] }
						onChange={ ( v ) => save( { mobile: v } ) }
						help={ __( 'Poster saves data and battery. The overlay color above is drawn on top of the video.', 'midground-builder' ) }
					/>
				</>
			) }
		</div>
	);
}
