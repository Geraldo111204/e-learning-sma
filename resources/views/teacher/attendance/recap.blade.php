@extends('layouts.app')

@section('title', 'Rekap Kehadiran')
@section('subtitle', 'Persentase dihitung dari pertemuan yang sudah ditutup.')

@section('content')
    @php $pct = fn ($v) => $v === null ? '-' : number_format((float) $v, 1).'%'; @endphp

    @include('assessment.partials.period')

    @if (! $selected)
        <div class="card"><p class="empty">Kamu belum punya penugasan mengajar.</p></div>
    @else
        <div class="mb-4 flex gap-1 overflow-x-auto">
            @foreach ($labels as $id => $label)
                <a href="{{ route('teacher.attendance.recap', ['period' => $period, 'ta' => $id]) }}" class="tab {{ $id === $selected ? 'tab-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <div class="card">
            <div class="card-head">
                <p class="text-sm text-muted">
                    {{ $sessionCount }} pertemuan ditutup &middot; batas minimal {{ config('attendance.min_percent') }}% &middot; alpa maksimal {{ config('attendance.max_alpha') }}
                </p>
                <a href="{{ route('teacher.attendance.index', ['period' => $period, 'ta' => $selected]) }}" class="btn btn-ghost btn-sm">Daftar pertemuan</a>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nama siswa</th><th class="text-right">H</th><th class="text-right">S</th><th class="text-right">I</th><th class="text-right">A</th><th class="text-right">Catatan</th><th class="text-right">Kehadiran</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td class="font-semibold">{{ $row['name'] }}@unless ($row['is_active'])<span class="badge badge-muted ml-1">Nonaktif</span>@endunless</td>
                                <td class="text-right">{{ $row['h'] }}</td>
                                <td class="text-right">{{ $row['s'] }}</td>
                                <td class="text-right">{{ $row['i'] }}</td>
                                <td class="text-right">{{ $row['a'] }}</td>
                                <td class="text-right text-muted">{{ $row['total'] }}</td>
                                <td class="text-right font-bold">{{ $pct($row['percent']) }}</td>
                                <td>@if ($row['risk'])<span class="badge badge-danger">Berisiko</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
