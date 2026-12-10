<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Daftar pemberitahuan milik pengguna yang login (semua role). */
class NoticeController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';

        $notices = Notice::where('recipient_id', $userId)
            ->with('sender:id,name')
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('notices.index', [
            'notices' => $notices,
            'filter' => $filter,
            'unread' => Notice::where('recipient_id', $userId)->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request, Notice $notice): RedirectResponse
    {
        abort_unless((int) $notice->recipient_id === (int) $request->user()->id, 404);

        if ($notice->read_at === null) {
            $notice->update(['read_at' => now()]);
        }

        if ($request->boolean('open') && $notice->safe_link) {
            return redirect($notice->safe_link);
        }

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $count = Notice::where('recipient_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('success', $count > 0
            ? $count . ' pemberitahuan ditandai sudah dibaca.'
            : 'Tidak ada pemberitahuan yang belum dibaca.');
    }
}
