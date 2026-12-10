{{-- Dialog konfirmasi: pakai atribut data-confirm="pesan" pada form. --}}
<dialog id="confirm-dialog" class="m-auto w-[min(92vw,26rem)] rounded-2xl border border-line p-0 shadow-2xl backdrop:bg-black/40">
    <div class="p-6">
        <h2 class="card-title">Konfirmasi</h2>
        <p id="confirm-message" class="mt-2 text-sm text-muted"></p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" id="confirm-no" class="btn btn-ghost">Batal</button>
            <button type="button" id="confirm-yes" class="btn btn-primary">Ya, lanjutkan</button>
        </div>
    </div>
</dialog>
<script>
    (function () {
        var dialog = document.getElementById('confirm-dialog');
        var pending = null;
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form.dataset.confirm || form.dataset.confirmed) return;
            event.preventDefault();
            pending = form;
            document.getElementById('confirm-message').textContent = form.dataset.confirm;
            dialog.showModal();
        });
        document.getElementById('confirm-no').onclick = function () { dialog.close(); };
        document.getElementById('confirm-yes').onclick = function () {
            dialog.close();
            pending.dataset.confirmed = '1';
            // Memberi tahu form bahwa pengiriman sudah dikonfirmasi (dipakai untuk membersihkan draf quiz).
            pending.dispatchEvent(new Event('confirmed'));
            pending.submit();
        };
    })();
</script>
