=== RatesSpot Booking ===
Contributors: ratesspot
Tags: booking, reservations, hotel, coworking, availability
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your rooms, apartments, desks and offices from RatesSpot on your site, with Book buttons that take guests to your booking page.

== Description ==

[RatesSpot](https://www.ratesspot.com) is a booking system for businesses that rent out rooms, apartments, desks, offices, meeting rooms and course places: listings and prices, availability without double bookings, a booking page, card and bank transfer payments, and a front desk for your team. It's free while in beta.

This plugin puts your RatesSpot listings on your WordPress site:

* **[ratesspot_listings]** shows every listing as a card with its photo, description and starting price, and a Book button.
* **[ratesspot_button]** adds a Book button anywhere, for the whole booking page or one listing.

Guests choose dates, pay and get their confirmation on your RatesSpot booking page, so availability and payments are always right. Change a price or a photo in RatesSpot and your site shows it within 10 minutes. The cards use your theme's fonts, colours and buttons.

You need a RatesSpot account with a published booking page. [Create one free](https://app.ratesspot.com/start).

== Installation ==

1. Install and activate the plugin.
2. Go to **Settings → RatesSpot** and paste your booking page's address (for example `https://book.ratesspot.com/your-business`).
3. Add `[ratesspot_listings]` to a page (in the block editor, use a Shortcode block).

== Frequently Asked Questions ==

= Do I need an API key? =

No. The plugin reads only what your published booking page already shows: your business's name, listings, photos and prices.

= Can guests book without leaving my site? =

The Book button opens your RatesSpot booking page, where guests pick dates and pay. Card payments need their own page, so this is the most reliable way.

= Can I show only some listings? =

Yes: `[ratesspot_listings listings="studio,two-bed"]`, using the listings' web addresses from RatesSpot. `columns="2"` and `button="Reserve"` change the layout and the button's text.

== External services ==

This plugin connects to RatesSpot (https://www.ratesspot.com), the booking system it displays.

* **What and when:** when a page with a RatesSpot shortcode is shown (at most every 10 minutes, as it's cached) and when you open Settings → RatesSpot, your site asks RatesSpot's API (https://api.ratesspot.com) for your booking page's public details and listings. It sends only your booking page's address. No data about your visitors is sent.
* Listing photos are loaded by visitors' browsers from https://api.ratesspot.com, and Book buttons link to https://book.ratesspot.com.
* RatesSpot's [terms](https://www.ratesspot.com/terms) and [privacy policy](https://www.ratesspot.com/privacy).

== Changelog ==

= 0.1.0 =
* First release: listing cards and Book buttons.
