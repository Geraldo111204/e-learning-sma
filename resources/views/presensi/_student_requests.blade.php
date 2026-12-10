@php
    $uid = auth()->id();
    $myRequests = \App\Models\AttendanceRequest::where('student_id', $uid)
        ->where(fn ($q) => $q->where('status', 'pending')->orWhere('decided_at', '>=', now()->subDays(7)))
        ->with('record.session.teachingAssignment.subject')->latest()->get();
    $openAlpa = \App\Models\AttendanceRecord::where('student_id', $uid)->where('status', 'A')
        ->whereDoesntHave('request')
        ->whereHas('session', fn ($q) => $q->whereNotNull('closed_at')->whereDate('meeting_date', '>=', now()->subDays((int) config('attendance.request_days', 7))->toDateString()))
        ->count();
@endphp
@if ($myRequests->isNotEmpty() || $openAlpa > 0)
    <div class="card mb-5">
        <div class="card-head">
            <h3 class="card-title">Pengajuan presensi</h3>
            <a href="{{ route('student.requests.index') }}" class="btn btn-soft btn-sm">Buka</a>
        </div>
        @if ($openAlpa > 0)
            <a href="{{ route('student.requests.index') }}" class="notice notice-warning block !mb-3">Kamu punya {{ $openAlpa }} catatan Alpa yang masih bisa diajukan koreksi.</a>
        @endif
        @foreach ($myRequests->take(4) as $item)
            <a href="{{ route('student.requests.index') }}" class="list-row">
                <span class="text-sm"><b>{{ $item->record->session->teachingAssignment->subject->name }}</b> &middot; pertemuan {{ $item->record->session->meeting_number }}<br><span class="text-muted">{{ \App\Models\AttendanceRequest::TYPES[$item->type] }}</span></span>
                <span class="badge {{ \App\Models\AttendanceRequest::BADGES[$item->status] }}">{{ \App\Models\AttendanceRequest::STATUS[$item->status] }}</span>
            </a>
        @endforeach
    </div>
@endif
