<?php

// Daftar menu sidebar per role.
// Tiap anggota menambah menu miliknya di bagian yang bertanda namanya.
// 'route'  = nama route, 'match' = pola route untuk menandai menu aktif.
// Menu yang rutenya belum ada tampil abu-abu "(segera)".

return [

    'admin' => [
        // --- Aldo ---
        ['label' => 'Dashboard', 'route' => 'admin.dashboard'],
        ['label' => 'Pengguna', 'route' => 'admin.users.index', 'match' => 'admin.users.*'],
        ['label' => 'Tahun Ajaran', 'route' => 'admin.academic-years.index', 'match' => 'admin.academic-years.*'],
        ['label' => 'Kelas', 'route' => 'admin.classes.index', 'match' => 'admin.classes.*'],
        ['label' => 'Mata Pelajaran', 'route' => 'admin.subjects.index', 'match' => 'admin.subjects.*'],
        ['label' => 'Penugasan Guru', 'route' => 'admin.teaching-assignments.index', 'match' => 'admin.teaching-assignments.*'],
    ],

    'guru' => [
        // --- Aldo ---
        ['label' => 'Dashboard', 'route' => 'guru.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'guru.classes.index', 'match' => 'guru.classes.*'],
        // --- Daniel (materi, tugas) ---
        // --- Riski (ujian, nilai) ---
        ['label' => 'Ujian', 'route' => 'teacher.quizzes.index', 'match' => 'teacher.quizzes.*'],
        ['label' => 'Bobot Nilai', 'route' => 'teacher.weights.index', 'match' => 'teacher.weights.*'],
        ['label' => 'Rekap Nilai', 'route' => 'teacher.recap.index', 'match' => 'teacher.recap.*'],
    ],

    'siswa' => [
        // --- Aldo ---
        ['label' => 'Dashboard', 'route' => 'siswa.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'siswa.classes.index', 'match' => 'siswa.classes.*'],
        // --- Daniel (materi, tugas) ---
        // --- Riski (ujian, nilai) ---
        ['label' => 'Ujian Saya', 'route' => 'student.quizzes.index', 'match' => 'student.quizzes.*'],
        ['label' => 'Nilai Saya', 'route' => 'student.grades.index', 'match' => 'student.grades.*'],
    ],

];