@extends('layouts.app')

@section('title', 'Bobot Nilai')
@section('subtitle', 'Atur porsi tiap komponen. Totalnya harus 100%.')

@section('content')
    <div class="grid gap-4 xl:grid-cols-2">
        @forelse ($labels as $id => $label)
            @php
                $saved = $weights->get($id);
                $current = \App\Support\GradeCalculator::weights($saved);
            @endphp
            <form method="POST" action="{{ route('teacher.weights.update', $id) }}" class="card weight-form">
                @csrf
                @method('PUT')
                <div class="card-head">
                    <h2 class="card-title">{{ $label }}</h2>
                    @unless ($saved)
                        <span class="badge badge-muted">Belum disimpan</span>
                    @endunless
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
                        <label class="label">{{ $name }} (%)
                            <input type="number" name="{{ $key }}_weight" min="0" max="100" value="{{ $current[$key] }}" class="input mt-1.5" required>
                        </label>
                    @endforeach
                </div>

                <div class="mt-4">
                    <input type="hidden" name="count_missing_as_zero" value="0">
                    <label class="inline-flex items-start gap-2 text-sm">
                        <input type="checkbox" name="count_missing_as_zero" value="1" class="mt-0.5 h-4 w-4 accent-brand" @checked($saved?->count_missing_as_zero)>
                        <span>Hitung <b>0</b> untuk tugas yang lewat batas tanpa pengumpulan dan quiz yang sudah ditutup tanpa dikerjakan.</span>
                    </label>
                    <p class="hint">Bila tidak dicentang, tugas dan quiz yang tidak dikerjakan diabaikan dari rata-rata.</p>
                </div>

                <div class="mt-4 flex items-center justify-between">
                    <span class="text-sm">Total <b class="total"></b>%</span>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                </div>
            </form>
        @empty
            <div class="card"><p class="empty">Kamu belum punya penugasan mengajar.</p></div>
        @endforelse
    </div>

    <script>
        document.querySelectorAll('.weight-form').forEach(function (form) {
            function sum() {
                var total = 0;
                form.querySelectorAll('input[type=number]').forEach(function (i) { total += parseInt(i.value, 10) || 0; });
                var out = form.querySelector('.total');
                out.textContent = total;
                out.style.color = total === 100 ? '#08704f' : '#c92a2f';
                var button = form.querySelector('button[type=submit]');
                button.disabled = total !== 100;
                button.style.opacity = total === 100 ? 1 : .5;
            }
            form.addEventListener('input', sum);
            sum();
        });
    </script>
@endsection
