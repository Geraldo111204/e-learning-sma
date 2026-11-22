<form method="POST" action="{{ $action }}" class="space-y-4 rounded border bg-white p-4">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div>
        <label class="block text-sm font-medium">Mata pelajaran dan kelas</label>
        <select name="teaching_assignment_id" class="mt-1 w-full rounded border p-2" required>
            <option value="">- pilih -</option>
            @foreach ($labels as $id => $label)
                <option value="{{ $id }}" @selected(old('teaching_assignment_id', $quiz->teaching_assignment_id) == $id)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label class="block text-sm font-medium">Judul ujian</label>
        <input type="text" name="title" value="{{ old('title', $quiz->title) }}" class="mt-1 w-full rounded border p-2" required>
    </div>

    <div>
        <label class="block text-sm font-medium">Deskripsi (opsional)</label>
        <textarea name="description" rows="3" class="mt-1 w-full rounded border p-2">{{ old('description', $quiz->description) }}</textarea>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <label class="block text-sm font-medium">Mulai</label>
            <input type="datetime-local" name="start_at" value="{{ old('start_at', $quiz->start_at?->format('Y-m-d\TH:i')) }}" class="mt-1 w-full rounded border p-2" required>
        </div>
        <div>
            <label class="block text-sm font-medium">Selesai</label>
            <input type="datetime-local" name="end_at" value="{{ old('end_at', $quiz->end_at?->format('Y-m-d\TH:i')) }}" class="mt-1 w-full rounded border p-2" required>
        </div>
        <div>
            <label class="block text-sm font-medium">Durasi (menit)</label>
            <input type="number" name="duration_minutes" min="1" max="600" value="{{ old('duration_minutes', $quiz->duration_minutes) }}" class="mt-1 w-full rounded border p-2" required>
        </div>
    </div>

    <div>
        <input type="hidden" name="is_published" value="0">
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $quiz->is_published))>
            <span class="text-sm">Publikasikan (siswa bisa melihat ujian ini)</span>
        </label>
    </div>

    <button type="submit" class="rounded bg-blue-600 px-4 py-2 text-white">{{ $submitLabel }}</button>
</form>