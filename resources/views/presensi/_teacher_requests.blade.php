@php
    $pendingRequests = \App\Models\AttendanceRequest::where('status', 'pending')
        ->whereHas('record.session.teachingAssignment', fn ($q) => $q->where('teacher_id', auth()->id()))
        ->with(['student', 'record.session.teachingAssignment.subject'])->oldest()->get();
@endphp
@if ($pendingRequests->isNotEmpty())
    <div class="card mb-5">
        <div class="card-head">
            <h3 class="card-title">Pengajuan presensi menunggu validasi</h3>
            <a href="{{ route('teacher.requests.index') }}" class="btn btn-primary btn-sm">Validasi ({{ $pendingRequests->count() }})</a>
        </div>
        @foreach ($pendingRequests->take(4) as $item)
            <a href="{{ route('teacher.requests.index') }}" class="list-row">
                <span class="text-sm"><b>{{ $item->student->name }}</b><br><span class="text-muted">{{ $item->record->session->teachingAssignment->subject->name }} &middot; pertemuan {{ $item->record->session->meeting_number }}</span></span>
                <span class="badge badge-warning">{{ \App\Models\AttendanceRequest::TYPES[$item->type] }}</span>
            </a>
        @endforeach
    </div>
@endif
