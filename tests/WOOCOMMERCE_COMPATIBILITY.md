# WooCommerce 11 compatibility audit

Audit date: 2026-12-21. Declared minimum: 11.0.0; declared tested-up-to: 11.4.1.

## Evidence and scope

- Release index: https://developer.woocommerce.com/changelog/
- Patch advisory: https://developer.woocommerce.com/2026/12/17/woocommerce-11-4-1/
- Release advisory: https://developer.woocommerce.com/2026/12/17/woocommerce-11-4-release-notes/
- Developer advisory: https://developer.woocommerce.com/2026/12/01/woocommerce-11-4-pre-release/
- Previous developer advisory: https://developer.woocommerce.com/2026/10/26/woocommerce-11-3-pre-release/
- Historical 11.0–11.3 changelog: https://raw.githubusercontent.com/woocommerce/woocommerce/11.4.1/changelog.txt
- Patch changelog: https://raw.githubusercontent.com/woocommerce/woocommerce/11.4.1/plugins/woocommerce/readme.txt
- Shipped source: https://downloads.wordpress.org/plugin/woocommerce.11.4.1.zip
  - Downloaded archive SHA-256: `6070f03b539574e8f74e1fecbe46f310f8319bdc5b75e67f2c080c1f0834b478`.

The patch fixes an upstream order-edit regression involving non-text line-item metadata. The upstream historical changelog at this tag ends at 11.3.1; 11.4 advisories and the shipped patch readme were reviewed separately. These sources are not substitutes for installed-store testing.

## Changes made after comparing shipped source

- Active classic cart and order-review overrides validate `WC_Product` before dereferencing filtered products.
- Both use the WC 11.2 variation display-name helper when available, with a method-existence fallback for WC 11.0. The resolved name is supplied to metadata formatting to avoid duplicated variation attributes.
- Cart backorder notifications supply the cart item and key introduced in WC 11.3.
- Order review emits `woocommerce_checkout_after_cart_item_meta`, introduced in WC 11.4.
- Additional checkout fields register at `woocommerce_init`, rather than the earlier Blocks bootstrap. Store API registrations catch up when Blocks loaded before the service, and are idempotent per controller instance.
- Legacy Blocks extension-update fallback uses the shipped cart-store action `applyExtensionCartUpdate`, rather than the public-wrapper name `extensionCartUpdate` on that store.
- Existing isolated fixtures now provide the WordPress lifecycle and WC product type contracts used by production code.

Template version comments were not blindly increased: the overrides retain intentional markup and shipping-discount differences and are not byte-identical upstream copies.

## Other inspected contracts

The shipped WC 11.4.1 source still provides the order-preview constructor and `get_order_preview_template()`. Its current implementation does not require the list table's injected page controller for that method, but this remains an internal API dependency.

Blocks integration interface methods, integration registration hooks, endpoint schema identifiers, Store API extension callback argument counts, and native buyer adapter selector/action names were compared with the shipped PHP and compiled assets. No incompatible primary native adapter contract was identified by this static comparison.

## Executed verification

Fresh runs, not reused cache results:

- `make zip`: succeeded after production changes; package/source parity was subsequently covered by the PHP suite.
- `KIRIOF_TEST_FORCE=1 bun run test:buyer`: 522 passed, 0 failed; 4,267 expectations; accompanying selected-file lint had no errors or warnings.
- ParaTest with `--filter CheckoutLayoutRecoveryRuntimeTest`, official WordPress HTML API source and the actual WC 11.4.1 `src/Blocks/BlockTypes/Checkout.php`: 4 tests, 124 assertions passed.
- Full `make test-force` with those official parser/renderer environment paths: 1,715 tests, 22,130 assertions passed, no skipped tests.

The official renderer tests execute the shipped renderer in an isolated fixture; they do not boot a complete WordPress/WooCommerce installation. The new lifecycle and template regressions execute real plugin code with boundary doubles. The WC 11.0 naming fallback is tested by a legacy-shaped double, not an installed WC 11.0 store.

## Remaining verification before production sign-off

No local WordPress server was started and no real payment or carrier booking was performed. A complete compatibility claim still requires staging runs on WC 11.0.0 and 11.4.1, including:

- Classic and Blocks guest/logged-in checkout, variable products, district/pin updates, shipping rate selection, insurance and COD/non-COD validation.
- Order creation and payment retries, shipping discounts, pickup/booking and callback handling with controlled service responses.
- HPOS enabled without legacy synchronization, and legacy storage, including tracking and admin previews.
- Third-party themes/payment extensions and no-rate/unavailable destination feedback.

Existing audit risks not fixed as unproven WC11 regressions: the tracking repository joins legacy order posts and analytics rows; some order metadata paths use postmeta; custom shipping markup does not preserve all core no-rate message branches; additional-field `address_type` is not itself enforced as shipping-only by the inspected WC registration implementation. These require separate behavior reproductions and should not be treated as validated by passing fixture tests.
