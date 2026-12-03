<?php

return [
    'pelayanan' => [
        'label' => 'Pelayanan',
        'modules' => [
            'pelayanan' => [
                'except' => ['laboratorium'],
            ],
        ],
    ],
    'penunjang' => [
        'label' => 'Penunjang',
        'modules' => [
            'pelayanan' => [
                'only' => ['laboratorium'],
            ],
            'farmasi' => [],
            'nonmedis' => [],
            'dapur' => [],
        ],
    ],
    'tata-usaha' => [
        'label' => 'Tata Usaha',
        'modules' => [
            'kasir' => [],
            'keuangan' => [],
        ],
    ],
    'mutu' => [
        'label' => 'Mutu',
        'modules' => [
            'mutu' => [],
        ],
    ],
];
