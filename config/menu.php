<?php

// Daftar menu navigasi per role.
// 'route' = nama route, 'match' = pola route untuk menandai menu aktif,
// 'group' = judul kelompok di sidebar.

return [

    'admin' => [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard'],
        ['group' => 'Data Induk', 'label' => 'Pengguna', 'route' => 'admin.users.index', 'match' => 'admin.users.*'],
        ['group' => 'Data Induk', 'label' => 'Mata Pelajaran', 'route' => 'admin.subjects.index', 'match' => 'admin.subjects.*'],
        ['group' => 'Akademik', 'label' => 'Tahun Ajaran', 'route' => 'admin.academic-years.index', 'match' => 'admin.academic-years.*'],
        ['group' => 'Akademik', 'label' => 'Kelas', 'route' => 'admin.classes.index', 'match' => 'admin.classes.*'],
        ['group' => 'Akademik', 'label' => 'Penugasan Guru', 'route' => 'admin.teaching-assignments.index', 'match' => 'admin.teaching-assignments.*'],
        ['group' => 'Akhir Periode', 'label' => 'Semester', 'route' => 'admin.semester.show', 'match' => 'admin.semester.*'],
        ['group' => 'Akhir Periode', 'label' => 'Kenaikan Kelas', 'route' => 'admin.promotion.show', 'match' => 'admin.promotion.*'],
        ['group' => 'Kesiswaan', 'label' => 'Presensi', 'route' => 'admin.attendance.index', 'match' => 'admin.attendance.*'],
        ['group' => 'Kesiswaan', 'label' => 'Peringatan Siswa', 'route' => 'admin.warnings.index', 'match' => 'admin.warnings.*'],
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
        ['group' => 'Akun', 'label' => 'Log Aktivitas', 'route' => 'admin.audit.index', 'match' => 'admin.audit.*'],
    ],

    'guru' => [
        ['label' => 'Dashboard', 'route' => 'guru.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'guru.classes.index', 'match' => 'guru.classes.*'],
        ['group' => 'Pembelajaran', 'label' => 'Materi', 'route' => 'teacher.materials.index', 'match' => 'teacher.materials.*'],
        ['group' => 'Pembelajaran', 'label' => 'Presensi', 'route' => 'teacher.attendance.index', 'match' => 'teacher.attendance.*'],
        ['group' => 'Pembelajaran', 'label' => 'Validasi Presensi', 'route' => 'teacher.requests.index', 'match' => 'teacher.requests.*'],
        ['group' => 'Pembelajaran', 'label' => 'Tugas', 'route' => 'teacher.assignments.index', 'match' => 'teacher.assignments.*'],
        ['group' => 'Pembelajaran', 'label' => 'Quiz', 'route' => 'teacher.quizzes.index', 'match' => 'teacher.quizzes.*'],
        ['group' => 'Penilaian', 'label' => 'Bobot Nilai', 'route' => 'teacher.weights.index', 'match' => 'teacher.weights.*'],
        ['group' => 'Penilaian', 'label' => 'Rekap Nilai', 'route' => 'teacher.recap.index', 'match' => 'teacher.recap.*'],
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
    ],

    'siswa' => [
        ['label' => 'Dashboard', 'route' => 'siswa.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'siswa.classes.index', 'match' => 'siswa.classes.*'],
        ['group' => 'Belajar', 'label' => 'Presensi', 'route' => 'student.presence.index', 'match' => 'student.presence.*'],
        ['group' => 'Belajar', 'label' => 'Materi', 'route' => 'materials.index', 'match' => 'materials.*'],
        ['group' => 'Belajar', 'label' => 'Tugas', 'route' => 'student.assignments.index', 'match' => 'student.assignments.*'],
        ['group' => 'Belajar', 'label' => 'Quiz Saya', 'route' => 'student.quizzes.index', 'match' => 'student.quizzes.*'],
        ['group' => 'Hasil', 'label' => 'Nilai Saya', 'route' => 'student.grades.index', 'match' => 'student.grades.*'],
        ['group' => 'Hasil', 'label' => 'Rekap Presensi', 'route' => 'student.attendance.index', 'match' => 'student.attendance.*'],
        ['group' => 'Hasil', 'label' => 'Pengajuan Presensi', 'route' => 'student.requests.index', 'match' => 'student.requests.*'],
        ['group' => 'Hasil', 'label' => 'Peringatan Saya', 'route' => 'student.warnings.index', 'match' => 'student.warnings.*'],
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
    ],

];
