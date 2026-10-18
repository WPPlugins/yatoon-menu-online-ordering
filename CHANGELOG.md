# Changelog


- Integrated the reviewed 3.4.0 fixes; preserve canonical modifier IDs/names for checkout and separate customer display translations.
- Remove redundant closed pickup messages, improve mobile forms, long dish names and empty-image dialogs.
- Persist retryable translation tasks, track source changes, protect manual edits and support a merchant terminology glossary.
- Load JavaScript catalogues for admin, kitchen and table-board handles; honor customer language in public AJAX and order emails; protect personalized ordering pages from shared caching.
- Add operations health, device heartbeats and order escalation.
- Complete the bundled translations: all eight catalogues now cover every source string, and the restaurant "table" terminology (table board, clear table, QR tables) is corrected.
- Coupon, stock, minimum-order, payment and checkout messages now follow the customer's language.
- Resolve Plugin Check findings: translators comments, input sanitizing, prefixed globals, documented direct database access.
- Restore the previously loaded translations after sending an email in the customer's language.
- Remove the Pro-only printer-receipt route and SMS alert branch from the Free edition.


## 3.4.0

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
