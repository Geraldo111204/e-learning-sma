@extends('layouts.app')

@section('title', 'Kelas Saya')
@section('subtitle', 'Kelas tempat kamu terdaftar.')

@section('content')
    @if ($classes->isEmpty())
        <div class="card">
            <p class="empty">Kamu belum ditempatkan di kelas mana pun. Hubungi admin.</p>
        </div>
    @else
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($classes as $classroom)
                <div class="card flex flex-col">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-lg font-bold">{{ $classroom->name }}</h3>
                        <span class="badge badge-primary">{{ $classroom->academicYear->name }}</span>
                    </div>
                    <p class="text-[13px] text-muted font-bold mt-1 mb-5">{{ $classroom->students_count }} siswa</p>

                    <a href="{{ route('siswa.classes.show', $classroom) }}"
                       class="btn btn-primary mt-auto">Buka kelas</a>
                </div>
            @endforeach
        </div>
    @endif
@endsection