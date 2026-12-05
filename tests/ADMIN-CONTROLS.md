# Admin controls browser regression

Run the existing PHP suite with `php scripts/test.php` first.

Serve the repository root over local HTTP, open `/tests/admin-controls.html` with Playwright CLI, then run:

```
playwright-cli run-code --filename tests/admin-controls.browser.js
```

This test uses the shipped CSS/JavaScript with no WordPress account or SMS provider. It checks keyboard selection, reset, disabled controls, native form values, Jalali leap-year/Nowruz dates, phone normalization/deduplication/removal, and light/dark popup bounds at 390, 768 and 1440 pixels.

Also verify on Persian WordPress: settings save/reload, saved and server-managed API keys, dynamically added order variables, log filtering/reset, wizard next/previous, import preview, and reduced-motion behavior. No release is published by these checks.
