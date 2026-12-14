# AI daily summary - API contract (CS-Cart mobile admin, module 4.4.0)

For the Flutter app. Same request/response shape, deep links, error codes, push payload and cron design as the
OpenCart module (`opencart-mobile-module`, `docs/ai-daily-summary-api.md`); only the places where CS-Cart differs
are listed under "CS-Cart specifics".

## Endpoints

| | URL |
|---|---|
| Summary (POST) | `index.php?dispatch=module-admin.dailysummary` |
| Cron (GET) | `index.php?dispatch=module-admin.summarycron&cron_token=SECRET` |

## Auth

The token returned by `login` (the same table as every other endpoint), sent as `token` in the **POST body**.
Missing / unknown / revoked token: `unauthorized`. An expired token: `token_expired` (see readme). **Every error is
HTTP 200 with `status:false` + `error_code`** (installed app versions treat non-2xx as a network failure).
`dailysummary` always uses `unauthorized` for a missing / unknown / revoked token (same as the OpenCart contract); the
other module endpoints report `token_missing` / `token_invalid` for the same cases. The cron endpoint has its own secret and returns no store data.

## Request: `dailysummary`

| Param | Default | Notes |
|---|---|---|
| `token` | - | required |
| `date` | yesterday in the store time zone (Settings > Appearance > Time zone) | `YYYY-MM-DD`, not in the future, not older than 400 days; older than 31 days is template text only |
| `lang` | the "Summary language" setting (default `en`) | `uk` (`ua`, `uk-UA`), `ru`, `en` |
| `store_id` | `0` | the **company id**: `0` = the whole store / marketplace, `N` = company N (must exist). A Multi-Vendor vendor token is pinned to its own company: `0` or its own id, anything else is `bad_store` |
| `refresh` | - | `1` = ignore the cache and rebuild (ignored if the cached row is younger than 60 s) |

Switched off in the add-on settings ("Enable AI daily summary") -> `feature_disabled`.

## Response (HTTP 200)

```json
{
  "version": 2, "status": true,
  "response": {
    "date": "2026-10-12", "store_id": 0, "lang": "en", "timezone": "Europe/Moscow", "currency": "USD",
    "compared_to": "2026-10-05", "cache": "miss", "generated_at": "2026-10-14 13:31:50",
    "text": {"source": "template", "fallback_reason": "", "bullets": ["12.10.2026: 6 orders, revenue 211.91 USD, ...", "..."]},
    "metrics": {
      "orders":  {"value": 6,      "previous": 2,  "change_pct": 200.0},
      "revenue": {"value": 211.91, "previous": 80, "change_pct": 164.9},
      "aov":     {"value": 35.32,  "previous": 40, "change_pct": -11.7}
    },
    "top_products": [{"product_id": 1, "name": "...", "quantity": 4, "link": {"type": "product", "id": 1}}],
    "low_stock": {"threshold": 3, "count": 3, "items": [{"product_id": 5, "name": "...", "quantity": 0, "link": {"type": "product", "id": 5}}]},
    "stuck_orders": {"threshold_hours": 24, "count": 2, "items": [{"order_id": 62, "link": {"type": "order", "id": 62}}]},
    "abandoned_carts": {"available": true, "count": 3, "guests": 2, "sum": 5413.99, "approximate": true,
                        "items": [{"customer_id": 3, "link": {"type": "client", "id": 3}}]},
    "reviews": {"available": true, "count": 3, "low_rating_count": 2,
                "items": [{"review_id": 990000, "product_id": 1, "rating": 1, "low": true, "link": {"type": "review", "id": 990000}}]}
  }
}
```

Field notes: identical to the OpenCart contract (`text.source` ai|template, `fallback_reason` ai_error |
ai_bad_format | ai_invalid_numbers, `change_pct` null when the previous value is 0 - show "n/a", lists capped at 10
with totals counted up to a cap (500 orders/reviews/carts, 200 low-stock products), `cache` hit|miss with the same refresh/stale rules: today's summary is rebuilt after 10 minutes,
an `ai_error` fallback is retried after 15 minutes).

### CS-Cart specifics

- **Sales** = orders in the statuses CS-Cart flags "payment received" (Processed and Complete by default, plus any
  custom status with that flag); parent orders of Multi-Vendor splits are never counted. Money is in the primary
  currency. The day is `[00:00, 24:00)` in the store time zone; `compared_to` is the same weekday a week earlier.
- `top_products` by quantity (max 3); `low_stock`: active products with inventory tracking not "Do not track" and
  `amount <= threshold` (setting, default 3) that were sold in the 7 days up to the end of `date`.
- `stuck_orders`: orders currently in the "stuck" statuses (setting, default `O,P`: Open and Processed) whose last
  update (`updated_at`, falling back to the creation time) is older than 24 h - a snapshot at generation time.
- `abandoned_carts`: CS-Cart keeps carts of **registered customers and guests** (`user_session_products`). Counted:
  carts last touched on `date` that were not turned into an order (a registered customer who ordered after filling
  the cart is not counted). `items` lists registered customers only (they have a `client` link); `guests` is the
  number of anonymous carts inside `count`. `sum` uses the cart line prices (list price when the line has none).
- `reviews`: `available: false` (and `count: 0`) when neither the **Product reviews** nor the **Comments and
  reviews** (discussion) add-on is active - hide the section. Reviews added on `date` (including those still waiting for moderation), `low` = rating <= 2.
- A token whose user belongs to a company (a vendor, or a store-restricted admin in any edition) only ever sees
  that company.
- **Multi-Vendor**: a vendor token gets its own company only (orders, products, carts, reviews); cache rows are per
  company. The root admin sees the whole marketplace with `store_id=0` or one vendor with `store_id=<company id>`.

## Deep links

`link: {"type": ..., "id": ...}`, suggested URI `pintaadmin://<type>/<id>`:

| `type` | Open | App endpoint |
|---|---|---|
| `order` | order card | `orderinfo` (`order_id`) |
| `product` | product card | `productinfo` (`product_id`) |
| `client` | customer card | `clientinfo` (`client_id`) |
| `review` | the product's reviews (use the item's `product_id`) | - |

## Errors

`{"version": 2, "status": false, "error_code": "...", "error": "..."}`; switch on `error_code`.

| `error_code` | Meaning |
|---|---|
| `unauthorized` | missing / unknown / revoked token - log in again |
| `token_expired` | token older than the lifetime setting - log in again |
| `feature_disabled` | switched off in the add-on settings |
| `bad_date` / `bad_lang` / `bad_store` | invalid parameter (see the table above) |
| `internal_error` | unexpected failure; retry later |

## Push trigger (cron)

Run the URL from Settings > Add-ons > CS-CART MODULE ADMIN > "AI daily summary" > "Cron URL" every 15 minutes
(it contains the secret; optional `&force=1` rebuilds even if cached, `&push=0` generates without pushing; a
company/date/language is pushed at most once, even with `force=1`).

After the "Push time" (store time zone) it builds yesterday's summary in the "Summary language" for every company
id listed in "Company ids to push for" (default `0`), caches it and sends **one** push per company per day
through the module's existing push channel. Earlier calls return `{"skipped": "too_early"}`; a later call answers
`{"results": [{"store_id": 0, "result": "already_done"}]}` (one entry per company; `push` is `attempted` or `not_claimed`);
wrong secret: `forbidden` (HTTP 200); with the feature switched off: `{"status": true, "skipped": "feature_disabled"}`. Push time is `HH:MM` (`9:00` is accepted); company ids that do not exist are ignored (max 20).

Push payload: `event_type` / data key `daily_summary`, body = the first bullet, data JSON
`{"date": "YYYY-MM-DD", "store_id": 0, "lang": "en", "site_url": "https://shop"}`. On tap, call `dailysummary` with
that `date`, `store_id`, `lang` - it is already cached. The push only goes out if the store has devices registered
and its monthly push limit is not exhausted (existing behaviour); a failed push is not retried the same day. The push channel is **site-wide**: every registered device of the
store gets it, so with several company ids in the setting each device receives one push per listed company. Overlapping
cron runs cannot double-send (the push is claimed atomically). The secret travels in the URL, so it appears in web
server access logs: keep the cron host private.

## AI privacy

Optional (Settings: base URL - https only, plain http just for localhost; model; API key). Only this reaches the
provider: the date, currency, the three metrics, product names + quantities, counts of low-stock / stuck orders /
abandoned carts / reviews and the abandoned-cart sum. Product names are collapsed to one line and capped at 80 characters (a vendor-chosen name must not carry
instructions). Never customers, e-mails, phones, addresses, order or review text, IDs or links. The text is accepted only if it has 4-6 bullets and every number in it occurs in the data
(otherwise the template text is used and `fallback_reason` says why). At most 60 summaries per hour (any date/language/company, fresh builds only) may call the provider; past that the
template text is served with `fallback_reason: ai_error` and retried after 15 minutes. The base URL must be https
(plain http only for localhost), without user-info, query or fragment. The key is stored in the add-on settings,
is never returned by any endpoint and never written to logs. Without a model/key the template text is used.
