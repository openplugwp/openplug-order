<?php
/**
 * Shows the order on the site and in the lists of the dashboard.
 *
 * A list asked for by date, which is what WordPress and most themes do, gets the order chosen by hand. One asked for in
 * any other way is left alone, and so are feeds, searches, archives by date and whatever is called "latest".
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

add_action( 'pre_get_posts', __NAMESPACE__ . '\\order_query', 20 );
add_filter( 'posts_clauses', __NAMESPACE__ . '\\order_inside', 20, 2 );
add_filter( 'terms_clauses', __NAMESPACE__ . '\\order_terms', 20, 3 );
add_filter( 'widget_posts_args', __NAMESPACE__ . '\\leave_alone' );
add_filter( 'pre_render_block', __NAMESPACE__ . '\\enter_latest', 10, 2 );
add_filter( 'render_block_core/latest-posts', __NAMESPACE__ . '\\leave_latest' );
foreach ( array( 'previous', 'next' ) as $openplug_order_way ) {
	add_filter( "get_{$openplug_order_way}_post_where", __NAMESPACE__ . "\\{$openplug_order_way}_where", 20, 5 );
	add_filter( "get_{$openplug_order_way}_post_sort", __NAMESPACE__ . "\\{$openplug_order_way}_sort", 20, 2 );
}

/**
 * Whether the page is being made for a visitor: not in the dashboard, for a program, nor in the background.
 *
 * @return bool
 */
function is_for_visitors() {
	if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
		return false;
	}
	if ( wp_doing_ajax() ) { // "Load more" of a theme, or something of the dashboard?
		return 0 !== strpos( (string) wp_get_raw_referer(), admin_url() );
	}
	return ! is_admin();
}

/**
 * Whether this list of posts takes our order, and which.
 *
 * @param \WP_Query $query Query.
 * @return array|null type, and term (0 for the general order). Null: it is left alone.
 */
function order_for( $query ) {
	$ask = $query->get( 'orderby' );
	if ( ! settings()->get( 'types' ) || false === $query->get( 'openplug_order' ) || in_latest() ) {
		return null;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- Only looks whether somebody asked for another order.
	if ( is_admin() && ! wp_doing_ajax() ) {
		global $pagenow;
		if ( 'edit.php' !== $pagenow || ! $query->is_main_query() || ! empty( $ask ) || ! empty( $_GET['orderby'] ) ) {
			return null;
		}
	} elseif ( ! is_for_visitors() || ( $query->is_main_query() && ! empty( $_GET['orderby'] ) ) ) {
		return null;
	}
	// phpcs:enable
	if ( is_array( $ask ) ) {
		$down = 1 === count( $ask ) && 'DESC' === strtoupper( (string) reset( $ask ) );
		$ask  = $down ? (string) key( $ask ) : 'more';
	} else {
		$down = 'ASC' !== strtoupper( (string) $query->get( 'order' ) );
	}
	$by_date = in_array( $ask, array( 'date', 'post_date' ), true ) && 'all' === settings()->get( 'where' );
	if ( ! $down || ! ( empty( $ask ) || $by_date ) ) {
		return null;
	}
	if ( $query->is_search() || $query->is_feed() || $query->is_date() || $query->is_singular() || $query->is_preview() || $query->get( 'post__in' ) ) {
		return null;
	}
	$asked = $query->tax_query instanceof \WP_Tax_Query ? (array) $query->tax_query->queried_terms : array();
	// Those nobody sees, such as the language of a page, are not a category people look at.
	$asked = array_filter(
		$asked,
		static function ( $taxonomy ) {
			$about = get_taxonomy( $taxonomy );
			return $about && $about->show_ui;
		},
		ARRAY_FILTER_USE_KEY
	);
	$types = array_filter( (array) $query->get( 'post_type' ) );
	if ( ! $types ) {
		$types = $query->is_tax() || $query->is_category() || $query->is_tag() ? array() : array( 'post' );
		foreach ( $types ? array() : array_keys( $asked ) as $taxonomy ) {
			$about = get_taxonomy( $taxonomy );
			$types = $about ? array_merge( $types, array_diff( $about->object_type, array( 'attachment' ) ) ) : $types;
		}
		$types = array_unique( $types );
	}
	if ( ! $types || array_diff( $types, (array) settings()->get( 'types' ) ) ) {
		return null; // Different things together: only if all of them are in order.
	}
	$term = null;
	if ( 1 === count( $types ) && 1 === count( $asked ) && 1 === count( (array) reset( $asked )['terms'] ) ) {
		$taxonomy = key( $asked );
		$field    = 'term_id' === $asked[ $taxonomy ]['field'] ? 'id' : $asked[ $taxonomy ]['field'];
		$term     = can_hold( reset( $types ), $taxonomy ) ? get_term_by( $field, reset( $asked[ $taxonomy ]['terms'] ), $taxonomy ) : null;
	}
	return array(
		'type' => (string) reset( $types ),
		'term' => $term instanceof \WP_Term ? $term : null,
	);
}

/**
 * Asks for a list of posts in our order.
 *
 * @param \WP_Query $query Query.
 */
function order_query( $query ) {
	$order = order_for( $query );
	if ( ! $order ) {
		return;
	}
	$own = $order['term'] && has_own_order( $order['term']->term_id, $order['type'] );
	$query->set( 'openplug_order_key', 'post:' . $order['type'] . ( $order['term'] ? ':' . $order['term']->term_id : '' ) );
	$query->set( 'openplug_order_in', $own ? $order['term']->term_taxonomy_id : 0 );
	$query->set(
		'orderby',
		array(
			'menu_order' => 'ASC',
			'date'       => 'DESC',
			'ID'         => 'DESC',
		)
	);
}

/**
 * Inside a category with an order of its own, that one comes first. Themes that ask with get_posts() don't let plugins
 * change this part: they get the general order.
 *
 * @param string[]  $clauses Parts of the query.
 * @param \WP_Query $query   Query.
 * @return string[]
 */
function order_inside( $clauses, $query ) {
	global $wpdb;
	$inside = (int) $query->get( 'openplug_order_in' );
	if ( $inside ) {
		$clauses['join']   .= " LEFT JOIN {$wpdb->term_relationships} AS openplug_order ON ( openplug_order.object_id = {$wpdb->posts}.ID AND openplug_order.term_taxonomy_id = $inside )";
		$clauses['orderby'] = 'openplug_order.term_order IS NULL, openplug_order.term_order ASC' . ( '' !== $clauses['orderby'] ? ', ' . $clauses['orderby'] : '' ); // Those of the categories below go after.
	}
	return $clauses;
}

/**
 * Puts the categories in our order, where they are asked for by name.
 *
 * @param string[] $clauses    Parts of the query.
 * @param string[] $taxonomies Taxonomies.
 * @param array    $args       What was asked.
 * @return string[]
 */
function order_terms( $clauses, $taxonomies, $args ) {
	global $wpdb;
	$ordered = (array) settings()->get( 'taxonomies' );
	if ( ! $ordered || ! $taxonomies || array_diff( (array) $taxonomies, $ordered ) || ( isset( $args['openplug_order'] ) && false === $args['openplug_order'] ) ) {
		return $clauses;
	}
	if ( 'count' === $args['fields'] || ! in_array( $args['orderby'], array( '', 'name', null ), true ) || 'DESC' === strtoupper( (string) $args['order'] ) ) {
		return $clauses;
	}
	if ( is_admin() && ! wp_doing_ajax() ? ! empty( $_GET['orderby'] ) : ! is_for_visitors() ) { // phpcs:ignore WordPress.Security.NonceVerification -- Only looks whether somebody asked for another order.
		return $clauses;
	}
	$clauses['join']   .= $wpdb->prepare( " LEFT JOIN {$wpdb->termmeta} AS openplug_order ON ( openplug_order.term_id = t.term_id AND openplug_order.meta_key = %s )", NUMBER );
	$clauses['orderby'] = 'ORDER BY COALESCE( openplug_order.meta_value + 0, 0 ) ASC, t.name';
	$clauses['order']   = 'ASC';
	return $clauses;
}

/**
 * The widget "Recent posts" stays by date.
 *
 * @param array $args What it asks.
 * @return array
 */
function leave_alone( $args ) {
	$args['openplug_order'] = false;
	return $args;
}

/**
 * Whether the block "Latest posts" is being made: it stays by date too.
 *
 * @param bool|null $now To change it.
 * @return bool
 */
function in_latest( $now = null ) {
	static $in = false;
	$in = is_bool( $now ) ? $now : $in;
	return $in;
}

/**
 * The block begins.
 *
 * @param string|null $html  HTML.
 * @param array       $block Block.
 * @return string|null
 */
function enter_latest( $html, $block ) {
	in_latest( null === $html && isset( $block['blockName'] ) && 'core/latest-posts' === $block['blockName'] );
	return $html;
}

/**
 * The block ends.
 *
 * @param string $html HTML.
 * @return string
 */
function leave_latest( $html ) {
	in_latest( false );
	return $html;
}

/**
 * Whether "previous" and "next" of a post follow our order.
 *
 * @param mixed $post Post.
 * @return bool
 */
function follows_list( $post ) {
	return $post instanceof \WP_Post && $post->menu_order > 0 && 'list' === settings()->get( 'next' ) && is_ordered_type( $post->post_type );
}

/**
 * Changes which post comes before or after.
 *
 * @param string $where Condition of WordPress, on the date.
 * @param mixed  $post  Post.
 * @param bool   $next  Whether the next one is wanted.
 * @return string
 */
function beside_where( $where, $post, $next ) {
	global $wpdb;
	if ( ! follows_list( $post ) ) {
		return $where;
	}
	$ours = $next
		? $wpdb->prepare( '( p.menu_order > %d OR ( p.menu_order = %d AND ( p.post_date < %s OR ( p.post_date = %s AND p.ID < %d ) ) ) )', $post->menu_order, $post->menu_order, $post->post_date, $post->post_date, $post->ID )
		: $wpdb->prepare( '( p.menu_order < %d OR ( p.menu_order = %d AND ( p.post_date > %s OR ( p.post_date = %s AND p.ID > %d ) ) ) )', $post->menu_order, $post->menu_order, $post->post_date, $post->post_date, $post->ID );
	$date  = "p\\.post_date [<>] '[^']*'";
	$found = 0;
	// Newer versions of WordPress also compare the ID, when the date is the same.
	$new = preg_replace_callback(
		"/\\(\\s*$date\\s+OR\\s+\\(\\s*p\\.post_date = '[^']*'\\s+AND\\s+p\\.ID [<>] \\d+\\s*\\)\\s*\\)|$date/i",
		static function () use ( $ours ) {
			return $ours;
		},
		$where,
		1,
		$found
	);
	beside_changed( $found > 0 );
	return $found ? $new : $where;
}

/**
 * Remembers whether the condition was changed: the sorting must go with it.
 *
 * @param bool|null $now To change it.
 * @return bool
 */
function beside_changed( $now = null ) {
	static $changed = false;
	$changed = is_bool( $now ) ? $now : $changed;
	return $changed;
}

/**
 * Condition for the previous post.
 *
 * @param string $where    Condition.
 * @param bool   $same     Whether it must be in the same category.
 * @param mixed  $excluded Categories left out.
 * @param string $taxonomy Taxonomy.
 * @param mixed  $post     Post.
 * @return string
 */
function previous_where( $where, $same, $excluded, $taxonomy, $post ) {
	return beside_where( $where, $post, false );
}

/**
 * Condition for the next post.
 *
 * @param string $where    Condition.
 * @param bool   $same     Whether it must be in the same category.
 * @param mixed  $excluded Categories left out.
 * @param string $taxonomy Taxonomy.
 * @param mixed  $post     Post.
 * @return string
 */
function next_where( $where, $same, $excluded, $taxonomy, $post ) {
	return beside_where( $where, $post, true );
}

/**
 * Sorting for the previous post.
 *
 * @param string $sort Sorting.
 * @param mixed  $post Post.
 * @return string
 */
function previous_sort( $sort, $post ) {
	return follows_list( $post ) && beside_changed() ? 'ORDER BY p.menu_order DESC, p.post_date ASC, p.ID ASC LIMIT 1' : $sort;
}

/**
 * Sorting for the next post.
 *
 * @param string $sort Sorting.
 * @param mixed  $post Post.
 * @return string
 */
function next_sort( $sort, $post ) {
	return follows_list( $post ) && beside_changed() ? 'ORDER BY p.menu_order ASC, p.post_date DESC, p.ID DESC LIMIT 1' : $sort;
}
