<?php
/**
 * Generates languages/wp-rest-api-toolkit.pot by scanning PHP files for gettext calls.
 * Usage: php bin/make-pot.php   (or use `wp i18n make-pot . languages/wp-rest-api-toolkit.pot` with WP-CLI)
 *
 * @package WPRAT
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$root    = dirname( __DIR__ );
$strings = array();
$it      = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$path = $file->getPathname();
	if ( substr( $path, -4 ) !== '.php' || preg_match( '#/(vendor|tests|bin|node_modules)/#', $path ) ) {
		continue;
	}
	$src = file_get_contents( $path );
	$rel = ltrim( str_replace( $root, '', $path ), '/' );
	if ( preg_match_all( "/\\b(__|esc_html__|esc_attr__|esc_html_e|esc_attr_e|_e)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'wp-rest-api-toolkit'/", $src, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[2] as $hit ) {
			$line = substr_count( substr( $src, 0, $hit[1] ), "\n" ) + 1;
			$strings[ stripslashes( $hit[0] ) ]['refs'][] = "$rel:$line";
		}
	}
	if ( preg_match_all( "/\\b_n\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'((?:[^'\\\\]|\\\\.)*)'/", $src, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[1] as $i => $hit ) {
			$line = substr_count( substr( $src, 0, $hit[1] ), "\n" ) + 1;
			$strings[ stripslashes( $hit[0] ) ]['refs'][]  = "$rel:$line";
			$strings[ stripslashes( $hit[0] ) ]['plural'] = stripslashes( $m[2][ $i ][0] );
		}
	}
}
$esc = static fn( $s ) => str_replace( array( '\\', '"', "\n" ), array( '\\\\', '\\"', '\\n' ), $s );
preg_match( "/^ \\* Version:\\s*(\\S+)/m", (string) file_get_contents( dirname( __DIR__ ) . "/wp-rest-api-toolkit.php" ), $wprat_m );
$wprat_version = $wprat_m[1] ?? "dev";
$out = "# Copyright (C) " . gmdate( 'Y' ) . " WP REST API Toolkit Contributors\n# This file is distributed under the GPL-2.0-or-later.\nmsgid \"\"\nmsgstr \"\"\n\"Project-Id-Version: WP REST API Toolkit " . $wprat_version . "\\n\"\n\"MIME-Version: 1.0\\n\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Content-Transfer-Encoding: 8bit\\n\"\n\"POT-Creation-Date: " . gmdate( 'Y-m-d H:i+0000' ) . "\\n\"\n\"X-Domain: wp-rest-api-toolkit\\n\"\n\n";
foreach ( $strings as $msg => $info ) {
	$out .= '#: ' . implode( ' ', array_unique( $info['refs'] ) ) . "\n";
	if ( false !== strpos( $msg, '%' ) ) {
		$out .= "#, php-format\n";
	}
	$out .= 'msgid "' . $esc( $msg ) . "\"\n";
	if ( isset( $info['plural'] ) ) {
		$out .= 'msgid_plural "' . $esc( $info['plural'] ) . "\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n\n";
	} else {
		$out .= "msgstr \"\"\n\n";
	}
}
file_put_contents( $root . '/languages/wp-rest-api-toolkit.pot', $out );
echo count( $strings ) . " strings written.\n";
