=== KiriminAja Official ===
Contributors: kiriminaja
Donate link: https://developer.kiriminaja.com/kopi
Tags: shipping, woocommerce, kiriminaja, ecommerce, cod
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.3.0
Stable tag: 3.0.27
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
WC requires at least: 11.0.0
WC tested up to: 11.4.1
Requires Plugins: woocommerce

WooCommerce shipping integration for KiriminAja rates, pickup requests, waybill printing, COD, Non-COD, QRIS, KA Credit, and TOP merchant workflows.

== Description ==

Manage WooCommerce shipping with KiriminAja Official. The plugin helps online stores show real-time shipping rates at checkout, create shipment transactions, request pickups, print waybills, receive shipment status updates, and manage shipment payment workflows from the WordPress dashboard.

KiriminAja Official is built for Indonesian WooCommerce merchants who want to manage COD and Non-COD shipments without switching between multiple dashboards. It supports daily operations from checkout to pickup, payment, waybill printing, and tracking.

== What Makes This Plugin Different? ==

This plugin does more than display shipping rates at checkout. KiriminAja Official also supports post-order operations such as pickup requests, pickup payment handling, waybill printing, and shipment status synchronization.

For TOP merchants, the plugin follows the KiriminAja account property and processes pickups with the TOP payment flow without showing a QRIS payment modal. For Non-TOP merchants, Non-COD pickup payment can use QRIS or KA Credit depending on account configuration.

== Who Is This Plugin For? ==

KiriminAja Official is suitable for WooCommerce store owners who:

* Want automatic shipping rates from multiple courier services at checkout.
* Manage COD and Non-COD shipments from WordPress.
* Need pickup requests and waybill printing from the admin dashboard.
* Use QRIS, KA Credit, or TOP payment workflows for shipment payments.
* Want shipment status updates through KiriminAja webhooks.
* Need a tracking page for customers.

With KiriminAja, WooCommerce shipping operations can be more centralized, easier to monitor, and faster for the operations team.

== Key Features ==

* Real-time shipping rates at WooCommerce checkout.
* KiriminAja courier options based on account, origin, destination, and service availability.
* COD and Non-COD shipment support.
* Pickup requests from the KiriminAja transaction page in WordPress.
* QRIS pickup payment for eligible Non-TOP merchants.
* KA Credit pickup payment when the account has PIN enabled and sufficient balance.
* TOP merchants are automatically processed through the TOP workflow without QRIS scanning.
* Single and bulk waybill printing.
* Shipment status updates through KiriminAja webhooks.
* Tracking page support through shortcode.
* Origin address, active courier, callback URL, insurance, and tracking page settings.
* Region coverage and courier list cache for better admin performance.

== Optional Google Maps Integration ==

Google Maps is optional and disabled unless the merchant saves their own browser API key in KiriminAja Settings > Technical > Google Maps Integrations. Without a key, maps continue using the bundled Leaflet library and OpenStreetMap.

When enabled, map pages load the Maps JavaScript API from https://maps.googleapis.com and display Google's map imagery instead of loading Leaflet. Requests send the public browser API key and normal browser/network information (such as IP address and HTTP referrer); displayed coordinates and map interactions are processed by Google. No Google Directions or Places API is used. Google Cloud billing and usage limits belong to the merchant.

Restrict the key to the website's HTTP referrers and to Maps JavaScript API. The settings display is masked, but browser keys are visible to visitors when maps load. Removing the key restores OpenStreetMap. Loading or authorization failures do not silently fall back to another provider.

Google Maps terms: https://cloud.google.com/maps-platform/terms
Google privacy policy: https://policies.google.com/privacy

== Supported Couriers and Services ==

Courier and service availability depends on the merchant account, origin address, destination address, package details, and active KiriminAja services. Commonly available couriers include:

* JNE - REG, YES, OKE, Trucking/JTR depending on area availability.
* SiCepat - Regular, BEST, Gokil/Cargo depending on area availability.
* SAP Express - Regular, One Day, Same Day, Cargo depending on area availability.
* Lion Parcel - Regpack, Jagopack, and other available services.
* AnterAja - Regular, Same Day, Next Day depending on area availability.
* Ninja Xpress - Standard and other available services.
* ID Express - Regular and other available services.
* J&T Express - EZ/Regular and other available services.
* TIKI - REG, ONS, ECO, and other available services.
* POS Indonesia - regular and cargo services depending on area availability.
* Wahana - regular services depending on area availability.
* J&T Cargo - cargo services depending on area availability.
* SPX Express (Shopee) - regular and cargo services depending on area availability.
* Paxel - regular and cargo services depending on area availability.
* Sentral Cargo - cargo services depending on area availability.
* NCS Courier - regular and cargo services depending on area availability.
* RPX - regular and cargo services depending on area availability.

The actual courier list may change depending on KiriminAja service availability and merchant account configuration. Active couriers can be managed from the plugin settings.

== Shipment Payment Workflows ==

KiriminAja Official supports several pickup payment workflows:

* QRIS for eligible Non-TOP merchants with Non-COD packages.
* KA Credit for merchants with PIN enabled and sufficient credit balance.
* TOP for merchants with TOP account property in KiriminAja.
* COD-only pickups do not require an additional pickup payment method.

== Installation ==

1. Download and activate the **KiriminAja Official** plugin.
2. Make sure WooCommerce is installed and active.
3. Open **KiriminAja > Settings** in WordPress Admin.
4. Connect your KiriminAja account using the setup key/API key from the KiriminAja dashboard.
5. Complete the store origin/pickup address.
6. Select couriers that should be available at checkout.
7. Make sure WooCommerce shipping zones support Indonesia and the KiriminAja shipping method is active.
8. Configure callback URL/webhook settings if needed.
9. Run a checkout test to confirm shipping rates and courier options appear correctly.

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =

Yes. This plugin is built for WooCommerce and requires WooCommerce to be active for checkout rates, shipment transactions, pickup requests, and payment workflows.

= Does this plugin support COD? =

Yes. COD shipments are supported based on KiriminAja service availability and merchant account configuration.

= Does this plugin support Non-COD shipments? =

Yes. Non-COD pickup payments can use QRIS or KA Credit depending on merchant account configuration.

= What is a TOP merchant? =

TOP is a merchant account property in KiriminAja. If the account uses TOP, pickup payment follows the TOP workflow and the plugin will not ask the merchant to scan QRIS.

= Why is a courier not showing at checkout? =

Courier visibility depends on origin, destination, package weight and dimensions, merchant account configuration, and service availability in that area.

= How do I show the tracking page? =

Create a WordPress page and add the KiriminAja tracking shortcode available from the plugin settings.

== Screenshots ==

1. KiriminAja account integration settings.
2. Origin settings and active courier configuration.
3. KiriminAja shipping rates at WooCommerce checkout.
4. Transaction page and pickup request workflow.
5. QRIS payment modal for eligible Non-COD pickup payments.
6. Waybill printing and pickup detail page.
7. Technical page for cache and support tools.

== Changelog ==
= 3.0.27 =
- ci(release): let GitHub Actions prepare and commit releases (#354)
- fix(instant): support courier_pickup and driver_not_found callbacks (#355)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.26...v3.0.27

= 3.0.26 =
- fix(express): send Content-Length when canceling a shipment (#351)
- fix(logs): make API, database and checkout failures visible (#352)
- fix(account): require a connected account before using plugin pages (#353)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.25...v3.0.26

= 3.0.25 =
- feat(admin): redesign the plugin admin UI, onboarding and warehouses (#340)
- fix(checkout): coexist with external shipping plugins and share the delivery pin (#342)
- fix: harden cancellation sync, migrations and CI for PHP 8.3 and WP 7.0 (#344)
- refactor: adopt PHP 8.3 enums, typed constants and readonly dependencies (#345)
- fix: store the canceled status and call the carrier once for deficit COD orders (#346)
- perf(admin): load the admin pages faster (#347)
- fix(admin): recover from failed page styles and defer Leaflet in onboarding (#348)
- feat(admin): add the Home page with statistics and KA Credit (#349)
- fix(instant): show GrabExpress at checkout and default Transactions to Instant (#350)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.24...v3.0.25

= 3.0.24 =
- chore: require WordPress 7.0 or newer (#336)
- chore: require PHP 8.3 or newer (#337)
- fix: revalidate merchant profiles and require reconnect on failure (#338)
- fix: WooCommerce 11 compatibility and remove deployment workflows (#339)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.23...v3.0.24

= 3.0.23 =
- fix: Instant payment response handling and SDK diagnostics (#335)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.22...v3.0.23

= 3.0.22 =
- chore: consolidate agent instructions into AGENTS.md (#332)
- fix(settings): restore account pairing and upgrade SDK to 2.1.9 (#334)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.21...v3.0.22

= 3.0.21 =
- fix(payment): cancelled pickup payments remaining awaiting payment (#330)
- fix(pickup): backdated pickup schedules and inconsistent timezone validation (#331)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.20...v3.0.21

= 3.0.20 =
- feat(store-config): allow shorter Instant sender names (#329)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.19...v3.0.20

= 3.0.19 =
- fix(instant): delivery origin address validation (#328)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.18...v3.0.19

= 3.0.18 =
- fix(instant): truncate instant pickup address notes to 64 characters (#326)
- fix(address): show readable province names for instant destinations (#327)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.17...v3.0.18

= 3.0.17 =
- fix(pickup): normalize phone numbers in API payloads (#324)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.16...v3.0.17

= 3.0.16 =
- fix(checkout): FunnelKit forced billing checkout compatibility (#322)
- fix(instant): include admin fee in credit processing total (#323)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.15...v3.0.16

= 3.0.15 =
- perf: speed up settings loading (#316)
- perf: speed up onboarding loading (#317)
- perf: reduce frontend bundle overhead with cn and lite variants (#318)
- fix(checkout): allow place order without map pin (#319)
- fix: harden upstream failure handling (#320)
- refactor(dev): replace composer with phast engine (#321)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.14...v3.0.15

= 3.0.14 =
- fix(cart): show read-only shipping summary without address selectors (#314)
- fix(checkout): apply currency rounding consistently when saving Express shipments (#315)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.13...v3.0.14

= 3.0.13 =
- fix(checkout): respect WooCommerce precision in final quote validation (#313)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.12...v3.0.13

= 3.0.12 =
- perf: enhance client and server performance improvements (#306)
- fix(checkout): match address selectors to native theme fields (#309)
- fix(checkout): align shipping summary with theme totals layout (#310)
- feat(logs): include environment and directory metadata in bounded exports (#311)
- feat(logs): compact header and export five days without size cap (#312)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.11...v3.0.12

= 3.0.11 =
- fix(checkout): retain saved pins during partial checkout refreshes (#308)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.10...v3.0.11

= 3.0.10 =
- fix(checkout): unblock verified Express checkout without legacy token (#307)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.9...v3.0.10

= 3.0.9 =
- fix(funnelkit): support minimalist address fields and final checkout (#304)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.8...v3.0.9

= 3.0.8 =
- chore(php): raise minimum to PHP 8.2.35 (#299)
- fix(classic): restore Instant shipping rates and custom selection (#302)
- fix(funnelkit): enable full-compability on external funnel plugin (#303)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.6...v3.0.8

= 3.0.6 =
- fix(maps): render immediately with contextual initial location (#298)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.5...v3.0.6

= 3.0.5 =
- fix: complete recent log downloads and keep buyer maps available (#297)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.4...v3.0.5

= 3.0.4 =
- fix(express): send actual order item quantity for pickup (#295)
- fix(checkout): reject malformed phone numbers (#296)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.3...v3.0.4

= 3.0.3 =
- fix(checkout): prevent duplicate classic destination payload (#294)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.2...v3.0.3

= 3.0.2 =
- fix(hotfix): preserve classic subdistrict data and fix maps integration guide (#293)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.1...v3.0.2

= 3.0.1 =
- fix(hotfix): restore SDK utility fetches and courier cache refresh (#292)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v3.0.0...v3.0.1

= 3.0.0 =
- chore(v3.0.0): new engine and instant delivery feature (#273)
- feat(ux): onboarding address consistency (#291)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v2.4.6...v3.0.0

= 2.4.6 =
- fix(payments): reconcile QRIS webhook payment status (#290)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v2.4.5...v2.4.6

= 2.4.5 =
- fix(migration): prevent redundant status ALTER TABLE on every request (#289)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v2.4.4...v2.4.5

= 2.4.4 =
- fix(checkout): preserve logistics session during shipping overrides (#288)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v2.4.3...v2.4.4

= 2.4.3 =
- fix: restrict domestic shipping and unify release changelogs (#284)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v2.4.2...v2.4.3

= 2.4.2 =
Full Changelog: https://github.com/kiriminaja/wordpress/compare/v2.4.1...v2.4.2

= 2.4.1 =
- fix(checkout): preserve address fields for non-ID countries (#280)
- feat(couriers): manage services in onboarding and settings (#281)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v2.4.0...v2.4.1

= 2.4.0 =
- feat(shipping): allow seller to ship from different location (#264)

Full Changelog: https://github.com/kiriminaja/wordpress/compare/v2.3.11...v2.4.0

= 2.3.11 =
- Add Choices.js library
- Replace Select2/selectWoo with bundled Choices.js in the onboarding
- Render district results above map

= 2.3.10 =
- Harden subdistrict search

= 2.3.9 =
- Require API credentials before marking account connected and reset

= 2.3.8 =
- Split WordPress user agent headers

= 2.3.7 =
- Translate KA Credit unavailable message
- Temporarily disable KA Credit

= 2.3.6 =
- Keep district errors on shipping address

= 2.3.5 =
- Build the remember-PIN text inside the footer modal renderer so it remains in scope, and apply explicit label styles for readable checkbox context.
- Do not send discount_percentage when the shipping discount amount is zero. This prevents no-discount pickup requests from being treated as discounted packages by the API.
- Map callback packages to their own pickup records and verify transaction and payment writes before acknowledging delivery. Return retryable HTTP errors for partial or failed processing while preserving idempotent and QRIS behavior.
- Retry failed callback updates (#261)
- Use current WooCommerce recipient data

= 2.3.4 =
- Add setup wizard
- Add the missing translators comment for the version notice, sanitize
- Cache WordPress.org plugin info for 2 hours and show release status
- Merge origin/main into PIN cache feature
- Add billing and shipping District fields to My Account address editing and converge account, classic checkout, and Blocks metadata. Keep billing and shipping values independent while clearing stale selections after postcode changes.
- Keep the last successful courier response during API failures and surface actionable admin errors. Clamp stale pagination so user-specific URLs cannot render false empty lists.
- Update bump version
- Update content for more agentic compability
- Cache credit pin temporarily
- Prefix template variables
- Add WordPress.org update notice (#257)
- Fully sync address both checkout and edit-address (logged in user) (#256)
- Handling account shipping and billing, with perf improvement (#255)
- Fully sync address both checkout and edit-address (logged in user)
- Handling account shipping and billing, with perf improvement
- Merge origin/main into account District fix
- Resolve Plugin Check findings
- Ci test not passed

= 2.3.3 =
- Inherit variant shipping data (#252)
- Inherit variant shipping data
- Compact classic shipping selectors (#251)
- Allow positive COD payout deficits

= 2.3.2 =
- Destination_zipcode payload not stored properly

= 2.3.1 =
- Cache KiriminAja shipping pricing
- Improve address length notice (#245)
- Improve address length notice
- Fix checkout lint findings

= 2.3.0 =
- Enhance courier selection on classic theme
- Retouch classic checkout
- Increase minimum version to v8.1
- Merge remote-tracking branch 'origin/main' into feat/ka-credit-payment
- Treat AWB assignment as the payment authority so delayed QRIS metadata cannot leave processed pickups unpaid or reopen Scan to Pay for TOP/paid pickups.
- # Conflicts:
- Add technical log download
- - Add isTopPaymentMethod() to SettingService that reads is_top from DB,
- Add ka credit payment
- Normalize classic district validation
- Enforce shipping address length to min 20
- Fix district not loaded
- Issues on form billing stability and other related to env based
- Cod payment method filtering
- Clarify about platform discount and merchant discount
- Auto-paid issue on non-cod
- Native total secitons
- Status handling on non-cod and cod
- Refresh COD courier eligibility
- Add resi print translator comments
- Send runtime versions in user agent
- Improve compliance
- Unit testing issue
- Force top pickup payments paid
- Log qris pickup payment state
- Add print resi error translations
- Mark top pickups as paid
- Keep qris pending until remote paid
- COD package accidentaly mentioned as non-cod package
- Enhance error handling and payment processing in shipping and transaction controllers
- Handling case webhook handler
- Hide payment options for top and cod
- Fixing test coverage
- Validate credit pin before pickup
- Prevent duplicate block fee rows


= 2.2.6 =
- Duplicated payment options section on classic woocommerce theme
- Avoid auto opening payment for cod pickups

= 2.2.5 =

* Improve checkout district handling and shipping method behavior.
* Add pickup payment handling for QRIS, KA Credit, and TOP merchant flows.
* Add technical tools for cache management.
* Improve webhook, print resi, and payment status synchronization.
* Improve Bahasa Indonesia translations and plugin validation coverage.

= 2.2.4 =

* Improve shipping discount support and checkout compatibility.
* Improve callback/webhook setup and region cache handling.
* Improve admin transaction management and tracking page behavior.

= 2.2.3 =

* Improve WooCommerce checkout integration and shipment processing.
* Add stability fixes for district selection and shipping rate display.

== Upgrade Notice ==

= 2.2.5 =

Recommended update for improved pickup payment handling, TOP merchant behavior, technical cache tools, and WooCommerce compatibility.
