<?php

// Daftar menu navigasi per role.
// 'route' = nama route, 'match' = pola route untuk menandai menu aktif.

return [

    'admin' => [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard'],
        ['label' => 'Pengguna', 'route' => 'admin.users.index', 'match' => 'admin.users.*'],
        ['label' => 'Tahun Ajaran', 'route' => 'admin.academic-years.index', 'match' => 'admin.academic-years.*'],
        ['label' => 'Semester', 'route' => 'admin.semester.show', 'match' => 'admin.semester.*'],
        ['label' => 'Kelas', 'route' => 'admin.classes.index', 'match' => 'admin.classes.*'],
        ['label' => 'Mata Pelajaran', 'route' => 'admin.subjects.index', 'match' => 'admin.subjects.*'],
        ['label' => 'Penugasan Guru', 'route' => 'admin.teaching-assignments.index', 'match' => 'admin.teaching-assignments.*'],
    ],

    'guru' => [
        ['label' => 'Dashboard', 'route' => 'guru.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'guru.classes.index', 'match' => 'guru.classes.*'],
        ['label' => 'Materi', 'route' => 'teacher.materials.index', 'match' => 'teacher.materials.*'],
        ['label' => 'Tugas', 'route' => 'teacher.assignments.index', 'match' => 'teacher.assignments.*'],
        ['label' => 'Quiz', 'route' => 'teacher.quizzes.index', 'match' => 'teacher.quizzes.*'],
        ['label' => 'Bobot Nilai', 'route' => 'teacher.weights.index', 'match' => 'teacher.weights.*'],
        ['label' => 'Rekap Nilai', 'route' => 'teacher.recap.index', 'match' => 'teacher.recap.*'],
    ],

    'siswa' => [
        ['label' => 'Dashboard', 'route' => 'siswa.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'siswa.classes.index', 'match' => 'siswa.classes.*'],
        ['label' => 'Materi', 'route' => 'materials.index', 'match' => 'materials.*'],
        ['label' => 'Tugas', 'route' => 'student.assignments.index', 'match' => 'student.assignments.*'],
        ['label' => 'Quiz Saya', 'route' => 'student.quizzes.index', 'match' => 'student.quizzes.*'],
        ['label' => 'Nilai Saya', 'route' => 'student.grades.index', 'match' => 'student.grades.*'],
    ],

];
