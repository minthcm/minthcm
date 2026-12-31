<?php

$viewdefs['Trainings'] = [
    'order' => ['basicInfo', 'subpanels'],
    'panels' => [
        'basicInfo' => [
            'component' => 'MintPanelRecordDetails',
            'data' => [
                'actions' => [
                    'Audit',
                    'Delete',
                    'Duplicate',
                    'CloseTraining',
                ],
                'sections' => [
                    'basic' => [
                        'title' => 'LBL_BASIC',
                        'fields' => [
                            [
                                'name',
                                'status',
                            ],
                            [
                                'date_start',
                                'date_end',
                            ],
                            [
                                'training_type',
                                'parent_name',
                            ],
                            [
                                [
                                    'name' => 'element_name',
                                    'readonly' => true,
                                ],
                                '',
                            ],
                            [
                                'description',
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
