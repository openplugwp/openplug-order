<?php
/**
 * Plugin Name:       OPOrder
 * Description:       Put pages, posts, any other content and categories in the order you want, by dragging them in the lists of WordPress.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OpenPlugWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openplug-order
 * Update URI:        https://openplugwp.com/plugins/openplug-order/
 *
 * @package OpenPlug\Order
 */

namespace OpenPlug\Order;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';
const NUMBER  = '_openplug_order';    // On a category: its place among the others.
const OWN     = '_openplug_order_in_'; // On a category, with a content type: what is inside has an order of its own there.
const LAST    = 'openplug_order_last'; // The last change, to take it back.

require_once __DIR__ . '/includes/suite.php';
require_once __DIR__ . '/includes/actions.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/language.php';
require_once __DIR__ . '/includes/things.php';
require_once __DIR__ . '/includes/order.php';
require_once __DIR__ . '/includes/fresh.php';
require_once __DIR__ . '/includes/show.php';

/**
 * Loads what only the dashboard needs, and who asks for it from outside: see actions.php.
 */
function load_admin() {
	require_once __DIR__ . '/includes/page.php';
	require_once __DIR__ . '/includes/arrange.php';
	require_once __DIR__ . '/includes/list.php';
	require_once __DIR__ . '/includes/requests.php';
	require_once __DIR__ . '/includes/abilities.php';
	require_once __DIR__ . '/includes/moves.php';
}
if ( is_admin() ) {
	load_admin();
}

/**
 * Settings of the plugin.
 *
 * @return Settings
 */
function settings() {
	static $settings = null;
	if ( null === $settings ) {
		$settings = new Settings(
			'openplug_order',
			array(
				'types'      => array(),
				'taxonomies' => array(),
				'new'        => 'first',
				'where'      => 'all',
				'next'       => 'list',
				'languages'  => 1,
			),
			__NAMESPACE__ . '\\settings_page'
		);
	}
	return $settings;
}
settings();

register_activation_hook(
	__FILE__,
	static function ( $network ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			settings()->begin();
			$site && restore_current_blog();
		}
	}
);
