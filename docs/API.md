# CoreStock24 REST API v1

Base URL: `https://<host>/api/v1`. All endpoints need a Sanctum personal access token:

```
Authorization: Bearer <token>
Accept: application/json
```

The token carries the user's role, store access and permissions, so a POS token should belong to a
cashier-type user assigned to its store. Business-rule violations (`StockException`) come back as
`422 {"message": "..."}`; validation errors as `422 {"message": "...", "errors": {...}}`;
missing store access or permission as `403`.

## Creating a token

- Admin → Users → *API token* (generates a token for that user), or
- `php artisan tinker` → `User::first()->createToken('pos')->plainTextToken`

The plain-text token is shown once; store it in the POS configuration.

## Endpoints

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/products` | Paginated product list. Filters: `q` (name / SKU / barcode, incl. variants), `category_id`, `updated_since` (ISO date-time), `include_inactive=1`, `per_page` (≤ 200). Includes `variants`. |
| GET | `/products/{id}` | One product with variants. |
| GET | `/products/lookup/{code}` | Exact SKU or barcode match across products and variants. `matched.variant_id` is set when a variant matched. 404 when nothing matches. |
| GET | `/stock-levels` | On hand / reserved / available / reorder level per product × variant × store. Filters: `store_id`, `product_id`, `sku`, `per_page` (≤ 500). `avg_cost` only with `products.update_cost`. |
| GET | `/stock-movements` | Ledger movements, newest first. Filters: `store_id`, `product_id`, `since`, `type` (`opening, adjustment, purchase, purchase_return, sale, return, transfer_out, transfer_in`), `per_page`. |
| GET | `/batches` | Non-archived batches with stock, earliest expiry first (FEFO). Filters: `store_id`, `product_id`, `variant_id`. |
| POST | `/sales` | Complete a sale (channel `api`). Idempotent on `store + external_ref`. Needs `sales.create`. |
| GET | `/sales/{id}` | A sale with lines, movements and refunds. |
| POST | `/refunds` | Refund lines of a sale. Needs `returns.create` (and `returns.create_above_threshold` above the store threshold). |

Store scoping (FR-SEC-01): list endpoints only return the stores the token user may access; passing a
`store_id` outside that set returns 403. Cost prices, average cost and COGS are `null` unless the user
has `products.update_cost` (FR-SEC-02).

## Examples

```bash
TOKEN="1|abc..."
API="http://localhost:8000/api/v1"
H=(-H "Authorization: Bearer $TOKEN" -H "Accept: application/json" -H "Content-Type: application/json")

# Search products
curl "${H[@]}" "$API/products?q=coca&per_page=20"

# Scan a barcode
curl "${H[@]}" "$API/products/lookup/5449000000996"

# Stock at store 1 for one SKU
curl "${H[@]}" "$API/stock-levels?store_id=1&sku=BEV-0001"

# Movements since a point in time
curl "${H[@]}" "$API/stock-movements?store_id=1&since=2026-12-01T00:00:00Z&type=sale"

# Batches for a batch-tracked product (FEFO order)
curl "${H[@]}" "$API/batches?store_id=1&product_id=3"
```

### Post a sale

```bash
curl "${H[@]}" -X POST "$API/sales" -d '{
  "store_code": "MAIN",
  "external_ref": "POS1-000123",
  "sold_at": "2026-12-17T14:05:00+06:00",
  "customer_name": "Walk-in",
  "lines": [
    { "sku": "BEV-0001", "qty": 2 },
    { "barcode": "8941100100110", "qty": 1, "unit_price": 25, "discount_percent": 10 },
    { "product_id": 3, "qty": 1, "batch_id": 5 }
  ]
}'
```

Lines are resolved by `product_id`, `sku` or `barcode` (product or variant). `unit_price` defaults to the
store's resolved selling price, `tax_percent` to the product's tax rule, and `batch_id` to FEFO auto-pick.
Response `201`:

```json
{
  "data": {
    "id": 61, "number": "SALE-MAIN-202612-0061", "store": {"id": 1, "code": "MAIN", "name": "..."},
    "sold_at": "2026-12-17T14:05:00+06:00", "channel": "api", "external_ref": "POS1-000123", "status": "completed",
    "subtotal": 97.5, "discount": 2.5, "tax": 4.75, "total": 99.75, "cost_total": 80.0,
    "lines": [ { "id": 180, "sku": "BEV-0001", "qty": 2, "unit_price": 35, "line_total": 73.5, "movements": [ { "type": "sale", "qty": -2, "balance_after": 118 } ] } ],
    "movements": [ ... ],
    "refunds": []
  }
}
```

Re-posting the same `external_ref` for the same store returns the existing sale with `200` and
`"idempotent": true`, so an offline POS can safely retry (FR-SAL-06).

### Post a refund

```bash
curl "${H[@]}" -X POST "$API/refunds" -d '{
  "sale_number": "SALE-MAIN-202612-0061",
  "reason_code": "changed_mind",
  "notes": "Returned unopened",
  "lines": [
    { "sale_line_id": 180, "qty": 1, "restock": true },
    { "sku": "BEV-0004", "qty": 1, "restock": false }
  ]
}'
```

`restock` defaults to the reason's *Restocks by default* flag. Restocked lines create `return` movements
at the original sale cost (BR-COST-04); refund qty cannot exceed sold minus already refunded (BR-DOC-04).
Response `201` with the refund, its lines and movements.

Return reason codes (seeded): `changed_mind, wrong_item, wrong_size, defective, damaged_transit, expired,
pricing_dispute, duplicate_billing, exchange, other`.
