=== Nefudaya – Sale Announcements ===
Contributors: piftoworks
Tags: sale, coupon, notification bar, countdown, affiliate
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Announce a limited-time sale in one place and show it four ways: a notification bar, a CTA box, a sale list page and stamps on featured images.

== Description ==

Running a sale means saying the same thing in several places at once: a banner at the top of the page, a call to action in the article, a page listing everything on offer, and a marker on the thumbnails so readers spot it from the archive.

Nefudaya lets you enter that **once**, as a campaign, and switch on whichever of the four outputs you want.

= The four outputs =

* **Notification bar** — a sticky bar at the top of matching posts. Clicking it scrolls to the CTA on the same page, or opens the sale.
* **CTA box** — sale name, catchphrase, biggest discount, a two-banner slider, coupon cards you tap to copy, and the button. Place it with a shortcode or have it appended to the post body automatically.
* **Sale list** — a page of the products on offer, with section headings, prices and discounts, coupons, stock notes, per-row periods and links to your own review articles.
* **Stamp** — a ribbon, badge or banner laid over the featured image, in post lists and on the post itself.

= One campaign, one period =

A campaign has one start and one end. Everything it feeds appears and disappears together. Times follow your site's timezone setting, and the visibility is re-checked in the browser as well, so the schedule still works on pages served from a cache.

= Choosing where it appears =

By the shortcode, by category, by tag, by a custom taxonomy, by a keyword in the title or body, by specific post IDs, or everywhere.

= Twenty-two colour schemes =

Each scheme carries a dark face for the bar and CTA and a light face for the sale list, so the two read as one design without being the same colour. A section heading in the list can switch scheme for the products underneath it.

= The name =

Nefudaya (値札屋) is Japanese for "price-tag shop".

= Notes and disclosures =

* **No external requests.** The plugin does not send anything to, or load code from, outside servers.
* **Product images and stamp images are hotlinked.** Images shown in the sale list, and the image you can use as a stamp, are loaded straight from the URLs you enter; they are not copied into your Media Library. Make sure you are allowed to use and hotlink them. You can also pick an image from your own Media Library instead, in which case it is served from your site like any other upload.
* **Affiliate links.** Links you enter are output with `rel="nofollow sponsored noopener noreferrer"` and open in a new tab.
* **Scheduled content is in the page source.** A sale that has not started yet (or has already ended) is still present in the HTML, hidden with `display:none`, so that JavaScript can reveal it at the right moment even on a cached page. Do not put anything in a scheduled campaign that has to stay secret until it starts.
* **Review article lookup** searches your own site's posts by product name. Nothing is sent anywhere.
* SWELL is a trademark of LOOS, Inc. and is not affiliated with this plugin. Its thumbnail markup is simply among the defaults the stamp looks for, and the list is editable.

== Installation ==

1. Upload the `nefudaya` folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it.
3. Open **Nefudaya** in the admin sidebar and add a campaign.
4. Fill in the basics, choose which posts it applies to, and switch on the outputs you want.
5. For the sale list, put `[nefudaya_showcase]` in a post or page. For a CTA placed by hand, put `[nefudaya_cta]` where you want it.

== Frequently Asked Questions ==

= Does this plugin connect to any external service? =

No. It makes no outbound requests and loads no code or assets from other servers. The only external content on your pages is whatever you pointed at yourself — banner images, product images and affiliate links.

= Where do product images come from? =

From the URLs you enter, hotlinked from wherever they live. You can also choose an image from your Media Library, which is then served from your own site.

= Can I run more than one campaign at a time? =

Yes. Every matching campaign contributes its CTA and its list, with the most specific target first. The bar and the stamp are limited to one per page and one per post. When several campaigns match, the most specific target wins; for equally specific targets, the one nearer the top of the list wins. Drag the rows to change the order within a tie.

= The stamp is not showing on my theme. =

The stamp is placed inside the first element that matches one of the thumbnail selectors under **Nefudaya → Settings**. Add a selector that matches your theme's thumbnail container. The `nefudaya_thumb_selectors` filter does the same thing from code.

= Does the schedule work with a page cache? =

Yes. The period is checked again in the browser against the real time, so a cached page still shows and hides things at the right moment.

= Can I use it with Kukuriya? =

Yes, but it is not required. The two work together in two separate ways:

* With **Kukuriya Pro** active, a campaign here can drive the badges, countdowns and coupons on Kukuriya's product cards.
* With **Kukuriya** (the free plugin, 0.15.0 or later) active, a row in the sale list can take its name, image and link from a Kukuriya product. Only the fields you leave empty are filled, and the link is the same one as the product card's buy button. Prices are never copied from Kukuriya: Kukuriya only shows a store's price for 24 hours after fetching it, and a sale list can sit in a page cache for longer, so enter the sale price yourself.

= Can campaigns appear in the Coyomi archive calendar? =

Yes, with **Coyomi** (0.3.0 or later) active. Nothing is added until you turn it on for a campaign: on the campaign's **Public calendar** tab, switch on **Show in the public calendar**. Every day of the campaign is then marked in the calendar under the sale name from the Basics tab, for the days within 90 days of today.

The days can link to a post on your own site, such as the page with your sale list; enter its ID. While that post is not published or has a password, the days are shown without a link. The affiliate link is never used there, because calendar links carry no `rel="sponsored"`. A campaign needs a sale name, a start and an end to appear. Without Coyomi the tab is not shown and nothing changes.

== Screenshots ==

1. The campaign list, with status, period and which outputs are on.
2. Editing a campaign — basics, period, and a preview of both faces of the colour scheme.
3. The notification bar, and a stamp on the featured image.
4. The CTA box at the end of a post.
5. A sale list page.

== Changelog ==

= 1.3.1 =
* Fixed: the CTA banner area now follows the shape of the first banner, so banners that are not 16:9 are no longer cropped. 16:9 banners look the same as before.
* Changed: saving a post's stamp settings and the plugin settings now cleans each field as it is read.

Older entries are in `changelog.txt`.

== Upgrade Notice ==

= 1.3.1 =
CTA banners that are not 16:9 are now shown whole, so the banner area may become taller or shorter.
