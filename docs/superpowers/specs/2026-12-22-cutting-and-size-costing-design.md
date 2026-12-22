# Cutting with several sizes, fabric photos and size-wise costing

## Why

The factory cuts one garment in several sizes at a time from several
fabrics. The design and the costing change almost every production, so
the costing is written by hand per size and must stay editable until the
size is ready. Everything must be doable from a phone, photos included.

## What it does

1. **Cutting** (`CUT-000001`, numbered automatically). Pick the Factory,
   date, the finished item; its sizes are listed with a pcs box each (blank
   = not in this cutting). "+ Add size" offers the Size values the item does
   not have yet and creates that variant on save. Fabric lines: raw
   material + quantity in its own stock unit (stock checked) + optional
   photo (camera or gallery, compressed under 100KB).
2. On save each size with pcs becomes its own production lot
   (`CUT-000001-14-16`) with its cutting recorded, so Sewing → Finishing →
   Blister/Poly, piece-rate work, outside work and the dashboards keep
   working unchanged per size.
3. **Cutting page**: the item, fabric used with photos (add/replace a
   photo later, from any device), and one card per size with its stage
   progress, design photo and cost per pc.
4. **Costing per size** (only users with `production.approve`, the people
   who already see money): lines of name + amount per piece. Names come
   from a dropdown (Settings → Company, editable list) or "Other" with a
   typed name. Shows per-pc total and × pcs. A design photo per size.
5. **Lock**: once a size's first pieces go to Blister/Poly, its costing is
   read-only. Blister/Poly is refused for a cutting lot without costing.

## Accounting

- Fabric issued at cutting: one `production_consumption` stock movement per
  fabric (reference: the cutting) at average cost; one voucher
  Dr Work in Progress / Cr Inventory. The fabric is split across the size
  lots by pcs (`production_materials` rows, no extra movements) so each lot
  carries its own WIP.
- Blister/Poly on a cutting lot: finished stock at the size's costing per
  pc; Dr Inventory / Cr WIP at that value.
- Complete lot: whatever WIP is left, positive or negative (costing includes
  sewing etc. that never went through WIP), is cleared against Production
  Wastage, so WIP always ends at zero.
- Lots made the old way (single size, no cutting) keep the old WIP-average
  cost.

## Approaches considered

- **A (chosen)**: Cutting as a parent, one lot per size underneath. Reuses
  stages, stock, piece work, phone app.
- B: rewrite production so one lot holds many sizes — same result, much
  more rework and risk.
- C: separate cutting/costing book — duplicate entry, fabric not deducted.

## Out of scope

Grouping the production dashboard by cutting; costing for old single-size
lots; editing fabric quantities after the cutting is saved (use Extra
Cutting / Stock Adjustment).
