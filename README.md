<p align="center">
  <a href="https://wordpress.org/plugins/apirosync-product-sync-for-woocommerce/"><img src=".wordpress-org/banner-1544x500.png" alt="Apiro Product Sync for WooCommerce" width="100%"></a>
</p>

# Apiro Product Sync for WooCommerce

**Imports supplier products and keeps prices and stock up to date.**

[![Plugin version](https://img.shields.io/wordpress/plugin/v/apirosync-product-sync-for-woocommerce)](https://wordpress.org/plugins/apirosync-product-sync-for-woocommerce/) [![Minimum WordPress version](https://img.shields.io/wordpress/plugin/wp-version/apirosync-product-sync-for-woocommerce)](https://wordpress.org/plugins/apirosync-product-sync-for-woocommerce/) [![Minimum PHP version](https://img.shields.io/wordpress/plugin/required-php/apirosync-product-sync-for-woocommerce)](https://wordpress.org/plugins/apirosync-product-sync-for-woocommerce/)

### [Get it on WordPress.org](https://wordpress.org/plugins/apirosync-product-sync-for-woocommerce/)

If your supplier has a product API, you should not have to copy products by hand. Apiro Product Sync reads the API, matches its fields to WooCommerce, and keeps your shop up to date on a schedule.

![Match API fields to WooCommerce](.wordpress-org/screenshot-2.png)

## Features

- **Several suppliers at once.** Each connection keeps its own settings, mapping, schedule and products.
- **Automatic field matching.** Common names are matched for you. Adjust values on the way in, such as adding a 20% markup.
- **Careful with prices.** Reads formats such as `$1,299.00` and `1.299,00 €`. A price that cannot be read is skipped and logged, never guessed.
- **Preview first.** See the products before anything is imported.
- **Schedules and webhooks.** Sync hourly to weekly, or let your supplier push changes.
- **Roll back.** Undo an import from the history screen.
- **Protected credentials.** Tokens, passwords and keys are encrypted in the database where OpenSSL is available.

## Install

In WordPress, go to **Plugins > Add New Plugin**, search for **Apiro Product Sync** and select **Install Now**. You can also download it from [WordPress.org](https://wordpress.org/plugins/apirosync-product-sync-for-woocommerce/).

1. Install and activate [WooCommerce](https://wordpress.org/plugins/woocommerce/), then this plugin.
2. Open **ApiroSync** in the WordPress menu and add a connection.
3. Match the fields, check the preview, then import.

Needs WordPress 6.0 or newer and PHP 8.0 or newer.

## Screenshots

<details>
<summary>See all screenshots</summary>

**Connect a supplier's API**

![Connect a supplier's API](.wordpress-org/screenshot-1.png)

**Match API fields to WooCommerce**

![Match API fields to WooCommerce](.wordpress-org/screenshot-2.png)

**Adjust values, such as adding a markup**

![Adjust values, such as adding a markup](.wordpress-org/screenshot-3.png)

**Preview products before importing**

![Preview products before importing](.wordpress-org/screenshot-4.png)

**Choose how often to sync**

![Choose how often to sync](.wordpress-org/screenshot-5.png)

</details>

## Good to know

Simple products only for now, and the API must return JSON. Rolling back deletes the products that import created, so make a backup before large imports.

## Code

| Path | What it holds |
|---|---|
| `includes/` | Connections, field mapping, importer, scheduler, webhooks and history |
| `assets/` | Admin styles and scripts |
| `uninstall.php` | Cleans up when the plugin is deleted |

## Help and links

- [Support forum](https://wordpress.org/support/plugin/apirosync-product-sync-for-woocommerce/)
- [Changelog](https://wordpress.org/plugins/apirosync-product-sync-for-woocommerce/#developers)
- [Leave a review](https://wordpress.org/support/plugin/apirosync-product-sync-for-woocommerce/reviews/#new-post)
- [Report a bug or suggest a change](https://github.com/fakhrul62/api-wooimporter/issues)

## More Apiro plugins

- [Apiro Assistant](https://wordpress.org/plugins/apirosite-assistant/): an AI chat widget that answers visitors from your own site
- [Apiro Icons](https://wordpress.org/plugins/apiro-icons/): 28,000+ free icons in the Elementor icon picker
- [Apiro Auto SEO Metadata Filler](https://wordpress.org/plugins/apiro-auto-seo-metadata-filler/): fills empty Yoast SEO titles, descriptions and keyphrases

## License

[GPL-2.0-or-later](LICENSE). Not affiliated with or endorsed by WooCommerce.
