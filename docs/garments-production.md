# Garments Production

How the mini garments factory runs end to end in this app, and which
stock/ledger entries each step posts. Builds on the `stock_movements`
ledger ([stock-movements.md](stock-movements.md)) and `LedgerService`
([accounting-foundation.md](accounting-foundation.md)).

```
Purchase fabric ──► Factory stock
                       │  (issued as material)
                       ▼
   Production: Cutting ──► Sewing ──► Finishing (iron) ──► Blister / Poly
                                              │
                                              ▼
                                  Finished stock at Factory
                                   │                    │
                    Sales Order (deliver)     Stock Transfer ──► Outlet stock
                                                                    │
                                                    Sales Order (deliver) from Outlet
```

Sites: the Factory and the wholesale Outlet are ordinary `sites` rows
(`type` = `Factory` / `Outlet`). Every screen below picks its Site
explicitly, the same as Stock Transfer.

## 1. Purchase (built)

Route `admin/purchases*` (`purchases.*`), `PurchaseController`,
`inventory.view` / `inventory.create`.

Pick the receiving Site → Supplier, date, optional supplier invoice no. →
cart of items with quantity and unit cost → optional header discount.

On save (no draft step):
- one `purchase` stock movement per line at the Site. Its `unit_cost` is
  the entered cost less the line's pro-rata share of the discount, so the
  item's weighted-average cost reflects what was actually owed;
- voucher `PUR-…`: **Dr Inventory / Cr Accounts Payable** (supplier).

The supplier is paid later from Accounts → Payments.

## 0. Product types

Every product is either **Raw Material** (fabric, thread, poly bags…) or
**Finished Goods** (`products.type`, `Product::TYPES`). There is no BOM —
production starts from whatever fabric is issued to it. Production only
offers raw materials as fabric/material and finished goods as the item
made; Sales Orders only offer finished goods; Purchase offers both. The
product form is trimmed to what the factory uses (type, name, code,
category, unit, cost, price, low-stock alert, sizes).

## 2. Production (built)

Route `admin/production-orders*` (`production-orders.*`),
`ProductionOrderController`. Tables: `production_orders`,
`production_stage_entries`, `production_materials`.

Each production has a tracking number (`PRD-000001`, searchable on the
list) and is **one item in one size** (product or variant) at one Site —
another size is another production.

**Cutting (the way new productions start).** Route `admin/cuttings*`
(`cuttings.*`), `CuttingController`; tables `cuttings`, `cutting_fabrics`,
`production_cost_lines`; `production_orders.cutting_id`. One cutting
(`CUT-000001`, numbered automatically) is one finished item cut in several
sizes: pick the item and its sizes are listed with a pcs box each; "Add
size" offers Size values the item doesn't have yet and creates that variant
on save. Fabric lines take the quantity in the fabric's own unit and an
optional photo (camera or gallery, compressed in the browser). On save:

- one `production_consumption` out per fabric (reference: the cutting) and
  one voucher **Dr Work in Progress / Cr Inventory**;
- one production lot per size (`CUT-000001-14-16`) with its cutting
  recorded, and each fabric split over the lots by pieces cut
  (`production_materials`, no extra movements).

The cutting page shows the fabric (photos can be added or changed later
from any device) and one card per size with its stage progress, design
photo and cost per pc. Sewing → Finishing → Blister/Poly are then entered
per size on the lot page, as below.

**Size costing** (`production-orders.costing.*`, `production.approve` — the
floor never sees it): name + amount per piece (Fabric 210, Lace 20,
Sewing 25…). Names come from Settings → Business Profile → Production
Costing Items, or "Other" with a typed name. A cutting lot can't go to
Blister/Poly without costing; Blister/Poly stocks it at that cost per pc
(**Dr Inventory / Cr WIP**), and from then on the costing is locked.
Completing a cutting lot clears whatever WIP is left either way: a
positive balance is wastage as before; a negative one (the costing also
covers sewing and other costs never issued through WIP) is posted
**Dr WIP / Cr Production Wastage**.

The single-size form below is still reachable at
`production-orders.create?single=1`; its lots keep the WIP-average cost.

**Creating a production is the cutting step.** Pick the Factory → item &
size → the fabric used → pieces cut. Fabric is an ordinary inventory item
entered in its own stock unit, whatever that is (Roll, Gaj…): e.g. Silk
Fabric with 20 Roll in stock, 5 Roll used, 500 pcs cut → 15 Roll left.
Several fabrics can be used for one production. The page shows fabric per
piece and pieces per unit when all fabrics share one unit.

After that, progress is recorded as stage entries on the production page:

| Stage | Takes pieces from | Can record at most |
|---|---|---|
| Cutting | — (recorded on create; "Extra Cutting" if more fabric is issued later) | anything |
| Sewing | Cutting | cut − sewn |
| Finishing (iron) | Sewing | sewn − ironed |
| Blister / Poly | Finishing | ironed − packed |

Example: **500** cut → **300** sewn → **200** ironed → **150** blistered.
Right now that is 200 pcs at cutting, 100 at sewing, 50 at finishing and
150 in finished stock (`ProductionOrder::currentlyAt()`).

**Production Dashboard** (`production-orders.index`): pieces at each
stage right now across all running productions, finished today / this
month, every production with its current position per stage, and the
latest activity. **Production page**: tracking no., item & size, the
four stage cards (now here / total through), material used, cost, one
quick-entry card per stage (with an "All" button) and the history.

**Materials.** Fabric is issued on create; any later stage entry can
also issue material from the Site (thread at sewing, poly bags at
blister). Each
line posts a `production_consumption` out movement at the item's current
average cost (balance-checked, never negative) and the entry's total goes
**Dr Work in Progress / Cr Inventory** (voucher `PRD-…`).

**Outside work** (`production-orders.outside-work.store`, table
`production_outside_works`): work a third party does on the lot before
it is finished — embroidery, print, wash… Pick the vendor (a Supplier
party), the work type, and either pieces × price per piece (the total is
worked out, on the server too) or just the total. The amount goes
**Dr Work in Progress / Cr Accounts Payable** (the vendor) and is paid
later from Accounts → Payments, like a purchase. Being in WIP, it is
spread over the pieces packed after it is entered — enter it before the
lot is blistered so every piece carries it.

**Piece-rate workers.** An employee whose Salary Structure mode is
`piece_rate` has no fixed pay. HRM → Piece Rates (`piece-rates.*`,
`hrm.view`/`hrm.edit`) holds a rate per finished item for Sewing,
Finishing and Blister/Poly (`PieceRate::STAGES`); a size paid differently
is set up as its own item. A Sewing/Finishing/Blister entry on the
production page can be split between piece-rate workers at the lot's
Site — the entry's pieces are then their total, and each gets a
`production_piece_works` row with the rate copied in (a later rate change
doesn't touch past work). HRM → Piece Work (`piece-works.index`) lists it
by day or range. The monthly Payroll Run pays them the month's pieces ×
rate with no absence deduction (no line if they did no piece work), and
the payslip breaks it down by item and stage. Wages go to Salary Expense
as usual — they are not added to the lot's cost.

**Blister / Poly** is the only stage that touches finished stock: it posts a
`production` in movement of the lot's item at the Site. Cost per piece =
the lot's WIP value ÷ pieces still in WIP (cut but not yet packed), so
the cost of every material issued is spread over the pieces actually
produced; the last pieces out take whatever WIP is left so rounding never
strands a balance. Ledger: **Dr Inventory / Cr Work in Progress**.

**Complete Lot** (`inventory.approve`) closes it. Pieces still on the
floor are treated as wastage (cutting waste, rejects): their remaining
WIP value is posted **Dr Production Wastage / Cr Work in Progress** and
stored on the lot as `wastage_value`. A completed lot accepts no more
entries.

New ledger accounts (`LedgerAccountSeeder`): `work_in_progress`
(inventory group, shows on the Balance Sheet) and
`production_wastage_expense` (shows in P&L operating expenses). On an
existing database run `php artisan db:seed --class=LedgerAccountSeeder`.

## 3. Sales Order (built)

Route `admin/sales-orders*` (`sales-orders.*`), `SalesOrderController`,
new `sales.view/create/edit/approve` permissions (Admin gets them
automatically, Manager is granted them; re-run `RolePermissionSeeder`).

Pick the Site the order ships from — the Factory for direct customer
orders, or the Outlet for wholesale — then customer, items, prices,
discount. Saving only records the order (`pending`); an order can be
taken before production has finished.

**Deliver** (`sales.approve`) checks every line is in stock at the Site,
then:
- one `sale` out movement per line at its current average cost (stored
  on the line as `unit_cost`);
- voucher `SAL-…`: **Dr Accounts Receivable** (customer) + **Dr Discount
  Allowed** / **Cr Sales Revenue**;
- voucher `SAL-…`: **Dr Cost of Goods Sold / Cr Inventory**.

**Cancel** (`sales.edit`) is only for pending orders and has no stock or
ledger effect. Customer payment is received from Accounts → Collections.

## 4. Factory → Outlet

Uses the existing Stock Transfer (dispatch → receive) — finished goods
carry their production cost through to the Outlet unchanged.

## Not covered yet

- Rejects per stage aren't recorded separately — they surface as wastage
  when the lot is completed.
- In-house labour/overhead isn't added to finished-goods cost (materials
  and outside work only).
- Partial delivery and sales returns.
