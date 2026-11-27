<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Support\DummyAcademic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TeacherMaterialController extends Controller
{
    private const MAX_KB = 10240; // 10 MB
    private const MIMES  = 'pdf,doc,docx,ppt,pptx,xls,xlsx,zip,jpg,jpeg,png';

    public function index(Request $request)
    {
        $courses = collect(DummyAcademic::teachingAssignments());
        $currentId = (int) $request->query('subject', $courses->first()['id']);
        $current = $courses->firstWhere('id', $currentId) ?? $courses->first();

        $materials = Material::where('teaching_assignment_id', $current['id'])
            ->orderBy('meeting_number')->orderBy('id')->get();

        $counts = Material::selectRaw('teaching_assignment_id, COUNT(*) as c')
            ->groupBy('teaching_assignment_id')->pluck('c', 'teaching_assignment_id');

        $meetings = $materials->groupBy('meeting_number');
        $nextMeeting = ($materials->max('meeting_number') ?? 0) + 1;

        return view('teacher.materials', compact('courses', 'current', 'meetings', 'materials', 'counts', 'nextMeeting'));
    }

    public function store(Request $request)
    {
        $courseIds = collect(DummyAcademic::teachingAssignments())->pluck('id')->all();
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
            $row['file_path'] = $file->store('materials/' . $data['teaching_assignment_id'], 'public');
            $row['file_name'] = $file->getClientOriginalName();
            $row['file_size'] = (int) ceil($file->getSize() / 1024);
        }

        Material::create($row);

        return redirect()
            ->route('teacher.materials.index', ['subject' => $data['teaching_assignment_id']])
            ->with('success', 'Material "' . $data['title'] . '" was added successfully.');
    }

    public function update(Request $request, Material $material)
    {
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
                Storage::disk('public')->delete($material->file_path);
            }
            $file = $request->file('file');
            $material->file_path = $file->store('materials/' . $material->teaching_assignment_id, 'public');
            $material->file_name = $file->getClientOriginalName();
            $material->file_size = (int) ceil($file->getSize() / 1024);
        }

        $material->save();

        return redirect()
            ->route('teacher.materials.index', ['subject' => $material->teaching_assignment_id])
            ->with('success', 'Material was updated.');
    }

    public function destroy(Material $material)
    {
        $subject = $material->teaching_assignment_id;

        if ($material->file_path) {
            Storage::disk('public')->delete($material->file_path);
        }
        $material->delete();

        return redirect()
            ->route('teacher.materials.index', ['subject' => $subject])
            ->with('success', 'Material was deleted.');
    }

    private function youtubeRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            $ok = preg_match('~^https?://((www|m)\.)?(youtube\.com|youtu\.be)/~i', $value)
                && preg_match('~(?:youtu\.be/|v=|embed/)([A-Za-z0-9_-]{11})~', $value);
            if (! $ok) {
                $fail('Please enter a valid YouTube link (e.g. https://www.youtube.com/watch?v=XXXXXXXXXXX).');
            }
        };
    }

    private function messages(): array
    {
        return [
            'file.required' => 'Please choose a file to upload.',
            'file.mimes'    => 'File type not allowed. Use PDF, DOC, DOCX, PPT, PPTX, XLS, XLSX, ZIP, JPG, or PNG.',
            'file.max'      => 'File is too large. Maximum size is 10 MB.',
            'file.uploaded' => 'Upload failed. The file may exceed the server upload limit (check php.ini).',
            'title.required' => 'Title is required.',
            'video_url.required' => 'Please paste a YouTube link.',
            'video_url.url' => 'The video link must be a valid URL.',
        ];
    }
}