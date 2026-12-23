<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Thermal printer (Web Bluetooth / BLE)
    |--------------------------------------------------------------------------
    |
    | Receipts are built as ESC/POS bytes on the server and written to the
    | printer from the browser over Web Bluetooth. The UUIDs and name prefix
    | below match the Woya WP58D (advertised as RPP02N).
    |
    */

    'name_prefix' => env('THERMAL_NAME_PREFIX', 'RPP02N'),

    'services' => [
        0x18F0,
        0xFF00,
        '49535343-fe7d-4ae5-8fa9-9fafd205e455',
        'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
    ],

    'chunk_size' => (int) env('THERMAL_CHUNK_SIZE', 100),

    'chunk_delay_ms' => (int) env('THERMAL_CHUNK_DELAY_MS', 20),

    'paper_chars' => (int) env('THERMAL_PAPER_CHARS', 32),

];
