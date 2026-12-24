<?php
/**
 * What can be put in order: content types, categories of any kind, and what is inside one category.
 *
 * Each has a key: post:project (all the projects), post:project:12 (the projects of category 12), term:genre (the genres).
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Content types that people see in the dashboard.
 *
 * @return string[] Name, by type.
 */
function available_types() {
	$types = array();
	foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
		if ( ( $type->_builtin && ! in_array( $type->name, array( 'post', 'page' ), true ) ) || preg_match( '/^(?:wp_|acf-|shop_|openplug_)/', $type->name ) ) {
			continue; // Parts of the site, orders, fields: no page lists them.
		}
		$types[ $type->name ] = $type->labels->name;
	}

	/**
	 * Filters the content types that can be put in order.
	 *
	 * @param string[] $types Name, by type.
	 */
	return (array) apply_filters( 'openplug_order_types', $types );
}

/**
 * Kinds of categories that people see in the dashboard. Those a shop puts in order by itself are left to it.
 *
 * @return string[] Name, by taxonomy.
 */
function available_taxonomies() {
	$shop       = class_exists( 'WooCommerce', false ) ? (array) apply_filters( 'woocommerce_sortable_taxonomies', array( 'product_cat' ) ) : array(); // phpcs:ignore WordPress.NamingConventions -- Of the shop.
	$taxonomies = array();
	foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy ) {
		if ( in_array( $taxonomy->name, array_merge( $shop, array( 'link_category', 'nav_menu', 'post_format' ) ), true ) || preg_match( '/^(?:wp_|pa_|openplug_)/', $taxonomy->name ) ) {
			continue;
		}
		$taxonomies[ $taxonomy->name ] = $taxonomy->labels->name;
	}

	/**
	 * Filters the kinds of categories that can be put in order.
	 *
	 * @param string[] $taxonomies Name, by taxonomy.
	 */
	return (array) apply_filters( 'openplug_order_taxonomies', $taxonomies );
}

/**
 * Whether a content type has an order chosen by hand.
 *
 * @param string $type Post type.
 * @return bool
 */
function is_ordered_type( $type ) {
	return in_array( $type, (array) settings()->get( 'types' ), true );
}

/**
 * Whether a kind of categories has an order chosen by hand.
 *
 * @param string $taxonomy Taxonomy.
 * @return bool
 */
function is_ordered_taxonomy( $taxonomy ) {
	return in_array( $taxonomy, (array) settings()->get( 'taxonomies' ), true );
}

/**
 * Reads a key.
 *
 * @param mixed $key Such as post:project.
 * @return array|null key, kind (post or term), type (post type or taxonomy), term (a WP_Term, or null) and nested. Null when
 *                    there is no such thing, or nobody turned its order on.
 */
function thing( $key ) {
	if ( ! is_string( $key ) || ! preg_match( '/^(post|term):([\w-]+)(?::(\d+))?$/', $key, $part ) ) {
		return null;
	}
	$thing = array(
		'key'    => $key,
		'kind'   => $part[1],
		'type'   => $part[2],
		'term'   => null,
		'nested' => false,
	);
	if ( 'term' === $part[1] ) {
		$thing['nested'] = is_taxonomy_hierarchical( $part[2] );
		return empty( $part[3] ) && taxonomy_exists( $part[2] ) && is_ordered_taxonomy( $part[2] ) ? $thing : null;
	}
	if ( ! post_type_exists( $part[2] ) || ! is_ordered_type( $part[2] ) ) {
		return null;
	}
	$thing['nested'] = is_post_type_hierarchical( $part[2] );
	if ( empty( $part[3] ) ) {
		return $thing;
	}
	$term = get_term( (int) $part[3] );
	if ( ! $term instanceof \WP_Term || ! can_hold( $part[2], $term->taxonomy ) ) {
		return null;
	}
	$thing['term'] = $term;
	return $thing;
}

/**
 * Whether what is inside the categories of a kind can have an order of its own there.
 *
 * Not for pages one below the other: in a category only some of the branch would be there. Nor where WordPress already
 * uses the same place in the database, for the order of the categories of each post.
 *
 * @param string $type     Post type.
 * @param string $taxonomy Taxonomy.
 * @return bool
 */
function can_hold( $type, $taxonomy ) {
	$about = get_taxonomy( $taxonomy );
	return $about && empty( $about->sort ) && $about->show_ui && ! is_post_type_hierarchical( $type ) && is_object_in_taxonomy( $type, $taxonomy ) && ! in_array( $taxonomy, array( 'post_format', 'nav_menu' ), true );
}

/**
 * Whether the posts of a category have an order of their own there.
 *
 * @param int    $term Term ID.
 * @param string $type Post type.
 * @return bool
 */
function has_own_order( $term, $type ) {
	return (bool) get_term_meta( $term, OWN . $type, true );
}

/**
 * Categories whose posts have an order of their own.
 *
 * @param string $type Post type.
 * @return \WP_Term[]
 */
function own_orders( $type ) {
	$terms = get_terms(
		array(
			'taxonomy'       => array_values( array_filter( get_object_taxonomies( $type ), static function ( $taxonomy ) use ( $type ) { return can_hold( $type, $taxonomy ); } ) ),
			'meta_key'       => OWN . $type, // phpcs:ignore WordPress.DB.SlowDBQuery -- On our page only.
			'hide_empty'     => false,
			'openplug_order' => false,
		)
	);
	return is_wp_error( $terms ) ? array() : $terms;
}

/**
 * Whether who is signed in may change an order.
 *
 * @param array $thing From thing().
 * @return bool
 */
function may_order( array $thing ) {
	if ( 'term' === $thing['kind'] ) {
		return current_user_can( get_taxonomy( $thing['type'] )->cap->manage_terms );
	}
	return current_user_can( get_post_type_object( $thing['type'] )->cap->edit_others_posts );
}

/**
 * Name of a thing, in words.
 *
 * @param array $thing From thing().
 * @return string
 */
function name_of( array $thing ) {
	if ( 'term' === $thing['kind'] ) {
		return get_taxonomy( $thing['type'] )->labels->name;
	}
	$name = get_post_type_object( $thing['type'] )->labels->name;
	/* translators: 1: content type, such as Projects, 2: name of a category. */
	return $thing['term'] ? sprintf( __( '%1$s in “%2$s”', 'openplug-order' ), $name, plain( $thing['term']->name ) ) : $name;
}

/**
 * Title of something in a list.
 *
 * @param array $thing From thing().
 * @param int   $id    ID.
 * @return string
 */
function title_of( array $thing, $id ) {
	if ( 'term' === $thing['kind'] ) {
		$term  = get_term( $id );
		$title = $term instanceof \WP_Term ? plain( $term->name ) : '';
	} else {
		$title = plain( get_the_title( $id ) );
	}
	return '' !== $title ? $title : __( '(no title)', 'openplug-order' );
}

/**
 * A name without HTML.
 *
 * @param string $text Text.
 * @return string
 */
function plain( $text ) {
	return Settings::plain( $text );
}
