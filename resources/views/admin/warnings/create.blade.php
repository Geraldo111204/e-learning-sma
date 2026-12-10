@extends('layouts.app')

@section('title', 'Buat Peringatan')
@section('subtitle', 'Pilih kelas dulu, lalu siswa. Siswa akan menerima pemberitahuan.')

@section('content')
    <div class="max-w-2xl space-y-5">
        <a href="{{ route('admin.warnings.index') }}" class="btn btn-ghost btn-sm">&larr; Daftar peringatan</a>

        @if (! $year)
            <div class="card"><p class="empty">Belum ada tahun ajaran aktif.</p></div>
        @else
            <form method="GET" action="{{ route('admin.warnings.create') }}" class="card">
                <h2 class="card-title mb-3">1. Pilih kelas ({{ $year->name }})</h2>
                <input type="hidden" name="category" value="{{ $prefill['category'] }}">
                <input type="hidden" name="level" value="{{ $prefill['level'] }}">
                <input type="hidden" name="message" value="{{ $prefill['message'] }}">
                <select name="class_id" class="input" onchange="this.form.submit()">
                    <option value="">Pilih kelas</option>
                    @foreach ($classes as $item)
                        <option value="{{ $item->id }}" @selected($class && $class->id === $item->id)>{{ $item->name }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="btn btn-soft mt-3">Tampilkan siswa</button></noscript>
            </form>

            @if ($class)
                <form method="POST" action="{{ route('admin.warnings.store') }}" class="card space-y-4">
                    @csrf
                    <input type="hidden" name="class_id" value="{{ $class->id }}">
                    <h2 class="card-title">2. Isi peringatan untuk kelas {{ $class->name }}</h2>

                    <div>
                        <label class="label">Siswa</label>
                        <select name="student_id" class="input" required>
                            <option value="">Pilih siswa</option>
                            @foreach ($students as $student)
                                <option value="{{ $student->id }}" @selected($prefill['student_id'] === (int) $student->id)>{{ $student->name }} ({{ $student->email }})</option>
                            @endforeach
                        </select>
                        @if ($students->isEmpty())
                            <p class="hint">Tidak ada siswa aktif di kelas ini.</p>
                        @endif
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label">Kategori</label>
                            <select name="category" class="input" required>
                                @foreach (\App\Models\StudentWarning::CATEGORIES as $key => $name)
                                    <option value="{{ $key }}" @selected($prefill['category'] === $key)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label">Tingkat</label>
                            <select name="level" class="input" required>
                                @foreach (\App\Models\StudentWarning::LEVELS as $key => $name)
                                    <option value="{{ $key }}" @selected($prefill['level'] === $key)>{{ $key }} - {{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="label">Isi peringatan</label>
                        <textarea name="message" rows="5" maxlength="2000" class="input" required>{{ $prefill['message'] }}</textarea>
                        <p class="hint">Tulis jelas apa masalahnya dan apa yang diharapkan dari siswa. Peringatan tidak bisa dihapus, hanya dicabut dengan alasan.</p>
                    </div>

                    <button type="submit" class="btn btn-primary">Kirim Peringatan</button>
                </form>
            @endif
        @endif
    </div>
@endsection
