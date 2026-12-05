# Release validation â€” 1.1.0

## Completed locally

- PHP 8.3.33: syntax checks for every PHP file; isolated behavior regression tests; Node.js tests for admin forms, log filtering/pagination and OTP response handling where applicable.
- Disposable WordPress 7.1.5 / WooCommerce 11.3.1 with the WordPress SQLite integration backend: activation of both plugins, Options API persistence and OTP cleanup.
- HTTP OTP journey: bootstrap and session cookie, mocked SMS, registration/login, WordPress authentication cookie and rejection of a consumed code.
- Real WooCommerce status transitions under HPOS and legacy storage: one queued job, one provider call despite duplicate workers, payload removal and saved private order notes.
- Network uninstall regression: per-site settings removed, shared credentials retained for the companion and deleted when orphaned.

The provider was mocked; no real messages were sent or charged. Generated test accounts, database, HTTP capture and local server configuration are excluded from this repository and its release ZIP.

## Deployment acceptance checklist

- Back up and test on staging with your production PHP, MySQL/MariaDB, theme, object cache, payment gateway and reverse proxy.
- Use HTTPS; verify client IP handling and configure rate limits for shared-IP traffic.
- Configure SMS.ir credentials, approved templates and credit; validate one authorized test recipient.
- Verify cron/Action Scheduler, failure handling and retention.
- Check the documented account migration and classic-checkout scope of Mobile Login.
- Verify uninstall on a disposable copy before adopting network-wide deployment.

CI reports additional PHP versions; a compatibility floor does not imply a full WordPress/WooCommerce integration run on every supported version. No WordPress.org submission or marketplace certification is claimed.

## GitHub Actions status

The initial matrix run could not start: GitHub reported that the owner account is locked due to a billing issue. No remote PHP matrix result is claimed. Resolve the account billing lock and rerun the workflow. The local PHP 8.3 and integration results above passed.

## Native updater — 1.2.0

- Regression tests cover valid release metadata, caching, failed API calls, drafts/prereleases, incorrect asset URLs, malformed manifests, escaped release notes and manual cache refresh.
- On disposable WordPress 7.1.5 / WooCommerce 11.3.1, the native update transient detected a simulated older installed version. WordPress Plugin_Upgrader::bulk_upgrade (the Plugins-page AJAX path) installed the 1.2.0 ZIP, preserved settings and activation, and removed the update notice when current. GitHub responses/downloads were mocked for this prepublication test.

## Release automation

- Nine local Python tests validate preparation, stable-tag/version checks, changelog extraction, draft retries, upload checksums, moved-tag rejection, published-release protection and upload destination validation.
- Both workflow files passed actionlint 1.7.12. Local prepare-only builds generated the expected ZIP, update manifest and checksums.
- Tests use a fake GitHub client; no new public plugin version is created to test automation. Hosted execution remains subject to the GitHub account billing restriction described above.

## Local publishing without Actions

- Complete local dry runs passed for both plugins: PHP syntax, PHP/JavaScript behavior suites, 17 Python release/local-publisher tests and asset preparation.
- New tests cover no-mutation dry runs, failed-test blocking, tested-commit publication, dirty/changed source rejection, wrong remotes, published-version protection and credential handling.
- Both workflows passed actionlint after adding local-tag routing. Existing credentials were checked read-only and have write access to both repositories; no artificial plugin release was created for this validation.
- Local publishing uses the installed PHP runtime, not the hosted PHP matrix, and retains the same public release assets consumed by the WordPress updater.

## Persian interface and plugin media — 2026-12-05

- Test site and administrator locale: `fa_IR`; official WordPress 7.1.5 and WooCommerce 11.3.1 Persian language packs installed.
- Capture screenshots from the actual Persian RTL interface, not translated mockups. Screenshots use local demonstration data; SMS and email are intercepted.
- For subsequent UI releases, verify dashboards, setup wizard and customer forms at desktop, 768px and 390px widths in Persian WordPress. Keep plugin controls and numeric values readable in RTL.
- Packaged banner/icon dimensions and local screenshot metadata covered by updater regression tests.
- Plugin details remain available when the release service is unavailable; update download URLs still require validated release metadata.

- Refreshed UI: all settings sections checked in both display modes at 390/768/1440px; preference persistence across both plugins and system color-scheme changes verified in the browser.
- Login light/dark presets saved through the admin and dark styling verified on OTP/password/signup/recovery/expired reset routes.
