<?php
/**
 * What comes here from other plugins. The page that does it is in move.php.
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

/**
 * What other plugins put in order. The numbers are those of WordPress, and stay: only which lists follow them is copied.
 *
 * @return array[] See sdk/INTERFACE.md.
 */
function moves() {
	$moves   = array();
	$brought = (array) settings()->get( '_brought' );
	foreach ( array(
		'scporder' => array( 'Simple Custom Post Order', 'simple-custom-post-order/simple-custom-post-order.php', 'scporder_options' ),
		'hicpo'    => array( 'Intuitive Custom Post Order', 'intuitive-custom-post-order/intuitive-custom-post-order.php', 'hicpo_options' ),
	) as $id => $plugin ) {
		$theirs = get_option( $plugin[2] );
		$types  = array_values( array_intersect( isset( $theirs['objects'] ) ? (array) $theirs['objects'] : array(), array_keys( available_types() ) ) );
		$taxes  = array_values( array_intersect( isset( $theirs['tags'] ) ? (array) $theirs['tags'] : array(), array_keys( available_taxonomies() ) ) );
		if ( ! $types && ! $taxes ) {
			continue;
		}
		$moves[ $id ] = array(
			'name'  => $plugin[0],
			'files' => array( $plugin[1] ),
			/* translators: %s: names of kinds of content. */
			'what'  => sprintf( __( 'The order of: %s', 'openplug-order' ), implode( ', ', array_merge( array_intersect_key( available_types(), array_flip( $types ) ), array_intersect_key( available_taxonomies(), array_flip( $taxes ) ) ) ) ),
			'left'  => in_array( $id, $brought, true ) ? 0 : 1,
			'url'   => settings()->url(),
			'copy'  => static function () use ( $id, $types, $taxes ) {
				global $wpdb;
				foreach ( $taxes as $taxonomy ) { // Theirs is in a column they added to the table of the categories.
					$quiet = $wpdb->suppress_errors();
					$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.term_order FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy = %s ORDER BY t.term_order, t.name", $taxonomy ) ); // phpcs:ignore WordPress.DB
					$wpdb->suppress_errors( $quiet );
					$thing = thing( 'term:' . $taxonomy );
					if ( $rows && $thing && ! is_wp_error( $thing ) && ! is_ordered_taxonomy( $taxonomy ) ) {
						$numbers = array();
						foreach ( $rows as $place => $row ) {
							$numbers[ (int) $row->term_id ] = $place + 1;
						}
						save_numbers( $thing, $numbers );
					}
				}
				settings()->update(
					array(
						'types'      => array_values( array_unique( array_merge( (array) settings()->get( 'types' ), $types ) ) ),
						'taxonomies' => array_values( array_unique( array_merge( (array) settings()->get( 'taxonomies' ), $taxes ) ) ),
						'_brought'   => array_values( array_unique( array_merge( (array) settings()->get( '_brought' ), array( $id ) ) ) ),
					)
				);
				return true;
			},
		);
	}
	return $moves + Move::same(
		array( 'Post Types Order' => array( 'post-types-order/post-types-order.php' ) ),
		__( 'The order it made stays. In OPOrder, choose the lists that follow it before turning it off.', 'openplug-order' )
	);
}
