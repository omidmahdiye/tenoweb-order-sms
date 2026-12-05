# Changelog

## 1.1.0 — 2026-12-05

- Validate settings completely before changing the shared API key; preserve the exact previous settings on failure.
- Normalize and deduplicate recipients after extension filters; skip context construction for disabled statuses.
- Reject malformed template parameters, expire stale queued jobs and retain at-most-once worker claims.
- Bound provider responses and disable credential-bearing redirects.
- Add server-managed API key configuration, network-aware uninstall, regression tests, CI and installable ZIP builds.

## 1.0.0

- Original supplied release.
