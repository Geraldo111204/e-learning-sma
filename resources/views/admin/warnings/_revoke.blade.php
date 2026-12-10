{{-- Butuh variabel: $warning. Form cabut hanya muncul bila peringatan masih aktif. --}}
@unless ($warning->is_revoked)
    <details class="text-sm">
        <summary class="cursor-pointer font-semibold text-[#c92a2f]">Cabut</summary>
        <form method="POST" action="{{ route('admin.warnings.revoke', $warning) }}"
              data-confirm="Cabut peringatan ini? Peringatan tetap tersimpan di riwayat."
              class="mt-2 flex flex-wrap items-center gap-2">
            @csrf
            @method('PATCH')
            <input type="text" name="reason" maxlength="500" required placeholder="Alasan pencabutan" class="input !w-56 !py-1.5">
            <button type="submit" class="btn btn-danger btn-sm">Cabut</button>
        </form>
    </details>
@endunless
