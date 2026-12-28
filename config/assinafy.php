<?php

return [
    'base_url' => env('ASSINAFY_BASE_URL', 'https://api.assinafy.com.br/v1'),
    'api_key' => env('ASSINAFY_API_KEY', ''),
    'account_id' => env('ASSINAFY_ACCOUNT_ID', ''),
    'webhook_token' => env('ASSINAFY_WEBHOOK_TOKEN', ''),
    'webhook_secret' => env('ASSINAFY_WEBHOOK_SECRET', ''),
    'bridge_token' => env('ASSINAFY_BRIDGE_TOKEN', ''),
    'modo_padrao' => env('ASSINAFY_MODO_PADRAO', 'separado'),
    'representante' => [
        'nome' => env('ASSINAFY_REPRESENTANTE_NOME', ''),
        'email' => env('ASSINAFY_REPRESENTANTE_EMAIL', ''),
        'whatsapp' => env('ASSINAFY_REPRESENTANTE_WHATSAPP', ''),
    ],
];