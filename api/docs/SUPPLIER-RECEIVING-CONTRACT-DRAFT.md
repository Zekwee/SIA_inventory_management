# Proposed Supplier to Inventory receiving contract

Status: **draft for joint review**. No Supplier PO or delivery endpoint is deployed in Inventory yet. The existing Supplier product catalog request is read-only and does not post stock.

## Ownership and direction

- Supplier owns supplier identity, quotations, PO approval, expected delivery, and delivery notices.
- Inventory owns one Calapan warehouse's on-hand quantity, physical inspection, receiving reports, and stock movements.
- Supplier publishes an approved PO and delivery notice to Inventory, or Inventory fetches them from Supplier. Choose **one** transport direction with the Supplier team before either service enables writes. Acknowledgement confirms only that Inventory accepted a message; it does not confirm physical stock was received.
- Inventory staff record accepted quantities **after physical inspection**. A Supplier delivery notice alone never increments stock.

## Required identifiers and quantities

Every message needs a stable Supplier PO ID, Supplier PO line IDs, Supplier delivery ID, and a unique idempotency key for that message. Each line needs a Supplier product code mapped to exactly one Inventory SKU, ordered quantity, and delivered quantity. Supplier ID and PO number are display fields; they are not substitutes for immutable IDs. Inventory receiving records need inspected accepted, damaged, and rejected quantities per delivery line and the Inventory user who inspected them.

Rules: accepted + damaged + rejected cannot exceed delivered; cumulative accepted quantity cannot exceed ordered quantity without an explicit over-delivery approval. A later delivery for the same PO must use a new delivery ID. Replaying the same delivery ID and unchanged payload returns the prior result without creating another movement. Replaying the ID with changed content is a conflict. Cancellation of a PO already received cannot reverse stock silently; it needs a separate, authorized return/correction record.

## State and failure handling

Business state (approved, cancelled, partially received, received) is separate from transport state (pending, acknowledged, failed). Persist failed attempts and retry the same idempotency key. Do not report `received` until an Inventory user confirms the physical receipt. An acknowledgement response should include the stable Supplier IDs, Inventory receipt ID, accepted quantity per line, and a duplicate flag. Define 400/401/403/404/409/422/5xx behavior in the shared contract. Use HTTPS and separate service credentials for each call direction; the Inventory-to-Supplier catalog token does not automatically authorize Supplier-to-Inventory writes.

## Pending joint decisions

1. Exact transport direction and endpoint paths.
2. Supplier's actual JSON fields and enum values; review `docs/api-contracts/supplier-inventory-handoff.md` from the Supplier repository.
3. Product code/SKU mapping and treatment of an unmapped or inactive product.
4. Partial delivery semantics, over-delivery policy, and damaged/rejected quantities.
5. Whether the Supplier app or Inventory polls for cancellation and delivery corrections.
6. Authenticated end-to-end tests against both deployed services before enabling production writes.

The existing local Inventory PO receiving route is **not** a substitute for this contract. It accepts one receiving report against a locally created PO and cannot safely infer Supplier delivery IDs or deduplicate Supplier retries.
