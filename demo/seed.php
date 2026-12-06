<?php
/**
 * Seed a throwaway LOCAL WooCommerce site with obviously fake demo data.
 *
 *   wp eval-file demo/seed.php
 *
 * Never run against a real store.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\ExampleRules;
use FflSotCheckout\Products;
use FflSotCheckout\Settings;

if ( 'local' !== wp_get_environment_type() ) {
	WP_CLI::error( 'Refusing to seed: WP_ENVIRONMENT_TYPE is not "local".' );
}

$cat = static function ( string $name, string $class = '' ) {
	$t = term_exists( $name, 'product_cat' );
	$t = $t ? $t : wp_insert_term( $name, 'product_cat' );
	$id = (int) ( is_array( $t ) ? $t['term_id'] : $t );
	if ( $class ) {
		update_term_meta( $id, Products::TERM_CLASS, $class );
	}
	return $id;
};
$cats = array(
	'Handguns'    => $cat( 'Handguns', 'handgun' ),
	'Rifles'      => $cat( 'Rifles & Shotguns', 'long_gun' ),
	'Suppressors' => $cat( 'Suppressors', 'suppressor' ),
	'Magazines'   => $cat( 'Magazines', 'magazine' ),
	'Ammo'        => $cat( 'Ammunition', 'ammo' ),
	'Gear'        => $cat( 'Gear', 'accessory' ),
	'New'         => $cat( 'New arrivals (untagged)' ),
);

$make = static function ( string $name, string $price, int $cat, string $desc, array $meta = array() ) {
	$found = get_posts( array( 'post_type' => 'product', 'title' => $name, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
	$p     = $found ? wc_get_product( $found[0] ) : new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_regular_price( $price );
	$p->set_status( 'publish' );
	$p->set_category_ids( array( $cat ) );
	$p->set_short_description( $desc );
	$p->set_manage_stock( false );
	foreach ( $meta as $k => $v ) {
		$p->update_meta_data( $k, $v );
	}
	$p->save();
	return $p->get_id();
};

$ids = array(
	'pistol'   => $make( 'Demo Compact 9mm Pistol (FAKE)', '499', $cats['Handguns'], 'Fictional striker-fired pistol for the plugin demo.' ),
	'rifle'    => $make( 'Demo Bolt-Action Rifle .308 (FAKE)', '799', $cats['Rifles'], 'Fictional hunting rifle for the plugin demo.' ),
	'can'      => $make( 'Demo .30 Cal Suppressor (FAKE)', '899', $cats['Suppressors'], 'Fictional rifle suppressor for the plugin demo.' ),
	'mag'      => $make( 'Demo 30-Round Magazine (FAKE)', '19', $cats['Magazines'], 'Fictional 30-round magazine.', array( Products::META_CAPACITY => '30' ) ),
	'ammo'     => $make( 'Demo 9mm Ammo, 50 rounds (FAKE)', '18', $cats['Ammo'], 'Fictional practice ammunition.' ),
	'bag'      => $make( 'Demo Range Bag (FAKE)', '49', $cats['Gear'], 'Fictional range bag with no regulated parts.' ),
	// Untagged arrivals for the Grok suggestion screen.
	'u1'       => $make( 'Demo Lever-Action .357 Carbine (FAKE)', '1099', $cats['New'], 'Fictional lever-action carbine, 16 inch barrel.' ),
	'u2'       => $make( 'Demo Pistol Red Dot Optic (FAKE)', '249', $cats['New'], 'Fictional red dot sight for slide mounting.' ),
	'u3'       => $make( 'Demo 12ga Pump Shotgun 18.5in (FAKE)', '429', $cats['New'], 'Fictional pump-action shotgun.' ),
	'u4'       => $make( 'Demo AR-Style Stripped Lower Receiver (FAKE)', '89', $cats['New'], 'Fictional stripped lower receiver, no parts kit.' ),
	'u5'       => $make( 'Demo 11.5in Rifle-Caliber Build (FAKE)', '1299', $cats['New'], 'Fictional 11.5 inch barreled build with stock.' ),
	'u6'       => $make( 'Demo .22 Rimfire Suppressor (FAKE)', '349', $cats['New'], 'Fictional rimfire suppressor.' ),
	'u7'       => $make( 'Demo .50 Cal Muzzleloader (FAKE)', '399', $cats['New'], 'Fictional inline black powder muzzleloader.' ),
	'u8'       => $make( 'Demo Mystery Box (FAKE)', '25', $cats['New'], 'Assorted items.' ),
);
Products::flush_cache();

Settings::update(
	array(
		'shop_name'                  => 'Demo Range & Supply (FAKE)',
		'home_state'                 => 'YY',
		'shop_city'                  => 'Demoville',
		'shop_zip'                   => '00101',
		'pickup_enabled'             => 'yes',
		'allow_nonresident_long_gun' => 'no',
		'own_license'                => '9-00-001-01-9Z-00099',
		'documents_email'            => 'transfers@example.test',
		'fee_pickup'                 => '0',
		'fee_handgun'                => '25',
		'fee_long_gun'               => '25',
		'fee_nfa'                    => '50',
		'restrictions_enabled'       => 'yes',
		'restriction_rules'          => wp_json_encode( ExampleRules::rules() ),
		'restrictions_reviewed_on'   => '',
		'grok_enabled'               => 'yes',
		'grok_daily_limit'           => '50',
	)
);
update_option( Settings::KEY_OPTION, 'demo-placeholder-not-a-key', false );

// Store basics.
update_option( 'woocommerce_default_country', 'US:YY' );
update_option( 'woocommerce_currency', 'USD' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_store_pages_only', 'no' );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Pay at pickup / invoice (demo)' ) );

// One "everywhere" zone with a flat rate for non-FFL items.
$zones = WC_Shipping_Zones::get_zones();
if ( ! $zones ) {
	$z = new WC_Shipping_Zone();
	$z->set_zone_name( 'United States (demo)' );
	$z->add_location( 'US', 'country' );
	$z->save();
	$iid = $z->add_shipping_method( 'flat_rate' );
	update_option( 'woocommerce_flat_rate_' . $iid . '_settings', array( 'title' => 'Standard shipping', 'cost' => '9.95', 'tax_status' => 'none' ) );
}

// A classic-checkout page for testing the shortcode path.
if ( ! get_page_by_path( 'classic-checkout' ) ) {
	wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Classic checkout', 'post_name' => 'classic-checkout', 'post_content' => '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->' ) );
}

WP_CLI::success( 'Seeded ' . count( $ids ) . ' fake products: ' . wp_json_encode( $ids ) );
