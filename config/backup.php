<?php

return [

    // Folder tujuan paket backup. Harus di luar folder public.
    'path' => env('BACKUP_PATH', storage_path('backups')),

    // Jumlah paket terbaru yang disimpan; yang lebih lama dihapus otomatis.
    'keep' => (int) env('BACKUP_KEEP', 14),

    // Lokasi mysqldump. Di XAMPP Windows biasanya C:\xampp\mysql\bin\mysqldump.exe
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),

];
