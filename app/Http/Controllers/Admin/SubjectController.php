<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Support\GradeCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    public function index()
    {
        $subjects = Subject::withCount('teachingAssignments')->orderBy('name')->get();

        return view('admin.subjects.index', compact('subjects'));
    }

    public function create()
    {
        return view('admin.subjects.form', ['subject' => new Subject(['kkm' => GradeCalculator::DEFAULT_KKM])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Subject::create($this->validated($request));

        return redirect()->route('admin.subjects.index')
            ->with('success', 'Mata pelajaran berhasil ditambahkan.');
    }

    public function edit(Subject $subject)
    {
        return view('admin.subjects.form', compact('subject'));
    }

    public function update(Request $request, Subject $subject): RedirectResponse
    {
        $subject->update($this->validated($request, $subject));

        return redirect()->route('admin.subjects.index')
            ->with('success', 'Mata pelajaran berhasil diperbarui.');
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        if ($subject->teachingAssignments()->exists()) {
            return back()->with('error', 'Mata pelajaran masih dipakai di penugasan guru, jadi tidak bisa dihapus.');
        }

        $subject->delete();

        return redirect()->route('admin.subjects.index')
            ->with('success', 'Mata pelajaran berhasil dihapus.');
    }

    private function validated(Request $request, ?Subject $subject = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:10', Rule::unique('subjects', 'code')->ignore($subject?->id)],
            'kkm' => ['required', 'integer', 'between:0,100'],
        ], [
            'name.required' => 'Nama mata pelajaran wajib diisi.',
            'code.required' => 'Kode wajib diisi.',
            'code.max' => 'Kode maksimal 10 karakter.',
            'code.unique' => 'Kode ini sudah dipakai mata pelajaran lain.',
            'kkm.required' => 'KKM wajib diisi.',
            'kkm.integer' => 'KKM harus berupa bilangan bulat.',
            'kkm.between' => 'KKM harus antara 0 sampai 100.',
        ]);
    }
}
