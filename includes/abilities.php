<?php
/**
 * What an AI, or any other program, can do with the plugin. How it is reached is in actions.php.
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

/**
 * The actions of this plugin, besides those every plugin has. Whoever writes may ask: may_order() looks at each list.
 *
 * @return array[]
 */
function actions() {
	$list     = array(
		'type'        => 'string',
		'pattern'     => '^(post|term):[a-zA-Z0-9_-]+(:[0-9]+)?$',
		'description' => 'Which list, from get-lists: post:project (all the projects), post:project:12 (the projects inside category 12, which can have another order there), term:genre (the genres).',
	);
	$language = array(
		'type'        => 'string',
		'description' => 'Code of a language of the site, such as it, on a site with more than one. Without it, the main one. Translations take the same place, unless the setting "languages" is off.',
	);
	$undo     = 'done, and undo, which works until something else is moved.';
	return array(
		'get-lists'       => array(
			'label'       => __( 'Lists that can be put in order', 'openplug-order' ),
			'description' => 'The content types and categories of the site, and whether they have an order chosen by hand. To turn one on, use change-settings: "types" for content, "taxonomies" for categories. Nothing changes for visitors until something is moved. For news, by date is usually right: turn it on only if the person asks.',
			'capability'  => 'edit_posts',
			'returns'     => 'lists: list (its key, for the other actions), name, turned_on, items, placed (how many have a place; the others come first, by date or by name), own (categories inside which the order is another: list, name).',
			'run'         => __NAMESPACE__ . '\\act_lists',
		),
		'get-order'       => array(
			'label'       => __( 'Read an order', 'openplug-order' ),
			'description' => 'What is in a list, in the order of now.',
			'capability'  => 'edit_posts',
			'input'       => array(
				'list'     => $list,
				'language' => $language,
				'page'     => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => '200 for each page.',
				),
			),
			'required'    => array( 'list' ),
			'returns'     => 'total, page, more, and items: id, title, parent (0 at the top; what has the same parent is ordered together), placed, status and date for posts.',
			'example'     => array( 'list' => 'post:page' ),
			'run'         => __NAMESPACE__ . '\\act_read',
		),
		'move-item'       => array(
			'label'       => __( 'Move something', 'openplug-order' ),
			'description' => 'Moves one thing before or after another, or to one of the ends. What is below it goes with it. Only among those with the same parent.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'list'  => $list,
				'id'    => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'What to move.',
				),
				'place' => array(
					'type' => 'string',
					'enum' => array( 'before', 'after', 'first', 'last' ),
				),
				'other' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Before or after which.',
				),
			),
			'required'    => array( 'list', 'id', 'place' ),
			'returns'     => 'done, message, and undo, which works until something else is moved.',
			'example'     => array(
				'list'  => 'post:page',
				'id'    => 12,
				'place' => 'after',
				'other' => 34,
			),
			'run'         => __NAMESPACE__ . '\\act_move',
		),
		'set-order'       => array(
			'label'       => __( 'Give an order', 'openplug-order' ),
			'description' => 'Puts many things in order at once. Send the IDs in the order wanted, all with the same parent: those not sent go after them, in the order they have now.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'list' => $list,
				'ids'  => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 5000,
					'items'       => array( 'type' => 'integer' ),
					'description' => 'IDs, the first one on top.',
				),
			),
			'required'    => array( 'list', 'ids' ),
			'returns'     => $undo,
			'example'     => array(
				'list' => 'post:page',
				'ids'  => array( 34, 12, 56 ),
			),
			'run'         => __NAMESPACE__ . '\\act_set',
		),
		'sort-all'        => array(
			'label'       => __( 'Sort them all once', 'openplug-order' ),
			'description' => 'Puts a whole list in order by name or by date. It is done once: what is added later goes where the setting "new" says.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'list'     => $list,
				'by'       => array(
					'type'        => 'string',
					'enum'        => array( 'title', 'title_desc', 'newest', 'oldest', 'reverse' ),
					'description' => 'title: from A to Z. title_desc: from Z to A. newest and oldest: by date, not for categories. reverse: the order of now, upside down.',
				),
				'language' => $language,
			),
			'required'    => array( 'list', 'by' ),
			'returns'     => $undo,
			'run'         => __NAMESPACE__ . '\\act_sort',
		),
		'take-order-away' => array(
			'label'       => __( 'Take an order away', 'openplug-order' ),
			'description' => 'Forgets the order given to a list: it is shown as WordPress does, by date or by name. For a list inside a category, it follows the general order again.',
			'kind'        => 'delete',
			'warning'     => 'The order given by hand to this list goes. It can be undone only until something else is moved.',
			'capability'  => 'edit_posts',
			'input'       => array( 'list' => $list ),
			'required'    => array( 'list' ),
			'returns'     => $undo,
			'run'         => __NAMESPACE__ . '\\act_away',
		),
		'put-back'        => array(
			'label'       => __( 'Put an order back', 'openplug-order' ),
			'description' => '',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'inner'       => true,
			'run'         => static function ( $input ) {
				$thing = thing( $input['key'] );
				if ( ! $thing || ! may_order( $thing ) ) {
					return no_list();
				}
				$now = put_back( $thing, $input['changes'] );
				if ( is_wp_error( $now ) ) {
					return $now;
				}
				delete_option( LAST );
				return array(
					'done' => true,
					'undo' => array(
						'action' => 'openplug-order/put-back',
						'input'  => array( 'changes' => $now ) + $input,
					),
				);
			},
		),
		'undo-order'      => array(
			'label'       => __( 'Undo the last move', 'openplug-order' ),
			'told'        => __( 'Last move taken back', 'openplug-order' ),
			'description' => 'Takes back the last change of order, with the key given in "undo".',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array( 'key' => array( 'type' => 'string' ) ),
			'required'    => array( 'key' ),
			'returns'     => 'done.',
			'run'         => static function ( $input ) {
				$last = last_change();
				if ( $last && ! may_order( thing( $last['key'] ) ) ) {
					return no_list();
				}
				$done = undo( $input['key'] );
				return is_wp_error( $done ) ? $done : array( 'done' => true );
			},
		),
	);
}

/**
 * The answer when a list is not there, is off, or is not for who asks.
 *
 * @return \WP_Error
 */
function no_list() {
	return new \WP_Error( 'openplug_no_list', 'This list does not exist, its order is off, or the person signed in may not change it. get-lists says which there are; change-settings turns them on, with "types" and "taxonomies". Nothing has changed.', array( 'status' => 404 ) );
}

/**
 * The list an action is about.
 *
 * @param array $input Input.
 * @return array|null
 */
function wanted_list( array $input ) {
	$thing = thing( $input['list'] );
	return $thing && may_order( $thing ) ? $thing : null;
}

/**
 * The answer after a change.
 *
 * @param true|\WP_Error $done What happened.
 * @param array          $more What else to say.
 * @return array|\WP_Error
 */
function changed( $done, array $more = array() ) {
	return is_wp_error( $done ) ? $done : array(
		'done'    => true,
		'history' => told( thing( last_change()['key'] ), isset( $more['message'] ) ? $more['message'] : '' ),
	) + $more + array(
		'undo' => array(
			'action' => 'openplug-order/undo-order',
			'input'  => array( 'key' => last_change()['id'] ),
		),
	);
}

/**
 * Action: the lists.
 *
 * @return array
 */
function act_lists() {
	$known = array();
	foreach ( lists() as $list ) {
		$known[ $list['thing']['key'] ] = $list;
	}
	$all = array();
	foreach ( array(
		'post:' => available_types(),
		'term:' => available_taxonomies(),
	) as $kind => $names ) {
		foreach ( $names as $type => $name ) {
			$list = isset( $known[ $kind . $type ] ) ? $known[ $kind . $type ] : null;
			$own  = array();
			foreach ( $list ? $list['own'] : array() as $term ) {
				$own[] = array(
					'list' => $kind . $type . ':' . $term->term_id,
					'name' => plain( $term->name ),
				);
			}
			$all[] = array(
				'list'      => $kind . $type,
				'name'      => $name,
				'turned_on' => (bool) $list,
			) + ( $list ? array(
				'items'  => $list['all'],
				'placed' => $list['placed'],
				'own'    => $own,
			) : array() );
		}
	}
	return array( 'lists' => $all );
}

/**
 * Action: reads an order.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_read( array $input ) {
	$thing = wanted_list( $input );
	if ( ! $thing ) {
		return no_list();
	}
	$items = in_language( $thing, items( $thing ), asked_language( $input ) );
	$ids   = array_keys( as_tree( $items ) );
	$page  = isset( $input['page'] ) ? $input['page'] : 1;
	$shown = array_slice( $ids, ( $page - 1 ) * 200, 200 );
	'post' === $thing['kind'] && _prime_post_caches( $shown, false, false );
	$list = array();
	foreach ( $shown as $id ) {
		$one = array(
			'id'     => $id,
			'title'  => title_of( $thing, $id ),
			'parent' => $items[ $id ]['parent'],
			'placed' => $items[ $id ]['number'] > 0,
		);
		if ( 'post' === $thing['kind'] ) {
			$one['status'] = get_post_status( $id );
			$one['date']   = get_the_date( 'Y-m-d', $id );
		}
		$list[] = $one;
	}
	return array(
		'total' => count( $ids ),
		'page'  => $page,
		'more'  => count( $ids ) > $page * 200,
		'items' => $list,
	);
}

/**
 * The language asked for, or the main one.
 *
 * @param array $input Input.
 * @return string Empty on a site with one language.
 */
function asked_language( array $input ) {
	$languages = languages();
	return isset( $input['language'], $languages[ $input['language'] ] ) ? $input['language'] : (string) array_key_first( $languages );
}

/**
 * Action: moves something.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_move( array $input ) {
	$thing = wanted_list( $input );
	if ( ! $thing ) {
		return no_list();
	}
	$other = in_array( $input['place'], array( 'before', 'after' ), true ) ? ( isset( $input['other'] ) ? $input['other'] : 0 ) : 0;
	$done  = move( $thing, $input['id'], $input['place'], $other );
	return changed( $done, is_wp_error( $done ) ? array() : array( 'message' => where_now( $thing, $input['id'], $input['place'], $other ) ) );
}

/**
 * Action: gives an order.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_set( array $input ) {
	$thing = wanted_list( $input );
	if ( ! $thing ) {
		return no_list();
	}
	$ids     = array_values( array_unique( $input['ids'] ) );
	$items   = items( $thing );
	$unknown = array_diff( $ids, array_keys( $items ) );
	if ( $unknown ) {
		return new \WP_Error( 'openplug_unknown', sprintf( 'Not in this list: %s. Nothing has changed.', implode( ', ', $unknown ) ), array( 'status' => 400 ) );
	}
	$parents = array_unique( array_column( array_intersect_key( $items, array_flip( $ids ) ), 'parent' ) );
	if ( count( $parents ) > 1 ) {
		return new \WP_Error( 'openplug_not_beside', 'These do not have the same parent: send one request for each parent. Nothing has changed.', array( 'status' => 400 ) );
	}
	$parent = reset( $parents );
	$rest   = array_filter(
		in_language( $thing, $items, language_of( $ids[0], $thing['kind'], $thing['type'] ) ),
		static function ( $item ) use ( $parent ) {
			return $item['parent'] === $parent;
		}
	);
	return changed( arrange( $thing, array( array_merge( $ids, array_values( array_diff( array_keys( $rest ), $ids ) ) ) ), $items ) );
}

/**
 * Action: sorts a whole list.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_sort( array $input ) {
	$thing = wanted_list( $input );
	if ( ! $thing ) {
		return no_list();
	}
	if ( ! isset( ways( $thing )[ $input['by'] ] ) ) {
		return new \WP_Error( 'openplug_no_date', 'Categories have no date. Sort them by title. Nothing has changed.', array( 'status' => 400 ) );
	}
	return changed( sort_all( $thing, $input['by'], asked_language( $input ) ) );
}

/**
 * Action: takes an order away.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_away( array $input ) {
	$thing = wanted_list( $input );
	return $thing ? changed( start_again( $thing ) ) : no_list();
}
