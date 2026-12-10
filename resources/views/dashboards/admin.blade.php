@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @include('dashboards._hero', ['text' => $year
        ? 'Tahun ajaran '.$year->name.', semester '.\App\Support\Period::label($year->active_semester).'.'
        : 'Belum ada tahun ajaran aktif.'])

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Siswa aktif', $students, route('admin.users.index', ['role' => 'siswa'])],
            ['Guru aktif', $teachers, route('admin.users.index', ['role' => 'guru'])],
            ['Kelas tahun ini', $classes->count(), route('admin.classes.index')],
            ['Mata pelajaran', $subjects, route('admin.subjects.index')],
        ] as [$label, $value, $url])
            <a href="{{ $url }}" class="stat transition hover:border-brand">
                <div class="stat-label">{{ $label }}</div>
                <div class="stat-value">{{ $value }}</div>
            </a>
        @endforeach
    </div>

    @if ($year && $summary['total'] > 0)
        <div class="mt-5">
            @include('admin.partials.completeness')
        </div>
    @endif

    @php $done = collect($steps)->where(1, true)->count(); @endphp

    <div class="mt-5 grid gap-5 lg:grid-cols-5">
        <div class="card self-start lg:col-span-2">
            <div class="card-head">
                <h3 class="card-title">Persiapan tahun ajaran</h3>
                <span class="badge {{ $done === count($steps) ? 'badge-success' : 'badge-primary' }}">{{ $done }} / {{ count($steps) }}</span>
            </div>
            <ol class="space-y-1">
                @foreach ($steps as $i => [$label, $ok, $url])
                    <li>
                        <a href="{{ $url }}" class="flex items-center gap-3 rounded-lg px-2 py-2 text-sm hover:bg-canvas">
                            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full text-xs font-bold {{ $ok ? 'bg-[#e3f8ef] text-[#08704f]' : 'bg-brand-soft text-brand' }}">
                                @if ($ok)
                                    &check;
                                @else
                                    {{ $i + 1 }}
                                @endif
                            </span>
                            <span class="{{ $ok ? 'text-muted line-through' : 'font-semibold' }}">{{ $label }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>

        <div class="card lg:col-span-3">
            <div class="card-head">
                <h3 class="card-title">Kondisi kelas</h3>
                @if ($unplaced > 0)
                    <span class="badge badge-warning">{{ $unplaced }} siswa belum punya kelas</span>
                @endif
            </div>
            @if ($classes->isEmpty())
                <p class="empty">Belum ada kelas di tahun ajaran aktif.</p>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Kelas</th><th>Siswa</th><th>Guru ditugaskan</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($classes as $class)
                                <tr>
                                    <td class="font-semibold">{{ $class->name }}</td>
                                    <td>{!! $class->members_count ? e($class->members_count) : '<span class="badge badge-warning">Kosong</span>' !!}</td>
                                    <td>{!! $class->teaching_assignments_count ? e($class->teaching_assignments_count) : '<span class="badge badge-warning">Belum ada</span>' !!}</td>
                                    <td class="text-right whitespace-nowrap">
                                        <a href="{{ route('admin.classes.students.index', $class) }}" class="btn btn-ghost btn-sm">Siswa</a>
                                        <a href="{{ route('admin.teaching-assignments.index', ['class_id' => $class->id]) }}" class="btn btn-ghost btn-sm">Guru</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
