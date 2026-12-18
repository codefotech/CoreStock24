# CoreStock24 — Inventory & Warehouse Management

Laravel 13 (PHP 8.5) + MySQL + Blade. No Node build step: Tailwind CSS and Alpine.js are loaded from a CDN
in `resources/views/layouts/app.blade.php`; small global styles live in `public/css/app.css`.
The SRS this app implements is `docs/SRS.md`. Requirement ids (FR-ADJ-05, BR-COST-01 ...) are quoted in code comments.

## Run
```
composer install
copy .env.example .env   # set DB_* for MySQL (database corestock24), then:
php artisan key:generate
php artisan migrate:fresh --seed   # BaseSeeder (roles, admin, units, reasons) + DemoSeeder (sample grocery chain)
php artisan serve                  # http://localhost:8000  -> admin@corestock24.test / password
```

## Architecture (keep it this simple)
- `app/Models/*` — one Eloquent model per table, `$guarded = []`, relationships + tiny helpers only.
- `app/Services/Stock/StockLedger.php` — the ONLY code that writes `stock_movements`. Every stock change goes
  through `StockLedger::post([...])` which locks the `stock_levels` row, enforces negative-stock and batch rules,
  recomputes moving average cost and writes the movement. Never insert movements anywhere else.
- `app/Services/Documents/*` — one class per business action (PostAdjustment, PostStockTake, DispatchTransfer,
  ReceiveTransfer, ReceivePurchase, PostPurchaseReturn, RecordSupplierPayment, CompleteSale, CompleteRefund,
  StockTakeBuilder). Controllers and the API call these; business rules are never duplicated in controllers.
- `app/Services/DocumentNumber.php` — `DocumentNumber::next('purchase', $store, $date)` generates numbers from the
  configurable formats (settings `numbering_*`). `Settings::get/set`, `Audit::log`, `PriceResolver`, `CsvExport`.
- `app/Exceptions/StockException` — throw it for any business-rule violation; `bootstrap/app.php` turns it into a
  flash `error` message (web) or a 422 JSON response (API).
- `app/Support/Permissions.php` — every permission key, grouped. Each key is a Gate ability, so use
  `@can('purchases.receive')`, `$user->can(...)` and route middleware `can:purchases.receive`.
- `app/Support/helpers.php` — `money()`, `qty()`, `setting()`, `current_store()`, `accessible_stores()`.
- Store scoping (FR-SEC-01): list queries filter by `$request->user()->accessibleStoreIds()`; store pickers use
  `accessible_stores()`. Cost / value / margin columns are wrapped in `@can('products.update_cost')` (FR-SEC-02).

## Controllers and views
- Controllers live in `app/Http/Controllers/{Catalog,Stock,Procurement,Sales,Reports,Admin,Api/V1}`.
  Validation is inline with `$request->validate([...])`. Redirect with `->with('success', '...')`.
- Views live in `resources/views/<module>/<screen>.blade.php` and extend `layouts.app`:
  `@extends('layouts.app') @section('title','...') @section('content') ... @endsection`, extra JS in `@push('scripts')`.
- Blade components (resources/views/components): `x-page-header`, `x-card` (`title`, `:padding`, `<x-slot:actions>`),
  `x-kpi`, `x-badge`, `x-status-badge :status`, `x-input`, `x-select :options`, `x-textarea`, `x-checkbox`,
  `x-filter-bar`, `x-empty-state`, `x-confirm-button :action method confirm`, `x-modal name title`
  (open with `$dispatch('open-modal','name')`), `x-product-picker :store` (emits `product-picked` window event
  with `{product_id, variant_id, name, sku, unit, cost_price, selling_price, track_batches, on_hand}`), `x-icon name`.
- Tables use `<table class="table-list">` with `th.num / td.num` for numeric columns; buttons use `.btn .btn-primary|secondary|danger|ghost|sm`;
  inputs use `.form-input / .form-select / .form-textarea`. Format quantities with `@qty($n)` and money with `@money($n)`.
- Every list has filters (GET form), pagination (`->paginate(25)->withQueryString()`) and a CSV export route
  using `CsvExport::stream($name, $headers, $rows)` over the same filtered query.
- Line-item forms (adjustments, transfers, purchases, sales, counts) are Alpine components: a `lines` array,
  `<x-product-picker>` to add rows, `<template x-for>` rows with hidden inputs named `lines[<index>][field]`,
  live totals, and the server re-validates everything.

## Languages and currencies
- UI text goes through `__('English sentence')` (JSON translations in `lang/<locale>.json`; supported locales and their
  date/number formats are in `config/corestock.php` 'locales'). `php scripts/extract-translations.php` rebuilds
  `lang/en.json` and reports missing keys (including labels in class constants); `php scripts/merge-translations.php <locale> part.json` merges translations.
- Dates: `@date($d)` / `@datetime($d)` or `->translatedFormat(Localization::datePattern())`. Never hard-code 'd M Y'.
- Money is stored in the base currency (`currencies.is_base`, USD by default). `money($amount)` converts to the user's
  display currency; for amounts stored in a document currency use `money($amt, true, $doc->currency_code, false)`.
  `App\Services\Money` holds conversion; `App\Services\Localization` holds locale metadata; `SetLocale` middleware picks the language.
- Arabic is RTL: use logical Tailwind classes (`ms-`, `me-`, `ps-`, `start-`, `end-`, `text-start`) in layout-level markup.

## Versions and the update check
- `config/corestock.php` `version` is the released version: raise it with every release, tag `vX.Y.Z` on GitHub and set
  `latest_version` in `docs/update-server/data/latest.json` on the update server.
- `App\Services\UpdateCheck` sends only `payload()` (shown verbatim under Settings → Updates & registration). Never add
  business data to it; anything new must be shown on that tab and in the README's "Update check and privacy".

## Customizing
Use the `corestock24-customization` skill (`.claude/skills/corestock24-customization/`) for any feature or rule change: it lists the
files each kind of change touches. Its master copy is in CodeFoTech's internal skills repository (codefotech/codefotech-skills, plugin `corestock24`): CodeFoTech developers edit it there and copy it here; others can edit this copy. `php scripts/check-pages.php` opens every screen (`--user=<email>` as a limited role).

## Rules of thumb
- Drafts are editable and deletable; posted documents are read-only (BR-STK-03). Corrections are new documents.
- Quantities are decimal(18,4) in the product's stock unit; money is decimal(18,4), shown with 2 decimals.
- Never use letter-spacing on Bengali text. Keep code readable over clever.
