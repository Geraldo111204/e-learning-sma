@extends('layouts.app')

@section('title', 'Presensi Pertemuan '.$session->meeting_number)
@section('subtitle', $ta->subject->name.' | '.$ta->classroom->name.' | '.$session->meeting_date->format('d M Y'))

@section('content')
    @php
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('admin.attendance.index') }}" class="btn btn-ghost btn-sm">&larr; Daftar presensi</a>
        <div class="flex items-center gap-2">
            <span class="text-sm text-muted">Guru: {{ $ta->teacher->name }}</span>
            <span class="badge {{ $session->is_closed ? 'badge-success' : 'badge-warning' }}">{{ $session->is_closed ? 'Ditutup' : 'Terbuka' }}</span>
        </div>
    </div>

    @unless ($session->is_closed)
        <div class="notice notice-warning">Sesi ini masih terbuka dan diisi oleh guru. Koreksi admin hanya untuk sesi yang sudah ditutup.</div>
    @endunless

    <div class="grid gap-5 lg:grid-cols-5">
        <div class="card self-start lg:col-span-3">
            <h3 class="card-title mb-3">Kehadiran siswa</h3>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nama siswa</th><th>Status</th><th>Catatan</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($members as $member)
                            @php $record = $records->get($member->id); @endphp
                            <tr>
                                <td class="font-semibold">{{ $member->name }}</td>
                                <td>
                                    @if ($record)
                                        <span class="badge {{ $badges[$record->status] ?? 'badge-muted' }}">{{ $statuses[$record->status] ?? $record->status }}</span>
                                        @if ($record->corrections_count > 0)<span class="badge badge-warning ml-1">Dikoreksi admin</span>@endif
                                    @else
                                        <span class="text-muted">Belum tercatat</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ $record?->note }}</td>
                                <td class="text-right">
                                    @if ($session->is_closed)
                                        <a href="{{ route('admin.attendance.show', [$session, 'student' => $member->id]) }}#koreksi" class="btn btn-ghost btn-sm">Koreksi</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($session->is_closed)
            <form id="koreksi" method="POST" action="{{ route('admin.attendance.correct', $session) }}" class="card space-y-4 self-start lg:col-span-2"
                  data-confirm="Simpan koreksi ini? Koreksi tercatat permanen di riwayat audit.">
                @csrf
                <h3 class="card-title">Koreksi presensi</h3>
                <p class="hint !mt-0">Persetujuan dilakukan di luar sistem. Catat siapa yang menyetujui dan nomor atau tanggal berita acaranya.</p>

                <div>
                    <label class="label">Siswa</label>
                    <select name="student_id" class="input" required>
                        <option value="">Pilih siswa</option>
                        @foreach ($members as $member)
                            @php $record = $records->get($member->id); @endphp
                            <option value="{{ $member->id }}" @selected((int) old('student_id', $selected) === (int) $member->id)>{{ $member->name }} ({{ $record ? ($statuses[$record->status] ?? $record->status) : 'belum tercatat' }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label">Status baru</label>
                    <select name="new_status" class="input" required>
                        @foreach ($statuses as $code => $name)
                            <option value="{{ $code }}" @selected(old('new_status') === $code)>{{ $code }} - {{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label">Catatan (opsional)</label>
                    <input type="text" name="note" maxlength="255" value="{{ old('note') }}" class="input">
                </div>
                <div>
                    <label class="label">Alasan koreksi</label>
                    <textarea name="reason" rows="3" maxlength="1000" class="input" required>{{ old('reason') }}</textarea>
                </div>
                <div>
                    <label class="label">Nama penyetuju</label>
                    <input type="text" name="approved_by_name" maxlength="150" value="{{ old('approved_by_name') }}" class="input" required>
                </div>
                <div>
                    <label class="label">Referensi persetujuan offline</label>
                    <input type="text" name="approval_reference" maxlength="255" value="{{ old('approval_reference') }}" class="input" placeholder="Nomor atau tanggal berita acara" required>
                </div>
                <button type="submit" class="btn btn-primary w-full">Simpan Koreksi</button>
            </form>
        @endif
    </div>

    <div class="card mt-5">
        <h3 class="card-title mb-3">Riwayat koreksi sesi ini</h3>
        @forelse ($corrections as $c)
            <div class="list-row items-start">
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">
                        {{ $c->student->name }}:
                        <span class="badge {{ $badges[$c->old_status] ?? 'badge-muted' }}">{{ $c->old_status ? ($statuses[$c->old_status] ?? $c->old_status) : 'Belum tercatat' }}</span>
                        &rarr;
                        <span class="badge {{ $badges[$c->new_status] ?? 'badge-muted' }}">{{ $statuses[$c->new_status] ?? $c->new_status }}</span>
                    </div>
                    <p class="mt-1 text-sm">{{ $c->reason }}</p>
                    <p class="mt-1 text-[12.5px] text-muted">Disetujui {{ $c->approved_by_name }} &middot; {{ $c->approval_reference }} &middot; dicatat {{ $c->corrector?->name ?? '-' }} &middot; {{ $c->created_at->format('d M Y H:i') }}</p>
                </div>
            </div>
        @empty
            <p class="empty">Belum ada koreksi pada sesi ini.</p>
        @endforelse
    </div>
@endsection
