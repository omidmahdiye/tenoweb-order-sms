=== پیامک سفارشات تنو ===
Tags: woocommerce, sms, sms-ir, persian
Requires at least: 6.5
Requires PHP: 7.4
Stable tag: 1.6.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Queued SMS.ir order-status notifications for customers and store administrators, with Persian configuration UI.

== Description ==

Queued SMS.ir order-status notifications for customers and store administrators, with Persian configuration UI. Requires WooCommerce and an SMS.ir account with an approved template and credit.

The companion Tenoweb plugin is optional. Both share the SMS.ir API key stored in WordPress settings; TENOWEB_SMS_API_KEY in wp-config.php overrides it.

== Installation ==

1. Activate WooCommerce.
2. Upload the installable plugin ZIP through Plugins > Add New.
3. Configure the API key and approved SMS.ir template.
4. Validate on staging before enabling on a live store.

== External services ==

SMS.ir (https://sms.ir/) receives phone numbers and template parameters to send SMS messages. Both dashboards can query account credit with the connection-check button; the mobile plugin also displays cached credit. No request is sent until configured. Consult SMS.ir for service terms and privacy practices.

== Frequently Asked Questions ==

= Does this support international phone numbers? =
No. This version supports Iranian mobile numbers and Persian UI.

= Does it support Checkout Blocks? =
Order notifications react to WooCommerce order status changes and do not replace checkout UI.

== Upgrade Notice ==

= 1.1.0 =
Security and reliability update. Invalid settings no longer change shared credentials. Normalized recipients are deduplicated and expired jobs do not send.

== Screenshots ==

1. قوانین پیامک سفارش‌ها
2. راه‌اندازی اتصال پیامکی
3. پنل در حالت تیره

== Changelog ==

= 1.6.2 =
* Fix filled button hover/pressed contrast and disabled states in light and dark mode.
* Introduce keyboard-accessible dropdowns and a Jalali log calendar with English digits, preserving native form values and ISO filtering.
* Refine product accents, navigation, notices, saved-key management, help accordions and settings transfer.
* Add short interaction animations with reduced-motion support and responsive browser regression coverage.
* Add validated recipient chips and a compact rule editor with a separate preview; rename the toolbar credit label.

= 1.6.1 =
* Make the independent order SMS dashboard more compact with larger, more readable labels and controls.
* Show collapsed order status rules in two desktop columns; expanded rules retain full-width editing and mobile layouts remain single-column.
* Refresh bundled light/dark dashboard screenshots. Preserve existing SMS rules, credentials and update behavior.

= 1.6.0 =
* Persian plugin name, refreshed admin interface with light/dark/system display modes, and local plugin banners, icons and screenshots.


= 1.5.2 =
* Simplify Persian dashboard labels and remove redundant promotional text.

= 1.5.1 =
* Official Tenoweb logo and tenoweb.com branding links across dashboards and setup.
* Plugin information points to Tenoweb; GitHub remains the update source.

= 1.5.0 =
* Add a lightweight first-activation setup wizard with Skip, repeat setup from the dashboard, current-setting prefills and save-only-at-finish behavior.
* Add validated JSON settings export/import with credential/local-reference exclusion, preview confirmation, stale-preview rejection, per-user expiring previews, nonce and capability checks.
* Reuse the existing order rule editor and validation in setup, preserving current recipients and rules.

= 1.4.0 =
* Separate پیامک سفارشات تنو top-level menu, teal dashboard, toolbar item and credit widget.
* Independent admin assets and navigation alongside ورود پیامکی تنو.

= 1.3.2 =
* Use English digits consistently in dashboard counters, pagination, credit, previews, help text and validation messages.
* Keep accepting Persian and Arabic digits in phone numbers, OTP entry and supported searches.

= 1.3.1 =
* Fix Check again: invalidate release metadata before WordPress checks plugins, and reset its recent-check throttle without removing other plugin results.

= 1.3.0 =
* Custom Persian RTL dashboard with scoped styles, bundled Vazirmatn typography and responsive navigation.
* Independent Tenoweb menu or shared navigation when both companion plugins are active.
* Saved-key connection check, protected credential controls and accessible confirmation dialogs.
* Searchable, date-filtered activity reports with masked CSV export.
* Clear save/discard feedback, contextual help and improved configuration workflows.
* Server-managed API keys no longer copied into the database during settings saves.

= 1.2.1 =
* Maintenance release published through the tested local release process.
* Supports testing the native WordPress upgrade from 1.2.0.

= 1.2.0 =
* Native WordPress updates and release details from public GitHub releases.

= 1.1.0 =
* Hardened request and settings validation, SMS transport and cleanup.
* Added regression tests, CI, public documentation and reproducible release packaging.

= 1.0.0 =
* Initial version.

== Updates ==

Upload version 1.2.0 once to enable update discovery. Keep the plugin active. Future stable GitHub releases appear in Plugins and Dashboard > Updates. GitHub receives the server IP and public repository requests, with no SMS credentials or customer data. Metadata is cached for six hours; Dashboard > Updates > Check again clears that cache. Publishing source commits alone does not publish an update.

== Bundled font ==

Vazirmatn v33.003 by Saber Rastikerdar and contributors, distributed under the SIL Open Font License 1.1. License: assets/fonts/OFL.txt. Font is served locally, without third-party font requests.
