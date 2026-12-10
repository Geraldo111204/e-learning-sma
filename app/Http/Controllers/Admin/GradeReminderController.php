<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Models\User;
use App\Support\GradeCompleteness;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin mengingatkan guru yang nilainya belum lengkap (maksimal sekali per 12 jam per guru). */
class GradeReminderController extends Controller
{
    public function teacher(Request $request, User $teacher): RedirectResponse
    {
        abort_unless($teacher->role === 'guru', 404);

        $panel = GradeCompleteness::panel();
        $group = $panel['groups']->firstWhere('teacher_id', (int) $teacher->id);

        if (! $group || $group['complete']) {
            return back()->with('error', $teacher->name . ' sudah lengkap, tidak perlu diingatkan.');
        }

        $last = $panel['last']->get((int) $teacher->id);

        if (GradeCompleteness::remindedRecently($last)) {
            return back()->with('error', $teacher->name . ' sudah diingatkan ' . $last->locale('id')->diffForHumans()
                . '. Pengingat baru bisa dikirim setelah ' . GradeCompleteness::REMIND_HOURS . ' jam.');
        }

        $this->send($group, (int) $request->user()->id);

        return back()->with('success', 'Pengingat dikirim ke ' . $teacher->name . '.');
    }

    public function all(Request $request): RedirectResponse
    {
        $panel = GradeCompleteness::panel();
        $incomplete = $panel['groups']->where('complete', false);

        if ($incomplete->isEmpty()) {
            return back()->with('success', 'Semua guru sudah lengkap, tidak ada yang perlu diingatkan.');
        }

        $sent = 0;
        $skipped = 0;

        foreach ($incomplete as $group) {
            if (GradeCompleteness::remindedRecently($panel['last']->get($group['teacher_id']))) {
                $skipped++;
                continue;
            }

            $this->send($group, (int) $request->user()->id);
            $sent++;
        }

        if ($sent === 0) {
            return back()->with('error', 'Semua guru yang belum lengkap sudah diingatkan dalam ' . GradeCompleteness::REMIND_HOURS . ' jam terakhir.');
        }

        return back()->with('success', 'Pengingat dikirim ke ' . $sent . ' guru'
            . ($skipped > 0 ? ', ' . $skipped . ' dilewati karena baru diingatkan' : '') . '.');
    }

    private function send(array $group, int $senderId): void
    {
        $text = GradeCompleteness::reminder($group);
        $year = Period::active();

        Notice::send(
            $group['teacher_id'],
            'grade_reminder',
            $text['title'],
            $text['body'],
            route('guru.dashboard', [], false),
            $senderId,
            [
                'ta' => $group['items']->where('complete', false)->pluck('ta_id')->values()->all(),
                'year_id' => $year?->id,
                'semester' => $year?->active_semester,
            ]
        );
    }
}
