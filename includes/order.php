<?php
/**
 * Reads and writes the order. Posts keep it in the field WordPress has for it, "Order"; what is inside one category in
 * the column WordPress has beside that link; the categories in a field of ours.
 *
 * Numbers start at 1. Zero means "not put in order yet": those come first, as WordPress would show them.
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Everything in a thing, in its order.
 *
 * @param array $thing From thing().
 * @return array[] ID => parent, number.
 */
function items( array $thing ) {
	global $wpdb;
	// phpcs:disable WordPress.DB -- All of them at once, whatever language or plugin hides some.
	if ( 'term' === $thing['kind'] ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id AS id, x.parent, COALESCE( MAX( m.meta_value + 0 ), 0 ) AS number FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id LEFT JOIN {$wpdb->termmeta} m ON m.term_id = t.term_id AND m.meta_key = %s WHERE x.taxonomy = %s GROUP BY t.term_id, x.parent, t.name ORDER BY number, t.name", NUMBER, $thing['type'] ) );
	} elseif ( $thing['term'] ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, 0 AS parent, r.term_order AS number FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID AND r.term_taxonomy_id = %d WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) ORDER BY r.term_order, p.menu_order, p.post_date DESC, p.ID DESC", $thing['term']->term_taxonomy_id, $thing['type'] ) );
	} else {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID AS id, post_parent AS parent, menu_order AS number FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) ORDER BY menu_order, " . ( $thing['nested'] ? 'post_title' : 'post_date DESC, ID DESC' ), $thing['type'] ) );
	}
	// phpcs:enable
	$items = array();
	foreach ( (array) $rows as $row ) {
		$items[ (int) $row->id ] = array(
			'parent' => $thing['nested'] ? (int) $row->parent : 0,
			'number' => (int) $row->number,
		);
	}
	return $items;
}

/**
 * Those of a list in one language. Those in no language are in all.
 *
 * @param array   $thing    From thing().
 * @param array[] $items    From items().
 * @param string  $language Code, or empty for everything.
 * @return array[]
 */
function in_language( array $thing, array $items, $language ) {
	if ( '' === $language || ! languages() ) {
		return $items;
	}
	if ( 'post' === $thing['kind'] ) {
		update_object_term_cache( array_keys( $items ), $thing['type'] ); // The language is often a term: all at once.
	}
	return array_filter(
		$items,
		static function ( $id ) use ( $thing, $language ) {
			return in_array( language_of( $id, $thing['kind'], $thing['type'] ), array( '', $language ), true );
		},
		ARRAY_FILTER_USE_KEY
	);
}

/**
 * The items of a nested list as people see them: each followed by those below it.
 *
 * @param array[] $items From items().
 * @return int[] ID => level.
 */
function as_tree( array $items ) {
	$below = array();
	foreach ( $items as $id => $item ) {
		$below[ isset( $items[ $item['parent'] ] ) && $item['parent'] !== $id ? $item['parent'] : 0 ][] = $id;
	}
	$tree = array();
	$walk = static function ( $parent, $level ) use ( &$walk, &$tree, $below ) {
		foreach ( isset( $below[ $parent ] ) ? $below[ $parent ] : array() as $id ) {
			if ( ! isset( $tree[ $id ] ) ) {
				$tree[ $id ] = $level;
				$walk( $id, $level + 1 );
			}
		}
	};
	$walk( 0, 0 );
	return $tree + array_fill_keys( array_keys( $items ), 0 ); // A circle of parents leads to nobody: they go last.
}

/**
 * Moves something beside another, or to one of the ends. What is below it goes with it.
 *
 * @param array  $thing From thing().
 * @param int    $id    What to move.
 * @param string $place before, after, first or last.
 * @param int    $other Before or after which.
 * @return true|\WP_Error
 */
function move( array $thing, $id, $place, $other = 0 ) {
	$items = items( $thing );
	if ( ! isset( $items[ $id ] ) || ( in_array( $place, array( 'before', 'after' ), true ) && ! isset( $items[ $other ] ) ) ) {
		return new \WP_Error( 'openplug_gone', $thing['term'] ? __( 'One of the two is not in this category, or only in one below it. Nothing has changed.', 'openplug-order' ) : __( 'One of the two is no longer there. Load the page again. Nothing has changed.', 'openplug-order' ), array( 'status' => 404 ) );
	}
	if ( $other && $items[ $other ]['parent'] !== $items[ $id ]['parent'] ) {
		return new \WP_Error( 'openplug_not_beside', __( 'The two are not under the same parent. To move something under another, change its parent. Nothing has changed.', 'openplug-order' ), array( 'status' => 400 ) );
	}
	$beside = array_filter(
		in_language( $thing, $items, language_of( $id, $thing['kind'], $thing['type'] ) ),
		static function ( $item ) use ( $items, $id ) {
			return $item['parent'] === $items[ $id ]['parent'];
		}
	);
	$beside[ $id ] = $items[ $id ];
	if ( $other ) {
		$beside += array( $other => $items[ $other ] ); // In another language, if the list shows them together.
	}
	$ids = array_values( array_diff( array_keys( $beside ), array( $id ) ) );
	if ( 'first' === $place ) {
		array_unshift( $ids, $id );
	} elseif ( 'last' === $place ) {
		$ids[] = $id;
	} else {
		array_splice( $ids, array_search( $other, $ids, true ) + ( 'after' === $place ? 1 : 0 ), 0, array( $id ) );
	}
	return arrange( $thing, array( $ids ), $items );
}

/**
 * Gives a new order to one or more groups, each made of things with the same parent.
 *
 * @param array        $thing  From thing().
 * @param int[][]      $groups IDs in their new order.
 * @param array[]|null $items  From items(), if already read.
 * @return true|\WP_Error
 */
function arrange( array $thing, array $groups, $items = null ) {
	$items   = null === $items ? items( $thing ) : $items;
	$numbers = array();
	foreach ( $groups as $ids ) {
		foreach ( array_values( $ids ) as $place => $id ) {
			if ( isset( $items[ $id ] ) ) {
				$numbers[ $id ] = $place + 1;
			}
		}
	}
	$changes = array( change_of( $thing, $numbers, $items ) );
	if ( settings()->get( 'languages' ) && languages() ) {
		$changes = array_merge( $changes, in_the_others( $thing, $numbers, $items ) );
	}
	return write( $thing, $changes );
}

/**
 * One change of numbers, with what was there before.
 *
 * @param array   $thing   From thing().
 * @param int[]   $numbers ID => number.
 * @param array[] $items   From items().
 * @return array key, numbers, before, own (whether the category had an order of its own).
 */
function change_of( array $thing, array $numbers, array $items ) {
	$before = array();
	foreach ( $numbers as $id => $number ) {
		if ( $items[ $id ]['number'] === $number ) {
			unset( $numbers[ $id ] );
		} else {
			$before[ $id ] = $items[ $id ]['number'];
		}
	}
	return array(
		'key'     => $thing['key'],
		'numbers' => $numbers,
		'before'  => $before,
		'own'     => $thing['term'] ? has_own_order( $thing['term']->term_id, $thing['type'] ) : false,
	);
}

/**
 * The same order for the translations: each gets the number of what it translates.
 *
 * @param array   $thing   From thing().
 * @param int[]   $numbers ID => number.
 * @param array[] $items   From items().
 * @return array[] Changes, as from change_of().
 */
function in_the_others( array $thing, array $numbers, array $items ) {
	$by = array(); // Language => ID => number.
	foreach ( $numbers as $id => $number ) {
		foreach ( translations_of( $id, $thing['kind'] ) as $language => $other ) {
			if ( $other !== $id && ! isset( $numbers[ $other ] ) ) {
				$by[ $language ][ $other ] = $number;
			}
		}
	}
	if ( ! $thing['term'] ) {
		$all = array_intersect_key( array_replace( array(), ...array_values( $by ) ), $items );
		return $all ? array( change_of( $thing, $all, $items ) ) : array();
	}
	$changes = array();
	$terms   = translations_of( $thing['term']->term_id, 'term' );
	foreach ( $by as $language => $others ) { // The category has its translation too.
		$there = isset( $terms[ $language ] ) ? thing( 'post:' . $thing['type'] . ':' . $terms[ $language ] ) : null;
		if ( $there ) {
			$theirs    = items( $there );
			$changes[] = change_of( $there, array_intersect_key( $others, $theirs ), $theirs );
		}
	}
	return $changes;
}

/**
 * Writes changes, and remembers them to take them back.
 *
 * @param array   $thing   From thing().
 * @param array[] $changes From change_of().
 * @param bool    $reset   Whether the order is being taken away: a category goes back to the order of everywhere.
 * @return true|\WP_Error
 */
function write( array $thing, array $changes, $reset = false ) {
	global $wpdb;
	$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB -- All or nothing: thousands of numbers half new and half old are no order at all.
	foreach ( $changes as $change ) {
		$one = thing( $change['key'] );
		if ( ! $one ) {
			continue;
		}
		if ( ! save_numbers( $one, $change['numbers'] ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB
			forget_read( $changes );
			return new \WP_Error( 'openplug_database', __( 'The database refused to save the order, so it was left as it was. Try again, and if it happens again ask your hosting provider about database errors.', 'openplug-order' ), array( 'status' => 500 ) );
		}
		if ( $one['term'] ) {
			$reset ? delete_term_meta( $one['term']->term_id, OWN . $one['type'] ) : update_term_meta( $one['term']->term_id, OWN . $one['type'], 1 );
		}
	}
	$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB
	History::way( 'openplug-order/put-back', array( 'key' => $thing['key'], 'changes' => array_map( __NAMESPACE__ . '\\without_numbers', $changes ) ) );
	update_option(
		LAST,
		array(
			'id'      => wp_generate_password( 12, false ),
			'key'     => $thing['key'],
			'time'    => time(),
			'changes' => array_map( __NAMESPACE__ . '\\without_numbers', $changes ),
		),
		false
	);
	tell_all( $thing );
	return true;
}

/**
 * Forgets what was read of the things of some changes, after the database has gone back.
 *
 * @param array[] $changes Changes.
 */
function forget_read( array $changes ) {
	foreach ( $changes as $change ) {
		$one = thing( $change['key'] );
		wp_cache_delete_multiple( array_keys( $change['before'] ), 0 === strpos( $change['key'], 'term:' ) ? 'term_meta' : 'posts' );
		if ( $one && $one['term'] ) {
			wp_cache_delete( $one['term']->term_id, 'term_meta' );
		}
	}
}

/**
 * Writes numbers in the database, many at a time.
 *
 * @param array $thing   From thing().
 * @param int[] $numbers ID => number.
 * @return bool
 */
function save_numbers( array $thing, array $numbers ) {
	global $wpdb;
	foreach ( array_chunk( $numbers, 500, true ) as $part ) {
		$ids = implode( ',', array_map( 'intval', array_keys( $part ) ) );
		// phpcs:disable WordPress.DB -- Only whole numbers, and our own fields.
		if ( 'term' === $thing['kind'] ) {
			$done = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key = %s AND term_id IN ($ids)", NUMBER ) );
			$rows = array();
			foreach ( array_filter( $part ) as $id => $number ) {
				$rows[] = $wpdb->prepare( '(%d, %s, %d)', $id, NUMBER, $number );
			}
			if ( false !== $done && $rows ) {
				$done = $wpdb->query( "INSERT INTO {$wpdb->termmeta} (term_id, meta_key, meta_value) VALUES " . implode( ',', $rows ) );
			}
		} else {
			$cases = '';
			foreach ( $part as $id => $number ) {
				$cases .= ' WHEN ' . (int) $id . ' THEN ' . (int) $number;
			}
			$done = $thing['term']
				? $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->term_relationships} SET term_order = CASE object_id $cases END WHERE term_taxonomy_id = %d AND object_id IN ($ids)", $thing['term']->term_taxonomy_id ) )
				: $wpdb->query( "UPDATE {$wpdb->posts} SET menu_order = CASE ID $cases END WHERE ID IN ($ids)" );
		}
		// phpcs:enable
		wp_cache_delete_multiple( array_keys( $part ), 'term' === $thing['kind'] ? 'term_meta' : 'posts' );
		if ( false === $done ) {
			return false;
		}
	}
	return true;
}

/**
 * Takes away what WordPress and the caches remember of an order.
 *
 * @param array $thing From thing().
 */
function tell_all( array $thing ) {
	wp_cache_set_posts_last_changed();
	wp_cache_set_terms_last_changed();
	if ( 'term' === $thing['kind'] && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( $thing['type'] . '_relationships' ); // The categories of each post are kept in their order.
	}
	// A list can be on any page: the ready-made ones go, ours and those of the plugins people use most.
	foreach ( array( '\\OpenPlug\\Cache\\purge_all', 'wp_cache_clear_cache', 'w3tc_flush_all', 'rocket_clean_domain', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache', 'wphb_clear_page_cache' ) as $function ) {
		if ( function_exists( $function ) ) {
			call_user_func( $function );
		}
	}
	foreach ( array( 'cache_enabler_clear_complete_cache', 'litespeed_purge_all', 'breeze_clear_all_cache' ) as $action ) {
		do_action( $action ); // phpcs:ignore WordPress.NamingConventions -- Actions the page caches listen to.
	}

	/**
	 * Fires when an order has changed.
	 *
	 * @param string $key What: post:project, post:project:12 (inside category 12) or term:genre. Empty when the settings have changed.
	 */
	do_action( 'openplug_order_changed', $thing['key'] );
}

/**
 * Puts everything in order once, by title or by date. From then on it can be changed by hand.
 *
 * @param array  $thing    From thing().
 * @param string $by       title, title_desc, newest, oldest or reverse. Categories have no date.
 * @param string $language Only what is in this language, or empty.
 * @return true|\WP_Error
 */
function sort_all( array $thing, $by, $language = '' ) {
	$items = items( $thing );
	$ids   = array_keys( in_language( $thing, $items, $language ) );
	if ( 'reverse' === $by ) {
		$ids = array_reverse( $ids );
	} else {
		if ( 'post' === $thing['kind'] ) {
			_prime_post_caches( $ids, false, false );
		} else {
			_prime_term_caches( $ids, false );
		}
		$value = array();
		foreach ( $ids as $id ) {
			$value[ $id ] = 0 === strpos( $by, 'title' ) ? remove_accents( title_of( $thing, $id ) ) : ( 'post' === $thing['kind'] ? get_post( $id )->post_date : $id );
		}
		uksort(
			$value,
			static function ( $a, $b ) use ( $value, $by ) {
				$first = 0 === strpos( $by, 'title' ) ? strnatcasecmp( $value[ $a ], $value[ $b ] ) : $value[ $a ] <=> $value[ $b ];
				$first = 0 === $first ? $a <=> $b : $first;
				return in_array( $by, array( 'title_desc', 'newest' ), true ) ? -$first : $first;
			}
		);
		$ids = array_keys( $value );
	}
	$groups = array();
	foreach ( $ids as $id ) {
		$groups[ $items[ $id ]['parent'] ][] = $id;
	}
	return arrange( $thing, $groups, $items );
}

/**
 * Takes an order away: everything as WordPress shows it, or, inside a category, as everywhere else.
 *
 * @param array $thing From thing().
 * @return true|\WP_Error
 */
function start_again( array $thing ) {
	$items = items( $thing );
	return write( $thing, array( change_of( $thing, array_fill_keys( array_keys( $items ), 0 ), $items ) ), true );
}

/**
 * The last change, if it can still be taken back.
 *
 * @return array id, key, time and changes. Empty when there is none.
 */
function last_change() {
	$last = get_option( LAST );
	return is_array( $last ) && isset( $last['changes'] ) && thing( $last['key'] ) ? $last : array();
}

/**
 * Takes the last change back.
 *
 * @param string $id Which: only if nothing else has changed since.
 * @return array|\WP_Error The thing.
 */
function undo( $id ) {
	$last = last_change();
	if ( ! $last || $id !== $last['id'] ) {
		return new \WP_Error( 'openplug_too_late', __( 'Something else was moved after this, so it can\'t be taken back alone. Nothing has changed.', 'openplug-order' ), array( 'status' => 409 ) );
	}
	$thing = thing( $last['key'] );
	$done  = put_back( $thing, $last['changes'] );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	delete_option( LAST );
	return $thing;
}

/**
 * A change as it is kept: what there was before, without what was written.
 *
 * @param array $change Change.
 * @return array
 */
function without_numbers( array $change ) {
	unset( $change['numbers'] );
	return $change;
}

/**
 * Puts back the numbers of before.
 *
 * @param array   $thing   The list.
 * @param array[] $changes What there was, in it and in those that follow it.
 * @return array[]|\WP_Error What there was now, to go forward again.
 */
function put_back( array $thing, array $changes ) {
	global $wpdb;
	$now = array();
	$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB
	foreach ( $changes as $change ) {
		$one = thing( $change['key'] );
		if ( ! $one ) {
			continue;
		}
		$ids = array_map( 'intval', array_keys( $change['before'] ) );
		$own = $one['term'] ? (bool) get_term_meta( $one['term']->term_id, OWN . $one['type'], true ) : false;
		$was = array_fill_keys( $ids, 0 );
		foreach ( array_chunk( $ids, 500 ) as $part ) {
			$list = implode( ',', $part );
			// phpcs:disable WordPress.DB -- Only whole numbers, and our own fields.
			if ( 'term' === $one['kind'] ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT term_id AS id, meta_value AS number FROM {$wpdb->termmeta} WHERE meta_key = %s AND term_id IN ($list)", NUMBER ) );
			} elseif ( $one['term'] ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object_id AS id, term_order AS number FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d AND object_id IN ($list)", $one['term']->term_taxonomy_id ) );
			} else {
				$rows = $wpdb->get_results( "SELECT ID AS id, menu_order AS number FROM {$wpdb->posts} WHERE ID IN ($list)" );
			}
			// phpcs:enable
			foreach ( $rows as $row ) {
				$was[ (int) $row->id ] = (int) $row->number;
			}
		}
		$now[] = array(
			'before' => $was,
			'own'    => $own,
		) + $change;
		if ( ! save_numbers( $one, array_map( 'intval', $change['before'] ) ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB
			forget_read( $changes );
			return new \WP_Error( 'openplug_database', __( 'The database refused to save the order, so it was left as it was. Try again, and if it happens again ask your hosting provider about database errors.', 'openplug-order' ), array( 'status' => 500 ) );
		}
		if ( $one['term'] ) {
			$change['own'] ? update_term_meta( $one['term']->term_id, OWN . $one['type'], 1 ) : delete_term_meta( $one['term']->term_id, OWN . $one['type'] );
		}
	}
	$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB
	tell_all( $thing );
	return $now;
}
