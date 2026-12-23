=== Apiro Product Sync for WooCommerce – REST API Product Import ===
Contributors: fakhrulalam16
Tags: woocommerce, product import, rest api, stock sync, dropshipping
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import products from supplier REST APIs into WooCommerce and keep prices and stock up to date. Automatic field matching, schedules and rollback.

== Description ==

If your supplier has a product API, you should not have to copy products by hand. Apiro Product Sync reads the API, matches its fields to WooCommerce, and keeps your shop up to date on a schedule.

= How it works =

1. **Connect.** Paste the API address and add your token, key or password if it needs one.
2. **Match fields.** Common field names are matched for you. Change any of them, and adjust values on the way in, such as adding a 20% markup.
3. **Preview.** See the products before anything is imported. Pick a few or take them all.
4. **Keep in sync.** Update hourly, twice a day, daily or weekly.

= Features =

* **Several suppliers at once.** Each connection keeps its own settings, mapping, schedule and products.
* **The fields that matter.** Title, descriptions, price, sale price, SKU, stock, weight, categories, tags, main image and up to ten gallery images.
* **Careful with prices.** Reads formats such as `$1,299.00` and `1.299,00 €`. A price that cannot be read is skipped and logged, never guessed.
* **You decide what happens to existing products.** Update them, leave them alone, or only fill in what is missing.
* **Easy to check.** Activity log and import history, with a roll back button for each import.
* **Webhooks.** Let your supplier push changes, protected by a secret.
* **Credentials are protected.** Tokens, passwords and keys are encrypted in your database where OpenSSL is available, and are not sent back to the browser after you save them.

= Good to know =

* Simple products only. Variable products are not supported yet.
* The API must return JSON.
* Roll back deletes the products created by that import. Make a backup before large imports.

Requires WooCommerce. This plugin is not affiliated with or endorsed by WooCommerce.

== External Services ==

The plugin contacts only the API addresses you enter, using the credentials you give it, and downloads product images from the addresses that API returns. This happens when you test a connection, preview or import products, and when a scheduled sync runs. It sends no shop or customer data. Your supplier's own terms and privacy policy apply.

== Installation ==

1. Install and activate WooCommerce.
2. In WordPress, go to Plugins > Add New Plugin and search for "Apiro Product Sync".
3. Install and activate it.
4. Open ApiroSync in the menu and add your first connection.

== Frequently Asked Questions ==

= Which APIs does it work with? =

REST APIs that return products as JSON, either as a plain list or inside a field such as `products`, `items` or `data`. Bearer tokens, basic auth and API keys are supported.

= Does it support variable products? =

Not yet. Products are imported as simple products.

= Can I add my own markup? =

Yes. In Field Mapping, choose Adjust next to the price and multiply by, for example, 1.2.

= Will it overwrite changes I make to products? =

That is your choice. Set "When a product already exists" to update it, leave it as it is, or only fill in what is missing.

= Why did a scheduled sync run late? =

WordPress runs scheduled tasks when your site gets visits. On a quiet site, ask your host to set up a real cron job.

= Are webhooks public? =

No. Requests without the secret you set for that connection are rejected.

== Screenshots ==

1. Connect a supplier's API.
2. Match API fields to WooCommerce fields.
3. Adjust values during import, such as adding a markup.
4. Preview products before importing them.
5. Choose how often to sync.

== Changelog ==

= 1.1.0 =
* New: redesigned admin screens and a new logo.
* New: visual editor for adjusting values, such as price markups. No more JSON.
* Fixed: products could not be found when an API returned them inside a field such as "products", "items" or "data".
* Fixed: products could be imported with a price of 0 when the API sent an empty or zero sale price, a currency symbol, or a thousands separator. Wrong prices are corrected at the next sync.
* Fixed: prices that cannot be read are now skipped and logged instead of being saved as 0.
* Fixed: imports never finished when an API ignored the page number.
* Fixed: product images were downloaded again on every sync.
* Fixed: gallery images could be mapped but were never imported.
* Fixed: "Only fill in what is missing" overwrote existing values.
* Fixed: turning off "Update Existing Products" now leaves imported products unchanged.
* Fixed: missing text and symbols in the admin screens, and wrong webhook addresses on some sites.
* Security: tokens, passwords, keys and webhook secrets are now encrypted in the database and no longer sent to the browser.

= 1.0.2 =
* Rename plugin and bump version to 1.0.2.

= 1.0.1 =
* Minor updates.

= 1.0.0 =
* Initial WordPress.org release.

== Upgrade Notice ==

= 1.1.0 =
Fixes products imported with a price of 0, and encrypts saved API credentials. Please update.
