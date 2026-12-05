<?php
/**
 * Library - User Guide: shows the plugin's own USER.md in the dashboard.
 *
 * The guide is read from a fixed path inside the plugin folder (never from a
 * URL, a setting or request input) and turned into HTML by a deliberately
 * small Markdown subset: headings, paragraphs, bullet and numbered lists,
 * tables, code, bold, italic and links. Every piece of text is escaped first
 * and markup is only added around already-escaped text, so nothing in the
 * file can inject HTML. Links are allowed only to in-page anchors, the
 * plugin's own documentation files (sent to the GitHub copy, because the
 * plugin's .htaccess refuses .md files) and plain https addresses. The admin
 * view also passes the result through wp_kses() as a second guard.
 *
 * @package ChurchLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLIB_Guide {

	/** The guide file, relative to the plugin folder. Fixed: never built from input. */
	const FILE = 'USER.md';

	/** Refuse to read more than this; the real guide is about 25 KB. */
	const MAX_BYTES = 262144;

	/** Prefix for heading ids, so they cannot clash with WordPress admin element ids. */
	const ID_PREFIX = 'clib-guide-';

	/** Documentation files in the plugin folder that a guide link may point to. */
	const DOC_FILES = array( 'README.md', 'SECURITY.md', 'USER.md' );

	/**
	 * Read USER.md from the plugin folder.
	 *
	 * @return string|null Markdown, or null when the file is missing, unreadable, a link or too large.
	 */
	public static function load() {
		$path = CLIB_DIR . self::FILE;
		if ( ! is_file( $path ) || is_link( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		$size = filesize( $path );
		if ( false === $size || $size > self::MAX_BYTES ) {
			return null;
		}
		$md = file_get_contents( $path, false, null, 0, self::MAX_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file at a fixed path.
		return false === $md ? null : $md;
	}

	/**
	 * Convert the supported Markdown subset to HTML. Safe for any input.
	 *
	 * @param string $md Markdown text.
	 * @return string HTML.
	 */
	public static function to_html( $md ) {
		$md = (string) $md;
		if ( 1 !== preg_match( '//u', $md ) ) {
			$md = mb_convert_encoding( $md, 'UTF-8', 'UTF-8' ); // Drop invalid UTF-8.
		}
		$md    = preg_replace( '/^\xEF\xBB\xBF/', '', $md ); // BOM.
		$md    = str_replace( array( "\r\n", "\r" ), "\n", $md );
		$md    = preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/', '', $md ); // Control characters (keeps tab and newline).
		$lines = explode( "\n", $md );
		$count = count( $lines );
		$out   = array();
		$para  = array();
		$i     = 0;

		$flush = function () use ( &$para, &$out ) {
			if ( $para ) {
				$out[] = '<p>' . self::inline( implode( ' ', $para ) ) . '</p>';
				$para  = array();
			}
		};

		while ( $i < $count ) {
			$line = $lines[ $i ];

			// Fenced code block.
			if ( preg_match( '/^\s*```/', $line ) ) {
				$flush();
				$code = array();
				++$i;
				while ( $i < $count && ! preg_match( '/^\s*```/', $lines[ $i ] ) ) {
					$code[] = $lines[ $i ];
					++$i;
				}
				++$i; // Closing fence.
				$out[] = '<pre><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
				continue;
			}

			// Blank line.
			if ( '' === trim( $line ) ) {
				$flush();
				++$i;
				continue;
			}

			// Heading.
			if ( preg_match( '/^(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m ) ) {
				$flush();
				$level = strlen( $m[1] );
				$out[] = sprintf( '<h%1$d id="%2$s">%3$s</h%1$d>', $level, esc_attr( self::ID_PREFIX . self::slug( $m[2] ) ), self::inline( $m[2] ) );
				++$i;
				continue;
			}

			// Horizontal rule.
			if ( preg_match( '/^\s*([-*_])(\s*\1){2,}\s*$/', $line ) ) {
				$flush();
				$out[] = '<hr>';
				++$i;
				continue;
			}

			// Table: a header row followed by a separator row.
			if ( '|' === substr( ltrim( $line ), 0, 1 ) && $i + 1 < $count && preg_match( '/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $lines[ $i + 1 ] ) ) {
				$flush();
				$head  = self::cells( $line );
				$align = array();
				foreach ( self::cells( $lines[ $i + 1 ] ) as $sep ) {
					$align[] = ( ':' === substr( $sep, 0, 1 ) && ':' === substr( $sep, -1 ) ) ? ' class="clib-center"' : '';
				}
				$html = '<table class="widefat striped clib-guide-table"><thead><tr>';
				foreach ( $head as $c => $cell ) {
					$html .= '<th' . ( isset( $align[ $c ] ) ? $align[ $c ] : '' ) . '>' . self::inline( $cell ) . '</th>';
				}
				$html .= '</tr></thead><tbody>';
				$i    += 2;
				while ( $i < $count && '|' === substr( ltrim( $lines[ $i ] ), 0, 1 ) ) {
					$html .= '<tr>';
					foreach ( self::cells( $lines[ $i ] ) as $c => $cell ) {
						if ( $c >= count( $head ) ) {
							break; // Never more cells than headings.
						}
						$html .= '<td' . ( isset( $align[ $c ] ) ? $align[ $c ] : '' ) . '>' . self::inline( $cell ) . '</td>';
					}
					$html .= '</tr>';
					++$i;
				}
				$out[] = $html . '</tbody></table>';
				continue;
			}

			// List (bullets or numbers, one level of nesting).
			if ( self::list_item( $line ) ) {
				$flush();
				$out[] = self::render_list( $lines, $i, $count );
				continue;
			}

			// Paragraph text.
			$para[] = trim( $line );
			++$i;
		}
		$flush();
		return implode( "\n", $out );
	}

	/**
	 * Is this line a list item? Returns array( indent, 'ul'|'ol', text ) or null.
	 *
	 * @param string $line Line.
	 * @return array|null
	 */
	private static function list_item( $line ) {
		if ( preg_match( '/^( *)[-*+]\s+(.*)$/', $line, $m ) ) {
			return array( strlen( $m[1] ), 'ul', $m[2] );
		}
		if ( preg_match( '/^( *)\d{1,4}\.\s+(.*)$/', $line, $m ) ) {
			return array( strlen( $m[1] ), 'ol', $m[2] );
		}
		return null;
	}

	/**
	 * Render a list starting at $i, advancing $i past it.
	 *
	 * @param array $lines All lines.
	 * @param int   $i     Current line index (by reference).
	 * @param int   $count Number of lines.
	 * @return string HTML.
	 */
	private static function render_list( array $lines, &$i, $count ) {
		$first = self::list_item( $lines[ $i ] );
		$base  = $first[0];
		$type  = $first[1];
		$items = array();
		while ( $i < $count ) {
			$item = self::list_item( $lines[ $i ] );
			if ( ! $item || $item[0] < $base || ( $item[0] === $base && $item[1] !== $type ) ) {
				// Continuation text of the previous item (indented, not blank, not a new block).
				if ( ! $item && $items && '' !== trim( $lines[ $i ] ) && preg_match( '/^ {2,}\S/', $lines[ $i ] ) ) {
					$items[ count( $items ) - 1 ]['text'] .= ' ' . trim( $lines[ $i ] );
					++$i;
					continue;
				}
				break;
			}
			if ( $item[0] > $base ) {
				if ( ! $items ) {
					break;
				}
				// Nested list: only one level deep is rendered as a list.
				$sub    = self::render_list( $lines, $i, $count );
				$last   = count( $items ) - 1;
				$items[ $last ]['sub'] .= $sub;
				continue;
			}
			$items[] = array(
				'text' => $item[2],
				'sub'  => '',
			);
			++$i;
		}
		$html = '<' . $type . '>';
		foreach ( $items as $it ) {
			$html .= '<li>' . self::inline( $it['text'] ) . $it['sub'] . '</li>';
		}
		return $html . '</' . $type . '>';
	}

	/**
	 * Split a table row into trimmed cells.
	 *
	 * @param string $row Row.
	 * @return string[]
	 */
	private static function cells( $row ) {
		$row = trim( $row );
		$row = preg_replace( '/^\||\|$/', '', $row );
		return array_map( 'trim', explode( '|', $row ) );
	}

	/**
	 * GitHub-style heading slug, so the guide's own "#section" links work here too.
	 *
	 * @param string $text Heading text.
	 * @return string
	 */
	public static function slug( $text ) {
		$text = strtolower( (string) $text );
		$text = preg_replace( '/[^a-z0-9 _-]/', '', $text );
		$text = str_replace( ' ', '-', $text );
		return substr( $text, 0, 80 );
	}

	/**
	 * Inline formatting on one line of text. Escapes first, then adds markup.
	 *
	 * @param string $text Raw text.
	 * @return string HTML.
	 */
	private static function inline( $text ) {
		$tokens = array();
		$keep   = function ( $html ) use ( &$tokens ) {
			$tokens[] = $html;
			return "\x01" . ( count( $tokens ) - 1 ) . "\x02";
		};

		// Code spans first, so nothing inside them is formatted.
		$text = preg_replace_callback(
			'/`([^`]+)`/',
			function ( $m ) use ( $keep ) {
				return $keep( '<code>' . esc_html( $m[1] ) . '</code>' );
			},
			$text
		);

		// Links [label](url) and autolinks <https://...>, on raw text so the URL is validated unescaped.
		$text = preg_replace_callback(
			'/\[([^\]\x01\x02]{1,200})\]\(([^)\s]{1,500})\)/',
			function ( $m ) use ( $keep ) {
				return $keep( self::link( $m[2], self::emphasis( esc_html( $m[1] ) ) ) );
			},
			$text
		);
		$text = preg_replace_callback(
			'/<(https:\/\/[^>\s]{1,500})>/',
			function ( $m ) use ( $keep ) {
				return $keep( self::link( $m[1], esc_html( $m[1] ) ) );
			},
			$text
		);

		$text = self::emphasis( esc_html( $text ) );

		// Put the protected pieces back. Token markers cannot come from the file:
		// \x01 and \x02 are stripped as control characters before parsing.
		return preg_replace_callback(
			'/\x01(\d+)\x02/',
			function ( $m ) use ( $tokens ) {
				return isset( $tokens[ (int) $m[1] ] ) ? $tokens[ (int) $m[1] ] : '';
			},
			$text
		);
	}

	/**
	 * Bold and italic on already-escaped text.
	 *
	 * @param string $html Escaped text.
	 * @return string
	 */
	private static function emphasis( $html ) {
		$html = preg_replace( '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $html );
		return preg_replace( '/(?<![\*\w])\*(?=[^\s\*])([^\*]+?)(?<=\S)\*(?![\*\w])/u', '<em>$1</em>', $html );
	}

	/**
	 * Build a link if its target is allowed, otherwise return the label alone.
	 *
	 * @param string $url   Raw URL from the file.
	 * @param string $label Escaped label HTML.
	 * @return string HTML.
	 */
	private static function link( $url, $label ) {
		// In-page anchor.
		if ( preg_match( '/^#([a-z0-9_-]{1,80})$/', $url, $m ) ) {
			return '<a href="#' . esc_attr( self::ID_PREFIX . $m[1] ) . '">' . $label . '</a>';
		}
		// The plugin's own documentation, optionally with an anchor.
		if ( preg_match( '/^([A-Z]+\.md)(#[a-z0-9_-]{1,80})?$/', $url, $m ) && in_array( $m[1], self::DOC_FILES, true ) ) {
			if ( self::FILE === $m[1] ) {
				return isset( $m[2] ) ? self::link( $m[2], $label ) : $label;
			}
			$url = CLIB_Attribution::SOURCE_URL . '/blob/main/' . $m[1] . ( isset( $m[2] ) ? $m[2] : '' );
		}
		// Plain https address with a conservative character set (no quotes, spaces or angle brackets).
		if ( preg_match( '#^https://[A-Za-z0-9.-]{1,253}(?::\d{1,5})?(/[A-Za-z0-9._~%/\#?=&+:@!,;-]*)?$#', $url ) ) {
			return '<a href="' . esc_attr( $url ) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
		}
		return $label;
	}
}
