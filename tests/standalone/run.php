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
if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $value ) {
		return rtrim( $value, '/\\' ) . '/';
	}
}
if ( ! function_exists( 'wp_normalize_path' ) ) {
	function wp_normalize_path( $path ) {
		return str_replace( '\\', '/', $path );
	}
}
if ( ! function_exists( 'wp_get_upload_dir' ) ) {
	function wp_get_upload_dir() {
		$base = sys_get_temp_dir() . '/lesc-standalone-uploads';
		return array( 'basedir' => $base, 'baseurl' => 'https://example.test/wp-content/uploads' );
	}
}

// Minimal WP_Error stub so error-returning code paths can be exercised.
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public function __construct( $code = '', $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
		public function get_error_message() {
			return $this->message;
		}
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

require __DIR__ . '/../../includes/class-url-validator.php';
require __DIR__ . '/../../includes/class-asset-repository.php';
require __DIR__ . '/../../includes/class-css-parser.php';
require __DIR__ . '/../../includes/class-asset-storage.php';
require __DIR__ . '/../../includes/class-remote-downloader.php';
require __DIR__ . '/../../includes/class-script-policy.php';
require __DIR__ . '/../../includes/class-font-localizer.php';
require __DIR__ . '/../../includes/class-activity-log.php';

use LESC\Url_Validator;
use LESC\Asset_Repository;
use LESC\Css_Parser;
use LESC\Asset_Storage;
use LESC\Remote_Downloader;
use LESC\Script_Policy;
use LESC\Font_Localizer;
use LESC\Activity_Log;

/** Invoke a private/protected method for white-box testing. */
function call_private( $object, $method, array $args = array() ) {
	$ref = new ReflectionMethod( $object, $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$ref->setAccessible( true );
	}
	return $ref->invokeArgs( is_object( $object ) ? $object : null, $args );
}

/** Instantiate a class without running its constructor. */
function no_ctor( $class ) {
	return ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
}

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

echo "\n== Import extraction & url() data-URL skip ==\n";
$imports = $parser->extract_imports( "@import url('https://fonts.googleapis.com/css?family=Open+Sans');", 'https://site.test/' );
check( count( $imports ) === 1 && $imports[0]['url'] === 'https://fonts.googleapis.com/css?family=Open+Sans', 'extracts @import url' );
$urls = $parser->extract_urls( "a{background:url(data:image/png;base64,AAAA)}b{background:url(https://cdn.test/x.png)}", 'https://site.test/' );
check( count( $urls ) === 1 && $urls[0]['url'] === 'https://cdn.test/x.png', 'extract_urls skips data: URLs' );

echo "\n== Storage path-traversal guard (Asset_Storage::resolve) ==\n";
$storage = no_ctor( Asset_Storage::class );
check( is_wp_error( $storage->resolve( '../../wp-config.php' ) ), 'rejects ../ traversal' );
check( is_wp_error( $storage->resolve( 'font/../../secret.txt' ) ), 'rejects embedded ../' );
check( is_wp_error( $storage->resolve( "a\0b" ) ), 'rejects null byte' );
$ok = $storage->resolve( 'font/ab/hash.woff2' );
check( is_string( $ok ) && 0 === strpos( wp_normalize_path( $ok ), wp_normalize_path( $storage->base_dir() ) ), 'valid path stays inside base dir' );
$rel = $storage->build_relative_path( 'FONT!', 'CONTENT', 'WOFF2' );
check( preg_match( '#^font/[0-9a-f]{2}/[0-9a-f]{64}\.woff2$#', $rel ) === 1, 'deterministic hashed relative path' );

echo "\n== Downloader MIME matching & redirect resolution ==\n";
$dl = no_ctor( Remote_Downloader::class );
check( call_private( $dl, 'mime_matches', array( 'font/woff2', array( 'font/' ) ) ) === true, 'family match font/ accepts font/woff2' );
check( call_private( $dl, 'mime_matches', array( 'text/html', array( 'text/css' ) ) ) === false, 'rejects text/html for css' );
check( call_private( $dl, 'mime_matches', array( '', array( 'font/' ) ) ) === true, 'empty MIME accepted (validated elsewhere)' );
check( call_private( $dl, 'detect_mime', array( 'text/css; charset=utf-8' ) ) === 'text/css', 'strips charset from content-type' );
check( call_private( $dl, 'resolve_redirect', array( 'https://a.test/css/x.css', '../fonts/f.woff2' ) ) === 'https://a.test/fonts/f.woff2', 'resolves relative redirect' );
check( call_private( $dl, 'resolve_redirect', array( 'https://a.test/x', 'https://b.test/y' ) ) === 'https://b.test/y', 'absolute redirect preserved' );
check( call_private( $dl, 'resolve_redirect', array( 'https://a.test/css/x.css', '/root.css' ) ) === 'https://a.test/root.css', 'root-relative redirect' );

echo "\n== Script policy concern detection ==\n";
$policy = no_ctor( Script_Policy::class );
check( ! empty( $policy->detect_concerns( 'https://cdn.test/sdk/loader.js?token=abc' ) ), 'flags signed/token script' );
check( ! empty( $policy->detect_concerns( 'https://www.googletagmanager.com/gtag/js?id=G-X' ) ), 'flags analytics loader' );
check( empty( $policy->detect_concerns( 'https://cdn.test/static/lib.min.js' ) ), 'clean static script has no concerns' );

echo "\n== Font extension mapping (Font_Localizer::extension_for) ==\n";
$fl = no_ctor( Font_Localizer::class );
check( call_private( $fl, 'extension_for', array( 'https://x.test/a.woff2', '' ) ) === 'woff2', 'ext from .woff2 path' );
check( call_private( $fl, 'extension_for', array( 'https://x.test/a', 'truetype' ) ) === 'ttf', 'truetype format -> ttf' );
check( call_private( $fl, 'extension_for', array( 'https://x.test/a', 'opentype' ) ) === 'otf', 'opentype format -> otf' );

echo "\n== CSS rebuild preserves metadata & escapes ==\n";
$remote  = 'https://fonts.gstatic.com/s/roboto/a.woff2';
$hostile = "https://site.test/local/a'b\")x(.woff2"; // Contains ' " ) ( that esc_css must strip.
$faces   = array(
	array(
		'family' => "'Roboto'", 'style' => 'normal', 'weight' => '400', 'stretch' => '',
		'display' => 'swap', 'unicode_range' => 'U+0-FF',
		'sources' => array( array( 'url' => $remote, 'format' => 'woff2' ) ),
	),
);
$rebuilt = call_private( $fl, 'rewrite_css_sources', array( $faces, array( $remote => $hostile ) ) );
check( strpos( $rebuilt, 'font-family:' ) !== false && strpos( $rebuilt, 'unicode-range: U+0-FF' ) !== false, 'preserves family + unicode-range' );
check( strpos( $rebuilt, "format('woff2')" ) !== false, 'preserves format()' );
// Extract the url('...') literal and confirm hostile CSS-breaking chars are gone.
preg_match( "/url\('([^\n]*?)'\)/", $rebuilt, $m );
$literal = isset( $m[1] ) ? $m[1] : '';
check( '' !== $literal && false === strpos( $literal, '"' ) && false === strpos( $literal, '(' ) && false === strpos( $literal, ')' ) && false === strpos( $literal, "'" ), 'esc_css strips quotes/parens from src URL literal' );

echo "\n== Activity log redaction ==\n";
$log = no_ctor( Activity_Log::class );
$red = call_private( $log, 'redact', array( 'fetch https://u:p@h.test/a?access_token=SECRET&x=1' ) );
check( strpos( $red, 'SECRET' ) === false, 'redacts access_token value' );
check( strpos( $red, 'u:p@' ) === false, 'redacts URL userinfo credentials' );

echo "\n----------------------------------------\n";
echo "PASSED: {$pass}   FAILED: {$fail}\n";
exit( $fail > 0 ? 1 : 0 );
