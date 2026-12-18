---
name: corestock24-customization
description: How to customize and extend CoreStock24, this Laravel + MySQL inventory and warehouse system, without breaking its stock ledger, permissions, translations or currency handling. Use this skill for any change to the app - adding a field, screen, module, report, setting, role or permission, API endpoint, document type, language or currency, changing the logo, colours or company name, changing stock, costing, batch, purchase or sale rules, or fixing a bug - even when the request is casual ("add warranty to products", "make it green", "we need a delivery note") and does not mention CoreStock24 or a skill.
---

# Customizing CoreStock24

`CLAUDE.md` in the project root describes the architecture. This skill adds the step-by-step recipes, the files each
kind of change touches, and how to prove the change works. Run every command from the CoreStock24 project root.
It was written for CoreStock24 1.x (Laravel 13); if a file it names is missing, the project is an older or modified
version, so read the code instead of assuming. (`scripts/check-pages.php` arrived after the first release.)

## Before you change anything

1. **Find out whose data is in the database.** `php artisan migrate:fresh`, `migrate:refresh` and `db:wipe` delete every
   product, sale and stock movement. They are fine on a fresh demo install and a disaster on a live one, so ask before
   running them. For schema changes add a new migration and run `php artisan migrate`. Never edit a migration that has
   already run: other installs would not get the change.
2. **Check for a cached config before running tests.** If `bootstrap/cache/config.php` exists, PHPUnit ignores the
   in-memory SQLite settings in `phpunit.xml`, and `RefreshDatabase` wipes the real MySQL database. Run
   `php artisan config:clear` first, then confirm that the file is gone.
3. **If the project is not in git**, suggest `git init` and a first commit so that customizations can be undone.
4. **Look at the closest existing feature** and copy its structure. This keeps the app consistent and is faster than
   designing from scratch. Where older code differs from the rules below (for example `text-right` instead of
   `text-end`), follow the rules.

| To build | Copy the pattern of |
| --- | --- |
| Simple master data (list, form, CSV) | `BrandController` + `resources/views/catalog/brands/` |
| Stock document (draft → post) | `AdjustmentController` + `PostAdjustment` + `resources/views/stock/adjustments/` |
| List edited in modals | `CurrencyController` + `resources/views/admin/currencies/` |
| Report | any method in `ReportController` |
| API endpoint | `SaleApiController` |

## Pick the recipe

Read only the file you need.

| Request | Read |
| --- | --- |
| Company name, logo, colours, fonts, login page | `references/recipes.md` → Branding |
| New field on a product, supplier, purchase… | `references/recipes.md` → Add a field |
| New screen or module | `references/recipes.md` → Add a module |
| Report, setting, permission, role, number format | `references/recipes.md` → the section of that name |
| Language, translation, currency | `references/recipes.md` → Languages, Currencies |
| API endpoint, scheduled job, email | `references/recipes.md` → API, Scheduled jobs |
| Anything that moves stock, changes cost, batches, documents or statuses | `references/stock-rules.md` **first** |
| Building or editing a Blade page | `references/ui.md` |
| Writing tests | `references/testing.md` |

## Rules that protect the customer's data

These are the ones that cause silent damage when missed.

- **Only `StockLedger::post()` changes stock.** It locks the row, checks negative stock and batches, recalculates average
  cost and writes the movement. Writing to `stock_movements`, `stock_levels.on_hand` or `batches.on_hand` directly makes
  the stock and its history disagree, and `corestock:check-ledger` will fail.
- **Business rules live in `app/Services/Documents/*`**, because the web screens and the API both call them. A rule
  added in a controller is skipped by the other one. Report a violation with `throw new StockException(__('…'))`: it
  becomes a flash message on the web and a 422 in the API.
- **Posted documents are never edited.** Corrections are new documents. This is what makes the audit trail trustworthy.
- **Filter by store.** Lists use `whereIn('store_id', $request->user()->accessibleStoreIds())`; single records check
  `$request->user()->canAccessStore($model->store_id)`. Without it, staff can see other branches by changing the URL.
- **Hide cost.** Cost, stock value and margin need `products.update_cost` in views, CSV exports and API responses.
- **Protect every route, for each action.** Hiding a menu item does not protect its URL, and a `Route::resource` inside a
  `can:things.view` group also lets viewers create, edit and delete. See "Add a module" in `recipes.md`.
- **Wrap new text in `__()`** with the English sentence as the key and `:placeholders` for values, so that it can be
  translated. Show values with `@money`, `@qty`, `@date` and `@datetime`, never `number_format` or `->format('d M Y')`.
- **Amounts are stored in the base currency.** `money()` converts for display only; never save its output.

## Prove that it works

Run these from the project root after the change:

```bash
php artisan config:clear && php artisan view:clear
php artisan test                                                        # ledger rules; in-memory database
php scripts/check-pages.php                                             # opens every screen, reports errors
php artisan corestock:check-ledger                                      # stock still agrees with its history
php scripts/extract-translations.php                                    # strings still missing per language
```

`check-pages.php` finds screens from the route list, but it needs records: **create one draft and one posted record of a
new document first**, and read the `skip` lines, because a skipped page was not tested. Options: `--only=deliveries` for
matching URLs, `--locale=ar` for another language, and `--user=<email>` to open the pages as a limited user and list the
ones that are denied. It sends only GET requests and rolls back the database.

It proves that pages open, not that they look right or that saving works. Check the layout in a browser, and write
feature tests for the new behaviour (`references/testing.md`): valid input, invalid input, the role that must be able to
use it, and a role that must be refused.

If a step cannot run on this machine, say so instead of reporting the change as verified.

## When you finish

Tell the developer which files changed, whether `php artisan migrate` must be run on other installs, which roles need the
new permission ticked, and how many translations are missing. If the change affects how the app is built or used,
update `CLAUDE.md`, `README.md` or `docs/API.md` to match. Leave `docs/SRS.md` alone: it is the original specification,
not a list of customizations.

Product support: CodeFoTech, info@codefotech.com, +880 1896-086540. The specification is `docs/SRS.md`; the codes in
comments, such as `FR-ADJ-05` and `BR-COST-01`, refer to it. Search it before changing a commented rule.
