@extends('layouts.app')

@section('title', 'Dashboard Admin')

@section('content')
    <div class="rounded-[18px] p-8 text-white bg-gradient-to-r from-[#5b4fe0] to-[#8b7bff] shadow-[0_8px_24px_rgba(40,50,110,.08)]">
        <h2 class="text-2xl font-extrabold">Hi, {{ explode(' ', auth()->user()->name)[0] }}! &#128075;</h2>
        <p class="opacity-90">
            @if ($activeYear)
                Tahun ajaran aktif: {{ $activeYear->name }}.
            @else
                Belum ada tahun ajaran aktif. Atur di menu Tahun Ajaran.
            @endif
        </p>
    </div>

    @php
        $cards = [
            ['Guru aktif', $teachers, 'admin.users.index', ['role' => 'guru']],
            ['Siswa aktif', $students, 'admin.users.index', ['role' => 'siswa']],
            ['Kelas', $classes, 'admin.classes.index', []],
            ['Mata pelajaran', $subjects, 'admin.subjects.index', []],
        ];
    @endphp

    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4 mt-5">
        @foreach ($cards as [$label, $value, $routeName, $params])
            <a href="{{ route($routeName, $params) }}"
               class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 block">
                <div class="text-[13px] font-extrabold text-[#6b7394]">{{ $label }}</div>
                <div class="text-4xl font-extrabold text-[#5b4fe0] mt-1">{{ $value }}</div>
            </a>
        @endforeach
    </div>

    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 mt-5">
        <h3 class="font-extrabold mb-3">Pintasan</h3>
        <div class="flex flex-wrap gap-2.5">
            <a href="{{ route('admin.users.create') }}" class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-sm px-4 py-2.5 rounded-[12px]">+ Pengguna</a>
            <a href="{{ route('admin.classes.create') }}" class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-sm px-4 py-2.5 rounded-[12px]">+ Kelas</a>
            <a href="{{ route('admin.teaching-assignments.create') }}" class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-sm px-4 py-2.5 rounded-[12px]">+ Penugasan Guru</a>
        </div>
    </div>
@endsection