<?php
/**
 * Admin integration: menu, list row actions, toolbar links, block editor bridge.
 *
 * @package Midground
 */

namespace Midground\Admin;

use Midground\Frontend\Frontend;
use Midground\Plugin;
use Midground\Templates\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Admin service.
 */
final class Admin {

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( 'admin_init', array( Keys::class, 'register' ) );
		add_filter( 'page_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( 'display_post_states', array( $this, 'post_states' ), 10, 2 );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 81 );
		add_action( 'admin_post_midground_new', array( $this, 'handle_new' ) );
		add_action( 'admin_post_midground_create_part', array( $this, 'handle_create_part' ) );
		add_action( 'admin_post_midground_restore', array( $this, 'handle_restore' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'block_editor_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MIDGROUND_FILE ), array( $this, 'plugin_links' ) );
	}

	/**
	 * Midground's own post types (templates, and those an add-on registers), not site content.
	 */
	public static function internal_types(): array {
		/**
		 * Filter Midground's own post types.
		 *
		 * @param string[] $types Post types.
		 */
		return array_values( array_unique( (array) apply_filters( 'midground/internal_types', array( Templates::POST_TYPE ) ) ) );
	}

	/**
	 * Post types that can be built with Midground.
	 */
	public function supported_types(): array {
		$types = array_merge( Settings::get()['post_types'], self::internal_types() );
		/**
		 * Filter post types editable with Midground.
		 *
		 * @param string[] $types Post types.
		 */
		return array_values( array_unique( (array) apply_filters( 'midground/post_types', $types ) ) );
	}

	/**
	 * Whether a post type is supported.
	 *
	 * @param string $type Post type.
	 */
	public function is_supported_type( string $type ): bool {
		return in_array( $type, $this->supported_types(), true );
	}

	/**
	 * Editor URL for a post.
	 *
	 * @param int $post_id Post.
	 */
	public static function editor_url( int $post_id ): string {
		return add_query_arg(
			array(
				'page' => 'midground-editor',
				'post' => $post_id,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Admin menu.
	 */
	public function menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="black"><rect x="2" y="4" width="5" height="13"/><rect x="8" y="2.5" width="5" height="13" opacity=".72"/><rect x="14" y="1" width="4" height="13" opacity=".45"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		add_menu_page( __( 'Midground', 'midground-builder' ), __( 'Midground', 'midground-builder' ), 'edit_posts', 'midground', array( $this, 'render_home' ), $icon, 59 );
		add_submenu_page( 'midground', __( 'Start', 'midground-builder' ), __( 'Start', 'midground-builder' ), 'edit_posts', 'midground', array( $this, 'render_home' ) );
		if ( Templates::parts_supported() ) {
			// Straight to the header and footer, from the Midground menu and from Appearance.
			foreach ( Templates::part_types() as $type => $label ) {
				$hooks = array(
					add_submenu_page( 'midground', $label, $label, 'edit_theme_options', 'midground-' . $type, array( $this, 'render_part_page' ) ),
					add_theme_page( $label, $label, 'edit_theme_options', 'midground-site-' . $type, array( $this, 'render_part_page' ) ),
				);
				foreach ( array_filter( $hooks ) as $hook ) {
					add_action( 'load-' . $hook, array( $this, 'open_part' ) );
				}
			}
		}
		add_submenu_page( 'midground', __( 'Templates', 'midground-builder' ), __( 'Templates', 'midground-builder' ), 'edit_theme_options', 'edit.php?post_type=' . Templates::POST_TYPE );
		/**
		 * Add-ons add their pages to the Midground menu here (before Settings).
		 */
		do_action( 'midground/admin_menu' );
		add_submenu_page( 'midground', __( 'Settings', 'midground-builder' ), __( 'Settings', 'midground-builder' ), 'manage_options', 'midground-settings', array( Settings::class, 'render_page' ) );
		// The editor itself: reachable by URL, not listed in the menu.
		$hook = add_submenu_page( 'options.php', __( 'Midground editor', 'midground-builder' ), '', 'edit_posts', 'midground-editor', '__return_null' );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( Plugin::get( 'editor' ), 'load' ) );
		}
	}

	/**
	 * Start screen.
	 */
	public function render_home(): void {
		$new_page = wp_nonce_url( admin_url( 'admin-post.php?action=midground_new&post_type=page' ), 'midground_new' );
		$recent   = get_posts(
			array(
				'post_type'      => $this->supported_types(),
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'meta_key'       => '_midground_enabled', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'posts_per_page' => 12,
				'orderby'        => 'modified',
			)
		);
		?>
		<div class="wrap mg-admin mg-home">
			<h1 class="mg-home__title"><?php esc_html_e( 'Midground', 'midground-builder' ); ?></h1>
			<p class="mg-home__lead"><?php esc_html_e( 'Build pages, headers, footers and templates visually. Give layers depth, add scroll-driven motion and show 3D models.', 'midground-builder' ); ?></p>
			<p>
				<a class="button button-primary button-hero" href="<?php echo esc_url( $new_page ); ?>"><?php esc_html_e( 'New page with Midground', 'midground-builder' ); ?></a>
				<a class="button button-hero" href="<?php echo esc_url( admin_url( 'edit.php?post_type=midground_template' ) ); ?>"><?php esc_html_e( 'Templates', 'midground-builder' ); ?></a>
				<?php if ( current_user_can( 'manage_options' ) && class_exists( 'Midground_Demo' ) ) : ?>
					<a class="button button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=midground-demo' ) ); ?>"><?php esc_html_e( 'Starter sites', 'midground-builder' ); ?></a>
				<?php endif; ?>
			</p>
			<h2><?php esc_html_e( 'Recently edited with Midground', 'midground-builder' ); ?></h2>
			<?php if ( $recent ) : ?>
				<ul class="mg-home__list">
					<?php foreach ( $recent as $p ) : ?>
						<li>
							<a href="<?php echo esc_url( self::editor_url( $p->ID ) ); ?>"><?php echo esc_html( get_the_title( $p ) ? get_the_title( $p ) : __( '(no title)', 'midground-builder' ) ); ?></a>
							<span class="mg-home__meta"><?php echo esc_html( get_post_type_object( $p->post_type )->labels->singular_name . ' · ' . get_post_status_object( $p->post_status )->label ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'Nothing yet. Open any page from the Pages list with “Edit with Midground”, or start a new one.', 'midground-builder' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Row actions in post lists.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Post.
	 */
	public function row_actions( $actions, $post ): array {
		$actions = (array) $actions;
		if ( ! $post instanceof \WP_Post || ! $this->is_supported_type( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) || 'trash' === $post->post_status ) {
			return $actions;
		}
		$label = Plugin::storage()->is_enabled( $post->ID ) ? __( 'Edit with Midground', 'midground-builder' ) : __( 'Open in Midground', 'midground-builder' );
		$new   = array( 'midground' => '<a href="' . esc_url( self::editor_url( $post->ID ) ) . '">' . esc_html( $label ) . '</a>' );
		// Place after "Edit".
		$pos = array_search( 'edit', array_keys( $actions ), true );
		if ( false === $pos ) {
			return $new + $actions;
		}
		return array_slice( $actions, 0, $pos + 1, true ) + $new + array_slice( $actions, $pos + 1, null, true );
	}

	/**
	 * "Midground" post state.
	 *
	 * @param array    $states States.
	 * @param \WP_Post $post   Post.
	 */
	public function post_states( $states, $post ): array {
		$states = (array) $states;
		if ( $post instanceof \WP_Post && Plugin::storage()->is_enabled( $post->ID ) ) {
			$states['midground'] = esc_html__( 'Midground', 'midground-builder' );
		}
		return $states;
	}

	/**
	 * Toolbar link on the frontend.
	 *
	 * @param \WP_Admin_Bar $bar Bar.
	 */
	public function admin_bar( $bar ): void {
		if ( is_admin() || ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || ! $this->is_supported_type( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'midground-edit',
				'title' => '<span class="ab-icon dashicons dashicons-layout" aria-hidden="true"></span>' . esc_html__( 'Edit with Midground', 'midground-builder' ),
				'href'  => self::editor_url( $post->ID ),
			)
		);
	}

	/**
	 * Create a new draft and open it in the editor.
	 */
	public function handle_new(): void {
		check_admin_referer( 'midground_new' );
		$type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'page';
		$obj  = get_post_type_object( $type );
		if ( ! $obj || ! $this->is_supported_type( $type ) || ! current_user_can( $obj->cap->create_posts ) ) {
			wp_die( esc_html__( 'You are not allowed to create this content.', 'midground-builder' ), 403 );
		}
		$args = array(
			'post_type'   => $type,
			'post_status' => 'draft',
			'post_title'  => '',
		);
		if ( 'midground_template' === $type && isset( $_GET['template_type'] ) ) {
			$args['meta_input'] = array( '_midground_template_type' => sanitize_key( wp_unslash( $_GET['template_type'] ) ) );
		}
		$id = wp_insert_post( wp_slash( $args ), true );
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		update_post_meta( $id, '_midground_enabled', '1' );
		wp_safe_redirect( self::editor_url( $id ) );
		exit;
	}

	/**
	 * Site part requested from the menu (midground-header, midground-site-footer …).
	 */
	private function requested_part(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return str_ends_with( $page, 'footer' ) ? 'footer' : 'header';
	}

	/**
	 * Header/Footer menu items open the site part in the editor.
	 */
	public function open_part(): void {
		$id = Plugin::get( 'templates' )->site_part( $this->requested_part() );
		if ( $id ) {
			wp_safe_redirect( self::editor_url( $id ) );
			exit;
		}
		// None yet: render_part_page() offers to create one.
	}

	/**
	 * Shown when the site has no header or footer yet.
	 */
	public function render_part_page(): void {
		$type  = $this->requested_part();
		$label = Templates::part_types()[ $type ];
		?>
		<div class="wrap mg-admin">
			<h1><?php echo esc_html( $label ); ?></h1>
			<p>
				<?php
				echo esc_html(
					'header' === $type
						? __( 'The site has no Midground header yet, so the theme shows its own. Create one to design it in the editor. It starts with your site name, the main menu and (in shops) the cart.', 'midground-builder' )
						: __( 'The site has no Midground footer yet, so the theme shows its own. Create one to design it in the editor. It starts with your site name, the footer menu and the copyright line.', 'midground-builder' )
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="midground_create_part">
				<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
				<?php wp_nonce_field( 'midground_create_part' ); ?>
				<?php submit_button( 'header' === $type ? __( 'Create header', 'midground-builder' ) : __( 'Create footer', 'midground-builder' ), 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Create the site header or footer and open it.
	 */
	public function handle_create_part(): void {
		check_admin_referer( 'midground_create_part' );
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change the site design.', 'midground-builder' ), 403 );
		}
		$type = isset( $_POST['type'] ) && 'footer' === $_POST['type'] ? 'footer' : 'header';
		$tpl  = Plugin::get( 'templates' );
		$id   = $tpl->site_part( $type );
		if ( ! $id ) {
			$id = $tpl->create_part( $type );
		}
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		wp_safe_redirect( self::editor_url( (int) $id ) );
		exit;
	}

	/**
	 * Restore original (pre-Midground) content from the admin.
	 */
	public function handle_restore(): void {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'midground_restore_' . $id );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this content.', 'midground-builder' ), 403 );
		}
		$result = Plugin::storage()->restore_original( $id );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect( add_query_arg( 'midground_restored', 1, get_edit_post_link( $id, 'url' ) ) );
		exit;
	}

	/**
	 * Notices.
	 */
	public function notices(): void {
		if ( isset( $_GET['midground_restored'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The original content was restored. The Midground version is kept and can be opened again from “Open in Midground”.', 'midground-builder' ) . '</p></div>';
		}
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 */
	public function plugin_links( $links ): array {
		$links = (array) $links;
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=midground-settings' ) ) . '">' . esc_html__( 'Settings', 'midground-builder' ) . '</a>' );
		return $links;
	}

	/**
	 * Small admin stylesheet.
	 *
	 * @param string $hook Hook.
	 */
	public function admin_assets( $hook ): void {
		if ( str_contains( (string) $hook, 'midground' ) || in_array( get_current_screen()->post_type ?? '', self::internal_types(), true ) ) {
			wp_enqueue_style( 'midground-admin', Frontend::asset( 'editor/admin.css' ), array(), Frontend::ver( 'editor/admin.css' ) );
		}
	}

	/**
	 * Block editor bridge: register the document block client-side and add an
	 * "Edit with Midground" button.
	 */
	public function block_editor_assets(): void {
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		wp_enqueue_script(
			'midground-block-editor',
			Frontend::asset( 'editor/block-editor.js' ),
			array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-plugins', 'wp-editor', 'wp-data', 'wp-components', 'wp-block-editor' ),
			Frontend::ver( 'editor/block-editor.js' ),
			true
		);
		$can_create = current_user_can( 'edit_posts' );
		wp_add_inline_script(
			'midground-block-editor',
			'window.MidgroundBlockEditor=' . wp_json_encode(
				/**
				 * Filter the block editor's Midground settings.
				 *
				 * @param array    $config Settings.
				 * @param \WP_Post $post   Post being edited.
				 */
				apply_filters(
					'midground/block_editor_config',
					array(
						'supported' => $this->is_supported_type( $post->post_type ) && current_user_can( 'edit_post', $post->ID ),
						'enabled'   => Plugin::storage()->is_enabled( $post->ID ),
						'editorUrl' => self::editor_url( $post->ID ),
						// The "Midground section" block: what it can show.
						'embeds'    => $this->embed_choices( $post->ID ),
						'editBase'  => $can_create ? admin_url( 'admin.php?page=midground-editor&post=' ) : '',
					),
					$post
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( 'midground-block-editor', 'midground-builder' );
	}

	/**
	 * What the "Midground section" block can show: published pages and posts built with
	 * Midground (not the one being edited).
	 *
	 * @param int $current Post being edited.
	 */
	private function embed_choices( int $current ): array {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$posts = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'meta_key'       => '_midground_enabled', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$out   = array();
		foreach ( $posts as $p ) {
			if ( (int) $p->ID === $current ) {
				continue;
			}
			$title = '' !== $p->post_title ? $p->post_title : '#' . $p->ID;
			$type  = get_post_type_object( $p->post_type );
			$out[] = array(
				'id'    => (int) $p->ID,
				'title' => $title,
				'label' => $title . ( $type ? ' – ' . $type->labels->singular_name : '' ),
			);
		}
		/**
		 * Filter what the "Midground section" block can show.
		 *
		 * @param array $out     Choices: id, title and label.
		 * @param int   $current Post being edited.
		 */
		return (array) apply_filters( 'midground/embed_choices', $out, $current );
	}
}
