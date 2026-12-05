# Changelog

## 1.6.2 — 2026-12-05

- Fix filled button hover/pressed contrast and disabled states in light and dark mode.
- Introduce keyboard-accessible dropdowns and a Jalali log calendar with English digits, preserving native form values and ISO filtering.
- Refine product accents, navigation, notices, saved-key management, help accordions and settings transfer.
- Add short interaction animations with reduced-motion support and responsive browser regression coverage.
- Add validated recipient chips and a compact rule editor with a separate preview; rename the toolbar credit label.

## 1.6.1 — 2026-12-05

- Make the independent order SMS dashboard more compact with larger, more readable labels and controls.
- Show collapsed order status rules in two desktop columns; expanded rules retain full-width editing and mobile layouts remain single-column.
- Refresh bundled light/dark dashboard screenshots. Preserve existing SMS rules, credentials and update behavior.

## 1.6.0 — 2026-12-05

- Use Persian plugin names throughout menus, toolbar, dashboards and plugin information.
- Redesign admin surfaces, navigation, controls and typography; add persistent light/dark/system display preference.
- Bundle branded icons, standard and high-resolution banners, and real Persian WordPress screenshots; keep images local and plugin details available during update-service outages.
- Validate RTL interface in Persian WordPress and WooCommerce at desktop, tablet and phone sizes.

## 1.5.2 — 2026-12-05

- Replace promotional dashboard headings with concise task labels; remove redundant captions and sidebar copy.
- Shorten setup and transfer actions, and correct the login preview guidance.

## 1.5.1 — 2026-12-05

- Use the supplied official Tenoweb vector logo in dashboards and setup wizards.
- Link Tenoweb branding, author and plugin information to tenoweb.com; retain GitHub only for update delivery.

## 1.5.0 — 2026-12-05

- Add a lightweight first-activation setup wizard with Skip, repeat setup from the dashboard, current-setting prefills and save-only-at-finish behavior.
- Add validated JSON settings export/import with credential/local-reference exclusion, preview confirmation, stale-preview rejection, per-user expiring previews, nonce and capability checks.
- Reuse the existing order rule editor and validation in setup, preserving current recipients and rules.

## 1.4.0 — 2026-12-05

- Rename the product to Teno Orders SMS and always provide an independent top-level WordPress menu.
- Add a dedicated teal identity, independent admin asset handles, toolbar credit item and dashboard widget.
- Remove combined product navigation; preserve the shared SMS.ir key/balance cache and independent order rules/logs.

## 1.3.2 — 2026-12-05

- Standardize plugin-provided numbers to English digits in dashboard text, previews, validation messages, credit balances, counters and pagination.
- Use English formatting for numeric/date controls and locale-independent credit formatting.
- Preserve Persian/Arabic digit normalization for phone numbers, OTP entry and supported searches.
- Publish a new stable version to verify native updates from 1.3.1.


## 1.3.1 — 2026-12-05

- Fix manual update discovery: clear cached release metadata before WordPress runs its plugin update check.
- Reset the core recent-check timestamp on an authorized Check again request while preserving other plugin results.
- Add regression coverage for stale release caches, fresh WordPress caches, hook priority and permissions.


## 1.3.0 — 2026-12-05

- Replace WordPress presentation classes with a custom responsive Persian RTL dashboard and locally bundled Vazirmatn font.
- Add an independent Tenoweb menu, grouped with Mobile Login when both plugins are active.
- Improve status-rule editing with customer-to-team copying, mobile parameter tables, previews, contextual help and a ten-parameter limit.
- Add saved-key connection checks, date/result-filtered reports, masked CSV export and accessible confirmation dialogs.
- Keep server-managed API keys read-only and prevent copying them into database settings.
- Verify settings saves, hidden-field validation, previews, mobile layouts and standalone/combined operation in a disposable WordPress/WooCommerce site.

## 1.2.1 — 2026-12-05

- Publish the maintenance release through the tested local publisher without GitHub Actions.
- Include release automation and local publishing documentation in the source repository.
- Provide a stable update from 1.2.0 for testing the native WordPress Update now flow. Login, SMS settings and delivery behavior are unchanged.

## 1.2.0 — 2026-12-05

- Add native WordPress update notices, version details and installable packages from stable GitHub releases.
- Cache release metadata, validate version/requirements and repository asset URLs, and support manual Check again.
- Generate release manifests and document the one-time updater installation and future publishing process.

## 1.1.0 — 2026-12-05

- Validate settings completely before changing the shared API key; preserve the exact previous settings on failure.
- Normalize and deduplicate recipients after extension filters; skip context construction for disabled statuses.
- Reject malformed template parameters, expire stale queued jobs and retain at-most-once worker claims.
- Bound provider responses and disable credential-bearing redirects.
- Add server-managed API key configuration, network-aware uninstall, regression tests, CI and installable ZIP builds.

## 1.0.0

- Original supplied release.
