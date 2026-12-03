@extends('layouts.app')

@section('title', 'Dashboard Guru')

@section('content')
    <div class="rounded-[18px] p-8 text-white bg-gradient-to-r from-[#5b4fe0] to-[#8b7bff] shadow-[0_8px_24px_rgba(40,50,110,.08)]">
        <h2 class="text-2xl font-extrabold">Hi, {{ explode(' ', auth()->user()->name)[0] }}! &#128075;</h2>
        <p class="opacity-90">Selamat datang di dashboard guru.</p>
    </div>

    <div class="grid gap-5 sm:grid-cols-3 mt-5">
        @foreach ([['Kelas diajar', $classes->count()], ['Mata pelajaran', $subjectCount], ['Total siswa', $studentCount]] as [$label, $value])
            <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
                <div class="text-[13px] font-extrabold text-[#6b7394]">{{ $label }}</div>
                <div class="text-4xl font-extrabold text-[#5b4fe0] mt-1">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 mt-5">
        <div class="flex items-center justify-between mb-3">
            <h3 class="font-extrabold">Kelas saya</h3>
            <a href="{{ route('guru.classes.index') }}" class="text-[13px] font-extrabold text-[#5b4fe0]">Lihat semua</a>
        </div>

        @if ($classes->isEmpty())
            <p class="text-center text-[#6b7394] font-bold py-8">Kamu belum punya penugasan mengajar. Hubungi admin.</p>
        @else
            <ul class="divide-y divide-[#e6e9f4]">
                @foreach ($classes as $classroom)
                    <li class="py-3 flex items-center justify-between gap-3 flex-wrap">
                        <div>
                            <a href="{{ route('guru.classes.show', $classroom) }}" class="font-extrabold hover:text-[#5b4fe0]">{{ $classroom->name }}</a>
                            <span class="text-[13px] text-[#6b7394] font-bold ml-1">{{ $classroom->academicYear->name }} &middot; {{ $classroom->students_count }} siswa</span>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($classroom->teachingAssignments as $assignment)
                                <span class="bg-[#dcf8ee] text-[#05694c] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">{{ $assignment->subject->name }}</span>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection