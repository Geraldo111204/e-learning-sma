@extends('layouts.app')

@section('title', 'Dashboard Siswa')

@section('content')
    <div class="rounded-[18px] p-8 text-white bg-gradient-to-r from-[#5b4fe0] to-[#8b7bff] shadow-[0_8px_24px_rgba(40,50,110,.08)]">
        <h2 class="text-2xl font-extrabold">Hi, {{ explode(' ', auth()->user()->name)[0] }}! &#128075;</h2>
        <p class="opacity-90">
            @if ($classroom)
                Kamu terdaftar di kelas {{ $classroom->name }} ({{ $classroom->academicYear->name }}).
            @else
                Selamat datang di dashboard siswa.
            @endif
        </p>
    </div>

    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 mt-5">
        @if (! $classroom)
            <p class="text-center text-[#6b7394] font-bold py-8">Kamu belum ditempatkan di kelas mana pun. Hubungi admin.</p>
        @else
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-extrabold">Mata pelajaran {{ $classroom->name }}</h3>
                <a href="{{ route('siswa.classes.show', $classroom) }}" class="text-[13px] font-extrabold text-[#5b4fe0]">Buka kelas</a>
            </div>

            @if ($assignments->isEmpty())
                <p class="text-center text-[#6b7394] font-bold py-8">Belum ada mata pelajaran di kelas ini.</p>
            @else
                <ul class="divide-y divide-[#e6e9f4]">
                    @foreach ($assignments as $assignment)
                        <li class="py-3 flex items-center justify-between gap-3">
                            <div>
                                <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">{{ $assignment->subject->code }}</span>
                                <span class="ml-1 font-bold">{{ $assignment->subject->name }}</span>
                            </div>
                            <span class="text-[#6b7394] text-[14.5px]">{{ $assignment->teacher->name }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>
@endsection