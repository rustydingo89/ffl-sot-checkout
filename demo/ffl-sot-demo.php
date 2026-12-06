<?php
/**
 * Plugin Name: FFL/SOT Checkout — LOCAL DEMO ONLY
 * Description: Adds two fake US "states" (YY, ZZ) and an offline stand-in for the xAI API so screenshots can be taken without a key. Never install on a real store.
 *
 * Copy to wp-content/mu-plugins/ on a throwaway local site only.
 *
 * @package FflSotCheckout
 */

defined( 'ABSPATH' ) || exit;

if ( 'local' !== wp_get_environment_type() ) {
	return; // Refuse to run anywhere but a local environment.
}

add_filter(
	'woocommerce_states',
	static function ( $states ) {
		$states['US']['YY'] = 'Demoland (fake)';
		$states['US']['ZZ'] = 'Examplestate (fake)';
		return $states;
	}
);

/**
 * Offline fixture for https://api.x.ai/v1/responses.
 *
 * Builds a Responses-API-shaped payload from simple keyword rules. Every
 * reason/explanation says it is a fixture, so screenshots stay honest.
 */
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( 0 !== strpos( (string) $url, 'https://api.x.ai/' ) || ! defined( 'FFL_SOT_DEMO_FIXTURE' ) ) {
			return $pre;
		}
		$body  = json_decode( (string) ( $args['body'] ?? '' ), true );
		$input = json_decode( (string) ( $body['input'] ?? '' ), true );
		$ins   = (string) ( $body['instructions'] ?? '' );
		$text  = '';
		if ( isset( $input['products'][0]['product_id'] ) ) {
			$out = array();
			foreach ( $input['products'] as $p ) {
				$t = strtolower( $p['title'] . ' ' . $p['text'] . ' ' . implode( ' ', $p['categories'] ) );
				$rules = array(
					array( '/optic|sight|holster|case|bag|sling|red dot/', 'accessory', 0.86, 'Accessory with no regulated parts.' ),
					array( '/suppressor|silencer|muffler/', 'suppressor', 0.97, 'Text describes a firearm suppressor, an NFA item.' ),
					array( '/short.barrel|sbr|10\.5|11\.5|pistol caliber carbine with 8/', 'sbr', 0.71, 'Barrel length suggests an SBR, but the text is ambiguous about the overall configuration.' ),
					array( '/lower receiver|stripped lower|frame only/', 'receiver', 0.93, 'A stripped lower receiver is the regulated part.' ),
					array( '/pistol|revolver|handgun/', 'handgun', 0.92, 'Complete handgun described.' ),
					array( '/shotgun|rifle|carbine|lever.action|bolt.action/', 'long_gun', 0.9, 'Complete rifle or shotgun described.' ),
					array( '/magazine|mag\b/', 'magazine', 0.88, 'Detachable magazine.' ),
					array( '/ammo|ammunition|rounds|cartridge/', 'ammo', 0.9, 'Ammunition.' ),
					array( '/muzzleloader|black powder/', 'accessory', 0.45, 'Muzzleloader: often not a firearm under federal law, but state rules vary. Dealer should decide.' ),
				);
				$hit = array( '', 0.3, 'Not enough information in the text.' );
				foreach ( $rules as $r ) {
					if ( preg_match( $r[0], $t ) ) {
						$hit = array( $r[1], $r[2], $r[3] );
						break;
					}
				}
				$out[] = array(
					'product_id'   => $p['product_id'],
					'class'        => $hit[0],
					'ffl_required' => in_array( $hit[0], array( 'handgun', 'long_gun', 'receiver', 'suppressor', 'sbr' ), true ),
					'nfa'          => in_array( $hit[0], array( 'suppressor', 'sbr' ), true ),
					'confidence'   => $hit[1],
					'reason'       => '[demo fixture] ' . $hit[2],
				);
			}
			$text = "```json\n" . wp_json_encode( array( 'suggestions' => $out ) ) . "\n```";
		} elseif ( false !== strpos( $ins, 'checklist' ) ) {
			$text = "[demo fixture: offline stand-in, not a real Grok response]\n1. Before you order: confirm NFA items are legal where you live and that you can receive them. [YOUR CONTACT METHOD]\n2. Choose individual or trust ownership. If a trust, have [TRUST DOCUMENTS] ready.\n3. Place your order; we hold the item at [YOUR SHOP NAME].\n4. Visit us for photos and fingerprints: [HOW YOU COLLECT THEM].\n5. The dealer will submit your application. Typical waits vary; we will update you.\n6. When approved, we contact you to schedule pickup during [YOUR STORE HOURS].\n7. Bring a valid government-issued photo ID.\n\nReview this with your compliance counsel before publishing.";
		} elseif ( false !== strpos( $ins, 'FAQ' ) ) {
			$text = "[demo fixture: offline stand-in, not a real Grok response]\nQ: Can you ship a firearm to my house?\nA: No. Firearms ship to a licensed dealer you choose, or you can pick up in store.\n\nQ: What does a transfer cost?\nA: [TRANSFER FEE] for pickup; your receiving dealer may charge their own fee.\n\nReview this with your compliance counsel before publishing.";
		} elseif ( isset( $input['items'] ) ) {
			$open = array();
			if ( empty( $input['ffl_copy_on_file'] ) ) {
				$open[] = 'a copy of the receiving dealer\'s FFL';
			}
			if ( empty( $input['sot_confirmed'] ) && in_array( 'suppressor', array_column( $input['items'], 'class' ), true ) ) {
				$open[] = 'confirmation of the dealer\'s SOT status';
			}
			$text = sprintf(
				"[demo fixture: offline stand-in, not a real Grok response]\nThis order passed the server-side checks: the buyer resides in %s, the item ships to a dealer in %s that matched the imported ATF list, and none of the %d store rules for those states apply to a %s.\nStill open before shipping: %s.\nIf the buyer had been a resident of ZZ, store rule example-nfa-state-a (scope: either) would have blocked this item even with a dealer in %s.\nCheck: rule example-nfa-state-a is an EXAMPLE rule on a fake state; replace it after review with counsel.",
				(string) $input['residence_state'],
				(string) $input['dealer_state'],
				count( (array) $input['rules_for_these_states'] ),
				implode( ', ', array_column( $input['items'], 'class' ) ),
				$open ? implode( ' and ', $open ) : 'nothing',
				(string) $input['dealer_state']
			);
		} else {
			$rules = wp_list_pluck( (array) ( $input['matched_rules'] ?? $input['rules_for_these_states'] ?? array() ), 'id' );
			$text  = sprintf(
				"[demo fixture: offline stand-in, not a real Grok response]\nThe cart was blocked by the store rule %s. It matched because the item class (%s) is listed in the rule and the %s state %s is covered by the rule's scope. The customer could choose a dealer outside the covered area only if the rule's scope is destination-only.\nCheck: confirm the rule's states and scope match your counsel's advice.",
				$rules ? implode( ', ', $rules ) : '(none)',
				implode( ', ', (array) ( $input['classes'] ?? array_column( (array) ( $input['items'] ?? array() ), 'class' ) ) ),
				! empty( $input['residence_state'] ) ? 'residence' : 'destination',
				(string) ( $input['residence_state'] ?? $input['destination'] ?? '' )
			);
		}
		$payload = array(
			'id'     => 'resp_demo_fixture',
			'model'  => 'demo-fixture (offline)',
			'output' => array(
				array(
					'type'    => 'message',
					'role'    => 'assistant',
					'content' => array( array( 'type' => 'output_text', 'text' => $text ) ),
				),
			),
		);
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $payload ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
