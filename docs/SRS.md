# CoreStock24 — Inventory & Warehouse Management SRS

Dec 17, 2026 · @Seam Uddin

## 1. Introduction

CoreStock24 is a multi-store inventory and warehouse system whose business logic is derived from the inventory, procurement and stock-control modules of the Hyper POS admin application (demo tenant “Sunrise Grocers”). This SRS turns what that application does into module-wise requirements a team can build against.

### 1.1 Purpose

- Give developers, testers and product owners one reference for CoreStock24’s inventory and warehouse business logic.
- Record the rules Hyper POS applies (stock ledger, document states, costing, batch/expiry, overselling) so CoreStock24 behaves the same way.
- Flag where a warehouse product needs more than a retail POS offers (Section 8).

### 1.2 Scope

In scope: store/warehouse master, product catalog, units of measure, shelf locations, stock ledger and levels, adjustments, stock takes, transfers, batches and expiry, replenishment alerts, suppliers, purchases and receiving, purchase returns, supplier payments, inventory effects of sales and refunds, inventory reports, and related settings and permissions.

Out of scope (referenced only where they touch stock): cashier checkout UI, shifts and cash drawer, customers and loyalty, accounting ledgers, restaurant ordering, payment gateways.

### 1.3 Source analysed

The Hyper POS admin panel at `/admin`, read on 17 Dec 2026. Screens reviewed: Products, Categories, Brands, Units, Measurement categories, Print labels, Available Stock, Low stock, Oversold items, Batches & expiry, Stock Activity, Stock adjustments, Adjustment reasons, Stock Reconciliation, Stock transfers, Purchases, Suppliers, Purchase returns, Supplier payments, Stores, Return reasons, Sale refund, Reports, Dashboard, Roles, and Settings (Stock locations, Pricing, Numbering, Cashier stock policy, Weighing scale). Field names quoted in this SRS (for example `reorder_level`, `track_batches`) are the form field names the application uses.

### 1.4 Definitions

| Term | Meaning |
| --- | --- |
| Store | A selling or stocking location (branch, shop, warehouse). Stock is held per store. |
| SKU | Internal product code; one per simple product and one per variant. Distinct from barcode. |
| On hand | Physical quantity recorded at a store. |
| Reserved | Quantity committed to open documents (held carts, quotations) and not free to sell. |
| Available | On hand minus reserved. |
| Stock movement | One immutable ledger row recording a quantity change, its type and its source document. |
| Posted | A document whose stock effect has been written to the ledger; it can no longer be edited. |
| Draft | A saved document with no stock effect yet. |
| Reorder level | Quantity at or below which an item is flagged as low stock. |
| Oversold | On hand has gone below zero because a sale was allowed past recorded stock. |
| Batch / lot | A received quantity sharing a batch number, manufacture date, expiry and (optionally) its own prices. |
| MRP | Maximum retail price printed on the label in some markets. |
| Shelf location | Where a product physically sits (aisle, rack, shelf, bin); it records place, not quantity. |
| PO / Purchase | A purchase document to a supplier that, once received, adds stock and creates a payable. |

## 2. System overview

Every stock change in CoreStock24 flows through one immutable stock ledger: documents (purchases, adjustments, transfers, sales, refunds, stock takes) post movements, and stock levels, batches, alerts and reports are read from that ledger.

*Diagram: Every stock change passes through one ledger (StockFlow architecture · masters, documents, ledger, views)*

Masters define what can move; only posted documents write to the ledger; stock levels and every view are derived from it.

### 2.1 Module map

| # | Module | Hyper POS screens it is based on | Writes to ledger? |
| --- | --- | --- | --- |
| M1 | Store / warehouse master | Stores | No |
| M2 | Product catalog | Products, Categories, Brands | No (opening stock via M5) |
| M3 | Units of measure | Units, Measurement categories | No |
| M4 | Shelf locations and labels | Settings → Stock locations, Print labels | No |
| M5 | Stock adjustments | Stock adjustments, Adjustment reasons | Yes (Opening, Adjustment) |
| M6 | Stock reconciliation | Stock Reconciliation | Yes (via posted count) |
| M7 | Stock transfers | Stock transfers | Yes (Transfer out, Transfer in) |
| M8 | Batches and expiry | Batches & expiry | Yes (batch quantities) |
| M9 | Stock ledger and levels | Available Stock, Stock Activity | Owns the ledger |
| M10 | Replenishment alerts | Low stock, Oversold items, Dashboard | No |
| M11 | Suppliers | Suppliers | No |
| M12 | Purchases and receiving | Purchases | Yes (Purchase) |
| M13 | Purchase returns | Purchase returns | Yes (Return to supplier) |
| M14 | Supplier payments | Supplier payments | No (payables only) |
| M15 | Sales and refund integration | New sale, Sale refund, Return reasons | Yes (Sale, Return) |
| M16 | Inventory reports | Reports, exports | No |
| M17 | Inventory settings | Pricing, Numbering, Cashier stock policy, Weighing scale | No |

### 2.2 Multi-store model

- A company has one or more stores; each has a unique short code (for example `MAIN`, `001`) used in document numbers.
- Exactly one store is the default store. It is the fallback for pricing when no store-level price exists, and where new users start.
- Stock, reorder thresholds, shelf locations, batches and per-store prices are all held per product per store.
- Inactive stores keep their data but accept no new transactions.
- Store type (Retail or Restaurant) is fixed at creation. CoreStock24 adds a Warehouse type (Section 8).

### 2.3 Document lifecycle

All stock documents follow the same pattern: create as Draft (no stock effect, fully editable, deletable), then Post / Dispatch / Receive (stock effect written to the ledger, document locked). Corrections after posting are made with a new document (adjustment, return, reversing transfer), never by editing a posted one.

| Document | States | Stock effect happens at |
| --- | --- | --- |
| Stock adjustment | Draft → Posted | Post |
| Stock take | Draft → Posted, or Cancelled | Post count |
| Stock transfer | Draft → In transit → Received, or Cancelled | Dispatch (out of source), Receive (into destination) |
| Purchase | Draft → Submitted → Received → Partially paid → Paid, or Cancelled | Receive |
| Purchase return | Draft → Posted | Post (only for lines with Deduct stock on) |
| Sale | Completed | Completion |
| Refund | Completed | Completion (only for lines with Restock on) |

## 3. User roles and permissions

Access is permission-based: a role is a named set of granular permissions, and every inventory action checks one. CoreStock24 keeps Hyper POS’s permission keys so roles migrate cleanly.

### 3.1 Inventory permissions (from Hyper POS)

| Permission key | Grants | Risk |
| --- | --- | --- |
| `products.view` | View products and stock | Low |
| `products.create` / `products.update` / `products.delete` | Maintain the catalog | Medium |
| `products.import` / `products.export` | Bulk import or export of products | Medium |
| `products.update_cost` | See and change cost prices | High (margin data) |
| `taxonomies.manage` | Manage categories, brands and units | Medium |
| `products.adjust_stock` | Create and post stock adjustments and stock takes | High |
| `products.transfer_stock` | Create, dispatch and receive transfers | High |
| `products.delete_batch` | Archive empty batches | Medium |
| `inventory.sell_expired` | Sell an expired batch despite the block | High |
| Sell below available stock | Allow a sale to take stock negative when overselling is enabled | High |
| `purchases.view` / `create` / `update` / `delete` | Maintain purchases | Medium |
| `purchases.receive` | Mark goods received (adds stock) | High |
| `returns.create` / `returns.create_above_threshold` / `returns.void` | Process, approve and void customer returns | High |
| `reports.view_inventory` / `reports.view_suppliers` | Inventory and supplier reports | Low |
| `reports.cross_store` | Run reports across all stores | Medium |
| `reports.export` / `reports.schedule` | Export and schedule reports | Low |

CoreStock24 adds `suppliers.view|create|update|delete`, `supplier_payments.create|void`, `stock_takes.post` (separate from creating a count) and `transfers.receive` (so the receiving store can confirm without dispatch rights).

### 3.2 Recommended role templates

| Role | Scope | Key permissions |
| --- | --- | --- |
| Owner / Admin | All stores | All, including settings and dangerous actions |
| Inventory manager | Assigned stores | Catalog, cost, adjustments, stock take post, transfers, batches, inventory reports |
| Warehouse / store keeper | One store | View products, receive purchases, create transfers and counts (no post), print labels |
| Purchaser | Assigned stores | Suppliers, purchases (create, update, receive), purchase returns, supplier reports |
| Accounts | All stores | Supplier payments, purchase view, supplier statements |
| Cashier | One store | Sell; refunds within threshold; no stock or cost access |
| Auditor | All stores, read only | View products, stock activity, reports, exports |

### 3.3 Access rules

- FR-SEC-01: Every list, form and report is filtered to the stores the user is assigned to unless they hold `reports.cross_store` or an all-stores role.
- FR-SEC-02: Cost price, average cost, stock value and margin are hidden from users without `products.update_cost`.
- FR-SEC-03: Actions marked High require the permission at the moment of posting, not only when the draft was created.
- FR-SEC-04: Every posted document records who posted it and when; this is shown in the document’s By column.

## 4. Module-wise functional requirements

Each module lists its screens, data fields and numbered functional requirements (FR). Requirement IDs are stable so tests and tickets can reference them.

### 4.1 M1 — Store / warehouse master

Stores are the locations that hold stock; every stock record, price override, batch and document belongs to one store.

| Field | Rule |
| --- | --- |
| Store type | Retail or Restaurant (CoreStock24 adds Warehouse). Required; cannot change after creation. |
| Code | Short, unique; printed on receipts and used in `{store}` of document numbers. |
| Name, phone, email, address, country | Address prints on documents and is used in reports. |
| Enforce shifts | Cashiers must open a shift before selling at this store. |
| Discount approval threshold (%) | Discounts above it need a separate permission. |
| Tax-inclusive pricing | Prices entered for this store include tax. |
| Active | Inactive stores keep data but accept no new transactions. |
| Default store | Only one. Pricing fallback and new users’ starting store. |

- FR-STR-01: The system shall allow create, edit, activate/deactivate, switch to, set as default and delete for stores.
- FR-STR-02: The system shall reject a duplicate store code.
- FR-STR-03: The system shall block deletion of a store that has stock, open documents or posted history; deactivation is offered instead.
- FR-STR-04: Setting a store as default shall clear the flag on the previous default in the same transaction.
- FR-STR-05: The store list shall show type, location, number of assigned users and status, with CSV/Excel export.

### 4.2 M2 — Product catalog

A product is named once and stocked in every store; stock, reorder level, shelf location and optional prices are then held per store.

**Product types**

| Type | Behaviour |
| --- | --- |
| Simple | One SKU, one price, own stock. |
| Variant | Parent with child SKUs built from attributes (Color, Size, Pack). Each variant has its own SKU, barcode, prices, per-store overrides and stock. Switching away from Variant deletes existing variants on save (warn first). |
| Kit | Bundle of component products and quantities. Selling a kit draws stock from each component; the kit itself holds no stock. Price defaults to the sum of components and can be overridden (Recalculate restores it). |

**Product form, grouped by tab**

| Tab | Fields |
| --- | --- |
| General | Display name\*, product type, SKU (blank = auto from numbering format), barcode (manufacturer, or Generate an in-store EAN-13), short description, description, category, brand, stock unit, default purchase unit, image (upload ≤ 2 MB or https link), Available for sale, Featured (Quick Picks) |
| Pricing & Tax | Selling price, cost price, MRP, target markup %, live margin / markup / profit per unit, per-store selling/cost/MRP overrides, tax rule (defaults to category’s), price includes tax |
| Inventory | Track stock, sold by weight + scale PLU code, track batches / lot numbers, track expiry + default expiry date, reorder at, reorder quantity, shelf locations per store |
| Variants | Attributes and values; generated variant matrix |
| Kit | Components and quantities |
| Compliance | HSN / tax code, drug schedule, generic name, manufacturer |

- FR-PRD-01: SKU shall be unique across the company; a typed SKU is kept exactly, a blank SKU is generated from the SKU format on save.
- FR-PRD-02: Barcode shall be unique per product/variant; a scanned barcode that exactly matches a SKU or barcode always wins over scale-label decoding.
- FR-PRD-03: Generated in-store barcodes shall be valid EAN-13 built from the in-store prefix (default `20`), a counter and a check digit.
- FR-PRD-04: Price resolution at a store shall be: batch price (when batch-wise pricing is on) → variant store override → product store override → product default → default store’s price. Each blank store field cascades to the value above.
- FR-PRD-05: Margin = (selling − cost) ÷ selling; markup = (selling − cost) ÷ cost; both shown live on the form.
- FR-PRD-06: When a target markup % is set and auto-apply markup on receive is on, receiving at a new cost shall set selling price = cost × (1 + markup ÷ 100).
- FR-PRD-07: When Track stock is off, sales and documents shall not create stock movements for that product (services, made-to-order items).
- FR-PRD-08: Inactive products are hidden from checkout and product pickers but keep their history.
- FR-PRD-09: The product list shall filter by category, type, status, has/no shelf location and featured, search by name/SKU/barcode, show table or grid view, and support bulk set/clear location and bulk delete.
- FR-PRD-10: Products shall support CSV/Excel import and export and bulk image upload.
- FR-PRD-11: A product with stock or ledger history cannot be hard-deleted; it is deactivated instead.

**Categories and brands**

- FR-CAT-01: Categories form a tree (parent/child) with drag-to-reorder; each can carry a default tax rule inherited by its products.
- FR-CAT-02: Deleting a category or brand that has products shall first ask where to move those products. One system category, Uncategorized, cannot be deleted.
- FR-CAT-03: Categories and brands support import, export and (brands) bulk logo upload; each row shows its product count.

### 4.3 M3 — Units of measure

Every unit belongs to a measurement category with one base unit; conversion is a factor to that base.

| Category | Base unit | Example units and factors |
| --- | --- | --- |
| Count | Piece (pc) | Dozen = 12 pc; Case, Box, Pack = configurable (default 1 pc) |
| Weight | Kilogram (kg) | g = 0.001; mg = 0.000001; lb = 0.45359237; oz = 0.028349523; ton = 1000 |
| Volume | Litre (l) | ml = 0.001; US gal = 3.785411784; fl oz = 0.0295735296 |
| Length | Metre (m) | cm = 0.01; mm = 0.001; in = 0.0254; ft = 0.3048; yd = 0.9144 |
| Area, Time | Defined by user | — |

- FR-UOM-01: Each product has one stock unit; all ledger quantities are stored in it, to 4 decimal places.
- FR-UOM-02: A product may have a different default purchase unit; quantities received in it are converted to the stock unit on posting.
- FR-UOM-03: Conversion is allowed only within one measurement category.
- FR-UOM-04: CoreStock24 shall allow a product-specific pack factor (for example 1 case = 24 pc for this SKU) overriding the generic factor.
- FR-UOM-05: A unit in use by any product cannot be deleted.

### 4.4 M4 — Shelf locations and labels

A shelf location tells staff where a product is kept; it records place only, never quantity.

- FR-LOC-01: The company shall choose which coordinates it uses (Aisle, Rack, Shelf, Bin) and rename each; turning one off hides it without deleting data.
- FR-LOC-02: A product may have several locations per store, each with a type: Main shelf (exactly one per store; shown on labels and lists), Back stock, Refrigerated, Locked cabinet, Other.
- FR-LOC-03: Available Stock, Low stock, Batches and count sheets shall show the location so staff can find items.
- FR-LBL-01: Print labels shall let users add products and quantities, choose a sheet (24/30/40 per A4 sheet) or roll size (30×20 to 100×50 mm, or custom width/height), choose fields (name, SKU, price, barcode, shelf location) and open a print-ready page.

### 4.5 M5 — Stock adjustments

An adjustment manually moves stock up or down at one store (opening stock, recount, damage, expiry, theft, internal use) and is the only way to change on-hand outside a purchase, transfer, sale or count.

**Header:** store\*, date\*, reason (from picklist, optional), free-text reason, notes, auto number (for example `ADJ-2026-0001`).

**Lines:** product or variant (search, or scan with F8 / camera), direction In or Out, quantity (positive only), unit cost (In lines), line notes; batch number and expiry when the product tracks batches.

**Totals:** Total Stock In, Total Stock Out, Net change.

- FR-ADJ-01: Users shall save an adjustment as Draft (no stock effect) and Post it later; only Posted adjustments create ledger movements.
- FR-ADJ-02: Quantities are entered without minus signs; the direction field decides the sign.
- FR-ADJ-03: Posting shall create one movement per line of type Adjustment (or Opening when the reason is Opening stock entry), with qty, resulting balance, unit cost and a reference to the adjustment.
- FR-ADJ-04: An In line with a unit cost shall update the product’s moving average cost at that store (Section 6, BR-COST).
- FR-ADJ-05: An Out line on a stock-tracked product shall be blocked if it would take on-hand below zero, unless overselling is allowed and the user holds the permission.
- FR-ADJ-06: An In line on an oversold item shall first clear the negative balance; the user enters the full quantity physically received.
- FR-ADJ-07: Posted adjustments are read-only. Draft adjustments can be edited or deleted.
- FR-ADJ-08: The list shall filter by store, status (Draft / Posted), date range and search, and show number, date, store, reason, item summary, status and posted-by.
- FR-ADJ-09: Adjustments shall support CSV/Excel import (creating drafts for review) and export.
- FR-ADJ-10: Lines with Damaged, Expired or Theft reasons shall post their value to the shrinkage / write-off account when accounting is enabled.

**Adjustment reasons (configurable picklist)**

| Code | Name | Typical direction |
| --- | --- | --- |
| `physical_count` | Physical stock count correction | In or Out |
| `damaged` | Damaged goods | Out |
| `expired` | Expired goods | Out |
| `theft` | Theft / shrinkage | Out |
| `sample` | Sample / testing | Out |
| `internal_use` | Internal use | Out |
| `donation` | Donation | Out |
| `data_entry_error` | Data entry correction | In or Out |
| `opening_stock` | Opening stock entry | In |
| `other` | Other | In or Out |

- FR-RSN-01: Reasons have code (unique), name, sort order and active status; inactive reasons are hidden from new documents but kept on old ones.
- FR-RSN-02: A reason used on a posted document cannot be deleted, only deactivated.

### 4.6 M6 — Stock reconciliation (stock take)

A stock take compares a physical count with recorded stock at one store and, when posted, corrects every variance in a single document.

**Start a count:** store\* (one store per take), count date\*, optional name (for example “November full count” or “Beverages aisle”), notes. Number format `COUNT-{store}-{Ym}-{seq:04}` (for example `COUNT-MAIN-202611-0002`).

**Count sheet columns:** product, shelf location, expected (system on-hand when the take started), counted, variance (counted − expected), notes.

**Header KPIs:** lines, counted, lines with variance, net variance (qty and value).

1. User starts a take; the system adds every product that has a stock level row at that store to the count sheet.
2. Staff count, entering quantities by typing, or by scanning with F8 / camera in one of two modes: Enter count (scan then type the quantity) or Add 1 each (every scan adds one).
3. Users Save progress any number of times; the take stays Draft.
4. Users can Print count sheet (blind, without expected quantities, when configured).
5. A user with permission Posts the count; the system creates adjustment movements for every non-zero variance.
6. Alternatively the draft is Cancelled or deleted with no stock effect.

- FR-STK-01: Only one open (Draft) stock take per store shall be allowed at a time for the same scope, to prevent double correction.
- FR-STK-02: Expected quantity shall be frozen when the line is added. Movements that happen after that (sales during the count) shall be applied on posting so that posted on-hand = counted + movements since snapshot.
- FR-STK-03: Uncounted lines on post shall follow a setting: treat as zero, or leave unchanged (default: leave unchanged, with a warning listing them).
- FR-STK-04: Posting shall create movements of type Adjustment with reason Physical stock count correction, valued at current average cost, referencing the count number.
- FR-STK-05: Counts shall support importing counted quantities from CSV/Excel (by SKU or barcode) and exporting the sheet.
- FR-STK-06: The list shall filter by store, status (Draft / Posted / Cancelled) and date, and show number, name, date, store, items, status and by.
- FR-STK-07: Batch-tracked products shall be counted per batch.
- FR-STK-08: CoreStock24 shall support partial (cycle) counts scoped by category, location (aisle/rack/bin) or a product list.

### 4.7 M7 — Stock transfers

A transfer moves stock between two stores in two steps: stock leaves the source on Dispatch and arrives at the destination on Receive, with the goods In transit in between.

**Header:** from store\*, to store\* (must differ), transfer date\*, expected arrival date (optional), notes, auto number (for example `TRF-2026-0001`).

**Lines:** product or variant (search or F8 scan), quantity, unit cost (taken from the source store’s average cost at dispatch), batch (for batch-tracked items). On receipt: received qty and returned-to-source qty per line.

| Status | Meaning | Stock at source | Stock at destination |
| --- | --- | --- | --- |
| Draft | Being prepared; editable, deletable | Unchanged | Unchanged |
| In transit | Dispatched | Reduced (Transfer out) | Unchanged; shown as incoming |
| Received | Confirmed at destination | — | Increased (Transfer in) |
| Cancelled | Abandoned before dispatch | Unchanged | Unchanged |

- FR-TRF-01: Dispatch shall create a Transfer out movement per line at the source and lock the quantities.
- FR-TRF-02: Dispatch shall be blocked if any line exceeds available stock at the source (overselling does not apply to transfers).
- FR-TRF-03: Receive shall create a Transfer in movement per line at the destination, valued at the dispatched unit cost, and update the destination’s average cost.
- FR-TRF-04: The receiver may record received qty lower than dispatched. The shortfall is either returned to source (Transfer in back at the source) or written off as an adjustment with reason Damaged in transit / Theft.
- FR-TRF-05: A Draft may be cancelled; an In-transit transfer can only be completed (received or returned), never silently cancelled.
- FR-TRF-06: Batch and expiry shall travel with the stock: the destination receives the same batch numbers.
- FR-TRF-07: Orders in transit shall be counted on the dashboard and on Available Stock as “incoming” at the destination.
- FR-TRF-08: The list shall filter by source, destination, status and date and show number, date, from, to, items, status and by; CSV/Excel export.
- FR-TRF-09: CoreStock24 shall add a Request step (destination asks, source approves) ahead of Draft for warehouse-to-branch replenishment.

### 4.8 M8 — Batches and expiry

For products with Track batches or Track expiry on, stock is held per batch, and checkout picks the batch that expires soonest.

**Batch fields:** product/variant, store, shelf location, batch number, manufactured date, expiry date, on hand, purchase price, selling price, MRP, status.

| Status | Rule |
| --- | --- |
| Live | On hand > 0 and expiry later than the warning window |
| Expiring soon | Expiry within the warning window (configurable, default 30 days) |
| Expired | Expiry date has passed |
| Archived | On hand = 0 and archived by a user with `products.delete_batch` |

- FR-BAT-01: Batches are created when a purchase line, opening adjustment or transfer is received with a batch number; a batch number is required for batch-tracked products.
- FR-BAT-02: Product default expiry applies when a batch has none; batch expiry overrides it.
- FR-BAT-03: Sales, transfers, returns and Out adjustments of batch-tracked products shall record which batch moved.
- FR-BAT-04: When Pick the batch automatically at checkout is on, the till shall select the batch expiring soonest (FEFO); the cashier can change it on the cart line. When off, a batch picker opens on every scan.
- FR-BAT-05: Selling an expired batch shall be blocked unless the user holds `inventory.sell_expired`.
- FR-BAT-06: Overselling (negative stock) never applies to batch- or expiry-tracked products.
- FR-BAT-07: Pricing method setting: Product-based (sales use product/variant/store price for every batch) or Batch-wise (each batch carries its own purchase, selling and MRP). Switching to batch-wise fills missing batch prices from the product/store fallback and keeps existing positive batch prices.
- FR-BAT-08: The batches list shall have tabs All / Live / Expiring soon / Expired / Archived with counts, filter by store and search, and CSV/Excel export.
- FR-BAT-09: The scheduler shall send expiring-soon and expired alerts daily to users with inventory permission.
- FR-BAT-10: Only empty batches (on hand = 0) can be archived.

### 4.9 M9 — Stock ledger and available stock

The stock ledger (Stock Activity) is a read-only, append-only audit trail of every quantity change; Available Stock is the current balance per product per store derived from it.

**Movement types**

| Type | Created by | Sign |
| --- | --- | --- |
| Opening | Adjustment with reason Opening stock entry, or import | + |
| Adjustment | Posted adjustment or posted stock take | + or − |
| Purchase | Purchase received | + |
| Purchase return | Purchase return posted (Deduct stock on) | − |
| Sale | Completed sale (kits explode to components) | − |
| Return | Refund with Restock on | + |
| Transfer out | Transfer dispatched (source) | − |
| Transfer in | Transfer received (destination) or returned to source | + |
| Kitchen consumption | Restaurant recipe usage | − |
| Ingredient recovery | Restaurant cancellation returning ingredients | + |

**Movement fields:** timestamp, product/variant, store, batch, type, qty (signed, stock unit), balance after, unit cost, reference document number (clickable), user.

- FR-LED-01: Movements shall never be edited or deleted; a mistake is corrected only by a new document.
- FR-LED-02: Each movement shall store the running balance after it, so any past on-hand can be read without recalculation.
- FR-LED-03: Writing a movement and updating the stock level shall happen in one database transaction with a row lock on the stock level, so concurrent sales cannot lose updates.
- FR-LED-04: Stock Activity shall filter by store, type, date range and product search, and show totals: movements, units in, units out.

**Available Stock screen**

Columns: product (variant suffix), SKU, store, shelf location, on hand, reserved, average cost, reorder at, last change. KPIs: items, units in stock, stock value at cost, out of stock count. Row badges: Low (on hand ≤ reorder at) and Below zero.

- FR-LVL-01: A stock level row is created the first time a product gets a movement at a store (“Levels appear after the first adjustment, purchase or sale”).
- FR-LVL-02: Available = on hand − reserved. Reserved is increased by held carts and confirmed quotations and released when they complete or expire.
- FR-LVL-03: Reorder at is editable inline per store (`reorder_level_override`); on-hand is never editable here; changes go through an adjustment.
- FR-LVL-04: Stock value = Σ on hand × average cost, over rows with positive on hand; visible only with cost permission.
- FR-LVL-05: The screen shall filter by store and search, and export CSV/Excel.

### 4.10 M10 — Replenishment alerts

Low stock lists items to reorder; Oversold lists items that were sold past recorded stock and are now negative.

| View | Includes | Sort | Columns |
| --- | --- | --- | --- |
| Low stock | On hand ≤ reorder at (product or store override); badges Below threshold, Out of stock | Biggest deficit first | Product, SKU, store, location, on hand, reorder at, deficit |
| Oversold | On hand < 0 | Most oversold first | Product, SKU, store, on hand, oversold by, last movement |

- FR-ALR-01: Deficit = on hand − reorder at (shown negative).
- FR-ALR-02: Suggested order quantity = max(reorder quantity, reorder at − on hand + incoming) where incoming = open purchases and transfers in transit.
- FR-ALR-03: A Reorder all action on the dashboard shall create draft purchases grouped by each product’s preferred supplier (CoreStock24 adds preferred supplier to the product).
- FR-ALR-04: When stock is next received or an In adjustment posted for an oversold item, the oversold quantity is absorbed automatically by the incoming quantity.
- FR-ALR-05: The dashboard shall show live counts (auto-refresh every 30 s): low stock items, oversold items, orders in transit, plus a low-stock list.
- FR-ALR-06: The scheduler shall email a low-stock digest to inventory managers once a day.
- FR-ALR-07: Both views shall filter by store and export CSV/Excel.

### 4.11 M11 — Suppliers

Suppliers are the businesses CoreStock24 buys from; each carries identity, tax, payment terms and a running payable balance.

| Group | Fields |
| --- | --- |
| Profile | Name\*, code (auto, for example `S-000001`), business name, contact person, phone, email, active |
| Primary address | Address lines 1–2, city, state, postal code, country (used on POs and statements) |
| Tax | GSTIN, PAN, tax registration number |
| Commercial | Default currency, payment terms (net days), notes |

- FR-SUP-01: Supplier profile tabs: Overview (lifetime spend net of returns, outstanding, last order, supplier since, terms), Purchases, Returns, Statement, Payments.
- FR-SUP-02: Statement of account for a date range shall show opening balance, credits (purchases), debits (payments + returns), closing balance and a running balance per transaction.
- FR-SUP-03: A supplier with purchases cannot be deleted, only deactivated; inactive suppliers are hidden from new purchases.
- FR-SUP-04: The list shall show code, name, contact, phone, city, outstanding and status, with total payable as a KPI, and CSV/Excel export.

### 4.12 M12 — Purchases and receiving

A purchase records what was ordered from a supplier for one receiving store; receiving it adds stock, updates cost and creates the payable.

**Header:** supplier\*, receiving store\*, purchase date\*, due date (auto = purchase date + supplier terms; editable), supplier invoice number, currency\*, exchange rate to base currency, notes, invoice attachment (PDF/image/document, ≤ 10 MB). Number `PUR-{store}-{Ym}-{seq:04}`.

**Lines:** product/variant (search or F8 scan), qty, purchase unit, unit cost, discount %, tax, line total; batch number, manufactured and expiry dates, batch selling price and MRP for batch-tracked items.

**Totals:** subtotal, discount, tax, grand total, paid, balance due (recomputed by the server on save; the form shows a live preview).

| Status | Meaning |
| --- | --- |
| Draft | Editable, no stock or payable |
| Submitted | Sent to supplier; expected stock shown as incoming |
| Received | Goods posted to stock; payable created |
| Partially paid | Received, 0 < paid < total |
| Paid | Balance due = 0 |
| Cancelled | Abandoned before receipt |

- FR-PUR-01: Receive (`purchases.receive`) shall create a Purchase movement per line, converting purchase-unit qty to stock unit, at landed unit cost in base currency = unit cost × (1 − disc %) × exchange rate.
- FR-PUR-02: Receive shall update each product’s moving average cost at the receiving store (BR-COST-01).
- FR-PUR-03: On Receive, if any line is markup-managed, an Update selling prices using markup checkbox appears; its default comes from the pricing setting, and when ticked selling price = cost × (1 + markup %).
- FR-PUR-04: CoreStock24 shall support partial receipts (GRNs): each receipt records received qty per line; the purchase stays Partially received until all lines are received or the remainder is closed.
- FR-PUR-05: Received purchases are read-only; corrections use a purchase return or an adjustment.
- FR-PUR-06: The list shows number, supplier, receiving store, date, due, total, balance, status, with actions View, Create return, Record payment; KPIs total purchases, count, paid, outstanding; filters status, supplier, date; CSV/Excel export.
- FR-PUR-07: Overdue = due date passed and balance > 0; shown with a badge and in aged payables.

### 4.13 M13 — Purchase returns

A purchase return sends goods back to a supplier against a received purchase; stock and the outstanding balance are reversed automatically.

- FR-PRT-01: A return is created from a received purchase and lists its lines with received qty, return qty (default 0 = skip), unit cost and a Deduct stock toggle per line.
- FR-PRT-02: Return qty per line cannot exceed received qty minus quantities already returned.
- FR-PRT-03: Posting creates Purchase return movements for lines with Deduct stock on (off = credit only, for goods already written off) and reduces the supplier balance by the return total incl. tax.
- FR-PRT-04: If the purchase is already paid, the return amount becomes supplier credit usable on later payments.
- FR-PRT-05: Batch-tracked lines must name the batch returned.
- FR-PRT-06: Returns list: return number, purchase, supplier, date, total, status (Draft / Posted), filters and export.

### 4.14 M14 — Supplier payments

A supplier payment pays one or more purchases for one supplier and can be allocated manually or automatically oldest first.

**Fields:** supplier\*, store\*, payment date\*, method\* (Cash, Card, UPI, Bank Transfer, Cheque), reference (cheque no., UPI ID, bank ref; unique), notes, allocation per open purchase.

- FR-PAY-01: Allocation can be manual per purchase or Auto FIFO (oldest due first).
- FR-PAY-02: An amount above the sum of allocations becomes unallocated supplier credit (negative outstanding).
- FR-PAY-03: A cash payment is drawn from the open till; it is blocked if it exceeds the cash available in that till.
- FR-PAY-04: Each allocation updates the purchase’s paid amount and status (Partially paid / Paid).
- FR-PAY-05: A payment can be voided; voiding reverses its allocations and is logged.
- FR-PAY-06: List KPIs total paid, entries, suppliers; filters supplier, method, date.

### 4.15 M15 — Sales and refund integration

Sales reduce stock at the store where they are rung up, and refunds put stock back unless the goods are damaged; CoreStock24 must expose the same stock API to the POS or any sales channel.

**Sale**

- FR-SAL-01: Completing a sale shall create one Sale movement per stock-tracked line at the sale’s store, referencing the sale number (for example `SALE-MAIN-202612-0031`).
- FR-SAL-02: Kit lines shall create Sale movements for each component (component qty × kit qty), not for the kit.
- FR-SAL-03: Sold-by-weight items read the quantity from scale barcodes: prefix (usually 2) + PLU digits + optional skipped digits + value digits with implied decimals; the value is either weight or total price (weight = price ÷ unit price).
- FR-SAL-04: Stock policy setting Allow selling below available stock: when off, checkout is blocked at zero available; when on, only users with the Sell below available stock permission may take stock negative. Never applies to batch/expiry-tracked products.
- FR-SAL-05: Held (parked) carts and quotations reserve stock (FR-LVL-02); resuming and completing a held cart converts the reservation into a Sale movement.
- FR-SAL-06: Sales completed offline shall sync later; the server posts their movements in sale-time order, and conflicts (for example stock now insufficient) are recorded in the Sync log for retry or dismissal, never silently dropped.
- FR-SAL-07: Cost of goods sold per line = qty × average cost at the moment of sale (or batch purchase price under batch-wise pricing), stored on the sale line for margin reports.

**Refund (customer return)**

- FR-RFD-01: A refund selects lines and quantities from an original sale; refund qty cannot exceed sold qty minus already refunded.
- FR-RFD-02: Each line has Restock this line (default on). Restocked lines create Return movements at the original cost; non-restocked lines (damaged, scrap) create no movement.
- FR-RFD-03: A reason is picked from Return reasons; each reason has a Restocks by default flag that sets the line toggle’s default.
- FR-RFD-04: Refunds above the store threshold need `returns.create_above_threshold`; a completed refund can be voided by `returns.void`, which reverses its movements.

| Return reason | Restocks by default |
| --- | --- |
| Customer changed mind | Yes |
| Wrong item sold | Yes |
| Wrong size / variant | Yes |
| Defective / not working | No |
| Damaged in transit | No |
| Expired product | No |
| Pricing dispute | Yes |
| Duplicate billing | Yes |
| Exchange | Yes |
| Other | Yes |

### 4.16 M16 — Inventory reports, imports and exports

Reports read from the ledger and documents; each can be filtered by store and date, exported, saved and scheduled.

| Report | Content | Source in Hyper POS |
| --- | --- | --- |
| Available stock / valuation | On hand, reserved, avg cost, stock value by store, category | Available Stock |
| Low stock | Items at or below reorder level, deficit | Reports → Low stock |
| Oversold items | Negative stock to clear | Reports → Oversold items |
| Stock activity | All movements by type, product, store, date | Stock Activity |
| Batches & expiry | Live, expiring, expired batches with value | Batches & expiry |
| Sales by product / category | Qty, revenue, cost, margin | Reports |
| Top suppliers | Purchased, paid, balance owed | Reports |
| Supplier statement | Running payable balance | Supplier profile |
| CoreStock24 additions | Stock ageing, dead / slow movers, ABC analysis, inventory turnover, days of cover, shrinkage by reason, transfer in-transit ageing, stock-take variance history | New |

- FR-RPT-01: Each report shall have CSV and Excel export (`reports.export`).
- FR-RPT-02: Users can save a report’s filters (private or shared with the store, `reports.save_shared`) and schedule email delivery (`reports.schedule`).
- FR-RPT-03: Cross-store figures require `reports.cross_store`.
- FR-IMP-01: Import shall exist for products, categories, brands, adjustments and stock-take counts: upload CSV/XLSX → map columns → validate (row errors shown, nothing written) → confirm. Imported stock documents are created as Draft.
- FR-IMP-02: Every list screen shall export its current filtered result.

### 4.17 M17 — Inventory settings

| Setting | Options / rule |
| --- | --- |
| Pricing method | Product-based (default) or Batch-wise |
| Update selling prices on receive | Default state of the markup checkbox on Receive (off by default) |
| Allow overselling | Off / on (permission-gated); never for batch items |
| Auto batch pick at checkout | On = FEFO pick; off = picker every scan |
| Block expired batches | On by default; override by `inventory.sell_expired` |
| Expiring-soon window | Days before expiry (CoreStock24 default 30) |
| Stock location fields | Enable and rename Aisle, Rack, Shelf, Bin |
| Numbering | Format strings with `{store}`, `{Y}`, `{y}`, `{m}`, `{d}`, `{Ym}`, `{Ymd}`, `{seq}` / `{seq:04}`; must contain `{seq}`; reset is implied by the date part; changes apply only to new numbers |
| SKU format | Used only for blank SKUs; continues from the highest existing SKU in that format; `{store}` not allowed |
| In-store barcode prefix | 1–7 digits (default 20); must differ from the scale prefix |
| Weighing scale | Enable; prefix; PLU digits; digits to skip; value digits; value decimals; value is Weight or Total price; test barcode |
| Scheduler | One cron job that runs low-stock alerts, expiry alerts, scheduled reports and backups |

- FR-SET-01: Settings changes shall be audit-logged with old and new values and the user.
- FR-SET-02: A numbering format without `{seq}` shall be rejected; each document type keeps its own sequence per store and per reset period.

## 5. Data model

The model centres on `stock_levels` (one row per product-variant × store) and `stock_movements` (the append-only ledger); every stock document has a header table and a lines table. Field names follow Hyper POS where they were visible.

| Entity | Key fields | Relations |
| --- | --- | --- |
| stores | id, code (unique), name, store\_type, address, enforce\_shifts, discount\_threshold\_percent, tax\_inclusive\_pricing, is\_active, is\_default | has many stock\_levels, documents |
| units | id, code, name, unit\_category\_id, factor\_to\_base, is\_base | belongs to unit\_categories |
| unit\_categories | id, code, name (count, weight, volume, length, area, time) | has many units |
| categories | id, parent\_id, name, sort\_order, tax\_group\_id | tree; has many products |
| brands | id, name, logo | has many products |
| products | id, type (simple/variant/kit), name, sku (unique), barcode, category\_id, brand\_id, unit\_id, purchase\_unit\_id, selling\_price, cost\_price, mrp, markup\_percent, tax\_group\_id, is\_tax\_inclusive, track\_stock, sold\_by\_weight, scale\_plu, track\_batches, track\_expiry, expiry\_date, reorder\_level, reorder\_quantity, hsn\_code, pharmacy\_schedule, generic\_name, manufacturer, is\_active, is\_featured | has many variants, kit\_components, store\_prices, stock\_levels |
| product\_variants | id, product\_id, sku, barcode, attribute\_values (json), selling\_price, cost\_price, mrp | belongs to products |
| kit\_components | kit\_product\_id, component\_product\_id, component\_variant\_id, qty | — |
| store\_prices | product\_id, variant\_id, store\_id, selling\_price, cost\_price, mrp | blank = inherit |
| stock\_levels | product\_id, variant\_id, store\_id, on\_hand (dec 18,4), reserved, avg\_cost, reorder\_level\_override, last\_movement\_at | unique (product, variant, store) |
| product\_locations | product\_id, store\_id, type (main/back/refrigerated/locked/other), aisle, rack, shelf, bin | one main per product × store |
| batches | id, product\_id, variant\_id, store\_id, batch\_number, manufactured\_at, expires\_at, on\_hand, purchase\_price, selling\_price, mrp, archived\_at | unique (product, variant, store, batch\_number) |
| stock\_movements | id, occurred\_at, product\_id, variant\_id, store\_id, batch\_id, type, qty (signed), balance\_after, unit\_cost, reference\_type, reference\_id, reference\_number, user\_id | immutable |
| adjustment\_reasons | id, code, name, sort, is\_active | — |
| stock\_adjustments / \_lines | number, store\_id, adjustment\_date, reason\_code\_id, reason, notes, status, posted\_by, posted\_at / product, variant, batch, direction, qty, unit\_cost, notes | — |
| stock\_takes / \_lines | number, store\_id, take\_date, name, notes, status / product, variant, batch, location, expected\_qty, counted\_qty, variance, notes | — |
| stock\_transfers / \_lines | number, from\_store\_id, to\_store\_id, transfer\_date, expected\_arrival\_date, status, dispatched\_at, received\_at / product, variant, batch, qty, received\_qty, returned\_qty, unit\_cost | — |
| suppliers | id, code, name, business\_name, contact\_person, phone, email, address, country\_code, gstin, pan, tax\_registration\_number, default\_currency\_code, payment\_terms\_days, is\_active | has many purchases |
| purchases / \_lines | number, supplier\_id, store\_id, purchase\_date, due\_date, supplier\_invoice\_number, currency\_code, exchange\_rate\_to\_base, subtotal, discount, tax, total, paid, balance, status, attachment / product, variant, qty, unit\_id, unit\_cost, discount\_percent, tax, line\_total, batch fields, received\_qty | — |
| purchase\_returns / \_lines | number, purchase\_id, return\_date, total, status / purchase\_line\_id, qty, unit\_cost, deduct\_stock | — |
| supplier\_payments / \_allocations | supplier\_id, store\_id, payment\_date, payment\_method\_id, reference (unique), amount, unallocated, voided\_at / purchase\_id, amount | — |
| return\_reasons | code, name, restocks\_by\_default, sort | used by refunds |
| number\_sequences | document\_type, store\_id, period\_key, last\_seq | one row per type × store × period |

Quantities use decimal(18,4) so weighed and fractional items (for example 178.5) are exact; money uses decimal(18,4) internally and is rounded to currency decimals for display.

## 6. Business rules catalog

These rules apply across modules; each FR in Section 4 that touches stock must satisfy them.

### 6.1 Stock integrity

| ID | Rule |
| --- | --- |
| BR-STK-01 | On hand at a store = Σ signed qty of its movements. A nightly job recomputes and flags any stock level that disagrees. |
| BR-STK-02 | Only posted documents and completed sales/refunds create movements. Drafts never touch stock. |
| BR-STK-03 | Posted documents and movements are immutable. Corrections are new documents. |
| BR-STK-04 | On hand may go negative only through a sale when overselling is enabled and permitted. Adjustments Out, transfers and purchase returns are blocked at zero available. |
| BR-STK-05 | Batch- or expiry-tracked products can never go negative. |
| BR-STK-06 | Products with Track stock off create no movements. |
| BR-STK-07 | Kits hold no stock; their movements are posted against components. |
| BR-STK-08 | All ledger quantities are in the product’s stock unit; other units are converted on posting within the same measurement category. |
| BR-STK-09 | Every movement and stock level update for one document commits in a single transaction with row locks; a failure rolls back the whole document. |

### 6.2 Costing

CoreStock24 values stock at moving weighted average cost per product per store, as Hyper POS shows avg cost per store.

```latex
\text{avg}_{new} = \frac{q_{old} \cdot \text{avg}_{old} + q_{in} \cdot c_{in}}{q_{old} + q_{in}}
```

| ID | Rule |
| --- | --- |
| BR-COST-01 | Recalculate average cost on every incoming movement with a cost: purchase receipt, In adjustment with cost, transfer in, opening stock. |
| BR-COST-02 | If on hand before receipt is zero or negative, the new average cost equals the incoming unit cost. |
| BR-COST-03 | Outgoing movements (sale, Out adjustment, transfer out, purchase return) do not change average cost; they are valued at it. |
| BR-COST-04 | Customer returns come back at the cost stored on the original sale line. |
| BR-COST-05 | Purchase unit cost in base currency = unit cost × (1 − discount %) × exchange rate. Recoverable tax is excluded from cost. |
| BR-COST-06 | Under batch-wise pricing, each batch keeps its own purchase price, and COGS uses the batch’s price. |
| BR-COST-07 | Markup repricing: selling price = cost × (1 + markup % ÷ 100), applied on receive only when the checkbox is ticked. |

### 6.3 Documents and numbering

| ID | Rule |
| --- | --- |
| BR-DOC-01 | Every document number is unique per type and generated at save from its format; numbers are never reused, even when a draft is deleted. |
| BR-DOC-02 | A transfer’s source and destination stores must differ, and both must be active. |
| BR-DOC-03 | A purchase return’s qty per line ≤ received − already returned. |
| BR-DOC-04 | A refund’s qty per line ≤ sold − already refunded. |
| BR-DOC-05 | Purchase due date defaults to purchase date + supplier payment terms. |
| BR-DOC-06 | Purchase status moves to Partially paid / Paid automatically from allocated payments and returns. |
| BR-DOC-07 | Supplier payment references are unique per supplier and method. |
| BR-DOC-08 | Inactive stores, products, suppliers and reasons cannot be selected on new documents. |

### 6.4 Replenishment and expiry

| ID | Rule |
| --- | --- |
| BR-REP-01 | Effective reorder level = store override if set, else product reorder level. |
| BR-REP-02 | Low stock when on hand ≤ effective reorder level and the reorder level > 0; Out of stock when on hand ≤ 0. |
| BR-REP-03 | Oversold when on hand < 0; oversold by = −on hand. |
| BR-EXP-01 | FEFO: the batch with the earliest expiry is consumed first (ties: oldest received). |
| BR-EXP-02 | Expired batches are blocked from sale and transfer unless overridden by `inventory.sell_expired`; they remain countable and can be written off by adjustment. |

## 7. Non-functional requirements

| ID | Area | Requirement |
| --- | --- | --- |
| NFR-01 | Performance | List screens return the first page (25 rows default, selectable page size) in under 1 s for 100,000 products and 5 million movements. |
| NFR-02 | Performance | Posting a 500-line document completes in under 5 s. |
| NFR-03 | Concurrency | No lost updates under concurrent sales on the same SKU (row locking or optimistic versioning on stock\_levels). |
| NFR-04 | Offline | POS sales made offline sync later in order; failures go to a sync log with retry and dismiss. |
| NFR-05 | Audit | Every create, post, void, delete and settings change is logged with user, time, store and before/after values; retained 7 years. |
| NFR-06 | Security | Role-based permissions on every endpoint; store scoping; cost data hidden without permission; per-device sign-in policy. |
| NFR-07 | Multi-tenancy | Each company’s data is isolated; subscription limits (stores, users, products) enforced. |
| NFR-08 | Usability | Barcode scanning by USB scanner and phone camera (F8 shortcut) on every line-item form; keyboard-first entry. |
| NFR-09 | Localization | Multi-language UI; regional date/time format; base currency with symbol placement, decimals and separators; per-purchase foreign currency. |
| NFR-10 | Data exchange | CSV and XLSX import/export on all master and list screens; REST API for products, stock levels and movements. |
| NFR-11 | Reliability | Scheduled and on-demand backups with download; a single cron drives alerts, scheduled reports and backups, with a health check. |
| NFR-12 | Precision | Quantities and costs stored to 4 decimals; rounding only at display and document totals. |
| NFR-13 | Responsiveness | Admin screens usable on tablet; count sheets and receiving usable on phone. |

## 8. Gaps and recommended enhancements for CoreStock24

Hyper POS covers store-level retail inventory well; a warehouse product needs location-level stock, inbound/outbound workflows and stronger validation. Items are ranked by priority for the first release.

| Priority | Enhancement | Why |
| --- | --- | --- |
| P1 | Warehouse store type with bin-level stock (quantity per aisle/rack/shelf/bin, not just a label) | Hyper POS locations record place only; a warehouse must know how much is in each bin. |
| P1 | Partial receipts (GRN) against a purchase, with over/under-receipt tolerance | Purchases are received in one step today. |
| P1 | Preferred supplier, supplier SKU and last purchase cost per product | Needed for Reorder all and purchase suggestions. |
| P1 | Transfer request and approval step; reason codes for transfer shortfalls | Branch replenishment from a central warehouse. |
| P1 | Validation guards: warn when a reorder level exceeds 10× average monthly sales, when a received cost differs from last cost by more than 50%, and when variant cost differs sharply from its parent | Demo data shows a reorder level of 10,020 on an item holding 178.5, and a variant avg cost of $15.00 beside a $1.59 sibling. |
| P1 | Recipe / BOM consumption for made items, so prepared dishes stop going negative | 14 of 14 oversold items in the demo are restaurant dishes with no stock received. |
| P2 | Put-away tasks after receipt and pick lists / pick-pack for transfers and orders | Standard warehouse flow. |
| P2 | Cycle counting schedules (ABC-based) and blind counts | Reduces full-store counts. |
| P2 | Landed cost allocation (freight, duty) across purchase lines | Accurate average cost for imports. |
| P2 | Serial number tracking | Electronics and high-value items. |
| P2 | Reservation for B2B / online orders with allocation by store | Multi-channel selling. |
| P2 | Stock ageing, dead stock, ABC, turnover and days-of-cover reports | Planning beyond low-stock alerts. |
| P3 | Min/max and lead-time based auto-replenishment with demand forecast | Automated purchasing. |
| P3 | Handheld / mobile scanner app for receiving, counting and picking | Floor productivity. |
| P3 | Webhooks and REST API for stock changes | Integration with e-commerce and ERP. |

### 8.1 Open questions

- [ ] Costing: is moving weighted average acceptable for all clients, or is FIFO costing required for some markets?
- [ ] Should uncounted lines in a stock take be treated as zero or left unchanged by default?
- [ ] Is overselling ever allowed in a Warehouse-type store?
- [ ] Does CoreStock24 keep the restaurant module, or only its stock effects (kitchen consumption, ingredient recovery)?
- [ ] What expiring-soon window (days) should be the default per category (fresh vs. dry goods)?

## 9. Technology stack and open-source architecture

CoreStock24 ships as a free, self-hostable open-source core under AGPL-3.0, and revenue comes from paid deployment, managed hosting, support and custom feature work built on a plugin system rather than forks.

### 9.1 Editions and business model

The Community edition is complete enough for a real shop to run on it for free; paid revenue comes from saving businesses time (deployment, hosting, migration) and from building what they specifically need.

| Edition | What it includes | License | Price |
| --- | --- | --- | --- |
| Community | All modules in Sections 4.1–4.17: multi-store stock, adjustments, stock takes, transfers, batches and expiry, purchases, suppliers, returns, core reports, REST API, webhooks, Docker install | AGPL-3.0 | Free |
| Business add-ons | Paid plugins built on request or sold as packs: bin-level warehouse (put-away, picking), partial GRN, landed cost, serial numbers, advanced reports (ABC, ageing, forecast), approval workflows, SSO/SAML, audit export | Commercial plugin license | Per plugin or per store, yearly |
| Managed cloud | CoreStock24 hosted and operated by you: backups, updates, monitoring, uptime commitment | Service agreement | Monthly per company or per store |

**Revenue streams**

| Service | What the customer gets | Pricing model |
| --- | --- | --- |
| Installation and setup | Server or cloud setup, domain, SSL, email, store/user/permission configuration | One-time fee |
| Data migration | Import products, opening stock, suppliers and balances from Excel or another POS (including CorePOS24) | One-time fee by data size |
| Managed hosting | Hosted instance with daily backups, updates and monitoring | Monthly subscription |
| Support plans | Response-time commitment, bug-fix priority, upgrade help | Yearly, tiered (Basic / Priority) |
| Feature enhancement | Custom modules, reports, integrations (e-commerce, accounting, ERP), built as plugins | Fixed quote or hourly; optional yearly maintenance |
| Training | Staff onboarding for cashiers, store keepers and managers | Per session or per site |
| Hardware bundles | Barcode scanners, label printers, scales pre-configured | Margin on resale |

- Custom features built for one client may be kept private for that client or, with agreement, released into Community or a paid pack; the contract states which.
- Pricing figures are a business decision to set per market (BDT for Bangladesh, USD for export); they are deliberately not fixed in this SRS.

### 9.2 Technology stack

The backend is Laravel (PHP) on PostgreSQL, with React for the web admin and Expo for the mobile app. Laravel brings a large, affordable developer pool (strong in Bangladesh and South Asia), first-party queues, scheduler, real-time and auth packages, and Composer packages as a natural plugin format.

| Layer | Choice | Reason |
| --- | --- | --- |
| Backend framework | Laravel 13 on PHP 8.4 | Mature business-app framework; long support window; easy hiring |
| App server | Laravel Octane on FrankenPHP (PHP-FPM + Nginx also supported) | High throughput for API and scanners; simple single-binary container |
| Database | PostgreSQL | ACID transactions and row locks for the ledger; partitioned movements table |
| ORM and migrations | Eloquent + Laravel migrations | Versioned schema; ledger writes in `DB::transaction` with `lockForUpdate()` |
| Domain structure | Modules under `modules/` (Catalog, Stock, Transfers, Batches, Procurement, Reports), each with Actions, Models, Policies, Events | Business rules in single-purpose Action classes, reused by web, API, jobs and plugins |
| Validation and DTOs | Form Requests + spatie/laravel-data | One definition per document, shared by web and API |
| API contract | Versioned REST (`/api/v1`) + OpenAPI generated with Scramble, webhooks | Any language can integrate; CorePOS24 uses the same public API |
| Auth | Laravel Fortify (web sessions, 2FA) + Sanctum (API and mobile tokens); Socialite for OAuth/OIDC SSO | First-party, self-hosted |
| Permissions | spatie/laravel-permission with the keys in Section 3 | Proven role/permission model, store scoping via policies |
| Web admin | React 19 + TypeScript via Inertia, Tailwind CSS, shadcn/ui, TanStack Table | SPA feel without a separate admin API; Laravel’s official React starter kit as base |
| Background jobs | Laravel queues on Redis / Valkey, monitored with Horizon; database driver for minimal installs | Posting, imports, alerts, scheduled reports |
| Scheduler | Laravel scheduler (one cron entry or `schedule:work` container) | Expiry alerts, low-stock digest, backups |
| Real-time | Laravel Reverb (WebSockets) + Echo | Live stock levels and dashboard counts |
| Search | Laravel Scout: database engine by default, Meilisearch optional | Small installs need no extra service |
| Files | Laravel filesystem on S3-compatible storage; MinIO in self-hosted bundle | Invoices, images, exports |
| Mobile app | Expo (React Native) + SQLite offline store, using the REST API | Receiving, counting, picking with camera or rugged scanner |
| i18n | Laravel `lang/` + react-i18next; Bangla and English shipped | Community can add languages |
| Observability | Laravel Pulse, structured logs, OpenTelemetry; Sentry optional | Supports managed-hosting SLAs |
| Quality and testing | Pest (unit, feature, ledger tests on real PostgreSQL), Larastan, Pint, Rector; Playwright e2e | Ledger rules tested against a real database |
| Docs | Starlight (Astro) + generated OpenAPI reference | Public docs site drives adoption |

### 9.3 Architecture

CoreStock24 is a modular monolith: one API process and one worker process share the same core domain package, and every client (including CorePOS24) uses the same public API.

*Diagram: Every client goes through one API; all business rules live in the core (Runtime architecture · clients, API, core, plugins, data stores)*

Plugins run inside the API and worker but change stock only through core document services, so ledger rules hold whatever is installed. The worker and API scale horizontally behind a load balancer; PostgreSQL is the only stateful store that must be backed up for recovery.

### 9.4 Repository structure

One public monorepo holds everything AGPL; commercial plugins live in separate private repositories and install as packages, so the public repo never contains paid code.

```
corestock24/                    # public, AGPL-3.0 (Laravel application)
├── app/                        # Kernel-level code: Http middleware, Providers, Console
├── modules/                    # Domain modules, each self-contained
│   ├── Core/                   # Ledger, costing, numbering, plugin hooks
│   ├── Catalog/                # products, variants, kits, units, locations
│   ├── Stock/                  # movements, levels, adjustments, stock takes
│   ├── Transfers/
│   ├── Batches/
│   ├── Procurement/            # suppliers, purchases, returns, payments
│   └── Reports/
│       └── (each module) Actions/ Models/ Data/ Http/ Policies/
│                         Events/ Jobs/ Database/Migrations/ routes/ Tests/
├── resources/js/               # React + Inertia admin: pages/, components/, layouts/
├── routes/                     # web.php (Inertia), api.php (/api/v1), channels.php
├── database/                   # core migrations, demo seeders (sample grocery chain)
├── lang/                       # en, bn, ...
├── config/
├── packages/
│   └── plugin-sdk/             # Composer package (MIT): contracts, hooks, UI slots
├── plugins/                    # free community plugins (e.g. corepos24-connector)
├── mobile/                     # Expo scanner app (receive, count, pick)
├── docs/                       # Starlight docs site
├── deploy/
│   ├── docker/                 # Dockerfile (FrankenPHP), docker-compose.yml, .env.example
│   ├── helm/                   # Kubernetes chart
│   └── scripts/                # backup, restore, upgrade, rollback
├── tests/                      # Pest: Feature/, Unit/, Ledger/; e2e/ (Playwright)
├── composer.json  package.json
├── LICENSE                     # AGPL-3.0
├── TRADEMARK.md
├── CONTRIBUTING.md             # includes CLA instructions
├── SECURITY.md
└── CODE_OF_CONDUCT.md

corestock24-pro/                # private, commercial license (private Composer registry)
└── plugins/                    # warehouse-bins, landed-cost, serials, sso, forecast ...
```

- `modules/*/Actions` hold all business rules from Sections 4 and 6 as single-purpose classes (for example `PostAdjustment`, `ReceivePurchase`, `DispatchTransfer`). Controllers, API endpoints, queued jobs and plugins call the same Actions, so a rule is never written twice.
- `modules/Core` owns the only code allowed to write `stock_movements`; every other module posts through it.
- Paid plugins are Composer packages served from a private registry (Satis or Private Packagist) and installed with `composer require`.

### 9.5 Licensing

The core uses AGPL-3.0 with dual licensing: anyone may use and modify it freely, but anyone who offers a modified version as a hosted service must publish their changes, while customers who need different terms buy a commercial license from you.

| Item | Decision | Why |
| --- | --- | --- |
| Core license | AGPL-3.0-only | Stops a competitor from hosting a closed fork and competing with your managed cloud |
| Commercial license | Offered by the copyright holder (your company) | For clients who want to modify the core without publishing changes, and to cover paid plugins |
| Contributor License Agreement (CLA) | Required for every external pull request (CLA bot on GitHub) | You must hold rights to all code to offer the commercial license; without a CLA dual licensing breaks |
| Paid plugins | Commercial plugin license, delivered from the private registry | Revenue from feature packs |
| Free plugins and SDK | `plugin-sdk` under MIT | Lets partners and clients build integrations without AGPL concerns about their own systems |
| Trademark | Name and logo registered; `TRADEMARK.md` allows use for unmodified builds only | Forks must rename, so “official” support and hosting stay yours |
| Dependencies | Only MIT, Apache-2.0, BSD, ISC, MPL-2.0 or other AGPL-compatible licenses; checked in CI | Keeps the distribution legally clean |
| File headers | `SPDX-License-Identifier: AGPL-3.0-only` on every source file | Clear license per file |

- Whether a proprietary plugin loaded into an AGPL process is a derivative work is legally unsettled. Selling paid plugins together with a commercial license for the core (possible because the CLA gives you full rights) removes that doubt for paying customers.
- These are design recommendations, not legal advice; have the license, CLA and trademark policy reviewed by a lawyer before the first public release.

### 9.6 Extension model

Every paid feature and client customisation is built as a plugin against stable extension points, so clients stay on the official core and receive upgrades without merge work.

| Extension point | What a plugin can do | Example |
| --- | --- | --- |
| Data | Add tables (own migrations, prefixed names) and custom fields on core entities | Serial numbers table; “Supplier rating” field |
| Domain hooks | Run code before/after document events: `purchase.beforeReceive`, `stock.movementPosted`, `transfer.dispatched`, `stockTake.posted` | Landed-cost allocation before receive |
| Validators | Add or veto rules on a document before posting | Block transfers above a value without approval |
| API | Register new REST routes under `/api/plugins/<name>` and webhook events | Shopify stock sync endpoint |
| Jobs | Register scheduled or queued jobs | Nightly demand forecast |
| UI slots | Add menu items, pages, tabs on product/purchase screens, dashboard widgets, report types | Bin map page; ABC report |
| Permissions | Declare new permission keys that appear in the role editor | `bins.putaway` |
| Settings | Declare a settings panel stored per company | Forecast horizon in days |

- FR-PLG-01: Plugins are Composer packages with a Laravel service provider, and declare a manifest in composer.json (name, version, compatible core range, permissions, migrations, license key requirement).
- FR-PLG-02: Core refuses to load a plugin whose compatible range excludes the running core version.
- FR-PLG-03: Paid plugins verify a signed license key offline (no phone-home required), so they work on air-gapped client servers.
- FR-PLG-04: Plugins cannot write to `stock_movements` directly; they must post through core document services so ledger rules (Section 6) always hold.
- FR-PLG-05: Disabling a plugin keeps its data and hides its UI; uninstalling asks before dropping its tables.
- The plugin API follows semantic versioning; a breaking change waits for a core major release and is announced one minor release ahead.

### 9.7 Deployment

The same container images serve every deployment, from a single shop server to your managed multi-tenant cloud; only configuration changes.

| Option | For | How | Who runs it |
| --- | --- | --- | --- |
| Single server (Docker Compose) | 1–5 stores, self-hosted | `docker compose up -d` starts app (FrankenPHP/Octane serving web and API), Horizon worker, scheduler, Reverb, PostgreSQL, Redis, MinIO, Caddy (auto HTTPS) | Client, or you as a paid installation |
| Local LAN server | Shops with unreliable internet | Same Compose bundle on a mini PC in the shop; optional sync to cloud for head-office reports | You (install + support plan) |
| Managed cloud | Clients who want no IT work | Multi-tenant: one deployment, tenant isolation by `tenant_id` + PostgreSQL row-level security; or a dedicated instance for larger clients | You (subscription) |
| Kubernetes (Helm) | Large retailers, distributors, enterprises | Helm chart with horizontal scaling of api and worker, managed PostgreSQL | Client IT or you under contract |

**Starting server sizes** (to be confirmed by load tests, NFR-01)

| Size | Typical client | vCPU | RAM | Disk |
| --- | --- | --- | --- | --- |
| Small | 1–2 stores, < 5,000 SKUs | 2 | 4 GB | 40 GB SSD |
| Medium | 3–10 stores, < 50,000 SKUs | 4 | 8 GB | 100 GB SSD |
| Large | 10+ stores or a warehouse | 8+ (API and DB on separate hosts) | 16 GB+ | 250 GB+ SSD |

**Operations requirements**

- FR-OPS-01: Configuration only through environment variables (`.env.example` documents each); no code edits to deploy.
- FR-OPS-02: Database migrations run automatically on start-up, inside a transaction, and the app refuses to start on a failed migration.
- FR-OPS-03: `deploy/scripts/upgrade` takes a backup, pulls the new image tag, migrates and health-checks; `rollback` restores the previous tag and backup.
- FR-OPS-04: Nightly `pg_dump` plus file-storage sync to an off-site S3 bucket, 30 daily and 12 monthly copies by default; managed cloud adds continuous WAL archiving for point-in-time recovery.
- FR-OPS-05: `/health` and `/ready` endpoints for load balancers and uptime monitors.
- FR-OPS-06: Images published to GitHub Container Registry for `linux/amd64` and `linux/arm64` (runs on cheap ARM servers and mini PCs).
- FR-OPS-07: A demo seed (a sample grocery chain, like the Sunrise Grocers demo) can be loaded with one command for sales demos.

### 9.8 Release and community process

Predictable releases and a welcoming contributor process are what make businesses trust an open-source product enough to pay for services around it.

| Topic | Rule |
| --- | --- |
| Versioning | Semantic versioning; a minor release monthly, a major release at most yearly |
| Long-term support | Each major gets security fixes for 18 months; managed-cloud and support-plan clients are upgraded by you |
| Branches | `main` always releasable; feature branches + pull requests; release tags build images automatically |
| CI checks | Pint, Larastan, TypeScript check, Pest unit and ledger tests on real PostgreSQL, e2e (Playwright), license scan, CLA check, migration dry-run |
| Security | `SECURITY.md` with a private reporting address; fixes released before disclosure; dependency updates automated (Renovate) |
| Contributions | Issue templates, “good first issue” labels, CLA bot, code owners per module |
| Roadmap | Public GitHub project board; paid-client requests that suit everyone are prioritised into Community |
| Community | GitHub Discussions for help; a showcase of businesses using CoreStock24; partner programme for local implementers |
| Telemetry | Off by default; opt-in anonymous install count only |

**Launch checklist**

- [ ] Final product name chosen and trademark filed (CoreStock24 or other)
- [ ] Lawyer review of AGPL notice, CLA and trademark policy
- [ ] Public repo, docs site and demo instance live
- [ ] Docker Compose install verified on a clean server in under 15 minutes
- [ ] CorePOS24 connector plugin released
- [ ] Service price list and support plan terms published
