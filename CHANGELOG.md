# Changelog

## 1.x-dev

- Order routes accept the host site's own order reference format, not only 16 hex characters.
- Diagnostics now checks that the adapter's routes, tables and Shop capabilities are loaded, and the manifest declares its package capabilities.
- Moved to Capell Commerce as a premium package in the `commerce` bundle, because it requires the premium Shop package. Commercial migration: it was listed as free in Essentials (`foundation`); entitlements now follow the Commerce bundle.
- Added authenticated headless Shop carts, checkout, orders and hosted payment handoff.
