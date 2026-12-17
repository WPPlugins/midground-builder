/**
 * Interface primitives. All interactive parts are real buttons/inputs with
 * labels, visible focus and keyboard support.
 */
import { useEffect, useRef, useState, useCallback, createPortal } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Icon } from '../icons.js';

let uid = 0;
export const useId = ( prefix = 'mg' ) => {
	const ref = useRef( null );
	if ( ! ref.current ) {
		ref.current = `${ prefix }-${ ++uid }`;
	}
	return ref.current;
};

export function Button( { variant = 'default', size = 'm', icon, children, className = '', ...rest } ) {
	return (
		<button type="button" className={ `mg-btn mg-btn--${ variant } mg-btn--${ size } ${ className }` } { ...rest }>
			{ icon && <Icon name={ icon } size={ size === 's' ? 14 : 16 } /> }
			{ children && <span>{ children }</span> }
		</button>
	);
}

export function IconButton( { icon, label, pressed, className = '', size = 16, ...rest } ) {
	return (
		<button
			type="button"
			className={ `mg-iconbtn ${ pressed ? 'is-pressed' : '' } ${ className }` }
			aria-label={ label }
			title={ label }
			aria-pressed={ pressed === undefined ? undefined : !! pressed }
			{ ...rest }
		>
			<Icon name={ icon } size={ size } />
		</button>
	);
}

/**
 * Tabs with arrow-key navigation (WAI-ARIA tabs pattern).
 *
 * @param {Object} props tabs [{id,label,icon}], value, onChange, label.
 */
export function Tabs( { tabs, value, onChange, label, className = '' } ) {
	const refs = useRef( {} );
	const onKey = ( e, i ) => {
		let next = null;
		if ( e.key === 'ArrowRight' || e.key === 'ArrowDown' ) {
			next = ( i + 1 ) % tabs.length;
		} else if ( e.key === 'ArrowLeft' || e.key === 'ArrowUp' ) {
			next = ( i - 1 + tabs.length ) % tabs.length;
		} else if ( e.key === 'Home' ) {
			next = 0;
		} else if ( e.key === 'End' ) {
			next = tabs.length - 1;
		}
		if ( next !== null ) {
			e.preventDefault();
			onChange( tabs[ next ].id );
			refs.current[ tabs[ next ].id ]?.focus();
		}
	};
	return (
		<div className={ 'mg-tabs ' + className } role="tablist" aria-label={ label }>
			{ tabs.map( ( t, i ) => (
				<button
					key={ t.id }
					ref={ ( el ) => ( refs.current[ t.id ] = el ) }
					type="button"
					role="tab"
					id={ `mg-tab-${ t.id }` }
					aria-selected={ value === t.id }
					aria-controls={ `mg-tabpanel-${ t.id }` }
					tabIndex={ value === t.id ? 0 : -1 }
					className={ 'mg-tabs__tab' + ( value === t.id ? ' is-active' : '' ) }
					onClick={ () => onChange( t.id ) }
					onKeyDown={ ( e ) => onKey( e, i ) }
				>
					{ t.icon && <Icon name={ t.icon } size={ 15 } /> }
					<span>{ t.label }</span>
					{ t.badge ? <span className="mg-badge">{ t.badge }</span> : null }
				</button>
			) ) }
		</div>
	);
}

export function Section( { title, children, initialOpen = true, actions = null, id } ) {
	const [ open, setOpen ] = useState( initialOpen );
	const bodyId = useId( 'mg-sec' );
	return (
		<section className={ 'mg-section-panel' + ( open ? ' is-open' : '' ) } data-section={ id }>
			<div className="mg-section-panel__head">
				<button type="button" className="mg-section-panel__toggle" aria-expanded={ open } aria-controls={ bodyId } onClick={ () => setOpen( ! open ) }>
					<Icon name={ open ? 'chevron-down' : 'chevron-right' } size={ 14 } />
					<span>{ title }</span>
				</button>
				{ actions }
			</div>
			{ open && (
				<div className="mg-section-panel__body" id={ bodyId }>
					{ children }
				</div>
			) }
		</section>
	);
}

export function Field( { label, help, id, children, inline = false, badge = null, className = '' } ) {
	return (
		<div className={ `mg-field ${ inline ? 'mg-field--inline' : '' } ${ className }` }>
			{ label && (
				<div className="mg-field__label">
					<label htmlFor={ id }>{ label }</label>
					{ badge }
				</div>
			) }
			<div className="mg-field__control">{ children }</div>
			{ help && <p className="mg-field__help">{ help }</p> }
		</div>
	);
}

function focusables( root ) {
	return Array.from( root.querySelectorAll( 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])' ) ).filter( ( el ) => el.offsetParent !== null );
}

/**
 * Modal dialog with focus trap, Escape to close and focus return.
 *
 * @param {Object} props title, onClose, children, actions, size.
 */
export function Dialog( { title, onClose, children, actions, size = 'm', dismissible = true, describedBy } ) {
	const ref = useRef( null );
	const titleId = useId( 'mg-dlg' );
	useEffect( () => {
		const previous = document.activeElement;
		const root = ref.current;
		const first = focusables( root )[ 0 ];
		( first || root ).focus();
		const onKey = ( e ) => {
			if ( e.key === 'Escape' && dismissible ) {
				e.stopPropagation();
				onClose && onClose();
			}
			if ( e.key === 'Tab' ) {
				const list = focusables( root );
				if ( ! list.length ) {
					return;
				}
				const firstEl = list[ 0 ];
				const lastEl = list[ list.length - 1 ];
				if ( e.shiftKey && document.activeElement === firstEl ) {
					e.preventDefault();
					lastEl.focus();
				} else if ( ! e.shiftKey && document.activeElement === lastEl ) {
					e.preventDefault();
					firstEl.focus();
				}
			}
		};
		root.addEventListener( 'keydown', onKey );
		return () => {
			root.removeEventListener( 'keydown', onKey );
			if ( previous && previous.focus ) {
				previous.focus();
			}
		};
	}, [] );
	return createPortal(
		<div className="mg-modal" onMouseDown={ ( e ) => e.target === e.currentTarget && dismissible && onClose && onClose() }>
			<div className={ 'mg-dialog mg-dialog--' + size } role="dialog" aria-modal="true" aria-labelledby={ titleId } aria-describedby={ describedBy } ref={ ref } tabIndex={ -1 }>
				<header className="mg-dialog__head">
					<h2 id={ titleId }>{ title }</h2>
					{ dismissible && <IconButton icon="x" label={ __( 'Close', 'midground-builder' ) } onClick={ onClose } /> }
				</header>
				<div className="mg-dialog__body">{ children }</div>
				{ actions && <footer className="mg-dialog__foot">{ actions }</footer> }
			</div>
		</div>,
		document.body
	);
}

/**
 * Popover anchored to a button; closes on outside click and Escape.
 *
 * @param {Object} props anchor (element), onClose, children, placement.
 */
export function Popover( { anchor, onClose, children, className = '', label } ) {
	const ref = useRef( null );
	const [ pos, setPos ] = useState( { top: 0, left: 0 } );
	const place = useCallback( () => {
		if ( ! anchor || ! ref.current ) {
			return;
		}
		const a = anchor.getBoundingClientRect();
		const p = ref.current.getBoundingClientRect();
		let left = Math.min( window.innerWidth - p.width - 8, Math.max( 8, a.left ) );
		let top = a.bottom + 6;
		if ( top + p.height > window.innerHeight - 8 ) {
			top = Math.max( 8, a.top - p.height - 6 );
		}
		if ( window.innerWidth < 600 ) {
			left = 8;
		}
		setPos( { top, left } );
	}, [ anchor ] );
	useEffect( () => {
		place();
		const onDown = ( e ) => {
			if ( ref.current && ! ref.current.contains( e.target ) && ! ( anchor && anchor.contains( e.target ) ) ) {
				onClose();
			}
		};
		const onKey = ( e ) => {
			if ( e.key === 'Escape' ) {
				e.stopPropagation();
				onClose();
				if ( anchor ) {
					anchor.focus();
				}
			}
		};
		document.addEventListener( 'pointerdown', onDown, true );
		document.addEventListener( 'keydown', onKey, true );
		window.addEventListener( 'resize', place );
		const first = ref.current && focusables( ref.current )[ 0 ];
		if ( first ) {
			first.focus();
		}
		return () => {
			document.removeEventListener( 'pointerdown', onDown, true );
			document.removeEventListener( 'keydown', onKey, true );
			window.removeEventListener( 'resize', place );
		};
	}, [ anchor ] );
	return createPortal(
		<div ref={ ref } className={ 'mg-popover ' + className } style={ { top: pos.top, left: pos.left } } role="dialog" aria-label={ label }>
			{ children }
		</div>,
		document.body
	);
}

/**
 * Dropdown menu button with roving focus.
 *
 * @param {Object} props label, icon, items [{label, icon, onClick, disabled, danger, separator}], text.
 */
export function MenuButton( { label, icon = 'ellipsis', items, text, variant } ) {
	const [ open, setOpen ] = useState( false );
	const btn = useRef( null );
	const menuRef = useRef( null );
	const menuId = useId( 'mg-menu' );
	const onKey = ( e ) => {
		const list = Array.from( menuRef.current.querySelectorAll( '[role="menuitem"]:not([disabled])' ) );
		const i = list.indexOf( document.activeElement );
		if ( e.key === 'ArrowDown' ) {
			e.preventDefault();
			list[ ( i + 1 ) % list.length ]?.focus();
		} else if ( e.key === 'ArrowUp' ) {
			e.preventDefault();
			list[ ( i - 1 + list.length ) % list.length ]?.focus();
		} else if ( e.key === 'Tab' ) {
			setOpen( false );
		}
	};
	return (
		<>
			{ text ? (
				<button ref={ btn } type="button" className={ 'mg-btn mg-btn--' + ( variant || 'default' ) + ' mg-btn--m' } aria-haspopup="menu" aria-expanded={ open } aria-controls={ open ? menuId : undefined } onClick={ () => setOpen( ! open ) }>
					{ icon && <Icon name={ icon } /> }
					<span>{ text }</span>
					<Icon name="chevron-down" size={ 14 } />
				</button>
			) : (
				<button ref={ btn } type="button" className="mg-iconbtn" aria-label={ label } title={ label } aria-haspopup="menu" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
					<Icon name={ icon } />
				</button>
			) }
			{ open && (
				<Popover anchor={ btn.current } onClose={ () => setOpen( false ) } className="mg-menu-pop" label={ label || text }>
					<div role="menu" id={ menuId } ref={ menuRef } onKeyDown={ onKey } className="mg-menu">
						{ items.filter( Boolean ).map( ( item, i ) =>
							item.separator ? (
								<hr key={ i } />
							) : (
								<button
									key={ i }
									type="button"
									role="menuitem"
									className={ 'mg-menu__item' + ( item.danger ? ' is-danger' : '' ) }
									disabled={ item.disabled }
									onClick={ () => {
										setOpen( false );
										item.onClick();
									} }
								>
									{ item.icon && <Icon name={ item.icon } /> }
									<span>{ item.label }</span>
									{ item.shortcut && <kbd>{ item.shortcut }</kbd> }
								</button>
							)
						) }
					</div>
				</Popover>
			) }
		</>
	);
}

export function Notices( { notices, onDismiss } ) {
	return (
		<div className="mg-notices" aria-live="polite">
			{ ( notices || [] ).map( ( n ) => (
				<div key={ n.id } className={ 'mg-notice mg-notice--' + n.type } role={ n.type === 'error' ? 'alert' : 'status' }>
					<span>{ n.message }</span>
					{ n.action && (
						<button type="button" className="mg-notice__action" onClick={ n.action.onClick }>
							{ n.action.label }
						</button>
					) }
					<IconButton icon="x" label={ __( 'Dismiss', 'midground-builder' ) } onClick={ () => onDismiss( n.id ) } size={ 14 } />
				</div>
			) ) }
		</div>
	);
}

export function EmptyState( { icon, title, children } ) {
	return (
		<div className="mg-empty">
			{ icon && <Icon name={ icon } size={ 28 } /> }
			{ title && <p className="mg-empty__title">{ title }</p> }
			{ children && <div className="mg-empty__body">{ children }</div> }
		</div>
	);
}

export function SearchInput( { value, onChange, label, placeholder, autoFocus } ) {
	const id = useId( 'mg-search' );
	return (
		<div className="mg-search">
			<label htmlFor={ id } className="screen-reader-text">
				{ label }
			</label>
			<Icon name="search" size={ 15 } />
			<input id={ id } type="search" value={ value } placeholder={ placeholder || label } onChange={ ( e ) => onChange( e.target.value ) } autoFocus={ autoFocus } />
		</div>
	);
}
