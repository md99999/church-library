<?php
/**
 * Tests for the Library - User Guide renderer (CLIB_Guide): hostile Markdown
 * must never produce live HTML, scripts, event handlers or unsafe links, and
 * the shipped USER.md must render with every link resolving.
 *
 * Run from the plugin folder:  php tools/tests/guide-render-test.php
 * Exit code 0 means every check passed.
 *
 * @package ChurchLibrary
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

define( 'CLIB_DIR', dirname( __DIR__, 2 ) . '/' );

require CLIB_DIR . 'includes/class-clib-attribution.php';
require CLIB_DIR . 'includes/class-clib-guide.php';

/** Every tag in $html, as "name attr=..." strings. */
function clib_guide_tags( $html ) {
	preg_match_all( '/<\s*([a-z0-9]+)([^>]*)>/i', $html, $m, PREG_SET_ORDER );
	return $m;
}

/** True when the HTML contains only tags and attributes the renderer is meant to produce. */
function clib_guide_clean( $html ) {
	$tags  = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'ul', 'ol', 'li', 'strong', 'em', 'code', 'pre', 'hr', 'a', 'table', 'thead', 'tbody', 'tr', 'th', 'td' );
	$attrs = array( 'id', 'href', 'target', 'rel', 'class' );
	foreach ( clib_guide_tags( $html ) as $t ) {
		if ( ! in_array( strtolower( $t[1] ), $tags, true ) ) {
			return false;
		}
		preg_match_all( '/\s([a-z-]+)\s*=\s*"([^"]*)"/i', $t[2], $am, PREG_SET_ORDER );
		$rest = trim( preg_replace( '/\s([a-z-]+)\s*=\s*"[^"]*"/i', '', $t[2] ) );
		if ( '' !== $rest ) {
			return false; // Unquoted or broken attribute.
		}
		foreach ( $am as $a ) {
			if ( ! in_array( strtolower( $a[1] ), $attrs, true ) ) {
				return false;
			}
			if ( 'href' === strtolower( $a[1] ) && ! preg_match( '#^(\#clib-guide-[a-z0-9_-]+|https://)#', $a[2] ) ) {
				return false;
			}
		}
	}
	return true;
}

/* ------------------------------------------------------- Hostile input. */

$hostile = array(
	'script tag'            => '<script>alert(1)</script>',
	'img onerror'           => 'Hello <img src=x onerror=alert(1)>',
	'svg onload'            => '<svg/onload=alert(1)>',
	'iframe'                => '<iframe src="https://evil.example"></iframe>',
	'heading with html'     => '## <script>alert(1)</script>',
	'heading quote breakout' => '## a" onmouseover="alert(1)',
	'list with html'        => '- <b onclick=alert(1)>x</b>',
	'table with html'       => "| <script>x</script> | b |\n| --- | --- |\n| <img src=x onerror=alert(1)> | c |",
	'javascript link'       => '[click](javascript:alert(1))',
	'JavaScript mixed case' => '[click](JaVaScRiPt:alert(1))',
	'data link'             => '[click](data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==)',
	'vbscript link'         => '[click](vbscript:msgbox)',
	'http link'             => '[click](http://example.com)',
	'protocol-relative'     => '[click](//evil.example)',
	'quote in https url'    => '[click](https://example.com/"onmouseover="alert(1))',
	'angle in https url'    => '[click](https://example.com/<script>)',
	'entity-encoded scheme' => '[click](&#106;avascript:alert(1))',
	'relative traversal'    => '[click](../../wp-config.php)',
	'unknown md file'       => '[click](SECRETS.md)',
	'anchor with quote'     => '[click](#x"onclick="alert(1))',
	'autolink javascript'   => '<javascript:alert(1)>',
	'autolink http'         => '<http://example.com>',
	'label with html'       => '[<img src=x onerror=alert(1)>](https://example.com)',
	'code with html'        => '`<script>alert(1)</script>`',
	'fenced code html'      => "```\n<script>alert(1)</script>\n```",
	'bold with html'        => '**<script>alert(1)</script>**',
	'token marker forgery'  => "\x01" . '0' . "\x02 `x`",
	'null byte'             => "<scr\x00ipt>alert(1)</script>",
	'invalid utf-8'         => "Caf\xC3 <script>alert(1)</script>",
	'style attribute'       => '<p style="background:url(javascript:alert(1))">x</p>',
	'html comment'          => '<!-- <script>alert(1)</script> -->',
	'nested list html'      => "1. a\n   - <script>x</script>",
);

foreach ( $hostile as $name => $md ) {
	$html = CLIB_Guide::to_html( $md );
	clib_check( clib_guide_clean( $html ), "hostile: $name produces only allowed tags and safe links" );
	clib_check( false === stripos( $html, '<script' ), "hostile: $name has no script tag" );
	clib_check( 0 === preg_match( '/<[^>]*\son[a-z]+\s*=/i', $html ), "hostile: $name has no event handler attribute" );
	clib_check( false === stripos( $html, 'javascript:' ) || 0 === preg_match( '/href="[^"]*javascript:/i', $html ), "hostile: $name has no javascript: href" );
}

/* ------------------------------------------------ Expected formatting. */

$h = CLIB_Guide::to_html( "# Title\n\n## 1. The basics\n\nSome **bold**, *italic* and `code`." );
clib_check( false !== strpos( $h, '<h1 id="clib-guide-title">Title</h1>' ), 'h1 with prefixed id' );
clib_check( false !== strpos( $h, '<h2 id="clib-guide-1-the-basics">1. The basics</h2>' ), 'GitHub-style slug' );
clib_check( false !== strpos( $h, '<strong>bold</strong>' ), 'bold' );
clib_check( false !== strpos( $h, '<em>italic</em>' ), 'italic' );
clib_check( false !== strpos( $h, '<code>code</code>' ), 'code span' );

$h = CLIB_Guide::to_html( '[x](#1-the-basics)' );
clib_check( false !== strpos( $h, '<a href="#clib-guide-1-the-basics">x</a>' ), 'anchor link gets prefix' );

$h = CLIB_Guide::to_html( '[readme](README.md)' );
clib_check( false !== strpos( $h, 'href="https://github.com/md99999/church-library/blob/main/README.md"' ), 'README link goes to GitHub' );
clib_check( false !== strpos( $h, 'rel="noopener noreferrer"' ), 'external link has rel noopener' );

$h = CLIB_Guide::to_html( '[x](USER.md#2-who-can-do-what)' );
clib_check( false !== strpos( $h, 'href="#clib-guide-2-who-can-do-what"' ), 'USER.md self link becomes in-page anchor' );

$h = CLIB_Guide::to_html( '[click](javascript:alert(1))' );
clib_check( false === strpos( $h, '<a' ) && false !== strpos( $h, 'click' ), 'refused link keeps label as plain text' );

$h = CLIB_Guide::to_html( "| A | B |\n| --- | :-: |\n| 1 | ✓ |" );
clib_check( false !== strpos( $h, '<th>A</th>' ) && false !== strpos( $h, '<td class="clib-center">✓</td>' ), 'table with centred column' );

$h = CLIB_Guide::to_html( "1. one\n   - sub\n2. two" );
clib_check( '<ol><li>one<ul><li>sub</li></ul></li><li>two</li></ol>' === $h, 'nested list' );

$h = CLIB_Guide::to_html( 'a & b < c' );
clib_check( '<p>a &amp; b &lt; c</p>' === $h, 'plain text is escaped' );

/* -------------------------------------------- The shipped USER.md. */

$md = file_get_contents( CLIB_DIR . 'USER.md' );
clib_check( is_string( $md ) && strlen( $md ) > 1000 && strlen( $md ) < CLIB_Guide::MAX_BYTES, 'USER.md exists and is under the size cap' );
$html = CLIB_Guide::to_html( $md );
clib_check( clib_guide_clean( $html ), 'USER.md renders with only allowed tags and safe links' );

preg_match_all( '/\sid="([^"]+)"/', $html, $ids );
preg_match_all( '/href="#([^"]+)"/', $html, $anchors );
$missing = array_diff( array_unique( $anchors[1] ), $ids[1] );
clib_check( array() === $missing, 'every in-page link in USER.md has a matching heading: ' . implode( ', ', $missing ) );
clib_check( count( $anchors[1] ) >= 15, 'USER.md contents links were rendered' );
clib_check( count( $ids[1] ) === count( array_unique( $ids[1] ) ), 'USER.md heading ids are unique' );

preg_match_all( '/\[[^\]]+\]\(([^)]+)\)/', $md, $links );
foreach ( array_unique( $links[1] ) as $url ) {
	$one = CLIB_Guide::to_html( '[x](' . $url . ')' );
	clib_check( false !== strpos( $one, '<a ' ), "USER.md link is allowed by the renderer: $url" );
}
clib_check( substr_count( $html, '<table' ) >= 4, 'USER.md tables rendered' );
clib_check( false === strpos( $html, '**' ), 'no unrendered bold markers' );
clib_check( false === strpos( $html, '](' ), 'no unrendered links' );

clib_done();
