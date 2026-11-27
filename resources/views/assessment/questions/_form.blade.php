@php
    $question = $question ?? null;
    $texts = old('options', $question ? $question->options->pluck('option_text')->all() : ['', '', '', '']);
    $correct = old('correct', $question ? $question->options->search(fn ($option) => $option->is_correct) : null);
@endphp

<form method="POST" action="{{ $action }}" class="space-y-4 rounded border bg-white p-4">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div>
        <label class="block text-sm font-medium">Teks soal</label>
        <textarea name="question_text" rows="3" class="mt-1 w-full rounded border p-2" required>{{ old('question_text', $question?->question_text) }}</textarea>
    </div>

    <div class="space-y-2">
        <p class="text-sm font-medium">Pilihan jawaban (pilih satu yang benar)</p>
        @foreach (['A', 'B', 'C', 'D'] as $i => $letter)
            <div class="flex items-center gap-2">
                <input type="radio" name="correct" value="{{ $i }}" @checked((string) $correct === (string) $i) required>
                <span class="w-5 font-medium">{{ $letter }}</span>
                <input type="text" name="options[{{ $i }}]" value="{{ $texts[$i] ?? '' }}" class="w-full rounded border p-2" required>
            </div>
        @endforeach
    </div>

    <button type="submit" class="rounded bg-blue-600 px-4 py-2 text-white">{{ $submitLabel }}</button>
</form>