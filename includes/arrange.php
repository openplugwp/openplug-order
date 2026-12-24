<?php
/**
 * Everything of a thing on one page, to put it in order without turning pages.
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

const MOST = 1000; // Rows on one page. More would be slow to draw and hard to look through.

add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_arrange' );

/**
 * What the page is showing, if it is this one.
 *
 * @return array|null
 */
function arranged() {
	// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only chooses what to show; thing() takes only what it knows.
	$thing = isset( $_GET['arrange'] ) && settings()->is_here() ? thing( wp_unslash( $_GET['arrange'] ) ) : null;
	return $thing && may_order( $thing ) ? $thing : null;
}

/**
 * Loads the script that moves the rows, and the style of our page.
 */
function enqueue_arrange() {
	$thing = arranged();
	if ( $thing ) {
		load_mover( $thing );
	} elseif ( settings()->is_here() ) {
		wp_enqueue_style( 'openplug-order', plugins_url( 'assets/order.css', __DIR__ ), array(), VERSION );
	}
}

/**
 * Prints the list.
 *
 * @param array $thing From thing().
 */
function render_arrange( array $thing ) {
	$languages = languages();
	// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only a language of the site.
	$language = isset( $_GET['language'] ) && is_string( $_GET['language'] ) ? wp_unslash( $_GET['language'] ) : '';
	$language = isset( $languages[ $language ] ) ? $language : (string) array_key_first( $languages );
	$tree     = as_tree( in_language( $thing, items( $thing ), $language ) );
	$more     = count( $tree ) - MOST;
	$tree     = array_slice( $tree, 0, MOST, true );

	echo '<p><a href="' . esc_url( settings()->url( 'order' ) ) . '">&larr; ' . esc_html__( 'All your lists', 'openplug-order' ) . '</a></p>';
	$text = $thing['term']
		? __( 'This order counts only on the page of this category. Everywhere else they keep the general one.', 'openplug-order' )
		: __( 'What you move is saved at once, and visitors see it.', 'openplug-order' );
	settings()->open_panel( name_of( $thing ), esc_html( $text . ' ' . __( 'Drag by the handle, or go to it and use the arrows.', 'openplug-order' ) ) );
	echo '<div class="openplug-body">';
	render_choices( $thing, $languages, $language );
	if ( $more > 0 ) {
		/* translators: %s: number. */
		echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'Here you see the first %s. The others are in the list of WordPress, where they can be moved too.', 'openplug-order' ), number_format_i18n( MOST ) ) ) . '</p></div>';
	}
	if ( ! $tree ) {
		echo '<p>' . esc_html__( 'There is nothing here yet. What you add will be in this list.', 'openplug-order' ) . '</p>';
	}
	if ( 'post' === $thing['kind'] ) {
		_prime_post_caches( array_keys( $tree ), false, true );
		$pictures        = new \WP_Query();
		$pictures->posts = array_values( array_filter( array_map( 'get_post', array_keys( $tree ) ) ) );
		update_post_thumbnail_cache( $pictures ); // All at once.
	}
	echo '<ol class="openplug-order-list" data-openplug-order>';
	foreach ( $tree as $id => $level ) {
		$post  = 'post' === $thing['kind'] ? get_post( $id ) : null;
		$image = $post ? get_the_post_thumbnail( $post, array( 40, 40 ), array( 'alt' => '', 'loading' => 'lazy' ) ) : '';
		$state = $post && 'publish' !== $post->post_status ? get_post_status_object( $post->post_status ) : null;
		echo '<li data-id="' . (int) $id . '" data-level="' . (int) $level . '" style="--level:' . (int) $level . '"><span class="openplug-order-name">' . $image . '<span>' . esc_html( title_of( $thing, $id ) ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- A picture made by WordPress.
		if ( $state ) {
			echo ' <span class="openplug-tag">' . esc_html( $state->label ) . '</span>';
		}
		if ( $post ) {
			echo ' <span class="openplug-from">' . esc_html( get_the_date( '', $post ) ) . '</span>';
		} else {
			$count = get_term( $id )->count;
			/* translators: %s: number of posts in a category. */
			echo ' <span class="openplug-from">' . esc_html( sprintf( _n( '%s inside', '%s inside', $count, 'openplug-order' ), number_format_i18n( $count ) ) ) . '</span>';
		}
		echo '</li>';
	}
	echo '</ol></div>';
	settings()->close_panel();
}

/**
 * Prints what can be chosen above the list: a language, a category, a way to sort them all, and how to take the order away.
 *
 * @param array    $thing     From thing().
 * @param string[] $languages Languages of the site.
 * @param string   $language  The one being shown.
 */
function render_choices( array $thing, array $languages, $language ) {
	echo '<div class="openplug-order-choices">';
	if ( $languages ) {
		echo '<ul class="openplug-pills" aria-label="' . esc_attr__( 'Language', 'openplug-order' ) . '">';
		foreach ( $languages as $code => $name ) {
			$url = settings()->url( 'order', array( 'arrange' => $thing['key'], 'language' => $code ) );
			echo '<li><a href="' . esc_url( $url ) . '"' . ( $code === $language ? ' aria-current="true"' : '' ) . '>' . esc_html( $name ) . '</a></li>';
		}
		echo '</ul>';
	}
	if ( 'post' === $thing['kind'] ) {
		render_categories( $thing );
	}
	settings()->open_form( 'openplug_order_sort' );
	echo '<input type="hidden" name="key" value="' . esc_attr( $thing['key'] ) . '"><input type="hidden" name="language" value="' . esc_attr( $language ) . '"><label for="openplug-order-by">' . esc_html__( 'Sort them all once', 'openplug-order' ) . '</label> <select id="openplug-order-by" name="by">';
	foreach ( ways( $thing ) as $way => $words ) {
		echo '<option value="' . esc_attr( $way ) . '">' . esc_html( $words ) . '</option>';
	}
	echo '</select> <button type="submit" class="button">' . esc_html__( 'Sort', 'openplug-order' ) . '</button></form>';
	settings()->open_form( 'openplug_order_again' );
	$question = $thing['term'] ? __( 'The order you gave inside this category goes, and it follows the general one.', 'openplug-order' ) : __( 'The order you gave to this list goes, and it is shown as WordPress does. If you change your mind, you can undo it right after.', 'openplug-order' );
	echo '<input type="hidden" name="key" value="' . esc_attr( $thing['key'] ) . '"><button type="submit" class="button" data-openplug-confirm="' . esc_attr( $question ) . '" data-openplug-yes="' . esc_attr__( 'Take the order away', 'openplug-order' ) . '">' . esc_html( $thing['term'] ? __( 'Follow the general order', 'openplug-order' ) : __( 'Take the order away', 'openplug-order' ) ) . '</button></form></div>';
}

/**
 * Prints the choice of a category, to give what is inside it another order.
 *
 * @param array $thing From thing().
 */
function render_categories( array $thing ) {
	$groups = array();
	foreach ( get_object_taxonomies( $thing['type'], 'objects' ) as $taxonomy ) {
		if ( can_hold( $thing['type'], $taxonomy->name ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy->name,
					'hide_empty' => true,
					'number'     => 500,
				)
			);
			if ( $terms && ! is_wp_error( $terms ) ) {
				$groups[ $taxonomy->labels->name ] = $terms;
			}
		}
	}
	if ( ! $groups ) {
		return;
	}
	$page = array();
	wp_parse_str( (string) wp_parse_url( settings()->url( 'order' ), PHP_URL_QUERY ), $page );
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
	foreach ( $page as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
	echo '<label for="openplug-order-in">' . esc_html__( 'Another order inside one category', 'openplug-order' ) . '</label> <select id="openplug-order-in" name="arrange"><option value="' . esc_attr( 'post:' . $thing['type'] ) . '">' . esc_html__( 'The general order', 'openplug-order' ) . '</option>';
	foreach ( $groups as $name => $terms ) {
		echo '<optgroup label="' . esc_attr( $name ) . '">';
		foreach ( $terms as $term ) {
			$key = 'post:' . $thing['type'] . ':' . $term->term_id;
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $key, $thing['key'], false ) . '>' . esc_html( plain( $term->name ) . ( has_own_order( $term->term_id, $thing['type'] ) ? ' ✓' : '' ) ) . '</option>';
		}
		echo '</optgroup>';
	}
	echo '</select> <button type="submit" class="button">' . esc_html__( 'Show', 'openplug-order' ) . '</button></form>';
}
