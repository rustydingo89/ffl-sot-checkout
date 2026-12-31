<?php
/**
 * Server-side checkout validation for FFL / NFA carts.
 *
 * This is the source of truth. The block-checkout field schema and the
 * Store API cart flags only drive the UI; every order is re-validated here.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Pure validator.
 */
final class CheckoutRules {

	public const PICKUP = 'pickup';
	public const DEALER = 'dealer';

	/**
	 * @param array{has_ffl:bool,has_nfa:bool,classes:string[]} $cart        Cart summary.
	 * @param array<string,mixed>                               $fields      residence_state, eligibility, nfa_ack, dealer_name, dealer_license, dealer_city.
	 * @param string                                            $fulfillment pickup | dealer | '' (no transfer rate chosen).
	 * @param array                                             $pickup_opts See PickupPolicy::evaluate().
	 * @param string                                            $home_state  Dealer home state.
	 * @param array<string,bool>                                $skip        Fields turned off in settings and not mapped: residence_state, eligibility, nfa_ack.
	 * @return array<string,string> error code => message (untranslated English).
	 */
	public static function validate( array $cart, array $fields, string $fulfillment, array $pickup_opts, string $home_state, array $skip = array() ): array {
		$errors = array();
		if ( empty( $cart['has_ffl'] ) ) {
			return $errors;
		}
		$res = strtoupper( trim( (string) ( $fields['residence_state'] ?? '' ) ) );
		if ( empty( $skip['residence_state'] ) && ! preg_match( '/^[A-Z]{2}$/', $res ) ) {
			$errors['residence'] = 'Select your state of residence.';
		}
		if ( empty( $skip['eligibility'] ) && empty( $fields['eligibility'] ) ) {
			$errors['eligibility'] = 'Confirm the age and eligibility statement.';
		}
		if ( empty( $skip['nfa_ack'] ) && ! empty( $cart['has_nfa'] ) && empty( $fields['nfa_ack'] ) ) {
			$errors['nfa_ack'] = 'Confirm that you understand the NFA transfer requirements.';
		}
		if ( self::PICKUP !== $fulfillment && self::DEALER !== $fulfillment ) {
			$errors['fulfillment'] = 'Choose in-store pickup or shipping to your dealer for the FFL items in your cart.';
			return $errors;
		}
		if ( self::DEALER === $fulfillment ) {
			$name = trim( (string) ( $fields['dealer_name'] ?? '' ) );
			$lic  = (string) ( $fields['dealer_license'] ?? '' );
			$city = trim( (string) ( $fields['dealer_city'] ?? '' ) );
			if ( '' === $name || '' === $city ) {
				$errors['dealer'] = 'Choose your receiving dealer, or enter their name, FFL number and city/state.';
			} elseif ( ! License::is_plausible( $lic ) ) {
				$errors['dealer_license'] = 'Enter the dealer\'s full FFL number (for example 1-23-456-01-2A-12345).';
			}
		}
		$residence_unknown = ! empty( $skip['residence_state'] ) && '' === $res;
		if ( self::PICKUP === $fulfillment && ! isset( $errors['residence'] ) && ! $residence_unknown ) {
			$p = PickupPolicy::evaluate( $home_state, $res, (array) ( $cart['classes'] ?? array() ), $pickup_opts );
			if ( ! $p['allowed'] ) {
				$errors['pickup'] = self::pickup_message( $p['code'] );
			}
		}
		return $errors;
	}

	public static function pickup_message( string $code ): string {
		switch ( $code ) {
			case PickupPolicy::NONRESIDENT:
				return 'In-store pickup of these items is only available to residents of our state. Choose shipping to a licensed dealer in your state instead.';
			case PickupPolicy::PICKUP_DISABLED:
			case PickupPolicy::NO_HOME_STATE:
				return 'In-store pickup is not available for these items. Choose shipping to your dealer.';
			case PickupPolicy::NO_RESIDENCE:
				return 'Select your state of residence.';
			default:
				return '';
		}
	}

	/**
	 * Destination state for restriction checks.
	 *
	 * Door shipments use the shipping address; dealer shipments use the dealer's
	 * state; pickup uses the shop's state.
	 */
	public static function destination_state( string $fulfillment, string $shipping_state, string $dealer_city_state, string $home_state ): string {
		if ( self::DEALER === $fulfillment ) {
			if ( preg_match( '/,\s*([A-Za-z]{2})\b\s*(\d{5})?\s*$/', trim( $dealer_city_state ), $m ) ) {
				return strtoupper( $m[1] );
			}
			return strtoupper( $shipping_state );
		}
		if ( self::PICKUP === $fulfillment ) {
			return strtoupper( $home_state );
		}
		return strtoupper( $shipping_state );
	}

	/**
	 * Remove duplicate messages, and restriction messages (codes starting
	 * with "restricted_") that are already on screen as notices.
	 *
	 * @param array<string,string> $errors Errors keyed by code.
	 * @param string[]             $shown  Notice texts already queued (may be HTML-escaped).
	 * @return array<string,string>
	 */
	public static function dedupe( array $errors, array $shown = array() ): array {
		$norm = static fn( $m ) => trim( (string) preg_replace( '/\s+/', ' ', preg_replace( '/<[^>]*>/', '', html_entity_decode( (string) $m, ENT_QUOTES ) ) ) );
		$on   = array_flip( array_map( $norm, $shown ) );
		$out  = array();
		$seen = array();
		foreach ( $errors as $code => $msg ) {
			$key = $norm( $msg );
			if ( isset( $seen[ $key ] ) || ( 0 === strpos( (string) $code, 'restricted_' ) && isset( $on[ $key ] ) ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[ $code ] = $msg;
		}
		return $out;
	}
}
