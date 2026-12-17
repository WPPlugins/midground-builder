<?php
/**
 * Navigation and interaction: tabs, accordion, menu, breadcrumbs, search.
 *
 * @package Midground
 */

use Midground\Media\Icons;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$box = array( 'layout', 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' );

return array(
	array(
		'type'        => 'tabs',
		'label'       => __( 'Tabs', 'midground-builder' ),
		'category'    => 'navigate',
		'icon'        => 'panels-top-left',
		'keywords'    => array( 'tabbed', 'switch', 'faner' ),
		'description' => __( 'Content in tabs. Without JavaScript all panels are shown one after another.', 'midground-builder' ),
		'children'    => array( 'tab-panel' ),
		'script'      => true,
		'style'       => $box,
		'props'       => array(
			'look' => array(
				'type'    => 'segmented',
				'label'   => __( 'Look', 'midground-builder' ),
				'options' => array(
					'line'  => __( 'Underline', 'midground-builder' ),
					'pills' => __( 'Pills', 'midground-builder' ),
				),
				'default' => 'line',
			),
		),
		'preset'      => array(
			'children' => array(
				array(
					'type'     => 'tab-panel',
					'props'    => array( 'title' => __( 'Overview', 'midground-builder' ) ),
					'children' => array( array( 'type' => 'text' ) ),
				),
				array(
					'type'     => 'tab-panel',
					'props'    => array( 'title' => __( 'Details', 'midground-builder' ) ),
					'children' => array( array( 'type' => 'text' ) ),
				),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$tabs   = '';
			$panels = '';
			$i      = 0;
			foreach ( $node['children'] ?? array() as $child ) {
				if ( 'tab-panel' !== $child['type'] || ! empty( $child['hidden'] ) ) {
					if ( ! empty( $child['hidden'] ) ) {
						$panels .= $r->render_node( $child, $ctx );
					}
					continue;
				}
				$tid   = 'mg-tab-' . $node['id'] . '-' . $i;
				$pid   = 'mg-panel-' . $child['id'];
				$title = wp_strip_all_tags( (string) ( $child['props']['title'] ?? '' ) );
				$tabs .= '<button type="button" role="tab" id="' . esc_attr( $tid ) . '" aria-controls="' . esc_attr( $pid ) . '" aria-selected="' . ( 0 === $i ? 'true' : 'false' ) . '" tabindex="' . ( 0 === $i ? '0' : '-1' ) . '" class="mg-tabs__tab">' . esc_html( $title ) . '</button>';
				$ctx->ancestors[] = 'tabs';
				$panels          .= $r->render_node( $child + array( '_tab' => $tid ), $ctx );
				array_pop( $ctx->ancestors );
				++$i;
			}
			$ctx->need( 'tabs' );
			$list = '<div class="mg-tabs__list" role="tablist">' . $tabs . '</div>';
			return $r->wrap(
				$node,
				$ctx,
				$list . '<div class="mg-tabs__panels"' . Renderer::attrs( $r->slot_attr( $ctx, $node ) ) . '>' . $panels . '</div>',
				array(
					'class' => 'mg-tabs--' . $props['look'],
					'slot'  => false,
					'attrs' => array( 'data-mg-tabs' => '1' ),
				)
			);
		},
	),

	array(
		'type'     => 'tab-panel',
		'label'    => __( 'Tab', 'midground-builder' ),
		'category' => 'navigate',
		'icon'     => 'panel-top',
		'parent'   => array( 'tabs' ),
		'hidden'   => true,
		'children' => true,
		'style'    => $box,
		'props'    => array(
			'title' => array(
				'type'    => 'text',
				'label'   => __( 'Tab title', 'midground-builder' ),
				'default' => __( 'Tab', 'midground-builder' ),
			),
		),
		'render'   => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$attrs = array(
				'role' => 'tabpanel',
				'id'   => 'mg-panel-' . $node['id'],
			);
			if ( ! empty( $node['_tab'] ) ) {
				$attrs['aria-labelledby'] = $node['_tab'];
				$attrs['tabindex']        = '0';
			}
			$heading = '<h3 class="mg-tabs__fallback-title">' . esc_html( (string) $props['title'] ) . '</h3>';
			return $r->wrap( $node, $ctx, $heading . $r->children( $node, $ctx ), array( 'attrs' => $attrs, 'class' => 'mg-tabs__panel' ) );
		},
	),

	array(
		'type'        => 'accordion',
		'label'       => __( 'Accordion', 'midground-builder' ),
		'category'    => 'navigate',
		'icon'        => 'chevrons-up-down',
		'keywords'    => array( 'faq', 'collapse', 'details', 'spørsmål' ),
		'description' => __( 'Expandable questions and answers (native details/summary).', 'midground-builder' ),
		'children'    => array( 'accordion-item' ),
		'style'       => $box,
		'props'       => array(
			'single' => array(
				'type'    => 'toggle',
				'label'   => __( 'Only one open at a time', 'midground-builder' ),
				'default' => false,
			),
			'faq'    => array(
				'type'    => 'toggle',
				'label'   => __( 'Mark up as FAQ for search engines', 'midground-builder' ),
				'default' => false,
			),
		),
		'preset'      => array(
			'children' => array(
				array(
					'type'     => 'accordion-item',
					'props'    => array( 'title' => __( 'How long does a project take?', 'midground-builder' ) ),
					'children' => array( array( 'type' => 'text' ) ),
				),
				array(
					'type'     => 'accordion-item',
					'props'    => array( 'title' => __( 'What does it cost?', 'midground-builder' ) ),
					'children' => array( array( 'type' => 'text' ) ),
				),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$group                = ! empty( $props['single'] ) ? 'mg-acc-' . $node['id'] : '';
			$html                 = '';
			$ctx->ancestors[]     = 'accordion';
			foreach ( $node['children'] ?? array() as $child ) {
				$html .= $r->render_node( $child + array( '_group' => $group ), $ctx );
			}
			array_pop( $ctx->ancestors );
			if ( ! empty( $props['faq'] ) && ! $ctx->is_editor() ) {
				$entities = array();
				foreach ( $node['children'] ?? array() as $child ) {
					if ( 'accordion-item' !== $child['type'] || ! empty( $child['hidden'] ) ) {
						continue;
					}
					$answer = wp_strip_all_tags( $r->children( $child, $ctx ) );
					$entities[] = array(
						'@type'          => 'Question',
						'name'           => wp_strip_all_tags( (string) ( $child['props']['title'] ?? '' ) ),
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => trim( preg_replace( '/\s+/', ' ', $answer ) ),
						),
					);
				}
				if ( $entities ) {
					$r->schema(
						$ctx,
						array(
							'@context'   => 'https://schema.org',
							'@type'      => 'FAQPage',
							'mainEntity' => $entities,
						)
					);
				}
			}
			return $r->wrap( $node, $ctx, $html );
		},
	),

	array(
		'type'     => 'accordion-item',
		'label'    => __( 'Accordion item', 'midground-builder' ),
		'category' => 'navigate',
		'icon'     => 'chevron-down',
		'parent'   => array( 'accordion' ),
		'hidden'   => true,
		'children' => true,
		'tag'      => 'details',
		'style'    => $box,
		'props'    => array(
			'title' => array(
				'type'    => 'text',
				'label'   => __( 'Question or title', 'midground-builder' ),
				'default' => __( 'Question', 'midground-builder' ),
			),
			'open'  => array(
				'type'    => 'toggle',
				'label'   => __( 'Open by default', 'midground-builder' ),
				'default' => false,
			),
		),
		'render'   => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$attrs = array();
			if ( ! empty( $node['_group'] ) ) {
				$attrs['name'] = $node['_group'];
			}
			if ( ! empty( $props['open'] ) || $ctx->is_editor() ) {
				$attrs['open'] = true;
			}
			$summary = '<summary class="mg-acc__summary"><span>' . esc_html( (string) $props['title'] ) . '</span>' . Icons::svg( 'chevron-down', 'mg-acc__chev' ) . '</summary>';
			$body    = '<div class="mg-acc__body"' . Renderer::attrs( $r->slot_attr( $ctx, $node ) ) . '>' . $r->children( $node, $ctx ) . '</div>';
			return $r->wrap(
				$node,
				$ctx,
				$summary . $body,
				array(
					'tag'   => 'details',
					'attrs' => $attrs,
					'slot'  => false,
				)
			);
		},
	),

	array(
		'type'        => 'menu',
		'label'       => __( 'Menu', 'midground-builder' ),
		'category'    => 'navigate',
		'icon'        => 'menu',
		'keywords'    => array( 'navigation', 'nav', 'links', 'meny' ),
		'description' => __( 'A WordPress menu. Collapses to a button on small screens.', 'midground-builder' ),
		'script'      => true,
		'style'       => array( 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance', 'hover' ),
		'style_vars'  => array(
			'menuGap' => array(
				'group'  => 'layout',
				'kind'   => 'length',
				'noAuto' => true,
				'label'  => __( 'Space between links', 'midground-builder' ),
				'var'    => '--mg-menu-gap',
			),
		),
		'props'       => array(
			'menu'      => array(
				'type'  => 'menu',
				'label' => __( 'Menu', 'midground-builder' ),
			),
			'label'     => array(
				'type'    => 'text',
				'label'   => __( 'Navigation name', 'midground-builder' ),
				'default' => __( 'Main', 'midground-builder' ),
				'help'    => __( 'Read by screen readers, e.g. “Main” or “Footer”.', 'midground-builder' ),
			),
			'direction' => array(
				'type'    => 'segmented',
				'label'   => __( 'Direction', 'midground-builder' ),
				'options' => array(
					'row'    => __( 'Row', 'midground-builder' ),
					'column' => __( 'Column', 'midground-builder' ),
				),
				'default' => 'row',
			),
			'collapse'  => array(
				'type'    => 'select',
				'label'   => __( 'Show as a menu button', 'midground-builder' ),
				'options' => array(
					'mobile' => __( 'On phones', 'midground-builder' ),
					'tablet' => __( 'On phones and tablets', 'midground-builder' ),
					'never'  => __( 'Never', 'midground-builder' ),
				),
				'default' => 'tablet',
			),
			'depth'     => array(
				'type'    => 'segmented',
				'label'   => __( 'Levels', 'midground-builder' ),
				'options' => array(
					'1' => '1',
					'2' => '2',
				),
				'default' => '2',
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$menu_id = (int) ( $props['menu'] ?? 0 );
			$args    = array(
				'container'   => false,
				'echo'        => false,
				'menu_class'  => 'mg-menu__list',
				'menu_id'     => 'mg-menu-' . $node['id'],
				'depth'       => (int) $props['depth'],
				'fallback_cb' => false,
			);
			if ( $menu_id ) {
				$args['menu'] = $menu_id;
			} else {
				$args['theme_location'] = 'primary';
			}
			// Links to a part of a page (#anchor) are jumps, not the current page.
			$not_current = static function ( $items ) {
				foreach ( (array) $items as $item ) {
					if ( str_contains( (string) $item->url, '#' ) ) {
						$item->current = false;
						$item->classes = array_diff( (array) $item->classes, array( 'current-menu-item', 'current_page_item' ) );
					}
				}
				return $items;
			};
			add_filter( 'wp_nav_menu_objects', $not_current );
			$list = wp_nav_menu( $args );
			remove_filter( 'wp_nav_menu_objects', $not_current );
			if ( ! $list ) {
				return $ctx->is_editor() ? $r->editor_notice( $node, __( 'Choose a menu (Appearance → Menus).', 'midground-builder' ) ) : '';
			}
			// Add submenu toggles for touch and keyboard users.
			$list = preg_replace(
				'#(<li[^>]*menu-item-has-children[^>]*>\s*<a[^>]*>.*?</a>)#s',
				'$1<button type="button" class="mg-menu__sub-toggle" aria-expanded="false"><span class="screen-reader-text">' . esc_html__( 'Show submenu', 'midground-builder' ) . '</span>' . Icons::svg( 'chevron-down' ) . '</button>',
				$list
			);
			$ctx->need( 'menu' );
			$toggle = '';
			if ( 'never' !== $props['collapse'] ) {
				$toggle = '<button type="button" class="mg-menu__toggle" aria-expanded="false" aria-controls="mg-menu-' . esc_attr( $node['id'] ) . '">'
					. '<span class="mg-menu__bars" aria-hidden="true"><i></i><i></i><i></i></span><span class="mg-menu__toggle-label">' . esc_html__( 'Menu', 'midground-builder' ) . '</span></button>';
			}
			return $r->wrap(
				$node,
				$ctx,
				$toggle . $list,
				array(
					'tag'   => 'nav',
					'class' => 'mg-menu--' . $props['direction'] . ' mg-menu--collapse-' . $props['collapse'],
					'attrs' => array(
						'aria-label'   => (string) $props['label'],
						'data-mg-menu' => '1',
					),
				)
			);
		},
	),

	array(
		'type'        => 'breadcrumbs',
		'label'       => __( 'Breadcrumbs', 'midground-builder' ),
		'category'    => 'navigate',
		'icon'        => 'chevron-right',
		'keywords'    => array( 'path', 'trail', 'brødsmuler' ),
		'description' => __( 'Where the visitor is on the site, with schema.org markup.', 'midground-builder' ),
		'dynamic'     => true,
		'style'       => array( 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(
			'home'      => array(
				'type'    => 'text',
				'label'   => __( 'Home label', 'midground-builder' ),
				'default' => __( 'Home', 'midground-builder' ),
			),
			'separator' => array(
				'type'    => 'select',
				'label'   => __( 'Separator', 'midground-builder' ),
				'options' => array(
					'/'  => '/',
					'›'  => '›',
					'→'  => '→',
					'·'  => '·',
				),
				'default' => '/',
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$trail = \Midground\Render\Breadcrumbs::trail( $ctx, (string) $props['home'] );
			if ( count( $trail ) < 2 && ! $ctx->is_editor() ) {
				return '';
			}
			$items = '';
			$ld    = array();
			$last  = count( $trail ) - 1;
			foreach ( $trail as $i => $crumb ) {
				$sep    = $i < $last ? '<span class="mg-crumbs__sep" aria-hidden="true">' . esc_html( (string) $props['separator'] ) . '</span>' : '';
				$label  = esc_html( $crumb['label'] );
				$inner  = ( $i < $last && ! empty( $crumb['url'] ) ) ? '<a href="' . esc_url( $crumb['url'] ) . '">' . $label . '</a>' : '<span aria-current="page">' . $label . '</span>';
				$items .= '<li>' . $inner . $sep . '</li>';
				$ld[]   = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => $crumb['label'],
				) + ( ! empty( $crumb['url'] ) ? array( 'item' => $crumb['url'] ) : array() );
			}
			$r->schema(
				$ctx,
				array(
					'@context'        => 'https://schema.org',
					'@type'           => 'BreadcrumbList',
					'itemListElement' => $ld,
				)
			);
			return $r->wrap(
				$node,
				$ctx,
				'<ol class="mg-crumbs__list">' . $items . '</ol>',
				array(
					'tag'   => 'nav',
					'attrs' => array( 'aria-label' => __( 'Breadcrumbs', 'midground-builder' ) ),
				)
			);
		},
	),

	array(
		'type'        => 'search',
		'label'       => __( 'Search', 'midground-builder' ),
		'category'    => 'navigate',
		'icon'        => 'search',
		'keywords'    => array( 'find', 'form', 'søk' ),
		'description' => __( 'Site search form (can search products only).', 'midground-builder' ),
		'style'       => array( 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(
			'placeholder' => array(
				'type'    => 'text',
				'label'   => __( 'Placeholder', 'midground-builder' ),
				'default' => __( 'Search…', 'midground-builder' ),
			),
			'button'      => array(
				'type'    => 'text',
				'label'   => __( 'Button text', 'midground-builder' ),
				'default' => __( 'Search', 'midground-builder' ),
			),
			'iconOnly'    => array(
				'type'    => 'toggle',
				'label'   => __( 'Icon button', 'midground-builder' ),
				'default' => false,
			),
			'scope'       => array(
				'type'    => 'segmented',
				'label'   => __( 'Search in', 'midground-builder' ),
				'options' => array(
					'all'      => __( 'Everything', 'midground-builder' ),
					'product'  => __( 'Products', 'midground-builder' ),
				),
				'default' => 'all',
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$id     = 'mg-s-' . $node['id'];
			$label  = (string) $props['button'];
			$button = ! empty( $props['iconOnly'] )
				? '<button type="submit" class="mg-search__btn is-icon"><span class="screen-reader-text">' . esc_html( $label ) . '</span>' . Icons::svg( 'search' ) . '</button>'
				: '<button type="submit" class="mg-search__btn">' . esc_html( $label ) . '</button>';
			$scope  = ( 'product' === $props['scope'] && class_exists( 'WooCommerce' ) ) ? '<input type="hidden" name="post_type" value="product">' : '';
			$form   = '<form role="search" method="get" class="mg-search__form" action="' . esc_url( home_url( '/' ) ) . '">'
				. '<label for="' . esc_attr( $id ) . '" class="screen-reader-text">' . esc_html__( 'Search for:', 'midground-builder' ) . '</label>'
				. '<input id="' . esc_attr( $id ) . '" type="search" name="s" class="mg-search__input" placeholder="' . esc_attr( (string) $props['placeholder'] ) . '" value="' . esc_attr( get_search_query() ) . '">'
				. $scope . $button . '</form>';
			return $r->wrap( $node, $ctx, $form );
		},
	),
);
