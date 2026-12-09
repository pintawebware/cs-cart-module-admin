<?php

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Mobile pairing: a code for the logged-in admin only (never for another user id)
    if ($mode == 'create_pairing') {
        $code = fn_module_admin_pairing_create($auth['user_id'], is_string($_REQUEST['device_name'] ?? null) ? $_REQUEST['device_name'] : '');
        Tygh::$app['ajax']->assign('module_admin_pairing', [
            'payload' => fn_module_admin_pairing_payload($code),
            'code' => $code,
        ]);

        return array(CONTROLLER_STATUS_NO_CONTENT);
    }

    if ($mode == 'revoke_connection') {
        if (fn_module_admin_revoke_connection((int) ($_REQUEST['id'] ?? 0), $auth)) {
            fn_set_notification('N', __('notice'), __('module_admin.connection_revoked'));
        } else {
            fn_set_notification('E', __('error'), __('module_admin.connection_not_found'));
        }

        return array(CONTROLLER_STATUS_REDIRECT, 'module_admin.mobile');
    }

    if ($mode == 'delete_device') {
        $device_id = isset($_POST['device_id']) ? $_POST['device_id'] : 0;   
        $site_id = isset($_POST['site_id']) ? $_POST['site_id'] : 0;   
        if ($device_id && $site_id) {
            if (fn_module_admin_delete_user_device($device_id, $site_id)) {
                fn_set_notification('N', 'CS-CART MODULE ADMIN', __('module_admin.device_deleted'));
    
                return array(CONTROLLER_STATUS_NO_CONTENT);
            }
        }
    
        fn_set_notification('E', 'CS-CART MODULE ADMIN', __('module_admin.error_deleting_device'));
    
        return array(CONTROLLER_STATUS_NO_CONTENT);
    }
}

if ($mode == 'mobile') {
    Tygh::$app['view']->assign('connections', fn_module_admin_get_connections($auth));
}
