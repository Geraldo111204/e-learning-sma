@extends('layouts.app')

@section('title', $quiz->title)
@section('subtitle', $questions->count().' soal')

@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="sticky top-16 z-10 mb-4 flex items-center justify-between rounded-xl border border-line bg-white px-5 py-3 shadow-sm">
            <p class="text-sm text-muted">Terjawab <b id="answered" class="text-ink">0</b> / {{ $questions->count() }}</p>
            <p class="text-sm text-muted">Sisa waktu <b id="timer" class="ml-1 text-xl text-ink">--:--</b></p>
        </div>

        @if ($quiz->description)
            <div class="notice notice-warning whitespace-pre-line">{{ $quiz->description }}</div>
        @endif

        <form id="quiz-form" method="POST" action="{{ route('student.quizzes.submit', $quiz) }}"
              data-confirm="Kirim jawaban sekarang? Jawaban tidak bisa diubah setelah dikirim." class="space-y-4">
            @csrf

            @foreach ($questions as $number => $question)
                <div class="card question">
                    <p class="font-semibold whitespace-pre-line">{{ $number + 1 }}. {{ $question->question_text }}</p>
                    @if ($question->type === 'essay')
                        <textarea name="essays[{{ $question->id }}]" rows="5" maxlength="5000" class="input mt-3" placeholder="Tulis jawabanmu"></textarea>
                    @else
                        <div class="mt-3 space-y-2">
                            @foreach ($question->options as $i => $option)
                                <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line px-3.5 py-2.5 text-sm has-checked:border-brand has-checked:bg-brand-soft">
                                    <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option->id }}" class="mt-0.5 h-4 w-4 accent-brand">
                                    <span><b>{{ ['A', 'B', 'C', 'D'][$i] ?? '' }}.</b> {{ $option->option_text }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach

            <button type="submit" class="btn btn-primary w-full">Kirim Jawaban</button>
        </form>
    </div>

    <script>
        (function () {
            var remaining = {{ (int) $remaining }};
            var label = document.getElementById('timer');
            var form = document.getElementById('quiz-form');
            var key = 'quiz-{{ $quiz->id }}-{{ auth()->id() }}';
            var draft = {};

            function clearDraft() {
                try { localStorage.removeItem(key); } catch (e) {}
            }

            // Jawaban disimpan di browser supaya tidak hilang kalau halaman termuat ulang.
            try { draft = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) {}
            form.querySelectorAll('input[type=radio], textarea').forEach(function (el) {
                if (draft[el.name] === undefined) return;
                if (el.type === 'radio') el.checked = el.value === draft[el.name];
                else el.value = draft[el.name];
            });

            function count() {
                var n = 0;
                form.querySelectorAll('.question').forEach(function (q) {
                    var text = q.querySelector('textarea');
                    if (text ? text.value.trim() : q.querySelector('input:checked')) n++;
                });
                document.getElementById('answered').textContent = n;
            }

            form.addEventListener('input', function (event) {
                draft[event.target.name] = event.target.value;
                try { localStorage.setItem(key, JSON.stringify(draft)); } catch (e) {}
                count();
            });
            count();

            // Draf dihapus begitu pengiriman dikonfirmasi (dialog konfirmasi memicu event ini).
            form.addEventListener('confirmed', clearDraft);

            function tick() {
                if (remaining <= 0) {
                    label.textContent = '0:00';
                    clearDraft();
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
