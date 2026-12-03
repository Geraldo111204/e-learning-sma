@extends('layouts.app')

@section('title', 'Kelas Saya')
@section('subtitle', 'Kelas tempat kamu terdaftar.')

@section('content')
    @if ($classes->isEmpty())
        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
            <p class="text-center text-[#6b7394] font-bold py-12">Kamu belum ditempatkan di kelas mana pun. Hubungi admin.</p>
        </div>
    @else
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($classes as $classroom)
                <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 flex flex-col">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-lg font-extrabold">{{ $classroom->name }}</h3>
                        <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[12px] px-2.5 py-0.5 rounded-lg">{{ $classroom->academicYear->name }}</span>
                    </div>
                    <p class="text-[13px] text-[#6b7394] font-bold mt-1 mb-5">{{ $classroom->students_count }} siswa</p>

                    <a href="{{ route('siswa.classes.show', $classroom) }}"
                       class="mt-auto text-center rounded-[14px] py-2.5 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]">Buka kelas</a>
                </div>
            @endforeach
        </div>
    @endif
@endsection