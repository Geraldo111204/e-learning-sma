@extends('layouts.app')

@section('title', 'Nilai Saya')
@section('subtitle', 'Nilai akhir dihitung dari komponen yang sudah dinilai.')

@section('content')
    @php $fmt = fn ($value) => $value === null ? '-' : number_format((float) $value, 2); @endphp

    @include('assessment.partials.period')

    <div class="space-y-4">
        @forelse ($subjects as $subject)
            @php $row = $subject['row']; @endphp
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ $subject['label'] }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        @unless ($row['complete'])
                            <span class="badge badge-warning">Belum lengkap</span>
                        @endunless
                        <span class="badge badge-muted">KKM {{ $subject['kkm'] }}</span>
                        @if ($row['predicate'])
                            <span class="badge {{ \App\Support\GradeCalculator::predicateBadge($row['predicate']) }}">Predikat {{ $row['predicate'] }}</span>
                        @endif
                        @if ($row['below_kkm'])
                            <span class="badge badge-danger">Di bawah KKM</span>
                        @endif
                        <span class="badge badge-primary text-sm">Nilai akhir {{ $fmt($row['final']) }}</span>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
                        <div class="rounded-xl bg-canvas p-4">
                            <div class="stat-label">{{ $name }} &middot; {{ $subject['weights'][$key] }}%</div>
                            <div class="mt-1 text-xl font-bold">{{ $fmt($row['scores'][$key]) }}</div>
                        </div>
                    @endforeach
                </div>
                @unless ($row['complete'])
                    <p class="hint">Nilai akhir sementara: masih ada komponen berbobot yang belum bernilai.</p>
                @endunless
                @if ($row['below_kkm'])
                    <p class="hint text-[#c92a2f]">Nilai akhirmu masih di bawah KKM {{ $subject['kkm'] }}. Bicarakan dengan gurumu bila perlu remedial.</p>
                @endif
                <p class="hint">Predikat: {{ \App\Support\GradeCalculator::legend($subject['kkm']) }}</p>
                @if ($row['tasks']->isNotEmpty() || $row['quizzes']->isNotEmpty())
                    <details class="mt-4 text-sm">
                        <summary class="cursor-pointer font-semibold text-brand">Rincian tugas dan quiz</summary>
                        <table class="table mt-2">
                            <tbody>
                                @foreach (['Tugas' => $row['tasks'], 'Quiz' => $row['quizzes']] as $kind => $items)
                                    @foreach ($items as $item)
                                        <tr>
                                            <td class="text-muted">{{ $kind }}</td>
                                            <td>
                                                {{ $item->title }}
                                                @if ($item->missing ?? false)
                                                    <span class="badge badge-danger ml-1">Tidak dikerjakan</span>
                                                @endif
                                            </td>
                                            <td class="text-right font-semibold">{{ $fmt($item->score) }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @endif
            </div>
        @empty
            <div class="card"><p class="empty">Belum ada nilai. Kamu belum terdaftar di kelas mana pun.</p></div>
        @endforelse
    </div>
@endsection
