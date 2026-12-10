@extends('layouts.app')

@section('title', 'Presensi Pertemuan '.$session->meeting_number)
@section('subtitle', $label)

@section('content')
    @php
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('teacher.attendance.index', ['ta' => $session->teaching_assignment_id]) }}" class="btn btn-ghost btn-sm">&larr; Daftar pertemuan</a>
        <span class="badge {{ $session->is_closed ? 'badge-success' : 'badge-warning' }}">{{ $session->is_closed ? 'Ditutup '.$session->closed_at->format('d M Y H:i') : 'Terbuka' }}</span>
    </div>

    @if ($session->is_closed)
        <div class="notice notice-warning">Presensi sudah ditutup. Perubahan hanya bisa dilakukan admin lewat koreksi bercatatan audit.</div>
    @endif

    @php $self = $session->opened_at !== null; @endphp

    <div class="card mb-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="text-sm">
                <b>{{ $session->mode === 'offline' ? 'Tatap muka' : 'Jarak jauh' }}</b>
                <span class="text-muted">
                    @if ($session->mode === 'offline') &middot; siswa harus berada dalam radius {{ config('attendance.radius_m') }} m dari sekolah
                    @else &middot; siswa bisa presensi dari mana saja @endif
                </span>
                <div class="mt-1 text-muted">
                    @if ($session->is_closed) Sesi sudah ditutup.
                    @elseif ($self) Presensi <b class="text-ink">dibuka</b> sejak {{ $session->opened_at->format('H:i') }}. {{ $records->where('source', 'siswa')->count() }} dari {{ $members->where('is_active', true)->count() }} siswa sudah presensi.
                    @else Presensi belum dibuka untuk siswa. @endif
                </div>
            </div>
            @if ($editable)
                @if ($self)
                    <form method="POST" action="{{ route('teacher.attendance.unopen', $session) }}">@csrf<button class="btn btn-soft btn-sm">Hentikan akses siswa</button></form>
                @else
                    <form method="POST" action="{{ route('teacher.attendance.open', $session) }}">@csrf<button class="btn btn-primary btn-sm">Buka Presensi untuk Siswa</button></form>
                @endif
            @endif
        </div>
    </div>

    @if ($editable)
        <form method="POST" action="{{ route('teacher.attendance.save', $session) }}" class="card">
            @csrf
            @method('PUT')

            <div class="grid gap-4 sm:grid-cols-3">
                <label class="label">Tanggal<input type="date" name="meeting_date" value="{{ old('meeting_date', $session->meeting_date->format('Y-m-d')) }}" class="input mt-1.5" required></label>
                <label class="label sm:col-span-2">Topik<input type="text" name="topic" maxlength="255" value="{{ old('topic', $session->topic) }}" class="input mt-1.5"></label>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <button type="button" id="all-present" class="btn btn-soft btn-sm">Semua hadir</button>
                <span class="hint !mt-0">H hadir &middot; S sakit &middot; I izin &middot; A alpa @if ($self) &middot; yang belum presensi baru dicatat Alpa saat sesi ditutup @endif</span>
            </div>

            <div class="table-wrap mt-3">
                <table class="table">
                    <thead><tr><th class="w-10">No</th><th>Nama siswa</th><th>Kehadiran</th><th>Catatan</th></tr></thead>
                    <tbody>
                        @forelse ($members as $i => $member)
                            @php
                                $rec = $records->get($member->id);
                                $current = old('status.'.$member->id, $rec?->status ?? ($self ? 'A' : 'H'));
                            @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td class="font-semibold">
                                    {{ $member->name }}
                                    @unless ($member->is_active)<span class="badge badge-muted ml-1">Nonaktif</span>@endunless
                                    @if ($rec?->source === 'siswa')<span class="badge badge-success ml-1">Presensi {{ $rec->checked_at?->format('H:i') }}@if ($rec->distance_m !== null) &middot; {{ $rec->distance_m }} m @endif</span>
                                    @elseif ($self && ! $rec)<span class="badge badge-muted ml-1">Belum presensi</span>@endif
                                </td>
                                @if ($member->is_active)
                                    <td>
                                        <input type="hidden" name="seen[{{ $member->id }}]" value="{{ $rec?->status }}">
                                        <div class="flex flex-wrap gap-3">
                                            @foreach ($statuses as $code => $name)
                                                <label class="inline-flex items-center gap-1.5 text-sm">
                                                    <input type="radio" name="status[{{ $member->id }}]" value="{{ $code }}" class="h-4 w-4 accent-brand" @checked($current === $code)>
                                                    {{ $code }}
                                                </label>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td><input type="text" name="note[{{ $member->id }}]" maxlength="255" value="{{ old('note.'.$member->id, $records->get($member->id)?->note) }}" class="input !py-1.5" aria-label="Catatan {{ $member->name }}"></td>
                                @else
                                    <td colspan="2" class="text-muted">Tidak ikut presensi (akun nonaktif).</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn btn-primary mt-4">Simpan Presensi</button>
        </form>

        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('teacher.attendance.close', $session) }}" data-confirm="Tutup presensi pertemuan ini? Setelah ditutup, hanya admin yang bisa mengoreksi.">
                @csrf
                <button type="submit" class="btn btn-soft">Tutup Presensi</button>
            </form>
            <form method="POST" action="{{ route('teacher.attendance.destroy', $session) }}" data-confirm="Hapus sesi presensi ini beserta isinya?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Hapus Sesi</button>
            </form>
        </div>

        <script>
            document.getElementById('all-present').addEventListener('click', function () {
                document.querySelectorAll('input[type=radio][value=H]').forEach(function (r) { r.checked = true; });
            });
        </script>
    @else
        <div class="card">
            <p class="mb-3 text-sm text-muted">{{ $session->meeting_date->format('d M Y') }}@if ($session->topic) &middot; {{ $session->topic }}@endif</p>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th class="w-10">No</th><th>Nama siswa</th><th>Kehadiran</th><th>Catatan</th></tr></thead>
                    <tbody>
                        @forelse ($members as $i => $member)
                            @php $record = $records->get($member->id); @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td class="font-semibold">{{ $member->name }}</td>
                                <td>
                                    @if ($record)
                                        <span class="badge {{ $badges[$record->status] ?? 'badge-muted' }}">{{ $statuses[$record->status] ?? $record->status }}</span>
                                        @if ($record->corrections_count > 0)
                                            <span class="badge badge-warning ml-1">Dikoreksi admin</span>
                                        @endif
                                    @else
                                        <span class="text-muted">Belum tercatat</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ $record?->note }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
