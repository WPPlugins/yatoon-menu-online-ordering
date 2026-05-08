=== Yatoon Restaurant Menu & Online Ordering ===
Contributors: yatoon
Tags: restaurant menu, online ordering, food ordering, pickup, menu plugin
Requires at least: 5.8
Tested up to: 6.9
Stable tag: 1.6.3
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Restaurant menu and pay-at-restaurant ordering — no monthly fees, no commission.

== Description ==

**Yatoon Restaurant Menu & Online Ordering** lets restaurants publish a beautiful digital menu and accept orders directly from their WordPress site — no monthly SaaS fees, no commission taken on orders.

= Features =

**Menu & Ordering**
* Responsive menu with photos, descriptions, modifiers, and pricing
* Item tag badges — mark items as Popular, New, Spicy, Vegan, Gluten-Free, Chef Special, or Limited
* Featured items carousel, full-text search, sticky category nav
* Cooking preferences — Uber Eats-style chips (spice, salt, oil, sugar, and more)
* Special instructions — free-text box on every item
* Hero promotional banner — configurable headline, subtitle, and button
* Pay-at-restaurant ordering (pickup, delivery, dine-in)
* Scheduled orders, tip, tax, service fee, and delivery fee
* Coupon / promo code support with visual manager

**Customer Accounts**
* Order history with item images, status badges, and "Order again"
* Favorites with item image and direct add-to-cart
* Saved address book — auto-fills delivery field at checkout
* Editable profile and spend statistics

**Operations**
* Kitchen Display (`[yatoon_kitchen]`) and Order Status page (`[yatoon_order_status]`)
* Real-time new-order browser alerts with sound
* Admin order management with one-click status updates
* Email notifications on every status change (Preparing → Ready → Done)

= Upgrade to Pro =

Pro adds online payment processing, SMS notifications, and social login:

* **Stripe** credit card, Apple Pay, Google Pay
* **Alipay** and **WeChat Pay**
* **Twilio SMS** order notifications and phone verification
* **Google, Facebook, Instagram** social login

= Shortcodes =
* `[yatoon_menu]` — full menu with cart and checkout
* `[yatoon_kitchen]` — real-time kitchen display
* `[yatoon_order_status]` — customer order tracking page

== Installation ==
1. Plugins → Add New → Upload Plugin → upload ZIP → Activate
2. Yatoon Restaurant Menu → Settings — configure your restaurant
3. Add `[yatoon_menu]` to any page

== External Services ==
Free version uses no external services. Freemius SDK is bundled for licensing — no data sent unless you connect an account.
* Freemius: https://freemius.com/ · Terms: https://freemius.com/terms/

== Changelog ==

= 1.6.3 =
* Fixed: Tip options changed from fixed dollar amounts to percentages (e.g. 10%/15%/20%) with a custom amount input. Tip automatically recalculates when cart quantity changes.

= 1.6.2 =
* Added: Item tag badges (Popular, New, Spicy, Vegan, Gluten-Free, Chef Special, Limited) — assign from Add/Edit Item page.
* Added: Hero promotional banner — configure headline, subtitle, button, and color in Settings.
* Added: Visual coupon manager — add and remove coupon codes with a table UI instead of raw text.
* Added: Clear all button in cart drawer.
* Fixed: Cart +/- buttons not working for items with modifiers (rice, side, etc.).
* Fixed: Item modal add button silently failing when required modifier not yet selected.

= 1.5.1 =
* Fixed: Modal close button position and required modifier highlighting.

= 1.5.0 =
* Initial public release on WordPress.org.
