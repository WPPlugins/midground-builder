/**
 * Site panel: the header and footer shown around every page, the other
 * templates, menus and site identity – everything outside the page itself.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useStore } from '../store.js';
import { Button } from './ui.jsx';
import { Icon } from '../icons.js';
import * as A from '../actions.js';

const cfg = () => window.MidgroundEditorConfig;

function PartRow( { type, label, part, help } ) {
	const current = useStore( ( s ) => s.post.id );
	const editing = part && part.id === current;
	return (
		<li className={ 'mg-site__part' + ( editing ? ' is-current' : '' ) }>
			<span className="mg-site__icon" aria-hidden="true">
				<Icon name={ type === 'header' ? 'panel-top' : 'panel-bottom' } size={ 18 } />
			</span>
			<span className="mg-site__text">
				<strong>{ label }</strong>
				<span className="mg-muted">{ editing ? __( 'You are editing it now', 'midground-builder' ) : part ? ( part.status === 'publish' ? help : __( 'Draft – not shown on the site yet', 'midground-builder' ) ) : __( 'The theme shows its own until you create one', 'midground-builder' ) }</span>
			</span>
			{ ! editing && (
				<Button size="s" variant={ part ? 'default' : 'primary' } onClick={ () => A.openSitePart( type ) }>
					{ part
						? sprintf( /* translators: %s: Header or Footer */ __( 'Edit %s', 'midground-builder' ), label.toLowerCase() )
						: sprintf( /* translators: %s: Header or Footer */ __( 'Create %s', 'midground-builder' ), label.toLowerCase() ) }
				</Button>
			) }
		</li>
	);
}

export function SitePanel() {
	const site = useStore( ( s ) => s.site ) || cfg().site;
	const current = useStore( ( s ) => s.post.id );
	const back = A.returnTarget();
	if ( ! site ) {
		return <p className="mg-muted">{ __( 'Only administrators can change the header, footer and templates.', 'midground-builder' ) }</p>;
	}
	const others = site.templates.filter( ( t ) => t.id !== site.parts.header?.id && t.id !== site.parts.footer?.id );
	return (
		<div className="mg-site">
			{ back && back.id !== current && (
				<Button size="s" icon="arrow-left" className="mg-site__back" onClick={ () => A.openInEditor( back.url ) }>
					{ sprintf( /* translators: %s: page title */ __( 'Back to “%s”', 'midground-builder' ), back.title || __( '(no title)', 'midground-builder' ) ) }
				</Button>
			) }
			{ site.supported ? (
				<>
					<p className="mg-field__help">{ __( 'The header and footer are shown around every page. Tip: click them on the page to edit them.', 'midground-builder' ) }</p>
					<ul className="mg-site__parts">
						<PartRow type="header" label={ __( 'Header', 'midground-builder' ) } part={ site.parts.header } help={ __( 'Logo, menu and cart at the top', 'midground-builder' ) } />
						<PartRow type="footer" label={ __( 'Footer', 'midground-builder' ) } part={ site.parts.footer } help={ __( 'Links, contact and copyright at the bottom', 'midground-builder' ) } />
					</ul>
				</>
			) : (
				<p className="mg-warning">{ __( 'The active theme does not show Midground headers and footers. Use the Midground theme, or a theme that supports Midground, to design them here.', 'midground-builder' ) }</p>
			) }

			<h3 className="mg-site__title">{ __( 'Templates', 'midground-builder' ) }</h3>
			<p className="mg-field__help">{ __( 'Layouts for posts, archives, search results, 404 and products. The content comes from each post.', 'midground-builder' ) }</p>
			{ others.length ? (
				<ul className="mg-site__list">
					{ others.map( ( t ) => (
						<li key={ t.id } className={ t.id === current ? 'is-current' : '' }>
							<button type="button" className="mg-site__link" onClick={ () => A.openInEditor( t.url ) } disabled={ t.id === current } aria-current={ t.id === current ? 'page' : undefined }>
								<span>{ t.title }</span>
								<span className="mg-muted">
									{ t.typeLabel }
									{ t.status !== 'publish' ? ' · ' + __( 'Draft', 'midground-builder' ) : '' }
								</span>
							</button>
						</li>
					) ) }
				</ul>
			) : (
				<p className="mg-muted">{ __( 'No other templates yet. The theme lays out posts and archives.', 'midground-builder' ) }</p>
			) }
			<p className="mg-site__links">
				<a href={ site.templatesUrl }>{ __( 'All templates and display rules', 'midground-builder' ) }</a>
			</p>

			<h3 className="mg-site__title">{ __( 'Menus and site identity', 'midground-builder' ) }</h3>
			<p className="mg-site__links">
				<a href={ site.menusUrl }>{ __( 'Menus', 'midground-builder' ) }</a>
				<a href={ site.identityUrl }>{ __( 'Site title, tagline and logo', 'midground-builder' ) }</a>
				<button type="button" className="mg-link-btn" onClick={ () => window.MidgroundEditor.store.set( { leftTab: 'design' } ) }>
					{ __( 'Colors, fonts and spacing (Design)', 'midground-builder' ) }
				</button>
			</p>
		</div>
	);
}
