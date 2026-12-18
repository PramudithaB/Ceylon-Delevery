# Ceylon AG Item API (v1)

Lets another system send item records to Ceylon AG in bulk and read the items that are In Warehouse.
Every record you send is **one item**: it gets its own Item ID, Waybill ID and Code 128 barcode.

Base URL: `%BASE_URL%`

## Authentication

An Admin creates an API client in **Admin → Item API**. The token is shown once. Send it on every request:

```
Authorization: Bearer cag_xxxxxxxx_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

- Tokens have permissions: `items:write` (send items) and `items:read` (read).
- Wrong, missing or revoked token: `401`. Missing permission: `403`.
- Limits: 60 requests per minute per token, 120 per minute per IP. Over the limit: `429` with a `Retry-After` header.
- Use HTTPS in production. Keep tokens in server-side secret storage only.

All responses are JSON.

## Send items: `POST /batches`

Requires `items:write` and an **`Idempotency-Key`** header: a new random value (e.g. a UUID) for every new batch.

```bash
curl -X POST %BASE_URL%/batches \
  -H "Authorization: Bearer $CEYLON_AG_TOKEN" \
  -H "Idempotency-Key: 6f1c2d8e-4b1a-4f7e-9a0e-2c5d1e7b9f10" \
  -H "Content-Type: application/json" \
  -d '{
    "reference": "GRN-2026-0042",
    "items": [
      { "external_reference": "GRN-2026-0042-1", "sku": "CAM-01", "batch_number": "LOT-24", "received_date": "2026-12-14" },
      { "external_reference": "GRN-2026-0042-2", "sku": "CAM-01", "batch_number": "LOT-24", "received_date": "2026-12-14" }
    ]
  }'
```

| Field | Required | Notes |
|---|---|---|
| `reference` | no | Your reference for the whole batch (max 100) |
| `items` | yes | 1 to 1,000 records. **One record = one item = one label** |
| `items[].external_reference` | yes | Your unique ID for this item. The same value is never registered twice |
| `items[].sku` or `items[].product_name` | one of them | Must match a product in Ceylon AG (`GET /products`). Unknown products are rejected, never created |
| `items[].variant`, `batch_number`, `reference_number`, `notes` | no | Text |
| `items[].received_date` | no | `YYYY-MM-DD`, not in the future. Default: today |

### Responses

- **`201 Created`**: items registered. `data` describes the batch. The items are **not In Warehouse yet**: an Admin must print their labels and confirm the print first.
- **`202 Accepted`**: a large batch is being saved in the background. Poll `GET /batches/{batch_code}`.
- **`422`**: rejected. **No items were registered.** `errors` lists every problem, keyed like `items.0.sku`. Fix and resend with a **new** Idempotency-Key.
- **`409`**: the Idempotency-Key was already used for a *different* request, or the first request is still running.
- **`400`**: missing or malformed Idempotency-Key.
- **`413`**: body larger than 1 MB. Split it into several batches.
- **`415`**: body is not JSON, or `Content-Type: application/json` is missing.

### Duplicate protection

If a request times out, send **exactly the same request with the same Idempotency-Key**. You get the original response back (with header `Idempotent-Replayed: true`) and nothing is registered twice. Separately, an `external_reference` that was registered before is always refused.

```json
{
  "message": "Items registered. Their labels must be printed and confirmed by an Admin before they are In Warehouse.",
  "data": {
    "batch_code": "BATCH-20261214-0003",
    "status": "saved_pending_print",
    "status_label": "Pending Print",
    "reference": "GRN-2026-0042",
    "records": 2,
    "items_created": 2,
    "items_awaiting_labels": 2,
    "items_in_warehouse": 0,
    "labels_printed_at": null,
    "created_at": "2026-12-14T09:00:00+00:00"
  }
}
```

## Send orders: `POST /orders`

The API version of **Bulk Order Entry**, with the same checks. Requires `items:write` and an `Idempotency-Key` header.
Every order becomes one item with its own Item ID, Waybill ID and barcode, and needs the same label printing before it is In Warehouse.

```bash
curl -X POST %BASE_URL%/orders \
  -H "Authorization: Bearer $CEYLON_AG_TOKEN" \
  -H "Idempotency-Key: 0b8f6c9e-2f1d-4b7e-8d3a-5e9c1a7b2d40" \
  -H "Content-Type: application/json" \
  -d '{
    "reference": "WEB-ORDERS-16-12",
    "items": [
      {
        "order_number": "SO-10021",
        "customer_name": "Customer name",
        "address": "No 12, Temple Road, Nugegoda",
        "description": "PESTO 200 ml x 2",
        "phone": "0771234567",
        "phone_2": null,
        "cod_amount": "2450.00",
        "city": "Nugegoda",
        "remarks": "Call before delivery"
      }
    ]
  }'
```

| Field | Required | Notes |
|---|---|---|
| `items[].order_number` | yes | Unique. An order number that is already registered (by the API or Bulk Order Entry) is refused |
| `items[].customer_name` | yes | Max 150 |
| `items[].address` | yes | Max 500 |
| `items[].phone` | yes | Sri Lankan number. `771234567`, `+94 77 123 4567` and `077-123-4567` are stored as `0771234567` |
| `items[].city` | yes | A Sri Lankan city or town. A town in Ceylon AG's list is stored in the list's spelling |
| `items[].description`, `phone_2`, `remarks` | no | Text |
| `items[].cod_amount` | no | Rupees, up to 2 decimals. Empty = 0 |

Responses are the same as `POST /batches`. Errors are keyed like `items.0.phone`; one invalid order rejects the request and **no orders are registered**.
In `GET /items`, order items have `"product": null` and an `order` object with the fields above.

## Batch status: `GET /batches/{batch_code}`

Requires `items:read`. Only batches sent with the same API client are visible (others return `404`). Same `data` shape as above. `status` goes `processing` → `saved_pending_print` → `printing` → `printed_confirmed`.

## Products: `GET /products`

Active products with `id`, `name`, `sku` and `size`. Use these to fill `sku` or `product_name`.

## Items with confirmed labels: `GET /items`

Only items whose label printing was confirmed: In Warehouse, Shipping and the later statuses. Items that are not printed and confirmed, and records an Admin deleted, are never returned.

Query: `product_id`, `status` (e.g. `IN_WAREHOUSE`, `SHIPPING`), `received_from` (`YYYY-MM-DD`), `per_page` (1–500, default 100), `page`.

```json
{
  "item_id": "ITEM-000001",
  "waybill_id": "WAY-20261214-000001",
  "barcode": "ITM00000018",
  "product": { "id": 1, "name": "PESTO", "sku": "CAM-01" },
  "variant": null,
  "status": "IN_WAREHOUSE",
  "received_date": "2026-12-14",
  "shipped_at": null,
  "batch_number": "LOT-24",
  "reference_number": null,
  "external_reference": "GRN-2026-0042-1"
}
```

## One item: `GET /items/{code}`

`code` is a barcode (`ITM00000018`), Item ID (`ITEM-000001`) or Waybill ID. Unknown or unprinted items return `404`.
