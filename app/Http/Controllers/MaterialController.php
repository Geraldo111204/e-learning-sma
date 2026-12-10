<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Material;
use App\Models\TeachingAssignment;
use App\Support\CourseCard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MaterialController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $classroom = Classroom::whereHas('students', fn ($q) => $q->where('users.id', $user->id))
            ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
            ->with('academicYear')
            ->first();

        $assignments = $classroom
            ? TeachingAssignment::with(['subject', 'teacher', 'classroom'])
                ->where('class_id', $classroom->id)
                ->current()
                ->get()
                ->sortBy('subject.name')
                ->values()
            : collect();

        $allMaterials = Material::whereIn('teaching_assignment_id', $assignments->pluck('id'))
            ->orderBy('meeting_number')->orderBy('id')
            ->get()
            ->groupBy('teaching_assignment_id');

        $courses = $assignments->map(function ($ta, $i) use ($allMaterials) {
            $card = CourseCard::make($ta, $i);
            $materials = $allMaterials->get($ta->id, collect());
            $card['materials'] = $materials;
            $card['meetings'] = $materials->groupBy('meeting_number');

            return $card;
        })->values();

        $student = [
            'name' => $user->name,
            'class' => $classroom?->name ?? '-',
            'year' => $classroom?->academicYear?->name ?? '-',
        ];

        return view('materials.index', compact('student', 'courses'));
    }

    public function download(Request $request, Material $material)
    {
        abort_unless($material->material_type === 'file' && $material->file_path, 404);

        $allowed = DB::table('teaching_assignments as ta')
            ->join('class_members as cm', 'cm.class_id', '=', 'ta.class_id')
            ->where('cm.student_id', $request->user()->id)
            ->where('ta.id', $material->teaching_assignment_id)
            ->exists();
        abort_unless($allowed, 403);

        if (! Storage::disk(Material::DISK)->exists($material->file_path)) {
            return back()->with('error', 'Berkas ini belum tersedia. Minta guru untuk mengunggah ulang.');
        }

        return Storage::disk(Material::DISK)->download($material->file_path, $material->file_name);
    }
}
