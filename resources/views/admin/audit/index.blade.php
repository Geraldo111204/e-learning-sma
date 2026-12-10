@extends('layouts.app')

@section('title', 'Log Aktivitas')
@section('subtitle', 'Catatan aksi sensitif. Tidak bisa diubah atau dihapus.')

@section('content')
    <div class="card">
        <form method="GET" action="{{ route('admin.audit.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
            <label class="label !mb-0">Aksi
                <select name="action" class="input mt-1.5 !w-48">
                    <option value="">Semua</option>
                    @foreach ($actions as $key => $name)
                        <option value="{{ $key }}" @selected($filters['action'] === $key)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label !mb-0">Cari
                <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Pelaku atau isi" class="input mt-1.5 !w-48">
            </label>
            <label class="label !mb-0">Dari
                <input type="date" name="from" value="{{ $filters['from'] }}" class="input mt-1.5 !w-40">
            </label>
            <label class="label !mb-0">Sampai
                <input type="date" name="to" value="{{ $filters['to'] }}" class="input mt-1.5 !w-40">
            </label>
            <button type="submit" class="btn btn-soft">Terapkan</button>
            <a href="{{ route('admin.audit.index') }}" class="btn btn-ghost">Reset</a>
            <span class="badge badge-primary ml-auto">{{ $logs->total() }} catatan</span>
        </form>

        @if ($logs->isEmpty())
            <p class="empty">Belum ada catatan aktivitas.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Keterangan</th><th>IP</th></tr></thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td class="whitespace-nowrap text-muted">{{ $log->created_at->format('d M Y H:i') }}</td>
                                <td class="font-semibold">{{ $log->user?->name ?? 'Sistem' }}</td>
                                <td><span class="badge badge-primary">{{ $log->action_label }}</span></td>
                                <td class="max-w-md">
                                    {{ $log->description }}
                                    @if ($log->meta)
                                        <details class="mt-1 text-[12.5px] text-muted">
                                            <summary class="cursor-pointer font-semibold text-brand">Rincian</summary>
                                            <pre class="mt-1 whitespace-pre-wrap">{{ json_encode($log->meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                                        </details>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-muted">{{ $log->ip ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $logs->links() }}</div>
        @endif
    </div>
@endsection
