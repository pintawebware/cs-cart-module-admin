# Mobile pairing: connect the app by QR, without the admin password (CS-Cart module 4.5.0)

Same contract as the OpenCart module (`opencart-mobile-module`, `docs/mobile-pairing-api.md`, module 2.7.0): the
payload, the `pair` request/response and the error codes are identical, so the app has one implementation. Only the
CS-Cart specifics below differ. The existing `login` (username + password) keeps working unchanged.

The admin opens **Administration - Mobile app connection (QR)** (also a button on the add-on settings page), optionally
types a device name and presses "Create connection". The page shows a QR code, the same data as text and the code. The
app scans it (or the user pastes the text), exchanges the one-time code for its own token and stores that token. The
admin password is never typed into the app.

## QR payload

```json
{"v":1,"u":"https://shop.example.com","c":"A2CD34E54963CAA2EB93","m":"4.5.0"}
```

| key | meaning |
|---|---|
| `v` | payload format version (1). The app must refuse a larger number it does not know |
| `u` | store base URL, no trailing slash (scheme of the admin page that made it). Call the API on it exactly like for `login` |
| `c` | one-time pairing code: 20 hex characters (80 bits), uppercase |
| `m` | module version (informational; 4.5.0 and later have `pair`) |

The payload never contains a token. The code is valid for **10 minutes** and works **once**. The QR image is drawn in
the admin's browser (vendored `js/addons/module_admin/qrcode.js`, MIT); nothing is sent to a third party.

## `pair` - exchange the code for a token

`POST index.php?dispatch=module-admin.pair` (same style as `login`, no token needed)

| field | |
|---|---|
| `code` | the `c` value from the QR (required; case-insensitive, spaces trimmed) |
| `device_name` | optional device model (max 100 chars), shown in the list of connections; when empty the name the admin typed is used, else `Mobile app` |

Success (HTTP 200), same shape as `login` plus `expires_in`:

```json
{"version":2,"response":{"token":"3f0c...64 hex...","expires_in":2592000},"status":true}
```

The token is used exactly like a `login` token (`token` in the POST body) and has the same rules: fixed lifetime from
issue (setting "Mobile API token lifetime", default 30 days; CS-Cart tokens do not slide), permissions of the admin who
created the connection (a vendor admin gets a vendor-scoped token), dead when the admin is disabled / deleted / changes
the password / the vendor is suspended. On `token_invalid` / `token_expired` the app pairs again or logs in.

### Errors

HTTP 200, `status:false`, `error`, `error_code`:

| `error_code` | meaning |
|---|---|
| `pairing_invalid` | no code sent, unknown code, or the admin who made it is no longer an active admin/vendor |
| `pairing_expired` | older than 10 minutes |
| `pairing_used` | already exchanged |
| `too_many_attempts` | more than 10 `pair` calls from one client IP in 15 minutes (`retry_after` seconds + `Retry-After` header) |

Every exchange (admin user id, device name, client IP) and every refusal except `too_many_attempts` is written with PHP
`error_log()` as `Mobile pairing ...`; never the code or the token.

## Admin side

- "Create connection" makes a code for **the logged-in admin only**. It is stored only as a SHA-256 hash.
- "Mobile connections" lists paired devices: device, administrator, created, last used. "Revoke" deletes that device's
  token (its next call answers `token_invalid`). Tokens from a password `login` are not listed and are not touched;
  other devices are not logged out.
- An unused code leaves no token behind and simply expires.

## CS-Cart specifics

- **Multi-Vendor:** a vendor admin has the same page (the menu item and the three modes `mobile`, `create_pairing`,
  `revoke_connection` are allowed for vendors; the rest of the controller stays closed to them). They see and revoke
  only connections of administrators of their own company. A root admin sees all, or only one vendor's when a vendor is
  picked in the company selector. Revoking an id outside the visible set does nothing ("Connection not found").
- Storage: `?:users_module_admin` gets `device_name` (NULL = password login) and `last_used_at` (updated at most once a
  minute); table `?:module_admin_pairing` (`code_hash`, `user_id`, `device_name`, `created_at`, `expires_at`,
  `used_at`), dropped on uninstall, rows purged a day after expiry. Both are created by a fresh install and on first use
  after an in-place upgrade. The exchange is one conditional `UPDATE ... WHERE used_at = 0 AND expires_at >= now`, so
  parallel exchanges of one code give exactly one token.
- Up to 10 live tokens per account and kind: password-login tokens and paired devices are pruned separately, so a login never removes a paired device.
- A code made before the admin changed the password is refused (`pairing_invalid`).
- The 10-per-IP limit uses the socket address (`REMOTE_ADDR`, never `fn_get_ip()`/`X-Forwarded-For`) and its rows sit in
  `?:module_admin_login_attempts` with a hashed IP, so they never count against the login limits. Behind a reverse proxy
  all clients share one budget; set the add-on setting "per-IP login limit" (`login_max_attempts_ip`) to 0 there and the `pair` limit is off too.
- The payload URL uses the scheme of the admin page that made it: open the admin panel over https.
- A restricted (non-root) admin sees and revokes only their own devices; there is no "cancel" for an unused code, it expires after 10 minutes.
