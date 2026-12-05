[![Tenoweb](assets/brand/tenoweb-horizontal-brand-on-light.svg)](https://tenoweb.com/)

# پیامک سفارشات تنو

Queued SMS.ir order-status notifications for customers and store administrators, with Persian configuration UI.

Version **1.6.2** · GPL-2.0-or-later · PHP 7.4+ · WordPress 6.5+ · WooCommerce required.

## Install

Download the installable ZIP from this repository's Releases, then use **WordPress → Plugins → Add New → Upload Plugin**. Activate WooCommerce first. The two Tenoweb plugins work independently and can also share one SMS.ir API key.

Build locally with `python scripts/build.py`; upload the generated ZIP from `dist/`. GitHub's automatic source ZIP includes development files and is not the recommended install package.

## Configuration

Open **پیامک سفارشات تنو**. Set SMS.ir credentials, administrator mobile numbers, and one rule per status/audience. Each rule uses an approved provider template ID and named parameters. Preview against a test order before enabling. The local sample text does not change the provider's approved template.

Supports registered custom statuses, initial status assignment, HPOS, legacy order storage, and status changes originating from classic or block checkout. Re-entering a status intentionally sends a new notification. Recipient filters are normalized and deduplicated per audience. `tenoweb_order_sms_recipients` customizes recipients; `tenoweb_order_sms_variables` extends the template context. Metadata expressions accept scalar values and block common secret/authentication keys. Values must be 1–25 Unicode characters.

Delivery uses WooCommerce Action Scheduler, falling back to WP-Cron. Configure reliable cron and monitor **WooCommerce → Status → Scheduled Actions**. Each job is claimed once; ambiguous network failures are not automatically retried because the provider may already have accepted and charged the message. An accepted API response is not a delivery receipt. Disabled rules cancel queued jobs. Jobs older than seven days are discarded. Deactivation cancels scheduled delivery; old payloads are cleaned after reactivation and are not automatically resent.

Logs retain the latest 200 masked events when enabled. Private order notes contain recipient phone numbers and delivery outcomes; they follow WooCommerce's order retention policies. Pending jobs contain the phone and rendered template values. Successful processing removes the payload; daily cleanup removes jobs and claims older than seven days. Uninstall removes settings, plugin logs and queued payloads, and preserves orders and their notes.

## Credentials and privacy

Set the shared API key in either plugin's settings, or define `TENOWEB_SMS_API_KEY` in server-managed `wp-config.php`. The constant takes precedence over database settings. Never commit the real value. Clearing the database key affects both plugins; it does not override the constant.

SMS.ir receives the destination phone and configured template parameters over HTTPS. This requires an SMS.ir account, credit, an API key and approved verification templates. Review [SMS.ir](https://sms.ir/) terms and privacy practices and disclose this service in the site's privacy policy. Requests disable HTTP redirects to avoid forwarding credentials and bound response size to 64 KiB. No analytics or telemetry are sent by this plugin.

Uninstall removes the shared key only when the companion plugin has no stored settings. Site-specific options are cleaned across multisite; customer accounts are preserved. Multisite/network deployment still requires staging validation.

## Validation and support scope

Fast PHP/JavaScript regression tests and PHP syntax checks are included; run `php scripts/test.php`. CI runs the regression suite on PHP 7.4, 8.1, 8.3, 8.4 and 8.5. Local validation used PHP 8.3.33, WordPress 7.1.5 and WooCommerce 11.3.1 with the SQLite integration test backend. Real MySQL/MariaDB, persistent object caches, multisite, themes, payment gateways and live SMS delivery require staging acceptance testing. PHP 7.4 is a syntax compatibility floor, not a recommendation to deploy an unsupported runtime.

This release targets Persian-language stores using Iranian `09xxxxxxxxx` numbers and SMS.ir. It is not a multi-provider or international-number plugin. See [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).

## Native WordPress updates

Install **1.2.0 once manually** over your existing version. Keep the plugin active. Subsequent stable GitHub releases appear in **Plugins → Installed Plugins** with WordPress's normal **Update now** button and **View version details** dialog. WordPress's optional automatic-update setting remains under the administrator's control; the plugin never turns it on itself.

WordPress checks on its usual update schedule. Release metadata is cached for six hours (failed requests for 15 minutes). To check immediately, use **Dashboard → Updates → Check again**. An inactive plugin cannot run its embedded GitHub updater. No GitHub token or additional updater plugin is required. The site must reach api.github.com, github.com and GitHub's release download hosts; shared hosting may hit GitHub's anonymous API rate limit. Existing installs before 1.2.0 cannot discover this first updater release automatically.

The public GitHub service receives the server IP and repository/asset requests for update discovery and downloads. SMS credentials, phone numbers and site/customer data are not included. Release notes are escaped, and packages are accepted only from this plugin's own release assets. See [WordPress's update hook](https://developer.wordpress.org/reference/hooks/update_plugins_hostname/).

### Publishing the next update (automated)

1. Increase the plugin header version and `readme.txt` stable tag, then add a matching `CHANGELOG.md` entry. Update requirements and documentation as needed.
2. Commit and push those changes to `main`.
3. Tag that commit and push the tag. For example, for the next patch release:

```sh
git tag -a v1.3.0 -m "Release 1.3.0"
git push origin v1.3.0
```

The **Publish release** workflow checks the versions, runs all PHP/JavaScript tests across PHP 7.4, 8.1, 8.3, 8.4 and 8.5, builds the ZIP/update manifest/checksums, uploads them to a draft, verifies the uploads, then publishes the release. WordPress sites with the updater can then discover it. You do not create the release or upload assets manually, and no personal access token or extra secret is needed: the publishing job uses GitHub's built-in token with repository-content write permission.

Only stable `vMAJOR.MINOR.PATCH` tags are accepted. A failed test or mismatched version stops publication. The pipeline tests and publishes the same commit, checks the remote tag has not moved, and never overwrites a published version. Interrupted uploads stay in a draft; rerun the workflow to replace its generated draft assets and finish. You can also use **Actions → Publish release → Run workflow**, enter an existing tag, and optionally select **dry_run** to test without publishing. The selected tag must contain the release scripts; older tags created before this automation will not work.

To validate packaging locally without publishing, run `python scripts/release.py --tag vVERSION --prepare-only`. GitHub Actions must be enabled and the account billing lock reported during setup must be resolved. These workflows cannot execute while GitHub refuses to start jobs. Existing public releases and website update downloads are independent of that Actions restriction.

### Publishing without GitHub Actions

If hosted Actions are unavailable, publish directly from your computer. After updating the plugin version, readme stable tag and changelog, **commit your changes on `main`**. Then run this in the repository:

```powershell
py -3 scripts/publish_local.py --tag v1.3.0
```

On macOS/Linux use `python3` instead of `py -3`. Choose the actual new version; do not reuse an existing release. This one command validates the versions, lints PHP, runs the installed PHP/Node.js tests and Python release tests, creates an annotated tag, atomically pushes `main` and the tag, builds/verifies assets and publishes through the GitHub API. It does not need an Actions runner. It tests your locally installed PHP version rather than the hosted PHP matrix, and records that distinction in the release notes.

Requirements: Python 3, PHP, Node.js, Git, and write access to this repository. Authentication uses `GH_TOKEN`/`GITHUB_TOKEN` if supplied, otherwise an existing GitHub CLI login or Git Credential Manager entry. Tokens are never written to files or printed by the publisher. Origin must point to this repository, and the working tree must be clean. Ordinary GitHub repository/release access must remain available; this method does not remove a billing lock or override repository access restrictions.

Local tags include `Tenoweb-Publisher: local`. The hosted release workflow skips automatic publication for these tags to avoid two publishers racing. Retry the same local command if an upload is interrupted; it can finish its unpublished draft and will never overwrite a public release. You can explicitly use a manual Actions dispatch if you later choose to complete a local tag on a hosted runner.

To validate without signing in, pushing, tagging or publishing:

```powershell
py -3 scripts/publish_local.py --tag v1.3.0 --dry-run
```

Use the version currently declared in the plugin for a dry run. Existing WordPress update discovery continues using the same public GitHub releases regardless of which publishing method created them.


## Admin dashboard (1.3.0)

Open **Tenoweb** in WordPress administration. Each plugin provides a standalone panel; activating both adds companion navigation under the same menu. These pages use their own scoped UI styles and local Vazirmatn font, while retaining WordPress capabilities, nonces and Settings API handling.

Save credentials before using **Check connection**. This checks SMS.ir account credit without sending an SMS. Keys supplied through `TENOWEB_SMS_API_KEY` are read-only in the dashboard. Saved keys are never placed back into the password field.

Activity reports show the last 200 retained events. Search, date and event/recipient filters affect the displayed rows; CSV exports all retained rows with masked numbers. Disabling logging deletes the retained report after confirmation. Dates use the WordPress site timezone and Gregorian calendar. Order acceptance is not a delivery receipt.

The mobile panel includes code-length preview and editable rate-limit presets. The order panel includes separate customer/team rules, parameter mapping, copy-from-customer, preview without sending, and a ten-parameter limit.


### Updating from 1.2.x or 1.3.0

Older updaters cleared their metadata cache after WordPress checked plugins. If Check again shows nothing, wait at least one minute on the Updates screen and click it again. If the update remains unavailable, upload the latest installable ZIP through Plugins → Add New → Upload Plugin and choose to replace the installed version. Do not delete the plugin first. Version 1.3.1 fixes the manual-check ordering for future updates. Host access to WordPress.org and GitHub is still required for online update discovery.

The plugin has its own teal dashboard, top-level menu, toolbar credit item and dashboard widget, even alongside ورود پیامکی تنو. Only the SMS.ir credential and cached balance are shared; rules and logs remain independent. Orders SMS requires WooCommerce.

## Setup wizard and portable settings

The first single-site activation of a fresh installation opens a lightweight setup wizard. Bulk/network activation does not force a redirect. Existing installations are not interrupted during an upgrade. Use **راه‌اندازی گام‌به‌گام** in the dashboard to run setup at any time. All steps read the current saved configuration; a saved API key is represented by its saved status, never displayed. Back/Next navigation does not save anything. **فعلاً رد کردن** discards unsaved edits after confirmation; final Save applies the normal settings validation. Reactivation does not restart a skipped/completed wizard.

Use **خروجی / ورود تنظیمات** to download a JSON file or import one from the same plugin. Exports omit API keys, users, logs, login-page IDs and logo attachment IDs. The destination's API key and local references are preserved. Order exports include configured team recipient numbers, so treat exported files as private configuration. Imports accept files up to 256 KiB, validate the schema and ranges, and show current/new values before confirmation. Missing top-level settings are retained; imported rule sets replace the applicable registered-status configuration. Custom order statuses must exist at the destination before importing. If settings change after preview, upload the file again instead of overwriting newer edits. Preview data expires after 15 minutes and is restricted to the current administrator. Download the current settings before importing; disabling logging retains the existing plugin behavior of deleting its stored logs.

## Screenshots

Captured in Persian WordPress (`fa_IR`, RTL) using local demonstration settings.

![قوانین پیامک سفارش‌ها](assets/media/screenshot-1.png)

![راه‌اندازی اتصال پیامکی](assets/media/screenshot-2.png)

![پنل تیره](assets/media/screenshot-3.png)

## Display modes

Use روشن / تیره / سیستم in the panel header. The browser remembers this display preference across both Teno panels; it does not change website settings.
