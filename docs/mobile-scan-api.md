# Scan lookup - API contract (CS-Cart mobile admin, module 4.7.0)

Find a product or an order by a code the app scanned (barcode, QR, or typed). The OpenCart and PrestaShop modules
follow the same request and response; only the "where barcodes live" part differs per CMS. No add-on settings.

## Endpoint `index.php?dispatch=module-admin.scan` (POST)

Same auth as every endpoint: the `login` / `pair` token as `token`. **Every error is HTTP 200 with `status:false` + `error_code`.**

| Param | Default | Notes |
|---|---|---|
| `token` | - | required |
| `code` | - | required, trimmed, 1..64 characters from: letters, digits, space, `. _ - / # : +` (anything else is `bad_code`) |
| `type` | `auto` | `auto`, `sku`, `ean`, `upc`, `isbn`, `order` (other: `bad_type`) |

```json
{"version": 2, "status": true, "response": {"code": "5901234123457", "type": "auto", "count": 2, "items": [
  {"type": "product", "match": "exact", "matched_by": "ean", "product_id": 281, "name": "T-shirt, Color: Black",
   "sku": "TSH-B", "product_type": "V", "status": "A", "stock": 12, "tracked": true, "price": "19.00",
   "currency_code": "USD", "company_id": 1, "parent_product_id": 280, "link": {"type": "product", "id": 281}},
  {"type": "order", "match": "exact", "matched_by": "order", "order_id": 123, "order_number": 123, "status": "Processed",
   "status_code": "P", "total": "59.98", "currency_code": "USD", "customer": "Ann Lee", "date_added": "2026-10-14 08:00:00",
   "company_id": 1, "link": {"type": "order", "id": 123}}]}}
```

- Result order: exact product matches (SKU, then barcode), exact order, then SKU prefix matches. At most **20** items.
- `match`: `exact` or `prefix`; `matched_by`: `sku`, `ean`, `upc`, `isbn`, `barcode` (a generic "Barcode"/GTIN field) or `order`.
- `link` is the deep-link target (same shape as the AI summary and low stock): open the product or order screen with `id`.
- Product: `stock` is the quantity (can be negative); `tracked:false` means inventory is not tracked, show "n/a".
  `price` is the base price (null if none). `parent_product_id` > 0 marks a variation. `status`: `A` active, `H` hidden, `D` disabled
  (all are found: an admin scans what is on the shelf).
- Order: `status` is the display name, `status_code` the one-letter code.

Errors (`error_code`): `token_missing` / `token_invalid` / `token_expired` (as everywhere), `bad_code`, `bad_type`,
`not_found` (nothing matched; show "not found", not an error screen).

## Matching rules

- `sku`: exact on the SKU (the code as typed, no barcode spellings) (case-insensitive, the database collation), then prefix; prefix needs 3+ characters, counted as characters and not bytes, so a 2-letter Cyrillic prefix is too short (shorter would list the catalogue).
- `ean` / `upc` / `isbn`: the code must be a valid one of that kind, else `bad_code` (length and check digit; hyphens and spaces are ignored):
  `ean` 8 / 12 / 13 digits (a scanner may report UPC-A as 12), `upc` 12 digits, `isbn` ISBN-10 or ISBN-13 (978/979). EAN, UPC and ISBN are all GTINs, so the
  type only validates: every barcode field is searched whatever the type (a UPC scanned as EAN-13 still finds the product). Exact, no prefix.
- `order`: digits (optional leading `#`), up to 8 digits, exact order number.
- `auto`: tries everything the code could be: SKU (exact, then prefix), barcode, and order number if it is 1-8 digits. No check digit is
  required in `auto` (a numeric SKU is legal).
- Equivalent spellings match each other: UPC-A `036000291452` = EAN-13 `0036000291452` = GTIN-14, ISBN-10 = ISBN-13 (`978...`).

## Where CS-Cart keeps barcodes

Core CS-Cart has **no EAN/UPC/ISBN field**. Searched, in this order:
1. the SKU (`product_code`) - the usual place; variations have their own SKU and are found like products (`parent_product_id` > 0);
2. product features (type text, select, multiple select, extended) whose name, internal name or code contains `EAN`, `JAN`, `UPC`, `ISBN`, `GTIN`,
   `Barcode` / `Bar code` or `штрих` (a number-type feature cannot hold a 13-digit code, core stores it as `double(12,2)`).
   Stored values may contain hyphens or spaces (`978-0-306-40615-7`): they are ignored when comparing.
   Stores that put the barcode anywhere else (a custom field, another add-on) are not covered - name a feature "Barcode" or use the SKU.

Not covered: option-combination codes of cores older than 4.12 (`product_options_inventory`); orders by anything but the order number.

## Scope and permissions

- Same token check as the other endpoints. A token whose user belongs to a company (Multi-Vendor vendor, or a store-restricted admin)
  finds only that company's products and orders. A root admin sees all.
- Multi-Vendor: the parent order of a split order has no company and is never returned; a root admin scanning its number gets
  the sub-orders (`order_id` differs from the scanned number). Incomplete orders (status `N`) are not returned.
- `code` is validated by length and charset and passed to SQL only as bound parameters (the prefix pattern has `% _ \` escaped).

## App-side

Scanner screen: send the raw scan as `code` with `type=auto`; one item -> open it via `link`; several -> picker list;
`not_found` -> "no match" with a retry; the order of `items` is already the order to show. See `mobile-app-backlog.md`.
