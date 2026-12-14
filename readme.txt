=== Webkul Data Sync for Odoo and WooCommerce ===
Contributors: webkul
Requires at least: 6.0
Tested up to: 7.1
Stable tag: 1.0.0
Requires PHP: 7.4
Requires Plugins: woocommerce
WC requires at least: 7.0
WC tested up to: 11.3
Tags: odoo, woocommerce, odoo connector, erp, webkul
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Odoo Connector for WooCommerce: manually sync products, customers and orders with Odoo, with category mapping and background sync monitoring.

== Description ==

Webkul Data Sync for Odoo and WooCommerce is an Odoo Connector for WooCommerce that links your store with the Odoo database configured by the store administrator. Use this Odoo Integration for WooCommerce to import and export products, customers and orders, map categories and payment providers, and monitor every sync from your WordPress dashboard.

Lite is fully usable without the separate Advance Odoo Connector For WooCommerce add-on. It contains no locked premium previews or disabled upsell controls.

Get more features with [Advance Odoo Connector For WooCommerce](https://store.webkul.com/Woocommerce-Odoo-Connector.html).

== Features ==

= Synchronization =

* Manual product, customer and order import and export with background processing.
* Update mapped WooCommerce records from Odoo.
* Import staging screens with separate WooCommerce creation actions.

= Mapping and settings =

* Manual category mapping.
* Odoo eCommerce payment-provider mapping.
* Product field preferences, order settings and status mapping.

= Logs, monitoring and compatibility =

* Per-record activity logs.
* Sync monitoring, with job pause, resume and cancel controls.
* HPOS (High-Performance Order Storage) compatible.

= Requirements =

* WordPress 6.0 or later and PHP 7.4 or later.
* WooCommerce 7.0 or later.
* An Odoo server configured by the store administrator.

= Pro add-on =

The free plugin provides manual synchronization. The separate Pro add-on, [Advance Odoo Connector For WooCommerce](https://store.webkul.com/Woocommerce-Odoo-Connector.html), provides:

* Automation.
* Filters and exclusions.
* Category tools.
* Record linking.
* Signed inbound webhooks.

Pro is not required for free functionality.

= Order synchronization =

**Order import**

* Order imports fetch current Odoo addresses, currency, lines and totals before saving.
* Repeated imports update mapped lines.
* Unsupported or ambiguous tax mappings fail explicitly without reporting a successful import.
* Compound/grouped taxes and lot/serial inventory need reconciliation in Odoo.

**Order export**

* Order export uses exact exclusive sales tax matches. Ambiguous mappings must be corrected first.
* Confirmed Odoo order line removals are rejected to protect deliveries and invoices.
* Order export requires mapped products and an unambiguous matching-currency pricelist. Select a pricelist in Order Settings when more than one is available.
* Shipping and fee exports reuse service products identified by WKODOOCONN-SHIPPING and WKODOOCONN-FEE, creating them if absent. The Odoo account needs permission to create these service products.
* Tax and unit field names are detected for older and newer Odoo schemas.

= External services and data =

This plugin connects to the **Odoo server** configured by the store administrator. It does not provide or operate the Odoo hosting service.

* **What is sent:**
  * Selected product, customer, address, order and inventory data.
  * Credentials, sent only to the configured Odoo server.
* **Where it is sent:**
  * The Odoo server you configure in the connection settings.

Use HTTPS and review your Odoo hosting provider's privacy policy and terms before connecting.

= Data retention =

* Deactivation cancels pending connector work and retains settings, staging records and WooCommerce mappings.
* Diagnostic sync logs are retained for 30 days. The `wkodooconn_log_retention_days` filter changes this period.
* Uninstall preserves all plugin data, including settings, credentials, staging records, diagnostic logs and mapping metadata, for future reinstallation.
* WooCommerce products, customers and orders are also retained.

= Source and build =

Unminified JavaScript and SCSS are included in `src/`. To rebuild the assets, run `npm ci` followed by `npm run build`. This requires Node.js 22 and PHP/WP-CLI i18n. Developer documentation is in `docs/architecture.md` and `docs/hook-reference.md` in the repository. Repository access may require an authorized account. The installable package includes the sources required to rebuild its assets.

= Support =

For setup assistance or technical questions, [contact Webkul support](https://webkul.com/contacts/).

== Installation ==

1. Upload the `webkul-data-sync-for-odoo-and-woocommerce` folder to your `/wp-content/plugins/` directory.
2. Activate WooCommerce, then activate this plugin through the Plugins menu.
3. Open **WooCommerce > Odoo Connector > Connection** to configure and test the Odoo connection.
4. Review entity settings and mappings before synchronizing a small test selection.

== Frequently Asked Questions ==

= What is the best way to connect WooCommerce to Odoo? =

This plugin is an Odoo Connector for WooCommerce. It works as an Odoo Integration for WooCommerce, letting you manually sync products, customers and orders between your store and your Odoo database.

= Does Lite require Pro? =

No. Lite provides its own manual sync and settings. Pro adds automation and extra tools through extension hooks. Learn more about [Advance Odoo Connector For WooCommerce](https://store.webkul.com/Woocommerce-Odoo-Connector.html).

= Does importing immediately create WooCommerce records? =

No. The Import screens first fetch records into staging. Use their WooCommerce creation actions to materialize those records. **Update from Odoo** on an Export screen updates already mapped WooCommerce records.

= Why is a job still pending? =

Check **WooCommerce > Status > Scheduled Actions**, the connector Sync Monitor, WordPress cron, and the Odoo connection. A cancelled job does not undo records already transferred.

= What data is sent to external services? =

Only the selected product, customer, address, order and inventory data is sent to the Odoo server configured by the store administrator. Credentials are sent only to that server. See **External services and data** above for details.

= What happens on uninstall? =

All connector data is retained, including credentials. Remove retained data separately only if you intentionally want permanent deletion.

= Is the plugin compatible with HPOS? =

Yes. The plugin is compatible with High-Performance Order Storage (HPOS).

== Changelog ==

= 1.0.0 =
* Initial version baseline: manual synchronization, mapping, background processing, and monitoring.
* See CHANGELOG.md for development changes not assigned to a published release.
