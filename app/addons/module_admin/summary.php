<?php
/**
 * AI daily summary: metrics, deterministic text, optional AI text, cache, cron push.
 * Same contract as the OpenCart module (docs/ai-daily-summary-api.md); "store_id" is the
 * company_id (0 = the whole marketplace / all stores, a vendor token is pinned to its own company).
 */

use Tygh\Registry;

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

define('MODULE_ADMIN_SUMMARY_STUCK_HOURS', 24);
define('MODULE_ADMIN_SUMMARY_MAX_LIST', 10);
define('MODULE_ADMIN_SUMMARY_AI_MAX_AGE_DAYS', 31);
define('MODULE_ADMIN_SUMMARY_MAX_AGE_DAYS', 400);
define('MODULE_ADMIN_SUMMARY_AI_PER_HOUR', 60);

function fn_module_admin_summary_cfg($key, $default = '')
{
    $v = Registry::get('addons.module_admin.' . $key);
    return ($v === null || $v === '') ? $default : $v;
}

function fn_module_admin_summary_tz()
{
    try {
        return new DateTimeZone(date_default_timezone_get());
    } catch (Exception $e) {
        return new DateTimeZone('UTC');
    }
}

/** Idempotent; the add-on may have been upgraded in place (CS-Cart runs no install queries then). */
function fn_module_admin_summary_ensure_table()
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (!db_get_row("SHOW TABLES LIKE '" . Registry::get('config.table_prefix') . "module_admin_summary'")) {
        db_query(
            "CREATE TABLE IF NOT EXISTS ?:module_admin_summary ("
            . "`summary_id` int(10) unsigned NOT NULL auto_increment, "
            . "`company_id` int(11) unsigned NOT NULL default '0', "
            . "`summary_date` date NOT NULL, "
            . "`lang` varchar(5) NOT NULL, "
            . "`source` varchar(8) NOT NULL, "
            . "`fallback_reason` varchar(32) NOT NULL default '', "
            . "`data` mediumtext NOT NULL, "
            . "`created_at` int(11) unsigned NOT NULL default '0', "
            . "`pushed_at` int(11) unsigned default NULL, "
            . "PRIMARY KEY (`summary_id`), UNIQUE KEY `uniq_summary` (`company_id`, `summary_date`, `lang`)"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
}

function fn_module_admin_summary_normalize_lang($lang)
{
    $lang = strtolower(substr(trim((string) $lang), 0, 2));
    if ($lang === 'ua') {
        $lang = 'uk';
    }
    return in_array($lang, ['uk', 'ru', 'en'], true) ? $lang : false;
}

function fn_module_admin_summary_default_lang()
{
    $l = fn_module_admin_summary_normalize_lang(fn_module_admin_summary_cfg('summary_lang', 'en'));
    return $l ? $l : 'en';
}

function fn_module_admin_summary_day($offset_days = 0)
{
    $d = new DateTime('now', fn_module_admin_summary_tz());
    if ($offset_days) {
        $d->modify($offset_days . ' days');
    }
    return $d->format('Y-m-d');
}

function fn_module_admin_summary_valid_date($date)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return false;
    }
    return $date <= fn_module_admin_summary_day() && $date >= fn_module_admin_summary_day(-MODULE_ADMIN_SUMMARY_MAX_AGE_DAYS);
}

function fn_module_admin_summary_pct($cur, $prev)
{
    return $prev == 0 ? null : round(($cur - $prev) / $prev * 100, 1);
}

/**
 * Order statuses that count as sales: those CS-Cart marks "payment received" (Processed, Complete by default,
 * plus any custom status with that flag). Open/Failed/Declined/Cancelled/Backordered are not sales.
 */
function fn_module_admin_summary_paid_statuses()
{
    static $paid = null;
    if ($paid === null) {
        $paid = db_get_fields(
            "SELECT s.status FROM ?:statuses AS s INNER JOIN ?:status_data AS d ON d.status_id = s.status_id AND d.param = 'payment_received' AND d.value = 'Y' WHERE s.type = 'O'"
        );
        $paid = array_values(array_filter($paid, function ($s) {
            return is_string($s) && preg_match('/^[A-Z]$/', $s);
        }));
        if (!$paid) {
            $paid = ['P', 'C'];
        }
    }
    return $paid;
}

function fn_module_admin_summary_company_sql($alias, $company_id)
{
    return $company_id ? db_quote(" AND `" . $alias . "`.`company_id` = ?i", $company_id) : '';
}

function fn_module_admin_summary_day_stats($company_id, $from, $to)
{
    $row = db_get_row(
        "SELECT COUNT(*) AS c, COALESCE(SUM(`o`.`total`), 0) AS s FROM ?:orders AS `o` WHERE `o`.`status` IN (?a) AND `o`.`is_parent_order` <> 'Y' AND `o`.`timestamp` >= ?i AND `o`.`timestamp` < ?i"
        . fn_module_admin_summary_company_sql('o', $company_id),
        fn_module_admin_summary_paid_statuses(), $from, $to
    );
    $orders = (int) $row['c'];
    $revenue = round((float) $row['s'], 2);
    return ['orders' => $orders, 'revenue' => $revenue, 'aov' => $orders ? round($revenue / $orders, 2) : 0];
}

function fn_module_admin_summary_product_name($product_id, $lang)
{
    $name = db_get_field("SELECT product FROM ?:product_descriptions WHERE product_id = ?i AND lang_code = ?s", $product_id, $lang);
    if ($name === '' || $name === null) {
        $name = db_get_field("SELECT product FROM ?:product_descriptions WHERE product_id = ?i ORDER BY lang_code = ?s DESC LIMIT 1", $product_id, CART_LANGUAGE);
    }
    // One line, capped: a vendor-controlled name must not carry instructions or newlines into the AI prompt / push body.
    $name = trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', html_entity_decode((string) $name, ENT_QUOTES, 'UTF-8')));
    return $name === '' ? '#' . (int) $product_id : mb_substr($name, 0, 80);
}

function fn_module_admin_summary_reviews($company_id, $from, $to)
{
    $out = ['available' => false, 'count' => 0, 'low_rating_count' => 0, 'items' => []];
    $rows = null;
    $company_cond = $company_id ? db_quote(" AND `p`.`company_id` = ?i", $company_id) : '';
    if (Registry::get('addons.product_reviews.status') === 'A') {
        $rows = db_get_array(
            "SELECT `r`.`product_review_id` AS id, `r`.`product_id`, `r`.`rating_value` AS rating FROM ?:product_reviews AS `r` INNER JOIN ?:products AS `p` ON `p`.`product_id` = `r`.`product_id` "
            . "WHERE `r`.`product_review_timestamp` >= ?i AND `r`.`product_review_timestamp` < ?i" . $company_cond . " ORDER BY `r`.`rating_value` ASC, `r`.`product_review_id` DESC LIMIT 500",
            $from, $to
        );
    } elseif (Registry::get('addons.discussion.status') === 'A') {
        $rows = db_get_array(
            "SELECT `dp`.`post_id` AS id, `dt`.`object_id` AS product_id, `dr`.`rating_value` AS rating FROM ?:discussion_posts AS `dp` "
            . "INNER JOIN ?:discussion AS `dt` ON `dt`.`thread_id` = `dp`.`thread_id` AND `dt`.`object_type` = 'P' "
            . "INNER JOIN ?:discussion_rating AS `dr` ON `dr`.`post_id` = `dp`.`post_id` INNER JOIN ?:products AS `p` ON `p`.`product_id` = `dt`.`object_id` "
            . "WHERE `dp`.`timestamp` >= ?i AND `dp`.`timestamp` < ?i" . $company_cond . " ORDER BY `dr`.`rating_value` ASC, `dp`.`post_id` DESC LIMIT 500",
            $from, $to
        );
    }
    if ($rows === null) {
        return $out;
    }
    $out['available'] = true;
    $out['count'] = count($rows);
    foreach ($rows as $r) {
        if ((int) $r['rating'] <= 2) {
            $out['low_rating_count']++;
        }
    }
    foreach (array_slice($rows, 0, MODULE_ADMIN_SUMMARY_MAX_LIST) as $r) {
        $out['items'][] = [
            'review_id' => (int) $r['id'], 'product_id' => (int) $r['product_id'], 'rating' => (int) $r['rating'],
            'low' => (int) $r['rating'] <= 2, 'link' => ['type' => 'review', 'id' => (int) $r['id']],
        ];
    }
    return $out;
}

function fn_module_admin_summary_aggregates($company_id, $date, $lang)
{
    $company_id = (int) $company_id;
    $tz = fn_module_admin_summary_tz();
    $day = new DateTime($date . ' 00:00:00', $tz);
    $next = clone $day;
    $next->modify('+1 day');
    $pday = clone $day;
    $pday->modify('-7 days');
    $pnext = clone $pday;
    $pnext->modify('+1 day');
    $week_start = clone $next;
    $week_start->modify('-7 days');
    $from = $day->getTimestamp();
    $to = $next->getTimestamp();

    $cur = fn_module_admin_summary_day_stats($company_id, $from, $to);
    $prev = fn_module_admin_summary_day_stats($company_id, $pday->getTimestamp(), $pnext->getTimestamp());
    $metrics = [];
    foreach (['orders', 'revenue', 'aov'] as $k) {
        $metrics[$k] = ['value' => $cur[$k], 'previous' => $prev[$k], 'change_pct' => fn_module_admin_summary_pct($cur[$k], $prev[$k])];
    }

    $paid = fn_module_admin_summary_paid_statuses();
    $company_o = fn_module_admin_summary_company_sql('o', $company_id);

    $top = [];
    $rows = db_get_array(
        "SELECT `od`.`product_id`, SUM(`od`.`amount`) AS qty FROM ?:order_details AS `od` INNER JOIN ?:orders AS `o` ON `o`.`order_id` = `od`.`order_id` "
        . "WHERE `o`.`status` IN (?a) AND `o`.`is_parent_order` <> 'Y' AND `o`.`timestamp` >= ?i AND `o`.`timestamp` < ?i" . $company_o
        . " GROUP BY `od`.`product_id` ORDER BY qty DESC, `od`.`product_id` ASC LIMIT 3",
        $paid, $from, $to
    );
    foreach ($rows as $r) {
        $top[] = [
            'product_id' => (int) $r['product_id'], 'name' => fn_module_admin_summary_product_name($r['product_id'], $lang),
            'quantity' => (int) $r['qty'], 'link' => ['type' => 'product', 'id' => (int) $r['product_id']],
        ];
    }

    // low stock among products sold in the 7 days up to the end of the date
    $threshold = max(0, (int) fn_module_admin_summary_cfg('summary_low_stock', 3));
    $low = [];
    $rows = db_get_array(
        "SELECT `p`.`product_id`, `p`.`amount` FROM ?:products AS `p` WHERE `p`.`status` = 'A' AND COALESCE(`p`.`tracking`, 'B') <> 'D' AND `p`.`amount` <= ?i"
        . ($company_id ? db_quote(" AND `p`.`company_id` = ?i", $company_id) : '')
        . " AND `p`.`product_id` IN (SELECT `od`.`product_id` FROM ?:order_details AS `od` INNER JOIN ?:orders AS `o` ON `o`.`order_id` = `od`.`order_id` "
        . "WHERE `o`.`status` IN (?a) AND `o`.`is_parent_order` <> 'Y' AND `o`.`timestamp` >= ?i AND `o`.`timestamp` < ?i" . $company_o . ") "
        . "ORDER BY `p`.`amount` ASC, `p`.`product_id` ASC LIMIT 200",
        $threshold, $paid, $week_start->getTimestamp(), $to
    );
    foreach ($rows as $r) {
        $low[] = [
            'product_id' => (int) $r['product_id'], 'name' => fn_module_admin_summary_product_name($r['product_id'], $lang),
            'quantity' => (int) $r['amount'], 'link' => ['type' => 'product', 'id' => (int) $r['product_id']],
        ];
    }

    // orders stuck in the "stuck" statuses for more than 24h (a snapshot at generation time)
    $stuck_statuses = array_values(array_filter(preg_split('/\s*,\s*/', strtoupper(trim((string) fn_module_admin_summary_cfg('summary_stuck_statuses', 'O,P'))), -1, PREG_SPLIT_NO_EMPTY), function ($s) {
        return preg_match('/^[A-Z]$/', $s);
    }));
    $stuck_items = [];
    $stuck_count = 0;
    if ($stuck_statuses) {
        $ref = new DateTime('now', $tz);
        $ref->modify('-' . MODULE_ADMIN_SUMMARY_STUCK_HOURS . ' hours');
        $ids = db_get_fields(
            "SELECT `o`.`order_id` FROM ?:orders AS `o` WHERE `o`.`status` IN (?a) AND `o`.`is_parent_order` <> 'Y' AND IF(`o`.`updated_at` > 0, `o`.`updated_at`, `o`.`timestamp`) <= ?i" . $company_o
            . " ORDER BY IF(`o`.`updated_at` > 0, `o`.`updated_at`, `o`.`timestamp`) ASC, `o`.`order_id` ASC LIMIT 500",
            $stuck_statuses, $ref->getTimestamp()
        );
        $stuck_count = count($ids);
        foreach (array_slice($ids, 0, MODULE_ADMIN_SUMMARY_MAX_LIST) as $id) {
            $stuck_items[] = ['order_id' => (int) $id, 'link' => ['type' => 'order', 'id' => (int) $id]];
        }
    }

    // abandoned carts: CS-Cart keeps them (registered and guest) in ?:user_session_products
    $carts = ['available' => true, 'count' => 0, 'guests' => 0, 'sum' => 0, 'approximate' => true, 'items' => []];
    $rows = db_get_array(
        "SELECT `c`.`user_id`, `c`.`user_type`, MAX(`c`.`timestamp`) AS ts, SUM(`c`.`amount` * IF(`c`.`price` > 0, `c`.`price`, COALESCE(`pp`.`price`, 0))) AS s "
        . "FROM ?:user_session_products AS `c` INNER JOIN ?:products AS `p` ON `p`.`product_id` = `c`.`product_id` "
        . "LEFT JOIN ?:product_prices AS `pp` ON `pp`.`product_id` = `c`.`product_id` AND `pp`.`lower_limit` = 1 AND `pp`.`usergroup_id` = 0 "
        . "WHERE `c`.`type` = 'C' AND `c`.`item_type` = 'P' AND `c`.`order_id` = 0 AND `c`.`timestamp` >= ?i AND `c`.`timestamp` < ?i"
        . ($company_id ? db_quote(" AND `p`.`company_id` = ?i", $company_id) : '')
        . " GROUP BY `c`.`user_id`, `c`.`user_type` ORDER BY s DESC, `c`.`user_id` ASC LIMIT 500",
        $from, $to
    );
    $registered = [];
    foreach ($rows as $r) {
        if ($r['user_type'] === 'R' && (int) $r['user_id'] > 0) {
            $registered[] = (int) $r['user_id'];
        }
    }
    $last_order = $registered ? db_get_hash_single_array("SELECT user_id, MAX(timestamp) AS ts FROM ?:orders WHERE user_id IN (?n) GROUP BY user_id", ['user_id', 'ts'], $registered) : [];
    foreach ($rows as $r) {
        if ($r['user_type'] === 'R' && (int) $r['user_id'] > 0 && isset($last_order[$r['user_id']]) && (int) $last_order[$r['user_id']] >= (int) $r['ts']) {
            continue; // ordered after filling the cart
        }
        $carts['count']++;
        $carts['sum'] += (float) $r['s'];
        if ($r['user_type'] === 'R' && (int) $r['user_id'] > 0) {
            if (count($carts['items']) < MODULE_ADMIN_SUMMARY_MAX_LIST) {
                $carts['items'][] = ['customer_id' => (int) $r['user_id'], 'link' => ['type' => 'client', 'id' => (int) $r['user_id']]];
            }
        } else {
            $carts['guests']++;
        }
    }
    $carts['sum'] = round($carts['sum'], 2);

    $reviews = fn_module_admin_summary_reviews($company_id, $from, $to);

    return [
        'date' => $date,
        'store_id' => $company_id,
        'timezone' => $tz->getName(),
        'currency' => (string) CART_PRIMARY_CURRENCY,
        'compared_to' => $pday->format('Y-m-d'),
        'metrics' => $metrics,
        'top_products' => $top,
        'low_stock' => ['threshold' => $threshold, 'count' => count($low), 'items' => array_slice($low, 0, MODULE_ADMIN_SUMMARY_MAX_LIST)],
        'stuck_orders' => ['threshold_hours' => MODULE_ADMIN_SUMMARY_STUCK_HOURS, 'count' => $stuck_count, 'items' => $stuck_items],
        'abandoned_carts' => $carts,
        'reviews' => $reviews,
    ];
}

// ---- text -----------------------------------------------------------

function fn_module_admin_summary_plural($n, $forms, $lang)
{
    $n = abs((int) $n);
    if ($lang === 'en') {
        return $n === 1 ? $forms[0] : $forms[2];
    }
    $m10 = $n % 10;
    $m100 = $n % 100;
    if ($m10 === 1 && $m100 !== 11) {
        return $forms[0];
    }
    if ($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14)) {
        return $forms[1];
    }
    return $forms[2];
}

function fn_module_admin_summary_money($v)
{
    return number_format((float) $v, 2, '.', ' ');
}

function fn_module_admin_summary_sign($p)
{
    return ($p > 0 ? '+' : '') . rtrim(rtrim(number_format($p, 1, '.', ''), '0'), '.') . '%';
}

function fn_module_admin_summary_template($a, $lang)
{
    $L = [
        'uk' => [
            'order' => ['замовлення', 'замовлення', 'замовлень'], 'pcs' => 'шт',
            'sales' => '%s: %d %s, виручка %s %s, середній чек %s %s.',
            'cmp' => 'До того ж дня тижня раніше (%s): замовлення %s, виручка %s, середній чек %s.',
            'nocmp' => 'Порівняння недоступне: за той самий день тиждень тому продажів не було.',
            'top' => 'Топ товарів за кількістю: %s.', 'notop' => 'Продажів товарів за цей день не було.',
            'low' => 'Закінчуються (залишок ≤ %d, серед проданих за тиждень): %s.', 'nolow' => 'Товарів з малим залишком серед проданих за тиждень немає.',
            'stuck' => 'Замовлень, що понад %d год у статусі «очікує/в обробці»: %d (№ %s).', 'nostuck' => 'Застряглих замовлень (понад %d год) немає.',
            'cart' => 'Покинуті кошики: %d на суму близько %s %s.',
            'rev' => 'Нових відгуків: %d, з них з оцінкою 1-2: %d.', 'norev' => 'Нових відгуків за цей день немає.',
            'na' => 'н/д',
        ],
        'ru' => [
            'order' => ['заказ', 'заказа', 'заказов'], 'pcs' => 'шт',
            'sales' => '%s: %d %s, выручка %s %s, средний чек %s %s.',
            'cmp' => 'К тому же дню недели ранее (%s): заказы %s, выручка %s, средний чек %s.',
            'nocmp' => 'Сравнение недоступно: в тот же день неделю назад продаж не было.',
            'top' => 'Топ товаров по количеству: %s.', 'notop' => 'Продаж товаров за этот день не было.',
            'low' => 'Заканчиваются (остаток ≤ %d, среди проданных за неделю): %s.', 'nolow' => 'Товаров с малым остатком среди проданных за неделю нет.',
            'stuck' => 'Заказов, которые более %d ч в статусе «ожидает/в обработке»: %d (№ %s).', 'nostuck' => 'Застрявших заказов (более %d ч) нет.',
            'cart' => 'Брошенные корзины: %d на сумму около %s %s.',
            'rev' => 'Новых отзывов: %d, из них с оценкой 1-2: %d.', 'norev' => 'Новых отзывов за этот день нет.',
            'na' => 'н/д',
        ],
        'en' => [
            'order' => ['order', 'orders', 'orders'], 'pcs' => 'pcs',
            'sales' => '%s: %d %s, revenue %s %s, average order value %s %s.',
            'cmp' => 'Versus the same weekday a week earlier (%s): orders %s, revenue %s, AOV %s.',
            'nocmp' => 'No comparison available: there were no sales on the same weekday a week earlier.',
            'top' => 'Top products by quantity: %s.', 'notop' => 'No products were sold that day.',
            'low' => 'Running low (stock <= %d, among products sold this week): %s.', 'nolow' => 'No low-stock products among this week\'s sellers.',
            'stuck' => 'Orders stuck in pending/processing for over %d h: %d (#%s).', 'nostuck' => 'No orders stuck for over %d h.',
            'cart' => 'Abandoned carts: %d worth about %s %s.',
            'rev' => 'New reviews: %d, of which rated 1-2: %d.', 'norev' => 'No new reviews that day.',
            'na' => 'n/a',
        ],
    ];
    $t = $L[$lang];
    $m = $a['metrics'];
    $cur = $a['currency'];
    $out = [];

    $b = sprintf($t['sales'], date('d.m.Y', strtotime($a['date'])), $m['orders']['value'], fn_module_admin_summary_plural($m['orders']['value'], $t['order'], $lang),
        fn_module_admin_summary_money($m['revenue']['value']), $cur, fn_module_admin_summary_money($m['aov']['value']), $cur);
    $cmp = [];
    foreach (['orders', 'revenue', 'aov'] as $k) {
        $cmp[] = $m[$k]['change_pct'] === null ? $t['na'] : fn_module_admin_summary_sign($m[$k]['change_pct']);
    }
    $b .= ' ' . ($m['orders']['previous'] > 0
        ? sprintf($t['cmp'], date('d.m.Y', strtotime($a['compared_to'])), $cmp[0], $cmp[1], $cmp[2])
        : $t['nocmp']);
    $out[] = $b;

    if ($a['top_products']) {
        $parts = [];
        foreach ($a['top_products'] as $p) {
            $parts[] = $p['name'] . ' — ' . $p['quantity'] . ' ' . $t['pcs'];
        }
        $out[] = sprintf($t['top'], implode('; ', $parts));
    } else {
        $out[] = $t['notop'];
    }

    if ($a['low_stock']['count']) {
        $parts = [];
        foreach ($a['low_stock']['items'] as $p) {
            $parts[] = $p['name'] . ' (' . $p['quantity'] . ')';
        }
        $out[] = sprintf($t['low'], $a['low_stock']['threshold'], implode(', ', $parts));
    } else {
        $out[] = $t['nolow'];
    }

    if ($a['stuck_orders']['count']) {
        $ids = [];
        foreach ($a['stuck_orders']['items'] as $s) {
            $ids[] = $s['order_id'];
        }
        $out[] = sprintf($t['stuck'], $a['stuck_orders']['threshold_hours'], $a['stuck_orders']['count'], implode(', ', $ids));
    } else {
        $out[] = sprintf($t['nostuck'], $a['stuck_orders']['threshold_hours']);
    }

    if ($a['abandoned_carts']['available'] && $a['abandoned_carts']['count']) {
        $out[] = sprintf($t['cart'], $a['abandoned_carts']['count'], fn_module_admin_summary_money($a['abandoned_carts']['sum']), $cur);
    }

    if ($a['reviews']['available']) {
        $out[] = $a['reviews']['count'] ? sprintf($t['rev'], $a['reviews']['count'], $a['reviews']['low_rating_count']) : $t['norev'];
    }

    return $out;
}

// ---- AI -------------------------------------------------------------

/** https only; plain http just for local development hosts, so the API key never travels in clear text over a network. */
function fn_module_admin_summary_ai_url_ok($url)
{
    $u = parse_url($url);
    if (!$u || isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment'])) {
        return false; // "https://api.openai.com@evil.example" connects to evil.example
    }
    return (bool) preg_match('#^(https://[^\s/]+|http://(localhost|127\.0\.0\.1|\[::1\]|host\.docker\.internal)(:\d+)?)(/\S*)?$#i', $url);
}

function fn_module_admin_summary_ai_enabled()
{
    return fn_module_admin_summary_cfg('ai_model') !== '' && fn_module_admin_summary_cfg('ai_key') !== '';
}

/** Whitelist: counts, sums and product names only. No ids, customers, addresses, review text or authors. */
function fn_module_admin_summary_ai_payload($a)
{
    $p = [
        'date' => $a['date'],
        'currency' => $a['currency'],
        'metrics' => $a['metrics'],
        'compared_to_date' => $a['compared_to'],
        'top_products' => [],
        'low_stock' => ['threshold' => $a['low_stock']['threshold'], 'count' => $a['low_stock']['count'], 'items' => []],
        'stuck_orders' => ['threshold_hours' => $a['stuck_orders']['threshold_hours'], 'count' => $a['stuck_orders']['count']],
    ];
    foreach ($a['top_products'] as $x) {
        $p['top_products'][] = ['name' => $x['name'], 'quantity' => $x['quantity']];
    }
    foreach ($a['low_stock']['items'] as $x) {
        $p['low_stock']['items'][] = ['name' => $x['name'], 'quantity' => $x['quantity']];
    }
    if ($a['reviews']['available']) {
        $p['reviews'] = ['count' => $a['reviews']['count'], 'low_rated_count' => $a['reviews']['low_rating_count']];
    }
    if ($a['abandoned_carts']['available']) {
        $p['abandoned_carts'] = ['count' => $a['abandoned_carts']['count'], 'approx_sum' => $a['abandoned_carts']['sum']];
    }
    return $p;
}

/** Every number in $text as a list of candidate float readings (decimal comma vs thousands separator is ambiguous). */
function fn_module_admin_summary_numbers_in($text)
{
    $out = [];
    $re = '/\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})+(?:[.,]\d{1,2})?(?!\d)|\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d{1,3}(?:\.\d{3})+,\d{1,2}|\d+(?:[.,]\d+)?/u';
    $found = preg_match_all($re, $text, $mm);
    if ($found === false) {
        return null; // PCRE failure: the caller must not read this as "no numbers"
    }
    if ($found) {
        foreach ($mm[0] as $tok) {
            $plain = preg_replace('/[ \x{00A0}\x{202F}]/u', '', $tok);
            $c = [];
            if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $plain)) {
                $c[] = (float) str_replace(',', '.', str_replace('.', '', $plain));
            } else {
                $c[] = (float) str_replace(',', '.', $plain);
                if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $plain) || preg_match('/^\d+,\d{3}$/', $plain)) {
                    $c[] = (float) str_replace(',', '', $plain);
                }
            }
            $out[] = $c;
        }
    }
    return $out;
}

function fn_module_admin_summary_collect_allowed($v, &$allowed)
{
    if (is_array($v)) {
        foreach ($v as $x) {
            fn_module_admin_summary_collect_allowed($x, $allowed);
        }
    } elseif (is_int($v) || is_float($v)) {
        $v = abs($v);
        foreach ([$v, round($v), round($v, 1), round($v, 2)] as $x) {
            $allowed[] = (float) $x;
        }
    } elseif (is_string($v) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { // dates are handled separately
        foreach ((array) fn_module_admin_summary_numbers_in($v) as $cands) {
            $allowed[] = $cands[0];
        }
    }
}

/** True only if every number in $text occurs in the payload (or is a fixed constant of the prompt). */
function fn_module_admin_summary_numbers_valid($text, $payload)
{
    $allowed = [24, 7];
    fn_module_admin_summary_collect_allowed($payload, $allowed);

    // the two dates may appear as dd.mm.yyyy, yyyy-mm-dd or dd.mm - and only in those shapes
    foreach (['date', 'compared_to_date'] as $k) {
        if (!empty($payload[$k]) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $payload[$k], $d)) {
            $text = str_replace($payload[$k], ' ', $text);
            $text = preg_replace('/(?<![\d.])' . $d[3] . '\.' . $d[2] . '\.' . $d[1] . '(?!\d)/', ' ', $text);
            $text = preg_replace('/(?<![\d.])' . $d[3] . '\.' . $d[2] . '(?![\d]|\.\d)/', ' ', $text);
        }
    }

    // an explicit sign before a percentage must match the sign of a real change_pct
    $pcts = [];
    foreach (['orders', 'revenue', 'aov'] as $k) {
        if (isset($payload['metrics'][$k]['change_pct'])) {
            $c = (float) $payload['metrics'][$k]['change_pct'];
            $pcts[] = $c;
            $pcts[] = round($c);
        }
    }
    if (preg_match_all('/([+\-\x{2212}\x{2013}])\s?(\d+(?:[.,]\d+)?)\s?%/u', $text, $sm, PREG_SET_ORDER)) {
        foreach ($sm as $m) {
            $val = (float) str_replace(',', '.', $m[2]);
            $signed = $m[1] === '+' ? $val : -$val;
            $ok = false;
            foreach ($pcts as $p) {
                if (abs($p - $signed) < 0.06) {
                    $ok = true;
                }
            }
            if (!$ok) {
                return false;
            }
        }
    }

    $in_text = fn_module_admin_summary_numbers_in($text);
    if ($in_text === null) {
        return false;
    }
    foreach ($in_text as $cands) {
        $ok = false;
        foreach ($cands as $c) {
            foreach ($allowed as $al) {
                if (abs($c - $al) < 0.005) {
                    $ok = true;
                    break 2;
                }
            }
        }
        if (!$ok) {
            return false;
        }
    }
    return true;
}

function fn_module_admin_summary_parse_bullets($content)
{
    $lines = [];
    $all = [];
    foreach (preg_split('/\r\n|\r|\n/', (string) $content) as $line) {
        $clean = trim(preg_replace('/^\s*(?:[-*\x{2022}]|\d+[.)])\s*/u', '', $line));
        if ($clean === '') {
            continue;
        }
        $all[] = $clean;
        if (preg_match('/^\s*(?:[-*\x{2022}]|\d+[.)])\s/u', $line)) {
            $lines[] = $clean; // a preamble such as "Here is your summary:" has no marker and is dropped
        }
    }
    $lines = $lines ? $lines : $all;
    return array_map(function ($l) {
        return mb_substr($l, 0, 300); // the first bullet is also the push body
    }, $lines);
}

/** Returns [bullets|null, reason]. Never throws, never logs the key. */
function fn_module_admin_summary_ai_text($a, $lang)
{
    if (!fn_module_admin_summary_ai_enabled()) {
        return [null, 'ai_disabled'];
    }
    $base = trim(fn_module_admin_summary_cfg('ai_base_url', 'https://api.openai.com/v1'));
    if (!fn_module_admin_summary_ai_url_ok($base)) {
        return [null, 'ai_error'];
    }
    $names = ['uk' => 'Ukrainian', 'ru' => 'Russian', 'en' => 'English'];
    $payload = fn_module_admin_summary_ai_payload($a);
    $system = 'You write a short daily sales summary for an online store owner. Use ONLY the numbers present in the JSON the user sends; '
        . 'never invent, estimate, round differently or compute new numbers, and never mention facts that are not in the JSON. '
        . 'Percentages are given as change_pct (null means no comparison available). Write between 4 and 6 bullet lines, each starting with "- ", '
        . 'one sentence each, in ' . $names[$lang] . '. Never write star ratings as digits (say "low ratings"). Output nothing except the bullet lines.';
    $body = json_encode([
        'model' => fn_module_admin_summary_cfg('ai_model'),
        'temperature' => 0.2,
        'max_tokens' => 600,
        'messages' => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_UNICODE)],
        ],
    ]);
    $ch = curl_init(rtrim($base, '/') . '/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . fn_module_admin_summary_cfg('ai_key')],
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $code < 200 || $code >= 300) {
        return [null, 'ai_error'];
    }
    $j = json_decode($resp, true);
    $content = isset($j['choices'][0]['message']['content']) && is_string($j['choices'][0]['message']['content']) ? $j['choices'][0]['message']['content'] : '';
    $lines = fn_module_admin_summary_parse_bullets($content);
    if (count($lines) < 4 || count($lines) > 6) {
        return [null, 'ai_bad_format'];
    }
    if (!fn_module_admin_summary_numbers_valid(implode("\n", $lines), $payload)) {
        return [null, 'ai_invalid_numbers'];
    }
    return [$lines, ''];
}

// ---- cache + orchestration -----------------------------------------

function fn_module_admin_summary_cached($company_id, $date, $lang)
{
    fn_module_admin_summary_ensure_table();
    return db_get_row("SELECT * FROM ?:module_admin_summary WHERE company_id = ?i AND summary_date = ?s AND lang = ?s", $company_id, $date, $lang);
}

function fn_module_admin_summary_stale($row)
{
    $age = time() - (int) $row['created_at'];
    if ($row['summary_date'] >= fn_module_admin_summary_day()) {
        if ($age > 600) {
            return true; // day still in progress
        }
    } else {
        // built before the day was over (e.g. asked for "today" at 23:55): rebuild once now that it is final
        $end = new DateTime($row['summary_date'] . ' 00:00:00', fn_module_admin_summary_tz());
        $end->modify('+1 day');
        if ((int) $row['created_at'] < $end->getTimestamp()) {
            return true;
        }
    }
    return $row['fallback_reason'] === 'ai_error' && fn_module_admin_summary_ai_enabled() && $age > 900;
}

function fn_module_admin_summary_stamp($ts)
{
    $d = new DateTime('@' . (int) $ts);
    $d->setTimezone(fn_module_admin_summary_tz());
    return $d->format('Y-m-d H:i:s');
}

/** Returns the response body; ['cache'] is hit|miss. */
function fn_module_admin_summary_get($company_id, $date, $lang, $refresh = false)
{
    $row = fn_module_admin_summary_cached($company_id, $date, $lang);
    if ($row && $refresh && time() - (int) $row['created_at'] < 60) {
        $refresh = false; // a refresh storm must not become an AI-cost storm
    }
    if ($row && !$refresh && !fn_module_admin_summary_stale($row)) {
        $data = json_decode($row['data'], true);
        if (is_array($data)) {
            $data['cache'] = 'hit';
            $data['generated_at'] = fn_module_admin_summary_stamp($row['created_at']);
            return $data;
        }
    }
    $a = fn_module_admin_summary_aggregates($company_id, $date, $lang);
    if ($date >= fn_module_admin_summary_day(-MODULE_ADMIN_SUMMARY_AI_MAX_AGE_DAYS)) {
        // ponytail: budget = summaries built in the last hour that used (or tried) the provider; a token holder cannot turn
        // date/lang/refresh walking into an unbounded AI bill. Make it a setting if 60/hour is ever too low.
        if (db_get_field("SELECT COUNT(*) FROM ?:module_admin_summary WHERE created_at >= ?i AND (source = 'ai' OR fallback_reason IN ('ai_error', 'ai_bad_format', 'ai_invalid_numbers'))", time() - 3600) >= MODULE_ADMIN_SUMMARY_AI_PER_HOUR) {
            $ai = null;
            $reason = fn_module_admin_summary_ai_enabled() ? 'ai_error' : 'ai_disabled';
        } else {
            list($ai, $reason) = fn_module_admin_summary_ai_text($a, $lang);
        }
    } else {
        $ai = null; // old dates: template only
        $reason = 'ai_disabled';
    }
    $source = $ai ? 'ai' : 'template';
    $out = [
        'date' => $a['date'], 'store_id' => $a['store_id'], 'lang' => $lang, 'timezone' => $a['timezone'], 'currency' => $a['currency'],
        'compared_to' => $a['compared_to'],
        'text' => ['source' => $source, 'fallback_reason' => $reason === 'ai_disabled' ? '' : $reason, 'bullets' => $ai ? $ai : fn_module_admin_summary_template($a, $lang)],
        'metrics' => $a['metrics'], 'top_products' => $a['top_products'], 'low_stock' => $a['low_stock'],
        'stuck_orders' => $a['stuck_orders'], 'abandoned_carts' => $a['abandoned_carts'], 'reviews' => $a['reviews'],
    ];
    $now = time();
    $encoded = json_encode($out, defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);
    if ($encoded !== false) {
        // pushed_at is never written here: a concurrent cron may have just set it
        $cols = [
            'company_id' => (int) $company_id, 'summary_date' => $date, 'lang' => $lang, 'source' => $source,
            'fallback_reason' => $out['text']['fallback_reason'], 'data' => $encoded, 'created_at' => $now,
        ];
        db_query("INSERT INTO ?:module_admin_summary ?e ON DUPLICATE KEY UPDATE source = ?s, fallback_reason = ?s, data = ?s, created_at = ?i",
            $cols, $source, $cols['fallback_reason'], $encoded, $now);
    }
    $out['cache'] = 'miss';
    $out['generated_at'] = fn_module_admin_summary_stamp($now);
    return $out;
}

function fn_module_admin_summary_is_pushed($company_id, $date, $lang)
{
    $row = fn_module_admin_summary_cached($company_id, $date, $lang);
    return $row && $row['pushed_at'];
}

/** Atomic claim: true for exactly one of any number of overlapping cron runs. */
function fn_module_admin_summary_claim_push($company_id, $date, $lang)
{
    return (int) db_query("UPDATE ?:module_admin_summary SET pushed_at = ?i WHERE company_id = ?i AND summary_date = ?s AND lang = ?s AND pushed_at IS NULL", time(), $company_id, $date, $lang) === 1;
}

/** The push envelope (same shape as the module's other pushes); the body is the first bullet. */
function fn_module_admin_summary_push_message($data)
{
    return [
        'action' => 'daily_summary',
        'body' => $data['text']['bullets'][0],
        'data' => ['date' => $data['date'], 'store_id' => $data['store_id'], 'lang' => $data['lang'], 'site_url' => Registry::get('config.current_location')],
    ];
}

function fn_module_admin_summary_cron_token()
{
    $token = (string) fn_get_storage_data('module_admin_summary_cron_token');
    if ($token === '') {
        $token = bin2hex(random_bytes(24));
        fn_set_storage_data('module_admin_summary_cron_token', $token);
    }
    return $token;
}

/** Settings "info" row: the cron URL (with the secret) for the merchant's crontab. */
function fn_module_admin_info_summary_cron()
{
    $url = fn_url('module-admin.summarycron&cron_token=' . fn_module_admin_summary_cron_token(), 'C', 'current');
    return '<code>' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '</code><p class="muted">' . __('module_admin.summary_cron_hint') . '</p>';
}

// ---- HTTP entry points (called from controllers/frontend/module-admin.php) ----

function fn_module_admin_summary_fail($code, $message)
{
    fn_answer(['version' => 2.0, 'status' => false, 'error_code' => $code, 'error' => $message]); // always HTTP 200
}

function fn_module_admin_summary_param($name)
{
    return (isset($_REQUEST[$name]) && is_string($_REQUEST[$name])) ? trim($_REQUEST[$name]) : '';
}

function fn_module_admin_summary_feature_on()
{
    return fn_module_admin_summary_cfg('summary_status', 'N') === 'Y';
}

/** POST dailysummary: token + optional date, lang, store_id, refresh. */
function fn_module_admin_summary_handle_request()
{
    if (fn_check_token()) { // an expired token has already been answered with token_expired (HTTP 200)
        fn_module_admin_summary_fail('unauthorized', 'You need to be logged!');
    }
    if (!fn_module_admin_summary_feature_on()) {
        fn_module_admin_summary_fail('feature_disabled', 'AI daily summary is disabled in the add-on settings.');
    }
    $store = fn_module_admin_summary_param('store_id');
    if ($store !== '' && !ctype_digit($store)) {
        fn_module_admin_summary_fail('bad_store', 'Unknown store_id.');
    }
    $store = (int) $store;
    // A token whose user belongs to a company (vendor, or a store-restricted admin) only ever sees that company.
    $vendor = (int) db_get_field("SELECT u.company_id FROM ?:users_module_admin AS uma INNER JOIN ?:users AS u USING (user_id) WHERE uma.token = ?s", fn_module_admin_summary_param('token'));
    if ($vendor) {
        if ($store && $store !== $vendor) {
            fn_module_admin_summary_fail('bad_store', 'Unknown store_id.');
        }
        $store = $vendor;
    } elseif ($store && !db_get_field("SELECT company_id FROM ?:companies WHERE company_id = ?i", $store)) {
        fn_module_admin_summary_fail('bad_store', 'Unknown store_id.');
    }
    $date = fn_module_admin_summary_param('date') === '' ? fn_module_admin_summary_day(-1) : fn_module_admin_summary_param('date');
    if (!fn_module_admin_summary_valid_date($date)) {
        fn_module_admin_summary_fail('bad_date', 'date must be YYYY-MM-DD and not in the future.');
    }
    $lang = fn_module_admin_summary_param('lang') === '' ? fn_module_admin_summary_default_lang() : fn_module_admin_summary_normalize_lang(fn_module_admin_summary_param('lang'));
    if (!$lang) {
        fn_module_admin_summary_fail('bad_lang', 'lang must be uk, ru or en.');
    }
    try {
        $data = fn_module_admin_summary_get($store, $date, $lang, fn_module_admin_summary_param('refresh') === '1');
    } catch (Exception $e) {
        fn_module_admin_summary_fail('internal_error', 'Could not build the summary.');
    } catch (Throwable $e) {
        fn_module_admin_summary_fail('internal_error', 'Could not build the summary.');
    }
    fn_answer(['version' => 2.0, 'status' => true, 'response' => $data]);
}

/**
 * Cron entry point: pre-generates yesterday's summary for each configured store and sends one push per day.
 * index.php?dispatch=module-admin.summarycron&cron_token=SECRET [&force=1] [&push=0]
 */
function fn_module_admin_summary_handle_cron()
{
    $secret = fn_module_admin_summary_cron_token();
    if (!hash_equals($secret, fn_module_admin_summary_param('cron_token'))) {
        fn_module_admin_summary_fail('forbidden', 'Invalid cron token.');
    }
    if (!fn_module_admin_summary_feature_on()) {
        fn_answer(['version' => 2.0, 'status' => true, 'skipped' => 'feature_disabled']);
    }
    $force = fn_module_admin_summary_param('force') === '1';
    $time = fn_module_admin_summary_cfg('summary_time', '09:00');
    $time = preg_match('/^\s*(\d{1,2}):(\d{2})\s*$/', (string) $time, $tm) && $tm[1] < 24 && $tm[2] < 60 ? sprintf('%02d:%02d', $tm[1], $tm[2]) : '09:00';
    $now = new DateTime('now', fn_module_admin_summary_tz());
    if (!$force && $now->format('H:i') < $time) {
        fn_answer(['version' => 2.0, 'status' => true, 'skipped' => 'too_early', 'summary_time' => $time]);
    }
    $date = fn_module_admin_summary_day(-1);
    $lang = fn_module_admin_summary_default_lang();
    $stores = array_unique(array_map('intval', preg_split('/\s*,\s*/', (string) fn_module_admin_summary_cfg('summary_stores', '0'), -1, PREG_SPLIT_NO_EMPTY)));
    $stores = array_slice(array_values(array_filter($stores, function ($id) {
        return $id === 0 || ($id > 0 && db_get_field("SELECT company_id FROM ?:companies WHERE company_id = ?i", $id));
    })), 0, 20); // a few real companies; each may spend an AI call
    if (!$stores) {
        $stores = [0];
    }
    $results = [];
    foreach ($stores as $store_id) {
        $r = ['store_id' => $store_id, 'date' => $date, 'lang' => $lang];
        try {
            $pushed = fn_module_admin_summary_is_pushed($store_id, $date, $lang);
            if (!$force && $pushed) {
                $r['result'] = 'already_done';
            } else {
                $data = fn_module_admin_summary_get($store_id, $date, $lang, $force);
                $r['result'] = 'generated';
                $r['source'] = $data['text']['source'];
                // at most one push per store/date/lang, even with force=1 or overlapping runs
                if (!$pushed && fn_module_admin_summary_param('push') !== '0' && fn_module_admin_summary_claim_push($store_id, $date, $lang)) {
                    fn_module_admin_send_notifications(fn_module_admin_summary_push_message($data));
                    $r['push'] = 'attempted';
                } elseif (!$pushed && fn_module_admin_summary_param('push') !== '0') {
                    $r['push'] = 'not_claimed'; // another run took it, or nothing could be cached
                }
            }
        } catch (Exception $e) {
            $r['result'] = 'error';
        } catch (Throwable $e) {
            $r['result'] = 'error';
        }
        $results[] = $r;
    }
    fn_answer(['version' => 2.0, 'status' => true, 'results' => $results]);
}
