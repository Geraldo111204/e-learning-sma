<?php

return [

    // Kehadiran (persen) di bawah angka ini dianggap berisiko.
    'min_percent' => (int) env('ATTENDANCE_MIN_PERCENT', 75),

    // Jumlah alpa di atas angka ini dianggap berisiko.
    'max_alpha' => (int) env('ATTENDANCE_MAX_ALPHA', 3),

];
