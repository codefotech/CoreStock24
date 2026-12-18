# Recipes

Contents: Branding · Add a field · Add a module · Reports · Settings · Permissions and roles · Number formats ·
Languages · Currencies · API · Scheduled jobs · Going live

## Branding

| What | Where |
| --- | --- |
| Company name and address on labels and documents | Settings → General in the app. No code needed. Default: `company_name` in `config/corestock.php` |
| Logo, light backgrounds (sidebar, print pages) | `public/images/brand/logo-horizontal-light.svg` |
| Logo, dark background (login panel) | `public/images/brand/logo-horizontal-dark.svg` |
| Browser and phone icons | `public/favicon.ico`, `public/favicon.svg`, `public/apple-touch-icon.png`, `public/images/brand/app-icon-*.png`, `public/site.webmanifest` |
| Product name in titles and footer | Find it with `grep -rn "CoreStock24" resources app/Notifications` |

Keeping the same file names replaces the logo everywhere at once. Browsers cache it: hard-refresh to check.

**Colours are defined in three places**, and all must match:

1. `resources/views/layouts/app.blade.php` → `tailwind.config` (`primary` shades 50–900 and `DEFAULT`, `ink`, `accent`…)
2. `resources/views/auth/login.blade.php` → its own `tailwind.config`
3. `public/css/app.css` → hex values for `.btn-primary`, input focus and more

Then search for leftovers such as the `theme-color` meta tag and chart colours:
`grep -rniE "0066E0|0052B8|007AFF|55AFF9" resources public/css public/site.webmanifest`.
Keep white text readable on the new primary colour (contrast of at least 4.5:1).

## Add a field

Example: `warranty_months` on products.

1. **Migration**: `php artisan make:migration add_warranty_months_to_products`. Make it nullable or give it a default,
   because rows already exist. Quantities and money are `decimal(18,4)`. Write `down()` too.
2. **Model**: `$guarded = []`, so there is no `$fillable`. Add a cast for booleans and dates.
3. **Validation**: add it to the controller's `validated()` method. In `ProductController::validated()`, a new checkbox
   must also go in the list of boolean flags, or unticking it is not saved.
4. **Form**: `resources/views/catalog/products/form.blade.php`, with `<x-input>` (see `ui.md`).
5. **Show page**: `resources/views/catalog/products/show.blade.php`.
6. **Wherever users would expect it**: list column, filter, CSV export (`export()`), CSV import (`IMPORT_COLUMNS` and
   its parser), API (`app/Http/Controllers/Api/V1/ProductApiController.php` and `docs/API.md`), printed documents.
   Ask when it is unclear; do not add it everywhere by default.
7. If the field is sensitive, wrap it in the right `@can` and leave it out of exports and the API without permission.

`manufacturer` is a small existing field to trace: `grep -rn manufacturer app resources database`.

## Add a module

1. **Migration**, with foreign keys (`restrictOnDelete` when history must survive), plus `store_id` if records belong to a store.
2. **Model** in `app/Models`: `$guarded = []`, casts, relationships and tiny helpers only.
3. **Permission**: see below. Do not reuse an unrelated key.
4. **Controller** in the matching folder (`Catalog`, `Stock`, `Procurement`, `Sales`, `Admin`): index with filters and
   `paginate(25)->withQueryString()`, inline `$request->validate()`, `Audit::log('created', $model)` (also `updated` and
   `deleted`) and `->with('success', __('…'))`. The full signature is `Audit::log(action, subject, label, before, after, storeId)`.
5. **Routes** in `routes/web.php`, inside the `auth` + `active` group. Put fixed paths such as `things/export` **before**
   `Route::resource('things', …)`, or "export" is read as a record id. One `can:things.manage` group is enough when the
   same people view and edit. When viewing and editing are separate permissions, protect each action:

   ```php
   Route::middleware('can:things.view')->group(function () {
       Route::resource('things', ThingController::class)
           ->middlewareFor(['create', 'store'], 'can:things.create')
           ->middlewareFor(['edit', 'update'], 'can:things.update')
           ->middlewareFor('destroy', 'can:things.delete');
   });
   ```

   The products, suppliers and purchases routes are written this way. Add the new actions to
   `tests/Feature/PermissionTest.php`, which checks every write action against every built-in role.
6. **Views** in `resources/views/<area>/<module>/`.
7. **Menu**: `resources/views/layouts/partials/nav.blade.php`, inside `@can`. Icon names are listed in
   `resources/views/components/icon.blade.php`; add a path there for a new one.
8. **CSV export** with `CsvExport::stream($name, $headers, $rows)` over the same filtered query as the list, under the
   module's own permission. (`reports.export` is for reports.)
9. **Deleting**: refuse or deactivate when other records use it. Never orphan stock history. If the records belong to a
   store, add the model to `Store::hasHistory()`, or a store that still has them can be deleted.
10. **Global search** (`DashboardController::search` and `resources/views/dashboard/search.blade.php`) lists its models by
    hand. Add the module if users will look for its numbers there, limited to their stores and permissions.

If it changes stock, read `stock-rules.md`.

## Reports

Everything is in `app/Http/Controllers/Reports/ReportController.php`; no new view is needed. Two edits are always required:

1. Add the slug to `REPORTS` (title, description, icon, permission, and group: Inventory, Purchasing, Sales or Analysis),
   and write a private method named after the slug in camelCase (`slow-movers` → `slowMovers`).
2. Add the slug to the `->where('report', '…|…')` list in `routes/web.php`. Without it, the page is a 404.

The method returns `filters`, `kpis`, `columns`, `rows` (a Collection of arrays), `totals` and optionally `groupBy`,
`note` and `empty`. `render()` turns that into the page and the CSV.

- Start with `[$scope, $storeFilter] = $this->storeFilter($request)` and query `whereIn('store_id', $scope)`. Also
  available: `periodFilter($request, $days)`, `categoryFilter($request)` and `salesAggregate(...)`.
- Column types: `qty`, `money`, `pct`, `ratio`, `date`, `datetime`, `badge` (with `<key>_tone`), `link` (with `<key>_url`).
- Mark cost, value and margin columns and KPIs with `'cost' => true`; they are then hidden from users without permission.
- The app runs on MySQL or MariaDB, and tests use SQLite: avoid database-specific functions, and quote or rename aliases
  that are reserved words (`lines`, `rows`, `rank`).

## Settings

1. Default in `config/corestock.php` → `settings`, as a string (booleans are `'1'` and `'0'`). Keys not listed there are not saved.
2. Rule in `SettingsController::update()`; a boolean must also be in its `$booleans` list.
3. Field in `resources/views/admin/settings/index.blade.php` on the right tab (`$s('key')` for values, `$on('key')` for
   checkboxes). All tabs submit together, so a `required` rule without a field on the page blocks saving every setting.
4. Read it with `Settings::get('key')`, `Settings::bool('key')` or `setting('key')`, not `config()`, which misses what
   the admin saved.

## Permissions and roles

1. Add the key and label to `Permissions::groups()` in `app/Support/Permissions.php`. It becomes a Gate ability and
   appears in the role editor automatically.
2. Use it in the route (`can:deliveries.manage`), in Blade (`@can`) and in code (`$user->can()` or `hasPermission()`).
3. Add it to `roleTemplates()` for new installs. **Existing installs are not updated**: "Owner / Admin" has `*` and gets
   everything, but other roles get a 403 until the key is ticked under Roles & permissions. If the developer named the
   role that should have it, tick it on this install and tell them to do the same on the others. With many installs,
   offer a migration that adds only this key to only those roles. Do not re-run `BaseSeeder` for this: it resets the
   built-in roles to their templates and discards the customer's changes.
4. Add risky keys to `RoleController::HIGH_RISK` to show the red badge.

## Number formats

Existing formats are edited under Settings → Numbering. For a new document type: add `numbering_<type>` to
`config/corestock.php`, add the type to `SettingsController::DOCUMENT_TYPES` (this creates the field, rule and preview),
then call `DocumentNumber::next('<type>', $store, $date)`. Tokens: `{store} {Y} {y} {m} {d} {Ym} {Ymd} {seq} {seq:04}`.
The sequence is separate per store and per period only when those tokens are in the format.

## Languages

**Translate new text**

```bash
php scripts/extract-translations.php                      # updates lang/en.json, counts missing strings
php scripts/extract-translations.php --missing fr         # lists them as JSON
php scripts/merge-translations.php fr fr-new.json         # merges {"English": "Français"}; rejects lost :placeholders
```

PHP startup warnings can appear before the JSON; remove them before parsing it. Look up how `lang/<code>.json` already
translates the key terms, and reuse them. The extractor sees `__('…')`, `trans_choice('…')` and labels in class
constants. It cannot see text built at run time, such as `__(ucfirst($status))`: use a constant or a literal.
To change a wording, edit the value in the JSON, never the English key. `fr` is an example: do every language.

In plurals (`:count line|:count lines`), Japanese and Korean need one form. Arabic has six plural categories, so a
count-neutral phrase such as "عدد البنود: :count" is safest.

**Add a language**

1. `php artisan lang:add de` for Laravel's own messages.
2. Add it to `config/corestock.php` → `locales`: name, native, dir, date formats and separators. It then appears in every
   language menu.
3. Translate every key into `lang/de.json` with the commands above.
4. For a script that Inter lacks, add a Noto font in `resources/views/layouts/partials/locale-fonts.blade.php` and in the
   `fontFamily` lists. For right-to-left, set `'dir' => 'rtl'`.
5. Run `php artisan config:clear`, then `check-pages.php --locale=de`.

## Currencies

Adding one, or changing a rate, is done under Administration → Currencies. The rate is how many units equal **1** unit of
the base currency. The seeded rates are examples only.

- `@money($x)`: base amount, converted to the user's display currency.
- `@money($purchase->total, true, $purchase->currency_code, false)`: amount kept in its document's currency.
- Forms take input in the base currency unless the document has its own `currency_code`.

**Changing the base currency does not recalculate stored amounts.** 100 USD becomes 100 of the new currency. Choose the
base before real data is entered; afterwards it needs a planned migration of every money column.

## API

Routes are in `routes/api.php` (`v1`, `auth:sanctum`). Check permission **and** store access in the controller, call the
same `app/Services/Documents` class as the web, return `['data' => …]`, and return `null` for cost without
`products.update_cost`. External systems retry, so make creation idempotent as `SaleApiController` does with
`external_ref`. Do not rename or remove fields in `v1`: connected tills depend on them. Update `docs/API.md`.

## Scheduled jobs

Create a command in `app/Console/Commands` named `corestock:<verb>`, schedule it in `routes/console.php`, and give it
`--dry-run` when it sends or changes something. Emails go through `app/Notifications` (see `StockAlertDigest`). With
`MAIL_MAILER=log`, mail is written to `storage/logs` instead of being sent.

## Going live

- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL`, mail settings, and a MySQL user that is not root.
- Change the admin email and password, and delete the demo users. Remove the "Demo login" line in
  `resources/views/auth/login.blade.php`.
- Seed with `php artisan migrate --seed --seeder=BaseSeeder`, not with the demo data. Run `php artisan storage:link`.
- Set up the scheduler (see `README.md`) and a daily database backup, and test restoring it.
- Tailwind, Alpine and Chart.js come from a CDN: users need internet access, and Tailwind's CDN build is not meant for
  production. For an offline or high-traffic install, plan a compiled build.
- The SRS licenses the community core under AGPL-3.0. Ask CodeFoTech about commercial terms.
