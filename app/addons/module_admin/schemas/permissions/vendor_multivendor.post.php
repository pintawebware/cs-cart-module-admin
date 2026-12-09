<?php

defined('BOOTSTRAP') or die('Access denied');

// A vendor admin may manage mobile connections (scoped to their company in func.php); the rest of the controller stays closed.
$schema['controllers']['module_admin'] = [
    'modes' => [
        'mobile' => ['permissions' => true],
        'create_pairing' => ['permissions' => true],
        'revoke_connection' => ['permissions' => true],
    ],
];

return $schema;
