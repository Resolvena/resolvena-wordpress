# Changelog

All notable changes to the Resolvena WordPress plugin. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [Semantic Versioning](https://semver.org).

## [Unreleased]

### Changed

- Signed-in users are introduced with a server-signed HS256 JWT (`data-user-token`) when the identity secret is set. The token carries `sub`, `iat`, `exp` and optional `name`, `email`, `phone`, `plan` and `attributes`. Default lifetime is one hour, capped at 24 hours. The secret stays in WordPress and never reaches the browser.
- The legacy HMAC of the user id (`Resolvena_Identity::sign()`) is still computed and sent as `data-user.hash`, so older loaders keep working. Without a secret the plugin still emits unsigned `data-user`.
- `resolvena_user` may now supply `phone` and a flat `attributes` map. WooCommerce fills `phone` from the customer's billing phone when the filter has not already set one.

## [0.1.1] — 2026-12-19

### Fixed

- Array alignment in the WooCommerce store-failure redirect, so `composer lint` (phpcs) passes. No change to how the messenger or connection works.
- `readme.txt` Tested up to WordPress 7.2, matching the current WordPress.org version Plugin Check requires.

## [0.1.0] — 2026-09-12

### Added

- The messenger on every public page, loaded `async` from Resolvena, with the site's language, the chosen colours and corner.
- One-button connection: _Settings → Resolvena → Connect to resolvena_. Resolvena posts the workspace key and identity secret to `POST /wp-json/resolvena/v1/connect`, guarded by a one-time state; nothing is copied by hand. The key and secret can still be pasted under _Advanced_, or pinned with `RESOLVENA_KEY` / `RESOLVENA_IDENTITY_SECRET` / `RESOLVENA_ORIGIN` in `wp-config.php`.
- Signed-in users introduced with proof: the server signs the user's id with the workspace secret. `resolvena_user` can rewrite or veto what is sent, `resolvena_should_load` keeps the messenger off a page, `resolvena_tag_attributes` edits the tag.
- WooCommerce: the customer's checkout name on the tag, HPOS compatibility declared, and _Connect the store_ through WooCommerce's own `wc-auth` screen with a short-lived, site-bound token that Resolvena verifies before storing the keys.
- `GET /wp-json/resolvena/v1/status` for resolvena's install check.
- Persian translation of the settings screen.

[Unreleased]: https://github.com/Resolvena/resolvena-wordpress/compare/v0.1.1...HEAD
[0.1.1]: https://github.com/Resolvena/resolvena-wordpress/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/Resolvena/resolvena-wordpress/releases/tag/v0.1.0
