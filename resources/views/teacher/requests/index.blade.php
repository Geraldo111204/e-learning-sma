@extends('layouts.app')

@section('title', 'Validasi Presensi')
@section('subtitle', 'Pengajuan koreksi Alpa dari siswa. Setujui atau tolak.')

@section('content')
    @php $types = \App\Models\AttendanceRequest::TYPES; @endphp

    <div class="card mb-5">
        <div class="card-head">
            <h3 class="card-title">Menunggu validasi</h3>
            <span class="badge {{ $pending->isEmpty() ? 'badge-success' : 'badge-warning' }}">{{ $pending->count() }}</span>
        </div>

        @forelse ($pending as $item)
            @php $session = $item->record->session; $ta = $session->teachingAssignment; @endphp
            <div class="rounded-xl border border-line p-4 [&:not(:last-child)]:mb-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="text-sm">
                        <b>{{ $item->student->name }}</b>
                        <span class="text-muted">&middot; {{ $ta->subject->name }} {{ $ta->classroom->name }} &middot; Pertemuan {{ $session->meeting_number }}, {{ $session->meeting_date->locale('id')->translatedFormat('d M Y') }}</span>
                    </div>
                    <span class="flex gap-2"><span class="badge badge-danger">Alpa</span><span class="text-muted">&rarr;</span><span class="badge badge-primary">{{ $types[$item->type] }}</span></span>
                </div>
                <p class="mt-2 whitespace-pre-line text-sm">{{ $item->reason }}</p>
                @if ($item->attachment_path)
                    <a href="{{ route('teacher.requests.file', $item) }}" class="mt-1 inline-block text-[13px] text-brand underline">Lampiran: {{ $item->attachment_name }}</a>
                @else
                    <p class="mt-1 text-[13px] text-muted">Tanpa lampiran.</p>
                @endif

                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <form method="POST" action="{{ route('teacher.requests.approve', $item) }}" data-confirm="Setujui? Status {{ $item->student->name }} berubah menjadi {{ $types[$item->type] }}.">
                        @csrf
                        <button class="btn btn-primary btn-sm">Setujui</button>
                    </form>
                    <form method="POST" action="{{ route('teacher.requests.reject', $item) }}" class="flex items-center gap-2">
                        @csrf
                        <input name="note" class="input !w-56 !py-1.5" placeholder="Alasan penolakan" required aria-label="Alasan penolakan">
                        <button class="btn btn-danger btn-sm">Tolak</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="empty">Tidak ada pengajuan yang menunggu.</p>
        @endforelse
    </div>

    <div class="card">
        <div class="card-head"><h3 class="card-title">Riwayat keputusan</h3></div>
        @forelse ($history as $item)
            @php $session = $item->record->session; @endphp
            <div class="list-row">
                <div class="min-w-0 text-sm">
                    <b>{{ $item->student->name }}</b>
                    <span class="text-muted">&middot; {{ $session->teachingAssignment->subject->name }} &middot; Pertemuan {{ $session->meeting_number }} &middot; {{ $types[$item->type] }}</span>
                    @if ($item->decision_note)<div class="text-[13px] text-muted">{{ $item->decision_note }}</div>@endif
                </div>
                <span class="badge {{ \App\Models\AttendanceRequest::BADGES[$item->status] }}">{{ \App\Models\AttendanceRequest::STATUS[$item->status] }}</span>
            </div>
        @empty
            <p class="empty">Belum ada keputusan.</p>
        @endforelse
    </div>
@endsection
