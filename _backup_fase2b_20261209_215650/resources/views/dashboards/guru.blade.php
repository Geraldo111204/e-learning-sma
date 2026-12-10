@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @include('dashboards._hero', ['text' => $year
        ? 'Tahun ajaran '.$year->name.', semester '.\App\Support\Period::label($year->active_semester).'.'
        : 'Belum ada tahun ajaran aktif.'])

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

    <div class="mt-5 grid gap-5 lg:grid-cols-5">
        <div class="card self-start lg:col-span-3">
            <div class="card-head"><h3 class="card-title">Kelas yang kamu ajar</h3></div>
            @forelse ($assignments as $ta)
                <div class="list-row">
                    <div>
                        <a href="{{ route('guru.classes.show', $ta->class_id) }}" class="font-semibold hover:text-brand">{{ $ta->subject->name }} · {{ $ta->classroom->name }}</a>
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
