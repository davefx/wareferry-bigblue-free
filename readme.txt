=== Wareferry for Bigblue ===
Contributors: davefx
Tags: woocommerce, fulfillment, bigblue, warehouse, tracking
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 10.0
WC tested up to: 11.3
Stable tag: 0.1.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Send WooCommerce orders to Bigblue, keep your stock in sync and track every parcel, without giving Bigblue access to your store.

== Description ==

Wareferry connects your WooCommerce store with Bigblue, using your own Bigblue account. Your stock sits in Bigblue's warehouses; the plugin sends each order there, and Bigblue picks, packs and ships it.

I built it because most fulfilment connectors work the other way round: they ask for your WooCommerce API keys and then read your whole store. Wareferry pushes each order to Bigblue with only the fields needed to ship it, through Bigblue's own Store API. Bigblue never gets credentials to your store.

**Heads-up:** the plugin is written against Bigblue's official API documentation and tested against scripted API answers, but it has not been run against a Bigblue account yet. Bigblue has no test environment, so try it first with a separate Bigblue integration whose automatic fulfilment is turned off, and cancel your test orders. On development sites the plugin uses a simulated warehouse automatically.

= Free version =

No order limits, no trial period.

* Your own Bigblue API key, from an integration you create in the Bigblue app, with a connection test.
* Ship from your integration's primary warehouse, or from one of the Bigblue warehouses that hold your stock. The delivery service is a label of your choice, shown to you in the Bigblue app.
* A "Fulfilled by" selector on products and variations, and an optional SKU override for Bigblue (it can hold your Bigblue product or bundle ID).
* Send an order from the order screen; Bigblue's answer is checked in the background.
* Bigblue order number, parcels and carrier tracking on the order, tracking history on demand, and cancellation while Bigblue has not started picking the order.
* Tracking number and link in the customer emails and in My Account, and for Advanced Shipment Tracking or WooCommerce Shipment Tracking if you use them.
* A "Fulfilled by" column and filter on the products list, and "Fulfilled by" in bulk edit.
* Masked request log (no personal data or secrets) for troubleshooting, and a section in WooCommerce → Status.

= Several fulfillers in one store =

Wareferry is a family of plugins, one per fulfiller (Bigblue, JD Logistics, WINIT, ShipBob and more to come). With more than one active, they work as one: a single fulfilment panel on each order, a single orders column, a warning if products are left assigned to a fulfiller whose plugin is gone, and Tools → "Wareferry: switch fulfiller" to move products from one fulfiller to another with a preview.

= Pro =

For stores that ship in volume:

* Automatic sending when an order reaches a status, bulk actions, tracking updates every two hours and, optionally, order completion on delivery.
* Stock sync every hour from Bigblue's available quantities, minus orders Bigblue has not received yet, with a minimum shelf life to sell for lot-tracked products.
* Lots and expiry dates: per-product panel, a lot report with CSV export (damaged, quality-control and expired units included), a weekly "lots expiring" email, an optional "Best before" date on product pages, and traceability (which lot each order received, with a recall search).
* Several Bigblue warehouses chosen by destination country (when automatic fulfilment is on for your integration).
* Routing rules when a product is stocked at more than one fulfiller (by country, by stock, by priority), a "partially shipped" email, scheduled switches and re-sending of unpicked orders.
* Product registration at Bigblue from WooCommerce (name, barcode, declared value, HS code, country of origin and lot tracking). Bigblue measures weight and size itself.

Bigblue's API has no price quote, so there is no cost estimate before sending.

= Compatibility =

* WooCommerce High-Performance Order Storage (HPOS) and the legacy order storage.
* WooCommerce Cart and Checkout blocks.
* Translations: Spanish.

= Disclaimer =

Wareferry for Bigblue is an independent project. It is not affiliated with, endorsed by or sponsored by Bigblue. "Bigblue" is used only to describe what the plugin connects to.

== External services ==

The "More plugins" link at the bottom of this plugin's settings (WooCommerce > Settings > Integration) lists the author's other plugins from a list included in this plugin; nothing is downloaded. When an administrator opens it, the browser shows those plugins' icons from WordPress.org (ps.w.org), as WordPress's own plugin installer does.

== Frequently Asked Questions ==

= What do I need from Bigblue? =

A Bigblue account with stock in its warehouses, and an API key. In the Bigblue app, go to Apps → Integrations, click "Use our API" and create an integration for your store; Bigblue shows its key once. The integration also decides your primary warehouse and whether orders go to the warehouse automatically. The plugin uses your own contract and key.

= How do I try it without risk? =

Bigblue has no sandbox: every request acts on your real account. Create a separate integration with automatic fulfilment turned off, send a test order, check it in the Bigblue app and cancel it. Without any account, sites whose environment type is `local` or `development` use a simulated warehouse; you can turn it on elsewhere with `define( 'WFBIGBLUE_MOCK_API', true );` in `wp-config.php`. Never use it on a live store: simulated orders are not shipped.

= My products are in Bigblue under other codes. =

Bigblue identifies products by its own IDs (such as `BGBL-ESPSRT-SMAL`). The plugin matches your WooCommerce SKU with the SKU stored on each Bigblue product. If they differ, enter the Bigblue product ID, or a bundle ID, as the product's SKU for Bigblue.

= Does it work with HPOS? =

Yes. The plugin declares compatibility with High-Performance Order Storage and only reads and writes order data through the WooCommerce order API.

= Does Bigblue get access to my store? =

No. Bigblue's own WooCommerce integration is set up from the Bigblue app and connects to your store from Bigblue's side. This plugin works the other way round: your store sends each order to Bigblue, and Bigblue never gets credentials to your store.

= What data is sent to Bigblue? =

Only what is needed to ship an order that goes to Bigblue: the recipient's name and address, the email and the phone only if you turn each on, and each line's product, quantity and unit price before tax (Bigblue requires prices). Other orders, other customers and your order history are never sent.

== Changelog ==

= 0.1.3 =
* Pro: fixed a fatal error ("Class WC_Email not found") that could stop the Pro version from loading.
* On local and development sites, the settings screen and the connection test say when the simulated warehouse is in use and how to turn it off, and its warehouse and service lists are no longer kept after switching to the real API.
* The "More plugins" list is included in the plugin: nothing is downloaded from davefx.com any more.
* An order check that finds the same state again no longer adds an order note.
* The fulfiller assigned to each order line is no longer shown as item meta on the order screen.
* Pro: the batches panel shows only on products this plugin handles, with a Warehouse column when the batches are in more than one warehouse.
* Pro: the batch report names variations in plain text.

= 0.1.2 =
* When the store cancels or fully refunds an order already sent, the plugin asks Bigblue to cancel it too.
* The site administrator gets an email when Bigblue rejects an order (filter `wfbigblue_failure_notice_recipient` to change or turn off the recipient).
* An unexpected error while sending an order no longer leaves it stuck: it is checked again like a connection error.
* Pro: one order that fails during the scheduled tracking sync no longer stops the others.
* Pro stock sync: an incomplete or malformed stock answer from Bigblue stops the sync and changes nothing, instead of setting products to 0.
* Pro stock sync: orders cancelled at the warehouse while still open in the store count as pending; refunded units do not.
* Pro stock sync: the stock is moved by the difference, so a sale made while the sync runs is not given back; products are saved only when their batches change; only one run at a time, and a run that reads too slowly writes nothing.
* The styles of the "More plugins" list are loaded with wp_add_inline_style() instead of a <style> tag.

= 0.1.1 =
* Optional "Order reference prefix" setting: goes before the order number in the reference sent to the warehouse, so stores that share one warehouse account, or a reinstalled store numbering again, do not have orders rejected as duplicates.

= 0.1.0 =
* First release: Bigblue Store API client (orders, status, tracking, cancellation, warehouses, stock by lot, shipped lots, product registration), privacy text, Spanish translation.
