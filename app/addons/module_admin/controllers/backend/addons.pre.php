<?php
/***************************************************************************
 *                                                                          *
 *   (c) 2004 Vladimir V. Kalynyak, Alexey V. Vinokurov, Ilya M. Shalnev    *
 *                                                                          *
 * This  is  commercial  software,  only  users  who have purchased a valid *
 * license  and  accept  to the terms of the  License Agreement can install *
 * and use this program.                                                    *
 *                                                                          *
 ****************************************************************************
 * PLEASE READ THE FULL TEXT  OF THE SOFTWARE  LICENSE   AGREEMENT  IN  THE *
 * "copyright.txt" FILE PROVIDED WITH THIS DISTRIBUTION PACKAGE.            *
 ****************************************************************************/

use Tygh\Registry;
use Tygh\Settings;
use Tygh\Http;

if (!defined('BOOTSTRAP')) { die('Access denied'); }

if ($mode === 'update' && ($_REQUEST['addon'] ?? '') === 'module_admin') {
    $site_info = [];
    if (function_exists('fn_module_admin_get_site_info')) {
        $site_info = fn_module_admin_get_site_info();
    }
    $devices = $site_info['devices'] ?? [];
    $site_id = $site_info['site_id'] ?? '';
    $get_push_limit = [];
    if (function_exists('fn_module_admin_get_push_limit')) {
        $get_push_limit = fn_module_admin_get_push_limit($site_id);
    }
    $is_limit_exeded = $get_push_limit['isLimitExeded'] ?? false;
    if ($is_limit_exeded) {
        fn_set_notification('W', __('warning'), __('module_admin.error_push_limit'));
    }
    Registry::get('view')->assign([
        'devices' => $devices,
        'site_id' => $site_id,
    ]);
}
