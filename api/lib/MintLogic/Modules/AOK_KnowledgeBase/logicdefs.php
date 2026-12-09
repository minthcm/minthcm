<?php

use MintHCM\Lib\MintLogic\Hook;

return [
    'rules' => [
        'init' => [
            'hooks' => [Hook::INIT],
            'logic' => [
                'update' => function ($bean) {
                    global $current_user;
                    return [
                        'author' => $current_user->name,
                        'user_id_c' => $current_user->id,
                    ];
                }
            ],
        ],
    ],
];
