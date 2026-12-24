<?php
/**
 * Removes the settings and the order of the categories. The order of pages and posts is in the field WordPress has
 * for it, "Order", and stays: other plugins and themes may be using it.
 *
 * @package OpenPlug\Order
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/leave.php';

( static function () {
	global $wpdb;
	foreach ( is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
		$site && switch_to_blog( $site );
		delete_option( 'openplug_order' );
		delete_option( 'openplug_order_last' );
		// phpcs:disable WordPress.DB -- One by one, thousands would not end in time.
		$wpdb->query( "UPDATE {$wpdb->term_relationships} r INNER JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id INNER JOIN {$wpdb->termmeta} m ON m.term_id = x.term_id SET r.term_order = 0 WHERE m.meta_key LIKE '\_openplug\_order\_in\_%'" );
		$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '\_openplug\_order%'" );
		// phpcs:enable
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%openplug\_order\_%'" ); // phpcs:ignore WordPress.DB -- Messages nobody looked at.
		$site && restore_current_blog();
	}
	wp_cache_flush(); // The order was removed behind the back of WordPress.
} )();
