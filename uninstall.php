<?php
/**
 * Uninstall: always stops the daily job; deletes data only when the owner chose that.
 *
 * @package Fairwhirl
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Clean up one site.
 */
function fairwhirl_uninstall_site() {
	global $wpdb;
	wp_clear_scheduled_hook( 'fairwhirl_daily' );
	$settings = get_option( 'fairwhirl_settings', array() );
	if ( empty( $settings['limits']['delete_data'] ) ) {
		return;
	}
	// Unused wheel coupons, in any state including the bin (used ones stay, orders refer to them). In batches, to stay light on big shops.
	$fairwhirl_statuses = array_merge( array_keys( get_post_stati() ), array( 'trash' ) );
	$fairwhirl_page     = 1;
	do {
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => $fairwhirl_statuses,
				'fields'         => 'ids',
				'posts_per_page' => 200,
				'paged'          => $fairwhirl_page,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'meta_key'       => '_fairwhirl_slice', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		$kept = 0;
		foreach ( $ids as $id ) {
			if ( 0 === (int) get_post_meta( $id, 'usage_count', true ) ) {
				wp_delete_post( $id, true );
			} else {
				++$kept;
			}
		}
		// Deleted rows drop out of the next query, so only move on past the ones that stayed.
		if ( $kept === count( $ids ) ) {
			++$fairwhirl_page;
		}
	} while ( $ids && $fairwhirl_page < 500 );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'fairwhirl_leads' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'fairwhirl_stats' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	delete_option( 'fairwhirl_settings' );
	delete_option( 'fairwhirl_db_version' );
	// Short-lived leftovers: hourly spin counters, phone photo links and admin notices.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( '_transient_fairwhirl_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_fairwhirl_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $fairwhirl_site ) {
		switch_to_blog( $fairwhirl_site );
		fairwhirl_uninstall_site();
		restore_current_blog();
	}
} else {
	fairwhirl_uninstall_site();
}
