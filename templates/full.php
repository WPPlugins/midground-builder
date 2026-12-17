<?php
/**
 * Full layout for Midground pages in themes made without Midground in mind: the theme's own
 * header and footer, and the page edge to edge between them – no theme title, sidebar or
 * content column (see Integrations/Themes.php). The Midground theme does this itself.
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

if ( wp_is_block_theme() ) {
	$midground_tag = \Midground\Integrations\Themes::main_tag();
	// A block theme: its header and footer parts. They (and the page) are rendered before the
	// head, as WordPress does with block templates, so the styles they need are printed there.
	$midground_header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
	ob_start();
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	$midground_page   = (string) ob_get_clean();
	$midground_footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php if ( ! has_action( 'wp_head', '_block_template_viewport_meta_tag' ) ) : ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php endif; ?>
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php
	// The theme's template parts and the post content, rendered by WordPress before the head
	// (as wp-includes/template-canvas.php does with block templates).
	$midground_html = \Midground\Render\Kses::tags();
	echo wp_kses( $midground_header, $midground_html );
	echo '<' . tag_escape( $midground_tag ) . ' id="mg-main" class="mg-full-main">';
	echo wp_kses( $midground_page, $midground_html );
	echo '</' . tag_escape( $midground_tag ) . '>';
	echo wp_kses( $midground_footer, $midground_html );
	?>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
	return;
}

// A classic theme: its header.php and footer.php around the page. WordPress prints the header
// as usual; Midground only reads it on the way out, to match the theme's main element and
// skip link.
$midground_header = '';
ob_start(
	static function ( $buffer ) use ( &$midground_header ) {
		$midground_header .= $buffer;
		return $buffer;
	}
);
get_header();
ob_end_flush();
$midground_tag = \Midground\Integrations\Themes::main_tag( $midground_header );
$midground_id  = \Midground\Integrations\Themes::main_id( $midground_header );
echo '<' . tag_escape( $midground_tag ) . ' id="' . esc_attr( $midground_id ) . '" class="mg-full-main">';
while ( have_posts() ) {
	the_post();
	the_content();
}
echo '</' . tag_escape( $midground_tag ) . '>';

// A theme Midground does not know may keep the page in a column from its header: then the page
// is moved out to the edges of the window.
wp_register_script( 'midground-full', false, array(), MIDGROUND_VERSION, true );
wp_add_inline_script(
	'midground-full',
	"( function () { var m = document.querySelector( '.mg-full-main' ); function fit() { m.style.width = ''; m.style.maxWidth = ''; m.style.marginLeft = ''; var w = document.documentElement.clientWidth; if ( m.getBoundingClientRect().width >= w - 1 ) { return; } m.style.width = w + 'px'; m.style.maxWidth = 'none'; m.style.marginLeft = ( parseFloat( getComputedStyle( m ).marginLeft ) || 0 ) - m.getBoundingClientRect().left + 'px'; } if ( m ) { fit(); addEventListener( 'load', fit ); addEventListener( 'resize', fit ); } } )();"
);
wp_enqueue_script( 'midground-full' );
get_footer();
