@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @include('dashboards._hero', ['text' => $classroom
        ? 'Kelas '.$classroom->name.', tahun ajaran '.$classroom->academicYear->name.', semester '.\App\Support\Period::label($classroom->academicYear->active_semester).'.'
        : 'Kamu tidak terdaftar di kelas pada tahun ajaran aktif.'])

    @include('student.warnings._banner', ['warnings' => $warnings])

    @if (! $classroom)
        <div class="card">
            <p class="empty">Hubungi admin bila seharusnya kamu punya kelas. Nilai dari tahun sebelumnya tetap bisa dilihat di menu Nilai Saya.</p>
        </div>
    @else
        <div class="grid gap-5 lg:grid-cols-2">
            <div class="card self-start">
                <div class="card-head"><h3 class="card-title">Tugas yang belum dikumpulkan</h3><span class="badge badge-primary">{{ $tasks->count() }}</span></div>
                @forelse ($tasks as $task)
                    <a href="{{ route('student.assignments.show', $task) }}" class="list-row">
                        <span class="text-sm"><b>{{ $task->title }}</b><br><span class="text-muted">{{ $subjectNames[$task->teaching_assignment_id] }}</span></span>
                        <span class="badge {{ $task->deadline_at->diffInHours(now(), true) < 48 ? 'badge-danger' : 'badge-warning' }}">{{ $task->deadline_at->locale('id')->translatedFormat('d M, H:i') }}</span>
                    </a>
                @empty
                    <p class="empty">Tidak ada tugas yang menunggu.</p>
                @endforelse
            </div>

            <div class="card self-start">
                <div class="card-head"><h3 class="card-title">Quiz</h3><span class="badge badge-primary">{{ $quizzes->count() }}</span></div>
                @forelse ($quizzes as $quiz)
                    <a href="{{ route('student.quizzes.index') }}" class="list-row">
                        <span class="text-sm"><b>{{ $quiz->title }}</b><br><span class="text-muted">{{ $subjectNames[$quiz->teaching_assignment_id] }} &middot; {{ $quiz->duration_minutes }} menit</span></span>
                        @if ($quiz->start_at->isFuture())
                            <span class="badge badge-muted">Dibuka {{ $quiz->start_at->locale('id')->translatedFormat('d M, H:i') }}</span>
                        @else
                            <span class="badge badge-success">Sedang dibuka</span>
                        @endif
                    </a>
                @empty
                    <p class="empty">Tidak ada quiz yang menunggu.</p>
                @endforelse
            </div>
        </div>

        <div class="card mt-5">
            <div class="card-head"><h3 class="card-title">Mata pelajaran</h3><a href="{{ route('materials.index') }}" class="btn btn-soft btn-sm">Buka materi</a></div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($assignments as $ta)
                    <div class="rounded-xl border border-line p-4">
                        <span class="badge badge-primary">{{ $ta->subject->code }}</span>
                        <div class="mt-2 font-semibold">{{ $ta->subject->name }}</div>
                        <div class="text-[13px] text-muted">{{ $ta->teacher->name }}</div>
                    </div>
                @empty
                    <p class="empty sm:col-span-2 xl:col-span-3">Belum ada mata pelajaran.</p>
                @endforelse
            </div>
        </div>
    @endif
@endsection
