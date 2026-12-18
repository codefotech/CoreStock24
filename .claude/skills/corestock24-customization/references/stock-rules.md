# Stock rules

Read this before changing anything that moves stock, costs it, or posts a document.

## How stock moves

```
Controller / API  →  app/Services/Documents/<Action>  →  StockLedger::post()  →  stock_movements + stock_levels + batches
   validates           rules, inside one transaction        locks, checks, costs        history      current state
```

`stock_movements` is the history and cannot be updated or deleted (the model blocks it). `stock_levels.on_hand` and
`batches.on_hand` are running totals that `php artisan corestock:check-ledger` compares with it. If that check fails
after your change, find the code that bypassed the ledger. `--fix` corrects the figures but leaves the cause.

## Calling the ledger

```php
$this->ledger->post([
    'product' => $line->product,            // Product model
    'variant_id' => $line->variant_id,
    'store_id' => $doc->store_id,
    'type' => 'adjustment',                 // a key of StockMovement::TYPES
    'qty' => -5,                            // signed, in the product's STOCK unit
    'unit_cost' => 12.5,                    // incoming stock: needed for the average cost; per stock unit, base currency
    'batch_id' => null,                     // or 'batch' => ['number' => …, 'expires_at' => …]
    'allow_negative' => false,
    'allow_expired' => false,               // affects automatic batch picking only, see below
    'reference_type' => 'stock_adjustment', 'reference_id' => $doc->id, 'reference_number' => $doc->number,
    'reason' => '…', 'occurred_at' => now(), 'user_id' => $user->id,
]);
```

It returns the movements it created, and several when a batch item is split.

- **It silently returns `[]`** for zero quantities and for products that hold no stock (services, kits, stock tracking
  off). A document would then post successfully while nothing moves, so refuse lines where `! $product->holdsStock()`, in
  validation and again when posting.

- **Units**: convert purchase units (case of 24) to stock units before posting, and divide the cost by the same factor.
- **Cost**: incoming stock with a cost updates the moving average; outgoing stock uses the current average.
- **Batches**: outgoing stock without a batch is picked earliest-expiry-first, skipping expired batches. Incoming
  batch-tracked stock must have a batch number. Batch items can never go negative.
- **Expired batches named by the user are not blocked by the ledger.** The action class must check
  `$batch->isExpired()`, unless `block_expired_batches` is off or the user has `inventory.sell_expired`. See `CompleteSale`.
- **Negative stock**: only when the `allow_overselling` setting is on **and** the user has `inventory.sell_below_stock`.
- **Kits**: `CompleteSale` posts their components instead.
- **Text**: `reason` is saved in the database, so keep it in English.

## Adding a document that moves stock

1. Tables: header (`number` unique, `store_id`, date, `status` default `draft`, `created_by`, `posted_by`, `posted_at`)
   and lines (`product_id`, `variant_id`, `qty` `decimal(18,4)`, `unit_cost`, batch fields).
2. Number format: see "Number formats" in `recipes.md`.
3. Action class in `app/Services/Documents`. Do all checks inside the transaction, on a freshly locked header. Two quick
   clicks can otherwise both see a draft and take the stock out twice. (`PostAdjustment` checks before the transaction;
   follow this instead.)

   ```php
   DB::transaction(function () use ($doc, $user) {
       $doc = Delivery::query()->lockForUpdate()->findOrFail($doc->id);
       if (! $doc->isDraft()) { throw new StockException(__('This delivery is already posted.')); }
       // then: store is active, has lines, every product holds stock
       foreach ($doc->lines as $line) { $this->ledger->post([/* … */]); }
       $doc->update(['status' => 'posted', 'posted_by' => $user->id, 'posted_at' => now()]);
       Audit::log('posted', $doc);
   });
   ```

   An exception on any line rolls everything back. Lock the header the same way when editing or deleting a draft.
4. Movement type: reuse one from `StockMovement::TYPES` if it fits. For a new type, add it there and check every place
   that lists or filters types: `grep -rnE "transfer_out|'type', '(sale|adjustment)'" app resources docs`. Reports that
   filter on one type ignore yours: "Dead stock", for example, looks only at sales. Ask whether the new type should count.
5. Add the `reference_type` to `StockMovement::referenceUrl()` so that the history links to the document, the model to
   `AuditLogController::SUBJECT_ROUTES`, and the model to `Store::hasHistory()`.
6. Controller, views, permission, menu: see "Add a module" in `recipes.md`. Edit and delete are for drafts only.
7. Tests (`testing.md`): posting changes stock and cost; too much stock is refused and nothing is saved; posting twice is
   refused; expired batches are refused.

## Statuses

Labels are in the model constant (`Purchase::STATUSES`, `StockTransfer::STATUSES`), colours in
`resources/views/components/status-badge.blade.php`. A new status needs both, and a check of every place that compares
statuses: `grep -rn "'in_transit'" app resources`.

## Changing an existing rule

Search `docs/SRS.md` for the code in the comment, explain the effect to the developer, then change it in the service.
Prefer a setting when only some customers want it. Past documents keep their old result: never rewrite them.

Where to look: refund approval in `CompleteRefund`, markup on receiving in `ReceivePurchase`, which price applies in
`PriceResolver`, supplier payment allocation in `RecordSupplierPayment`.
