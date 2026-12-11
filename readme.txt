=== Katalogiq ===
Contributors: northdock
Tags: woocommerce, product photos, ai images, background removal, product images
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn one product photo into scene photos, studio shots on white and cut-outs with Katalogiq, and review them right inside WooCommerce.

== Description ==

Katalogiq is an online service that creates product images from the photo you already have: scene photos with your product in a setting, studio shots on a white background and cut-outs with a transparent background. This plugin connects your WooCommerce store to Katalogiq so you can do the whole round trip from your WordPress admin.

**This plugin requires a Katalogiq account.** Katalogiq is a paid service: depending on your workspace you pay per use (pay as you go, from prepaid credit) or have a plan with a monthly quota. Prices are shown in your Katalogiq account and, for pay as you go, on the plugin's sync screen before you sync. The plugin itself is free and all its features work with any account.

What the plugin does:

* **Connect** your store with one click. You log in to Katalogiq and approve the connection; no API keys to copy.
* **Sync products** to Katalogiq: name, SKU, description, category, link and the featured image. Sync selected products from the Products list, all products at once, a single product from its edit screen, or automatically when you publish or update a product (off by default).
* **Review images** on the Katalogiq → Review screen: approve or reject each image, with an optional reason. Images that may differ from your original product are clearly marked, and real photos that were only cut out are labelled as such.
* **Approved images are imported** into your media library and added to the product gallery (or replace the gallery, your choice). Approvals you make in the Katalogiq web app are picked up every hour. If you later reject an image, it is taken out of the gallery but stays in your media library.
* **Generate images** for a product from its edit screen, after a confirmation that shows how many images will be made and what that costs.
* A **Katalogiq column** in the Products list shows which products are synced and which have images waiting for review.

Always check generated images before you use them: you decide which images appear in your shop.

== External services ==

This plugin connects to Katalogiq, a service run by NorthDock that creates product images. It needs this service to work. Nothing is sent to Katalogiq until an administrator clicks "Connect to Katalogiq"; after disconnecting nothing is sent anymore.

* **Connecting:** your browser is sent to app.katalogiq.com with your site address (home URL), site name and the address of the plugin settings page. After you approve, the plugin sends the one-time connection code and your site address to api.katalogiq.com and receives an access token.
* **Syncing products** (when you sync manually, or automatically on publish/update if you enabled that): for each product the WooCommerce product ID, SKU, name, description (as plain text, at most 5000 characters), primary category name, product link (permalink), the address of the featured image and the date it was last modified. Katalogiq downloads the featured image from your site.
* **Reviewing and importing:** the plugin asks api.katalogiq.com for the images of your synced products (on the review screen, the product edit screen and once an hour) and sends your approve or reject decisions and optional reasons. Approved images are downloaded from Katalogiq into your media library.
* **Generating:** when you click "Generate images", the Katalogiq product ID is sent to request a price quote and, after you confirm, to start generating.
* **Status:** the settings screen asks for your workspace name, credit and the number of products waiting for review.
* **Disconnecting:** the plugin tells Katalogiq to revoke the access token.

Every request to api.katalogiq.com also identifies the plugin version and your site address. No customer, order or user data is sent. Katalogiq terms of service: https://katalogiq.com/terms. Privacy policy: https://katalogiq.com/privacy.

== Installation ==

1. Install and activate WooCommerce.
2. Install this plugin from the Plugins screen (search for "Katalogiq") or upload the zip, then activate it.
3. Go to **Katalogiq** in the admin menu and click **Connect to Katalogiq**. Log in to (or create) your Katalogiq account and approve the connection.
4. Choose where approved images should go, and whether products should sync automatically.
5. Sync your products: select them in **Products** and choose **Sync to Katalogiq** from the bulk actions, or use **Sync all products** on the Katalogiq screen.
6. When images are ready, approve or reject them on **Katalogiq → Review**.

== Frequently Asked Questions ==

= Do I need a Katalogiq account? =

Yes. The plugin connects your store to the Katalogiq service, which makes the images. You can create an account during the connect step.

= What does it cost? =

The plugin is free. Katalogiq itself is paid: with pay as you go, the first photo of every product you sync costs a small product fee and each generated image has a price; with a plan you have a monthly quota. Before a bulk sync, the plugin shows the maximum product fee for the selected products. Before generating, it shows the price and asks you to confirm.

= What happens when my credit or quota runs out? =

New paid work (syncing new product photos, generating images) is refused with a message and a link to your Katalogiq billing page. Bulk syncs stop after the first refused product. Reviewing, approving, rejecting and importing images that were already made keep working.

= Will images be added to my shop without my approval? =

No. Only images you (or your team in the Katalogiq app) approve are imported and added to the product gallery.

= What happens when I reject an image that is already in the gallery? =

It is removed from the product gallery. The file stays in your media library, so you can still use it elsewhere or delete it yourself.

= Does automatic sync slow down saving products? =

No. Changed products are queued and sent in the background a little later (with WooCommerce's Action Scheduler), never while you save.

= Which product types are supported? =

Simple, variable, grouped and external products. Variations are not synced separately; the parent product is.

= Does the plugin add anything to my storefront? =

No. It only adds admin screens. Approved images become normal WordPress media items in your product galleries.

= What is removed when I delete the plugin? =

Its settings, connection, queue, scheduled tasks and the product link data. Imported images stay in your media library and galleries.

== Screenshots ==

1. Settings screen: connection, workspace, credit, prices and where approved images go.
2. Review screen: approve or reject images per product. Real photos that were only cut out are labelled, and images that may differ from the original product get a warning badge.
3. The review screen on a phone.
4. Product edit screen: Katalogiq status, the product's images, Sync now and Generate images.
5. Bulk sync: before anything is sent, the screen shows the maximum pay-as-you-go product fee for the selection.
6. Products list with the Katalogiq column: not synced, synced, or the number of images to review.

== Changelog ==

= 1.0.0 =
* First release: connect, product sync (manual, bulk and automatic), image review, gallery import and image generation.

== Upgrade Notice ==

= 1.0.0 =
First release.
