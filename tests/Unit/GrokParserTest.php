<?php
/**
 * Grok response parsing: nothing from the model is trusted.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\GrokParser as G;
use PHPUnit\Framework\TestCase;

final class GrokParserTest extends TestCase {

	public function test_output_text_from_responses_payload(): void {
		$payload = array(
			'output' => array(
				array( 'type' => 'reasoning', 'summary' => array() ),
				array(
					'type'    => 'message',
					'content' => array(
						array( 'type' => 'output_text', 'text' => 'Hello ' ),
						array( 'type' => 'output_text', 'text' => 'world' ),
					),
				),
			),
		);
		$this->assertSame( 'Hello world', G::output_text( $payload ) );
		$this->assertSame( 'x', G::output_text( array( 'output_text' => 'x' ) ) );
		$this->assertSame( '', G::output_text( array() ) );
	}

	public function test_json_from_text(): void {
		$this->assertSame( array( 'a' => 1 ), G::json_from_text( "```json\n{\"a\":1}\n```" ) );
		$this->assertSame( array( 'a' => 1 ), G::json_from_text( 'Sure! {"a":1}' ) );
		$this->assertNull( G::json_from_text( 'no json here' ) );
	}

	public function test_suggestions_are_validated(): void {
		$data = array(
			'suggestions' => array(
				array( 'product_id' => 5, 'class' => 'suppressor', 'confidence' => 0.97, 'reason' => 'Says suppressor.' ),
				array( 'product_id' => 6, 'class' => 'handgun', 'confidence' => 85, 'reason' => str_repeat( 'long ', 200 ) ),
				array( 'product_id' => 7, 'class' => 'rocket', 'confidence' => 250, 'ffl_required' => true ),
				array( 'product_id' => 999, 'class' => 'handgun', 'confidence' => 1 ),
				array( 'product_id' => 5, 'class' => 'ammo', 'confidence' => 1 ),
				'garbage',
			),
		);
		$s = G::suggestions( $data, array( 5, 6, 7 ) );
		$this->assertCount( 3, $s, 'unknown ids, duplicates and garbage are dropped' );
		$this->assertSame( 'suppressor', $s[0]['class'] );
		$this->assertTrue( $s[0]['nfa'] );
		$this->assertTrue( $s[0]['ffl_required'] );
		$this->assertSame( 0.85, $s[1]['confidence'], '0-100 scale converted' );
		$this->assertLessThanOrEqual( 300, mb_strlen( $s[1]['reason'] ) );
		$this->assertSame( '', $s[2]['class'], 'invalid class cleared' );
		$this->assertTrue( $s[2]['ffl_required'], 'model may still flag FFL' );
		$this->assertSame( 1.0, $s[2]['confidence'], 'clamped' );
	}

	public function test_suggestions_accept_bare_list_and_reject_scalars(): void {
		$this->assertCount( 1, G::suggestions( array( array( 'id' => 1, 'class' => 'ammo', 'confidence' => 0.5 ) ), array( 1 ) ) );
		$this->assertSame( array(), G::suggestions( 'nope', array( 1 ) ) );
		$this->assertSame( array(), G::suggestions( null, array( 1 ) ) );
	}

	public function test_redact(): void {
		$in  = 'Call 555-010-0123 or (555) 010 0199, mail a@b.example, FFL 9-00-001-01-6A-00001 or 900001016A00001.';
		$out = G::redact( $in );
		$this->assertStringNotContainsString( '555', $out );
		$this->assertStringNotContainsString( 'a@b.example', $out );
		$this->assertStringNotContainsString( '00001', $out );
		$this->assertStringContainsString( '[email]', $out );
		$this->assertStringContainsString( '[phone]', $out );
		$this->assertStringContainsString( '[ffl]', $out );
		$this->assertSame( 'Demo .308 rifle, 20 inch barrel', G::redact( 'Demo .308 rifle, 20 inch barrel' ) );
	}

	public function test_clip(): void {
		$this->assertSame( 'a b', G::clip( "<b>a</b>\n\n b", 10 ) );
		$this->assertSame( 10, mb_strlen( G::clip( str_repeat( 'x', 50 ), 10 ) ) );
	}
}
