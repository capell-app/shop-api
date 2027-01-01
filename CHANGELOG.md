# Changelog

## Unreleased

- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.

## 1.x-dev

- The two request limits of the API are the ones in the guide: one for each network address and one for each token.
- Order routes accept the host site's own order reference format, not only 16 hex characters.
- Diagnostics now checks that the adapter's routes, tables and Shop capabilities are loaded, and the manifest declares its package capabilities.
- Moved to Capell Commerce as a premium package in the `commerce` bundle, because it requires the premium Shop package. Commercial migration: it was listed as free in Essentials (`foundation`); entitlements now follow the Commerce bundle.
- Added authenticated headless Shop carts, checkout, orders and hosted payment handoff.
