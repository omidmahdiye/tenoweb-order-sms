# Contributing

Open an issue describing the problem and expected behavior before proposing a large change. Keep patches focused and include a regression test for behavior changes. Never include a live API key, production database, or customer data.

Run `php scripts/test.php` (PHP and Node.js required), lint PHP files, and build with `python scripts/build.py`. The fast tests use isolated WordPress stubs and mocked HTTP; they do not prove compatibility with every store configuration.

For integration testing, use a disposable WordPress site with WooCommerce, test both HPOS and legacy order storage, and intercept SMS.ir HTTP requests with `pre_http_request`. Check plugin activation, settings permissions, deactivation/reactivation, uninstall, and frontend behavior. Test real SMS delivery only with an authorized account and test recipient.

PHP 7.4 syntax remains the minimum; prefer actively supported PHP versions for deployments. Preserve existing option names and hooks or document migrations.

Release automation tests: `python -m unittest discover -s tests -p "test_*.py" -v`. Validate packaging with `python scripts/release.py --tag vVERSION --prepare-only`. Push a matching stable version tag to start the automated release workflow; see README for prerequisites and retries.

Local publishing without Actions: `python scripts/publish_local.py --tag vVERSION`. See README for the required clean main branch, credentials and dry-run mode.
