@extends('assessment.layout')

@section('title', 'Mengerjakan Ujian')

@section('assessment_content')
    @include('assessment._alerts')

    <div class="sticky top-0 z-10 mb-4 flex items-center justify-between rounded border bg-white p-3">
        <div>
            <h1 class="text-lg font-semibold">{{ $quiz->title }}</h1>
            <p class="text-sm text-gray-600">{{ $questions->count() }} soal</p>
        </div>
        <div class="text-right">
            <p class="text-xs text-gray-500">Sisa waktu</p>
            <p id="timer" class="text-xl font-semibold">--:--</p>
        </div>
    </div>

    <form id="quiz-form" method="POST" action="{{ route('student.quizzes.submit', $quiz) }}"
          onsubmit="return confirm('Kirim jawaban sekarang? Jawaban tidak bisa diubah setelah dikirim.')">
        @csrf

        @foreach ($questions as $number => $question)
            <div class="mb-3 rounded border bg-white p-4">
                <p class="font-medium">{{ $number + 1 }}. {{ $question->question_text }}</p>
                <div class="mt-2 space-y-2">
                    @foreach ($question->options as $i => $option)
                        <label class="flex items-start gap-2">
                            <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option->id }}" class="mt-1">
                            <span>{{ ['A', 'B', 'C', 'D', 'E'][$i] ?? '' }}. {{ $option->option_text }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach

        <button type="submit" class="rounded bg-blue-600 px-4 py-2 text-white">Kirim Jawaban</button>
    </form>

    <script>
        (function () {
            var remaining = {{ (int) $remaining }};
            var label = document.getElementById('timer');
            var form = document.getElementById('quiz-form');

            function tick() {
                if (remaining <= 0) {
                    label.textContent = '0:00';
                    form.submit();
                    return;
                }
                var minutes = Math.floor(remaining / 60);
                var seconds = remaining % 60;
                label.textContent = minutes + ':' + (seconds < 10 ? '0' : '') + seconds;
                remaining--;
                setTimeout(tick, 1000);
            }

            tick();
        })();
    </script>
@endsection