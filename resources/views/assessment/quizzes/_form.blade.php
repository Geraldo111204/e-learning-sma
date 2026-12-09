<form method="POST" action="{{ $action }}" class="card space-y-4">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div>
        <label class="label">Mata pelajaran dan kelas</label>
        <select name="teaching_assignment_id" class="input" required>
            <option value="">Pilih</option>
            @foreach ($labels as $id => $label)
                <option value="{{ $id }}" @selected(old('teaching_assignment_id', $quiz->teaching_assignment_id) == $id)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label class="label">Judul quiz</label>
        <input type="text" name="title" value="{{ old('title', $quiz->title) }}" class="input" required>
    </div>

    <div>
        <label class="label">Petunjuk (opsional)</label>
        <textarea name="description" rows="3" class="input">{{ old('description', $quiz->description) }}</textarea>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <label class="label">Dibuka</label>
            <input type="datetime-local" name="start_at" value="{{ old('start_at', $quiz->start_at?->format('Y-m-d\TH:i')) }}" class="input" required>
        </div>
        <div>
            <label class="label">Ditutup</label>
            <input type="datetime-local" name="end_at" value="{{ old('end_at', $quiz->end_at?->format('Y-m-d\TH:i')) }}" class="input" required>
        </div>
        <div>
            <label class="label">Durasi (menit)</label>
            <input type="number" name="duration_minutes" min="1" max="600" value="{{ old('duration_minutes', $quiz->duration_minutes) }}" class="input" required>
        </div>
    </div>

    @if ($quiz->exists)
        <div>
            <input type="hidden" name="is_published" value="0">
            <label class="inline-flex items-center gap-2 text-sm font-semibold">
                <input type="checkbox" name="is_published" value="1" class="h-4 w-4 accent-brand" @checked(old('is_published', $quiz->is_published))>
                Publikasikan (siswa bisa melihat quiz ini)
            </label>
        </div>
    @else
        <p class="hint">Quiz disimpan sebagai draf. Setelah menambahkan soal, kamu bisa mempublikasikannya.</p>
    @endif

    <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
</form>
