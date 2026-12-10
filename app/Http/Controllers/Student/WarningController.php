<?php

namespace App\Http\Controllers\Student;

use App\Models\Notice;
use App\Models\StudentWarning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WarningController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);

        return view('student.warnings.index', [
            'warnings' => StudentWarning::where('student_id', $user->id)
                ->with('issuer:id,name')
                ->orderByRaw('CASE WHEN revoked_at IS NULL THEN 0 ELSE 1 END')
                ->latest()->latest('id')
                ->get(),
        ]);
    }

    public function acknowledge(Request $request, StudentWarning $warning): RedirectResponse
    {
        $user = $this->student($request);

        abort_unless((int) $warning->student_id === (int) $user->id, 404);

        if ($warning->is_revoked) {
            return back()->with('error', 'Peringatan ini sudah dicabut.');
        }

        if ($warning->is_acknowledged) {
            return back();
        }

        $warning->update(['acknowledged_at' => now()]);

        // Pemberitahuan terkait ikut ditandai sudah dibaca.
        Notice::where('recipient_id', $user->id)
            ->where('type', 'student_warning')
            ->whereNull('read_at')
            ->get()
            ->filter(fn ($notice) => (int) ($notice->meta['warning_id'] ?? 0) === (int) $warning->id)
            ->each(fn ($notice) => $notice->update(['read_at' => now()]));

        return back()->with('success', 'Terima kasih, peringatan ditandai sudah dibaca.');
    }
}
