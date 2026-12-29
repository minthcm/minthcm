<?php

$viewdefs['Ideas'] = [
    'clientDependencies' => [
        'modules/Ideas/js/edit.js',
    ],
    'order' => [
        'mainPanel',
        'subpanels',
    ],
    'panels' => [
        'mainPanel' => [
            'component' => 'MintPanelRecordDetails',
            'data' => [
                'actions' => [
                    'Audit',
                    'Delete',
                    'Duplicate',
                    [
                        'key' => 'AcceptIdea',
                        'label' => 'LBL_ACCEPT',
                        'icon' => 'mdi-check',
                        // Visibility comes from a field computed by IdeasAvailableActionsManager;
                        // the API checks the same manager, so view access is enough here.
                        'acl' => 'view',
                        'type' => 'confirm',
                        'confirm' => [
                            'body' => 'LBL_ACCEPT_IDEA_CONFIRM_BODY',
                        ],
                        'api_route' => 'Ideas/accept',
                        'customVisibility' => [
                            'conditions' => [
                                ['field' => 'can_accept', 'operator' => '=', 'value' => true],
                            ],
                        ],
                        'onSuccess' => 'reload',
                    ],
                    [
                        'key' => 'RejectIdea',
                        'label' => 'LBL_REJECT',
                        'icon' => 'mdi-close',
                        // Visibility comes from a field computed by IdeasAvailableActionsManager;
                        // the API checks the same manager, so view access is enough here.
                        'acl' => 'view',
                        'type' => 'confirm',
                        'confirm' => [
                            'body' => 'LBL_REJECT_IDEA_CONFIRM_BODY',
                        ],
                        'api_route' => 'Ideas/reject',
                        'customVisibility' => [
                            'conditions' => [
                                ['field' => 'can_reject', 'operator' => '=', 'value' => true],
                            ],
                        ],
                        'onSuccess' => 'reload',
                    ],
                    [
                        'name' => 'ForwardIdea',
                        'acl' => ['view'],
                    ],
                ],
                'sections' => [
                    'basic' => [
                        'title' => 'LBL_BASIC',
                        'fields' => [
                            [
                                [
                                    'name' => 'name',
                                    'label' => 'LBL_NAME',
                                    'type' => 'varchar',
                                ],
                                [
                                    'name' => 'status',
                                    'label' => 'LBL_STATUS',
                                    'type' => 'enum',
                                    'options' => 'idea_status_list',
                                ],
                            ],
                            [
                                [
                                    'name' => 'user_name',
                                    'label' => 'LBL_USER_NAME',
                                    'type' => 'relate',
                                    'module' => 'Users',
                                    'id_name' => 'user_id',
                                ],
                                'explanation',
                            ],
                            [
                                'description',
                            ]
                        ],
                    ],
                ],
            ],
        ],
        'subpanels' => [
            'component' => 'MintPanelSubpanels',
        ],
    ],
];
