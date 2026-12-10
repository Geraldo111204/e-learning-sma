<?php

return [

    // Kehadiran (persen) di bawah angka ini dianggap berisiko.
    'min_percent' => (int) env('ATTENDANCE_MIN_PERCENT', 75),

    // Jumlah alpa di atas angka ini dianggap berisiko.
    'max_alpha' => (int) env('ATTENDANCE_MAX_ALPHA', 3),

    // Presensi tatap muka (offline): titik sekolah dan radius yang diizinkan.
    // Ganti koordinat lewat .env (ATTENDANCE_SCHOOL_LAT / ATTENDANCE_SCHOOL_LNG).
    'school_lat' => (float) env('ATTENDANCE_SCHOOL_LAT', -6.9932),
    'school_lng' => (float) env('ATTENDANCE_SCHOOL_LNG', 110.4203),
    'radius_m' => (int) env('ATTENDANCE_RADIUS_M', 100),

    // Siswa boleh mengajukan koreksi Alpa paling lama sekian hari setelah pertemuan.
    'request_days' => (int) env('ATTENDANCE_REQUEST_DAYS', 7),

    // Mode demo: siswa boleh memilih "di sekolah" / "di luar sekolah" tanpa GPS asli.
    // Matikan (false) saat dipakai sungguhan, maka hanya GPS perangkat yang dipakai.
    'simulate_location' => (bool) env('ATTENDANCE_SIMULATE_LOCATION', true),

];
