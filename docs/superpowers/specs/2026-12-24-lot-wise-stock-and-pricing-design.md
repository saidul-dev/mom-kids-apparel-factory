# Lot-wise garment stock, cost and price

## Why

Every production lot of a garment costs something different (fabric,
design and making change each time), and the wholesale price follows that
cost. A single price on the product, and a single average cost behind
every sale, are both wrong for this factory: the price confuses the
person selling, and the profit of a sale does not match the lot that was
actually sold.

The bundle of every lot already carries its production number. That
number becomes the lot: it has its own cost and wholesale price, its
stock is counted on its own, and a sale scans or types it.

## Goals

- A garment lot number made from the product's code, readable at a
  glance: `P-001-01` is Panjabi (`P-001`)'s first cutting, and
  `P-001-01-16` is its size 16 bundle.
- Each lot (one size of one production) has its own cost per piece and
  wholesale price per piece.
- Garment stock is counted per lot and per site.
- A sales order line is a lot: scanning its barcode or typing its number
  fills item, size and the lot's price. The price can still be changed on
  the order.
- Delivering a sale costs it at that lot's cost, so profit is lot-true.
- Lot barcodes (with the lot number in them) are printed from the Barcode
  menu for the bundles.

## Non-goals

- Fabric and accessories stay as they are: average cost, no lots.
- No migration of old data: the demo database is wiped and started fresh
  (`migrate:fresh --seed`, admin login kept). The user chose this.
- No stock reservation for pending sales orders (as today).

## Anti-goals

- A garment in stock with no lot. Every garment stock movement must name
  a lot, or the lot balances and lot costs stop adding up.
- Two numbers for the same bundle. The number given at cutting is the
  number all the way to the sale; Blister/Poly makes no new number.

## Approaches considered

1. **A Lot table (picked).** One row per lot (one size of one production
   or one opening entry): lot no, product, size, cost/pc, wholesale
   price/pc, where it came from. Every garment stock movement points at
   its lot. One lookup on scan; opening stock lots carry a price too;
   easy to report on later. More work: a new table and every garment
   stock flow learns about lots.
2. **Lot number written on movements only.** Reuse the existing free-text
   `batch_no` on stock movements, keep the price on the production order.
   Opening stock has nowhere to keep a price, a scan looks in two places,
   and a mistyped number silently splits stock. Rejected.
3. **Lot number recorded on the sale only, cost stays average.** Gives
   traceability but not lot-wise profit, which is the point. Rejected.

## What it does

### Lot numbers

- Format: `{product code}-{NN}` for a production (cutting), and
  `{product code}-{NN}-{size}` for each size in it: `P-001-01`,
  `P-001-01-16`, `P-001-01-18-20`. `NN` runs per product, two digits,
  growing past 99 as needed (`P-001-100`).
- The cutting's number (today `CUT-000001`) becomes `P-001-01`; each
  size's production order (today `CUT-000001-16`) becomes `P-001-01-16`.
  `CUT` is gone.
- Opening Quantity uses the same running number per product when no lot
  no is typed (`P-001-02-16`). A typed lot no is kept as typed.
- The rare production order made without a cutting uses the same
  numbering.

### The lot

- A lot row is created for each size when the cutting is saved (stock 0),
  and for each size line of an Opening Quantity entry.
- Cost per piece: from the size's costing (cutting lots), or the cost
  typed in Opening Quantity.
- Wholesale price per piece: typed next to the costing on the costing page
  (same permission as costing), or next to the cost in Opening Quantity.
  Unlike the cost, the price stays editable after the lot is in stock
  (from the lot page).
- Lot page / Lots list (under Inventory): lot no, item, size, cost,
  price, stock per site, its movements, print barcode.

### Stock flows for garments

Every garment stock movement carries its lot:

- **Blister/Poly**: finished pieces go into stock under the size's lot at
  the lot's cost (as today, plus the lot).
- **Opening Quantity**: into the lot; an existing lot no of the same
  item and size adds to it at that lot's cost; the same lot no on another
  item or size is refused.
- **Sales order**: each line is a lot. Delivery checks the lot's stock at
  the order's site, and costs the line at the lot's cost (COGS lot-true).
- **Stock transfer, stock adjustment, internal consumption**: a garment
  line must pick a lot; it moves at the lot's cost.
- **Purchase of a garment** (if it ever happens): creates a lot with the
  next number for that item and size, cost = purchase price, no price
  until one is set on the lot page.

### Sales order screen

- A scan / lot no box at the top: scanning or typing + Enter adds the lot
  as a line (or adds 1 to its line if already there) with the lot's
  price, and shows the lot's stock.
- The item picker lists lots in stock at the site
  (`P-001-01-16 · Panjabi · 16 · 40 pcs · 750`) instead of items.
- Price on the line stays editable.

### Garment form (product create / edit)

Removed for garments, because the lot now holds them:

- Barcode field, and the SKU and barcode columns of the variant table.
- Cost and Selling Price, and the variant table's price and cost columns.
- The product form's own opening stock (Stock At / Opening Quantity /
  per-size qty): opening stock now needs a cost and a price per lot, so it
  is entered from the Opening Quantity menu only.

Kept: name, code (the lot number is built from it, shown read-only),
category, unit, photos, low stock alert, sizes. Fabric & accessories form
is unchanged.

### Barcode menu

Prints lot labels: barcode of the lot number (CODE128, since it has
letters and dashes), item name, size, price. Pick a lot (or open it from
the lot page) and the number of labels.

### Website

Product prices on the public site come from the newest lot of that item
with stock; with none, no price is shown.

## Accounting

Unchanged in shape. Only the value of COGS on a sale changes: lot cost
instead of average cost. Finished goods still Dr Inventory / Cr WIP at
the lot's costing.

## Left to the builder

- Table and column names, the lots list layout, and how the lot balance
  query is written (sum of movements by lot and site).
- Whether `products.selling_price` / `estimated_cost` columns stay in the
  database (unused for garments) or are dropped.
- Tests for each flow above; the existing tests that create garments with
  a price or barcode on the product form are updated.
