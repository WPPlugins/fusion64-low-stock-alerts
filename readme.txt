=== Low Stock Alerts & Reorder List for WooCommerce – Zeejay Studio ===
Contributors: zeejay90
Tags: low stock, stock alert, stock notification, inventory, reorder
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Low stock notification for WooCommerce: one daily email listing every low or out of stock product, plus a reorder list and CSV export.

== Description ==

Need a WooCommerce low stock alert you will actually read? WooCommerce sends a separate email each time a single product drops to low stock, and those emails are easy to miss. Low Stock Alerts gives you one clear daily summary and a reorder list you can send to your supplier.

**Features**

* One daily low stock email (stock alert) listing every low-stock and out-of-stock product and variation
* Choose who receives it and at what hour
* No email on days when nothing is low (optional)
* A reorder list under WooCommerce > Low Stock, sorted by stock level
* A suggested reorder quantity based on a "reorder up to" level you set
* CSV export for your supplier or spreadsheet
* A "Send digest now" button
* Uses the low stock amount set on each product, then your plugin threshold, then the WooCommerce default
* Compatible with WooCommerce High-Performance Order Storage (HPOS)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate the plugin. WooCommerce must be active.
3. Go to WooCommerce > Low Stock to see the list and set up the daily email.

Only products with "Manage stock" turned on are checked.

== Frequently Asked Questions ==

= Why didn't I get an email? =

The email only goes out when at least one product is low on stock (unless you turn off "Quiet days"). WordPress also needs to be able to send email, so if other emails from your site don't arrive, use an SMTP plugin. The daily schedule runs on WP-Cron, which runs when someone visits your site.

= How is the suggested reorder quantity calculated? =

"Reorder up to" minus the current stock. For example, with "Reorder up to" set to 20 and 3 in stock, the suggestion is 17.

== Screenshots ==

1. The reorder list under WooCommerce > Low Stock.
2. The daily email.

== Changelog ==

= 1.0.2 =
* New plugin name: Low Stock Alerts & Reorder List for WooCommerce.
* The plugin is now published by Zeejay Studio (same author account, settings and support).

= 1.0.1 =
* A one-time, dismissible notice asking for a review after your first low-stock email has been sent.

= 1.0.0 =
* First release.
