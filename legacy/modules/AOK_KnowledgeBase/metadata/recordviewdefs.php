<?php

$viewdefs['AOK_KnowledgeBase'] = [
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
                                'name',
                                '',
                            ],
                            [
                                'status',
                                'revision',
                            ],
                            [
                                'description',
                            ],
                            [
                                'additional_info'
                            ],
                            [
                                'author',
                                'approver',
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
