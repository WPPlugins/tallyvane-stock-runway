=== Tallyvane Stock Runway & Dead Stock for WooCommerce ===
Contributors: nerolabs
Tags: inventory forecast, low stock, reorder, purchase order, dead stock
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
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

No account, no API key, no outside service, no AI. Everything above is worked out on your own server from your own data.

**Optional: Reorder Desk (seasonal forecast and purchase orders)**

The Runway tab uses your current sales speed. If a product sold six times its normal amount last Black Friday, or triples every summer, the current speed will not warn you in time. The optional **Reorder Desk** tab connects to Tallyvane Reorder Desk, a service run by the makers of this plugin, which also looks at the same weeks last year:

* A 26 week forecast for each product, the date it runs out, and how many days earlier that is than the simple speed shows.
* Peaks flagged per product, with the Black Friday week marked.
* What to order and by when, with each product's own supplier, lead time, pack size and minimum order (new fields on the product Inventory tab).
* Purchase orders grouped by supplier, as CSV.
* Free: your 25 best-selling products. Pro ($29 a month, first 7 days free): every product, purchase orders emailed to the supplier with a copy to you and replies going to you, and a daily reorder alert by email and Slack.

Reorder Desk is off until you connect it, and the Runway and Dead stock tabs never need it. See External services below for exactly what is sent.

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

Not unless you connect the optional Reorder Desk tab. Without it, the only thing that leaves your site is the optional weekly email, to the address you enter, through your site's own mail. With it, product and sales numbers are sent as described under External services. Customer data is never sent.

= How does the seasonal forecast work? =

With a year or more of sales, each future week is forecast from the same week last year, scaled by how your last 8 weeks compare with the same 8 weeks last year. Products that sell only a few units a year are kept close to their normal speed, because a handful of sales is not a reliable season. Products with less than a year of sales use their recent speed.

== External services ==

This plugin can connect to **Tallyvane Reorder Desk** (https://reorder-desk.nerolabs.workers.dev), run by Nero Engine Group Ltd, trading as Nero Labs. It is used only after a shop manager connects it on the Reorder Desk tab and ticks the agreement box.

* When you connect: your site address and name, the email you enter, the plugin version and your shop currency.
* When a forecast runs (when you press Run forecast now, and once a day by WordPress cron while connected): for each product that tracks stock, its ID, name, SKU, stock, cost price (if your shop records one), supplier name and email, lead time, pack size, minimum order, and units sold in each of the last 104 weeks. No customer data and no order details are sent.
* When you press Email purchase order (Pro): the purchase order lines, your shop name and store address, the supplier email you enter and your note. The service emails it to the supplier with a copy to you.
* When you save alert settings: your email, whether alert emails are on, and a Slack webhook address if you add one.
* When you disconnect or delete the plugin, the service deletes your shop's settings.

Terms: https://reorder-desk.nerolabs.workers.dev/terms
Privacy: https://reorder-desk.nerolabs.workers.dev/privacy
Payments for Pro are taken by Stripe (https://stripe.com/legal, https://stripe.com/privacy). Daily alerts can be posted to Slack through the webhook you add (https://slack.com/terms-of-service, https://slack.com/trust/privacy/privacy-policy).

== Screenshots ==

1. Runway tab: days left, reorder date and how many to order, most urgent first.
2. Dead stock tab: products that stopped selling and the money tied up in each.
3. Settings: lead time, safety stock, dead stock days and the weekly email.
4. Reorder Desk: seasonal forecast, Black Friday peaks and purchase orders per supplier.

== Changelog ==

= 1.1.1 =
* Fix: a daily alert that could not be sent is tried again.
* Fix: the daily run starts again after the plugin is switched off and on.
* Disconnecting says so if the service did not answer, and warns you when a paid plan is still billing.

= 1.1.0 =
* New optional Reorder Desk tab: seasonal forecast from the same weeks last year, Black Friday and other peaks flagged, purchase orders per supplier as CSV, and on Pro, purchase orders emailed to suppliers and daily reorder alerts by email and Slack.
* New product fields on the Inventory tab: supplier, supplier email, lead time, pack size and minimum order.

= 1.0.0 =
* First release: runway, reorder dates and quantities, dead stock with money tied up, CSV download, weekly email.
