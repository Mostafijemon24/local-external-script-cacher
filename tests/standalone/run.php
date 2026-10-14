<?php
/**
 * Standalone, dependency-free verification of the security-critical pure logic.
 *
 * This harness stubs the handful of WordPress functions the targeted units call
 * and exercises the SSRF IP classifier, host normalization, URL normalization
 * and the CSS font-face parser. It runs WITHOUT a WordPress install so the core
 * safety logic can be verified in any PHP environment, including CI smoke runs.
 *
 * Usage: php tests/standalone/run.php
 *
 * @package LESC
 */

// Minimal WordPress shims used by the targeted units.
define( 'ABSPATH', __DIR__ );
if ( ! defined( 'INTL_IDNA_VARIANT_UTS46' ) ) {
	define( 'INTL_IDNA_VARIANT_UTS46', 0 );
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return -1 === $component ? parse_url( $url ) : parse_url( $url, $component );
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

require __DIR__ . '/../../includes/class-url-validator.php';
require __DIR__ . '/../../includes/class-asset-repository.php';
require __DIR__ . '/../../includes/class-css-parser.php';

use LESC\Url_Validator;
use LESC\Asset_Repository;
use LESC\Css_Parser;

$pass = 0;
$fail = 0;

/**
 * Assert helper.
 *
 * @param bool   $cond  Condition.
 * @param string $label Test label.
 */
function check( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "  ok   - {$label}\n";
	} else {
		++$fail;
		echo "  FAIL - {$label}\n";
	}
}

echo "== SSRF IP classifier (Url_Validator::is_public_ip) ==\n";
$public  = array( '8.8.8.8', '1.1.1.1', '93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946' );
$private = array(
	'127.0.0.1', '10.0.0.5', '192.168.1.1', '172.16.0.1', '169.254.169.254', // metadata.
	'0.0.0.0', '100.64.0.1', '::1', 'fc00::1', 'fe80::1', '::ffff:127.0.0.1', '224.0.0.1',
);
foreach ( $public as $ip ) {
	check( Url_Validator::is_public_ip( $ip ) === true, "public allowed: {$ip}" );
}
foreach ( $private as $ip ) {
	check( Url_Validator::is_public_ip( $ip ) === false, "private/reserved blocked: {$ip}" );
}

echo "\n== Host normalization ==\n";
check( Url_Validator::normalize_host( 'https://FONTS.googleapis.com/css?x=1' ) === 'fonts.googleapis.com', 'lowercases + extracts host from URL' );
check( Url_Validator::normalize_host( 'EXAMPLE.com' ) === 'example.com', 'lowercases bare host' );
check( Url_Validator::normalize_host( 'bad host!' ) === '', 'rejects invalid host' );
check( Url_Validator::normalize_host( '' ) === '', 'rejects empty' );

echo "\n== URL normalization & hashing (dedup) ==\n";
$a = Asset_Repository::normalize_url( 'https://Example.com/a.css#frag' );
$b = Asset_Repository::normalize_url( 'https://example.com/a.css' );
check( $a === $b, 'fragment ignored + host lowercased for dedup' );
check( Asset_Repository::url_hash( 'https://x.com/a' ) === Asset_Repository::url_hash( 'https://x.com/a#y' ), 'hash ignores fragment' );
check( Asset_Repository::normalize_url( 'https://x.com/a?b=2' ) !== Asset_Repository::normalize_url( 'https://x.com/a?b=3' ), 'query preserved (font variants differ)' );

echo "\n== CSS @font-face parsing ==\n";
$css    = "@font-face{font-family:'Roboto';font-style:normal;font-weight:400;font-display:swap;src:url(https://fonts.gstatic.com/s/roboto/v1/abc.woff2) format('woff2');unicode-range:U+0000-00FF;}";
$parser = ( new ReflectionClass( Css_Parser::class ) )->newInstanceWithoutConstructor();
$faces  = $parser->parse_font_faces( $css, 'https://fonts.googleapis.com/css?family=Roboto' );
check( count( $faces ) === 1, 'parses one @font-face' );
check( trim( $faces[0]['family'], "'\" " ) === 'Roboto', 'extracts font-family' );
check( $faces[0]['weight'] === '400', 'extracts font-weight' );
check( $faces[0]['display'] === 'swap', 'extracts font-display' );
check( $faces[0]['unicode_range'] === 'U+0000-00FF', 'extracts unicode-range' );
check( count( $faces[0]['sources'] ) === 1 && $faces[0]['sources'][0]['format'] === 'woff2', 'extracts src url + format' );
check( 0 === strpos( $faces[0]['sources'][0]['url'], 'https://fonts.gstatic.com/' ), 'resolves absolute src url' );

$rel = $parser->parse_font_faces( "@font-face{font-family:A;src:url(../fonts/a.woff2) format('woff2');}", 'https://cdn.test/css/main.css' );
check( $rel[0]['sources'][0]['url'] === 'https://cdn.test/fonts/a.woff2', 'resolves relative src url against base' );

echo "\n== Import extraction ==\n";
$imports = $parser->extract_imports( "@import url('https://fonts.googleapis.com/css?family=Open+Sans');", 'https://site.test/' );
check( count( $imports ) === 1 && $imports[0]['url'] === 'https://fonts.googleapis.com/css?family=Open+Sans', 'extracts @import url' );

echo "\n----------------------------------------\n";
echo "PASSED: {$pass}   FAILED: {$fail}\n";
exit( $fail > 0 ? 1 : 0 );
