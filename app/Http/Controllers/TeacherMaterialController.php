<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\TeachingAssignment;
use App\Support\CourseCard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TeacherMaterialController extends Controller
{
    private const MAX_KB = 10240; // 10 MB
    private const MIMES  = 'pdf,doc,docx,ppt,pptx,xls,xlsx,zip,jpg,jpeg,png,txt';

    /** Penugasan mengajar milik guru yang login. */
    private function mine(Request $request)
    {
        return TeachingAssignment::with(['subject', 'teacher', 'classroom'])
            ->where('teacher_id', $request->user()->id)
            ->current()
            ->get()
            ->sortBy(fn ($ta) => $ta->classroom->name . ' ' . $ta->subject->name)
            ->values();
    }

    private function authorizeMaterial(Request $request, Material $material): void
    {
        // Materi semester lama adalah arsip, tidak bisa diubah lagi.
        abort_unless(
            TeachingAssignment::whereKey($material->teaching_assignment_id)
                ->where('teacher_id', $request->user()->id)->current()->exists(),
            403
        );
    }

    public function index(Request $request)
    {
        $mine = $this->mine($request);

        if ($mine->isEmpty()) {
            return redirect()->route('guru.dashboard')
                ->with('error', 'Kamu belum punya penugasan mengajar. Hubungi admin.');
        }

        $courses = $mine->map(fn ($ta, $i) => CourseCard::make($ta, $i))->values();

        $currentId = (int) $request->query('subject', $courses->first()['id']);
        $current = $courses->firstWhere('id', $currentId) ?? $courses->first();

        $materials = Material::where('teaching_assignment_id', $current['id'])
            ->orderBy('meeting_number')->orderBy('id')->get();

        $counts = Material::selectRaw('teaching_assignment_id, COUNT(*) as c')
            ->whereIn('teaching_assignment_id', $courses->pluck('id'))
            ->groupBy('teaching_assignment_id')->pluck('c', 'teaching_assignment_id');

        $meetings = $materials->groupBy('meeting_number');
        $nextMeeting = ($materials->max('meeting_number') ?? 0) + 1;

        return view('teacher.materials', compact('courses', 'current', 'meetings', 'materials', 'counts', 'nextMeeting'));
    }

    public function store(Request $request)
    {
        $courseIds = $this->mine($request)->pluck('id')->all();
        $isVideo = $request->input('material_type') === 'video';

        $rules = [
            'teaching_assignment_id' => ['required', Rule::in($courseIds)],
            'material_type'          => ['required', Rule::in(['file', 'video'])],
            'title'                  => ['required', 'string', 'max:150'],
            'description'            => ['nullable', 'string', 'max:1000'],
            'meeting_number'         => ['required', 'integer', 'between:1,60'],
        ];
        $rules += $isVideo
            ? ['video_url' => ['required', 'url', 'max:255', $this->youtubeRule()]]
            : ['file' => ['required', 'file', 'mimes:' . self::MIMES, 'max:' . self::MAX_KB]];

        $data = $request->validate($rules, $this->messages());

        $row = [
            'teaching_assignment_id' => $data['teaching_assignment_id'],
            'material_type'          => $data['material_type'],
            'title'                  => $data['title'],
            'description'            => $data['description'] ?? null,
            'meeting_number'         => $data['meeting_number'],
        ];

        if ($isVideo) {
            $row['video_url'] = $data['video_url'];
        } else {
            $file = $request->file('file');
            $row['file_path'] = $file->store('materials/' . $data['teaching_assignment_id'], Material::DISK);
            $row['file_name'] = $file->getClientOriginalName();
            $row['file_size'] = (int) ceil($file->getSize() / 1024);
        }

        Material::create($row);

        return redirect()
            ->route('teacher.materials.index', ['subject' => $data['teaching_assignment_id']])
            ->with('success', 'Materi "' . $data['title'] . '" ditambahkan.');
    }

    public function update(Request $request, Material $material)
    {
        $this->authorizeMaterial($request, $material);

        $rules = [
            'title'          => ['required', 'string', 'max:150'],
            'description'    => ['nullable', 'string', 'max:1000'],
            'meeting_number' => ['required', 'integer', 'between:1,60'],
        ];
        $rules += $material->is_video
            ? ['video_url' => ['required', 'url', 'max:255', $this->youtubeRule()]]
            : ['file' => ['nullable', 'file', 'mimes:' . self::MIMES, 'max:' . self::MAX_KB]];

        $data = $request->validate($rules, $this->messages());

        $material->title = $data['title'];
        $material->description = $data['description'] ?? null;
        $material->meeting_number = $data['meeting_number'];

        if ($material->is_video) {
            $material->video_url = $data['video_url'];
        } elseif ($request->hasFile('file')) {
            if ($material->file_path) {
                Storage::disk(Material::DISK)->delete($material->file_path);
            }
            $file = $request->file('file');
            $material->file_path = $file->store('materials/' . $material->teaching_assignment_id, Material::DISK);
            $material->file_name = $file->getClientOriginalName();
            $material->file_size = (int) ceil($file->getSize() / 1024);
        }

        $material->save();

        return redirect()
            ->route('teacher.materials.index', ['subject' => $material->teaching_assignment_id])
            ->with('success', 'Materi diperbarui.');
    }

    public function destroy(Request $request, Material $material)
    {
        $this->authorizeMaterial($request, $material);

        $subject = $material->teaching_assignment_id;

        if ($material->file_path) {
            Storage::disk(Material::DISK)->delete($material->file_path);
        }
        $material->delete();

        return redirect()
            ->route('teacher.materials.index', ['subject' => $subject])
            ->with('success', 'Materi dihapus.');
    }

    /** Guru boleh mengunduh materinya sendiri, termasuk dari periode arsip. */
    public function download(Request $request, Material $material)
    {
        abort_unless($material->material_type === 'file' && $material->file_path, 404);
        abort_unless(
            TeachingAssignment::whereKey($material->teaching_assignment_id)
                ->where('teacher_id', $request->user()->id)->exists(),
            403
        );

        if (! Storage::disk(Material::DISK)->exists($material->file_path)) {
            return back()->with('error', 'Berkas materi tidak ditemukan. Unggah ulang lewat tombol Ubah.');
        }

        return Storage::disk(Material::DISK)->download($material->file_path, $material->file_name);
    }

    private function youtubeRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            $ok = preg_match('~^https?://((www|m)\.)?(youtube\.com|youtu\.be)/~i', $value)
                && preg_match('~(?:youtu\.be/|v=|embed/)([A-Za-z0-9_-]{11})~', $value);
            if (! $ok) {
                $fail('Masukkan tautan YouTube yang benar, contoh https://www.youtube.com/watch?v=XXXXXXXXXXX');
            }
        };
    }

    private function messages(): array
    {
        return [
            'file.required' => 'Pilih berkas yang akan diunggah.',
            'file.mimes'    => 'Jenis berkas tidak didukung. Gunakan PDF, DOC, PPT, XLS, ZIP, JPG, PNG, atau TXT.',
            'file.max'      => 'Ukuran berkas maksimal 10 MB.',
            'file.uploaded' => 'Unggahan gagal. Berkas mungkin melebihi batas server (cek php.ini).',
            'title.required' => 'Judul wajib diisi.',
            'video_url.required' => 'Tempel tautan YouTube.',
            'video_url.url' => 'Tautan video harus berupa URL yang benar.',
        ];
    }
}
