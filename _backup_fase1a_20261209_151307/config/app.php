<?php

return [

    // Nama aplikasi, dipakai di notifikasi dan elemen UI.
    'name' => env('APP_NAME', 'Laravel'),

    // Lingkungan: local, testing, production.
    'env' => env('APP_ENV', 'production'),

    // Mode debug menampilkan jejak error. Matikan di produksi.
    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    'timezone' => 'Asia/Jakarta',

    // Bahasa antarmuka dan pesan validasi (lihat folder lang/).
    'locale' => env('APP_LOCALE', 'id'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'id'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'id_ID'),

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    // Driver mode pemeliharaan: "file" atau "cache".
    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];