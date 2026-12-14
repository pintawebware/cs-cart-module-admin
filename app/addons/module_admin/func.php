<?php
use Tygh\Registry;
use Tygh\Languages\Languages;
use Tygh\BlockManager\Block;
use Tygh\Tools\SecurityHelper;

error_reporting(E_ERROR | E_PARSE);

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

require_once __DIR__ . '/summary.php';
require_once __DIR__ . '/low_stock.php';
require_once __DIR__ . '/scan.php';

// check.pinta.com.ua (sites, devices, push limit, FCM access token). Override for a stage server with
// define('PINTA_CHECK_URL', 'https://...'); in local_conf.php.
define('MODULE_ADMIN_CHECK_URL', rtrim(defined('PINTA_CHECK_URL') ? PINTA_CHECK_URL : 'https://check.pinta.com.ua', '/'));
define('MODULE_ADMIN_GET_SITE_INFO_URL', MODULE_ADMIN_CHECK_URL . '/api/site');
define('MODULE_ADMIN_DEVICE_URL', MODULE_ADMIN_CHECK_URL . '/api/device');
define('MODULE_ADMIN_GET_ACCESS_TOKEN_URL', MODULE_ADMIN_CHECK_URL . '/api/auth');
define('MODULE_ADMIN_PUSH_URL', MODULE_ADMIN_CHECK_URL . '/api/site/push');

function fn_get_vendor_company() {
    static $cache = [];
    if (fn_allowed_for('MULTIVENDOR')) {
        $token = (string) ($_REQUEST['token'] ?? '');
        if (isset($cache[$token])) {
            return $cache[$token];
        }
        return $cache[$token] = (int) db_get_field("SELECT u.company_id "
            ."FROM ?:users AS u "
            ."INNER JOIN ?:users_module_admin AS uma USING(user_id) "
            ."WHERE uma.token = ?s "
            ."AND u.user_type = 'V'", $token);
    }
    return 0;
}

function fn_answer($array)
{
    if (isset($array['error']) && !isset($array['error_code']) && !empty($GLOBALS['module_admin_error_code'])) {
        $array['error_code'] = $GLOBALS['module_admin_error_code'];
    }
    header('Content-type: application/json;charset=utf-8');
    echo json_encode($array);
    exit;
}

/**
 * Read an add-on setting; the add-on may have been upgraded in place without a
 * reinstall, in which case a newer setting is not in the registry yet.
 */
function fn_module_admin_setting($name, $default, $min = 1)
{
    $value = Registry::get('addons.module_admin.' . $name);
    return ($value !== null && $value !== '' && (int) $value >= $min) ? (int) $value : $default;
}

/**
 * Bring the schema of an in-place upgraded add-on up to date (CS-Cart never runs
 * install queries on upgrade). One cheap SHOW per API request.
 */
function fn_module_admin_ensure_schema()
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (!db_get_row("SHOW COLUMNS FROM ?:users_module_admin LIKE 'issued'")) {
        // Two first requests after an upgrade must not both ALTER.
        db_get_field("SELECT GET_LOCK('module_admin_schema', 10)");
        if (!db_get_row("SHOW COLUMNS FROM ?:users_module_admin LIKE 'issued'")) {
            db_query("ALTER TABLE ?:users_module_admin ADD `issued` int(11) unsigned NOT NULL default '0', ADD KEY `user_id` (`user_id`)");
            // Tokens minted before expiry existed get a fresh window from the upgrade.
            db_query("UPDATE ?:users_module_admin SET issued = ?i", time());
        }
        db_get_field("SELECT RELEASE_LOCK('module_admin_schema')");
    }
    if (!db_get_row("SHOW COLUMNS FROM ?:users_module_admin LIKE 'device_name'")) {
        db_get_field("SELECT GET_LOCK('module_admin_schema', 10)");
        if (!db_get_row("SHOW COLUMNS FROM ?:users_module_admin LIKE 'device_name'")) {
            db_query("ALTER TABLE ?:users_module_admin ADD `device_name` varchar(100) default NULL, ADD `last_used_at` int(11) unsigned NOT NULL default '0'");
        }
        db_get_field("SELECT RELEASE_LOCK('module_admin_schema')");
    }
    if (!db_get_row("SHOW TABLES LIKE '" . Registry::get('config.table_prefix') . "module_admin_pairing'")) {
        db_query(
        "CREATE TABLE IF NOT EXISTS ?:module_admin_pairing ("
        . "`id` int(10) unsigned NOT NULL auto_increment, "
        . "`code_hash` char(64) NOT NULL default '', "
        . "`user_id` mediumint(8) unsigned NOT NULL default '0', "
        . "`device_name` varchar(100) NOT NULL default '', "
        . "`created_at` int(11) unsigned NOT NULL default '0', "
        . "`expires_at` int(11) unsigned NOT NULL default '0', "
        . "`used_at` int(11) unsigned NOT NULL default '0', "
        . "PRIMARY KEY (`id`), UNIQUE KEY `code_hash` (`code_hash`), KEY `expires_at` (`expires_at`)"
        . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
    if (!db_get_row("SHOW TABLES LIKE '" . Registry::get('config.table_prefix') . "module_admin_low_stock'")) {
        db_query(
            "CREATE TABLE IF NOT EXISTS ?:module_admin_low_stock ("
            . "`product_id` int(11) unsigned NOT NULL default '0', "
            . "`notified_at` int(11) unsigned NOT NULL default '0', "
            . "PRIMARY KEY (`product_id`)"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
    if (!db_get_row("SHOW TABLES LIKE '" . Registry::get('config.table_prefix') . "module_admin_login_attempts'")) {
        db_query(
            "CREATE TABLE IF NOT EXISTS ?:module_admin_login_attempts ("
            . "`id` int(10) unsigned NOT NULL auto_increment, "
            . "`ip` varchar(45) NOT NULL default '', "
            . "`login_hash` char(64) NOT NULL default '', "
            . "`attempted` int(11) unsigned NOT NULL default '0', "
            . "PRIMARY KEY (`id`), KEY `login_hash` (`login_hash`, `attempted`), KEY `ip` (`ip`, `attempted`), KEY `attempted` (`attempted`)"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
}

function fn_module_admin_client_ip()
{
    // The socket peer, not fn_get_ip()['host']: that one is taken from the
    // client-supplied X-Forwarded-For and would let an attacker pick a fresh
    // bucket per request. Behind a reverse proxy every client has the proxy's address:
    // set the per-IP limit to 0 (off) there.
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/**
 * Failed attempts are counted per account and per IP inside a sliding window.
 * The key is the resolved user_id (so 'Admin@x' and 'admin@x' share a budget) or,
 * for a name that does not exist, a hash of it - lock behaviour is identical, so
 * existence is not leaked. The attempt is recorded BEFORE the password is checked
 * and re-counted by row id, so a burst of parallel requests cannot all slip
 * through; a success deletes the account's rows.
 * Returns the seconds to wait (0 = go ahead; the caller must then call
 * fn_module_admin_login_succeeded() on success).
 */
function fn_module_admin_login_begin($key)
{
    $window = fn_module_admin_setting('login_lockout_minutes', 15) * 60;
    $now = time();
    $since = $now - $window;
    db_query("DELETE FROM ?:module_admin_login_attempts WHERE login_hash <> 'pair' AND attempted < ?i", $since);
    $id = db_query("INSERT INTO ?:module_admin_login_attempts ?e", [
        'ip' => fn_module_admin_client_ip(),
        'login_hash' => $key,
        'attempted' => $now,
    ]);
    $retry = 0;
    $checks = [
        ['login_hash', $key, fn_module_admin_setting('login_max_attempts', 5)],
        ['ip', fn_module_admin_client_ip(), fn_module_admin_setting('login_max_attempts_ip', 20, 0)],
    ];
    foreach ($checks as list($column, $value, $max)) {
        $times = db_get_fields(
            "SELECT attempted FROM ?:module_admin_login_attempts WHERE ?f = ?s AND attempted >= ?i AND id <= ?i ORDER BY id ASC",
            $column, $value, $since, $id
        );
        if ($max > 0 && count($times) > $max) { // max 0 = check switched off (per-IP behind a proxy)
            // locked until enough of the earlier rows leave the window
            $retry = max($retry, 1, (int) $times[count($times) - $max - 1] + $window - $now);
        }
    }
    if ($retry > 0) {
        db_query("DELETE FROM ?:module_admin_login_attempts WHERE id = ?i", $id); // locked attempts must not extend the lock
    }
    return max(0, $retry);
}

function fn_module_admin_login_succeeded($key)
{
    db_query("DELETE FROM ?:module_admin_login_attempts WHERE login_hash = ?s", $key);
}

/**
 * Every login (device_name null) or pairing mints its own token (one per device); old and surplus ones are
 * pruned, at most 10 live per account and kind.
 */
function fn_get_user_token($id, $device_name = null)
{
    fn_module_admin_ensure_schema();
    $now = time();
    $ttl = fn_module_admin_setting('token_ttl_days', 30) * 86400;
    db_query("DELETE FROM ?:users_module_admin WHERE user_id = ?i AND issued < ?i", $id, $now - $ttl);
    // Password-login tokens and paired devices are pruned separately, so neither pushes the other out.
    $is_login = $device_name === null ? 1 : 0;
    $keep = db_get_fields("SELECT id FROM ?:users_module_admin WHERE user_id = ?i AND (device_name IS NULL) = ?i ORDER BY issued DESC, id DESC LIMIT 9", $id, $is_login);
    if ($keep) {
        db_query("DELETE FROM ?:users_module_admin WHERE user_id = ?i AND (device_name IS NULL) = ?i AND id NOT IN (?n)", $id, $is_login, $keep);
    }
    $token = bin2hex(random_bytes(32));
    db_query("INSERT INTO ?:users_module_admin ?e", [
        'user_id' => $id,
        'token' => $token,
        'issued' => $now,
        'device_name' => $device_name,
        'last_used_at' => $device_name === null ? 0 : $now,
    ]);
    return $token;
}

function fn_module_admin_revoke_tokens($user_id)
{
    db_query("DELETE FROM ?:users_module_admin WHERE user_id = ?i", $user_id);
}

/**
 * Returns an error string, or false for a valid token. An expired token is
 * answered right here with HTTP 200 + status:false + error_code token_expired
 * (installed app versions treat non-2xx as a network failure).
 */
function fn_check_token()
{
    $token = $_REQUEST['token'] ?? '';
    if (!is_string($token) || $token === '') {
        $GLOBALS['module_admin_error_code'] = 'token_missing';
        return 'You need to be logged!';
    }
    fn_module_admin_ensure_schema();
    $row = db_get_row(
        "SELECT uma.id, uma.user_id, uma.token, uma.issued, uma.device_name, uma.last_used_at, u.status, u.user_type, u.password_change_timestamp, c.status AS company_status "
        . "FROM ?:users_module_admin AS uma INNER JOIN ?:users AS u USING (user_id) "
        . "LEFT JOIN ?:companies AS c ON c.company_id = u.company_id WHERE uma.token = ?s",
        $token
    );
    // SQL string equality is case-insensitive; compare the real value.
    if (empty($row) || !hash_equals((string) $row['token'], $token)) {
        $GLOBALS['module_admin_error_code'] = 'token_invalid';
        return 'Token does not exist';
    }
    // Disabled accounts, suspended vendors and tokens older than the last password change are dead.
    if (
        $row['status'] !== 'A'
        || !in_array($row['user_type'], ['A', 'V'], true)
        || (int) $row['password_change_timestamp'] >= (int) $row['issued']
        || ($row['user_type'] === 'V' && $row['company_status'] !== 'A') // suspended vendor
    ) {
        fn_module_admin_revoke_tokens($row['user_id']);
        $GLOBALS['module_admin_error_code'] = 'token_invalid';
        return 'Token does not exist';
    }
    if ((int) $row['issued'] + fn_module_admin_setting('token_ttl_days', 30) * 86400 < time()) {
        db_query("DELETE FROM ?:users_module_admin WHERE id = ?i", $row['id']);
        fn_answer([
            'version' => 2.0,
            'error' => 'Token expired',
            'error_code' => 'token_expired',
            'status' => false,
        ]);
    }
    if ($row['device_name'] !== null && (int) $row['last_used_at'] < time() - 60) {
        db_query("UPDATE ?:users_module_admin SET last_used_at = ?i WHERE id = ?i", time(), $row['id']);
    }
    return false;
}

define('MODULE_ADMIN_PAIRING_TTL', 600);
define('MODULE_ADMIN_VERSION', '4.8.5'); // keep equal to addon.xml: the registry has no add-on version

/**
 * One-time pairing code for $user_id; only its SHA-256 is stored. Returns the code (20 hex, uppercase).
 */
function fn_module_admin_pairing_create($user_id, $device_name)
{
    fn_module_admin_ensure_schema();
    $now = time();
    db_query("DELETE FROM ?:module_admin_pairing WHERE expires_at < ?i", $now - 86400);
    $code = strtoupper(bin2hex(random_bytes(10)));
    db_query("INSERT INTO ?:module_admin_pairing ?e", [
        'code_hash' => hash('sha256', $code),
        'user_id' => (int) $user_id,
        'device_name' => mb_substr(trim((string) $device_name), 0, 100),
        'created_at' => $now,
        'expires_at' => $now + MODULE_ADMIN_PAIRING_TTL,
    ]);
    return $code;
}

/**
 * Store base URL and payload of the QR code.
 */
function fn_module_admin_pairing_payload($code)
{
    $scheme = defined('HTTPS') ? 'https' : 'http';
    $url = (string) Registry::get('config.' . $scheme . '_location');
    return json_encode([
        'v' => 1,
        'u' => rtrim($url, '/'),
        'c' => $code,
        'm' => MODULE_ADMIN_VERSION,
    ], JSON_UNESCAPED_SLASHES);
}

/**
 * More than 10 pair calls from one client IP in 15 minutes are refused. Rows live in the login attempts
 * table, with the IP hashed so they never count against the login limits. Returns seconds to wait (0 = go on).
 */
function fn_module_admin_pair_begin()
{
    $window = 900;
    $max = 10;
    if (fn_module_admin_setting('login_max_attempts_ip', 20, 0) === 0) {
        return 0; // per-IP limits switched off (shop behind a proxy): all clients share one address
    }
    $now = time();
    $ip = 'P' . substr(sha1(fn_module_admin_client_ip()), 0, 40);
    db_query("DELETE FROM ?:module_admin_login_attempts WHERE login_hash = 'pair' AND attempted < ?i", $now - $window);
    $id = db_query("INSERT INTO ?:module_admin_login_attempts ?e", ['ip' => $ip, 'login_hash' => 'pair', 'attempted' => $now]);
    $times = db_get_fields(
        "SELECT attempted FROM ?:module_admin_login_attempts WHERE login_hash = 'pair' AND ip = ?s AND attempted >= ?i AND id <= ?i ORDER BY id ASC",
        $ip, $now - $window, $id
    );
    if (count($times) <= $max) {
        return 0;
    }
    db_query("DELETE FROM ?:module_admin_login_attempts WHERE id = ?i", $id);
    return max(1, (int) $times[count($times) - $max - 1] + $window - $now);
}

function fn_module_admin_pair_log($outcome, $user_id = 0, $device = '')
{
    error_log('Mobile pairing ' . $outcome . ' user=' . (int) $user_id . ' device=' . json_encode((string) $device) . ' ip=' . fn_module_admin_client_ip());
}

/**
 * Exchange a pairing code for a per-device token. The claim is one conditional UPDATE, so parallel
 * exchanges of one code produce one token. Returns the API answer array.
 */
function fn_module_admin_pair($code, $device_name)
{
    fn_module_admin_ensure_schema();
    $fail = function ($error_code, $error) {
        return ['error' => $error, 'error_code' => $error_code, 'version' => 2.0, 'status' => false];
    };
    $retry = fn_module_admin_pair_begin();
    if ($retry > 0) {
        header('Retry-After: ' . $retry);
        return $fail('too_many_attempts', 'Too many attempts, try again later') + ['retry_after' => $retry];
    }
    $code = strtoupper(preg_replace('/\s+/', '', (string) $code));
    $now = time();
    $row = $code === '' ? [] : db_get_row("SELECT * FROM ?:module_admin_pairing WHERE code_hash = ?s", hash('sha256', $code));
    if (empty($row)) {
        fn_module_admin_pair_log('refused unknown');
        return $fail('pairing_invalid', 'Pairing code is not valid');
    }
    $claimed = db_query(
        "UPDATE ?:module_admin_pairing SET used_at = ?i WHERE id = ?i AND used_at = 0 AND expires_at >= ?i",
        $now, $row['id'], $now
    );
    if (!$claimed) {
        $row = db_get_row("SELECT used_at FROM ?:module_admin_pairing WHERE id = ?i", $row['id']);
        if (!empty($row['used_at'])) {
            fn_module_admin_pair_log('refused used');
            return $fail('pairing_used', 'Pairing code was already used');
        }
        fn_module_admin_pair_log('refused expired');
        return $fail('pairing_expired', 'Pairing code has expired');
    }
    $user = db_get_row(
        "SELECT u.user_id, u.status, u.user_type, u.password_change_timestamp, c.status AS company_status FROM ?:users AS u "
        . "LEFT JOIN ?:companies AS c ON c.company_id = u.company_id WHERE u.user_id = ?i",
        $row['user_id']
    );
    if (
        empty($user) || $user['status'] !== 'A' || !in_array($user['user_type'], ['A', 'V'], true)
        || ($user['user_type'] === 'V' && $user['company_status'] !== 'A')
        || (int) $user['password_change_timestamp'] >= (int) $row['created_at'] // password changed after the code was made
    ) {
        fn_module_admin_pair_log('refused user', $row['user_id']);
        return $fail('pairing_invalid', 'Pairing code is not valid');
    }
    $device = mb_substr(trim((string) $device_name), 0, 100);
    if ($device === '') {
        $device = $row['device_name'] !== '' ? $row['device_name'] : 'Mobile app';
    }
    $token = fn_get_user_token((int) $user['user_id'], $device);
    fn_module_admin_pair_log('ok', $user['user_id'], $device);
    return [
        'version' => 2.0,
        'response' => ['token' => $token, 'expires_in' => fn_module_admin_setting('token_ttl_days', 30) * 86400],
        'status' => true,
    ];
}

/**
 * Paired devices visible to the current admin: in Multi-Vendor a vendor (or an admin who picked a
 * vendor) sees only the connections of administrators of that company.
 */
function fn_module_admin_connections_cond($auth)
{
    $own = (int) $auth['user_id'];
    if ($auth['user_type'] === 'V') {
        // a vendor sees the connections of the administrators of their own company
        return (int) $auth['company_id'] ? db_quote(" AND u.company_id = ?i", (int) $auth['company_id']) : db_quote(" AND u.user_id = ?i", $own);
    }
    if (($auth['is_root'] ?? '') !== 'Y') {
        // a restricted admin manages only their own devices
        return db_quote(" AND u.user_id = ?i", $own);
    }
    if (fn_allowed_for('MULTIVENDOR') && (int) Registry::get('runtime.company_id')) {
        return db_quote(" AND (u.company_id = ?i OR u.user_id = ?i)", (int) Registry::get('runtime.company_id'), $own);
    }
    return '';
}

function fn_module_admin_get_connections($auth)
{
    fn_module_admin_ensure_schema();
    return db_get_array(
        "SELECT uma.id, uma.device_name, uma.issued AS created_at, uma.last_used_at, u.user_id, u.email, u.firstname, u.lastname, u.company_id "
        . "FROM ?:users_module_admin AS uma INNER JOIN ?:users AS u USING (user_id) "
        . "WHERE uma.device_name IS NOT NULL" . fn_module_admin_connections_cond($auth) . " ORDER BY uma.id DESC"
    );
}

function fn_module_admin_revoke_connection($id, $auth)
{
    fn_module_admin_ensure_schema();
    $found = db_get_field(
        "SELECT uma.id FROM ?:users_module_admin AS uma INNER JOIN ?:users AS u USING (user_id) "
        . "WHERE uma.id = ?i AND uma.device_name IS NOT NULL" . fn_module_admin_connections_cond($auth),
        $id
    );
    if (!$found) {
        return false;
    }
    db_query("DELETE FROM ?:users_module_admin WHERE id = ?i", $found);
    return true;
}

function fn_get_client_info($client_id)
{
    $response = [];
    $company_id = fn_get_vendor_company();
    if ($company_id) {
        $orderCompanyId = db_get_field("SELECT company_id FROM ?:orders WHERE user_id = ?i and company_id = ?i", $client_id, $company_id);
        if (empty($orderCompanyId)) {
            return [];
        }
    }
    $userInfo = fn_get_user_info($client_id);
    $response['client_id'] = $userInfo['user_id'];
    $response['company_id'] = $userInfo['company_id'];
    $response['fio'] = $userInfo['firstname'];
    if (!empty($userInfo['firstname'])) {
        $response['fio'] = $userInfo['firstname'];
    }

    if (!empty($userInfo['lastname'])) {
        $response['fio'] .= ' ' . $userInfo['lastname'];
    }

    $response['total'] = fn_get_total_sum_orders($client_id);
    $response['quantity'] = '' . fn_get_number_sales_orders($client_id);
    if (!empty($userInfo['email'])) {
        $response['email'] = $userInfo['email'];
    }

    if (!empty($userInfo['phone'])) {
        $response['telephone'] = $userInfo['phone'];
    } else {
        $response['telephone'] = $userInfo['b_phone'];
    }

    $response['currency_code'] = fn_get_currencies_store();
    return array_merge(
        $response,
        db_get_row(
            "SELECT SUM(`status`='D') AS cancelled, SUM(`status`='C') AS completed FROM ?:orders WHERE user_id = ?i" . fn_module_admin_company_cond(),
            $client_id
        )
    );
}

// " AND company_id = N" for a Multi-Vendor token, '' otherwise.
function fn_module_admin_company_cond()
{
    $company_id = fn_get_vendor_company();
    return $company_id ? db_quote(" AND company_id = ?i", $company_id) : '';
}

function fn_get_number_sales_orders($client_id)
{
    return db_get_field("SELECT COUNT(*) FROM ?:orders WHERE user_id = ?i" . fn_module_admin_company_cond(), $client_id);
}

function fn_get_total_sum_orders($client_id)
{
    return (string) db_get_field("SELECT SUM(total) FROM ?:orders WHERE user_id = ?i" . fn_module_admin_company_cond(), $client_id);
}

function fn_get_currencies_store()
{
    return (string) db_get_field("SELECT currency_code FROM ?:currencies WHERE is_primary = 'Y'");
}

function fn_get_client_orders($clientOrders)
{
    $responseArray = [];
    foreach ($clientOrders as $key => $order) {
        $responseArray[$key]['order_id'] = $order['order_id'];
        $responseArray[$key]['order_number'] = $order['order_id'];
        $responseArray[$key]['status'] = fn_get_name_order_status($order['status']);
        $responseArray[$key]['currency_code'] = fn_get_currencies_store();
        $responseArray[$key]['total'] = $order['total'];
        $responseArray[$key]['date_added'] = gmdate('Y-m-d H:i:s', $order['timestamp']);
    }
    return $responseArray;
}

function fn_get_name_order_status($type_status)
{
    if ($type_status == 'N') {
        return '';
    } else {
        $statusId = fn_get_simple_statuses();
        return isset($statusId[$type_status]) ? $statusId[$type_status] : null;
    }
}

function fn_mobile_admin_get_order_history($order_id)
{
    $order = fn_get_order_by_id($order_id);
    if (empty($order)) {
        return false;
    }

    $statusInfo = fn_get_statuses(STATUSES_ORDER, [$order['status']])[$order['status']];



    // orders это массив объектов, состоящий из одного объекта, это для совместимости с опенкартовской версией
    return [
        'orders' => [[
            'name' => $statusInfo['description'],
            'order_status_id' => $statusInfo['status_id'],
            'date_added' => date('Y-m-d H:m:s', $order['timestamp']),
        ]],
        'statuses' => fn_get_status_all_order(),
    ];
}

function fn_get_payment_and_shipping_by_id($order_id)
{
    $query = "SELECT shipping_ids, payment_id, b_address, b_city, b_state, b_country FROM ?:orders WHERE order_id = ?i";
    $company_id = fn_get_vendor_company();
    if ($company_id) {
        $query .= " AND company_id = " . $company_id;
    }
    $order = end(db_get_array($query, $order_id));
    $data = [];
    if ($order !== false) {
        $data['error'] = null;
        $data['answer']['payment_method'] = fn_get_payment_method_by_id($order['payment_id']);
        $data['answer']['shipping_method'] = fn_get_shipping_method_by_id($order['shipping_ids']);
        $data['answer']['shipping_address'] = $order['b_address'] . ', ' . $order['b_city'] . ', ' . $order['b_state'] . ', ' . fn_get_country_by_code($order['b_country']);
    } else {
        $data['error'] = 'error';
    }
    return $data;
}

function fn_get_country_by_code ($countryCode)
{
    $countryName = db_get_fields("SELECT country FROM ?:country_descriptions WHERE code = ?s", $countryCode);
    return implode($countryName);
}

function fn_get_payment_method_by_id($paymentId)
{
    $paymentMethod = db_get_fields("SELECT payment FROM ?:payment_descriptions WHERE payment_id = ?i", $paymentId);
    return implode($paymentMethod);
}

function fn_get_shipping_method_by_id($shippingId)
{
    $shippingMethod = db_get_fields("SELECT shipping FROM ?:shipping_descriptions WHERE shipping_id = ?i", $shippingId);
    return implode($shippingMethod);
}

function fn_get_order_by_id($order_id)
{
    $query = "SELECT * FROM ?:orders WHERE order_id = ?i";
    $company_id = fn_get_vendor_company();
    if ($company_id) {
        $query .= " AND company_id = " . $company_id;
    }
    return db_get_row($query, $order_id);
}

function fn_set_new_address_for_order_by_id($order_id, $newAddress)
{
    $data = [
        'b_address' => $newAddress,
        's_address' => $newAddress
    ];
    $query = "UPDATE ?:orders SET ?u WHERE order_id = ?i";
    $company_id = fn_get_vendor_company();
    if ($company_id) {
        $query .= " AND company_id = " . $company_id;
    }

    return (bool)db_query($query, $data, $order_id);
}

function fn_set_new_city_for_order_by_id($order_id, $newCity)
{
    $data = [
        'b_city' => $newCity,
        's_city' => $newCity
    ];
    $query = "UPDATE ?:orders SET ?u WHERE order_id = ?i";
    $company_id = fn_get_vendor_company();
    if ($company_id) {
        $query .= " AND company_id = " . $company_id;
    }
    return (bool)db_query($query, $data, $order_id);
}

function fn_get_clients($data = [])
{
    $usersWithAllFields = [];
    if (!empty($data['fio'])) {
        $allParams = [];
        $paramsFIO = explode(' ', $data['fio']);

        foreach ($paramsFIO as $key => $value) {
            if ($value == '') {
                unset($paramsFIO[$key]);
            } else {
                $allParams[$key]['firstname'] = $value;
                $allParams[$key]['lastname'] = $value;
            }
        }

        $query = "SELECT user_id, firstname, lastname FROM ?:users WHERE ";
        $company_id = fn_get_vendor_company();
        if ($company_id) {
            $getIdUsers = db_get_fields("SELECT DISTINCT(user_id) FROM ?:orders WHERE company_id = ?i", $company_id);
            $query .= " user_id IN (" . implode(',', $getIdUsers) . ") AND (firstname = ?s OR lastname =?s)";
        } else {
            $query .= "firstname = ?s OR lastname = ?s";
        }
        if ($data['sort'] == 'date_added') {
            $query .= " ORDER BY timestamp DESC";
        }
        foreach ($allParams as $key => $value) {
            $arrayUser[] = db_get_array($query, $value['firstname'], $value['lastname']);
        }

        foreach (end($arrayUser) as $key => $item) {
            $usersWithAllFields[$key]['client_id'] = $item['user_id'];
            $usersWithAllFields[$key]['fio'] = $item['firstname'] . ' ' . $item['lastname'];
            $usersWithAllFields[$key]['total'] = fn_get_total_sum_orders($item['user_id']);
            $usersWithAllFields[$key]['quantity'] = fn_get_number_sales_orders($item['user_id']);
        }

        switch ($data['sort']) {
            case 'sum':
                $usersWithAllFields = fn_sort_array_by_total($usersWithAllFields);
                break;
            case 'quantity':
                $usersWithAllFields = fn_sort_array_by_quantity($usersWithAllFields);
                break;
        }

        if ($data['limit'] > count($usersWithAllFields)) {
            $data['limit'] = count($usersWithAllFields);
        }
        $count = 0;
        $arrayUsersPagination = [];
        for ($i = $data['page'] * $data['limit'] - $data['limit']; $i < $data['page'] * $data['limit']; $i++) {
            $arrayUsersPagination[$count]['client_id'] = $usersWithAllFields[$i]['client_id'];
            $arrayUsersPagination[$count]['fio'] = $usersWithAllFields[$i]['fio'];
            $arrayUsersPagination[$count]['total'] = $usersWithAllFields[$i]['total'];
            $arrayUsersPagination[$count]['currency_code'] = fn_get_currencies_store();
            $arrayUsersPagination[$count]['quantity'] = $usersWithAllFields[$i]['quantity'];
            $count++;
        }
    } else {
        $query = "SELECT user_id, firstname, lastname FROM ?:users";
        $company_id = fn_get_vendor_company();
        if ($company_id) {
            $getIdUsers = db_get_fields("SELECT DISTINCT(user_id) FROM ?:orders WHERE company_id = ?i", $company_id);
            if (empty($getIdUsers)) {
                return [];
            } else {
                $query .= " WHERE user_id IN (" . implode(',', $getIdUsers) . ")";
            }
        }
        if ($data['sort'] == 'user_id') {
            $query .= " ORDER BY user_id ASC";
        }


        $arrayUser[] = db_get_array($query);
        $counter = 0;

        foreach (end($arrayUser) as $key => $item) {
            $usersWithAllFields[$counter]['client_id'] = $item['user_id'];
            $usersWithAllFields[$counter]['fio'] = $item['firstname'] . ' ' . $item['lastname'];
            $usersWithAllFields[$counter]['total'] = fn_get_total_sum_orders($item['user_id']);
            $usersWithAllFields[$counter]['quantity'] = fn_get_number_sales_orders($item['user_id']);
            $counter++;
        }

        switch ($data['sort']) {
            case 'sum':
                $usersWithAllFields = fn_sort_array_by_total($usersWithAllFields);
                break;
            case 'quantity':
                $usersWithAllFields = fn_sort_array_by_quantity($usersWithAllFields);
                break;
            default:
        }
        if ($data['limit'] > count($usersWithAllFields)) {
            $data['limit'] = count($usersWithAllFields);
        }
        $count = 0;
        $arrayUsersPagination = [];
        for ($i = $data['page'] * $data['limit'] - $data['limit']; $i < $data['page'] * $data['limit']; $i++) {
            $arrayUsersPagination[$count]['client_id'] = $usersWithAllFields[$count]['client_id'];
            $arrayUsersPagination[$count]['fio'] = $usersWithAllFields[$count]['fio'];
            $arrayUsersPagination[$count]['total'] = '' . $usersWithAllFields[$count]['total'];
            $arrayUsersPagination[$count]['currency_code'] = fn_get_currencies_store();
            $arrayUsersPagination[$count]['quantity'] = '' . $usersWithAllFields[$count]['quantity'];
            $count++;
        }
    }

    return $arrayUsersPagination;
}

function fn_sort_array_by_quantity($array)
{
    usort($array, function ($a, $b) {
        return ($b['quantity'] - $a['quantity']);
    });
    return $array;
}

function fn_sort_array_by_total($array)
{
    usort($array, function ($a, $b) {
        return $b['total'] - $a['total'];
    });
    return $array;
}

function fn_searchPage(array $pagesList, /*int*/ $needPage)
{
    foreach($pagesList as $chunk => $pages) {
        if (in_array($needPage, $pages)) {
            return $chunk;
        }
    }
    return 0;
}

function fn_get_product_info_by_id_order($order_id)
{
    $response = [];
    $orderInfo = fn_get_order_info($order_id);

    $products = [];
    if (!empty($orderInfo['products'])) {
        $index = 0;
        foreach ($orderInfo['products'] as $key => $product) {
            $imageId = implode(db_get_fields("SELECT detailed_id FROM ?:images_links WHERE object_type='product' AND type='M' AND object_id =?i", $product['product_id']));
            $image = fn_get_image($imageId, 'detailed');
            $products[$index]['image'] = isset($image['image_path']) ? $image['image_path'] : '';
            $products[$index]['name'] = $product['product'];
            $products[$index]['model'] = $product['product_code'];
            $products[$index]['quantity'] = $product['amount'];
            $products[$index]['product_id'] = $product['product_id'];
            $products[$index]['price'] = $product['price'];
            $products[$index]['options'] = [];

            if (isset($product['extra']) && isset($product['extra']['product_options_value'])) {
                foreach ($product['extra']['product_options_value'] as $keyOption => $option) {
                    $products[$index]['options'][$keyOption][$option['option_name']] = $option['variant_name'];
                }
            }
            $index++;
        }
    }

    $info = fn_get_order_by_id($order_id);
    $response['products'] = $products;
    $response['total_order_price']['currency_code'] = fn_get_currencies_store();
    if (!empty($info)) {
        $response['total_order_price']['total_discount'] = $info['subtotal_discount'];
        $response['total_order_price']['total_price'] = $info['subtotal'];
        $response['total_order_price']['shipping_price'] = $info['shipping_cost'];
        $response['total_order_price']['total'] = $info['total'];
    }
    return $response;
}

function fn_get_product_price_by_id($product_id)
{
    $priceProduct = db_get_fields("SELECT price FROM ?:product_prices WHERE product_id = ?i", $product_id);
    return implode($priceProduct);
}

function fn_get_product_amount_in_order($product_id, $order_id)
{
    $count = db_get_fields("SELECT amount FROM ?:order_details WHERE product_id = ?i AND order_id = ?i", $product_id, $order_id);
    return implode($count);
}

function fn_get_product_code_by_id($product_id, $order_id)
{
    $code = db_get_fields("SELECT product_code FROM ?:order_details WHERE product_id = ?i AND order_id = ?i", $product_id, $order_id);
    return implode($code);
}

function fn_get_product_description_by_id($product_id, $lang_code)
{
    $description = db_get_row("SELECT * FROM ?:product_descriptions WHERE product_id = ?i AND lang_code = ?s", $product_id, $lang_code);
    return $description['full_description'];
}

function fn_get_product_info_by($product_id, $lang_code = CART_LANGUAGE)
{
    $query = "SELECT * FROM ?:products WHERE product_id = ?i";
    $company_id = fn_get_vendor_company();
    if ($company_id) {
        $query .= " AND company_id = " . $company_id;
    }

    $arrayAnswer = [];
    $products = db_get_row($query, $product_id);
    if (count($products) > 0) {
        $arrayAnswer['product_id'] = $product_id;
        $arrayAnswer['status_name'] = '' . fn_get_status_name_by_code($products['status']);
        $arrayAnswer['code'] = '' . $products['product_code'];
        $arrayAnswer['name'] = '' . fn_get_product_name($product_id, $lang_code);
        $arrayAnswer['price'] = '' . fn_get_product_price_by_id($product_id);
        $arrayAnswer['currency_code'] = fn_get_currencies_store();
        $arrayAnswer['quantity'] = '' . $products['amount'];
        $arrayAnswer['categories'] = fn_get_category_name_by_product_id_all($product_id);
        $arrayAnswer['description'] = '' . fn_get_product_description_by_id($product_id, $lang_code);
        $arrayAnswer['images'] = fn_get_array_images_product_by_id($product_id);
        $arrayAnswer['options'] = fn_get_product_options_by_id($product_id);
    } else {
        $arrayAnswer = '';
    }
    return $arrayAnswer;
}

function fn_get_status_name_by_code($status)
{
    $statusName = fn_get_status_id_by_code($status);
    if ($status == 'A') {
        $statusName = 'Enabled';
    }
    if ($status == 'D') {
        $statusName = 'Disabled';
    }
    return $statusName;
}

function fn_sort_array_by_image_id($array)
{
    usort($array, function ($a, $b) {
        return $a['image_id'] - $b['image_id'];
    });
    return $array;
}

function fn_get_array_images_product_by_id($product_id)
{
    $imagesIds = db_get_array("SELECT `detailed_id`, `type` "
        ."FROM `?:images_links` "
        ."WHERE `object_type`='product' "
        ."AND `object_id`=?i "
        ."ORDER BY `type` ASC", $product_id);
    $imagesPaths = [];

    $counter = 0;
    foreach ($imagesIds as $key => $item) {
        if ($item['type'] == 'M') {
            $path = fn_get_image($item['detailed_id'], 'detailed')['image_path'];
            $imagesPaths[$counter]['image_id'] = '-1';
            $imagesPaths[$counter]['image'] = $path;
            $counter++;
            unset($imagesIds[$key]);
        }
    }

//    if (empty($imagesPaths) || is_null($imagesPaths)) {
//        $imagesPaths[0]['image_id'] = '-1';
//        $imagesPaths[0]['image'] = '';
//        $counter++;
//    }

    foreach ($imagesIds as $key => $item) {
        $path = fn_get_image($item['detailed_id'], 'detailed')['image_path'];
        $idImage = fn_get_image($item['detailed_id'], 'detailed')['image_id'];
        $imagesPaths[$counter]['image_id'] = $idImage;
        $imagesPaths[$counter]['image'] = $path;
        $counter++;
    }

    if (empty($imagesPaths)) {
        $imagesPaths[0]['image_id'] = '-1';
        $imagesPaths[0]['image'] = '';
    }
    return fn_sort_array_by_image_id($imagesPaths);
}

function fn_get_one_images_product_by_id($product_id)
{
    $imagesIds = db_get_fields("SELECT detailed_id FROM ?:images_links WHERE object_type='product' AND type = 'M' AND object_id =?i", $product_id);
    $imagesPaths = [];
    foreach ($imagesIds as $item) {
        $imagesPaths = fn_get_image($item, 'detailed')['image_path'];
    }
    if (empty($imagesIds)) {
        return '';
    } else {
        return $imagesPaths;
    }
}

function fn_get_product_list($page, $limit, $name = '')
{
    $query = "SELECT * FROM ?:products p LEFT JOIN ?:product_descriptions pd ON p.product_id = pd.product_id WHERE pd.lang_code = ?s";

    $company_id = fn_get_vendor_company();

    $lang_code = CART_LANGUAGE;

    $params = [];
    $params[] = $lang_code;

    if ($company_id) {
        $query .= " AND p.company_id = " . $company_id;
    }

    if (!empty($name)) {
        $query .= " AND pd.product LIKE ?s";
        $params[] = '%' . $name . '%';
    }

    $query .= " LIMIT ?i, ?i";
    $params[] = (int) $page;
    $params[] = (int) $limit;

    $allProducts = db_get_array($query, ...$params);

    $arrayResponse = [];

    if (count($allProducts) > 0) {
        foreach ($allProducts as $key => $value) {
            $arrayResponse[$key]['product_id'] = $value['product_id'];
            $arrayResponse[$key]['code'] = $value['product_code'];
            $arrayResponse[$key]['name'] = $value['product'];
            $arrayResponse[$key]['price'] = fn_get_product_price_by_id($value['product_id']);
            $arrayResponse[$key]['currency_code'] = fn_get_currencies_store();
            $arrayResponse[$key]['quantity'] = $value['amount'];
            $arrayResponse[$key]['category'] = '' . fn_get_category_name_by_product_id($value['product_id']);
            $arrayResponse[$key]['image'] = '' . fn_get_one_images_product_by_id($value['product_id']);
        }
    }

    return $arrayResponse;
}

function fn_sort_array_by_category_id($array)
{
    usort($array, function ($a, $b) {
        return ($a['category_id'] - $b['category_id']);
    });
    return $array;
}

function fn_get_category_name_by_product_id_all($productId)
{
    $response = [];
    $categoryIds = db_get_array("SELECT category_id FROM ?:products_categories WHERE product_id = ?i", $productId);
    foreach ($categoryIds as $key => $value) {
        $cat = db_get_field("SELECT id_path FROM ?:categories WHERE category_id = ?i", $value['category_id']);
        if ($cat) {
            $categoryList[$key] = $cat;
        }
    }
    if (isset($categoryList)) {
        foreach ($categoryList as $key => $value) {
            $response[$key] = fn_get_line_category_product(explode('/', $value));
        }
    }

    return fn_sort_array_by_category_id($response);
}

function fn_get_line_category_product($arrayCategotyList)
{
    $responseCategory = [];
    $array = [];
    foreach ($arrayCategotyList as $key => $value) {
        $responseCategory['category_id'] = $value;
        $array[$key] = db_get_fields("SELECT category FROM ?:category_descriptions WHERE category_id = ?i", $value)[0];
    }
    $responseCategory['name'] = implode(' - ', $array);
    return $responseCategory;
}

function fn_get_category_name_by_product_id($productId)
{
    $categoryId = db_get_fields("SELECT category_id FROM ?:products_categories WHERE product_id = ?i", $productId);
    if (isset($categoryId[0])) {
        $categoryName = db_get_fields("SELECT category FROM ?:category_descriptions WHERE category_id = ?i", $categoryId[0]);
        return $categoryName[0];
    }

    return '';
}

function fn_get_total_customers($data = [])
{
    $company_id = fn_get_vendor_company();
    if (!empty($data['filter'])) {
        $sql = "SELECT * FROM ?:users AS u ";
        if ($company_id) {
            $sql .= "INNER JOIN ?:orders AS o USING (`user_id`) ";
        }
        switch ($data['filter']) {
            case 'day':
                $timestamp = time();
                $sql .= "WHERE (FROM_UNIXTIME(u.`timestamp`, '%Y-%m-%d') = FROM_UNIXTIME(" . $timestamp . ",'%Y-%m-%d'))";
                break;
            case 'week':
                $date_w = strtotime('-' . date('w') . ' days');
                $sql .= "WHERE (u.`timestamp` >= " . $date_w . ")";
                break;
            case 'month':
                $date_m = strtotime(date('Y') . '-' . date('m') . '-1');
                $sql .= "WHERE (u.`timestamp` >= " . $date_m . ")";
                break;
            case 'year':
                $date_y = strtotime(date('Y') . '-1');
                $sql .= "WHERE (u.`timestamp` >= " . $date_y . ")";
                break;
            default:
                return false;
        }
        if ($company_id) {
            $sql .= " AND o.company_id = ?i";
            return db_get_array($sql, $company_id);
        }
        return db_get_array($sql);
    }
    $sql = "SELECT COUNT(DISTINCT user_id) FROM ?:users";
    if ($company_id) {
        $sql .= " INNER JOIN ?:orders AS o USING (`user_id`) WHERE o.company_id = ?i";
        return db_get_field($sql, $company_id);
    }
    return db_get_field($sql);
}

function fn_get_total_orders($data = [])
{
    $company_id = fn_get_vendor_company();
    if (!empty($data['filter'])) {
        switch ($data['filter']) {
            case 'day':
                $timestamp = time();
                $sql = "SELECT * FROM ?:orders WHERE (FROM_UNIXTIME(`timestamp`, '%Y-%m-%d') = FROM_UNIXTIME(" . $timestamp . ",'%Y-%m-%d'))";
                break;
            case 'week':
                $date_w = strtotime('-' . date('w') . ' days');
                $sql = "SELECT * FROM ?:orders WHERE (`timestamp` >= " . $date_w . ")";
                break;
            case 'month':
                $date_m = strtotime(date('Y') . '-' . date('m') . '-1');
                $sql = "SELECT * FROM ?:orders WHERE (`timestamp` >= " . $date_m. ")";
                break;
            case 'year':
                $date_y = strtotime(date('Y') . '-1');
                $sql = "SELECT * FROM ?:orders WHERE (`timestamp` >= " . $date_y. ")";
                break;
            default:
                return false;
        }
        if ($company_id) {
            $sql .= " AND (`company_id` = ?i)";
            return db_get_array($sql, $company_id);
        }
        return db_get_array($sql);
    }
    $sql = "SELECT count(*) FROM ?:orders";
    if ($company_id) {
        $sql .= " WHERE company_id = ?i";
        return db_get_field($sql, $company_id);
    }
    return db_get_field($sql);
}

function fn_get_total_sales($data = [])
{
    $filter = '';
    $company_id = fn_get_vendor_company();
    if ($company_id) {
        $filter = " AND company_id = " . $company_id;
    }

    $total = 0;
    $orders = db_get_array("SELECT * FROM ?:orders WHERE 1" . $filter);
    if (!empty($data['this_year'])) {
        $date_y = strtotime(date('Y') . '-1');
        $orders = db_get_array("SELECT * FROM ?:orders WHERE timestamp >= " . $date_y . $filter);
    }
    foreach ($orders as $value) {
        $total += $value['total'];
    }
    return $total;
}

function fn_get_status_id_custom($statusId)
{
    $statuses = fn_get_statuses();

    $status = false;
    foreach ($statuses as $key => $value) {
        if ($value['status_id'] == $statusId) {
            $status = $value['status'];
        }
    }
    return $status;
}

function fn_get_max_order_price()
{
    return implode(db_get_fields("SELECT MAX(total) FROM ?:orders WHERE status <> 'D'" . fn_module_admin_company_cond()));
}

function fn_get_orders_custom($data = [])
{
    $query = '';
    if (isset($data['filter'])) {
        if (!empty($data['filter']['order_status_id'])) {
            $statusCode = fn_get_status_code_by_id($data['filter']['order_status_id']);
            $query .= "WHERE status = '" . $statusCode . "'";
        } else {
            $query .= "WHERE status <> 'D'";
        }
        if (!empty($data['filter']['fio']) && $data['filter']['fio'] !== 'null') {
            if (!ctype_digit($data['filter']['fio']) && intval($data['filter']['fio']) == 0) {
                $query .= ' AND';
                $allParams = [];
                $paramsFIO = explode(' ', $data['filter']['fio']);
                foreach ($paramsFIO as $key => $value) {
                    if ($value == '') {
                        unset($paramsFIO[$key]);
                    } else {
                        $allParams[$key]['firstname'] = $value;
                        $allParams[$key]['lastname'] = $value;
                    }
                }
                $query .= " (b_firstname LIKE " . db_quote('?l', '%' . $allParams[0]['firstname'] . '%') . " OR b_lastname LIKE " . db_quote('?l', '%' . $allParams[0]['lastname'] . '%');
                foreach ($allParams as $key => $param) {
                    if ($key != $param[0]) {
                        $query .= " OR b_firstname LIKE " . db_quote('?l', '%' . $param['firstname'] . '%') . " OR b_lastname LIKE " . db_quote('?l', '%' . $param['lastname'] . '%');
                    }
                }
                $query .= ") ";
            } elseif (intval($data['filter']['fio']) !== 0 && (strlen(intval($data['filter']['fio'])) < 6)) {
                $query .= ' AND';
                $order_id = (int)$data['filter']['fio'];

                $query .= " (order_id = " . $order_id . ") ";
            } elseif (intval($data['filter']['fio']) !== 0) {
                $query .= ' AND';
                $str = str_replace(' ', '%', $data['filter']['fio']);

                $query .= " (s_phone LIKE " . db_quote('?l', '%' . $str . '%') . " OR phone LIKE " . db_quote('?l', '%' . $str . '%') . ") ";
            }
        }
        if ($data['filter']['min_price'] == 0) {
            $data['filter']['min_price'] = 1;
        }

        // cast to float: these two values were being concatenated raw into the SQL
        // string (e.g. max_price=1 OR company_id=2 # bypassed the company scope below)
        if (isset($data['filter']['min_price']) && isset($data['filter']['max_price']) && !empty($data['filter']['max_price']) && $data['filter']['max_price'] != 0 && $data['filter']['min_price'] !== 0 && !empty($data['filter']['min_price'])) {
            $query .= ' AND';
            $query .= " total > " . (float) $data['filter']['min_price'] . " AND total <= " . (float) $data['filter']['max_price'];
        }

        if (isset($data['filter']['date_min']) && !empty($data['filter']['date_min'])) {
            $date_min = (int) strtotime($data['filter']['date_min']);
            $query .= " AND timestamp > " . $date_min;
        }

        if (isset($data['filter']['date_max']) && !empty($data['filter']['date_max'])) {
            $date_min = (int) strtotime($data['filter']['date_max']);
            $query .= " AND timestamp < " . $date_min;
        }

    } else {
        $query = "WHERE status <> 'D'";
    }
    // Was only applied inside the `isset($data['filter'])` branch above, so a
    // plain `orders` call with no filter params at all (the common case) returned
    // every company's orders to a vendor token.
    $company_id = fn_get_vendor_company();
    if ($company_id) {
        $query .= " AND company_id = " . (int) $company_id;
    }
    $query .= " ORDER BY order_id DESC LIMIT " . (int) $data['limit'] . " OFFSET " . (int) $data['page'];
    $listOrders = db_get_array("SELECT * FROM ?:orders " . $query);
    $sum = 0;
    $quantity = 0;
    foreach ($listOrders as $value) {
        $sum = $sum + $value['total'];
        $quantity++;
    }
    $listOrders['totalsumm'] = (string) $sum;
    $listOrders['quantity'] = $quantity;
    return $listOrders;
}

function fn_get_status_code_by_id($statusId)
{
    $status = fn_get_statuses();
    $statusCode = '';
    foreach ($status as $key => $value) {
        if ($value['status_id'] == $statusId) {
            $statusCode = $value['status'];
        }
    }
    return $statusCode;
}

function fn_get_status_all_order()
{
    $statuses = fn_get_statuses();
    $answer = [];
    foreach ($statuses as $key => $value) {
        $answer[] = [
            'name' => $value['description'],
            'order_status_id' => $value['status_id'],
            'language_id' => fn_get_languages()[$value['lang_code']]['lang_id'],
        ];
    }
    return $answer;
}

function fn_set_quantity_for_product($productId, $quantity)
{
    $data = [
        'amount' => $quantity
    ];
    return boolval(db_query("UPDATE ?:products SET ?u WHERE product_id = ?i", $data, $productId));
}

function fn_update_product_name($productId, $name)
{
    $data = [
        'product' => $name
    ];
    return boolval(db_query("UPDATE ?:product_descriptions SET ?u WHERE product_id = ?i", $data, $productId));
}

function fn_update_product_new($data = [])
{
    $dataProducts = [];
    $dataDescription = [];
    $dataCategory = [];

    if (!empty($data['quantity'])) {
        $dataProducts['amount'] = $data['quantity'];
    }
    if (!empty($data['code'])) {
        $dataProducts['product_code'] = $data['code'];
    }
    if (!is_null($data['status'])) {
        if ($data['status'] == '0') {
            $status = 'A';
        } else {
            $status = 'A';
        }
        $dataProducts['status'] = $status;
    }
    if (!empty($data['name'])) {
        $dataDescription['product'] = $data['name'];
    }
    if (!empty($data['description'])) {
        $dataDescription['full_description'] = $data['description'];
    }
    if (!empty($data['categories'])) {
        $dataCategory['category_id'] = $data['categories'];
    } else {
        $dataCategory['category_id'] = 0;
    }

    if ($data['product_id'] != '0') {
        $productId = $data['product_id'];
    } else {
        if (!empty($dataProducts)) {
            $dataProducts['company_id'] = fn_get_vendor_company();
            if (!$dataProducts['company_id']) {
                $dataProducts['company_id'] = Registry::get('runtime.company_id');
            }
            $productId = db_query("INSERT INTO ?:products ?e ", $dataProducts);
        }
    }

    if ( isset($_FILES['image']) && !empty($_FILES['image']) ) {
        $files = $_FILES['image'];
        $count = 0;
        foreach ( $files as $file ) {

            $image =  $files['tmp_name'][$count];
            $name = $files['name'][$count];
            if(is_uploaded_file($image)) {
                // Only the client-supplied $name was used for the stored extension —
                // a valid image (passes getimagesize) could still be named "shell.php"
                // and land in the public images/ dir. Derive the extension from the
                // detected MIME type instead of trusting the upload's filename.
                $imageInfo = getimagesize($image);
                $extByMime = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/gif'  => 'gif',
                    'image/webp' => 'webp',
                ];
                $ext = $imageInfo ? ($extByMime[$imageInfo['mime']] ?? null) : null;
                if ($ext !== null) {
                    $width = $imageInfo[0];
                    $height = $imageInfo[1];
                    $nameImage = time() . rand() . '.' . $ext;
                    fn_add_images_to_product($nameImage, $width, $height, $productId, 'A');
                    if ( fn_allowed_for('MULTIVENDOR') ) move_uploaded_file($image, 'images/detailed/12/' . basename($nameImage));
                    else move_uploaded_file($image, 'images/detailed/8/' . basename($nameImage));
                }
            }
            $count++;
        }
    }



    if (!empty($data['price'])) {
        $dataPrice['price'] = $data['price'];
    }
    if ($data['product_id'] != '0') {
        if (!empty($dataCategory['category_id'])) {

            db_query("DELETE FROM ?:products_categories WHERE product_id = ?i", $data['product_id']);
            foreach ($dataCategory['category_id'] as $key => $value) {
                $listCategories = [
                    'product_id' => $data['product_id'],
                    'category_id' => $value,
                    'link_type' => 'M',
                    'position' => 0
                ];
                $result = db_query("INSERT INTO ?:products_categories ?e ", $listCategories);
            }
        }

        if (isset($data['options']) && !empty($data['options'])) {
            $idsProduct = db_get_array("SELECT option_id FROM ?:product_options WHERE product_id = ?i", $data['product_id']);
            // product_id used to be concatenated raw into this query (SQL injection,
            // e.g. product_id=79 AND SLEEP(4)); ?i binds it as an integer instead.
            db_query('
                DELETE po, pod, pov, povd
                FROM
                    `cscart_product_options` po
                    JOIN `cscart_product_options_descriptions` pod ON po.`option_id` = pod.`option_id`
                    JOIN `cscart_product_option_variants` pov ON pod.`option_id` = pov.`option_id`
                    JOIN `cscart_product_option_variants_descriptions` povd ON pov.`variant_id` = povd.`variant_id`
                WHERE
                    po.`product_id` = ?i', $data['product_id']);

            fn_add_options_to_product($productId, $data['options']);
        }
        if (!empty($dataProducts)) {
            db_query("UPDATE ?:products SET ?u WHERE product_id = ?i", $dataProducts, $data['product_id']);
        }
        if (!empty($dataDescription)) {
            db_query("UPDATE ?:product_descriptions SET ?u WHERE product_id = ?i", $dataDescription, $data['product_id']);
        }
        if (!empty($dataPrice)) {
            db_query("UPDATE ?:product_prices SET ?u WHERE product_id = ?i", $dataPrice, $data['product_id']);
        }
        $response = [];
        $response['product_id'] = $data['product_id'];
        $response['images'] = fn_get_array_images_product_by_id($data['product_id']);
        return $response;
    } else {
        if (!empty($dataDescription)) {
            $dataDescription['product_id'] = $productId;
            if (isset($data['lang_code']) && $data['lang_code']) {
                $dataDescription['lang_code'] = $data['lang_code'];
            } else {
                $dataDescription['lang_code'] = CART_LANGUAGE;
            }
            db_query("INSERT INTO ?:product_descriptions ?e ", $dataDescription);
        }

        foreach ($dataCategory['category_id'] as $key => $value) {
            $listCategories = [
                'product_id' => $productId,
                'category_id' => $value,
                'link_type' => 'M',
                'position' => 0,
            ];
            $result = db_query("INSERT INTO ?:products_categories ?e ", $listCategories);
        }

        if (!empty($dataPrice)) {
            $dataPrice['product_id'] = $productId;
            $dataPrice['lower_limit'] = 1;
            db_query("INSERT INTO ?:product_prices ?e ", $dataPrice);
        }

        if (!empty($data['options'])) {
            fn_add_options_to_product($productId, $data['options']);
        }

        $response = [];
        $response['product_id'] = $productId;
        $imagesList = fn_get_array_images_product_by_id($productId);
        if (!empty($imagesList)) {
            $idMainImage = $imagesList[0]['image_id'];
            $data = [
                'type' => 'M'
            ];
            $mainImage = db_query("UPDATE ?:images_links SET ?u WHERE object_id = ?i AND detailed_id = ?i", $data, $productId, $idMainImage);
            if ($mainImage == '1') {
                $imagesList[0]['image_id'] = '-1';
            }
        }
        $response['images'] = $imagesList;
        return $response;
    }
}

function fn_add_options_to_product($productId, $options)
{
    foreach ($options as $option) {
        $optionsData = [
            'product_id' => $productId,
        ];
        $optionId = db_query("INSERT INTO ?:product_options ?e ", $optionsData);
        db_query("INSERT INTO ?:product_options_descriptions ?e ", [
            'option_id' => $optionId,
            'lang_code' => CART_LANGUAGE,
            'option_name' => isset($option['name']) ? $option['name'] : '',
        ]);

        foreach ($option['variant'] as $value) {
            $variantId = db_query("INSERT INTO ?:product_option_variants ?e ", [
                'option_id' => $optionId,
            ]);

            db_query("INSERT INTO ?:product_option_variants_descriptions ?e ", [
                'variant_id' => $variantId,
                'lang_code' => CART_LANGUAGE,
                'variant_name' => $value,
            ]);
        }
    }
}

function fn_add_images_to_product($imagePath, $width, $height, $productId, $type)
{

    $dataIm = array(
        'image_path' => $imagePath,
        'image_x' => $width,
        'image_y' => $height,
    );
    $addImage = db_query('INSERT INTO ?:images ?e', $dataIm);

    $dataNew = array(
        'object_id' => $productId,
        'object_type' => 'product',
        'image_id' => 0,
        'detailed_id' => $addImage,
        'type' => $type,
        'position' => 0,
    );
    $images = db_query('INSERT INTO ?:images_links ?e', $dataNew);

}

function fn_get_status_id_by_code($codeStatus)
{
    $statuses = fn_get_statuses();
    $status = false;
    foreach ($statuses as $key => $value) {
        if ($value['status'] == $codeStatus) {
            $status = $value['status_id'];
        }
    }
    return $status;
}

function fn_get_category_list($categoryId)
{
    $response = [];
    $categoryList = db_get_array("SELECT category_id, level FROM ?:categories WHERE parent_id = ?i", $categoryId);
    if (count($categoryList) > 0) {
        foreach ($categoryList as $key => $value) {
            $response[$key]['category_id'] = $value['category_id'];
            $response[$key]['name'] = fn_get_category_name_by_id($value['category_id']);
            if ($value['level'] <= 2) {
                $response[$key]['parent'] = true;
            } else {
                $response[$key]['parent'] = false;
            }
        }
        return $response;
    } else {
        $categoryList = db_get_array("SELECT category_id, level FROM ?:categories WHERE category_id = ?i", $categoryId);
        foreach ($categoryList as $key => $value) {
            $response[$key]['category_id'] = $value['category_id'];
            $response[$key]['name'] = fn_get_category_name_by_id($value['category_id']);
            if ($value['level'] <= 2) {
                $response[$key]['parent'] = true;
            } else {
                $response[$key]['parent'] = false;
            }
        }

        print_r($response);
        die();
        return $response;
    }
}

function fn_get_category_list_root()
{
    $categoryList = db_get_array("SELECT category_id FROM ?:categories WHERE parent_id = 0");
    if (count($categoryList) > 0) {
        foreach ($categoryList as $key => $value) {
            $response[$key]['category_id'] = $value['category_id'];
            $response[$key]['name'] = fn_get_category_name_by_id($value['category_id']);
            if ($value['level'] <= 2) {
                $response[$key]['parent'] = true;
            } else {
                $response[$key]['parent'] = false;
            }
        }
        return $response;
    } else {
        return null;
    }
}

function fn_get_category_name_by_id($categoryId)
{
    $name = db_get_fields("SELECT category FROM ?:category_descriptions WHERE category_id = ?i", $categoryId);
    return $name[0];
}
// -------------------------------- //

function fn_delete_main_image($response)
{
    $answer = [];
    if ($response['image_id'] == '-1') {
        $imageId = db_get_field("SELECT detailed_id FROM ?:images_links WHERE object_type = 'product' AND object_id = ?i AND type = 'M'", $response['product_id']);
        $delete = db_query("DELETE FROM ?:images_links WHERE object_type = 'product' AND object_id = ?i AND type = 'M'", $response['product_id']);
        $imagePath = db_get_field("SELECT image_path FROM ?:images WHERE image_id = ?i", $imageId);
        $answer['product_id'] = $response['product_id'];
        $answer['images'] = fn_get_array_images_product_by_id($response['product_id']);
        unlink('images/detailed/1/' . $imagePath);
    } else {
        // Only delete the `images` row/file if image_id actually belongs to
        // product_id — before this check, any image_id was deleted regardless
        // of which product it was linked to (IDOR: delete another vendor's image).
        $linked = db_get_field("SELECT detailed_id FROM ?:images_links WHERE object_type = 'product' AND object_id = ?i AND detailed_id = ?i", $response['product_id'], $response['image_id']);
        if (!empty($linked)) {
            db_query("DELETE FROM ?:images_links WHERE object_type = 'product' AND object_id = ?i AND detailed_id = ?i", $response['product_id'], $response['image_id']);
            $imagePath = db_get_field("SELECT image_path FROM ?:images WHERE image_id = ?i", $response['image_id']);
            db_query("DELETE FROM ?:images WHERE image_id = ?i", $response['image_id']);
            unlink('images/detailed/1/' . $imagePath);
        }
        $answer['product_id'] = $response['product_id'];
        $answer['images'] = fn_get_array_images_product_by_id($response['product_id']);
    }
    return $answer;
}

function fn_print($array)
{
    echo '<pre>';
    var_dump($array);
    echo '</pre>';
    die;
}

function get_productId_by_orderId($orderId)
{
    $response = array_shift(db_get_array("SELECT product_id FROM ?:order_details WHERE order_id = ?i", $orderId));
    if (isset($response['product_id'])) {
        return $response['product_id'];
    } else {
        return 0;
    }
}

function fn_get_product_options_by_id($productId)
{
    $company_id = fn_get_vendor_company();
    if ($company_id && !db_get_field("SELECT product_id FROM ?:products WHERE product_id = ?i AND company_id = ?i", $productId, $company_id)) {
        return '';
    }
    $optionIds = db_get_fields("SELECT * FROM ?:product_options WHERE product_id = ?i", $productId);

    if (count($optionIds) > 0) {
        $optionNames = [];
        foreach ($optionIds as $key => $value) {
            $optionNames[$key]['optionId'] = $value;
            $optionNames[$key]['name'] = db_get_field("SELECT option_name FROM ?:product_options_descriptions WHERE option_id = ?i", $value);
        }

        foreach ($optionIds as $key => $value) {
            $oneVariant = db_get_fields("SELECT * FROM ?:product_option_variants WHERE option_id = ?i", $value);
            if (count($oneVariant) > 0) {
                foreach ($oneVariant as $keyVar => $var) {
                    $varianName = array_shift(db_get_fields("SELECT variant_name FROM ?:product_option_variants_descriptions WHERE variant_id = ?i", $var));

                    $optionNames[$key]['values'][$keyVar]['variant_id'] = $var;
                    $optionNames[$key]['values'][$keyVar]['name'] = $varianName;
                }
            }
        }

        return $optionNames;
    }
    return '';
}

function fn_module_admin_place_order(&$order_id, &$auth, $action = '', $issuer_id = null, &$parent_order_id = 0)
{
    $order = fn_get_order_by_id($order_id);
    if (count($order) > 0) {
        $body = 'New Order №' . $order_id. ' for the amount of ' . number_format($order['total'], 2, '.', '');
        fn_module_admin_send_notifications([
            'action' => 'place_new_order',
            'body' => $body,
            'data' => [
                'order_id' => $order_id,
                'total' => number_format($order['total'], 2, '.', ''),
                'currency_code' => fn_get_currencies_store(),
                'site_url' => Registry::get('config.current_location')
            ]
        ]);
    }
}

// Disabling an admin must end their mobile sessions
// (also keeps a disabled-then-re-enabled account from resurrecting old tokens).
function fn_module_admin_update_profile($action, $user_data, $current_user_data)
{
    if ($action != 'add') {
        $user_id = (int) ($user_data['user_id'] ?? $current_user_data['user_id'] ?? 0);
        // (a password change is caught per request by password_change_timestamp >= issued)
        if ($user_id && isset($user_data['status']) && $user_data['status'] !== 'A') {
            fn_module_admin_revoke_tokens($user_id);
        }
        return;
    }
    if (!($user_data['timestamp'] - 60*60 <= time()) && (time() <= $user_data['timestamp'])) {
        return;
    }

    $body = 'New Customer ' . $user_data['email'];
    fn_module_admin_send_notifications([
        'action' => 'new_customer',
        'body' => $body,
        'data' => [
            'customer_id' => $user_data['user_id'],
            'customer_email' => $user_data['email'],
            'site_url' => Registry::get('config.current_location')
        ]
    ]);
}

// Bulk/inline status switches in the users list bypass fn_update_user().
function fn_module_admin_tools_change_status($params, $result)
{
    if (($params['table'] ?? '') === 'users') {
        db_query("DELETE uma FROM ?:users_module_admin AS uma INNER JOIN ?:users AS u USING (user_id) WHERE u.status <> 'A'");
    }
}

function fn_module_admin_post_delete_user($user_id, $user_data, $result)
{
    if ($result) {
        fn_module_admin_revoke_tokens($user_id);
    }
}

function fn_module_admin_add_discussion_post_post($post_data, $send_notifications)
{
    $object_id = fn_get_object_id_by_discussion_thread_id($post_data['thread_id']);
    $body = $post_data['name'] . ' added a new review';
    fn_module_admin_send_notifications([
        'action' => 'new_review',
        'body' => $body,
        'data' => [
            'object_id' => $object_id,
            'review_name' => $post_data['name'],
            'review_rating_value' => $post_data['rating_value'],
            'review_message' => $post_data['message'],
            'site_url' => Registry::get('config.current_location'),
        ]
    ]);   
}

function fn_get_object_id_by_discussion_thread_id($id)
{
    return db_get_array("SELECT object_id FROM `?:discussion` WHERE `thread_id` = ?i", $id)[0]['object_id'];
}

function fn_module_admin_change_order_status($status_to, $status_from, $order_info, $force_notification, $order_statuses, $place_order)
{
    if (!$place_order) {
        $body = 'Status changed for order №' . $order_info['order_id'] . ': ' . fn_get_name_order_status($status_to);
        fn_module_admin_send_notifications([
            'action' => 'order_status_changed',
            'body' => $body,
            'data' => [
                'order_id' => $order_info['order_id'],
                'order_status' => $status_to,
                'site_url' => Registry::get('config.current_location'),       
            ]
        ]);
    }
}

function fn_module_admin_send_notifications($msg_data) {
    $site_info = fn_module_admin_get_site_info();
    $site_id = $site_info['site_id'];
    $get_push_limit = fn_module_admin_get_push_limit($site_id);
    $is_limit_exeded = isset($get_push_limit['isLimitExeded']) ? $get_push_limit['isLimitExeded'] : true;
    $devices = $site_info['devices'];
    $access_token = fn_module_admin_get_access_token();

    if ($devices && $access_token) {
        $msg_ios = fn_module_admin_create_message_ios($msg_data);
        $msg_android = fn_module_admin_create_message_android($msg_data);
    
        if (!$is_limit_exeded) {
            foreach ($devices as $device) {
                $fields = ['message' => $device['device_platform'] == 'ios' ? $msg_ios : $msg_android];
                $fields['message']['token'] = $device['device_token'];
                fn_module_admin_send_curl($fields, $access_token, $site_id);
            }
        }
    }
}

function fn_module_admin_create_message_ios($msg_data) {
    return [
        'notification' => [
            'title' => Registry::get('config.current_location'),
            'body'=> $msg_data['body']
        ],
        'apns' => [
            'headers' => [
                'apns-priority' => '10',
            ],
            'payload' => [
                'aps' => [
                    'alert' => [
                      'title' => Registry::get('config.current_location'),
                      'body'=> $msg_data['body']
                    ],
                    'sound' => 'default',
                    'content-available' => 1,
                    'mutable-content' => 1,
                ],
            ],
        ],   
        'data' => [
            $msg_data['action'] => json_encode($msg_data['data']),
            'event_type' => $msg_data['action']
        ]
    ];
}

function fn_module_admin_create_message_android($msg_data) {
    return [
        'notification' => [
            'title'=> Registry::get('config.current_location'),
            'body' => $msg_data['body']
        ],
        'android' => [
            'priority' => 'high',
        ],
        'data' => [
            $msg_data['action'] => json_encode($msg_data['data']),
            'event_type' => $msg_data['action']
        ]
    ];
}

function fn_module_admin_check_user_agent() {
    return 'PintaMobileAdmin/' . MODULE_ADMIN_VERSION . ' (cs-cart/' . PRODUCT_VERSION . ')';
}

function fn_module_admin_get_access_key() {
    return 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpYXQiOjE3MjY3NDg0Njl9.Kcc87J592eiMgtYnIzSLpIkSoXVUGcg8Fr71FiQc224';
}

function fn_module_admin_get_site_info() {  
    $base_url = Registry::get('config.current_location');
    $url = MODULE_ADMIN_GET_SITE_INFO_URL . '?url=' . $base_url;

    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . fn_module_admin_get_access_key(), 'User-Agent: ' . fn_module_admin_check_user_agent()
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    curl_close($ch);

    $result = json_decode($response, true);
    if (!empty($result['success'])) {
        if (isset($result['data'][0]['devices']) && $result['data'][0]['devices']) {
            $server_time_zone = new DateTimeZone(date_default_timezone_get());
            foreach ($result['data'][0]['devices'] as $device) {
                $created_at = new DateTime($device['createdAt'], new DateTimeZone('UTC'));
                $created_at->setTimezone($server_time_zone);
                $created_at_formatted = $created_at->format('d.m.Y H:i:s');
                $devices[] = [
                    'device_id' => $device['deviceId'],
                    'device_model' => $device['deviceName'],
                    'device_token' => $device['fcmToken'],
                    'device_platform' => $device['platform'],
                    'created_at' => $created_at_formatted
                ];
            }
        } else {
            $devices = [];
        }
        $site_id = isset($result['data'][0]['id']) ? $result['data'][0]['id'] : '';
        $site_token = isset($result['data'][0]['siteToken']) ? $result['data'][0]['siteToken'] : '';
        $account_type = isset($result['data'][0]['accountType']) ? $result['data'][0]['accountType'] : '';
        $push_count = isset($result['data'][0]['pushCount']) ? $result['data'][0]['pushCount'] : 0;

        return compact('devices', 'site_id', 'site_token', 'account_type', 'push_count');
    }

    return false;
}

function fn_module_admin_delete_user_device($device_id, $site_id)
{
    $url = MODULE_ADMIN_DEVICE_URL . '?deviceId=' . $device_id . '&siteId=' . $site_id;

    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . fn_module_admin_get_access_key(), 'User-Agent: ' . fn_module_admin_check_user_agent()
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    curl_close($ch);
    $result = json_decode($response, true);

    if (isset($result['success']) && $result['success'] == true) {
        return true;
    }

    return false;
}

function fn_module_admin_get_access_token() {
    $url = MODULE_ADMIN_GET_ACCESS_TOKEN_URL;

    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . fn_module_admin_get_access_key(), 'User-Agent: ' . fn_module_admin_check_user_agent()
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);
    if (isset($data['accessToken']) && $data['accessToken']) {
        $access_token = $data['accessToken'];
    } else {
        $access_token = null;   
    }

    return $access_token;
}

function fn_module_admin_send_curl($fields, $access_token, $site_id) {
    $project_id = 'pinta-7691f';

    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $access_token
    ];

    $ch = curl_init('https://fcm.googleapis.com/v1/projects/' . $project_id . '/messages:send');

    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
    $response = curl_exec($ch);
    $result = json_decode($response, true);
    if (!isset($result['error']) && isset($result['name'])) {
        fn_module_admin_increment_push_count($site_id, 1);
    }
    curl_close($ch);
}

function fn_module_admin_increment_push_count($site_id, $push_count) {
    $url = MODULE_ADMIN_PUSH_URL;

    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . fn_module_admin_get_access_key(), 'User-Agent: ' . fn_module_admin_check_user_agent()
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['id' => $site_id, 'pushCount' => $push_count]));
    curl_exec($ch);
    curl_close($ch);
}

function fn_module_admin_get_push_limit($site_id)
{
    $url = MODULE_ADMIN_PUSH_URL . '?id=' . $site_id;

    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . fn_module_admin_get_access_key(), 'User-Agent: ' . fn_module_admin_check_user_agent()
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    curl_close($ch);

    $result = json_decode($response, true);
    return $result;
}
