@extends('assessment.layout')

@section('title', 'Bobot Nilai')

@section('assessment_content')
    @include('assessment._alerts')

    <a href="{{ route('teacher.quizzes.index') }}" class="text-sm text-blue-600">&larr; Kembali ke daftar ujian</a>
    <h1 class="my-4 text-2xl font-semibold">Bobot Nilai Akhir</h1>
    <p class="mb-4 text-sm text-gray-600">
        Nilai akhir = (rata-rata tugas x bobot tugas) + (rata-rata ujian x bobot ujian).
        Isi bobot tugas, bobot ujian dihitung otomatis sehingga totalnya selalu 100%.
    </p>

    @forelse ($labels as $id => $label)
        @php
            $weight = $weights->get($id);
            $assignmentWeight = $weight ? $weight->assignment_weight : 40;
        @endphp

        <form method="POST" action="{{ route('teacher.weights.update', $id) }}" class="weight-form mb-3 rounded border bg-white p-4">
            @csrf
            @method('PUT')
            <p class="font-medium">{{ $label }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-4">
                <label class="text-sm">
                    Bobot tugas (%)
                    <input type="number" name="assignment_weight" min="0" max="100" value="{{ $assignmentWeight }}" class="ml-2 w-20 rounded border p-1" required>
                </label>
                <span class="text-sm">Bobot ujian: <strong class="quiz-weight">{{ 100 - $assignmentWeight }}</strong>%</span>
                <button type="submit" class="rounded bg-blue-600 px-3 py-1 text-sm text-white">Simpan</button>
                @unless ($weight)
                    <span class="text-xs text-gray-500">Belum disimpan (usulan awal 40 / 60)</span>
                @endunless
            </div>
        </form>
    @empty
        <p class="text-gray-600">Kamu belum ditugaskan mengajar di kelas mana pun.</p>
    @endforelse

    <script>
        document.querySelectorAll('.weight-form').forEach(function (form) {
            var input = form.querySelector('input[name="assignment_weight"]');
            var output = form.querySelector('.quiz-weight');

            input.addEventListener('input', function () {
                var value = parseInt(input.value, 10);
                output.textContent = isNaN(value) ? '-' : (100 - value);
            });
        });
    </script>
@endsection