<p align="center">
  <img src="public/images/brand/logo-horizontal-light@2x.png" alt="CoreStock24" width="380">
</p>

<h1 align="center">CoreStock24 - Inventory & Warehouse Management</h1>

<p align="center">
  Multi-store inventory, purchasing, sales and reporting for retailers and distributors.<br>
  Built on <b>Laravel 13 · PHP 8.5 · MySQL</b> by <a href="#about-codefotech">CodeFoTech</a>.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white" alt="PHP 8.5">
  <img src="https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/Languages-9-0066E0" alt="9 languages">
  <img src="https://img.shields.io/badge/Currencies-multi-0066E0" alt="Multi-currency">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-AGPL--3.0-blue" alt="License: AGPL-3.0"></a>
</p>

---

## Overview

CoreStock24 keeps every stock movement in **one immutable ledger**. Purchases, adjustments, transfers, stock takes, sales and refunds are posted as documents; stock levels, batch balances, costs, alerts and reports are all derived from that ledger, so the numbers always agree.

<p align="center"><img src="docs/screenshots/dashboard.jpg" alt="Dashboard" width="900"></p>

### Highlights

- **Multi-store** with per-store stock, prices, shelf locations and user access.
- **Draft → Post workflow**: drafts are editable, posted documents are locked, corrections are new documents, everything is audit-logged.
- **Moving-average costing** per store, **FEFO batch picking**, expiry tracking and expired-batch blocking.
- **Purchasing**: purchase orders, partial goods receipts (GRN), markup repricing on receipt, purchase returns, supplier payments with FIFO allocation and supplier statements.
- **Sales and refunds** from a counter screen or from any POS through the REST API.
- **Stock takes** with blind count sheets, barcode scanning, CSV import and variance posting.
- **16 reports** (valuation, ageing, dead stock, ABC analysis, turnover, shrinkage, variance…) with CSV export.
- **9 languages** including right-to-left Arabic, and **multi-currency** display with USD as the base.
- Roles with a fine-grained permission matrix, API tokens, daily low-stock and expiry email digest.

## Screenshots

| Products | Product detail |
| --- | --- |
| ![Products](docs/screenshots/products.jpg) | ![Product detail](docs/screenshots/product-detail.jpg) |

| Purchase with goods receipt and payment | Transfer between stores |
| --- | --- |
| ![Purchase](docs/screenshots/purchase.jpg) | ![Transfer](docs/screenshots/transfer.jpg) |

| Counter sale | Stock valuation report |
| --- | --- |
| ![Sale](docs/screenshots/sale.jpg) | ![Stock valuation](docs/screenshots/report-valuation.jpg) |

| Currencies and exchange rates | Arabic, right-to-left |
| --- | --- |
| ![Currencies](docs/screenshots/currencies.jpg) | ![Arabic dashboard](docs/screenshots/dashboard-arabic.jpg) |

## Modules

| Area | Screens |
| --- | --- |
| Catalog | Products (simple / variant / kit, per-store prices, shelf locations), Categories, Brands, Units of measure, Tax rules, Label printing |
| Stock | Available stock, Stock activity (ledger), Adjustments, Stock takes, Transfers (request → draft → in transit → received), Batches & expiry, Low stock, Oversold items, Reorder all |
| Purchasing | Suppliers (statement of account), Purchases with partial receipts, Purchase returns, Supplier payments |
| Sales | Sales (counter screen + REST API), Refunds with restock, Return reasons |
| Reports | Valuation, low stock, oversold, stock activity, batches, sales by product / category, top suppliers, supplier statement, stock ageing, dead stock, ABC analysis, inventory turnover, shrinkage, transfer ageing, stock-take variance |
| Administration | Stores, Users (with API tokens), Roles & permissions, Settings, Currencies, Audit log |

The functional specification is in [docs/SRS.md](docs/SRS.md); requirement ids such as `FR-ADJ-05` and `BR-COST-01` are quoted in the code.

## Requirements

- PHP 8.3 or newer (developed on PHP 8.5) with the `pdo_mysql`, `mbstring`, `openssl` and `fileinfo` extensions
- MySQL 8 (or MariaDB 10.6+, as bundled with recent XAMPP)
- Composer 2
- No Node.js build step: Tailwind CSS, Alpine.js and Chart.js load from a CDN

## Installation

```bash
git clone <your-repository-url> corestock24
cd corestock24
composer install
cp .env.example .env            # Windows: copy .env.example .env
php artisan key:generate
```

Create an empty MySQL database (for example `corestock24`) and set the connection in `.env`:

```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=corestock24
DB_USERNAME=root
DB_PASSWORD=your-password
```

Then build the schema, load the data and start the server:

```bash
php artisan migrate:fresh --seed     # schema + base data + demo grocery chain
php artisan storage:link
php artisan serve                    # http://localhost:8000
```

To install without demo data use `php artisan migrate --seed --seeder=BaseSeeder`.

### Demo accounts

Password for all accounts: `password`

| Email | Role |
| --- | --- |
| admin@corestock24.test | Owner / Admin (all stores) |
| manager@corestock24.test | Inventory manager |
| keeper@corestock24.test | Warehouse / store keeper |
| purchaser@corestock24.test | Purchaser |
| accounts@corestock24.test | Accounts |
| cashier@corestock24.test | Cashier |

**On a real installation, change the admin password at once** (or create your own admin and deactivate this one). The login page shows the demo account only on a development install (`APP_ENV=local`) or a public demo site (`CORESTOCK_DEMO=true`), and even there only while its password is still `password`.

## Languages and currencies

The interface is available in **English, French, Spanish, Portuguese, Danish, Japanese, Korean, Hindi and Arabic** (right-to-left). Users switch language and display currency from the top bar; the company default language is set under *Settings → Language & currency*.

Amounts are stored in the base currency (**USD** by default) and converted for display using the rates kept under *Administration → Currencies*. Purchases can be recorded in a supplier's currency with their own exchange rate.

To extend translations after adding new interface text:

```bash
php scripts/extract-translations.php                      # rebuilds lang/en.json, lists missing keys per language
php scripts/merge-translations.php fr translations.json    # merges a translated JSON object into lang/fr.json
```

## REST API

`/api/v1` with a Sanctum bearer token (create one under *Administration → Users → API tokens*). Endpoints cover products, stock levels, movements, batches, sales and refunds. See [docs/API.md](docs/API.md) for examples.

## Scheduler

One cron entry runs the daily low-stock / expiry digest, the nightly ledger check and the daily update check:

```
* * * * * cd /path/to/corestock24 && php artisan schedule:run >> /dev/null 2>&1
```

On Windows run `php artisan schedule:work`. Manual runs: `php artisan corestock:send-alerts --dry-run`, `php artisan corestock:check-ledger` and `php artisan corestock:check-updates`.

## Update check and privacy

Like most self-hosted software, CoreStock24 checks once a day whether a newer version is available and shows a notice on the dashboard to admins, highlighted when it is a security release. It sends only these technical facts:

```json
{
  "product": "corestock24",
  "install_id": "61f25d3f-d998-48c2-b45d-7eb6be99a433",
  "version": "1.0.0",
  "php": "8.5",
  "laravel": "13.48.0",
  "database": "mysql",
  "language": "en"
}
```

The installation ID is random and identifies only the installation. Stock, sales, customers, users and other business data never leave your server. Under **Settings → Updates & registration** you can see exactly what is sent, check now, or turn the check off. To turn it off for the whole server, set `CORESTOCK_UPDATE_URL=` (empty) in `.env`; `php artisan corestock:check-updates --dry-run` shows the data without sending it.

On the same tab you can optionally **register your installation** with a company name and email to receive release news and security alerts. The contact is sent only when you tick the box. The service that receives the check is published in [`docs/update-server/`](docs/update-server/), so you can see what is stored: no IP addresses, and contact details only for registered installations.

Every page shows "Powered by CoreStock24" with a link to the source code. If you run a modified version for other people, point `CORESTOCK_SOURCE_URL` at your own source, as the AGPL-3.0 requires.

## Project layout

```
app/
├── Models/                   one Eloquent model per table
├── Services/
│   ├── Stock/StockLedger.php     the only writer of stock_movements (locking, costing, batches, FEFO)
│   ├── Documents/                one class per business action (PostAdjustment, ReceivePurchase, CompleteSale …)
│   ├── Money.php  Localization.php  DocumentNumber.php  Settings.php  Audit.php  PriceResolver.php  CsvExport.php
├── Http/Controllers/{Catalog,Stock,Procurement,Sales,Reports,Admin,Api/V1}
├── Support/Permissions.php   every permission key, grouped
database/migrations           MySQL-ready schema (decimal 18,4 quantities and money)
database/seeders              BaseSeeder (roles, admin, units, currencies) + DemoSeeder (sample chain)
lang/                         JSON translations for the nine languages
resources/views               Blade templates, one folder per module, shared components
scripts/                      translation helpers
tests/Feature                 ledger business-rule tests
docs/                         SRS, API reference, screenshots
```

Run the tests with `php artisan test`.

## Customizing with Claude

The project includes a skill that teaches [Claude Code](https://claude.com/claude-code) how CoreStock24 is built, so you can ask for changes in plain language. Open Claude Code in the project folder and describe what you need. The skill loads by itself, or start with its name:

```
/corestock24-customization add a warranty period to products and show it on the product page
```

More examples: *"change the colours to green and use our logo"*, *"add a report of slow-moving items per store"*, *"let the purchaser approve transfers"*, *"add German"*.

It covers branding, fields, modules, reports, settings, permissions, languages, currencies, the API and stock documents, with the rules that keep stock figures correct. Back up your database and commit your code before large changes, and review the result before using it with live data.

| File in `.claude/skills/corestock24-customization/` | Purpose |
| --- | --- |
| [SKILL.md](.claude/skills/corestock24-customization/SKILL.md) | Starting point: safety checks, key rules, how to verify a change |
| [references/recipes.md](.claude/skills/corestock24-customization/references/recipes.md) | Step-by-step recipes |
| [references/stock-rules.md](.claude/skills/corestock24-customization/references/stock-rules.md) | How stock, cost, batches and documents work |
| [references/ui.md](.claude/skills/corestock24-customization/references/ui.md) | Page layout and components |
| [references/testing.md](.claude/skills/corestock24-customization/references/testing.md) | How to test new features |

`php scripts/check-pages.php` opens every screen and reports errors (`--user=<email>` checks a limited role, `--locale=all` every language).

CodeFoTech keeps the master copy of this skill, with the skills for its other products, in an internal skills repository and copies updates into this folder.

## About CodeFoTech

CoreStock24 is developed and maintained by **CodeFoTech**, a software company building business applications for retail, distribution and service companies. CoreStock24 is the inventory and warehouse management product of the CodeFoTech family.

## Support

Need help with installation, customisation or a licence? Contact the CodeFoTech team:

- **Email:** [info@codefotech.com](mailto:info@codefotech.com)
- **Phone / WhatsApp:** [+880 1896-086540](tel:+8801896086540)

Please include your CoreStock24 version, PHP version and a short description of the issue, with a screenshot if possible.

## License

CoreStock24 is free and open-source software by CodeFoTech, released under the [GNU Affero General Public License v3.0](LICENSE) (AGPL-3.0-only). You may use, study, modify and share it. If you run a modified version for other people over a network, for example as a hosted service, you must make your changes available to them under the same license.

Need different terms, for example to keep your changes private or to bundle CoreStock24 in a closed product? CodeFoTech offers commercial licences, paid add-ons, hosting and custom development: [info@codefotech.com](mailto:info@codefotech.com).

## Contributing

Bug reports and pull requests are welcome. Because CodeFoTech also offers CoreStock24 under a commercial licence, contributions are accepted under a contributor agreement that lets CodeFoTech do so; the details are given when you open a pull request.

---

<p align="center">© CodeFoTech · CoreStock24</p>
