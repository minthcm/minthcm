<?php

$viewdefs['Offboardings'] = [
    'order' => ['basicInfo', 'subpanels'],
    'panels' => [
        'basicInfo' => [
            'component' => 'MintPanelRecordDetails',
            'data' => [
                'actions' => [
                    'Audit',
                    'Delete',
                    'Duplicate',
                ],
                'sections' => [
                    'basic' => [
                        'title' => 'LBL_BASIC',
                        'fields' => [
                            [
                                [
                                    'name' => 'name',
                                    'readonly' => true,
                                ],
                                'status',
                            ],
                            [
                                [
                                    'name' => 'date_start',
                                    'readonly' => true,
                                ],
                                [
                                    'name' => 'offboardingtemplate_name',
                                    'readonly' => true,
                                ],
                            ],
                            [
                                'description',
                            ],
                        ],
                    ],
                    'other' => [
                        'title' => 'LBL_OTHER',
                        'fields' => [
                            [
                                [
                                    'name' => 'employee_name',
                                    'readonly' => true,
                                ],
                                'assigned_user_name',
                            ],
                            [
                                'date_entered',
                                'date_modified',
                            ],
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
