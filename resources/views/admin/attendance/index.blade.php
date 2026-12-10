@extends('layouts.app')

@section('title', 'Presensi')
@section('subtitle', 'Pantau kehadiran semua kelas. Ambang: minimal '.$minPercent.'%, alpa maksimal '.$maxAlpha.'.')

@section('content')
    @php $pct = fn ($v) => $v === null ? '-' : number_format((float) $v, 1).'%'; @endphp

    <div class="card mb-5">
        <form method="GET" action="{{ route('admin.attendance.index') }}" class="flex flex-wrap items-end gap-2">
            <label class="label !mb-0">Tahun ajaran
                <select name="year_id" class="input mt-1.5 !w-36">
                    @foreach ($years as $y)
                        <option value="{{ $y->id }}" @selected((int) $f['year_id'] === (int) $y->id)>{{ $y->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label !mb-0">Semester
                <select name="semester" class="input mt-1.5 !w-28">
                    <option value="1" @selected((int) $f['semester'] === 1)>Ganjil</option>
                    <option value="2" @selected((int) $f['semester'] === 2)>Genap</option>
                </select>
            </label>
            <label class="label !mb-0">Kelas
                <select name="class_id" class="input mt-1.5 !w-32">
                    <option value="">Semua</option>
                    @foreach ($classes as $c)
                        <option value="{{ $c->id }}" @selected((int) $f['class_id'] === (int) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label !mb-0">Mapel
                <select name="subject_id" class="input mt-1.5 !w-40">
                    <option value="">Semua</option>
                    @foreach ($subjects as $s)
                        <option value="{{ $s->id }}" @selected((int) $f['subject_id'] === (int) $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label !mb-0">Siswa
                <input type="text" name="q" value="{{ $f['q'] }}" placeholder="Nama atau email" class="input mt-1.5 !w-40">
            </label>
            <label class="label !mb-0">Dari
                <input type="date" name="from" value="{{ $f['from'] }}" class="input mt-1.5 !w-40">
            </label>
            <label class="label !mb-0">Sampai
                <input type="date" name="to" value="{{ $f['to'] }}" class="input mt-1.5 !w-40">
            </label>
            <button type="submit" class="btn btn-soft">Terapkan</button>
            <a href="{{ route('admin.attendance.index') }}" class="btn btn-ghost">Reset</a>
            <a href="{{ route('admin.attendance.export', request()->query()) }}" class="btn btn-primary">Ekspor CSV</a>
            <a href="{{ route('admin.attendance.corrections') }}" class="btn btn-ghost">Riwayat koreksi</a>
        </form>
    </div>

    <div class="card mb-5">
        <div class="card-head">
            <div>
                <h3 class="card-title">Siswa berisiko</h3>
                <p class="hint">Kehadiran di bawah {{ $minPercent }}% atau alpa lebih dari {{ $maxAlpha }} kali, sesuai filter di atas.</p>
            </div>
            <span class="badge {{ $risk->isEmpty() ? 'badge-success' : 'badge-danger' }}">{{ $risk->count() }} siswa</span>
        </div>

        @forelse ($risk as $r)
            <div class="list-row">
                <div>
                    <div class="font-semibold">{{ $r['name'] }} <span class="text-muted">&middot; {{ $r['class'] }}</span></div>
                    <div class="text-[13px] text-muted">Kehadiran {{ $pct($r['percent']) }} &middot; Alpa {{ $r['a'] }} &middot; Sakit {{ $r['s'] }} &middot; Izin {{ $r['i'] }}</div>
                </div>
                @if ($yearActive)
                    <a href="{{ $r['warn_url'] }}" class="btn btn-soft btn-sm">Beri peringatan</a>
                @endif
            </div>
        @empty
            <p class="empty">Tidak ada siswa berisiko.</p>
        @endforelse
    </div>

    <div class="card mb-5">
        <h3 class="card-title mb-3">Rekap per kelas</h3>
        @if ($byClass->isEmpty())
            <p class="empty">Belum ada presensi tertutup pada filter ini.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kelas</th><th class="text-right">Siswa</th><th class="text-right">Catatan</th><th class="text-right">Kehadiran</th><th class="text-right">Berisiko</th></tr></thead>
                    <tbody>
                        @foreach ($byClass as $row)
                            <tr>
                                <td class="font-semibold">{{ $row['name'] }}</td>
                                <td class="text-right">{{ $row['students'] }}</td>
                                <td class="text-right text-muted">{{ $row['total'] }}</td>
                                <td class="text-right font-bold">{{ $pct($row['percent']) }}</td>
                                <td class="text-right">{{ $row['risk'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card mb-5">
        <h3 class="card-title mb-3">Rekap per siswa ({{ $students->total() }})</h3>
        @if ($students->isEmpty())
            <p class="empty">Belum ada data.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Siswa</th><th>Kelas</th><th class="text-right">H</th><th class="text-right">S</th><th class="text-right">I</th><th class="text-right">A</th><th class="text-right">Kehadiran</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($students as $row)
                            <tr>
                                <td class="font-semibold">{{ $row['name'] }}<div class="text-[12.5px] font-normal text-muted">{{ $row['email'] }}</div></td>
                                <td class="text-muted">{{ $row['class'] }}</td>
                                <td class="text-right">{{ $row['h'] }}</td>
                                <td class="text-right">{{ $row['s'] }}</td>
                                <td class="text-right">{{ $row['i'] }}</td>
                                <td class="text-right">{{ $row['a'] }}</td>
                                <td class="text-right font-bold">{{ $pct($row['percent']) }}</td>
                                <td>@if ($row['risk'])<span class="badge badge-danger">Berisiko</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $students->links() }}</div>
        @endif
    </div>

    <div class="card">
        <h3 class="card-title mb-3">Sesi presensi ({{ $sessions->total() }})</h3>
        @if ($sessions->isEmpty())
            <p class="empty">Belum ada sesi presensi pada filter ini.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Kelas</th><th>Mapel</th><th>Pertemuan</th><th>Status</th><th class="text-right">Catatan</th><th class="text-right">Aksi</th></tr></thead>
                    <tbody>
                        @foreach ($sessions as $s)
                            <tr>
                                <td class="whitespace-nowrap">{{ $s->meeting_date->format('d M Y') }}</td>
                                <td>{{ $s->teachingAssignment->classroom->name }}</td>
                                <td>{{ $s->teachingAssignment->subject->name }}</td>
                                <td>{{ $s->meeting_number }}</td>
                                <td>
                                    <span class="badge {{ $s->is_closed ? 'badge-success' : 'badge-warning' }}">{{ $s->is_closed ? 'Ditutup' : 'Terbuka' }}</span>
                                    @if ($s->corrected_count > 0)<span class="badge badge-warning ml-1">Dikoreksi admin</span>@endif
                                </td>
                                <td class="text-right text-muted">{{ $s->records_count }}</td>
                                <td class="text-right"><a href="{{ route('admin.attendance.show', $s) }}" class="btn btn-soft btn-sm">{{ $s->is_closed ? 'Lihat dan koreksi' : 'Lihat' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $sessions->links() }}</div>
        @endif
    </div>
@endsection
