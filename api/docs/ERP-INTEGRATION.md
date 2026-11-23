# ERP API Integration

## Inventory service

Health check:

```http
GET /api/health
```

For protected endpoints, send:

```http
Accept: application/json
Authorization: Bearer <service-token>
```

The Inventory API exposes these resource groups:

- `auth`
- `categories`
- `products`
- `suppliers`
- `purchase-orders`
- `stock-movements`
- `reports`

## Supplier product catalog proxy

Authenticated Inventory users can read the Supplier catalog through:

```http
GET /api/integrations/supply/products
```

Optional query parameters are `q`, `max` (1-100), and `offset` (0 or greater). Inventory sends the request to the configured Supplier endpoint using `SUPPLY_API_TOKEN`. A Supplier failure returns `502`; missing configuration returns `503`.

## Calapan receiving and inspection

The single main-office warehouse receives an approved purchase order through the existing `PUT|PATCH /api/purchase-orders/{purchase_order}/status` endpoint. The `received` transition now requires a receiving report and one inspection entry for every order item:

```json
{
  "status": "received",
  "inspection_notes": "Delivery checked against PO; three bags accepted, one damaged.",
  "items": [
    { "id": 12, "delivered_quantity": 4, "accepted_quantity": 3, "condition": "damaged", "inspection_notes": "One bag torn." }
  ]
}
```

`accepted_quantity` must be between zero and both delivered and ordered quantities. Damaged items require item notes. Only accepted quantities increase stock. The response includes a receiving report number, inspector user ID, received date, and per-item inspection details. Invalid or repeated status transitions return `422`. Other modules calling this route must send the inspection data when marking an order received; existing read routes and Supplier catalog integration are unchanged.

Generate the authoritative route list with:

```bash
php artisan route:list --path=api
```

## Environment configuration

Set service URLs and tokens in `.env`. Never commit real tokens:

```env
INVENTORY_API_URL=https://inventory.example.com/api
INVENTORY_API_TOKEN=
SUPPLY_API_URL=https://supply.example.com/api
SUPPLY_API_TOKEN=
HRM_API_URL=https://hrm.example.com/api
HRM_API_TOKEN=
PAYROLL_API_URL=https://payroll.example.com/api
PAYROLL_API_TOKEN=
ACCOUNTING_API_URL=https://accounting.example.com/api
ACCOUNTING_API_TOKEN=
```

After changing `.env` in production:

```bash
php artisan optimize:clear
php artisan config:cache
```

Use HTTPS and allow only the required inbound ports in the AWS Security Group. Do not connect module databases directly; integrations must go through documented APIs.
