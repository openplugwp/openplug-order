=== OPOrder ===
Contributors: openplugwp
Tags: post order, page order, drag and drop, category order, sort
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Put pages, posts, any other content and categories in the order you want, by dragging them in the lists of WordPress.

== Description ==

A handle appears on each row, in the lists of WordPress. Drag it, and visitors see the same order. Nothing changes on the site until you move something.

= What it does =

* Drag pages, posts, any other content and categories in their own lists: with the mouse, a finger or the arrows of the keyboard. What is below a page moves with it.
* Undo after each move.
* Everything on one page, with pictures, to move things far without turning pages.
* Another order inside one category. Everywhere else the general order stays.
* Sorts a list once, by name or by date, as a start.
* New content goes at the top or at the bottom, as you prefer.
* The links to the previous and the next post follow your order.
* On a site in more languages, translations take the same place, or each language has its own order.

= What it leaves out =

* Moving a page under another: change its parent in Quick Edit.
* An order inside a category for content with parents, such as pages, and for what is only in a category below it.
* Categories of products: the shop puts them in order by itself.
* Lists a theme asks for in another way, such as by name or at random. Feeds, searches, archives by date and what is called “latest” stay by date.

= For developers =

* `'openplug_order' => false` in the arguments of `WP_Query`, `get_posts()` or `get_terms()` leaves that list as it is.
* `openplug_order_types` and `openplug_order_taxonomies` filter what can be put in order.
* `openplug_order_changed` fires when an order has changed.

== Frequently Asked Questions ==

= I dragged a row, but the site did not change. Why? =

The theme may ask for that list by name, at random or in another way of its own: then its choice wins. If the site keeps ready-made pages, clear them. Those of the plugins people use most are cleared by themselves.

= Will my news be in order by date? =

Yes, unless you turn on Posts and move one. For news, by date is often better: visitors look for the latest.

= I used another plugin for this. Do I start again? =

No. The order of pages and posts is in the field WordPress has for it, which nearly all use. That of categories is taken over the first time you turn them on, if the other plugin kept it in the usual place.

= Who can move things? =

Who can edit the pages or posts of others, and for categories who can manage them.

= What happens if I delete the plugin? =

The site shows everything as WordPress does. The field “Order” of pages and posts stays.

== Changelog ==

= 1.1.0 =
* From openplugwp.com: new versions show in Dashboard, Updates, and install with a click. Each one is signed, and one that is not ours is refused.

= 1.0.1 =
* Ready for the WordPress.org directory: the actions for AI tools are offered only where WordPress knows them.

= 1.0.0 =
* First public version.
