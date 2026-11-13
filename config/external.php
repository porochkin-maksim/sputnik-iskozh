<?php declare(strict_types=1);

return [
    'api' => [
        'providers' => [
            'VTB' => [
                'address'        => env('API_VTB_ADDRESS'),
                'username'       => env('API_VTB_USERNAME'),
                'password'       => env('API_VTB_PASSWORD'),
                'token'          => env('API_VTB_TOKEN'),
                'webhook_secret' => env('API_VTB_WEBHOOK_SECRET'),
            ],
            'ODATA' => [
                'address'  => env('ODATA_ADDRESS'),
                'username' => env('ODATA_USER'),
                'password' => env('ODATA_PASSWORD'),
                // GUID организации/счёта/контрагента и дефолты «Прочих поступлений»
                // хранятся в storage/app/odata-config.json (ODataConfigService).
            ],
        ],
    ],
];
