# Inventory stock ownership and handoffs

Inventory owns the quantity for the single Calapan warehouse. Product creation starts at zero. Staff record the first physical count and later corrections through `POST /api/products/{product}/adjust-stock` with `type=adjustment`, `counted_quantity`, and a reason. This records the signed difference in stock movements. Product edits cannot change quantity.

The current `type=out` action is a **manual release**. It requires a Sales document reference, but Inventory does not verify that reference with the Sales module. The resulting movement is marked `manual_sales_release`; do not treat it as a confirmed Sales integration. The existing PO receiving route operates on local Inventory purchase orders, not orders synchronized from the Supplier module.

The Supplier product catalog proxy at `GET /api/integrations/supply/products` is read-only. It does not import products, suppliers, approved POs, or deliveries into Inventory. The local supplier table remains for existing product and PO references; the Inventory UI is read-only for those references until stable Supplier IDs and a synchronization contract are agreed.

Before implementing the Supplier handoff, agree on: authoritative Supplier and PO IDs; Inventory SKU to Supplier product-code mapping; approved PO line IDs and quantities; delivery IDs; partial deliveries; rejected or damaged quantities; authentication; retry and duplicate-delivery behavior; cancellation; and acknowledgement of accepted quantities. The Inventory owner must approve the contract before either module changes its production API.

Before implementing the Sales handoff, agree on: confirmed order and line IDs; Inventory SKU mapping; release authorization; partial fulfillment; idempotency; stock shortage responses; and the confirmed release response back to Sales. Until then, manual releases must be clearly identified as unverified references.

The existing seeded electronics, US suppliers, random POs, and random movements are demonstration records, not verified company data. The seeder's movements do not reconcile to product quantities. Do not reseed or delete production data to make reports look consistent. Take a backup, classify existing records with the module owners, then establish opening balances from an approved physical count.
