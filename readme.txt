=== Fairwhirl – Spin Wheel Discount Popup for WooCommerce ===
Contributors: nadeemfarooqi
Tags: spin wheel, discount popup, coupon, exit intent, email popup
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 9.9
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A modern spin wheel that gives each visitor a unique WooCommerce coupon and adds it to the cart. One-screen setup, honest odds.

== Description ==

A discount wheel turns "subscribe to our newsletter" into something people actually want to try. Fairwhirl adds one to your WooCommerce store: the visitor enters an email, spins, and gets a real discount code that is already in their cart.

Everything is free. There is no paid version, no account to create, nothing locked and no "powered by" link.

= Set up on one screen =

* Quick setup: pick a ready-made offer, pick a popup template and a wheel style, pick when it opens, and turn it on. A live preview of your own store follows every choice before you save.
* Four ready-made offers: welcome discounts, free shipping first, a big sale with limited stock, or the same reward for everyone.
* Three timings: recommended, only when the visitor is leaving, or only on click.
* When you want more, every slice, text, rule and colour can still be changed on the other tabs.

= A modern wheel, your way =

* Six popup templates: Halo (clean, with a giant wheel rising from the bottom), Aurora (dark glass), Maison (editorial, for premium shops), Clay (soft and playful), Neon (dark with glowing outlines) and Pop (bold and flat).
* Six wheel styles with the same names. The template and the wheel are two separate choices, so any wheel goes with any template: 36 combinations.
* One accent colour for your brand: it tints the highlights, and the whole Halo wheel is made of its shades. Or set your own colours for the button, popup, text, wheel area and every slice.
* The wheel on the left or the right, the template's own font or your theme's font, and highlighted words in the heading (put stars around them).
* On phones each template has its own layout: a sheet from the bottom, a full screen, or a compact card.
* Slice text switches between dark and light by itself, so labels stay readable on any colour.
* A pointer that flicks at every slice while the wheel slows down, lights on the rim of the Neon and Pop wheels, and confetti. The lights and the confetti can be turned off, and you choose how long the spin takes.
* Your logo in the centre, rounded corners, how dark the page gets, and an optional blur behind the popup.

= Create the wheel with AI (optional) =

* Write a few words about your shop and offer, or take a photo of your handwritten notes or sketch, and get a ready wheel to check: slices, chances, heading and a matching template.
* "Take the photo with my phone" shows a QR code: scan it, take the photo, and it arrives on your computer. The link works once, for 10 minutes.
* It uses the AI provider you connected in WordPress (Settings > Connectors, WordPress 7.0 or newer). The plugin has no AI key of its own and works fully without AI.
* You always see the proposal first. Nothing changes until you choose "Use this wheel" and save.

= A real code for every spin =

* Each spin creates its own WooCommerce coupon: unique, usable once, with an expiry time you choose (for example 24 hours).
* The code can be locked to the email address entered, so someone else cannot use it with their own address.
* It is shown on screen with a Copy button and a live countdown.
* It is added to the cart automatically, on the **Cart and Checkout blocks** and on the classic cart and checkout. If the cart is empty, it is added as soon as a product goes in.
* Rewards: percent off, an amount off, free shipping, or an honest "no discount" slice. Each slice can have a minimum spend and exclude sale items.
* Free shipping slices work even if your store has no "Free shipping" method: the cheapest delivery method then costs 0 with that code. Other delivery choices and local pickup stay as they are.
* One wheel code per order: codes from the wheel cannot be added up in one cart.
* Optionally email the code too, using your WooCommerce email design.

= Honest odds =

* You set a chance for each slice. They must add up to 100%; if they don't, Fairwhirl scales them and tells you.
* The result is picked on your server with a secure random number. The browser only animates to the result, so nobody can choose their own slice, and the wheel always lands on the slice the visitor gets. If a cached page shows an older wheel, it is redrawn from the server before the spin.
* A slice with 0% chance is never shown: every slice on the wheel can really land.
* Stock limits: give "30% off" only 5 times. When a reward runs out, it shows as "Gone" and its chance is shared among the others. The count is kept safe when many visitors spin at the same moment, and it starts again when you change the number.
* A "See odds and rules" link shows every slice with its real chance and stock left, plus your own rules text.
* Plain wording by default: the result simply says "Your code: 15% off".
* "Same reward for everyone" mode: every slice shows the same reward and the wheel only reveals it. No chance involved.

= When and where it opens =

* After a delay, after scrolling a part of the page, on exit intent, or whichever comes first. It opens by itself once per visit, and not again for a number of days after someone closes it.
* On phones, by default only a small "Spin for a discount" tab appears; the wheel opens when it is tapped. Google treats popups that cover the page on phones as intrusive, so this is the safe default. You can switch phones to automatic popups.
* Any button or link can open it: add the class `fairwhirl-open`, link to `#fairwhirl`, or use the `[fairwhirl]` shortcode.
* Show on every page, only on chosen pages, or everywhere except chosen pages. Hidden on checkout and My account by default.
* Phones and computers, computers only, or phones only. Hide for logged-in users or for customers who have already bought. Show only when the cart is over an amount.

= Reminder bar =

After the spin, a slim bar keeps the code, the reward and the countdown on every page until the code is used or expires, also on pages where the popup itself is turned off. It stays off the checkout page so it never covers the Place order button.

= Stats =

* Wheel opened, spins, codes given, codes used in orders, order totals with wheel codes, and discount given.
* Per slice: spins, codes used, order totals and discount, and stock given.
* A daily chart for the last 7, 30 or 90 days.

= Leads and consent =

* The email is needed to lock the code to the visitor. Permission for marketing emails is a separate box, unticked and never required.
* Each lead stores the exact wording of the box the visitor agreed to, with the date.
* Leads list with search, delete, and CSV export (everyone, or only people who agreed to offers).
* Leads are included in WordPress's Export and Erase Personal Data tools, and you can delete leads older than a number of months.

= Protection against repeat spins =

* One spin per email. Gmail dots and +tags are ignored when comparing, so name+1@ and n.a.m.e@ count as the same person.
* One spin per browser (a random ID kept in the browser).
* A limit of spins per internet connection per hour (default 5).
* A list of about 100 throwaway email services is refused (can be turned off).
* A hidden field and a one-second form timer stop simple bots.

= Fast, accessible, works with page caching =

* No jQuery and no libraries: one small script loaded with `defer` (about 8 KB gzipped) and a stylesheet that loads only when the tab, popup or bar first appears.
* The page holds no personal data, so cached pages are safe; spins go through the REST API.
* The dialog follows the WAI-ARIA dialog pattern: focus moves in and is kept inside, Escape closes, focus returns, and the result is announced to screen readers. Visitors who prefer reduced motion get the result without the spin.
* Right-to-left languages such as Arabic are supported, and every text can be changed or translated.

= Your responsibility for promotions =

Some countries regulate online discounts and chance-based promotions, for example: a licence from the Saudi Ministry of Commerce for online discounts and contests, approval for advertised discounts in the UAE, and strict rules for chance-based promotions in Italy and Belgium. You are responsible for following the rules where you sell. Fairwhirl gives you honest tools (real odds, published odds, a "same reward for everyone" mode, a field for your rules), but it does not make a promotion legally compliant on its own.

== Installation ==

1. Install and activate WooCommerce.
2. Install Fairwhirl from Plugins > Add New, or upload the zip, and activate it.
3. Go to Marketing > Spin wheel (or WooCommerce > Spin wheel). It opens on Quick setup.
4. Pick an offer, a popup template, a wheel style and when it should open. The live preview shows the result on your store.
5. Click "Save and turn on". Use the other tabs when you want your own slices, texts and rules.

== Frequently Asked Questions ==

= Does it work with the Cart and Checkout blocks? =

Yes. The code is added through the WooCommerce cart session, which the blocks and the classic shortcodes share. Both are tested.

= Where do the results come from? =

From your server. When the visitor spins, the browser asks your site for a result; your site picks a slice with PHP's `random_int()` using the chances and stock you set, creates the coupon and sends back only the slice and code. The browser cannot choose or change the result.

= What does "Same reward for everyone" do? =

The wheel shows one reward on every slice, so the spin only reveals the code. Use it where chance-based promotions need a licence or are not allowed.

= Is there a limit on spins, slices or leads? =

Up to 12 slices on the wheel. Spins, codes and leads are not limited by the plugin.

= Does it send data to other services? =

The wheel, the leads and the stats stay in your own database, and the plugin loads nothing from other sites. The plugin sends visitors' data to no outside service. If you turn on "Also email the code", the email is sent by your own site through WordPress (`wp_mail`), like any WooCommerce email.

The only exception is the optional "Create with AI" tool in the admin. See "External services" below.

= Do I need AI to use it? =

No. Quick setup, the ready-made offers and every setting work without it. The AI tool needs an AI provider connected in WordPress (Settings > Connectors).

= What does the AI tool do with my photo? =

Your browser shrinks the photo and sends it to your own site. When you click "Create my wheel", your site passes it to the AI provider you connected, together with your description. A photo sent from your phone is kept on your site for at most 10 minutes and deleted as soon as it is used. The plugin does not add it to the Media Library.

= What does it store? =

* Settings: one option, `fairwhirl_settings`.
* Leads: a table `{prefix}fairwhirl_leads` with the email, the optional first name, marketing consent (yes or no, the box wording and the date), the reward, the coupon code, its expiry, and the order it was used in. A random browser ID is stored only as a one-way code. The IP address is not stored unless you turn that on, and then only as a one-way code.
* Stats: a table `{prefix}fairwhirl_stats` with daily counts per slice, and how many codes each slice has given (for the stock limits).
* Coupons: normal WooCommerce coupons, marked with the slice they came from. A coupon holds the email address it is locked to (and, for a signed-in customer, their account and billing address), like any WooCommerce coupon with an email restriction. When a lead is deleted (by you, by the retention period, or by an erase request), its unused coupon is deleted and a used coupon keeps no address.
* For the hourly spin limit, a temporary counter keyed by a one-way code of the IP address, kept for one hour.
* After you save settings in the admin, a one-minute temporary note holds the "Settings saved" message.
* When you use "Take the photo with my phone": a temporary entry with the one-time link and the photo, for at most 10 minutes.
* In your own browser, in the admin (local storage): whether you chose to show the extra slice columns.
* In the visitor's browser (local storage): the code, its reward label and expiry, the random browser ID, and the times of the spin and of closing the popup or its tab, so the reminder bar can show the code and the popup does not come back too soon. Session storage remembers that the popup was already shown in this visit and whether the bar was hidden.
* For a guest, the email address entered is also put in their WooCommerce cart session, so the checkout starts with it. A signed-in customer's account is not changed.

= Will expired codes fill up my coupons list? =

Unused codes are deleted 30 days after they expire (you can change the period, or keep them). Used codes are kept because orders refer to them.

= What happens when I delete the plugin? =

The daily clean-up job is removed. Leads, stats, settings and unused codes are kept, unless you tick "When the plugin is deleted, also delete its leads, stats, settings and unused codes" on the Codes and protection tab.

= Can I open the wheel from my own button? =

Yes: give any button or link the class `fairwhirl-open`, link to `#fairwhirl`, or add the shortcode `[fairwhirl text="Spin for a discount"]`.

= My site is behind a proxy or CDN. Is the hourly limit per visitor? =

The limit uses the address your server sees (`REMOTE_ADDR`). If all visitors arrive through a proxy, set the limit to 0, or pass the real address with the `fairwhirl_client_ip` filter.

== External services ==

Fairwhirl itself connects to no external service, and it sends visitors' emails, spins and codes to no outside service. The one thing that goes out is the optional "Also email the code" message, which your own site sends to the visitor through WordPress (`wp_mail`).

The optional "Create with AI" tool in the admin (Quick setup) uses the AI client that is part of WordPress 7.0 and newer. It sends a request to the AI provider that you, the site owner, connected under Settings > Connectors, for example Anthropic, Google or OpenAI. Fairwhirl does not choose the provider and has no key of its own.

* When: only when a shop manager clicks "Create my wheel". WordPress then first asks the provider for its list of models, and after that sends the request. Opening the settings screens sends nothing, because the plugin only asks WordPress whether a provider can answer at that click. Never for visitors, and never in the background.
* What is sent: the description you typed, the photo you added (if any), your shop name, your store currency and your site language.
* Where: to the provider you connected. Its terms and privacy policy apply, for example [Anthropic terms](https://www.anthropic.com/legal/commercial-terms) and [privacy policy](https://www.anthropic.com/legal/privacy), [Google Gemini API terms](https://ai.google.dev/gemini-api/terms) and [privacy policy](https://policies.google.com/privacy), [OpenAI terms](https://openai.com/policies/terms-of-use/) and [privacy policy](https://openai.com/policies/privacy-policy/).

If no provider is connected, the tool says so and nothing is sent. If the provider does not answer within 45 seconds, the tool stops and shows the provider's message.

== Screenshots ==

1. The Halo template on a computer: email, optional marketing box, "See odds and rules".
2. After the spin: the code with a Copy button and a countdown, saved for the cart.
3. Other templates: Aurora, Maison, Clay, Neon and Pop. Any wheel style goes with any of them.
4. On phones: a small tab first, then the wheel as a sheet from the bottom.
5. The reminder bar keeps the code on every page until it is used.
6. Quick setup: offer, popup template, wheel style and timing on one screen, with a live preview of your store.
7. Create with AI: from a few words or a photo of your notes, with a QR code for your phone.
8. Slices and design: rewards, chances, colours, wheel style and effects.
9. Stats: spins, codes used, order totals and discount given.
10. Leads with consent, search and CSV export.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
