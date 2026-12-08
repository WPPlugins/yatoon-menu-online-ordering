# 4.2.1

- Fixed: Menu and Yatoon Booking can now run on the same site without overwriting each other's orders, gift cards, loyalty points, staff roles or settings. Existing data is moved automatically on update.

# 4.2.0

- New: blocks, plus widgets for Elementor, Beaver Builder, Bricks, Brizy, Divi and WPBakery, with per-page options such as categories, columns and colors. Brizy shows the live menu while you edit.
- New: REST API for apps, kiosks and POS: menu, store, reservations and orders, including placing pay-in-person orders and syncing orders with POS and delivery systems. See Yatoon Menu > API & webhooks.
- Busy kitchens: checkout waits a few seconds instead of showing "Checkout is busy", and an interrupted request no longer blocks checkout.
- More messages are translatable, staff alerts refresh every 15 seconds, and stylesheets are smaller.
- Finished background tasks are cleaned up automatically, ordering forms inside reusable blocks are no longer cached by page caches, and the menu honors the reduced-motion setting again.

# 4.1.8

- Fixes for the "Online ordering is off" notice and the Edit page button in the setup wizard.

# 4.1.3

- Dish tags now show icons, with a spice level and a clearer allergen list.

- Cleaner dish editor with collapsible sections and an add-a-language picker.
- Tidier dietary filter row, which can be hidden in Appearance settings.
- Menu list search filters as you type and also finds categories, tags and translated names.
- New quick search box in the admin sidebar to jump to any page or find a dish.
- Dish translations no longer ask for a category, and link to where two-language display is turned on.
- The missing translation API key message is now a link to the Translation settings.

# 4.1.2

- Improve restaurant logo visibility and place menu search alongside order methods.

- Simplify desktop menu categories, add ordering mode buttons and restaurant-supplied dietary filters, and improve the order selection panel.

# 4.1.1

- Google sign-in uses the linked Google account ID. To link Google to an existing customer account, sign in first and use the Google button in your account.
- Checkout rejects unavailable fulfillment methods and enforces coupon usage limits when starting an online payment.
- Expired Stripe checkouts retry inventory restoration after a temporary database error.

# 4.1.0 — Tax, fees and privacy

- New: tax options, separate delivery and service fees, privacy tools and add to home screen.
- New: share a dish or your order from the menu. Shared carts contain dish choices and quantities without special instructions or checkout parameters.
- New: customers can sign in with a passkey (Face ID, Touch ID, Windows Hello or a phone screen lock) after adding one from their account. Only the public key is stored.
- Improved: a customer who already has an account can now sign in with Google or Apple using the same email without extra steps. Staff accounts and Facebook still need a normal sign-in first.
- Improved dish cards, order panel, customer emails and translations. Fixes for privacy erasure and kitchen language.
- Fixed: admin scripts now reload after an update instead of being served from an old browser or server cache.
- Fixed: the Square card form could appear twice at checkout, and the visible copy would ask for the card again. The payment form now loads once.
- Improved: the More tools list in the staff workspace is now grouped by job (ordering and delivery, dining room, payments and rewards, marketing, system) and sorted alphabetically inside each group. Pages that already appear in the Menu tabs are no longer repeated.
- Improved: the new-order email sent to the restaurant now uses the branded layout with logo, customer details, an Open order button, Call customer and Get directions buttons, and the restaurant address and phone.
- Fixed: Restaurant order emails use the restaurant's original item and option names.

# 4.0.1 — Language settings

- Place customer and kitchen language controls in their respective settings and add admin navigation breadcrumbs.

- Add ordered customer and kitchen language settings with independent kitchen device selection.

# 4.0.0 — Restaurant workspace

- Shared order workspace, staff navigation, live list refresh, filters and server-side pagination.
- Audited unpaid-order cancellation, stock decisions and cancellation notifications.
- Cash collection available to order staff in both editions.
- Correct optional-phone validation and require configured bot verification on every checkout, including card, wallet and PayPal payments.
- If the site cannot reach the verification provider, limited checkout attempts may be allowed per browser session, subject to a shared IP limit.
- Preserve existing payment verification, licensing and edition boundaries.

# 4.0.0 — Card payments, delivery and AI menu import (feature history)

* New: Debit and credit card payments with Stripe in the free plugin. Pay in person stays available.
* New: Delivery in the free plugin with a flat fee, minimum order and postal-code list.
* New: AI menu import in the setup guide. Upload a menu photo or PDF and the dishes, prices and categories are filled in for review (WordPress 7.0+ with an AI provider).
* New: Import links for GloriaFood, Orderable, WPCafe and RestroPress menus in the setup guide.
* New: Simple admin view for new installs until setup is finished, with a "Show all features" switch.
* New: A one-time, dismissible review request after 10 completed orders.
* Setup can add up to 200 dishes and keeps dish descriptions.
* Shorter plugin name and updated WordPress.org tags.
* AI model lists updated: Claude Haiku 5.5 (new default) and Sonnet 5.5; GPT-6.1 Terra added. Flagship models are not listed because ordering help does not need them. Saved models that are no longer listed switch to the provider's recommended model.

# 3.4.8 — Easier first-time setup

* Open the setup guide automatically after activation.
* Turn on pickup ordering by default in the setup guide and warn the owner when ordering is off.
* Offer to remove the sample dishes and preselect a category for the first dish.
* Remove a duplicate admin navigation row, including a QR tables link that was not available in Free.
* Make the front-end Kitchen Display page optional in setup.
* Let menu-only restaurants hide the ordering-off reminder.
* Remove internal build notes from the plugin package.

# 3.4.7 — Account sign-in fixes and customer sign-up options

* Refresh the language picker with local country flags and a compact account icon.
* Fix the Sign in button appearing to do nothing: messages were hidden; validation and server errors now show.
* Fix the clipped "Continue with Google" button (also on Midnight, and when switching tabs or resizing).
* Sign-in, Create account and signed-in account pages now follow the active theme.
* New Checkout & language > Customer sign-up: phone number on sign-up can be off, optional or required.
* New accounts are confirmed with a 6-digit email code (replaces the password-setup link) and are signed in automatically; includes resend timer and attempt limits.
* Google, Facebook and Apple sign-in ask for a phone number first when it is required.
* Administrator accounts that enter the right password on the storefront form are told to sign in at wp-admin (wrong passwords still show the generic error).
* Unconfirmed sign-ups are removed after 3 days. Existing customers are never locked out.

# 3.4.6 performance revision — Performance and same-site compatibility

* Isolate restaurant nonce refresh from Booking and update customer/staff clients.
* Share a clone-safe, request-local display menu snapshot; keep checkout reads live.
* Print one complete locale catalogue and reuse parsed bundled JSON.
* Resolve AI provider support after the page is interactive; load social SDKs on account-panel demand.
* Index kitchen slot lookups and limit media assets to image-editing admin screens.
* Preserve 3.4.6 reservation transitions, notification revisions, and seat allocation behavior.

# Changelog

## 3.4.6
* Preserve pending confirmation emails and reminder deduplication across table-only changes; keep notification revisions and reminder timing separate from staff edit revisions.
* Prevent overlapping table confirmations, enforce whole-visit capacity and cleanup buffers, and add explicit conflict-safe table reassignment.
* Add private guest cancel/reschedule links, versioned reservation emails, pending expiry and arrival reminders.
* Share reservation resources and header components across Free and Pro.

## 3.4.5
* Header: centre the restaurant name on phones; on wider screens move the language selector beside the account button, right-align the ordering hours and drop the redundant "Today," from next pickup; show today's ordering hours directly as "Ordering hours: 11AM–9PM" (compact times) instead of an expandable summary on phones.
* Center mobile next pickup beneath the language selector using matching column widths.
* Align mobile status with the full language selector, and expandable hours with next pickup; retain the desktop header layout.
* On phones, place next pickup beside the ordering badge and omit the redundant Today label. Keep future dates and allow long text to wrap.
* Group next pickup with service hours in the restaurant header; show compact mobile language controls and expandable pickup hours. Keep ASAP estimates tied to live availability instead of local cart redraws.
* Add administrator-reviewed menu migration (universal, Yatoon, WooCommerce/Orderable/WPCafe, RestroPress and GloriaFood), plus isolated customer and historical order archives with deduplication, transactional rollback and privacy export/erasure.
* Fix desktop menu columns ignoring the saved layout; add maximum 1/2/3/4 and automatic choices. Clarify same-day pickup availability when future dates are disabled.
* Pro: direct printing sends plain text in the printer's font (UTF-8 when the printer reports support, otherwise an ASCII fallback with a warning on the Printer page) and cuts with the protocol header. The kitchen ticket and the receipt print as separate, cut tickets.
* Pro: printing continues while the printer reports paper low. Paper out, cover open, busy and offline states wait without using retries and resume automatically.
* Pro: tickets for cancelled, refunded or deleted orders are not printed and never hold up later tickets; orders awaiting payment review wait.
* Pro: staff are emailed or texted when an order ticket has not printed within a set time (default 10 minutes) or fails, independent of order escalation. Alerts say that the printer needs attention.
* Pro: every outstanding ticket is kept; printed history is limited to 80 tickets and closed tickets to 200 for 7 days.
* Pro: reprints are saved as background tasks, so a busy print queue retries without duplicate tickets.
* Pro: honor the optional postal-code setting for distance delivery.

- Keep USD menu prices in U.S. decimal format even when customers browse in another language; other currencies continue to follow the selected menu language.
- Add a mobile-friendly order-tracking button to customer confirmation and status emails, with a visible copyable link fallback; custom email templates receive the button even when they omit the status placeholder.
- Fix legacy Chinese sushi-roll and General Tso descriptions, preserving unrelated merchant-authored menu text.
- Preserve the original dish name during localization; correct the known Spanish Kung Pao and Smoothie mistranslations.
* Keep the order confirmation close button neutral and centered despite theme button styles, with a touch-friendly target and visible keyboard focus.
* Centralize pickup schedules, holiday closures, kitchen preparation and future-date controls in Hours & availability; prevent general settings from overwriting those values.
* Add optional site-wide receiver protection. Select receiving devices in Operations & health; stop new checkouts when all selected devices stop successfully checking orders, and resume after reconnection without clearing manual pauses or changing existing orders and payments.
* Refresh receiver heartbeats only after a successful order poll; recover expired staff heartbeat nonces. Keep unaccepted-order alerts separate from device connectivity.
* Let staff reserve pickup-window kitchen workload for phone, dine-in and marketplace orders so online estimates include work taken outside the menu.
* Clarify listed, unlisted and sold-out dishes and category actions. Refresh pickup availability during idle checkout, without refreshing while the payment button is processing.
* Correct recognizable legacy menu mistranslations without overwriting unrelated merchant-authored text: sushi rolls, General Tso's sauce descriptions, and common Spanish dish names.
* Add Spanish restaurant terminology for Thai basil, Kung Pao, and fruit smoothies.
* Redesign the live kitchen display: three lanes with order countdowns, late highlighting, allergy and special-request callouts, one primary action per ticket and an overflow menu, incremental updates without flicker, sound mute, text size, full screen, screen-awake and a theme-free full-screen mode at /?yatoon_kds=1.
* Orders page: structured item list with quantity badges, highlighted special requests, and Delete moved into a More menu; the operations bar no longer repeats on the Kitchen page and is restyled.
* Menu page: single solid sticky category bar, correct dish thumbnails, two-column dish cards on desktop, consistent heading fonts and clean close buttons.
* Checkout: the total is shown once, the email address is optional by default (required only when needed for online payment), tips sit with payment, and amounts use the store currency symbol; the phone country now follows the store currency.
* Reports: summary cards for collected revenue, orders, average order and unpaid orders, with bars in the daily and item tables.
* Front-end CSS refactor: about 4,480 !important declarations across the menu stylesheets were replaced by scoped selectors (#yatoon-app for the menu and its overlays, plus the kitchen, order-status and reservation roots). About 30 remain, only where a rule must beat an inline style set by JavaScript or style <html>/<body>. Unused legacy rules were removed and menu.css/menu.js ship minified (menu.min.css, menu.min.js) unless SCRIPT_DEBUG is on. Theme authors can override any rule with the same selector prefix.
* The menu and its overlays are wrapped in #yatoon-app, so block themes no longer push the cart drawer, backdrop and confirmation overlay into the content column.
* Update the bundled Freemius SDK to 2.13.5.
* Checkout: on desktop the order summary sits beside the form in a two-column sheet; the price breakdown is collapsed until opened; the pickup estimate is hidden for delivery orders.
* Admin: the many Yatoon Menu pages are grouped into Overview, Service, Menu, Grow and Settings with a two-level navigation bar; secondary pages leave the WordPress sidebar but stay one click away.

## 3.4.2
* Add configurable kitchen workload capacity shared by ASAP, scheduled orders and unexpired payment holds. Large orders reserve multiple windows and checkout rechecks capacity under the inventory lock.
* Include merchant identity, regional dates, payment status and complete order details in printed receipts and customer emails. Save merchant identity with new orders and support optional branch contact details.
* Add an accessible close control to order confirmation and clear the submitted basket after success.
* Keep recent overdue and staff-confirmed kitchen work reserved. Isolate tickets inactive for more than 24 hours from current capacity without completing or cancelling them; staff can continue preparation to restore their workload. Filter staff review and live-board pages before pagination, and return proper authorization errors. Expiring busy-mode delays remain available.
* Fall back to the restaurant address when an optional location or marketing address is empty.
* Complete translations for the new kitchen, receipt and settings text in the bundled languages; sanitize kitchen workload and category order input and normalize line endings flagged by Plugin Check.


## 3.4.1
* Add numeric category positions with automatic shifting, top/bottom save controls and protection against stale edits or failed saves.
* Keep same-day pickup available by default; display Today and format future dates for the customer language / region only when future pickup is enabled. Enforce the same restaurant-local date range at checkout.

- Add category visibility separate from individual dish visibility, including rename/delete handling, public-feed filtering and checkout checks.
- Clean up all three marketing tables only when the owner opts into data deletion on uninstall.
- Correct changelog placement and upgrade notices. Consent wording revision remains 3.4.1.
- Exclude the Pro marketing engine and checkout subscription collection from Free; retain upgrade information and the standalone public withdrawal endpoint.


- Centre promotion, search, AI, category navigation and featured items on one inset rail; retain full-width restaurant header and menu, with mobile spacing preserved.
- Add Pro email/SMS campaign drafts, subscriber and lapsed-customer audiences, background delivery, cancellation and retry controls.
- Add separate optional checkout subscriptions, timestamped consent source/policy, signed channel-specific unsubscribe, email unsubscribe headers and authenticated Twilio STOP handling. Booking subscriptions remain independent.
- Recheck consent at delivery, retain legacy email unsubscribe links, and add optional SMS followups for completed, paid orders.


## 3.4.0

- Integrated the reviewed 3.4.0 fixes; preserve canonical modifier IDs/names for checkout and separate customer display translations.
- Remove redundant closed pickup messages, improve mobile forms, long dish names and empty-image dialogs.
- Persist retryable translation tasks, track source changes, protect manual edits and support a merchant terminology glossary.
- Load JavaScript catalogues for admin, kitchen and table-board handles; honor customer language in public AJAX and order emails; protect personalized ordering pages from shared caching.
- Add operations health, device heartbeats, escalation and authenticated printer receipts.

- Refined the restaurant header and mobile checkout; country dialing defaults now follow the configured restaurant or Premium location, and checkout totals recover cleanly from expired sessions and network errors; price details open by default to show subtotal, tax and fees.
- Improved reservation hours, capacity validation, reopening and durable email retries; strengthened order and kitchen workflows.
- Improved location-safe QR/table ordering in Pro, restaurant onboarding, menu organization, scheduling and currency handling.
- Consolidated menu accessibility and translation work, allergen notes, structured menu data, consent-based analytics and seasonal themes into this release.
- Unified theme presets and manual storefront styling under Appearance settings; moved new-order sound controls to Notifications.
- Free passed WordPress.org Plugin Check with no errors.

## 3.3.2

- Added category management and guided setup; improved currency selection, responsive administration and checkout reliability.

## 3.3.1

- Improved payment and notification reliability, account security, checkout protection and mobile administration.
