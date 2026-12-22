@once
@push('scripts')
<script>
// Salin tabel sebagai teks bertab (tempel ke Word/Excel menjadi tabel) + HTML
document.querySelectorAll('[data-salin]').forEach(function (btn) {
    btn.addEventListener('click', async function () {
        const tabel = document.getElementById(btn.dataset.salin);
        const tsv = Array.from(tabel.rows).map(function (tr) {
            return Array.from(tr.cells).map(function (td) { return td.innerText.trim(); }).join('\t');
        }).join('\n');
        const asal = btn.textContent;
        try {
            if (window.ClipboardItem) {
                await navigator.clipboard.write([new ClipboardItem({
                    'text/plain': new Blob([tsv], { type: 'text/plain' }),
                    'text/html': new Blob(['<table border="1">' + tabel.innerHTML + '</table>'], { type: 'text/html' }),
                })]);
            } else {
                await navigator.clipboard.writeText(tsv);
            }
            btn.textContent = 'Tersalin';
        } catch (e) {
            btn.textContent = 'Gagal menyalin';
        }
        setTimeout(function () { btn.textContent = asal; }, 1500);
    });
});
</script>
@endpush
@endonce
