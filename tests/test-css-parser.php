<?php
/**
 * CSS parser tests.
 *
 * @package LESC
 */

use LESC\Css_Parser;
use LESC\Plugin;

/**
 * @covers \LESC\Css_Parser
 */
class Test_Css_Parser extends WP_UnitTestCase {

	/**
	 * Parser instance.
	 *
	 * @var Css_Parser
	 */
	private $parser;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		$this->parser = new Css_Parser( Plugin::instance() );
	}

	/**
	 * Parses a Google-Fonts-style @font-face block, preserving metadata.
	 */
	public function test_parses_font_face() {
		$css   = "@font-face{font-family:'Roboto';font-style:normal;font-weight:400;font-display:swap;src:url(https://fonts.gstatic.com/s/roboto/v1/a.woff2) format('woff2');unicode-range:U+0-FF;}";
		$faces = $this->parser->parse_font_faces( $css, 'https://fonts.googleapis.com/css' );
		$this->assertCount( 1, $faces );
		$this->assertSame( '400', $faces[0]['weight'] );
		$this->assertSame( 'swap', $faces[0]['display'] );
		$this->assertSame( 'U+0-FF', $faces[0]['unicode_range'] );
		$this->assertSame( 'woff2', $faces[0]['sources'][0]['format'] );
	}

	/**
	 * Resolves relative src URLs, collapsing ../ segments.
	 */
	public function test_resolves_relative_src() {
		$faces = $this->parser->parse_font_faces(
			"@font-face{font-family:A;src:url(../fonts/a.woff2) format('woff2');}",
			'https://cdn.test/css/main.css'
		);
		$this->assertSame( 'https://cdn.test/fonts/a.woff2', $faces[0]['sources'][0]['url'] );
	}

	/**
	 * Ignores data: URLs.
	 */
	public function test_ignores_data_urls() {
		$urls = $this->parser->extract_urls( "a{background:url(data:image/png;base64,xxx)}", 'https://x.test/' );
		$this->assertCount( 0, $urls );
	}

	/**
	 * Extracts @import references.
	 */
	public function test_extracts_imports() {
		$imports = $this->parser->extract_imports( "@import url('https://fonts.googleapis.com/css?family=A');", 'https://x.test/' );
		$this->assertCount( 1, $imports );
		$this->assertSame( 'https://fonts.googleapis.com/css?family=A', $imports[0]['url'] );
	}
}
