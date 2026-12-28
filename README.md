# OPOrder

**Put pages, posts, any other content and categories in the order you want, by dragging them.**

A handle appears on each row, in the lists of WordPress. Drag it, and visitors see the same order. Nothing changes on the site until you move something.

Requires WordPress 6.4 and PHP 7.4, or newer. Tested up to WordPress 7.2. Part of OpenPlugWP: open source WordPress plugins, written from scratch.

![All the products on one page, each with a handle to drag](.github/screenshot.png)

## What it does

- Drag pages, posts, any other content and categories in their own lists: with the mouse, a finger or the arrows of the keyboard. What is below a page moves with it.
- **Undo** after each move.
- Everything on one page, with pictures, to move things far without turning pages. In the lists, "Move to the top" and "Move to the bottom".
- Another order inside one category: filter the list by it and drag, or choose it on the page of the plugin. Everywhere else the general order stays.
- Sorts a list once, by name or by date, as a start.
- New content goes at the top or at the bottom, as you prefer.
- The links to the previous and the next post follow your order.
- On a site in more languages, translations take the same place, or each language has its own order.
- If you used another plugin for this, the order is still there.

## Install

Clone the repository into the plugins folder of your site, then activate OPOrder from the Plugins page:

```
git clone https://github.com/openplugwp/openplug-order.git wp-content/plugins/openplug-order
```

Without git: **Code → Download ZIP**, unzip it, rename the folder to `openplug-order` and copy it to `wp-content/plugins`.

## First steps

1. Open **OpenPlugWP → Order** and choose what you want to put in order.
2. Open its list and drag a row by its handle.
3. For another order inside a category, filter the list by it first.

## Your data

- One option for the settings, and one with the last move, to undo it.
- The order of pages, posts and other content is in the field WordPress has for it, "Order". The order inside a category is in the column WordPress has beside that link.
- The order of categories is in a custom field of each.
- For its work it contacts no other server.
- Deleting the plugin removes the settings, the order of categories and the orders inside them. The field "Order" of pages and posts stays: it belongs to WordPress, and a theme or another plugin may be using it.
- The copy from openplugwp.com asks our site for the list of the new versions, when WordPress looks for its own. The list is the same for everybody: the question does not say which site asks, nor which plugins it has. `add_filter( 'openplug_updates', '__return_false' );` turns it off.

## What it leaves out

- Moving a page under another: change its parent in Quick Edit. That changes its address, so it does not happen by dragging.
- An order inside a category for content with parents, such as pages, and for what is only in a category below it.
- Categories of products: the shop puts them in order by itself.
- Lists a theme asks for in another way, such as by name or at random. Feeds, searches, archives by date and what is called "latest" stay by date.
- Themes that ask for the posts of a category with `get_posts()` show the general order there.
- The REST API answers in the order it is asked for.
- The page of the plugin is for administrators. Editors move things in the lists.

## For developers

- What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-order/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
- `'openplug_order' => false` in the arguments of `WP_Query`, `get_posts()` or `get_terms()` leaves that list as it is.
- `openplug_order_types` and `openplug_order_taxonomies` filter what can be put in order.
- `openplug_order_changed` fires when an order has changed.

## Tests

They need Node 22, WP-CLI and a throwaway WordPress with only this plugin active, user and password `admin`. **Never run them on a real site**: they change content, and at the end they delete the plugin.

```
SITE_URL=http://localhost:8080 SITE_PATH=/path/to/wordpress WP=wp node tests/test.mjs
```

## Contributing

Issues and pull requests are welcome, in English. For a new feature, open an issue first: every plugin does one job, and stays small on purpose.

Some files are the same in every OpenPlugWP plugin and are not changed here: `includes/suite.php`, `includes/actions.php`, `includes/settings.php`, `includes/settings.css`, `includes/settings.js`, `includes/language.php`, `includes/leave.php` and `tests/lib.mjs`.

What changed in each version is in the changelog of [readme.txt](readme.txt).

## License

[GPL-2.0-or-later](LICENSE)
