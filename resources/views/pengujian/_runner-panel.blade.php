{{-- Panel progres PengujianRunner. Param: $id --}}
<div id="{{ $id }}" hidden class="bg-white border border-brand-200 rounded-2xl p-4 sm:p-5 space-y-3" role="status" aria-live="polite">
    <div class="flex items-center justify-between gap-3">
        <p class="text-[15px] font-medium" data-teks>Menyiapkan…</p>
        <button type="button" data-stop class="shrink-0 rounded-lg border border-gray-300 hover:bg-gray-50 px-3 py-1.5 text-sm font-medium disabled:opacity-60">Hentikan</button>
    </div>
    <div class="h-2 rounded-full bg-brand-50 overflow-hidden">
        <div data-bar class="h-full w-0 bg-brand-600 transition-[width] duration-300"></div>
    </div>
    <p class="text-xs text-gray-500">Jangan tutup halaman ini. Setiap pertanyaan dikirim dengan sesi baru, jadi jawabannya tidak dipengaruhi pertanyaan sebelumnya. Jeda antarsoal tidak dihitung sebagai waktu respons.</p>
    <ul data-daftar class="max-h-56 overflow-y-auto space-y-1"></ul>
</div>
