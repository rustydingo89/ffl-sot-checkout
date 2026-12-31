<?php
/**
 * Optional Freemius integration. Tracking is opt-in; the free plugin is fully functional without it.
 *
 * @package FflSotCheckout
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'ffl_sot_checkout_fs' ) ) {
	/**
	 * Parent Freemius instance for the free plugin.
	 *
	 * @return Freemius
	 */
	function ffl_sot_checkout_fs() {
		global $ffl_sot_checkout_fs;
		if ( ! isset( $ffl_sot_checkout_fs ) ) {
			require_once __DIR__ . '/vendor/freemius/start.php';
			$ffl_sot_checkout_fs = fs_dynamic_init(
				array(
					'id'                  => '52091',
					'slug'                => 'ffl-sot-checkout',
					'type'                => 'plugin',
					'public_key'          => 'pk_ca877d51929e6a9e6b59bad5bbde0',
					'is_premium'          => false,
					'has_premium_version' => false,
					'has_paid_plans'      => false,
					'has_addons'          => true,
					'is_org_compliant'    => true,
					'enable_anonymous'    => true,
					'menu'                => array(
						'slug'      => 'ffl-sot',
						'parent'    => array(
							'slug' => 'woocommerce',
						),
						'pricing'   => false,
						'contact'   => false,
						'support'   => false,
						'affiliate' => false,
						'account'   => false,
						'addons'    => true,
					),
				)
			);
			$fs                  = $ffl_sot_checkout_fs;
			$fs->add_filter(
				'is_submenu_visible',
				static function ( $visible, $id ) {
					return 'addons' === $id ? $visible : false;
				},
				10,
				2
			);
			// No repeated opt-in reminders, marketing or other Freemius admin notices.
			$fs->add_filter( 'show_opt_in_notice', '__return_false' );
			$fs->add_filter( 'show_admin_notice', '__return_false' );
			$fs->add_filter( 'show_deactivation_feedback_form', '__return_false' );
			$fs->add_filter( 'show_affiliate_program_notice', '__return_false' );
			$fs->add_filter( 'show_customizer_upsell', '__return_false' );
		}
		return $ffl_sot_checkout_fs;
	}
}
