# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

## 1.0.0

First release of Webkul Data Sync for Odoo and WooCommerce.

### Added

- **Odoo connection**
  - Connection settings for the Odoo server URL, database, username, and credentials.
  - Connection testing and JSON-RPC API clients.
- **Products**
  - Manual product import and export with background processing.
  - Imported product staging and WooCommerce product creation.
  - Updates to mapped products from WooCommerce or Odoo.
  - Product field preferences and variation handling.
- **Customers**
  - Customer import, export, and updates to mapped records.
  - Imported customer staging and WooCommerce customer creation.
- **Orders**
  - Order import, export, and updates to mapped records.
  - Order line synchronization, mapping validation, and status settings.
- **Mappings**
  - Manual WooCommerce category mapping to Odoo eCommerce categories.
  - WooCommerce payment gateway mapping to Odoo eCommerce payment providers.
- **Admin and monitoring**
  - Dashboard with synchronization metrics and activity charts.
  - Product, customer, and order list tables with sync-status tabs and bulk actions.
  - Background job progress, per-record activity logs, and pause, resume, and cancel controls.
  - Sync Monitor, diagnostic logging, and queue recovery.
- **Developers**
  - PHP extension hooks for add-on functionality.
  - Architecture documentation and a [hook reference](docs/hook-reference.md).
  - JavaScript and SCSS build tooling, translation template, automated checks, and release ZIP packaging.
- **Compatibility and lifecycle**
  - WooCommerce CRUD integration and HPOS compatibility declaration.
  - Retention of plugin settings, mappings, and stored data on uninstall.
