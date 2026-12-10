{{-- Butuh variabel: $warnings (peringatan aktif milik siswa yang login). --}}
@if ($warnings->isNotEmpty())
    @foreach ($warnings->take(3) as $warning)
        <div class="notice {{ $warning->level === 3 ? 'notice-error' : 'notice-warning' }}" role="alert">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">Peringatan {{ strtolower($warning->level_label) }}: {{ $warning->category_label }}</span>
                        <span class="badge {{ $warning->level_badge }}">Tingkat {{ $warning->level }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line font-normal">{{ $warning->message }}</p>
                    <p class="mt-1 text-[12.5px] font-normal">{{ $warning->created_at->format('d M Y H:i') }}</p>
                </div>
                @if ($warning->is_acknowledged)
                    <span class="badge badge-success">Sudah dibaca</span>
                @else
                    <form method="POST" action="{{ route('student.warnings.acknowledge', $warning) }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm">Saya sudah membaca</button>
                    </form>
                @endif
            </div>
        </div>
    @endforeach

    @if ($warnings->count() > 3)
        <p class="mb-4 text-sm"><a href="{{ route('student.warnings.index') }}" class="font-semibold text-brand hover:underline">Lihat semua peringatan ({{ $warnings->count() }})</a></p>
    @endif
@endif
