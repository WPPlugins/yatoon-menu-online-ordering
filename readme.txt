=== Yatoon Restaurant Menu & Online Ordering ===
Contributors: yatoon
Tags: restaurant menu, online ordering, food ordering, pickup, menu plugin
Requires at least: 5.8
Tested up to: 6.9
Stable tag: 1.7.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Restaurant menu and pay-at-restaurant ordering â€?no monthly fees, no commission.

== Description ==

**Yatoon Restaurant Menu & Online Ordering** lets restaurants publish a beautiful digital menu and accept orders directly from their WordPress site â€?no monthly SaaS fees, no commission taken on orders.

= Features =

**Menu & Ordering**
* Responsive menu with photos, descriptions, modifiers, and pricing
* Item tag badges â€?mark items as Popular, New, Spicy, Vegan, Gluten-Free, Chef Special, or Limited
* Featured items carousel, full-text search, sticky category nav
* Cooking preferences â€?Uber Eats-style chips (spice, salt, oil, sugar, and more)
* Special instructions â€?free-text box on every item
* Hero promotional banner â€?configurable headline, subtitle, and button
* Pay-at-restaurant ordering (pickup, delivery, dine-in)
* Scheduled orders, tip, tax, service fee, and delivery fee
* Coupon / promo code support with visual manager

**Customer Accounts**
* Order history with item images, status badges, and "Order again"
* Favorites with item image and direct add-to-cart
* Saved address book â€?auto-fills delivery field at checkout
* Editable profile and spend statistics

**Operations**
* Kitchen Display (`[yatoon_kitchen]`) and Order Status page (`[yatoon_order_status]`)
* Real-time new-order browser alerts with sound
* Admin order management with one-click status updates
* Email notifications on every status change (Preparing â†?Ready â†?Done)

= Upgrade to Pro =

Pro adds online payment processing, SMS notifications:

* **Stripe** credit card, Apple Pay, Google Pay
* **Alipay** and **WeChat Pay**
* **Twilio SMS** order notifications and phone verification

= Shortcodes =
* `[yatoon_menu]` â€?full menu with cart and checkout
* `[yatoon_kitchen]` â€?real-time kitchen display
* `[yatoon_order_status]` â€?customer order tracking page

== Installation ==
1. Plugins â†?Add New â†?Upload Plugin â†?upload ZIP â†?Activate
2. Yatoon Restaurant Menu â†?Settings â€?configure your restaurant
3. Add `[yatoon_menu]` to any page

== External Services ==
Free version uses no external services. Freemius SDK is bundled for licensing â€?no data sent unless you connect an account.
* Freemius: https://freemius.com/ Â· Terms: https://freemius.com/terms/

== Changelog ==

= 1.7.0 =
* Improved mobile app-style ordering UI with sticky restaurant header, category pills, bottom cart CTA, and bottom-sheet cart.
* Added safer order tracking with secure tracking keys and contact verification fallback.
* Added SMS OTP verification flow, login/register rate limits, scheduled-order validation, pause ordering controls, and time-slot capacity checks.
* Cleaned Plugin Check warnings for production readiness.

= 1.6.2 =
* Added: Item tag badges (Popular, New, Spicy, Vegan, Gluten-Free, Chef Special, Limited) â€?assign from Add/Edit Item page.
* Added: Hero promotional banner â€?configure headline, subtitle, button, and color in Settings.
* Added: Visual coupon manager â€?add and remove coupon codes with a table UI instead of raw text.
* Added: Clear all button in cart drawer.
* Fixed: Cart +/- buttons not working for items with modifiers (rice, side, etc.).
* Fixed: Item modal add button silently failing when required modifier not yet selected.

= 1.5.1 =
* Fixed: Modal close button position and required modifier highlighting.

= 1.5.0 =
* Initial public release on WordPress.org.
