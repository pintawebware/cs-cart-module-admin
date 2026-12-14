<?php
use Tygh\Registry;

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

function fn_module_admin_low_stock_on()
{
    return Registry::get('addons.module_admin.low_stock_status') === 'Y';
}

function fn_module_admin_low_stock_threshold()
{
    return fn_module_admin_setting('low_stock_threshold', 3, 0);
}

/**
 * Products whose stock we watch: sellable, inventory tracked (a NULL tracking inherits the store default).
 * Stock lives on simple products and on variations (product_type V); the configurable parent (C) holds none.
 */
function fn_module_admin_low_stock_cond($company_id)
{
    // same order as core: the global override, then the product's own value, then the store default
    $global = Registry::get('settings.General.global_tracking');
    $default = Registry::get('settings.General.default_tracking') ?: 'B';
    $tracked = $global ? db_quote('?s <> ?s', $global, 'D') : db_quote("COALESCE(p.tracking, ?s) <> 'D'", $default);
    $cond = "p.status IN ('A', 'H') AND p.product_type IN ('P', 'V') AND " . $tracked;
    if ($company_id) {
        $cond .= db_quote(' AND p.company_id = ?i', $company_id);
    }
    return $cond;
}

/** The column belongs to the Product Variations add-on; stores without it have no variations. */
function fn_module_admin_low_stock_parent_col()
{
    static $col;
    if ($col === null) {
        $col = db_get_row("SHOW COLUMNS FROM ?:products LIKE 'parent_product_id'") ? 'p.parent_product_id' : '0';
    }
    return $col;
}

function fn_module_admin_low_stock_item($row, $threshold, $lang)
{
    return [
        'product_id' => (int) $row['product_id'],
        'name' => fn_module_admin_summary_product_name($row['product_id'], $lang),
        'sku' => (string) $row['product_code'],
        'quantity' => (int) $row['amount'],
        'threshold' => $threshold,
        'company_id' => (int) $row['company_id'],
        'parent_product_id' => (int) $row['parent_product_id'],
        'link' => ['type' => 'product', 'id' => (int) $row['product_id']],
    ];
}

/** POST lowstock: token + optional page (1-based), limit (1..100), sort (asc|desc by quantity), store_id. */
function fn_module_admin_low_stock_handle_request()
{
    if ($error = fn_check_token()) { // an expired token has already been answered with token_expired (HTTP 200)
        fn_answer(['version' => 2.0, 'status' => false, 'error' => $error]);
    }
    if (!fn_module_admin_low_stock_on()) {
        fn_module_admin_summary_fail('feature_disabled', 'Low stock is disabled in the add-on settings.');
    }
    $p = function ($name) {
        return (isset($_REQUEST[$name]) && is_string($_REQUEST[$name])) ? trim($_REQUEST[$name]) : '';
    };
    foreach (['page', 'limit', 'store_id'] as $name) {
        if ($p($name) !== '' && (!ctype_digit($p($name)) || strlen($p($name)) > 9)) {
            fn_module_admin_summary_fail('bad_' . $name, $name . ' must be a non-negative integer.');
        }
    }
    if ($p('sort') !== '' && !in_array($p('sort'), ['asc', 'desc'], true)) {
        fn_module_admin_summary_fail('bad_sort', 'sort must be asc or desc.');
    }
    $page = max(1, (int) $p('page'));
    $limit = $p('limit') === '' ? 20 : min(100, max(1, (int) $p('limit')));
    // A token whose user belongs to a company (vendor, or a store-restricted admin) only ever sees that company.
    $company = (int) db_get_field("SELECT u.company_id FROM ?:users_module_admin AS uma INNER JOIN ?:users AS u USING (user_id) WHERE uma.token = ?s", $p('token'));
    $store = (int) $p('store_id');
    if ($company && $store && $store !== $company) {
        fn_module_admin_summary_fail('bad_store', 'Unknown store_id.');
    }
    $store = $company ?: $store;
    if ($store && !db_get_field("SELECT company_id FROM ?:companies WHERE company_id = ?i", $store)) {
        fn_module_admin_summary_fail('bad_store', 'Unknown store_id.');
    }

    $threshold = fn_module_admin_low_stock_threshold();
    $lang = fn_module_admin_summary_default_lang();
    $items = [];
    $total = 0;
    if (Registry::get('settings.General.inventory_tracking') !== 'N') {
        $where = fn_module_admin_low_stock_cond($store) . db_quote(' AND p.amount <= ?i', $threshold);
        $total = (int) db_get_field("SELECT COUNT(*) FROM ?:products AS p WHERE $where");
        $rows = db_get_array(
            "SELECT p.product_id, p.product_code, p.amount, p.company_id, " . fn_module_admin_low_stock_parent_col() . " AS parent_product_id FROM ?:products AS p WHERE $where"
            . ' ORDER BY p.amount ' . ($p('sort') === 'desc' ? 'DESC' : 'ASC') . ', p.product_id ASC LIMIT ?i, ?i',
            ($page - 1) * $limit, $limit
        );
        foreach ($rows as $r) {
            $items[] = fn_module_admin_low_stock_item($r, $threshold, $lang);
        }
    }
    fn_answer(['version' => 2.0, 'status' => true, 'response' => [
        'threshold' => $threshold, 'total' => $total, 'page' => $page, 'limit' => $limit, 'items' => $items,
    ]]);
}

/**
 * After any stock change: one "low_stock" push when the product is at/below the threshold and not yet flagged;
 * the flag is cleared once it is back above (or no longer watched). The flag row is the atomic claim,
 * so concurrent orders and double hooks push once.
 */
function fn_module_admin_low_stock_check($product_id)
{
    if (!fn_module_admin_low_stock_on()) {
        return;
    }
    try {
        fn_module_admin_ensure_schema();
        $threshold = fn_module_admin_low_stock_threshold();
        $row = Registry::get('settings.General.inventory_tracking') === 'N' ? null : db_get_row(
            "SELECT p.product_id, p.product_code, p.amount, p.company_id, " . fn_module_admin_low_stock_parent_col() . " AS parent_product_id FROM ?:products AS p WHERE p.product_id = ?i AND "
            . fn_module_admin_low_stock_cond(0),
            $product_id
        );
        if (!$row || (int) $row['amount'] > $threshold) {
            db_query("DELETE FROM ?:module_admin_low_stock WHERE product_id = ?i", $product_id);
            return;
        }
        db_query("INSERT IGNORE INTO ?:module_admin_low_stock (product_id, notified_at) VALUES (?i, ?i)", $product_id, time());
        if ((int) db_get_field("SELECT ROW_COUNT()") !== 1) {
            return; // already flagged
        }
        // a restock between the read and the claim must not leave a stale flag
        if ((int) db_get_field("SELECT amount FROM ?:products WHERE product_id = ?i", $product_id) > $threshold) {
            db_query("DELETE FROM ?:module_admin_low_stock WHERE product_id = ?i", $product_id);
            return;
        }
        $item = fn_module_admin_low_stock_item($row, $threshold, fn_module_admin_summary_default_lang());
        fn_module_admin_send_notifications([
            'action' => 'low_stock',
            'body' => 'Low stock: ' . $item['name'] . ' - ' . $item['quantity'] . ' left',
            'data' => $item + ['site_url' => Registry::get('config.current_location')],
        ]);
    } catch (Throwable $e) {
        // never break an order or a product save over a notification
    }
}

function fn_module_admin_update_product_amount_post($product_id, $amount_delta, $product_options, $sign, $tracking, $current_amount, $new_amount, $product_code, $notify)
{
    fn_module_admin_low_stock_check($product_id);
}

function fn_module_admin_update_product_post($product_data, $product_id, $lang_code, $create)
{
    if (!$create) { // a new product is not a stock "drop"
        fn_module_admin_low_stock_check($product_id);
    }
}
