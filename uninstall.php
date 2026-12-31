<?php
/**
 * Uninstall: remove settings, Grok data, logs and dealer tables. Product and
 * order transfer meta is removed only if "Delete product and order transfer
 * data" was enabled.
 *
 * @package FflSotCheckout
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$ffl_sot_settings = get_option( 'ffl_sot_settings', array() );
$ffl_sot_purge    = is_array( $ffl_sot_settings ) && 'yes' === ( $ffl_sot_settings['delete_data_on_uninstall'] ?? 'no' );

foreach ( array( 'ffl_sot_settings', 'ffl_sot_grok_api_key', 'ffl_sot_grok_usage', 'ffl_sot_grok_suggestions', 'ffl_sot_grok_explanations', 'ffl_sot_grok_drafts', 'ffl_sot_block_log', 'ffl_sot_dealer_list', 'ffl_sot_db_version', 'ffl_sot_flush_rewrite', 'ffl_sot_setup', 'ffl_sot_ffl_on_file', 'ffl_sot_ship_count_cleared' ) as $ffl_sot_opt ) {
	delete_option( $ffl_sot_opt );
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
foreach ( array( 'ffl_sot_dealers', 'ffl_sot_zips' ) as $ffl_sot_t ) {
	foreach ( array( '', '_new', '_old' ) as $ffl_sot_sfx ) {
		$ffl_sot_table = esc_sql( $wpdb->prefix . $ffl_sot_t . $ffl_sot_sfx );
		$wpdb->query( "DROP TABLE IF EXISTS {$ffl_sot_table}" );
	}
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_ffl\\_sot\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ffl\\_sot\\_%'" );

if ( $ffl_sot_purge ) {
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_ffl\\_sot\\_%'" );
	$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key = 'ffl_sot_class'" );
	$ffl_sot_hpos = esc_sql( $wpdb->prefix . 'wc_orders_meta' );
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ffl_sot_hpos ) ) === $ffl_sot_hpos ) {
		$wpdb->query( "DELETE FROM {$ffl_sot_hpos} WHERE meta_key LIKE '\\_ffl\\_sot\\_%' OR meta_key LIKE '\\_wc\\_other/ffl-sot/%'" );
	}
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_wc\\_other/ffl-sot/%'" );
}
// phpcs:enable
