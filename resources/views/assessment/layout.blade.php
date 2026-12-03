<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Ujian') - E-Learning SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/assessment.css') }}">
</head>
<body class="lh">
    @php
        $role = auth()->user()->role ?? null;
        $userName = auth()->user()->name ?? null;
    @endphp

    <header class="topbar">
        <div class="topbar-in">
            <span class="logo">
                <span class="logo-mark">&#127891;</span>
                <span>LearnHub<small>E-Learning SMA</small></span>
            </span>

            <nav class="nav">
                @if ($role === 'guru')
                    @if (Route::has('teacher.quizzes.index'))
                        <a href="{{ route('teacher.quizzes.index') }}" class="{{ request()->routeIs('teacher.quizzes.*') ? 'active' : '' }}">Ujian</a>
                    @endif
                    @if (Route::has('teacher.weights.index'))
                        <a href="{{ route('teacher.weights.index') }}" class="{{ request()->routeIs('teacher.weights.*') ? 'active' : '' }}">Bobot Nilai</a>
                    @endif
                    @if (Route::has('teacher.materials.index'))
                        <a href="{{ route('teacher.materials.index') }}">Materi</a>
                    @endif
                @elseif ($role === 'siswa')
                    @if (Route::has('student.quizzes.index'))
                        <a href="{{ route('student.quizzes.index') }}" class="{{ request()->routeIs('student.quizzes.*') ? 'active' : '' }}">Ujian Saya</a>
                    @endif
                    @if (Route::has('materials.index'))
                        <a href="{{ route('materials.index') }}">Materi</a>
                    @endif
                @endif
            </nav>

            <span class="spacer"></span>

            @if ($userName)
                <div class="user">
                    <span class="avatar">{{ strtoupper(substr($userName, 0, 1)) }}</span>
                    <span>{{ $userName }}<small>{{ $role === 'guru' ? 'Guru' : 'Siswa' }}</small></span>
                </div>
            @endif
        </div>
    </header>

    <main class="wrap">
        @yield('assessment_content')
    </main>
</body>
</html>