=== Yatoon Restaurant Menu & Online Ordering ===
Contributors: yatoon, freemius
Tags: restaurant menu, online ordering, food ordering, restaurant, takeout
Requires at least: 5.8
Tested up to: 7.1
Stable tag: 4.2.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Commission-free restaurant ordering: photo menus, pickup and delivery, card payments with Stripe, kitchen display and AI menu import.

== Description ==

Take commission-free pickup and delivery orders on your own restaurant website. Customers browse a photo menu, pay by card with Stripe or pay in person, and the money goes straight to you. No WooCommerce, no per-order fees.

**Live in three steps**

1. Activate the plugin. The setup guide opens on its own.
2. Upload a photo or PDF of your menu and AI fills in dishes, prices and categories for you to check. You can also type dishes in or import a CSV.
3. Click "Save & create my pages", then place a test order from your phone.

**Moving from GloriaFood?** Oracle is retiring GloriaFood in 2027. Import your GloriaFood menu with a Fetch Menu key or JSON file, and your customer and order history from GloriaFood report CSVs, under Yatoon Menu > Import & migration. Menus exported from Orderable, WPCafe, WooCommerce and RestroPress import too. Imported dishes stay hidden until you review them.

**Included free**

* Photo menu with categories, options, allergen notes, stock limits and sold-out marks
* Pickup with ASAP or scheduled times, opening hours, holidays and kitchen capacity
* Delivery with a flat fee, minimum order and postal-code list
* Debit and credit cards with Stripe, plus pay in person
* Clear checkout totals: delivery fee and service fee on separate lines, standard and reduced tax rates, tax-free dishes and tax-inclusive pricing
* Kitchen Display with sound alerts, order tracking page and email notifications
* Customer accounts, coupons and table reservations
* Ordering in 8 languages, and an "add to home screen" option so regulars can keep your menu on their phone
* Privacy tools: customer data appears in WordPress's Export and Erase Personal Data tools
* Blocks for the block editor, and widgets for Elementor, Beaver Builder, Bricks, Brizy, Divi and WPBakery
* REST API for apps, kiosks and digital menu boards

**Yatoon Pro** adds Apple Pay and Google Pay, Square, PayPal, Alipay and WeChat Pay, SMS alerts, delivery pricing by distance, tips, dine-in and table QR ordering, multiple locations, sales reports, loyalty campaigns, gift cards, DoorDash and Uber courier delivery, cloud printing (Star and Epson), and refund and dispute tracking.

The optional AI Food Assistant suggests dishes from your menu when a WordPress AI provider is connected. Menu browsing and ordering never depend on AI.

== Screenshots ==

1. Restaurant menu with featured dishes, categories and food photos.
2. Customers can switch the menu between supported languages.
3. Customer sign-in for saved favorites and faster reordering.
4. Customer account creation with email and an optional phone number.
5. Mobile cart with selected items, quantities and order total.
6. Pickup checkout with an order summary and ASAP option.
7. Scheduled pickup time and customer contact details.
8. Yatoon Pro checkout payment and tip options.
9. Yatoon Pro express payments and secure card entry.
10. Order confirmation with number, pickup time and total.
11. Customer order tracking from received through pickup.
12. Restaurant orders list with status, pickup details and order summary.
13. Kitchen controls and new, preparing and ready order lanes.
14. Restaurant menu management for dishes, prices and availability.
15. Restaurant setup dashboard and launch readiness checklist.

== Translation notes ==

Translations are provided as a convenience. Google Translate machine translation was used as a starting point for non-English catalogues. English (UK) adapts English (US) spelling and ordering terms; Mexican Spanish uses the Mexico locale, with common customer-facing ordering and checkout text reviewed. The catalogues have not received complete professional native-speaker review and may need local proofreading. Restaurant-written menu content is translated only after the owner configures and runs the translation service or enables automatic updates.

== Installation ==

1. Install and activate the plugin. Deactivate any other Yatoon edition first.
2. The setup guide opens automatically: enter your restaurant name, order email and currency.
3. Upload a photo or PDF of your menu for AI to read, or add dishes by hand (name, price, category). Photos and options can be added later.
4. Click "Save & create my pages". An "Order Online" page is created and pickup ordering is turned on.
5. Open the ordering page on your phone and place a test order. It appears under Orders and Kitchen Display.

You can reopen the guide at any time from Yatoon Menu > Settings > Setup Wizard.

To take card payments, add your Stripe keys under Yatoon Menu > Settings > Online payments. Keep test mode on and place a test order with a Stripe test card before switching to live keys. To offer delivery, open Settings > Delivery.

== Frequently Asked Questions ==

= Do I need WooCommerce? =

No. Menus, cart, checkout and orders are built in.

= How long does setup take? =

Most restaurants have a working ordering page in about five minutes with the setup guide. Three sample dishes are included so you can preview the page; the guide can remove them once your own dishes are added.

= Customers can see my menu but there is no Add button. Why? =

Online ordering is turned off. Go to Yatoon Menu > Settings > Ordering & pickup and tick "Enable pickup orders", or use the "Turn on pickup ordering" button shown in the admin.

= How do customers pay? =

By debit or credit card with Stripe, or in person when they pick up or receive the order. Connect Stripe under Settings > Online payments. Pro adds Apple Pay, Google Pay, Square, PayPal, Alipay and WeChat Pay.

= Can I offer delivery? =

Yes. Turn on delivery under Settings > Delivery, set a flat fee and an optional minimum order, and list the postal codes you deliver to. Pro adds pricing by distance.

= How do I import my menu from GloriaFood or another system? =

Go to Yatoon Menu > Import & migration and choose GloriaFood, Orderable, WPCafe, WooCommerce, RestroPress or a universal CSV/JSON file. You can also upload a photo or PDF of your menu in the setup guide for AI to read.

= Does the AI menu import need an account? =

It uses the AI provider connected to WordPress (WordPress 7.0 or newer, Settings > Connectors). The menu file is sent to that provider to be read and is not stored on your site.

= Can I take Apple Pay or Google Pay? =

Apple Pay and Google Pay are part of Yatoon Pro. The free plugin takes debit and credit cards with Stripe.

= How do I refund an order? =

Refunds are made in your Stripe Dashboard. Yatoon does not issue refunds itself. Yatoon Pro records refunds and disputes reported by Stripe on the order and in its reports.

= Which languages can customers use? =

English (US and UK), Simplified and Traditional Chinese, Spanish (Mexico and Spain), French and German are included. Turn on the language selector under Checkout & language. Vietnamese, Korean, Japanese, Portuguese (Brazil), Filipino and Arabic become available after their interface translation is generated with a Google Cloud Translation key; Arabic uses a right-to-left layout. Dish names, descriptions, categories and options can be translated in the background with the same key, and your own edits are never overwritten.

= How do I set up tax? =

Under Settings > Pricing, enter your standard rate and, if you need one, a reduced rate. When editing a dish, choose Standard rate, Reduced rate or No tax. You can also choose whether the delivery fee and service fee are taxed, and whether your menu prices already include tax. Tax rules differ by location, so check with your accountant.

= Can new orders pause automatically if nobody is watching the order screen? =

Yes, optionally, under Operations & health. Choose the devices that keep Orders or Kitchen Display open. If all of them stop checking in for the time you set (2–30 minutes), new checkouts pause until a device reconnects. Orders already paid are not cancelled. A sleeping tablet, a closed tab or a lost connection also counts as "not watching", so keep a backup way to hear about orders.

= How do customers save the menu to their phone? =

When "Let customers add the ordering page to their phone home screen" is on (Checkout & language), phones offer "Add to Home Screen" or "Install app" from the browser menu. Set a Site Icon under Settings > General for the best-looking app icon.

= How do I export or erase a customer's data? =

Use Tools > Export Personal Data or Tools > Erase Personal Data in WordPress. Erasing removes the customer's contact details from finished orders and reservations and keeps the amounts for your records. Orders still in progress and upcoming reservations are kept until they are finished.

= Do you charge commission on orders? =

No. Orders go directly to your restaurant.

= Can I use it with my page builder or theme? =

Yes. Add the [yatoon_menu] shortcode to any page or shortcode block.

== Shortcodes ==

* [yatoon_menu] - menu and checkout
* [yatoon_kitchen] - logged-in kitchen/operations staff only
* [yatoon_order_status] - customer tracking with the order's private tracking key/contact
* [yatoon_reservations] - reservation requests

The same components are blocks in the "Yatoon Restaurant" block category, and widgets in Elementor, Beaver Builder, Bricks, Brizy, Divi and WPBakery. Use each one once per page.

One placement can show only some categories or change columns, colors and width, for example [yatoon_menu categories="Drinks, Desserts" layout="auto2" max_width="960"]. The same options are in the block sidebar, Elementor, Brizy and WPBakery.

== REST API ==

Apps, kiosks, menu boards and POS systems can read the menu and store details at /wp-json/yatoon/v1/menu and /wp-json/yatoon/v1/store, and staff apps can read and update orders, reservations and dishes with a WordPress Application Password. POS systems and your own apps can price carts and place pay-in-person orders with the same checks as the website; online card payments stay on the website checkout. The owner can turn off public menu access. Full reference: docs/rest-api.md in the plugin folder, linked from Yatoon Menu > API & webhooks.

== External Services ==

Stripe processes card payments when the restaurant turns on Online payments and adds its own Stripe keys. At checkout the customer's browser loads Stripe.js from js.stripe.com to collect card details, and the site sends the order amount, currency and the customer's email to api.stripe.com to create and confirm the payment. Card numbers never reach the restaurant's site.
Terms: https://stripe.com/legal/ssa Privacy: https://stripe.com/privacy

The setup guide's AI menu import sends the menu photo or PDF chosen by the administrator to the AI provider connected in WordPress Settings > Connectors (for example OpenAI, Google or Anthropic), only when the administrator uploads a file. The provider's own terms and privacy policy apply.

Freemius provides optional account connection, licensing and updates. Its SDK controls the opt-in connection flow.
Terms: https://freemius.com/terms/ Privacy: https://freemius.com/privacy/

Optional Google sign-in loads Google Identity Services only when a client ID is configured. The identity token is sent to Google for verification.
Terms: https://policies.google.com/terms Privacy: https://policies.google.com/privacy

Optional Facebook login sends the login token to Meta to verify the app and retrieve the chosen profile/email.
Terms: https://www.facebook.com/terms.php Privacy: https://www.facebook.com/privacy/policy/

Optional Apple sign-in loads Apple's web SDK and verifies the signed identity token against Apple's public keys.
Terms: https://www.apple.com/legal/internet-services/terms/site.html Privacy: https://www.apple.com/legal/privacy/

The optional AI food assistant sends the customer's request and available menu descriptions to the provider connected to the WordPress AI Client.
No AI provider keys are collected by this plugin. Provider selection is controlled by the WordPress connector and assistant settings.
Google terms/privacy: https://ai.google.dev/gemini-api/terms and https://policies.google.com/privacy
OpenAI terms/privacy: https://openai.com/policies/terms-of-use/ and https://openai.com/policies/privacy-policy/
Anthropic terms/privacy: https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy

Optional translation: after the owner saves a Google Cloud Translation API key, explicit translation jobs and enabled automatic menu updates send dish names, descriptions, categories, option labels and fixed interface phrases to translation.googleapis.com. Tasks run through WordPress cron, continue after the browser closes, and retry on failure. Customer contact details and actual order records are not sent to this translation endpoint. The service may charge by translated character; the connection test translates one short phrase. A Google account sign-in does not automatically provision a billed Cloud project or API key.
Google Cloud terms/privacy: https://cloud.google.com/terms/ and https://policies.google.com/privacy


Optional GloriaFood menu import: when an administrator submits a Fetch Menu integration key, the plugin sends that key to GloriaFood's API at pos.globalfoodsoft.com to retrieve the restaurant menu for a private preview. The key is used for that request and is not saved; customer and order records are not sent. This requires a GloriaFood account and Fetch Menu integration. Terms: https://www.gloriafood.com/terms-of-use Privacy: https://www.oracle.com/legal/privacy/
Optional order spam check: when a site owner enables Cloudflare Turnstile or hCaptcha in the plugin settings, the customer's browser loads that provider's script on the checkout, and the one-time check token plus the visitor's IP address are sent to the provider by the server to verify it. Nothing is sent unless a provider and its keys are configured.
Cloudflare terms/privacy: https://www.cloudflare.com/website-terms/ and https://www.cloudflare.com/privacypolicy/
hCaptcha terms/privacy: https://www.hcaptcha.com/terms and https://www.hcaptcha.com/privacy

Order/contact information is stored in the site's WordPress database and sent to the restaurant and customer through the site's configured email service.
New email/password accounts are confirmed with a 6-digit code emailed to the customer, and are signed in once the code is accepted. The WordPress password reset flow also verifies these accounts.

== Menu information and integrations ==

Confirm allergens while editing each dish. An empty allergen list means no information was supplied; it does not mean a dish is allergen-free. Customers should contact the restaurant about allergies and shared preparation areas.

Menu JSON-LD describes the public restaurant menu and prices. It does not guarantee a specific search result format. Sites using another menu schema provider may disable this output with the yatoon_menu_enable_schema filter.

Analytics & integrations offers an optional ecommerce event bridge for your existing Google Tag Manager/GA4 and Meta Pixel setup. It is off by default. No analytics scripts are installed. Forwarding requires explicit visitor consent through your consent manager and the documented YatoonAnalytics.setConsent interface. Customer contact details, addresses and notes are excluded. Configure the associated services and privacy disclosures before enabling this feature.

The Appearance screen offers everyday and seasonal menu themes, including Christmas. You can switch themes at any time; theme selection does not change prices or ordering settings.

== Changelog ==

= 4.2.1 =
* Fixed: Menu and Yatoon Booking can now run on the same site without overwriting each other's orders, gift cards, loyalty points, staff roles or settings. Existing data is moved automatically on update.

= 4.2.0 =
* New: blocks, plus widgets for Elementor, Beaver Builder, Bricks, Brizy, Divi and WPBakery, with per-page options such as categories, columns and colors. Brizy shows the live menu while you edit.
* New: REST API for apps, kiosks and POS: menu, store, reservations and orders, including placing pay-in-person orders and syncing orders with POS and delivery systems. See Yatoon Menu > API & webhooks.
* Busy kitchens: checkout waits a few seconds instead of showing "Checkout is busy", and an interrupted request no longer blocks checkout.
* More messages are translatable, staff alerts refresh every 15 seconds, and stylesheets are smaller.
* Finished background tasks are cleaned up automatically, ordering forms inside reusable blocks are no longer cached by page caches, and the menu honors the reduced-motion setting again.

= 4.1.8 =
* Fixes for the "Online ordering is off" notice and the Edit page button in the setup wizard.

= 4.1.3 =
* Dish tags now show icons, with a spice level and a clearer allergen list.
* Cleaner dish editor with collapsible sections and an add-a-language picker.
* Tidier dietary filter row, which can be hidden in Appearance settings.
* Menu list search filters as you type and also finds categories, tags and translated names.
* New quick search box in the admin sidebar to jump to any page or find a dish.
* Dish translations no longer ask for a category, and link to where two-language display is turned on.
* The missing translation API key message is now a link to the Translation settings.

= 4.1.2 =
* Improve restaurant logo visibility and place menu search alongside order methods.
* Simplify desktop menu categories, add ordering mode buttons and restaurant-supplied dietary filters, and improve the order selection panel.

= 4.1.1 =
* Google sign-in uses the linked Google account ID. To link Google to an existing customer account, sign in first and use the Google button in your account.
* Checkout rejects unavailable fulfillment methods and enforces coupon usage limits when starting an online payment.
* Expired Stripe checkouts retry inventory restoration after a temporary database error.

= 4.1.0 =
* New: tax options, separate delivery and service fees, privacy tools and add to home screen.
* New: share a dish or your order from the menu.
* New: customers can sign in with a passkey (Face ID, Touch ID, Windows Hello or a phone screen lock) after adding one from their account.
* Improved: a customer who already has an account can now sign in with Google or Apple using the same email without extra steps. Staff accounts and Facebook still need a normal sign-in first.
* Improved dish cards, order panel, customer emails and translations. Fixes for privacy erasure and kitchen language.
* Fixed: admin scripts now reload after an update instead of being served from an old browser or server cache.
* Fixed: the Square card form could appear twice at checkout, and the visible copy would ask for the card again. The payment form now loads once.
* Improved: the More tools list in the staff workspace is now grouped by job (ordering and delivery, dining room, payments and rewards, marketing, system) and sorted alphabetically inside each group. Pages that already appear in the Menu tabs are no longer repeated.
* Improved: the new-order email sent to the restaurant now uses the branded layout with logo, customer details, an Open order button, Call customer and Get directions buttons, and the restaurant address and phone.
* Fixed: Restaurant order emails use the restaurant's original item and option names.

Older versions are listed in CHANGELOG.md in the plugin folder.

== Upgrade Notice ==

= 4.2.1 =
Recommended if Yatoon Booking is installed on the same site. Menu data moves to its own tables automatically.

= 4.2.0 =
Adds blocks, page builder widgets and a REST API with ordering. Existing pages, settings and orders are unchanged.

= 4.1.1 =
Update for Google sign-in and checkout reliability. Existing customers can link Google from their account after signing in.

= 4.1.0 =

Adds tax options and shows delivery and service fees separately, and completes translations for all bundled languages. Existing settings and orders are kept.

= 4.0.0 =

Stripe card payments and delivery are now in the free plugin, plus AI menu import in the setup guide. Existing settings and orders are kept.

= 3.4.8 =

New installs open the setup guide automatically and start with pickup ordering on. Existing settings are not changed.

= 3.4.7 =

New accounts are now confirmed with a 6-digit code instead of the password-setup link. Review Checkout & language > Customer sign-up. Existing customers are not affected.

= 3.4.6 =
Review Reservations > Tables, dining time & guest services. Existing pending requests receive the configured expiry grace period; confirmed bookings remain confirmed. Back up before updating.


= 3.4.5 =
Adds menu migration and private order/customer archives. Imported dishes stay hidden for review. Desktop columns now follow Appearance settings. Future dates off still permits pickup later today. See docs/migration.md. Theme CSS may need the #yatoon-app prefix.

= 3.4.2 =
Adds kitchen workload queues, branded order receipts and emails, and a dismissible order confirmation. Configure actual kitchen capacity in Hours & availability before enabling the capacity strategy.


= 3.4.1 =
Adds category hide/restore and strengthens campaign delivery and data cleanup. Review category visibility after updating; individually hidden dishes remain hidden when a category is restored.



= 3.4.0 =
Improves checkout country defaults, mobile ordering, reservations and kitchen workflows. Review the restaurant country, hours and notification settings, then test an order.

= 3.3.2 =
Adds category management and guided setup, with currency and checkout improvements.

= 3.3.1 =
Includes security and payment-reliability improvements.
