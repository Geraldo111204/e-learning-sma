@extends('layouts.app')

@section('title', 'Riwayat Peringatan')
@section('subtitle', $student->name.' | '.$student->email)

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('admin.warnings.index') }}" class="btn btn-ghost btn-sm">&larr; Daftar peringatan</a>
        <a href="{{ route('admin.warnings.create', ['student_id' => $student->id]) }}" class="btn btn-primary btn-sm">+ Peringatan baru</a>
    </div>

    <div class="card mb-5">
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-bold">{{ $student->name }}</span>
            @if ($student->is_active)
                <span class="badge badge-success">Aktif</span>
            @else
                <span class="badge badge-muted">Nonaktif</span>
            @endif
            @foreach ($classes as $class)
                <span class="badge badge-primary">{{ $class->name }} &middot; {{ $class->academicYear->name }}</span>
            @endforeach
        </div>
    </div>

    <div class="card">
        @forelse ($warnings as $warning)
            <div class="list-row items-start {{ $warning->is_revoked ? 'opacity-70' : '' }}">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ $warning->category_label }}</span>
                        <span class="badge {{ $warning->level_badge }}">{{ $warning->level }} &middot; {{ $warning->level_label }}</span>
                        <span class="badge {{ $warning->status_badge }}">{{ $warning->status_label }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line text-sm">{{ $warning->message }}</p>
                    <p class="mt-1 text-[12.5px] text-muted">
                        Kelas {{ $warning->classroom->name }} ({{ $warning->academicYear->name }}) &middot; oleh {{ $warning->issuer?->name ?? '-' }} &middot; {{ $warning->created_at->format('d M Y H:i') }}
                        @if ($warning->is_acknowledged)
                            &middot; dibaca siswa {{ $warning->acknowledged_at->format('d M Y H:i') }}
                        @endif
                    </p>
                    @if ($warning->is_revoked)
                        <p class="mt-1 text-[12.5px] text-muted">Dicabut {{ $warning->revoked_at->format('d M Y H:i') }}. Alasan: {{ $warning->revoke_reason }}</p>
                    @endif
                </div>
                <div>
                    @include('admin.warnings._revoke', ['warning' => $warning])
                </div>
            </div>
        @empty
            <p class="empty">Siswa ini belum pernah diberi peringatan.</p>
        @endforelse
    </div>
@endsection
