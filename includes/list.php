<?php
/**
 * The lists of WordPress: a handle on each row, and two links to send it to one of the ends.
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_list' );
add_filter( 'post_row_actions', __NAMESPACE__ . '\\add_post_links', 20, 2 );
add_filter( 'page_row_actions', __NAMESPACE__ . '\\add_post_links', 20, 2 );
add_filter( 'tag_row_actions', __NAMESPACE__ . '\\add_term_links', 20, 2 );

/**
 * What the list on the screen puts in order.
 *
 * @return array|null thing, and sorted: whether the list is now in another order, chosen by who looks at it.
 */
function listed() {
	static $listed = false;
	if ( false !== $listed ) {
		return $listed;
	}
	$screen = get_current_screen();
	if ( ! $screen ) {
		return null;
	}
	$listed = null;
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only looks at how the list is.
	$sorted = ! empty( $_GET['orderby'] );
	$search = isset( $_GET['s'] ) && '' !== $_GET['s'];
	$status = isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? $_GET['post_status'] : '';
	// phpcs:enable
	if ( $search || 'trash' === $status ) {
		return null;
	}
	if ( 'edit' === $screen->base ) {
		$query = $GLOBALS['wp_query'];
		$key   = 'post:' . $screen->post_type;
		if ( ! $sorted && ! is_post_type_hierarchical( $screen->post_type ) ) {
			$key = (string) $query->get( 'openplug_order_key' ); // Empty where WordPress sorts in its own way, as for drafts.
		}
	} elseif ( 'edit-tags' === $screen->base ) {
		$key = 'term:' . $screen->taxonomy;
	} else {
		return null;
	}
	$thing = thing( $key );
	if ( $thing && may_order( $thing ) ) {
		$listed = array(
			'thing'  => $thing,
			'sorted' => $sorted,
		);
	}
	return $listed;
}

/**
 * Loads the script that moves the rows.
 */
function enqueue_list() {
	$listed = listed();
	if ( ! $listed ) {
		return;
	}
	$thing = $listed['thing'];
	if ( $listed['sorted'] ) {
		$hint = array(
			__( 'This list is sorted by one of its columns. To move things, go back to your order.', 'openplug-order' ),
			remove_query_arg( array( 'orderby', 'order', 'paged' ) ),
			__( 'Back to your order', 'openplug-order' ),
		);
	} else {
		$hint = array(
			$thing['term']
				/* translators: %s: name of a category. */
				? sprintf( __( 'What you move here changes place only inside “%s”. Everywhere else the order stays as it is.', 'openplug-order' ), plain( $thing['term']->name ) )
				: __( 'Drag a row by its handle. With the keyboard, go to the handle and use the arrows.', 'openplug-order' ),
			current_user_can( 'manage_options' ) ? settings()->url( 'order', array( 'arrange' => $thing['key'] ) ) : '',
			__( 'See them all on one page', 'openplug-order' ),
		);
	}
	load_mover( $thing, $hint, ! $listed['sorted'] );
}

/**
 * Loads the script and tells it what it needs.
 *
 * @param array $thing From thing().
 * @param array $hint  Text, address and words of a link.
 * @param bool  $on    Whether things can be moved now.
 */
function load_mover( array $thing, array $hint = array(), $on = true ) {
	wp_enqueue_style( 'openplug-order', plugins_url( 'assets/order.css', __DIR__ ), array(), VERSION );
	wp_enqueue_script( 'openplug-order', plugins_url( 'assets/order.js', __DIR__ ), array( 'wp-a11y' ), VERSION, true );
	wp_add_inline_script(
		'openplug-order',
		'window.openplugOrder = ' . wp_json_encode(
			array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'openplug_order' ),
				'key'   => $thing['key'],
				'hint'  => $hint,
				'on'    => $on,
				'words' => array(
					/* translators: %s: title. */
					'handle'  => __( 'Move “%s”', 'openplug-order' ),
					'help'    => __( 'Up and down arrows move it by one place, Home and End to the ends of the list.', 'openplug-order' ),
					'failed'  => __( 'It was not saved, and everything is back in its place. Check the connection and try again.', 'openplug-order' ),
					'undo'    => __( 'Undo', 'openplug-order' ),
					'undone'  => __( 'Undone.', 'openplug-order' ),
					'already' => __( 'It is already at the end of what you see here.', 'openplug-order' ),
					'close'   => __( 'Close', 'openplug-order' ),
				),
			)
		) . ';',
		'before'
	);
}

/**
 * The two links of a row.
 *
 * @param string[] $links Links of the row.
 * @param int      $id    ID.
 * @return string[]
 */
function add_links( $links, $id ) {
	$listed = is_admin() && function_exists( 'get_current_screen' ) ? listed() : null;
	if ( ! $listed || ! is_array( $links ) ) {
		return $links;
	}
	foreach ( array(
		'first' => __( 'Move to the top', 'openplug-order' ),
		'last'  => __( 'Move to the bottom', 'openplug-order' ),
	) as $place => $words ) {
		$url = add_query_arg(
			array(
				'action' => 'openplug_order_send',
				'key'    => $listed['thing']['key'],
				'id'     => $id,
				'place'  => $place,
			),
			admin_url( 'admin-post.php' )
		);
		$links[ 'openplug_order_' . $place ] = sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( wp_nonce_url( $url, 'openplug_order' ) ), esc_attr( $words . ': ' . title_of( $listed['thing'], $id ) ), esc_html( $words ) );
	}
	return $links;
}

/**
 * Links under the title of a post.
 *
 * @param string[] $links Links.
 * @param \WP_Post $post  Post.
 * @return string[]
 */
function add_post_links( $links, $post ) {
	return add_links( $links, $post->ID );
}

/**
 * Links under the name of a category.
 *
 * @param string[] $links Links.
 * @param \WP_Term $term  Term.
 * @return string[]
 */
function add_term_links( $links, $term ) {
	return add_links( $links, $term->term_id );
}
