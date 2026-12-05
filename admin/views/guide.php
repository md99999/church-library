<?php
/**
 * Library - User Guide: the plugin's USER.md, rendered in the dashboard.
 *
 * @package ChurchLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$clib_md = CLIB_Guide::load();

if ( null === $clib_md ) {
	echo '<h1>' . esc_html__( 'Library - User Guide', 'church-library' ) . '</h1>';
	echo '<div class="notice notice-warning inline"><p>';
	esc_html_e( 'The user guide file (USER.md) is missing from the plugin folder. Reinstall the plugin from a release zip, or read the guide online:', 'church-library' );
	echo ' <a href="' . esc_url( CLIB_Attribution::SOURCE_URL . '/blob/main/USER.md' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'User guide on GitHub', 'church-library' ) . '</a>';
	echo '</p></div>';
	return;
}

// CLIB_Guide::to_html() escapes all text itself; wp_kses() is a second guard
// that allows only the tags and attributes the renderer can produce.
$clib_guide_allowed = array(
	'h1'     => array( 'id' => true ),
	'h2'     => array( 'id' => true ),
	'h3'     => array( 'id' => true ),
	'h4'     => array( 'id' => true ),
	'h5'     => array( 'id' => true ),
	'h6'     => array( 'id' => true ),
	'p'      => array(),
	'ul'     => array(),
	'ol'     => array(),
	'li'     => array(),
	'strong' => array(),
	'em'     => array(),
	'code'   => array(),
	'pre'    => array(),
	'hr'     => array(),
	'a'      => array(
		'href'   => true,
		'target' => true,
		'rel'    => true,
	),
	'table'  => array( 'class' => true ),
	'thead'  => array(),
	'tbody'  => array(),
	'tr'     => array(),
	'th'     => array( 'class' => true ),
	'td'     => array( 'class' => true ),
);
?>
<div class="clib-guide">
	<?php echo wp_kses( CLIB_Guide::to_html( $clib_md ), $clib_guide_allowed, array( 'https' ) ); ?>
</div>
