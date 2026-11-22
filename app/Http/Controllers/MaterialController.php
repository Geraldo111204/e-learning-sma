<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Support\DummyAcademic;
use Illuminate\Support\Facades\Storage;

class MaterialController extends Controller
{
    public function index()
    {
        $student = DummyAcademic::student();

        $allMaterials = Material::orderBy('meeting_number')->orderBy('id')->get()
            ->groupBy('teaching_assignment_id');

        $courses = collect(DummyAcademic::teachingAssignments())->map(function ($ta) use ($allMaterials) {
            $materials = $allMaterials->get($ta['id'], collect());
            $ta['materials'] = $materials;
            $ta['meetings']  = $materials->groupBy('meeting_number');
            return $ta;
        });

        return view('materials.index', compact('student', 'courses'));
    }

    public function download(Material $material)
    {
        abort_unless($material->material_type === 'file' && $material->file_path, 404);

        if (! Storage::disk('public')->exists($material->file_path)) {
            return back()->with('error', 'This file is not available yet (demo data). Upload a real file from Teacher Mode.');
        }

        return Storage::disk('public')->download($material->file_path, $material->file_name);
    }
}