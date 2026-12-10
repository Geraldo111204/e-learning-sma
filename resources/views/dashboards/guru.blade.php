@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @include('presensi._teacher_requests')
    @include('dashboards._hero', ['text' => $year
        ? 'Tahun ajaran '.$year->name.', semester '.\App\Support\Period::label($year->active_semester).'.'
        : 'Belum ada tahun ajaran aktif.'])

    @foreach ($reminders as $reminder)
        <div class="notice notice-warning" role="alert">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="font-bold">{{ $reminder->title }}</div>
                    @if ($reminder->body)
                        <p class="mt-1 whitespace-pre-line font-normal">{{ $reminder->body }}</p>
                    @endif
                    <p class="mt-1 text-[12.5px] font-normal">
                        Dari {{ $reminder->sender?->name ?? 'Sistem' }} &middot; {{ $reminder->created_at->format('d M Y H:i') }}
                        &middot; Rincian dan tautan ada di checklist di bawah.
                    </p>
                </div>
                <form method="POST" action="{{ route('notices.read', $reminder) }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm">Tandai dibaca</button>
                </form>
            </div>
        </div>
    @endforeach

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Mapel diajar', $assignments->count()],
            ['Total siswa', $studentCount],
            ['Tugas perlu dinilai', $toGrade->count()],
            ['Essay perlu dinilai', $essays->count()],
        ] as [$label, $value])
            <div class="stat"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div></div>
        @endforeach
    </div>

    @if ($checklist->isNotEmpty())
        @php $belum = $checklist->where('complete', false)->count(); @endphp
        <div class="card mt-5">
            <div class="card-head">
                <h3 class="card-title">Kelengkapan nilai kelasmu</h3>
                <span class="badge {{ $belum === 0 ? 'badge-success' : 'badge-warning' }}">{{ $checklist->count() - $belum }} dari {{ $checklist->count() }} lengkap</span>
            </div>
            @if ($belum === 0)
                <p class="empty">Semua nilai sudah lengkap. Terima kasih.</p>
            @else
                <div class="space-y-3">
                    @foreach ($checklist as $item)
                        <div class="rounded-xl border border-line p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="font-semibold">{{ $item['subject_name'] }} &middot; {{ $item['class_name'] }}</div>
                                @if ($item['complete'])
                                    <span class="badge badge-success">Lengkap</span>
                                @else
                                    <span class="badge badge-warning">{{ $item['percent'] }}%</span>
                                @endif
                            </div>
                            @unless ($item['complete'])
                                <ul class="mt-2 space-y-1 text-sm">
                                    @foreach ($item['issues'] as $issue)
                                        <li><a href="{{ $issue['url'] }}" class="font-semibold text-brand hover:underline">{{ $issue['label'] }}</a></li>
                                    @endforeach
                                </ul>
                            @endunless
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <div class="mt-5 grid gap-5 lg:grid-cols-5">
        <div class="card self-start lg:col-span-3">
            <div class="card-head"><h3 class="card-title">Kelas yang kamu ajar</h3></div>
            @forelse ($assignments as $ta)
                <div class="list-row">
                    <div>
                        <a href="{{ route('guru.classes.show', $ta->class_id) }}" class="font-semibold hover:text-brand">{{ $ta->subject->name }} &middot; {{ $ta->classroom->name }}</a>
                        <div class="text-[13px] text-muted">{{ $ta->classroom->students_count }} siswa</div>
                    </div>
                    <a href="{{ route('guru.classes.show', $ta->class_id) }}" class="btn btn-soft btn-sm">Buka kelas</a>
                </div>
            @empty
                <p class="empty">Kamu belum punya penugasan di semester ini. Hubungi admin.</p>
            @endforelse
        </div>

        <div class="card self-start lg:col-span-2">
            <div class="card-head"><h3 class="card-title">Perlu kamu kerjakan</h3></div>
            @foreach ($toGrade->take(5) as $submission)
                <a href="{{ route('teacher.assignments.show', $submission->assignment_id) }}" class="list-row">
                    <span class="text-sm"><b>{{ $submission->student->name }}</b><br><span class="text-muted">{{ $submission->assignment->title }}</span></span>
                    <span class="badge badge-warning">Nilai tugas</span>
                </a>
            @endforeach
            @foreach ($essays->take(5) as $essay)
                <a href="{{ route('teacher.quizzes.review', [$essay->quiz_id, $essay->id]) }}" class="list-row">
                    <span class="text-sm"><b>{{ $essay->name }}</b><br><span class="text-muted">{{ $essay->title }}</span></span>
                    <span class="badge badge-warning">Nilai essay</span>
                </a>
            @endforeach
            @foreach ($drafts as $draft)
                <a href="{{ route('teacher.quizzes.edit', $draft) }}" class="list-row">
                    <span class="text-sm font-semibold">{{ $draft->title }}</span>
                    <span class="badge badge-muted">Quiz draf</span>
                </a>
            @endforeach
            @if ($toGrade->isEmpty() && $essays->isEmpty() && $drafts->isEmpty())
                <p class="empty">Semua sudah beres.</p>
            @endif
        </div>
    </div>
@endsection
