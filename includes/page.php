<?php
/**
 * The page of the plugin: what is in order, and the settings.
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the page.
 *
 * @return array
 */
function settings_page() {
	$fields = array(
		'types'      => array(
			'type'    => 'checks',
			'label'   => __( 'Content to put in order', 'openplug-order' ),
			'options' => available_types(),
			'help'    => __( 'Until you move something, these are still shown as before. For news and articles, by date is often better: visitors look for the latest.', 'openplug-order' ),
		),
		'taxonomies' => array(
			'type'    => 'checks',
			'label'   => __( 'Categories to put in order', 'openplug-order' ),
			'options' => available_taxonomies(),
			'help'    => __( 'WordPress shows them from A to Z. In your order they are in menus of categories, filters and lists.', 'openplug-order' ),
		),
	);
	return array(
		'name'     => 'OPOrder',
		'title'    => __( 'Order', 'openplug-order' ),
		'menu'     => __( 'Order', 'openplug-order' ),
		'intro'    => esc_html__( 'Drag pages, posts and categories in their lists: visitors see them in that order.', 'openplug-order' ),
		'overview' => __NAMESPACE__ . '\\overview',
		'setup'    => array(
			'what' => array(
				'title'  => __( 'What do you want to put in order?', 'openplug-order' ),
				'text'   => esc_html__( 'Nothing changes on the site until you move something.', 'openplug-order' ),
				'fields' => array( 'types', 'taxonomies' ),
				'save'   => static function ( $values ) {
					return $values['types'] || $values['taxonomies'] ? $values : new \WP_Error( 'openplug_none', __( 'Choose at least one, or skip.', 'openplug-order' ) );
				},
				'button' => __( 'Start', 'openplug-order' ),
				'done'   => __( 'Ready. Open a list and drag the rows by their handle.', 'openplug-order' ),
			),
		),
		'tabs'     => array(
			'order'    => array(
				'title'  => __( 'Your lists', 'openplug-order' ),
				'render' => __NAMESPACE__ . '\\render_lists',
			),
			'settings' => array(
				'title'    => __( 'Settings', 'openplug-order' ),
				'sections' => array(
					array(
						'id'     => 'what',
						'title'  => __( 'What you put in order', 'openplug-order' ),
						'text'   => __( 'Each has a handle on its rows, in the list of WordPress. If you turn one off, it is shown as before, and its order is still there if you turn it on again.', 'openplug-order' ),
						'fields' => $fields,
					),
					array(
						'title'  => __( 'New content', 'openplug-order' ),
						'text'   => __( 'Its place, before you move it.', 'openplug-order' ),
						'fields' => array(
							'new' => array(
								'type'    => 'radio',
								'label'   => __( 'Place of what is new', 'openplug-order' ),
								'options' => array(
									'first' => array( __( 'At the top', 'openplug-order' ), __( 'The newest first, as WordPress does.', 'openplug-order' ) ),
									'last'  => array( __( 'At the bottom', 'openplug-order' ), __( 'After those you already put in order.', 'openplug-order' ) ),
								),
							),
						),
					),
					array(
						'title'  => __( 'Advanced', 'openplug-order' ),
						'text'   => __( 'Where the order counts, the links to the previous and the next, languages.', 'openplug-order' ),
						'closed' => true,
						'fields' => array(
							'where'     => array(
								'type'    => 'radio',
								'label'   => __( 'Lists that take your order', 'openplug-order' ),
								'options' => array(
									'all'     => array( __( 'All those that would be by date', 'openplug-order' ), __( 'Right for most themes. What is called “recent” or “latest” by WordPress stays by date.', 'openplug-order' ) ),
									'default' => array( __( 'Only where the theme asks for no order', 'openplug-order' ), __( 'If a list of news made by your theme must stay by date.', 'openplug-order' ) ),
								),
							),
							'next'      => array(
								'type'    => 'radio',
								'label'   => __( 'Links to the previous and the next', 'openplug-order' ),
								'options' => array(
									'list' => array( __( 'Follow your order', 'openplug-order' ), __( 'The next is the one below in the list.', 'openplug-order' ) ),
									'date' => array( __( 'Stay by date', 'openplug-order' ), __( 'The next is the newer one, as WordPress does.', 'openplug-order' ) ),
								),
							),
							'languages' => array(
								'type'  => 'checkbox',
								'label' => __( 'Translations', 'openplug-order' ),
								'text'  => __( 'Give translations the same place as what they translate', 'openplug-order' ),
								'help'  => __( 'Only for sites in more than one language. Turn it off to give each language an order of its own.', 'openplug-order' ),
							),
						),
					),
				),
			),
		),
	);
}

/**
 * The things turned on, with how much of each has a place.
 *
 * @return array[] Each with thing, all, placed and own (categories with an order of their own).
 */
function lists() {
	$lists = array();
	$keys  = array_merge(
		array_map( static function ( $type ) { return 'post:' . $type; }, (array) settings()->get( 'types' ) ),
		array_map( static function ( $taxonomy ) { return 'term:' . $taxonomy; }, (array) settings()->get( 'taxonomies' ) )
	);
	foreach ( $keys as $key ) {
		$thing = thing( $key );
		if ( ! $thing ) {
			continue; // Of a plugin or theme that is off now.
		}
		$numbers = array_column( items( $thing ), 'number' );
		$lists[] = array(
			'thing'  => $thing,
			'all'    => count( $numbers ),
			'placed' => count( array_filter( $numbers ) ),
			'own'    => 'post' === $thing['kind'] && ! $thing['nested'] ? own_orders( $thing['type'] ) : array(),
		);
	}
	return $lists;
}

/**
 * How things are, for Home and for our page.
 *
 * @param array[]|null $lists From lists(), if already read.
 * @return array
 */
function overview( $lists = null ) {
	$lists = is_array( $lists ) ? $lists : lists();
	$ours  = array_filter( array_column( $lists, 'placed' ) );
	if ( ! $lists ) {
		$title = __( 'Nothing to put in order yet', 'openplug-order' );
		$text  = __( 'Choose which content or categories, and a handle appears in their lists.', 'openplug-order' );
	} elseif ( ! $ours ) {
		$title = __( 'Ready: drag the first one', 'openplug-order' );
		$text  = __( 'Everything is still shown as WordPress does.', 'openplug-order' );
	} else {
		/* translators: %s: number of lists. */
		$title = sprintf( _n( '%s list is in your order', '%s lists are in your order', count( $ours ), 'openplug-order' ), number_format_i18n( count( $ours ) ) );
		$text  = __( 'Visitors see them in the same order.', 'openplug-order' );
	}
	return array(
		'state'  => $lists ? 'good' : 'off',
		'title'  => $title,
		'text'   => $text,
		'number' => $ours ? number_format_i18n( count( $ours ) ) : '',
		'label'  => _n( 'list in your order', 'lists in your order', count( $ours ), 'openplug-order' ),
		'todo'   => $lists ? array() : array(
			array(
				'state'  => 'off',
				'title'  => __( 'Choose what to put in order', 'openplug-order' ),
				'text'   => __( 'Pages, posts, any other content or categories.', 'openplug-order' ),
				'url'    => settings()->url( 'settings' ),
				'button' => __( 'Choose', 'openplug-order' ),
			),
		),
	);
}

/**
 * Prints the first tab.
 */
function render_lists() {
	$thing = arranged();
	if ( $thing ) {
		render_arrange( $thing );
		return;
	}
	$lists = lists();
	$now   = overview( $lists );
	settings()->status(
		$now['state'],
		$now['title'],
		esc_html( $now['text'] ),
		array(),
		$lists ? null : static function () {
			echo '<a class="button button-primary" href="' . esc_url( settings()->url( 'settings' ) ) . '">' . esc_html__( 'Choose what', 'openplug-order' ) . '</a>';
		}
	);
	if ( ! $lists ) {
		return;
	}
	settings()->open_panel( __( 'Your lists', 'openplug-order' ), __( 'You can move things here, all on one page, or in the lists of WordPress.', 'openplug-order' ) );
	echo '<div class="openplug-body"><ul class="openplug-records">';
	foreach ( $lists as $list ) {
		$thing = $list['thing'];
		$url   = 'term' === $thing['kind'] ? add_query_arg( 'taxonomy', $thing['type'], admin_url( 'edit-tags.php' ) ) : add_query_arg( 'post_type', $thing['type'], admin_url( 'edit.php' ) );
		echo '<li><div><strong>' . esc_html( name_of( $thing ) ) . '</strong> <span class="openplug-tag">' . esc_html( number_format_i18n( $list['all'] ) ) . '</span><p>';
		if ( ! $list['placed'] ) {
			echo esc_html( 'term' === $thing['kind'] ? __( 'From A to Z, until you move one.', 'openplug-order' ) : ( $thing['nested'] ? __( 'By name, until you move one.', 'openplug-order' ) : __( 'By date, until you move one.', 'openplug-order' ) ) );
		} else {
			$loose = $list['all'] - $list['placed'];
			echo '<span class="openplug-mood openplug-good">' . esc_html__( 'In your order', 'openplug-order' ) . '</span>' . ( $loose ? ' · ' : '' );
			/* translators: %s: number of items. */
			echo $loose ? esc_html( sprintf( _n( '%s has no place yet, and is at the top.', '%s have no place yet, and are at the top.', $loose, 'openplug-order' ), number_format_i18n( $loose ) ) ) : '';
		}
		echo '</p>';
		if ( $list['own'] ) {
			echo '<p>' . esc_html__( 'With an order of their own inside:', 'openplug-order' );
			foreach ( $list['own'] as $place => $term ) {
				echo ( $place ? ', ' : ' ' ) . '<a href="' . esc_url( settings()->url( 'order', array( 'arrange' => 'post:' . $thing['type'] . ':' . $term->term_id ) ) ) . '">' . esc_html( plain( $term->name ) ) . '</a>';
			}
			echo '.</p>';
		}
		echo '</div><div class="openplug-buttons"><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Open the list of WordPress', 'openplug-order' ) . '</a><a class="button" href="' . esc_url( settings()->url( 'order', array( 'arrange' => $thing['key'] ) ) ) . '">' . esc_html__( 'Put in order', 'openplug-order' ) . '</a></div></li>';
	}
	echo '</ul></div>';
	settings()->close_panel();
}
