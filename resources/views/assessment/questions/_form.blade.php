@php
    $question = $question ?? null;
    $texts = old('options', $question && $question->type === 'pg' ? $question->options->pluck('option_text')->all() : ['', '', '', '']);
    $correct = old('correct', $question ? $question->options->search(fn ($option) => $option->is_correct) : null);
    $type = old('type', $question->type ?? 'pg');
@endphp

<form method="POST" action="{{ $action }}" class="card space-y-4 question-form">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    @if (! $question)
        <div>
            <label class="label">Jenis soal</label>
            <select name="type" class="input" onchange="toggleType(this)">
                <option value="pg" @selected($type === 'pg')>Pilihan ganda (dinilai otomatis)</option>
                <option value="essay" @selected($type === 'essay')>Essay (dinilai guru)</option>
            </select>
        </div>
    @endif

    <div>
        <label class="label">Teks soal</label>
        <textarea name="question_text" rows="3" class="input" required>{{ old('question_text', $question?->question_text) }}</textarea>
    </div>

    <fieldset class="pg-fields space-y-2" @if ($type === 'essay') disabled hidden @endif>
        <p class="label">Pilihan jawaban, tandai yang benar</p>
        @foreach (['A', 'B', 'C', 'D'] as $i => $letter)
            <div class="flex items-center gap-3">
                <input type="radio" name="correct" value="{{ $i }}" @checked((string) $correct === (string) $i) required class="h-4 w-4 accent-brand">
                <span class="w-4 text-sm font-semibold">{{ $letter }}</span>
                <input type="text" name="options[{{ $i }}]" value="{{ $texts[$i] ?? '' }}" class="input" required>
            </div>
        @endforeach
    </fieldset>

    <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
</form>
<script>
    function toggleType(select) {
        var fields = select.closest('form').querySelector('.pg-fields');
        fields.disabled = fields.hidden = select.value === 'essay';
    }
</script>
