# Lot-wise garment stock, cost and price Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every garment lot (one size of one production / opening entry) carries its own number, cost and wholesale price; garment stock, sales and COGS run per lot.

**Architecture:** A `lots` table and a `lot_id` on every garment stock movement, sales order line and transfer line. The shared item picker (`ResolvesStockItems`) offers garments as lots (`lot-{id}`), so Sales Order, Transfer, Adjustment and Internal Consumption pick up lots through one change. A guard in `StockMovement::creating` refuses a finished-good movement without a lot.

**Tech Stack:** Laravel 12, Blade, Alpine.js, SQLite, JsBarcode (CODE128).

**Spec:** `docs/superpowers/specs/2026-12-24-lot-wise-stock-and-pricing-design.md`

## Global Constraints

- Lot numbers: `{product sku}-{NN}` per production, `{product sku}-{NN}-{SIZE}` per size; `NN` two digits per product, growing past 99. Size suffix = `Str::upper(Str::slug($variant->label))`, `STD` for an item without sizes.
- `CUT-` numbering is removed everywhere.
- Fabric & accessories never get lots and keep average cost.
- Every finished-good `StockMovement` has a `lot_id`; a finished-good movement without one throws.
- Out movements of a lot are valued at `lots.unit_cost`.
- Data is wiped with `php artisan migrate:fresh --seed` at the end; no data migration.
- Run tests with `php artisan test`; the 5 `ProfileTest` failures are pre-existing.
- Commit only when the user asks (user rule) — the "Commit" steps below are checkpoints: stage nothing, just keep the suite green.

## Review Focus

- The same lot number typed in Opening Quantity for a different item/size → refused with a clear error, not a second lot with the same number. (Task 4 test)
- Delivering a sales order whose lot has less stock at the site than ordered → refused naming the lot. (Task 6 test)
- Scanning a lot number that does not exist, or that belongs to another item type → "Lot not found" next to the scan box, nothing added. (Task 6 test via the lookup endpoint)
- Blister/Poly on a cutting lot with costing but no price → allowed; stock enters at cost, lot price stays null. (Task 3 test)
- Two cuttings of the same product → `-01`, `-02`; a product whose code later changes keeps its old lots' numbers. (Task 2 test)

---

### Task 1: Lot model, columns and the guard

**Files:**
- Create: `database/migrations/2026_12_24_000001_create_lots_table.php`, `app/Models/Lot.php`
- Modify: `app/Models/StockMovement.php`, `app/Models/SalesOrderItem.php`, `app/Models/StockTransferItem.php`
- Test: `tests/Feature/LotTest.php`

**Interfaces:**
- Produces:
  - table `lots`: `id, lot_no (unique), base_no, product_id, product_variant_id null, production_order_id null, source ('production'|'opening'|'purchase'), unit_cost decimal(14,4) null, price decimal(14,2) null, timestamps`
  - `lot_id` nullable FK on `stock_movements`, `sales_order_items`, `stock_transfer_items`
  - `Lot::nextBaseNo(Product $p): string` — `"{$p->sku}-NN"`, NN = 1 + highest NN among that product's lots' `base_no`
  - `Lot::numberFor(string $baseNo, ?ProductVariant $v): string`
  - `Lot::balanceAt(int $siteId): float`, `Lot::balancesAt(int $siteId, array $lotIds): Collection<lotId, float>`
  - relations `product`, `productVariant`, `productionOrder`, `movements`; accessor `label` (`"{$lot_no} · {name} · {size}"`)
  - `StockMovement` fillable `lot_id`, relation `lot()`; `creating` throws `InvalidArgumentException` when the product is `finished_good` and `lot_id` is null

- [ ] **Step 1: Write failing tests** — `next_base_no_counts_per_product` (`P-001-01`, then `P-001-02`; another product starts at `-01`), `number_for_appends_size` (`P-001-01-16-18-20`, `P-001-01-STD` without variant), `balance_at_sums_lot_movements_per_site`, `garment_movement_without_lot_is_refused`, `fabric_movement_without_lot_is_allowed`.
- [ ] **Step 2: Run** `php artisan test --filter=LotTest` → FAIL (class Lot not found).
- [ ] **Step 3: Implement migration, model, StockMovement guard.**
- [ ] **Step 4: Run** `php artisan test --filter=LotTest` → PASS.
- [ ] **Step 5: Run full suite.** Existing tests that create finished-good movements without a lot now fail; note them — Tasks 2–7 fix their flows, and fixtures that write movements directly get a `Lot` created in the test.

### Task 2: Cutting and production numbering

**Files:**
- Modify: `app/Models/Cutting.php` (drop `nextNumber`), `app/Http/Controllers/Admin/CuttingController.php:150-230`, `app/Http/Controllers/Admin/ProductionOrderController.php` (`store`)
- Test: `tests/Feature/CuttingTest.php` (existing — update numbers), add to `LotTest`

**Interfaces:**
- Consumes: `Lot::nextBaseNo`, `Lot::numberFor`
- Produces: `cuttings.cutting_no` = base no (`P-001-01`); each size's `production_no` = lot no; one `Lot` row per size with `production_order_id`, `source='production'`, cost and price null.

- [ ] **Step 1: Tests** — `cutting_is_numbered_from_product_code` (`cutting_no === 'P-001-01'`, production nos `P-001-01-16`, lots exist with matching `lot_no` and `production_order_id`), `second_cutting_of_same_product_is_02`, `single_production_order_uses_lot_numbering`.
- [ ] **Step 2: Run** → FAIL (`CUT-000001`).
- [ ] **Step 3: Implement** in the cutting `store` transaction and the non-cutting production order `store`.
- [ ] **Step 4: Run** `php artisan test --filter="CuttingTest|LotTest|ProductionOrder"` → PASS.

### Task 3: Price on costing, finished goods into the lot

**Files:**
- Modify: `CuttingController::editCosting/updateCosting`, `resources/views/admin/cuttings/costing.blade.php`, `ProductionOrderController::postFinishedGoods`, `app/Models/ProductionOrder.php` (`lot()` hasOne)
- Test: `tests/Feature/CuttingCostingTest.php` (or the existing costing test file)

**Interfaces:**
- Produces: `updateCosting` accepts `price` (nullable numeric ≥0) saved to `lot.price`; a locked costing page still shows a price-only form posting to `lots.update` (Task 7). `postFinishedGoods` sets `lot.unit_cost` (first time) and writes the movement with `lot_id`.

- [ ] **Step 1: Tests** — `costing_saves_wholesale_price_on_lot`, `blister_stocks_into_lot_at_costing` (movement `lot_id` = lot, `unit_cost` = costPerPiece, `lot.unit_cost` set), `blister_without_price_is_allowed`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement**; price input under the cost total ("Wholesale price / pc"), with margin shown live.
- [ ] **Step 4: Run** → PASS.

### Task 4: Opening Quantity makes lots

**Files:**
- Modify: `app/Http/Controllers/Admin/InitialStockController.php`, `resources/views/admin/stock/initial.blade.php`
- Test: `tests/Feature/OpeningQuantityTest.php`

**Interfaces:**
- Produces: garment entry accepts `lot_no` (base, optional) and `sizes[i][price]`; per size lot no = `Lot::numberFor(base, variant)`, base = typed or `Lot::nextBaseNo`. Existing lot with same number + same product/variant → movement added at that lot's cost; same number on another product/variant → validation error on `lot_no`.

- [ ] **Step 1: Tests** — `opening_garment_creates_lot_with_cost_and_price`, `blank_lot_no_gets_next_number`, `same_lot_no_same_size_adds_to_lot`, `same_lot_no_other_item_is_refused`, materials test unchanged.
- [ ] **Step 2–4:** run → FAIL, implement (price column in the size table), run → PASS.

### Task 5: Lots in the shared picker

**Files:**
- Modify: `app/Http/Controllers/Concerns/ResolvesStockItems.php`
- Test: `tests/Feature/LotPickerTest.php`

**Interfaces:**
- Produces:
  - `stockItemOptions(...)`: for `finished_good` products emits one option per lot: `id "lot-{id}"`, `name "{lot_no} · {product} · {size}"`, `lot_no`, `unit`, `balance` (at site), `cost` (lot cost), `price` (lot price). Raw materials unchanged.
  - `resolveItem(string): array` returns `[Product, ?ProductVariant, ?Lot]` (third element null for non-lot items; callers destructuring two still work).
  - `lotCost(Lot $lot): float`.

- [ ] **Step 1: Tests** — options for a garment list its lots with balance/price; `resolveItem('lot-5')` returns product, variant, lot; inactive product's lots excluded.
- [ ] **Step 2–4:** FAIL → implement → PASS.

### Task 6: Sales order by lot, scan, lot COGS

**Files:**
- Modify: `SalesOrderController` (`create/store/deliver`), add `lookupLot` (GET `sales-orders/lot-lookup?site_id&lot_no` → JSON option or 404), `routes/web.php`, `resources/views/admin/sales-orders/create.blade.php`, `show.blade.php` (lot no on lines), `resources/js/app.js` (`saleCart.scan()`)
- Test: `tests/Feature/SalesOrderLotTest.php`; update existing sales order tests

**Interfaces:**
- Consumes: Task 5 options and `resolveItem`.
- Produces: `sales_order_items.lot_id` required for every line; deliver checks `Lot::balanceAt(site)` and costs at `lot.unit_cost`.

- [ ] **Step 1: Tests** — `order_line_is_a_lot_and_takes_typed_price`, `deliver_costs_at_lot_cost` (COGS voucher = qty × lot cost, two lots different costs), `deliver_refuses_more_than_lot_stock`, `lookup_finds_lot_by_number`, `lookup_unknown_lot_404`.
- [ ] **Step 2–4:** FAIL → implement → PASS. Scan box: text input autofocus, Enter → fetch lookup → `addItem(opt)` or `quantity += 1` if already a line; error text under the box.

### Task 7: Transfers, adjustments, internal consumption, purchases; Lots page and barcode

**Files:**
- Modify: `StockTransferController` (create options, store, receive carry `lot_id`), `StockAdjustmentController`, `InternalConsumptionController`, `PurchaseController` (garment line → new lot `source='purchase'`, cost = price paid)
- Create: `app/Http/Controllers/Admin/LotController.php` (`index`, `show`, `update` price), views `resources/views/admin/lots/{index,show}.blade.php`, routes, sidebar link "Lots" under Inventory (permission `inventory.view`, update `inventory.edit`)
- Modify: `ProductController::barcode` + `resources/views/admin/products/barcode.blade.php` → lot labels (value `lot_no`, format CODE128, name, size, price); `?lot=ID` preselects
- Test: `tests/Feature/LotFlowsTest.php`; update existing transfer/adjustment/consumption tests

- [ ] **Step 1: Tests** — `transfer_moves_lot_between_sites` (balanceAt both sites after receive), `adjustment_out_uses_lot_cost`, `garment_purchase_creates_lot`, `lots_index_lists_stock_per_site`, `lot_price_can_be_updated_after_stock`.
- [ ] **Step 2–4:** FAIL → implement → PASS.

### Task 8: Garment form without prices, barcode, opening stock; website price

**Files:**
- Modify: `resources/views/admin/products/_form.blade.php`, `_variants.blade.php`, `ProductController` (`store/update` no longer read garment price/barcode/stock; drop `applyStock` use for garments), `resources/views/website/home.blade.php` + its controller (price = newest lot with stock, else hidden)
- Test: `tests/Feature/ProductTest.php` (and other product tests) updated

- [ ] **Step 1: Tests** — `garment_form_has_no_price_barcode_or_opening_stock` (create page HTML lacks `name="selling_price"`, `name="barcode"`, `stock_quantity`), `garment_saves_without_price`, `fabric_form_unchanged`, `website_shows_newest_lot_price`.
- [ ] **Step 2–4:** FAIL → implement → PASS.

### Task 9: Fresh start and full check

- [ ] **Step 1:** Back up `database/database.sqlite` to the scratchpad, `php artisan migrate:fresh --seed`; confirm admin login works.
- [ ] **Step 2:** `php artisan test` → all pass except the 5 `ProfileTest`.
- [ ] **Step 3:** Browser run (Playwright, Bangla on): create garment, cutting, costing with price, stage entries to Blister/Poly, Lots page, print barcode, sales order by scanning the lot no, deliver, check profit voucher. Screenshot each.
- [ ] **Step 4:** Missing Bangla check (`missing_tr.py`) → 0, add keys to `resources/lang/bn.json`.
