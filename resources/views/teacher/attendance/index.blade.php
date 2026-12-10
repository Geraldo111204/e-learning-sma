@extends('layouts.app')

@section('title', 'Presensi')
@section('subtitle', 'Catat kehadiran per pertemuan. Setelah ditutup, hanya admin yang bisa mengoreksi.')

@section('content')
    @include('assessment.partials.period')

    @if (! $selected)
        <div class="card"><p class="empty">Kamu belum punya penugasan mengajar.</p></div>
    @else
        <div class="mb-4 flex gap-1 overflow-x-auto">
            @foreach ($labels as $id => $label)
                <a href="{{ route('teacher.attendance.index', ['period' => $period, 'ta' => $id]) }}" class="tab {{ $id === $selected ? 'tab-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <div class="grid gap-5 lg:grid-cols-5">
            @if ($running)
                <form method="POST" action="{{ route('teacher.attendance.store') }}" class="card space-y-4 self-start lg:col-span-2">
                    @csrf
                    <input type="hidden" name="teaching_assignment_id" value="{{ $selected }}">
                    <h2 class="card-title">Sesi baru</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="label">Pertemuan<input type="number" name="meeting_number" min="1" max="60" value="{{ old('meeting_number', $next) }}" class="input mt-1.5" required></label>
                        <label class="label">Tanggal<input type="date" name="meeting_date" value="{{ old('meeting_date', now()->format('Y-m-d')) }}" class="input mt-1.5" required></label>
                    </div>
                    <label class="label">Cara presensi
                        <select name="mode" class="input mt-1.5">
                            @foreach (\App\Models\AttendanceSession::MODES as $key => $name)
                                <option value="{{ $key }}" @selected(old('mode', 'offline') === $key)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="label">Topik (opsional)<input type="text" name="topic" maxlength="255" value="{{ old('topic') }}" class="input mt-1.5"></label>
                    <button type="submit" class="btn btn-primary w-full">Buat Sesi dan Isi Presensi</button>
                </form>
            @endif

            <div class="card {{ $running ? 'lg:col-span-3' : 'lg:col-span-5' }}">
                <div class="card-head">
                    <h3 class="card-title">Pertemuan ({{ $sessions->count() }})</h3>
                    <a href="{{ route('teacher.attendance.recap', ['period' => $period, 'ta' => $selected]) }}" class="btn btn-soft btn-sm">Rekap kehadiran</a>
                </div>

                @forelse ($sessions as $s)
                    <div class="list-row">
                        <div>
                            <div class="font-bold">
                                Pertemuan {{ $s->meeting_number }}
                                <span class="badge {{ $s->is_closed ? 'badge-success' : 'badge-warning' }} ml-1">{{ $s->is_closed ? 'Ditutup' : 'Terbuka' }}</span>
                                <span class="badge badge-muted ml-1">{{ ['offline' => 'Tatap muka', 'online' => 'Jarak jauh', 'manual' => 'Manual'][$s->mode] ?? $s->mode }}</span>
                                @if ($s->is_open_for_students)<span class="badge badge-primary ml-1">Siswa bisa presensi</span>@endif
                            </div>
                            <div class="text-[13px] text-muted">{{ $s->meeting_date->format('d M Y') }}@if ($s->topic) &middot; {{ $s->topic }}@endif</div>
                            <div class="text-[13px] text-muted">Hadir {{ $s->h_count }} &middot; Sakit {{ $s->s_count }} &middot; Izin {{ $s->i_count }} &middot; Alpa {{ $s->a_count }}</div>
                        </div>
                        <a href="{{ route('teacher.attendance.show', $s) }}" class="btn btn-soft btn-sm">{{ ($s->is_closed || ! $running) ? 'Lihat' : 'Isi presensi' }}</a>
                    </div>
                @empty
                    <p class="empty">Belum ada sesi presensi untuk mapel ini.</p>
                @endforelse
            </div>
        </div>
    @endif
@endsection
