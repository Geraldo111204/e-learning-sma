@extends('layouts.app')

@section('title', 'Rekap Presensi')
@section('subtitle', 'Rekap kehadiran dari pertemuan yang sudah ditutup guru.')

@section('content')
    @php
        $pct = fn ($v) => $v === null ? '-' : number_format((float) $v, 1).'%';
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
    @endphp

    @include('assessment.partials.period')

    @if ($overall['risk'])
        <div class="notice notice-warning" role="alert">
            Kehadiranmu di bawah batas minimal {{ $minPercent }}% atau alpamu lebih dari {{ $maxAlpha }} kali. Segera bicarakan dengan wali kelas atau gurumu.
        </div>
    @endif

    <div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="stat"><div class="stat-label">Kehadiran keseluruhan</div><div class="stat-value">{{ $pct($overall['percent']) }}</div></div>
        @foreach (['h' => 'Hadir', 's' => 'Sakit', 'i' => 'Izin', 'a' => 'Alpa'] as $key => $name)
            <div class="stat"><div class="stat-label">{{ $name }}</div><div class="stat-value">{{ $overall[$key] }}</div></div>
        @endforeach
    </div>

    <div class="space-y-4">
        @forelse ($subjects as $subject)
            @php $sum = $subject['sum']; @endphp
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ $subject['label'] }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($sum['risk'])<span class="badge badge-danger">Di bawah batas</span>@endif
                        <span class="badge badge-primary text-sm">Kehadiran {{ $pct($sum['percent']) }}</span>
                    </div>
                </div>
                <p class="text-sm text-muted">Hadir {{ $sum['h'] }} &middot; Sakit {{ $sum['s'] }} &middot; Izin {{ $sum['i'] }} &middot; Alpa {{ $sum['a'] }} dari {{ $sum['total'] }} pertemuan</p>

                @if ($subject['meetings']->isNotEmpty())
                    <details class="mt-3 text-sm">
                        <summary class="cursor-pointer font-semibold text-brand">Rincian per pertemuan</summary>
                        <table class="table mt-2">
                            <tbody>
                                @foreach ($subject['meetings'] as $m)
                                    <tr>
                                        <td class="text-muted">Pertemuan {{ $m->meeting_number }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($m->meeting_date)->format('d M Y') }}@if ($m->topic) <span class="text-muted">&middot; {{ $m->topic }}</span>@endif</td>
                                        <td>
                                            <span class="badge {{ $badges[$m->status] ?? 'badge-muted' }}">{{ $statuses[$m->status] ?? $m->status }}</span>
                                            @if ($m->corrected)<span class="badge badge-warning ml-1">Dikoreksi admin</span>@endif
                                        </td>
                                        <td class="text-muted">{{ $m->note }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @endif
            </div>
        @empty
            <div class="card"><p class="empty">Belum ada data presensi. Kamu belum terdaftar di kelas mana pun.</p></div>
        @endforelse
    </div>
@endsection
