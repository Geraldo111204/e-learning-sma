@extends('layouts.app')

@section('title', 'Riwayat Koreksi Presensi')
@section('subtitle', 'Catatan audit semua koreksi. Tidak bisa diubah atau dihapus.')

@section('content')
    @php
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
    @endphp

    <a href="{{ route('admin.attendance.index') }}" class="btn btn-ghost btn-sm mb-4">&larr; Daftar presensi</a>

    <div class="card">
        @if ($corrections->isEmpty())
            <p class="empty">Belum ada koreksi presensi.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Waktu</th><th>Siswa</th><th>Sesi</th><th>Perubahan</th><th>Alasan</th><th>Penyetuju</th><th>Dicatat oleh</th></tr></thead>
                    <tbody>
                        @foreach ($corrections as $c)
                            @php $session = $c->record?->session; $ta = $session?->teachingAssignment; @endphp
                            <tr>
                                <td class="whitespace-nowrap text-muted">{{ $c->created_at->format('d M Y H:i') }}</td>
                                <td class="font-semibold">{{ $c->student->name }}</td>
                                <td>
                                    @if ($session)
                                        <a href="{{ route('admin.attendance.show', $session) }}" class="font-semibold text-brand hover:underline">{{ $ta->subject->name }} {{ $ta->classroom->name }} #{{ $session->meeting_number }}</a>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="badge {{ $badges[$c->old_status] ?? 'badge-muted' }}">{{ $c->old_status ? ($statuses[$c->old_status] ?? $c->old_status) : 'Belum tercatat' }}</span>
                                    &rarr;
                                    <span class="badge {{ $badges[$c->new_status] ?? 'badge-muted' }}">{{ $statuses[$c->new_status] ?? $c->new_status }}</span>
                                </td>
                                <td class="max-w-xs text-muted">{{ $c->reason }}</td>
                                <td class="text-muted">{{ $c->approved_by_name }}<div class="text-[12.5px]">{{ $c->approval_reference }}</div></td>
                                <td class="text-muted">{{ $c->corrector?->name ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $corrections->links() }}</div>
        @endif
    </div>
@endsection
