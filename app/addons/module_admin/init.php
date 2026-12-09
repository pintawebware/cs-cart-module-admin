<?php

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

fn_register_hooks(
    'place_order',
    'update_profile',
    'add_discussion_post_post',
    'change_order_status',
    'tools_change_status',
    'post_delete_user',
    'update_product_amount_post',
    'update_product_post'
);
