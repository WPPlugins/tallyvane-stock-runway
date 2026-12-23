=== Tallyvane Stock Runway & Dead Stock for WooCommerce ===
Contributors: nerolabs
Tags: inventory forecast, low stock, reorder, dead stock, stock report
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See how many days of stock each product has left, the date to reorder and how many to order, plus the money tied up in dead stock. Free, inside your shop.

== Description ==

WooCommerce tells you when a product is already low. It does not tell you when it will run out, when you need to place the next supplier order, or which products have stopped selling and are sitting on your money. This plugin does, from your own orders and stock, with nothing sent anywhere.

**Runway: when each product runs out**

* **Sold per week** for every product and variation that tracks stock, from your paid orders over the last 60 days (you choose the window).
* **Days left and the date it runs out** at the current sales speed.
* **Reorder by date**: the run-out date minus your supplier lead time and safety stock, so the new stock arrives before the shelf is empty.
* **Order about**: how many units to order to cover the lead time, the safety stock and the next 30 days of sales (all three are settings).
* **Plain status for every product**: Out of stock, Reorder now, Reorder soon, OK, or No sales in window. The most urgent products are always at the top.

**Dead stock: the money sitting on the shelf**

* Every product with stock and no paid sale for 90 days (you choose), with the days since its last sale.
* **Money tied up** per product and in total, using the cost price when your shop records one (WooCommerce Cost of Goods, or the Cost of Goods plugin's `_wc_cog_cost` field) and the selling price when it does not, clearly marked.
* Biggest money first, so you know which products to put on sale, bundle or stop reordering.

**Also included, all free**

* **CSV download** of the whole report for your supplier orders or a spreadsheet.
* **Optional weekly email** every Monday with the products to reorder and the dead stock total, sent by your own site's WordPress mail.
* Variations that share their parent's stock are counted together on the parent; variations with their own stock get their own row.
* Refunded units are taken off the sales count.
* Works with WooCommerce's order tables (HPOS). The report is cached for six hours and rebuilds with one click.

No account, no API key, no outside service, no AI. Everything is worked out on your own server from your own data.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Go to **WooCommerce > Stock Runway**. The report is ready straight away.
3. On the **Settings** tab, set your supplier lead time and safety stock. Turn on the weekly email if you want it.

Only products with **Track stock quantity** turned on (product Inventory tab) appear in the report.

== Frequently Asked Questions ==

= Which orders count as sales? =

Paid orders (Processing and Completed, or whatever WooCommerce counts as paid on your shop), minus refunded units. Pending, cancelled and failed orders are ignored.

= How is "Reorder by" worked out? =

Days left = units in stock divided by units sold per day. Reorder by = today plus days left, minus your lead time and safety stock. If that is today or earlier, the status is Reorder now.

= Why is a new product not shown as dead stock? =

A product only counts as dead stock once it has been in your shop for as long as your dead stock setting (90 days by default) without a sale.

= Does it slow my shop down? =

No. It only runs when a shop manager opens the report, presses Recalculate, downloads the CSV or the weekly email is due, never during a shopper's visit.

= Does it send my data anywhere? =

No. The only thing that leaves your site is the optional weekly email, to the address you enter, through your site's own mail.

== Screenshots ==

1. Runway tab: days left, reorder date and how many to order, most urgent first.
2. Dead stock tab: products that stopped selling and the money tied up in each.
3. Settings: lead time, safety stock, dead stock days and the weekly email.

== Changelog ==

= 1.0.0 =
* First release: runway, reorder dates and quantities, dead stock with money tied up, CSV download, weekly email.
