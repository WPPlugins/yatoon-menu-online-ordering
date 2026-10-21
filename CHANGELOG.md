# Changelog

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
