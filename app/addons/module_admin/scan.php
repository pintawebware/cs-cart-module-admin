<?php
use Tygh\Registry;

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

/** Barcode check digit (EAN-8/UPC-A/EAN-13/GTIN-14): weights 3,1,3,... from the digit left of the check digit. */
function fn_module_admin_scan_gtin_ok($d)
{
    $sum = 0;
    for ($i = strlen($d) - 2, $w = 3; $i >= 0; $i--, $w = 4 - $w) {
        $sum += $w * (int) $d[$i];
    }
    return (10 - $sum % 10) % 10 === (int) substr($d, -1);
}

function fn_module_admin_scan_isbn10_check($nine)
{
    $sum = 0;
    for ($i = 0; $i < 9; $i++) {
        $sum += (10 - $i) * (int) $nine[$i];
    }
    $c = (11 - $sum % 11) % 11;
    return $c === 10 ? 'X' : (string) $c;
}

function fn_module_admin_scan_isbn13_from_10($d)
{
    $d = '978' . substr($d, 0, 9);
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $sum += (int) $d[$i] * ($i % 2 ? 3 : 1);
    }
    return $d . (10 - $sum % 10) % 10;
}

/**
 * Normalised form of a barcode-like code (hyphens/spaces dropped, X upper-cased), or '' when it is not one:
 * 8..14 digits, or an ISBN-10 (9 digits + digit/X).
 */
function fn_module_admin_scan_barcode($code)
{
    $n = strtoupper(str_replace(['-', ' '], '', $code));
    return preg_match('/^(\d{8,14}|\d{9}[\dX])$/', $n) ? $n : '';
}

/** Equivalent stored spellings of one barcode: UPC-A 12 = EAN-13 with a leading 0 = GTIN-14, ISBN-10 = ISBN-13. */
function fn_module_admin_scan_forms($n)
{
    $forms = [$n];
    if (strlen($n) === 10) { // ISBN-10
        $forms[] = fn_module_admin_scan_isbn13_from_10($n);
    } else {
        $s = ltrim($n, '0');
        foreach ([12, 13, 14] as $len) {
            if ($s !== '' && strlen($s) <= $len) {
                $forms[] = str_pad($s, $len, '0', STR_PAD_LEFT);
            }
        }
        $g13 = strlen($n) === 14 && $n[0] === '0' ? substr($n, 1) : $n;
        if (strlen($g13) === 13 && strpos($g13, '978') === 0) {
            $isbn10 = substr($g13, 3, 9);
            $forms[] = $isbn10 . fn_module_admin_scan_isbn10_check($isbn10);
        }
    }
    return array_values(array_unique($forms));
}

/** Product features that hold a barcode (core has no barcode field): [feature_id => ean|upc|isbn|barcode]. */
function fn_module_admin_scan_barcode_features()
{
    static $map;
    if ($map === null) {
        $map = [];
        $rows = db_get_array(
            "SELECT f.feature_id, f.feature_code, d.description, d.internal_name FROM ?:product_features AS f"
            . " INNER JOIN ?:product_features_descriptions AS d ON d.feature_id = f.feature_id WHERE f.feature_type IN ('T', 'S', 'M', 'E', 'N')"
        );
        $kinds = [
            'isbn' => '/(?<![\p{L}])isbn(?![\p{L}])/iu',
            'ean' => '/(?<![\p{L}])(ean|jan)(?![\p{L}])/iu',
            'upc' => '/(?<![\p{L}])upc(?![\p{L}])/iu',
            'barcode' => '/(?<![\p{L}])gtin(?![\p{L}])|bar\s*code|штрих/iu',
        ];
        foreach ($rows as $r) {
            foreach ($kinds as $kind => $re) {
                if (preg_match($re, $r['description'] . ' ' . $r['internal_name'] . ' ' . $r['feature_code'])) {
                    $map[(int) $r['feature_id']] = $kind;
                    break;
                }
            }
        }
    }
    return $map;
}

/** The company a token is pinned to (vendor, or a store-restricted admin); 0 = whole store. */
function fn_module_admin_scan_company()
{
    return (int) db_get_field(
        "SELECT u.company_id FROM ?:users_module_admin AS uma INNER JOIN ?:users AS u USING (user_id) WHERE uma.token = ?s",
        (string) $_REQUEST['token']
    );
}

function fn_module_admin_scan_tracked($tracking)
{
    $global = Registry::get('settings.General.global_tracking');
    $own = $global ?: ($tracking ?: (Registry::get('settings.General.default_tracking') ?: 'B'));
    return $own !== 'D' && Registry::get('settings.General.inventory_tracking') !== 'N';
}

function fn_module_admin_scan_product_items($hits, $lang)
{
    if (!$hits) {
        return [];
    }
    $ids = array_keys($hits);
    $parent = fn_module_admin_low_stock_parent_col();
    $rows = db_get_hash_array(
        "SELECT p.product_id, p.product_code, p.product_type, p.status, p.amount, p.tracking, p.company_id, $parent AS parent_product_id FROM ?:products AS p WHERE p.product_id IN (?n)",
        'product_id', $ids
    );
    $prices = db_get_hash_single_array("SELECT product_id, price FROM ?:product_prices WHERE product_id IN (?n) AND lower_limit = 1 AND usergroup_id = 0", ['product_id', 'price'], $ids);
    $currency = fn_get_currencies_store();
    $items = [];
    foreach ($hits as $id => $h) {
        if (!isset($rows[$id])) {
            continue;
        }
        $r = $rows[$id];
        $items[] = [
            'type' => 'product',
            'match' => $h[0],
            'matched_by' => $h[1],
            'product_id' => (int) $id,
            'name' => fn_module_admin_summary_product_name($id, $lang),
            'sku' => (string) $r['product_code'],
            'product_type' => $r['product_type'],
            'status' => $r['status'],
            'stock' => (int) $r['amount'],
            'tracked' => fn_module_admin_scan_tracked($r['tracking']),
            'price' => isset($prices[$id]) ? (string) $prices[$id] : null,
            'currency_code' => $currency,
            'company_id' => (int) $r['company_id'],
            'parent_product_id' => (int) $r['parent_product_id'],
            'link' => ['type' => 'product', 'id' => (int) $id],
        ];
    }
    return $items;
}

function fn_module_admin_scan_order_items($order_id, $company)
{
    // Parent orders of a split Multi-Vendor order hold no company: a root admin gets its sub-orders instead.
    $rows = db_get_array(
        "SELECT order_id, status, total, timestamp, company_id, firstname, lastname, b_firstname, b_lastname FROM ?:orders"
        . " WHERE (order_id = ?i OR parent_order_id = ?i) AND is_parent_order <> 'Y' AND status <> 'N'"
        . ($company ? db_quote(' AND company_id = ?i', $company) : '') . ' ORDER BY order_id LIMIT 20',
        $order_id, $order_id
    );
    $currency = fn_get_currencies_store();
    $items = [];
    foreach ($rows as $o) {
        $name = trim($o['b_firstname'] . ' ' . $o['b_lastname']) ?: trim($o['firstname'] . ' ' . $o['lastname']);
        $items[] = [
            'type' => 'order',
            'match' => 'exact',
            'matched_by' => 'order',
            'order_id' => (int) $o['order_id'],
            'order_number' => (int) $o['order_id'],
            'status' => fn_get_name_order_status($o['status']),
            'status_code' => $o['status'],
            'total' => (string) $o['total'],
            'currency_code' => $currency,
            'customer' => $name,
            'date_added' => gmdate('Y-m-d H:i:s', $o['timestamp']),
            'company_id' => (int) $o['company_id'],
            'link' => ['type' => 'order', 'id' => (int) $o['order_id']],
        ];
    }
    return $items;
}

/** POST scan: token + code (1..64 chars) + optional type auto|sku|ean|upc|isbn|order. See docs/mobile-scan-api.md */
function fn_module_admin_scan_handle_request()
{
    if ($error = fn_check_token()) {
        fn_answer(['version' => 2.0, 'status' => false, 'error' => $error]);
    }
    $p = function ($name) {
        return (isset($_REQUEST[$name]) && is_string($_REQUEST[$name])) ? trim($_REQUEST[$name]) : '';
    };
    $code = $p('code');
    $type = $p('type') === '' ? 'auto' : strtolower($p('type'));
    if (!in_array($type, ['auto', 'sku', 'ean', 'upc', 'isbn', 'order'], true)) {
        fn_module_admin_summary_fail('bad_type', 'type must be auto, sku, ean, upc, isbn or order.');
    }
    if ($code === '' || !preg_match('/^[\p{L}\p{N} ._\-\/#:+]{1,64}$/u', $code)) {
        fn_module_admin_summary_fail('bad_code', 'code must be 1-64 characters: letters, digits, space and . _ - / # : +');
    }

    $barcode = fn_module_admin_scan_barcode($code);
    if (in_array($type, ['ean', 'upc', 'isbn'], true)) { // an explicit barcode type must be a valid barcode of that kind
        $ok = $barcode !== '' && ($type === 'isbn'
            ? (strlen($barcode) === 10 ? fn_module_admin_scan_isbn10_check($barcode) === substr($barcode, 9) : (strlen($barcode) === 13 && preg_match('/^97[89]/', $barcode) && fn_module_admin_scan_gtin_ok($barcode)))
            : (in_array(strlen($barcode), $type === 'upc' ? [12] : [8, 12, 13], true) && fn_module_admin_scan_gtin_ok($barcode)));
        if (!$ok) {
            fn_module_admin_summary_fail('bad_code', 'code is not a valid ' . strtoupper($type) . ' (length or check digit).');
        }
    }
    $order_id = preg_match('/^#?(\d{1,8})$/', $code, $m) ? (int) $m[1] : 0;
    if ($type === 'order' && !$order_id) {
        fn_module_admin_summary_fail('bad_code', 'an order code is the order number (digits, 1-8).');
    }

    $company = fn_module_admin_scan_company();
    $scope = $company ? db_quote(' AND p.company_id = ?i', $company) : '';
    $lang = fn_module_admin_summary_default_lang();
    $hits = []; // product_id => [match, matched_by]; insertion order = result order
    $add = function ($ids, $match, $by) use (&$hits) {
        foreach ($ids as $id) {
            if (count($hits) < 20 && !isset($hits[$id])) {
                $hits[$id] = [$match, $by];
            }
        }
    };

    $forms = $barcode !== '' ? fn_module_admin_scan_forms($barcode) : [];
    if ($type !== 'order') {
        // exact SKU; shops without a barcode field keep the EAN in the SKU, so barcode types look there too
        $add(db_get_fields("SELECT p.product_id FROM ?:products AS p WHERE p.product_code IN (?a)$scope ORDER BY p.product_id LIMIT 20", $type === 'sku' ? [$code] : array_unique(array_merge([$code], $forms))), 'exact', 'sku');
    }
    if ($forms && $type !== 'sku' && $type !== 'order') {
        $features = fn_module_admin_scan_barcode_features(); // EAN, UPC and ISBN are all GTINs: any barcode field may hold any of them
        if ($features) {
            $rows = db_get_array(
                "SELECT DISTINCT v.product_id, v.feature_id FROM ?:product_features_values AS v"
                . " LEFT JOIN ?:product_feature_variant_descriptions AS vd ON vd.variant_id = v.variant_id AND vd.lang_code = v.lang_code"
                . " INNER JOIN ?:products AS p ON p.product_id = v.product_id"
                . " WHERE v.feature_id IN (?n) AND (REPLACE(REPLACE(v.value, '-', ''), ' ', '') IN (?a) OR REPLACE(REPLACE(vd.variant, '-', ''), ' ', '') IN (?a))$scope ORDER BY v.product_id LIMIT 20",
                array_keys($features), $forms, $forms
            );
            foreach ($rows as $r) {
                $add([$r['product_id']], 'exact', $features[$r['feature_id']]);
            }
        }
    }
    $items = fn_module_admin_scan_product_items($hits, $lang);

    if ($order_id && ($type === 'auto' || $type === 'order')) {
        $items = array_merge($items, fn_module_admin_scan_order_items($order_id, $company));
    }
    if (($type === 'auto' || $type === 'sku') && mb_strlen($code, 'UTF-8') >= 3 && count($items) < 20) {
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $code) . '%'; // ponytail: SKU prefix only; below 3 characters (not bytes) it would list the catalogue
        $hits = [];
        $add(db_get_fields("SELECT p.product_id FROM ?:products AS p WHERE p.product_code LIKE ?s$scope ORDER BY p.product_code, p.product_id LIMIT 20", $like), 'prefix', 'sku');
        $seen = [];
        foreach ($items as $it) {
            if ($it['type'] === 'product') {
                $seen[$it['product_id']] = 1;
            }
        }
        $hits = array_diff_key($hits, $seen);
        $items = array_slice(array_merge($items, fn_module_admin_scan_product_items($hits, $lang)), 0, 20);
    }

    if (!$items) {
        fn_module_admin_summary_fail('not_found', 'Nothing found for this code.');
    }
    fn_answer(['version' => 2.0, 'status' => true, 'response' => ['code' => $code, 'type' => $type, 'count' => min(20, count($items)), 'items' => array_slice($items, 0, 20)]]);
}
