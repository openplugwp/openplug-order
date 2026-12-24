<?php
/**
 * What the pages ask for: moving, undoing, sorting, starting again.
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

add_action( 'wp_ajax_openplug_order_move', __NAMESPACE__ . '\\ajax_move' );
add_action( 'wp_ajax_openplug_order_undo', __NAMESPACE__ . '\\ajax_undo' );
add_action( 'admin_post_openplug_order_send', __NAMESPACE__ . '\\handle_send' );
add_action( 'admin_post_openplug_order_sort', __NAMESPACE__ . '\\handle_sort' );
add_action( 'admin_post_openplug_order_again', __NAMESPACE__ . '\\handle_again' );
add_action( 'admin_post_openplug_order_undo', __NAMESPACE__ . '\\handle_undo' );
add_action( 'admin_notices', __NAMESPACE__ . '\\tell_sent' );

// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Each handler checks the nonce before calling these; thing() and absint() take only what they know.

/**
 * The thing a request is about, if who asks may change its order.
 *
 * @return array|null
 */
function asked_thing() {
	$thing = isset( $_REQUEST['key'] ) ? thing( wp_unslash( $_REQUEST['key'] ) ) : null;
	return $thing && may_order( $thing ) ? $thing : null;
}

/**
 * Says no, on a page of its own.
 */
function refuse_request() {
	wp_die( esc_html__( 'This list can\'t be put in order: its order was turned off, or your role may not change it. Nothing has changed.', 'openplug-order' ), '', array( 'response' => 403, 'back_link' => true ) );
}

/**
 * Moves one thing beside another.
 */
function ajax_move() {
	check_ajax_referer( 'openplug_order' );
	$thing = asked_thing();
	if ( ! $thing ) {
		wp_send_json_error( __( 'This list can\'t be put in order: its order was turned off, or your role may not change it. Nothing has changed.', 'openplug-order' ), 403 );
	}
	$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$other = isset( $_POST['other'] ) ? absint( $_POST['other'] ) : 0;
	$place = isset( $_POST['place'] ) && in_array( $_POST['place'], array( 'before', 'after', 'first', 'last' ), true ) ? $_POST['place'] : 'first';
	$done  = move( $thing, $id, $place, $other );
	if ( is_wp_error( $done ) ) {
		wp_send_json_error( $done->get_error_message(), 400 );
	}
	remember_change( $thing, where_now( $thing, $id, $place, $other ) );
	$shown = isset( $_POST['shown'] ) && is_string( $_POST['shown'] ) && 'post' === $thing['kind'] ? array_slice( wp_parse_id_list( $_POST['shown'] ), 0, 1000 ) : array();
	wp_send_json_success(
		array(
			'message' => where_now( $thing, $id, $place, $other ),
			'undo'    => last_change()['id'],
			'numbers' => (object) array_map( 'intval', wp_list_pluck( array_intersect_key( items( $thing['term'] ? thing( 'post:' . $thing['type'] ) : $thing ), array_flip( $shown ) ), 'number' ) ),
		)
	);
}

/**
 * How the history tells a change of order.
 *
 * @param array  $thing   From thing().
 * @param string $message What happened.
 * @return array
 */
function told( array $thing, $message ) {
	return array(
		/* translators: %s: name of a list, such as Pages. */
		'text'   => sprintf( __( 'Another order: %s', 'openplug-order' ), name_of( $thing ) ),
		'detail' => $message,
		'url'    => settings()->url( 'order', array( 'arrange' => $thing['key'] ) ),
		'on'     => $thing['key'],
	);
}

/**
 * Writes it in the history. Many moves in a row are one line.
 *
 * @param array  $thing   From thing().
 * @param string $message What happened.
 */
function remember_change( array $thing, $message ) {
	$told = told( $thing, $message );
	History::note( $told['text'], null, $told + array( 'together' => true ) );
}

/**
 * Where something is now, in words.
 *
 * @param array  $thing From thing().
 * @param int    $id    What moved.
 * @param string $place before, after, first or last.
 * @param int    $other Before or after which.
 * @return string
 */
function where_now( array $thing, $id, $place, $other ) {
	$says = array(
		/* translators: 1: title, 2: title of another. */
		'before' => __( '“%1$s” is now before “%2$s”.', 'openplug-order' ),
		/* translators: 1: title, 2: title of another. */
		'after'  => __( '“%1$s” is now after “%2$s”.', 'openplug-order' ),
		/* translators: %1$s: title. */
		'first'  => __( '“%1$s” is now the first.', 'openplug-order' ),
		/* translators: %1$s: title. */
		'last'   => __( '“%1$s” is now the last.', 'openplug-order' ),
	);
	return sprintf( $says[ $place ], title_of( $thing, $id ), $other ? title_of( $thing, $other ) : '' );
}

/**
 * Takes the last change back.
 */
function ajax_undo() {
	check_ajax_referer( 'openplug_order' );
	$thing = asked_thing();
	$last  = last_change();
	$done  = $thing && $last && $thing['key'] === $last['key'] ? undo( isset( $_POST['undo'] ) ? sanitize_text_field( wp_unslash( $_POST['undo'] ) ) : '' ) : new \WP_Error( 'openplug_too_late', __( 'Something else was moved after this, so it can\'t be taken back alone. Nothing has changed.', 'openplug-order' ) );
	if ( is_wp_error( $done ) ) {
		wp_send_json_error( $done->get_error_message(), 409 );
	}
	History::forget_step();
	wp_send_json_success();
}

/**
 * Sends a row to the top or to the bottom, and goes back to the list.
 */
function handle_send() {
	check_admin_referer( 'openplug_order' );
	$thing = asked_thing();
	if ( ! $thing ) {
		refuse_request();
	}
	$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$place = isset( $_GET['place'] ) && 'last' === $_GET['place'] ? 'last' : 'first';
	$done  = move( $thing, $id, $place );
	remember_message( $thing, is_wp_error( $done ) ? $done->get_error_message() : where_now( $thing, $id, $place, 0 ), is_wp_error( $done ) ? 'error' : 'success' );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}

/**
 * Keeps a message for the page that comes next.
 *
 * @param array  $thing   From thing().
 * @param string $message Text.
 * @param string $type    success or error.
 */
function remember_message( array $thing, $message, $type ) {
	if ( 'success' === $type ) {
		remember_change( $thing, $message );
	}
	set_transient(
		'openplug_order_said_' . get_current_user_id(),
		array(
			'text' => $message,
			'type' => $type,
			'key'  => $thing['key'],
			'undo' => 'success' === $type ? last_change()['id'] : '',
		),
		MINUTE_IN_SECONDS
	);
}

/**
 * Shows that message, with Undo.
 */
function tell_sent() {
	$name = 'openplug_order_said_' . get_current_user_id();
	$said = get_transient( $name );
	if ( ! is_array( $said ) ) {
		return;
	}
	delete_transient( $name );
	$undo = '' !== $said['undo'] ? ' <a href="' . esc_url( undo_url( $said['key'], $said['undo'] ) ) . '">' . esc_html__( 'Undo', 'openplug-order' ) . '</a>' : '';
	echo '<div class="notice notice-' . esc_attr( $said['type'] ) . ' is-dismissible"><p>' . esc_html( $said['text'] ) . $undo . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
}

/**
 * Address that takes a change back.
 *
 * @param string $key Thing.
 * @param string $id  Change.
 * @return string
 */
function undo_url( $key, $id ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'openplug_order_undo',
				'key'    => $key,
				'undo'   => $id,
			),
			admin_url( 'admin-post.php' )
		),
		'openplug_order'
	);
}

/**
 * Takes the last change back, and goes back.
 */
function handle_undo() {
	check_admin_referer( 'openplug_order' );
	$thing = asked_thing();
	$last  = last_change();
	if ( ! $thing ) {
		refuse_request();
	}
	$done = $last && $last['key'] === $thing['key'] ? undo( isset( $_GET['undo'] ) ? sanitize_text_field( wp_unslash( $_GET['undo'] ) ) : '' ) : new \WP_Error( 'openplug_too_late', __( 'Something else was moved after this, so it can\'t be taken back alone. Nothing has changed.', 'openplug-order' ) );
	if ( ! is_wp_error( $done ) ) {
		History::forget_step();
	}
	set_transient(
		'openplug_order_said_' . get_current_user_id(),
		array(
			'text' => is_wp_error( $done ) ? $done->get_error_message() : __( 'Undone: the order is the one of before.', 'openplug-order' ),
			'type' => is_wp_error( $done ) ? 'error' : 'success',
			'key'  => $thing['key'],
			'undo' => '',
		),
		MINUTE_IN_SECONDS
	);
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : settings()->url() );
	exit;
}

/**
 * Ways to sort everything at once.
 *
 * @param array $thing From thing().
 * @return string[]
 */
function ways( array $thing ) {
	$ways = array(
		'title'      => __( 'By name, from A to Z', 'openplug-order' ),
		'title_desc' => __( 'By name, from Z to A', 'openplug-order' ),
		'newest'     => __( 'By date, the newest first', 'openplug-order' ),
		'oldest'     => __( 'By date, the oldest first', 'openplug-order' ),
		'reverse'    => __( 'Turn the order of now upside down', 'openplug-order' ),
	);
	return 'term' === $thing['kind'] ? array_diff_key( $ways, array_flip( array( 'newest', 'oldest' ) ) ) : $ways;
}

/**
 * Sorts everything at once.
 */
function handle_sort() {
	check_admin_referer( 'openplug_order_sort' );
	$thing = asked_thing();
	if ( ! $thing ) {
		refuse_request();
	}
	$by       = isset( $_POST['by'] ) && is_string( $_POST['by'] ) ? sanitize_key( $_POST['by'] ) : '';
	$language = isset( $_POST['language'] ) && is_string( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : '';
	$done     = isset( ways( $thing )[ $by ] ) ? sort_all( $thing, $by, $language ) : new \WP_Error( 'openplug_wrong', __( 'Choose how to sort them. Nothing has changed.', 'openplug-order' ) );
	remember_message( $thing, is_wp_error( $done ) ? $done->get_error_message() : __( 'Sorted. From here you can still move what you want.', 'openplug-order' ), is_wp_error( $done ) ? 'error' : 'success' );
	wp_safe_redirect( settings()->url( 'order', array_filter( array( 'arrange' => $thing['key'], 'language' => $language ) ) ) );
	exit;
}

/**
 * Takes an order away.
 */
function handle_again() {
	check_admin_referer( 'openplug_order_again' );
	$thing = asked_thing();
	if ( ! $thing ) {
		refuse_request();
	}
	$done = start_again( $thing );
	remember_message( $thing, is_wp_error( $done ) ? $done->get_error_message() : ( $thing['term'] ? __( 'This category follows the general order again.', 'openplug-order' ) : __( 'The order you gave is gone: they are shown as WordPress does.', 'openplug-order' ) ), is_wp_error( $done ) ? 'error' : 'success' );
	wp_safe_redirect( settings()->url( 'order' ) );
	exit;
}
