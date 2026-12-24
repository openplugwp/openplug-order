<?php
/**
 * What is new: where it goes, and the order another plugin had given before.
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

add_action( 'transition_post_status', __NAMESPACE__ . '\\place_post', 10, 3 );
add_action( 'added_term_relationship', __NAMESPACE__ . '\\place_in_category', 10, 3 );
add_action( 'created_term', __NAMESPACE__ . '\\place_term', 10, 3 );
add_action( 'add_option_openplug_order', __NAMESPACE__ . '\\on_first_choice', 10, 2 );
add_action( 'update_option_openplug_order', __NAMESPACE__ . '\\on_choice', 10, 2 );

/**
 * Whether new things go to the end. At the beginning they go by themselves: their number is zero.
 *
 * @return bool
 */
function new_goes_last() {
	return 'last' === settings()->get( 'new' );
}

/**
 * The highest number in a thing.
 *
 * @param array $thing From thing().
 * @return int 0 when nothing was put in order yet.
 */
function highest( array $thing ) {
	$items = items( $thing );
	return $items ? max( array_column( $items, 'number' ) ) : 0;
}

/**
 * Puts a post at the end, when it goes online.
 *
 * @param string   $new  New status.
 * @param string   $old  Old status.
 * @param \WP_Post $post Post.
 */
function place_post( $new, $old, $post ) {
	if ( 'publish' !== $new || 'publish' === $old || $post->menu_order || ! is_ordered_type( $post->post_type ) || ! new_goes_last() ) {
		return;
	}
	$thing = thing( 'post:' . $post->post_type );
	$top   = $thing ? highest( $thing ) : 0;
	if ( $top ) {
		save_numbers( $thing, array( $post->ID => $top + 1 ) );
	}
}

/**
 * Puts a post at the end of a category with an order of its own, when it enters it.
 *
 * @param int    $post     Post ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy.
 */
function place_in_category( $post, $tt_id, $taxonomy ) {
	if ( ! new_goes_last() ) {
		return;
	}
	$type = get_post_type( $post );
	$term = $type && is_ordered_type( $type ) && can_hold( $type, $taxonomy ) ? get_term_by( 'term_taxonomy_id', $tt_id ) : null;
	if ( $term && has_own_order( $term->term_id, $type ) ) {
		$thing = thing( 'post:' . $type . ':' . $term->term_id );
		$thing && save_numbers( $thing, array( (int) $post => highest( $thing ) + 1 ) );
	}
}

/**
 * Puts a new category at the end.
 *
 * @param int    $term     Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy.
 */
function place_term( $term, $tt_id, $taxonomy ) {
	if ( ! is_ordered_taxonomy( $taxonomy ) || ! new_goes_last() ) {
		return;
	}
	$thing = thing( 'term:' . $taxonomy );
	$top   = $thing ? highest( $thing ) : 0;
	if ( $top ) {
		save_numbers( $thing, array( (int) $term => $top + 1 ) );
	}
}

/**
 * The first time the settings are saved.
 *
 * @param string $option Name.
 * @param mixed  $value  Settings.
 */
function on_first_choice( $option, $value ) {
	on_choice( array(), $value );
}

/**
 * When the order of some categories is turned on, starts from the one another plugin had given them. For posts there is
 * nothing to do: everybody uses the same field.
 *
 * @param mixed $old Settings before.
 * @param mixed $new Settings now.
 */
function on_choice( $old, $new ) {
	global $wpdb;
	$had   = is_array( $old ) && isset( $old['taxonomies'] ) ? (array) $old['taxonomies'] : array();
	$has   = is_array( $new ) && isset( $new['taxonomies'] ) ? (array) $new['taxonomies'] : array();
	$added = array_filter( array_diff( $has, $had ), 'taxonomy_exists' );
	if ( $added ) {
		$column = $wpdb->get_var( "SHOW COLUMNS FROM {$wpdb->terms} LIKE 'term_order'" ); // phpcs:ignore WordPress.DB -- Not of WordPress: some plugins add it.
		foreach ( $column ? $added : array() as $taxonomy ) {
			$thing = thing( 'term:' . $taxonomy );
			if ( ! $thing || highest( $thing ) ) {
				continue;
			}
			$numbers = array_map( 'intval', (array) wp_list_pluck( $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.term_order FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy = %s AND t.term_order > 0", $taxonomy ) ), 'term_order', 'term_id' ) ); // phpcs:ignore WordPress.DB
			save_numbers( $thing, $numbers );
		}
	}
	// What visitors see depends on nearly every setting.
	if ( $old !== $new && ! empty( $new['types'] ) + ! empty( $new['taxonomies'] ) + count( $had ) + ( is_array( $old ) && ! empty( $old['types'] ) ? 1 : 0 ) ) {
		tell_all( array( 'key' => '', 'kind' => 'post' ) );
	}
}
