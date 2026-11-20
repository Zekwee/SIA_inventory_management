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
