@extends('layouts.app')

@section('title', 'Absensi Pertemuan '.$session->meeting_number)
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
        <div class="notice notice-warning">Absensi sudah ditutup. Perubahan hanya bisa dilakukan admin lewat koreksi bercatatan audit.</div>
    @endif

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
                <span class="hint !mt-0">H hadir &middot; S sakit &middot; I izin &middot; A alpa</span>
            </div>

            <div class="table-wrap mt-3">
                <table class="table">
                    <thead><tr><th class="w-10">No</th><th>Nama siswa</th><th>Kehadiran</th><th>Catatan</th></tr></thead>
                    <tbody>
                        @forelse ($members as $i => $member)
                            @php $current = old('status.'.$member->id, $records->get($member->id)?->status ?? 'H'); @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td class="font-semibold">
                                    {{ $member->name }}
                                    @unless ($member->is_active)<span class="badge badge-muted ml-1">Nonaktif</span>@endunless
                                </td>
                                @if ($member->is_active)
                                    <td>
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
                                    <td colspan="2" class="text-muted">Tidak diabsen (akun nonaktif).</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn btn-primary mt-4">Simpan Absensi</button>
        </form>

        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('teacher.attendance.close', $session) }}" data-confirm="Tutup absensi pertemuan ini? Setelah ditutup, hanya admin yang bisa mengoreksi.">
                @csrf
                <button type="submit" class="btn btn-soft">Tutup Absensi</button>
            </form>
            <form method="POST" action="{{ route('teacher.attendance.destroy', $session) }}" data-confirm="Hapus sesi absensi ini beserta isinya?">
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
