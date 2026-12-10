{{-- Butuh variabel: $groups, $summary, $last. Opsional: $remind (bawaan true). --}}
@php
    $incomplete = $groups->where('complete', false);
    $remind = $remind ?? true;
@endphp

<div class="card">
    <div class="card-head">
        <div>
            <h3 class="card-title">Kelengkapan Nilai</h3>
            <p class="hint">Bobot, UTS dan UAS, tugas dan essay yang belum dinilai, serta quiz kedaluwarsa. Hanya siswa aktif yang dihitung.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="badge {{ $summary['ok'] ? 'badge-success' : 'badge-warning' }}">{{ $summary['complete'] }} dari {{ $summary['total'] }} lengkap</span>
            @if ($remind && $incomplete->isNotEmpty())
                <form method="POST" action="{{ route('admin.reminders.all') }}"
                      data-confirm="Kirim pengingat ke {{ $incomplete->count() }} guru yang nilainya belum lengkap?">
                    @csrf
                    <button type="submit" class="btn btn-soft btn-sm">Ingatkan semua guru</button>
                </form>
            @endif
        </div>
    </div>

    <div class="mb-4 h-2 overflow-hidden rounded-full bg-[#eef0f6]">
        <div class="h-2 rounded-full bg-[#08704f]" style="width: {{ $summary['percent'] }}%"></div>
    </div>

    @if ($incomplete->isEmpty())
        <p class="empty">Semua penugasan sudah lengkap.</p>
    @else
        <div class="space-y-3">
            @foreach ($incomplete as $group)
                @php
                    $lastAt = $last->get($group['teacher_id']);
                    $locked = \App\Support\GradeCompleteness::remindedRecently($lastAt);
                @endphp
                <div class="rounded-xl border border-line p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="font-bold">{{ $group['teacher_name'] }}</div>
                            <div class="text-[13px] text-muted">
                                {{ $group['incomplete'] }} dari {{ $group['total'] }} mapel belum lengkap
                                @if ($lastAt)
                                    &middot; Terakhir diingatkan {{ $lastAt->locale('id')->diffForHumans() }}
                                @endif
                            </div>
                        </div>
                        @if ($remind)
                            @if ($locked)
                                <button type="button" class="btn btn-ghost btn-sm cursor-not-allowed" disabled style="opacity:.5">Sudah diingatkan</button>
                            @else
                                <form method="POST" action="{{ route('admin.reminders.teacher', $group['teacher_id']) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-soft btn-sm">Ingatkan</button>
                                </form>
                            @endif
                        @endif
                    </div>

                    <ul class="mt-3 space-y-3 text-sm">
                        @foreach ($group['items'] as $item)
                            @continue($item['complete'])
                            <li>
                                <span class="font-semibold">{{ $item['subject_name'] }} &middot; {{ $item['class_name'] }}</span>
                                <span class="badge badge-warning ml-1">{{ $item['percent'] }}%</span>
                                <a href="{{ route('admin.teaching-assignments.index', ['class_id' => $item['class_id']]) }}" class="ml-1 text-[12.5px] font-semibold text-brand">Lihat penugasan</a>
                                <ul class="mt-1 list-disc pl-5 text-muted">
                                    @foreach ($item['issues'] as $issue)
                                        <li>{{ $issue['label'] }}</li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif
</div>
