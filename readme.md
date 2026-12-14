# Installation Instructions:

1. Download add-on from github by [link](https://github.com/pintawebware/cs-cart-module-admin/releases/latest)

2. Go to "Manage add-ons" (Add-ons -> Manage Add-ons)
![2 step](http://joxi.net/KAgXLvLTgN7qjr.jpg)

3. Press button "+" (Upload & install add-on) 
![3 step](http://joxi.net/vAWpo6oikBl49r.jpg)

4. In the pop-up, click "local" and select the previously downloaded archive with the module. Then click the "Upload & install" button.
![4 step](http://joxi.net/xAeOWzWFYb5Okm.jpg)

5. After installation, you will see the message "installed successfully". 
![5 step](http://joxi.net/MAj9aYauv1o9P2.jpg)

6. Congratulations, the installation of the module is complete.
You can download the application from iTunes or the Play Market under the links:
[iOS](https://itunes.apple.com/us/app/id1257762085)
[Android](https://play.google.com/store/apps/details?id=com.pinta.cscart.cscartmobileadmin&hl=en)
## check.pinta.com.ua (4.8.3)

The add-on talks to one server, check.pinta.com.ua (site and devices, push limit, FCM access token); it has no Firebase database access and no license logic. A test server can be set with `define('PINTA_CHECK_URL', 'https://...');` in `local_conf.php`; requests carry `User-Agent: PintaMobileAdmin/<version> (cs-cart/<version>)`.

## Security fix (4.8.2)

4.8.2 turns TLS certificate verification back on for the push request to FCM (it carried the OAuth access token with verification off). See CHANGELOG.

## Security (4.2.5)

4.2.5 closes an IDOR (cross-company order read/write), two SQL-injection
points, an unrestricted-upload issue, and a weak-token issue — see
CHANGELOG. No API contract change for legitimate clients: request/response
shapes are unchanged, only cross-tenant and malformed requests now get a
clean error instead of succeeding. Existing mobile-admin tokens keep
working (the format change only applies to newly minted tokens).


## Security hardening (4.3.0)

Follow-up to 4.2.5. Add-on settings (Add-ons > Manage add-ons > CS-CART MODULE ADMIN, root admin):

| Setting | Default | Meaning |
|---|---|---|
| Mobile API token lifetime (days) | 30 | age after which a token is refused and the app must log in again |
| Failed logins per account before lockout | 5 | counted whether or not the account exists |
| Failed logins per IP before lockout | 20 | the socket address (`X-Forwarded-For` is ignored, it is client-controlled); **0 switches the per-IP check off** - do that behind a reverse proxy/CDN, where every client shares one address |
| Login lockout window (minutes) | 15 | sliding window for both counters |

An account lockout also affects the real owner of the account until the window passes
(the price of not leaking which accounts exist); the per-IP limit stops one client
walking through many accounts.

### API additions (existing fields and request shapes are unchanged)

`login` while locked (HTTP 200, like other login errors):

    {"error":"Too many login attempts, try again later","error_code":"too_many_attempts","retry_after":895,"version":2,"status":false}

Any endpoint with an expired token (HTTP **200**, like every other API error, so installed app versions keep working):

    {"error":"Token expired","error_code":"token_expired","version":2,"status":false}

The app should treat `token_expired` as "show the login screen". A missing, unknown, revoked
(admin disabled, deleted, password changed) or malformed token keeps returning HTTP 200 with
`status:false` and now also `error_code` `token_missing` / `token_invalid`.

Tokens issued before the upgrade get a fresh lifetime from the first API request after it.


## AI daily summary (4.4.0)

An owner-facing summary of yesterday for the mobile app and a daily push. Off by default.

1. Add-ons > Manage add-ons > CS-CART MODULE ADMIN > Settings > "AI daily summary": tick "Enable", pick the language
   and push time. Without an AI model/key the app gets a template text built from the numbers; with an
   OpenAI-compatible provider (base URL https, model, key) it gets an AI-written text. Only aggregates and product
   names are sent to the provider - never customers, e-mails, IDs or review text - and the text is replaced by
   the template if it contains a number that is not in the data.
2. Add the "Cron URL" shown on that page to cron, every 15 minutes (`curl -s '<url>' >/dev/null`). After the push
   time it sends one push per day.
3. API for the app, error codes and CS-Cart specifics (guest carts, vendor scope, which add-on provides reviews):
   [docs/ai-daily-summary-api.md](docs/ai-daily-summary-api.md).

## Connect the app by QR

Administration - "Mobile app connection (QR)": create a connection, scan the QR in the mobile app (no admin password
needed), revoke devices from the same page. Contract for the app: [docs/mobile-pairing-api.md](docs/mobile-pairing-api.md)

## Low stock (4.6.0)

Add-ons > CS-CART MODULE ADMIN > Settings > "Low stock": tick "Enable" and set the threshold (default 3). The mobile app
gets a list of products and variations at or below it and a `low_stock` push, once per product until it is restocked
above the threshold. Contract: [docs/mobile-low-stock-api.md](docs/mobile-low-stock-api.md)

## Find by scanned code (4.7.0)

For the app's barcode scanner: `module-admin.scan` finds products (SKU, variation SKU, EAN/UPC/ISBN) and orders (order
number) by a code. No settings. Barcodes are read from product features named EAN / UPC / ISBN / GTIN / Barcode (CS-Cart
has no built-in barcode field) or from the SKU. Contract: [docs/mobile-scan-api.md](docs/mobile-scan-api.md)
