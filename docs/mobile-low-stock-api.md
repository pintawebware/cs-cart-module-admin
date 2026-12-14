# Low stock - API and push contract (CS-Cart mobile admin, module 4.6.0)

## Settings (Add-ons > CS-CART MODULE ADMIN > Settings > "Low stock", root admin)

| Setting | Default | Meaning |
|---|---|---|
| Enable low stock push and API | off | off: no push, the endpoint answers `feature_disabled` |
| Low stock threshold (pieces) | 3 | a product is "low" when `quantity <= threshold` (0 = only sold out). Independent of the AI-summary threshold and of CS-Cart's own "Low stock threshold" e-mail setting |

## Endpoint `index.php?dispatch=module-admin.lowstock` (POST)

Same auth as every endpoint: the `login` / `pair` token as `token` in the POST body. **Every error is HTTP 200 with
`status:false` + `error_code`.**

| Param | Default | Notes |
|---|---|---|
| `token` | - | required |
| `page` | 1 | 1-based, at most 9 digits (longer is `bad_page`) |
| `limit` | 20 | 1..100 (bigger is clamped) |
| `sort` | `asc` | `asc` / `desc` by quantity, ties by `product_id` |
| `store_id` | 0 | company id filter. A vendor token (or a store-restricted admin) is pinned to its own company: `0` or its own id, anything else is `bad_store` |

```json
{"version": 2, "status": true, "response": {
  "threshold": 3, "total": 7, "page": 1, "limit": 20,
  "items": [{"product_id": 281, "name": "T-shirt, Color: Black", "sku": "TSH-B", "quantity": 0, "threshold": 3,
             "company_id": 1, "parent_product_id": 280, "link": {"type": "product", "id": 281}}]}}
```

`link` is the deep-link target (same shape as the AI summary: open the product screen with this id).
`parent_product_id` is non-zero for a variation.

Errors (`error_code`): `token_missing` / `token_invalid` / `token_expired` (as everywhere), `feature_disabled`,
`bad_page` / `bad_limit` / `bad_store_id` / `bad_sort` (bad value), `bad_store` (unknown or foreign company).

### What counts as stock in CS-Cart

- Products with status Active or Hidden, inventory tracking not "Do not track" (resolved as core does: the global
  tracking override if set, else the product's own value, else the store-wide default; a vendor's own default is not
  looked at; the global "Inventory tracking" switch off means an empty list), type simple or **variation**.
- **Variations**: with the Product Variations add-on (4.12+; without it every item has `parent_product_id` 0), CS-Cart keeps stock per variation as its own product (`parent_product_id`), so each
  variation is an item with its own quantity (name like "T-shirt, Color: Black"). The configurable parent holds no stock and is not listed. Older cores that kept
  per-combination stock in `product_options_inventory` are not covered.
- `quantity` can be negative when the store allows negative stock.

## Push event `low_stock`

Same envelope as the other events (`data.event_type = "low_stock"`, payload JSON under `data.low_stock`):

```json
{"product_id": 281, "name": "T-shirt, Color: Black", "sku": "TSH-B", "quantity": 2, "threshold": 3,
 "company_id": 1, "parent_product_id": 280, "link": {"type": "product", "id": 281}, "site_url": "https://shop"}
```

body: `Low stock: <name> - <quantity> left`.

- Fired when a stock change leaves the product at or below the threshold: an order that reduces stock (checkout or an
  order status change that returns/takes stock), and a product save in the admin panel (not on product creation).
- **At most once** until the product is back above the threshold: a flag row in `?:module_admin_low_stock` is the claim.
  The flag is cleared by any stock change/save that leaves quantity above the threshold, so the next drop pushes again.
  Not covered: stock changed by direct SQL or an import that bypasses product saves keeps the old flag; flags are not
  cleared while the feature is off, so after off, restock, on, save the product once above the threshold. A push that
  fails (push service down or over its limit) is not retried: the flag is already set.
- Already-low products do not push when the feature is switched on; the endpoint lists them. The first stock change
  or save of such a product (even one that does not touch the quantity) pushes once.
- Exceptions in the push code never abort the order or product save; the push calls have a 5 s connect / 10 s total
  timeout, but they run inside the request, once per product that crosses the threshold.
- Limits unchanged from the other events: the push goes to all devices registered for the store (the push service does
  not bind devices to users, so Multi-Vendor vendor devices get the same store-wide events as for orders), and it counts
  against the store's push limit. `company_id` is in the payload.

## App-side

Screen "Low stock" (list + paging + sort), a badge with `total`, push deep link to `link`. See `mobile-app-backlog.md`.
