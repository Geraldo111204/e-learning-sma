@extends('layouts.app')

@section('title', 'Pengajuan Presensi')
@section('subtitle', 'Ajukan koreksi bila Alpa tidak sesuai. Guru yang memvalidasi.')

@section('content')
    @php $types = \App\Models\AttendanceRequest::TYPES; @endphp

    <div class="card mb-5">
        <div class="card-head">
            <h3 class="card-title">Alpa yang bisa diajukan</h3>
            <span class="badge badge-primary">{{ $eligible->count() }}</span>
        </div>
        <p class="mb-3 text-sm text-muted">Batas pengajuan {{ $days }} hari setelah pertemuan. Sakit wajib melampirkan bukti. Tiap catatan hanya bisa diajukan satu kali.</p>

        @forelse ($eligible as $row)
            <details class="rounded-xl border border-line p-4 [&:not(:last-child)]:mb-3" @if ($errors->any() && (int) old('record') === (int) $row->id) open @endif>
                <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2">
                    <span class="text-sm">
                        <b>{{ $labels[$row->ta_id] ?? '-' }}</b>
                        <span class="text-muted">&middot; Pertemuan {{ $row->meeting_number }} &middot; {{ \Illuminate\Support\Carbon::parse($row->meeting_date)->locale('id')->translatedFormat('d M Y') }}@if ($row->topic) &middot; {{ $row->topic }}@endif</span>
                    </span>
                    <span class="flex items-center gap-2"><span class="badge badge-danger">Alpa</span><span class="btn btn-soft btn-sm">Ajukan koreksi</span></span>
                </summary>

                <form method="POST" action="{{ route('student.requests.store', $row->id) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="record" value="{{ $row->id }}">
                    <div class="flex flex-wrap gap-4 text-sm">
                        @foreach ($types as $code => $name)
                            <label class="inline-flex cursor-pointer items-center gap-1.5">
                                <input type="radio" name="type" value="{{ $code }}" class="accent-brand" @checked(old('record') == $row->id ? old('type') === $code : $loop->first)> {{ $name }}
                            </label>
                        @endforeach
                    </div>
                    <label class="label">Alasan
                        <textarea name="reason" rows="3" maxlength="1000" class="input mt-1.5" placeholder="Jelaskan alasanmu...">{{ old('record') == $row->id ? old('reason') : '' }}</textarea>
                    </label>
                    <label class="label">Lampiran (JPG, PNG, atau PDF, maks. 2 MB) <span class="text-muted">wajib untuk Sakit</span>
                        <input type="file" name="file" accept=".jpg,.jpeg,.png,.pdf" class="input mt-1.5">
                    </label>
                    @if (old('record') == $row->id)
                        @foreach (['type', 'reason', 'file'] as $f)
                            @error($f)<p class="error">{{ $message }}</p>@enderror
                        @endforeach
                    @endif
                    <button class="btn btn-primary">Kirim pengajuan</button>
                </form>
            </details>
        @empty
            <p class="empty">Tidak ada Alpa yang perlu diajukan.</p>
        @endforelse
    </div>

    <div class="card">
        <div class="card-head"><h3 class="card-title">Riwayat pengajuan</h3></div>
        @forelse ($requests as $item)
            @php $session = $item->record->session; @endphp
            <div class="list-row">
                <div class="min-w-0 text-sm">
                    <b>{{ $labels[$session->teaching_assignment_id] ?? '-' }}</b>
                    <span class="text-muted">&middot; Pertemuan {{ $session->meeting_number }} &middot; {{ $session->meeting_date->locale('id')->translatedFormat('d M Y') }}</span>
                    <div class="text-muted">{{ $types[$item->type] }}: {{ \Illuminate\Support\Str::limit($item->reason, 90) }}</div>
                    @if ($item->decision_note)<div class="text-[13px]">Catatan guru: {{ $item->decision_note }}</div>@endif
                    @if ($item->attachment_path)<a href="{{ route('student.requests.file', $item) }}" class="text-[13px] text-brand underline">Lampiran: {{ $item->attachment_name }}</a>@endif
                </div>
                <span class="badge {{ \App\Models\AttendanceRequest::BADGES[$item->status] }}">{{ \App\Models\AttendanceRequest::STATUS[$item->status] }}</span>
            </div>
        @empty
            <p class="empty">Belum ada pengajuan.</p>
        @endforelse
    </div>
@endsection
