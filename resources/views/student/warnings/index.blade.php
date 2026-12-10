@extends('layouts.app')

@section('title', 'Peringatan Saya')
@section('subtitle', 'Peringatan resmi dari admin sekolah.')

@section('content')
    <div class="card">
        @forelse ($warnings as $warning)
            <div class="list-row items-start {{ $warning->is_revoked ? 'opacity-60' : '' }}">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ $warning->category_label }}</span>
                        <span class="badge {{ $warning->level_badge }}">{{ $warning->level_label }} &middot; tingkat {{ $warning->level }}</span>
                        <span class="badge {{ $warning->status_badge }}">{{ $warning->status_label }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line text-sm {{ $warning->is_revoked ? 'line-through' : '' }}">{{ $warning->message }}</p>
                    <p class="mt-1 text-[12.5px] text-muted">
                        {{ $warning->issuer?->name ?? 'Admin' }} &middot; {{ $warning->created_at->format('d M Y H:i') }}
                        @if ($warning->is_acknowledged)
                            &middot; Dibaca {{ $warning->acknowledged_at->format('d M Y H:i') }}
                        @endif
                    </p>
                    @if ($warning->is_revoked)
                        <p class="mt-1 text-[12.5px] text-muted">Dicabut {{ $warning->revoked_at->format('d M Y H:i') }}. Alasan: {{ $warning->revoke_reason }}</p>
                    @endif
                </div>
                @if (! $warning->is_revoked && ! $warning->is_acknowledged)
                    <form method="POST" action="{{ route('student.warnings.acknowledge', $warning) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">Saya sudah membaca</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="empty">Tidak ada peringatan untukmu.</p>
        @endforelse
    </div>
@endsection
