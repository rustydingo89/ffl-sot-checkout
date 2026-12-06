<?php
/**
 * Grok tool (c): drafts of the dealer's own NFA (Form 4) checklist and a
 * customer FAQ, built from the plugin's settings and the admin's notes.
 *
 * Drafts are placeholders-first templates. Nothing is published until the
 * admin edits it and clicks "Use as NFA checklist" (or copies the FAQ).
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok;

use FflSotCheckout\Core\GrokParser;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Copy drafts.
 */
final class CopyDrafts {

	public const OPTION = 'ffl_sot_grok_drafts';
	public const KINDS  = array( 'checklist', 'faq' );

	public static function init(): void {
		add_action( 'admin_post_ffl_sot_grok_draft', array( __CLASS__, 'handle_draft' ) );
		add_action( 'admin_post_ffl_sot_use_checklist', array( __CLASS__, 'handle_use' ) );
	}

	public static function drafts(): array {
		$d = get_option( self::OPTION, array() );
		return is_array( $d ) ? $d : array();
	}

	public static function instructions( string $kind ): string {
		$common = "You draft customer-facing copy for a US firearms dealer's own website. The dealer will edit it before use.\n"
			. "Hard rules:\n"
			. "- Write a template. Wherever a dealer-specific fact is needed (hours, fees, wait times, how they collect fingerprints or photos, contact method) put a bracketed placeholder like [YOUR STORE HOURS]. Never invent fees, times or phone numbers.\n"
			. "- Do not name any company, software, app or service, and do not describe how to use any government or third-party online filing system step by step. Say 'the dealer will submit your application' instead.\n"
			. "- Do not state legal conclusions or give legal advice. End with the line: 'Review this with your compliance counsel before publishing.'\n"
			. "- Plain text with simple numbered or dashed lists. No markdown headings, no bold.\n";
		if ( 'checklist' === $kind ) {
			return $common . 'Task: a dealer-fillable checklist for a customer buying an NFA item (for example a suppressor) on an ATF Form 4 transfer through this dealer. Cover: before you order, what to bring, the application and waiting period in general terms, what happens when it is approved, and pickup. 10-16 items.';
		}
		return $common . 'Task: a customer FAQ (8-10 questions with short answers) about buying firearms and NFA items from this store online: shipping to a dealer, in-store pickup, residency, transfer fees, how long NFA transfers take in general terms, and what to expect at pickup.';
	}

	/** Non-personal shop facts from settings. */
	public static function facts( string $notes ): array {
		$fees = Settings::fees();
		$opts = Settings::pickup_opts();
		return array(
			'home_state'                       => Settings::home_state(),
			'in_store_pickup'                  => $opts['pickup_enabled'],
			'out_of_state_long_gun_pickup'     => $opts['pickup_enabled'] && Settings::yes( 'allow_nonresident_long_gun' ),
			'transfer_fees_set'                => array_filter( $fees ) ? 'yes (use [TRANSFER FEE] placeholders)' : 'no',
			'fee_mode'                         => (string) Settings::get( 'fee_mode' ),
			'dealer_copies_collected_by_email' => '' !== (string) Settings::get( 'documents_email' ),
			'dealer_notes'                     => GrokParser::redact( mb_substr( $notes, 0, 1500 ) ),
		);
	}

	public static function handle_draft(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		check_admin_referer( 'ffl_sot_grok_draft' );
		$kind         = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$kind         = in_array( $kind, self::KINDS, true ) ? $kind : 'checklist';
		$notes        = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
		$r            = Client::respond( self::instructions( $kind ), wp_json_encode( self::facts( $notes ) ), 1800 );
		$all          = self::drafts();
		$all[ $kind ] = array(
			'ok'    => $r['ok'],
			'text'  => $r['ok'] ? mb_substr( sanitize_textarea_field( $r['text'] ), 0, 8000 ) : $r['error'],
			'model' => $r['model'],
			'time'  => time(),
			'notes' => $notes,
		);
		update_option( self::OPTION, $all, false );
		wp_safe_redirect( admin_url( 'admin.php?page=ffl-sot&tab=grok&draft=' . $kind ) . '#ffl-sot-drafts' );
		exit;
	}

	public static function handle_use(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		check_admin_referer( 'ffl_sot_use_checklist' );
		$text = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
		Settings::update( array( 'nfa_checklist' => $text ) );
		wp_safe_redirect( admin_url( 'admin.php?page=ffl-sot&tab=grok&used=1' ) . '#ffl-sot-drafts' );
		exit;
	}

	public static function render(): void {
		$d = self::drafts();
		echo '<h2 id="ffl-sot-drafts">' . esc_html__( 'Draft your NFA checklist and customer FAQ', 'ffl-sot-checkout' ) . '</h2>';
		echo '<p class="ffl-sot-disclosure">' . esc_html( Client::disclosure() ) . '</p>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['used'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved as the NFA checklist shown on NFA pickup orders.', 'ffl-sot-checkout' ) . '</p></div>';
		}
		foreach ( self::KINDS as $kind ) {
			$title = 'checklist' === $kind ? __( 'NFA (Form 4) customer checklist', 'ffl-sot-checkout' ) : __( 'Customer FAQ', 'ffl-sot-checkout' );
			$cur   = $d[ $kind ] ?? null;
			echo '<div class="ffl-sot-card"><h3>' . esc_html( $title ) . '</h3>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'ffl_sot_grok_draft' );
			echo '<input type="hidden" name="action" value="ffl_sot_grok_draft"><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '">';
			echo '<p><label>' . esc_html__( 'Your notes for the draft (optional; no customer details):', 'ffl-sot-checkout' ) . '<br><textarea name="notes" rows="3" class="large-text" placeholder="' . esc_attr__( 'e.g. we take fingerprints in store by appointment; we text when approvals arrive', 'ffl-sot-checkout' ) . '">' . esc_textarea( $cur['notes'] ?? '' ) . '</textarea></label></p>';
			echo '<p><button class="button"' . disabled( ! Client::available(), true, false ) . '>' . esc_html( $cur ? __( 'Regenerate draft', 'ffl-sot-checkout' ) : __( 'Generate draft', 'ffl-sot-checkout' ) ) . '</button></p></form>';
			if ( $cur ) {
				if ( empty( $cur['ok'] ) ) {
					echo '<div class="notice notice-error inline"><p>' . esc_html( $cur['text'] ) . '</p></div>';
				} else {
					/* translators: 1: model, 2: date. */
					echo '<p class="description">' . esc_html( sprintf( __( 'Draft from %1$s, %2$s. Edit before using.', 'ffl-sot-checkout' ), $cur['model'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $cur['time'] ) ) ) . '</p>';
					if ( 'checklist' === $kind ) {
						echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
						wp_nonce_field( 'ffl_sot_use_checklist' );
						echo '<input type="hidden" name="action" value="ffl_sot_use_checklist"><textarea name="text" rows="14" class="large-text code">' . esc_textarea( $cur['text'] ) . '</textarea>';
						echo '<p><button class="button button-primary">' . esc_html__( 'Use as NFA checklist (after my edits)', 'ffl-sot-checkout' ) . '</button></p></form>';
					} else {
						echo '<textarea rows="14" class="large-text code" readonly>' . esc_textarea( $cur['text'] ) . '</textarea><p class="description">' . esc_html__( 'Copy into a page once you have reviewed it.', 'ffl-sot-checkout' ) . '</p>';
					}
				}
			}
			echo '</div>';
		}
	}
}
