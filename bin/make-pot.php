<?php
/**
 * Generates languages/woo-ai-copilot.pot from PHP and TypeScript sources.
 *
 * Usage: php bin/make-pot.php
 *
 * Uses PHP's tokenizer for PHP files and a quote-aware scanner for JS/TS so
 * it works without gettext/xgettext, WP-CLI, or Composer dev dependencies.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

const WAC_TEXT_DOMAIN = 'woo-ai-copilot';

/**
 * Recursively list files with one of the given extensions.
 *
 * @param string   $dir  Directory.
 * @param string[] $exts Extensions without dots.
 * @return string[]
 */
function wac_list_files( string $dir, array $exts ): array {
	if ( ! is_dir( $dir ) ) {
		return array();
	}
	$files    = array();
	$iterator = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			static function ( SplFileInfo $file ): bool {
				return ! in_array( $file->getFilename(), array( 'node_modules', 'vendor', '.git', '.phpunit.cache' ), true );
			}
		)
	);
	foreach ( $iterator as $file ) {
		if ( $file->isFile() && in_array( strtolower( $file->getExtension() ), $exts, true ) ) {
			$files[] = $file->getPathname();
		}
	}
	sort( $files );
	return $files;
}

/**
 * Whether a string contains a printf-style placeholder.
 */
function wac_has_placeholder( string $text ): bool {
	return 1 === preg_match( '/%(?:\d+\$)?[-+0 ]?(?:\d+)?(?:\.\d+)?[bcdeEfFgGosuxX]/', $text );
}

/**
 * Decode a PHP string literal token.
 */
function wac_decode_php_literal( string $literal ): ?string {
	$length = strlen( $literal );
	if ( $length < 2 ) {
		return null;
	}
	$quote = $literal[0];
	$inner = substr( $literal, 1, -1 );
	if ( "'" === $quote ) {
		$out = '';
		for ( $i = 0; $i < strlen( $inner ); $i++ ) {
			if ( '\\' === $inner[ $i ] && $i + 1 < strlen( $inner ) ) {
				$next = $inner[ $i + 1 ];
				if ( '\\' === $next || "'" === $next ) {
					$out .= $next;
					$i++;
					continue;
				}
			}
			$out .= $inner[ $i ];
		}
		return $out;
	}
	if ( '"' === $quote ) {
		return stripcslashes( $inner );
	}
	return null;
}

/**
 * Decode a JS/TS string literal body (without surrounding quotes).
 */
function wac_decode_js_string( string $body ): string {
	return (string) preg_replace_callback(
		'/\\\\(u\{[0-9a-fA-F]+\}|u[0-9a-fA-F]{4}|x[0-9a-fA-F]{2}|[\s\S])/',
		static function ( array $m ): string {
			$escape = $m[1];
			switch ( $escape[0] ) {
				case 'n':
					return "\n";
				case 'r':
					return "\r";
				case 't':
					return "\t";
				case 'b':
					return "\x08";
				case 'f':
					return "\f";
				case 'v':
					return "\v";
				case '0':
					return "\0";
				case 'u':
					if ( '{' === ( $escape[1] ?? '' ) ) {
						$code = (int) hexdec( substr( $escape, 2, -1 ) );
						return function_exists( 'mb_chr' ) ? (string) mb_chr( $code, 'UTF-8' ) : '';
					}
					$code = (int) hexdec( substr( $escape, 1 ) );
					return function_exists( 'mb_chr' ) ? (string) mb_chr( $code, 'UTF-8' ) : '';
				case 'x':
					return chr( (int) hexdec( substr( $escape, 1 ) ) );
				default:
					return $escape;
			}
		},
		$body
	);
}

/**
 * Record a translatable string.
 *
 * @param array<string, array<string, mixed>> $entries Entries keyed by context+msgid.
 */
function wac_add_entry( array &$entries, string $msgid, ?string $plural, ?string $msgctxt, string $reference, string $comment = '' ): void {
	if ( '' === $msgid ) {
		return;
	}
	$key = ( $msgctxt ?? '' ) . "\x04" . $msgid;
	if ( ! isset( $entries[ $key ] ) ) {
		$entries[ $key ] = array(
			'msgid'   => $msgid,
			'plural'  => $plural,
			'msgctxt' => ( null !== $msgctxt && '' !== $msgctxt ) ? $msgctxt : null,
			'refs'    => array(),
			'comment' => '',
			'flags'   => array(),
		);
	} elseif ( null !== $plural && null === $entries[ $key ]['plural'] ) {
		$entries[ $key ]['plural'] = $plural;
	}
	$entries[ $key ]['refs'][ $reference ] = true;
	if ( '' !== $comment && '' === $entries[ $key ]['comment'] ) {
		$entries[ $key ]['comment'] = $comment;
	}
	$format_source = $msgid . ( $plural ?? '' );
	if ( wac_has_placeholder( $format_source ) ) {
		$entries[ $key ]['flags']['php-format'] = true;
	}
}

/**
 * Extract translatable strings from a PHP file using the tokenizer.
 *
 * @param array<string, array<string, mixed>> $entries Entries.
 */
function wac_extract_php( string $file, string $relative, array &$entries ): void {
	$source = (string) file_get_contents( $file );
	$tokens = token_get_all( $source );
	$count  = count( $tokens );

	$simple   = array( '__', 'esc_html__', 'esc_attr__', '_e', 'esc_html_e', 'esc_attr_e' );
	$context  = array( '_x', '_ex', 'esc_html_x', 'esc_attr_x' );
	$plural   = array( '_n' );
	$plural_x = array( '_nx' );

	$significant = static function ( array $tokens, int $index ): ?array {
		$count = count( $tokens );
		for ( $i = $index; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			return array( $i, $token );
		}
		return null;
	};
	$previous_significant = static function ( array $tokens, int $index ): ?array {
		for ( $i = $index; $i >= 0; $i-- ) {
			$token = $tokens[ $i ];
			if ( is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			return array( $i, $token );
		}
		return null;
	};

	for ( $i = 0; $i < $count; $i++ ) {
		$token = $tokens[ $i ];
		if ( ! is_array( $token ) || T_STRING !== $token[0] ) {
			continue;
		}
		$name = $token[1];
		if ( ! in_array( $name, array_merge( $simple, $context, $plural, $plural_x ), true ) ) {
			continue;
		}
		$next = $significant( $tokens, $i + 1 );
		if ( null === $next || '(' !== $next[1] ) {
			continue;
		}
		$prev = $previous_significant( $tokens, $i - 1 );
		if ( null !== $prev && is_array( $prev[1] ) && in_array( $prev[1][0], array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true ) ) {
			continue;
		}

		// Translator comment directly before the call (e.g. inside sprintf()).
		$comment = '';
		for ( $back = $i - 1; $back >= 0 && $back >= $i - 8; $back-- ) {
			$between = $tokens[ $back ];
			if ( is_string( $between ) && in_array( $between, array( ';', '{', '}' ), true ) ) {
				break;
			}
			if ( is_array( $between ) && in_array( $between[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				if ( false !== stripos( $between[1], 'translators:' ) ) {
					$comment = trim( preg_replace( '/^\s*(?:\/\*+|\/\/+|#+)\s*|\s*\*\/\s*$/', '', $between[1] ) ?? '' );
					$comment = trim( preg_replace( '/\s*\*\/\s*$/', '', $comment ) ?? '' );
				}
				break;
			}
		}

		// Collect top-level arguments until the closing parenthesis.
		$args      = array();
		$current   = array();
		$depth     = 0;
		$started   = false;
		for ( $j = $next[0] + 1; $j < $count; $j++ ) {
			$arg_token = $tokens[ $j ];
			if ( is_string( $arg_token ) ) {
				if ( '(' === $arg_token ) {
					$depth++;
				} elseif ( ')' === $arg_token ) {
					if ( 0 === $depth ) {
						$args[] = $current;
						break;
					}
					$depth--;
				} elseif ( ',' === $arg_token && 0 === $depth ) {
					$args[] = $current;
					$current = array();
					$started = true;
					continue;
				}
				if ( $started || ! empty( $current ) ) {
					$current[] = $arg_token;
				}
				continue;
			}
			if ( ! in_array( $arg_token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$current[] = $arg_token;
			}
		}

		$literal = static function ( array $arg_tokens ) use ( &$literal ): ?string {
			$text = '';
			foreach ( $arg_tokens as $arg_token ) {
				if ( is_array( $arg_token ) && T_CONSTANT_ENCAPSED_STRING === $arg_token[0] ) {
					$decoded = wac_decode_php_literal( $arg_token[1] );
					if ( null === $decoded ) {
						return null;
					}
					$text .= $decoded;
				} elseif ( '.' === $arg_token || ( is_array( $arg_token ) && T_WHITESPACE === $arg_token[0] ) ) {
					continue;
				} else {
					return null;
				}
			}
			return $text;
		};

		$domain_index = in_array( $name, $plural_x, true ) ? 4 : ( in_array( $name, $plural, true ) ? 3 : ( in_array( $name, $context, true ) ? 2 : 1 ) );
		if ( ! isset( $args[ $domain_index ] ) ) {
			continue;
		}
		$domain = $literal( $args[ $domain_index ] );
		if ( WAC_TEXT_DOMAIN !== $domain ) {
			continue;
		}

		$msgid = $literal( $args[0] ?? array() );
		if ( null === $msgid ) {
			continue;
		}
		$msgctxt = null;
		$plural_msgid = null;
		if ( in_array( $name, $plural, true ) || in_array( $name, $plural_x, true ) ) {
			$plural_msgid = $literal( $args[1] ?? array() );
			if ( in_array( $name, $plural_x, true ) ) {
				$msgctxt = $literal( $args[3] ?? array() );
			}
		} elseif ( in_array( $name, $context, true ) ) {
			$msgctxt = $literal( $args[1] ?? array() );
		}

		wac_add_entry( $entries, $msgid, $plural_msgid, $msgctxt, $relative . ':' . $token[2], $comment );
	}
}

/**
 * Extract translatable strings from a JS/TS file.
 *
 * @param array<string, array<string, mixed>> $entries Entries.
 */
function wac_extract_js( string $file, string $relative, array &$entries ): void {
	$source = (string) file_get_contents( $file );
	$quote  = '(?:\'|"|`)';
	$pattern = '/(?<![\w$])(?P<fn>__|esc_html__|esc_attr__|_e|esc_html_e|esc_attr_e|_x|_ex|esc_html_x|esc_attr_x|_n|_nx)\s*\(\s*'
		. '(?P<q1>[\'"`])(?P<msgid>(?:\\\\.|(?!\k<q1>)[\s\S])*?)(?P=q1)\s*,\s*'
		. '(?:'
		. '(?P<q2>[\'"`])(?P<plural_or_context>(?:\\\\.|(?!\k<q2>)[\s\S])*?)(?P=q2)\s*,\s*'
		. '(?:[^,()]|\([^()]*\))+,\s*'
		. '(?:(?P<q3>[\'"`])(?P<context>(?:\\\\.|(?!\k<q3>)[\s\S])*?)(?P=q3)\s*,\s*)?'
		. ')?'
		. '(?P<q4>[\'"`])' . WAC_TEXT_DOMAIN . '(?P=q4)\s*\)/u';

	if ( ! preg_match_all( $pattern, $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
		return;
	}

	foreach ( $matches as $match ) {
		$fn     = $match['fn'][0];
		$msgid  = wac_decode_js_string( $match['msgid'][0] );
		$offset = $match[0][1];
		$line   = substr_count( substr( $source, 0, $offset ), "\n" ) + 1;

		$comment = '';
		$prefix  = substr( $source, max( 0, $offset - 500 ), min( 500, $offset ) );
		if ( preg_match_all( '/\/\*\s*(translators:[\s\S]*?)\*\//i', $prefix, $comments ) ) {
			$comment = trim( preg_replace( '/\s*\*\s*/', ' ', (string) end( $comments[1] ) ) ?? '' );
		}

		$plural  = null;
		$msgctxt = null;
		if ( '_n' === $fn || '_nx' === $fn ) {
			$plural = wac_decode_js_string( $match['plural_or_context'][0] );
			if ( '_nx' === $fn && isset( $match['context'] ) && '' !== $match['context'][0] ) {
				$msgctxt = wac_decode_js_string( $match['context'][0] );
			}
		} elseif ( '_x' === $fn || '_ex' === $fn || 'esc_html_x' === $fn || 'esc_attr_x' === $fn ) {
			if ( isset( $match['plural_or_context'] ) && '' !== $match['plural_or_context'][0] ) {
				$msgctxt = wac_decode_js_string( $match['plural_or_context'][0] );
			}
		}

		wac_add_entry( $entries, $msgid, $plural, $msgctxt, $relative . ':' . $line, $comment );
	}
}

/**
 * Escape a PO string literal.
 */
function wac_po_escape( string $text ): string {
	return '"' . str_replace(
		array( '\\', '"', "\n", "\r", "\t" ),
		array( '\\\\', '\\"', '\\n', '\\r', '\\t' ),
		$text
	) . '"';
}

$root     = dirname( __DIR__ );
$entries  = array();
$php_root = array( $root . '/woo-ai-copilot.php', $root . '/uninstall.php' );
$php_src  = wac_list_files( $root . '/src', array( 'php' ) );
$js_src   = wac_list_files( $root . '/assets/admin/src', array( 'ts', 'tsx' ) );

foreach ( array_merge( $php_root, $php_src ) as $file ) {
	if ( ! is_file( $file ) ) {
		continue;
	}
	$relative = str_replace( '\\', '/', substr( $file, strlen( $root ) + 1 ) );
	wac_extract_php( $file, $relative, $entries );
}
foreach ( $js_src as $file ) {
	$relative = str_replace( '\\', '/', substr( $file, strlen( $root ) + 1 ) );
	wac_extract_js( $file, $relative, $entries );
}

usort(
	$entries,
	static function ( array $a, array $b ): int {
		$by_id = strcasecmp( $a['msgid'], $b['msgid'] );
		if ( 0 !== $by_id ) {
			return $by_id;
		}
		return strcmp( (string) $a['msgctxt'], (string) $b['msgctxt'] );
	}
);

$lines   = array();
$lines[] = '# Copyright (C) 2026 Zayaan';
$lines[] = '# This file is distributed under the same license as the WooCommerce AI Store Copilot plugin.';
$lines[] = 'msgid ""';
$lines[] = 'msgstr ""';
$lines[] = '"Project-Id-Version: WooCommerce AI Store Copilot 1.0.0\n"';
$lines[] = '"Report-Msgid-Bugs-To: https://github.com/zayaan/woo-ai-copilot/issues\n"';
$lines[] = '"POT-Creation-Date: ' . gmdate( 'Y-m-d H:i' ) . '+0000\n"';
$lines[] = '"MIME-Version: 1.0\n"';
$lines[] = '"Content-Type: text/plain; charset=UTF-8\n"';
$lines[] = '"Content-Transfer-Encoding: 8bit\n"';
$lines[] = '"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\n"';
$lines[] = '"Last-Translator: FULL NAME <EMAIL@ADDRESS>\n"';
$lines[] = '"Language-Team: LANGUAGE <LL@li.org>\n"';
$lines[] = '"Language: \n"';
$lines[] = '"Plural-Forms: nplurals=2; plural=(n != 1);\n"';
$lines[] = '"X-Domain: ' . WAC_TEXT_DOMAIN . '\n"';

foreach ( $entries as $entry ) {
	$lines[] = '';
	if ( '' !== $entry['comment'] ) {
		$lines[] = '#. ' . $entry['comment'];
	}
	$refs = array_keys( $entry['refs'] );
	sort( $refs );
	foreach ( $refs as $reference ) {
		$lines[] = '#: ' . $reference;
	}
	if ( ! empty( $entry['flags'] ) ) {
		$lines[] = '#, ' . implode( ', ', array_keys( $entry['flags'] ) );
	}
	if ( null !== $entry['msgctxt'] ) {
		$lines[] = 'msgctxt ' . wac_po_escape( $entry['msgctxt'] );
	}
	$lines[] = 'msgid ' . wac_po_escape( $entry['msgid'] );
	if ( null !== $entry['plural'] ) {
		$lines[] = 'msgid_plural ' . wac_po_escape( $entry['plural'] );
		$lines[] = 'msgstr[0] ""';
		$lines[] = 'msgstr[1] ""';
	} else {
		$lines[] = 'msgstr ""';
	}
}

$target = $root . '/languages/woo-ai-copilot.pot';
if ( ! is_dir( dirname( $target ) ) ) {
	mkdir( dirname( $target ), 0755, true );
}
file_put_contents( $target, implode( "\n", $lines ) . "\n" );
fwrite( STDOUT, sprintf( "Generated %s with %d entries.\n", $target, count( $entries ) ) );
