=== Nexbrin Catalog Doctor for WooCommerce ===
Contributors: muhammadfaizanhaidar, nexbrin
Tags: woocommerce, product feed, diagnostics, catalog, shopping feed
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.0
Stable tag: 0.2.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A free WooCommerce integration and catalog diagnostic tool with optional cloud-powered features.

== Description ==

Catalog Doctor helps WooCommerce merchants find product feed problems and improve catalog quality.

Install the plugin and run a **free local scan** immediately — no account required. You will see a catalog health score and real issues from your WooCommerce products.

This plugin is **not** a trial of a premium plugin. Local diagnostics keep working if you never connect, if you disconnect, or if a cloud subscription changes. Disconnecting stops cloud calls and leaves local scans available.

**Catalog Doctor** is an independent product. It is not affiliated with, endorsed by, or sponsored by WooCommerce or Automattic.

= What a local scan checks =

Local scans are read-only. They inspect your catalog in WordPress and do not send data until you explicitly connect.

* Missing or invalid prices, including unpriced variations
* Missing images, titles, descriptions, and short descriptions
* Missing SKUs, duplicate SKUs, GTINs, brands, and categories
* Unpublished or hidden products, invalid product URLs, and stock problems
* Incomplete variable products and variation attributes

= Optional Catalog Doctor Cloud =

When you connect to Catalog Doctor Cloud you also see a **Catalog Doctor** shopping-feed quality score next to the local **This store** score. Cloud may return suggested title or description edits. You preview the change, confirm it, and the plugin writes only those product fields when they match a suggestion Catalog Doctor already returned for this store.

Cloud features such as AI diagnosis, monitoring, and Google Merchant Center live in the cloud service. The plugin does not contain AI provider keys or proprietary prompts.

A cloud quota never disables local scans.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Catalog Doctor for WooCommerce.
3. Open **WooCommerce → Catalog Doctor**.
4. Run a free local scan.
5. Optionally connect Catalog Doctor Cloud after reading the privacy notice.

On WordPress multisite, activate **per site**. Settings, connection, and scan results are stored per site. There is no network dashboard.

== Frequently Asked Questions ==

= Do I need a Catalog Doctor account? =

No. Local diagnostics and the health score work without an account.

= What happens when I disconnect? =

The plugin stops talking to Catalog Doctor Cloud. Local scans, the local health score, and local issues remain. Cloud scores and suggested edits are no longer shown.

= Will the plugin stop working if I cancel a paid plan? =

No. Local features remain available. Cloud features follow your SaaS entitlements. A cloud quota never disables local scans.

= Does this plugin include AI? =

AI processing happens in the Catalog Doctor cloud service after you connect. The plugin does not contain AI provider keys or proprietary prompts.

= Can the plugin edit my products? =

Local scans are read-only. If you are connected and Catalog Doctor Cloud returned a suggested **name** or **description** edit, you can preview and apply that exact suggestion. The plugin does not modify orders, customers, or payments.

= Does it work with High-Performance Order Storage (HPOS)? =

Yes. Catalog scans use the WooCommerce product API, not orders.

= Does it work on WordPress multisite? =

Yes. Activate the plugin on each site that should run Catalog Doctor. Connection and scan data stay on that site.

== Screenshots ==

1. Nexbrin Catalog Doctor for WooCommerce active on the Plugins screen (requires WooCommerce).
2. Catalog Health after a free local scan, with This store score and Run Free Scan.
3. Issues list with severity filters and guidance for each finding.
4. Connection consent before any catalog data is sent to Catalog Doctor Cloud.
5. Pairing code used to connect the store to Catalog Doctor Cloud.
6. Connected account with plan label, Manage Account, and Disconnect.
7. Settings: API, app, Privacy Policy, and Terms URLs are read-only (environment or constants).
8. Optional Cloud Free invitation shown after a local scan, with Connect free and Not now.

== Changelog ==

= 0.2.8 =
* Renamed to Nexbrin Catalog Doctor for WooCommerce. WordPress.org slug and text domain are nexbrin-catalog-doctor-for-woocommerce.

= 0.2.7 =
* WordPress.org slug and text domain are `catalog-doctor-for-woocommerce` (folder name matches Plugin Check).

= 0.2.6 =
* Saving a product in WooCommerce updates that product in the last local scan (no full catalog rescan). Cloud findings still refresh on Sync.
* Author URI points to https://nexbrin.com. Tested up to WordPress 7.2.

= 0.2.5 =
* Applying a Catalog Doctor suggested edit removes that product from the cached cloud issue list immediately and after refresh, until the next catalog sync re-scores.

= 0.2.4 =
* External services documentation names Catalog Doctor Cloud / Nexbrin, lists production and staging hosts, and spells out consent, payloads, inbound HMAC jobs, and Terms / Privacy links for WordPress.org Guideline 7.

= 0.2.3 =
* Stale suggested edits show a clear error and block Confirm instead of a silent dialog. Sync again for a fresh suggestion.
* Local scans treat $0.00 prices and WooCommerce placeholder images as feed issues.
* Catalog Doctor and This store scores explain product scope; cloud score copy no longer claims an immediate update on apply.
* Settings labels the API and app URLs currently in use and warns if staging and production hosts are mixed.

= 0.2.2 =
* Suggested product edits apply only when they match a suggestion from the latest Catalog Doctor Cloud result. Plan checks stay in the Cloud.
* App, Privacy Policy, and Terms URLs are fixed by the plugin (not merchant-editable).
* External services documentation lists hosts, triggers, and payloads. Unminified admin JS ships in assets/src/.

= 0.2.1 =
* Production builds default to the live Catalog Doctor API. Staging is selected with CATALOG_DOCTOR_API_BASE_URL. Saved staging URLs are rewritten once on upgrade (not while WP_DEBUG keeps a debug staging URL).
* Local scans and catalog uploads run in the background and page through the catalog. Cloud sync resumes after a failed chunk and excludes draft/pending/private products by default.
* A finished cloud job can accept a new wake or manual sync. Status still cannot move backwards on the same job id.
* Local health scores scale with how much of the published catalog is affected. An empty catalog shows no products.
* Draft and private products are informational locally. Variable parents, grouped products, “Any” attributes, and disabled variations are no longer false positives. Variable products are checked for variation GTINs.

= 0.2.0 =
* Accept Catalog Doctor Cloud wakes for scheduled and portal scans, push the catalog, and store the analysis Catalog Doctor sends back.
* Manual Sync in wp-admin still starts the cloud refresh. The plugin does not poll Catalog Doctor for work.
* Pairing stores an encrypted callback secret used only to verify those inbound requests. Reconnect if a cloud wake cannot reach the store.
* Local scans stay available when a cloud scan fails or a cloud limit is reached.

= 0.1.2 =
* Packaging and release-hardening build for Catalog Doctor WordPress.org distribution.
* Local diagnostics, pairing connection, and optional cloud sync remain available without a license key.

= 0.1.0 =
* Local diagnostics, health score, and pairing-based Catalog Doctor Cloud connection.
* Optional skippable Cloud Free invitation after a local scan. Connection requires explicit consent.
* Dual scores when connected: Catalog Doctor (cloud) and This store (local).
* Preview and apply suggested product name or description edits that match a suggestion Catalog Doctor Cloud already returned for this store.

== Upgrade Notice ==

= 0.2.8 =
WordPress.org listing uses Nexbrin Catalog Doctor for WooCommerce (slug nexbrin-catalog-doctor-for-woocommerce).

= 0.2.7 =
WordPress.org package uses slug catalog-doctor-for-woocommerce. Local scans stay free.

= 0.2.6 =
Editing a product in WooCommerce refreshes that product in the local issue list. Sync still refreshes Catalog Doctor Cloud findings. Local scans stay free.

= 0.2.5 =
Applied suggested edits clear from the issue list right away. Sync again when you want Catalog Doctor to re-score. Local scans stay free.

= 0.2.4 =
External services documentation updated for WordPress.org. Local scans stay free and never phone home until you consent and connect.

= 0.2.3 =
Stale suggested edits show an error with a next step. Local scans flag zero prices and placeholder images. Local scans stay free.

= 0.2.2 =
Suggested edits require a matching Cloud result. Legal and app URLs are no longer editable in Settings. Local scans stay free.

= 0.2.1 =
Catalog scans page through large catalogs in the background. Reconnect if a saved connection cannot be read. Local scans stay available.

= 0.2.0 =
Scheduled Catalog Doctor scans are started by Catalog Doctor Cloud. The store must be reachable over HTTPS. Disconnect and connect again if cloud scans do not arrive. Local scans are unchanged.

= 0.1.0 =
First public release. Activate WooCommerce, then run a free local scan from WooCommerce → Catalog Doctor.

== External services ==

This plugin can optionally connect to **Catalog Doctor Cloud**, operated by Nexbrin. Local scans and local diagnostics work without an account and without contacting any external service.

When you explicitly consent and connect, the plugin sends HTTPS requests to Catalog Doctor Cloud hosts chosen from the site environment (or a constant override):

* Production API: https://api.catalogdoctorforwoocommerce.com
* Staging API (when `WP_ENVIRONMENT_TYPE` is `staging`, `local`, or `development`): https://staging-api.catalogdoctorforwoocommerce.com
* Production merchant app / pairing: https://app.catalogdoctorforwoocommerce.com
* Staging merchant app (same environment rule): https://staging-app.catalogdoctorforwoocommerce.com

Those hosts appear as read-only values under Settings. Merchants do not need to type them. No store data is sent until you check consent and choose Connect.

The service is used for:

* pairing this store to a Catalog Doctor Cloud account
* syncing product catalog fields for shopping-feed analysis
* AI diagnosis and suggested title/description edits (processed by Catalog Doctor Cloud; AI subprocessors are listed in the Privacy Policy)
* optional merchant-submitted feedback about Cloud findings
* account, entitlements, usage, monitoring, and advanced Cloud features when available to the account

Before pairing, the Connection screen lists the data that may be transmitted, links to the Privacy Policy and Terms of Service, and requires an unchecked consent box. Only after you check consent and choose Connect may the plugin record consent and start pairing.

Data sent, and when:

* **Connect (pairing create):** product id, store URL, store name, site UUID, and this store’s REST callback base URL. No catalog rows yet.
* **Pairing status poll:** receives a store token, optional callback secret, account email, store name, and plan label.
* **Catalog sync** (manual Sync, or after a signed Cloud wake while connected): store URL; chunk index / last-chunk flag; products with id, sku, name, description, short_description, price, sale_price, regular_price, currency, stock_status, stock_quantity, product_type, status, catalog_visibility, categories, attributes, variations, image_url, product_url, gtin, brand, and last_modified. Published products by default; draft/pending/private only if that Settings option is on.
* **Cloud job calls:** job type `cd_catalog_refresh`, trigger, idempotency key, site UUID, product counts, and error messages as applicable (`POST /api/v1/cloud/jobs`, data-ready, ack, fail, and job status GET).
* **Account / entitlements / usage:** `GET /api/v1/account`, `/account/entitlements`, `/account/usage` after you are connected.
* **Issues (fallback):** `GET /api/v1/issues` when the dashboard needs a live Cloud score.
* **Feedback:** only when you click Submit — product id `catalog-doctor-woocommerce`, site UUID, fingerprint / scan id, helpful flag, allow-listed reasons, and an optional short comment (no HTML; do not include personal information). Not the AI narrative text.
* **Disconnect:** `POST /api/v1/stores/disconnect` — revokes the store token.

Inbound calls (Catalog Doctor Cloud → this site over HTTPS, HMAC-signed, no cookies):

* **Collect** — `POST /wp-json/catalog-doctor/v1/cloud/jobs/collect` — job_id, site_uuid, product_id, type, trigger, idempotency_key; optional collect.mode. May prompt the plugin to push a catalog sync.
* **Results** — `POST /wp-json/catalog-doctor/v1/cloud/jobs/{job_id}/results` — job status, score/band/issues or error for display.

Cloud may return findings and suggested edits as display-only data until you preview and confirm an edit. Those responses are not remote executable code. The plugin does not automatically transmit the WordPress administrator email address on connect. It does not send passwords, payment credentials, card numbers, CVV, or unnecessary customer/order PII.

Cloud may offer a limited free service. Quotas and paid flags are enforced only on Cloud endpoints; they never disable local scans. The dismissible Cloud invitation after a local scan stores its 30-day dismissal only in your browser and does not contact Catalog Doctor Cloud.

Terms of Service: https://nexbrin.com/terms-of-service/

Privacy Policy: https://nexbrin.com/privacy-policy/

No store data is sent until you explicitly consent and connect.

== Source code ==

Unminified admin JavaScript is included in `assets/src/`. Built assets in `assets/build/` are produced with `@wordpress/scripts` (`npm install && npm run build`).
