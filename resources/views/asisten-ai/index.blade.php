@extends('layouts.app')

@section('title', 'Tanya Asisten AI')
@section('header_width', 'max-w-[960px]')

@push('head')
<!-- Render Markdown + sanitasi (disimpan lokal agar tidak bergantung pada CDN) -->
<script src="{{ asset('js/vendor/marked.min.js') }}"></script>
<script src="{{ asset('js/vendor/purify.min.js') }}"></script>
<!-- PDF.js: menggambar halaman PDF untuk pratinjau saat hover & panel dokumen -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
    if (window.pdfjsLib) {
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }
</script>
<style>
@verbatim
    /* ===== INDIKATOR MENGETIK ===== */
    .typing-dot { animation: typingBounce 1.2s infinite ease-in-out; }
    .typing-dot:nth-child(2) { animation-delay: 0.2s; }
    .typing-dot:nth-child(3) { animation-delay: 0.4s; }
    @keyframes typingBounce {
        0%, 60%, 100% { transform: translateY(0); opacity: 0.4; }
        30% { transform: translateY(-5px); opacity: 1; }
    }
    #chat-area::-webkit-scrollbar { width: 6px; }
    #chat-area::-webkit-scrollbar-thumb { background-color: #E8CDD0; border-radius: 9999px; }
    textarea#message-input { field-sizing: content; }

    /* ===== ANIMASI PESAN BARU ===== */
    .msg-in { animation: msgIn .18s var(--ease) both; }
    @keyframes msgIn {
        from { opacity: 0; transform: translateY(6px); }
        to   { opacity: 1; transform: none; }
    }

    /* ===== RIWAYAT CHAT DI SIDEBAR: scrollbar 4px, hanya terlihat saat hover ===== */
    #history-list::-webkit-scrollbar { width: 4px; }
    #history-list::-webkit-scrollbar-track { background: transparent; }
    #history-list::-webkit-scrollbar-thumb { background: transparent; border-radius: 9999px; }
    #history-list:hover::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, .28); }
    @supports not selector(::-webkit-scrollbar) {
        #history-list { scrollbar-width: thin; scrollbar-color: transparent transparent; }
        #history-list:hover { scrollbar-color: rgba(255, 255, 255, .28) transparent; }
    }
    .hist-row .hist-more { opacity: 0; }
    .hist-row:hover .hist-more, .hist-row:focus-within .hist-more, .hist-more[aria-expanded="true"] { opacity: 1; }
    @media (hover: none) { .hist-row .hist-more { opacity: 1; } }

    /* ===== KOTAK PRATINJAU DOKUMEN (hover) ===== */
    #doc-preview {
        box-shadow: 0 24px 48px -12px rgba(31, 35, 40, .28), 0 8px 18px -8px rgba(0, 0, 0, .18);
        transform-origin: top left;
        animation: pvIn .18s ease-out;
    }
    @keyframes pvIn {
        from { opacity: 0; transform: translateY(6px) scale(.97); }
        to   { opacity: 1; transform: none; }
    }
    .pv-skeleton {
        background: linear-gradient(100deg, #fafafa 30%, #fdecee 50%, #fafafa 70%);
        background-size: 200% 100%;
        animation: pvShimmer 1.3s infinite linear;
    }
    @keyframes pvShimmer { from { background-position: 200% 0; } to { background-position: -200% 0; } }
    .pv-page { box-shadow: 0 1px 2px rgba(0,0,0,.08), 0 4px 10px -4px rgba(0,0,0,.12); }
    .pv-img { opacity: 0; transition: opacity .3s ease; }
    .pv-img.loaded { opacity: 1; }

    /* ===== TIPOGRAFI JAWABAN AI (Markdown) ===== */
    .chat-md { line-height: 1.7; color: var(--neutral-900); word-break: break-word; overflow-wrap: anywhere; }
    .chat-md > *:first-child { margin-top: 0; }
    .chat-md > *:last-child { margin-bottom: 0; }
    .chat-md p { margin: 0 0 .9rem; }
    .chat-md strong { font-weight: 700; color: var(--neutral-900); }
    .chat-md em { font-style: italic; }
    .chat-md h1, .chat-md h2, .chat-md h3, .chat-md h4 {
        font-weight: 700; color: var(--neutral-900); line-height: 1.4;
        margin: 1.4rem 0 .5rem;
    }
    .chat-md h1 { font-size: 1.15rem; }
    .chat-md h2 { font-size: 1.08rem; }
    .chat-md h3 { font-size: 1rem; }
    .chat-md h4 { font-size: .95rem; }
    .chat-md ul, .chat-md ol { margin: 0 0 .9rem; padding-left: 1.5rem; list-style-position: outside; }
    .chat-md ul { list-style-type: disc; }
    .chat-md ol { list-style-type: decimal; }
    .chat-md li { margin: 0 0 .5rem; }
    .chat-md li::marker { color: var(--neutral-600); }
    .chat-md li > p { margin: 0; }
    .chat-md li > ul, .chat-md li > ol { margin: .35rem 0 0; padding-left: 1.5rem; }
    .chat-md ul ul { list-style: circle; }
    .chat-md a {
        color: var(--red-700); font-weight: 500;
        text-decoration: underline; text-underline-offset: 3px;
        text-decoration-color: rgba(168, 17, 28, .35);
        transition: text-decoration-color .15s ease;
    }
    .chat-md a:hover { text-decoration-color: var(--red-700); }
    .chat-md hr { border: 0; border-top: 1px solid var(--neutral-200); margin: 1rem 0; }
    .chat-md blockquote {
        margin: .75rem 0; padding: .45rem .9rem;
        border-left: 3px solid var(--neutral-200); background: #F9FAFB;
        color: var(--neutral-600); border-radius: 0 .5rem .5rem 0;
    }
    .chat-md code {
        background: var(--red-50); color: var(--red-900); padding: .1rem .35rem;
        border-radius: .3rem; font-size: .88em;
    }
    .chat-md pre {
        background: #F9FAFB; border: 1px solid var(--neutral-200); border-radius: .5rem;
        padding: .75rem; overflow-x: auto; margin: .75rem 0;
    }
    .chat-md pre code { background: transparent; padding: 0; color: inherit; }
    .chat-md table {
        display: block; overflow-x: auto; width: 100%;
        border-collapse: collapse; margin: .75rem 0; font-size: .9em;
    }
    .chat-md th, .chat-md td { border: 1px solid var(--neutral-200); padding: .45rem .7rem; text-align: left; vertical-align: top; }
    .chat-md th { background: #F9FAFB; color: var(--neutral-900); font-weight: 600; }

    /* ===== KOTAK INPUT (diam: border abu, aktif: border merah + focus ring lembut) ===== */
    #welcome[hidden] { display: none; }
    #chat-area.is-empty { display: flex; flex-direction: column; }
    #chat-area.is-empty #messages-container { margin-top: auto; margin-bottom: auto; width: 100%; padding-bottom: 5rem; }
    #chat-form {
        background: var(--white);
        border: 1px solid var(--neutral-200);
        border-radius: 16px;
        box-shadow: 0 1px 2px rgba(31, 35, 40, .04), 0 6px 20px -6px rgba(31, 35, 40, .10);
        transition: border-color .18s ease, box-shadow .18s ease;
    }
    #chat-form:focus-within {
        border-color: var(--red-500);
        box-shadow: 0 0 0 4px rgba(215, 38, 61, .12), 0 6px 20px -6px rgba(31, 35, 40, .10);
    }
    #chat-form.hero-form { flex-direction: column; align-items: stretch; padding: 14px 14px 12px; }
    #chat-form.hero-form #message-input { flex: 0 0 auto; min-height: 76px; max-height: 220px; padding: 6px 8px; }
    #chat-form.hero-form #form-actions { align-self: flex-end; }
    #send-button, #mic-button { width: 44px; height: 44px; border-radius: 12px; }
    #send-button {
        background: var(--red-700); color: #fff;
        transition: background-color .15s ease, transform .1s ease, opacity .15s ease;
    }
    #send-button:hover:not(:disabled) { background: var(--red-500); }
    #send-button:active:not(:disabled) { transform: scale(.95); }
    #send-button:disabled { opacity: .45; cursor: not-allowed; }

    /* ===== INPUT SUARA ===== */
    #mic-button {
        flex-shrink: 0; display: grid; place-items: center; color: var(--red-700);
        transition: background-color .15s ease, color .15s ease, transform .1s ease;
    }
    #mic-button:hover { background: var(--red-100); }
    #mic-button:active { transform: scale(.95); }
    #mic-button.listening { background: var(--red-700); color: #fff; animation: micPulse 1.4s infinite; }
    @keyframes micPulse {
        0%   { box-shadow: 0 0 0 0 rgba(215, 38, 61, .45); }
        70%  { box-shadow: 0 0 0 12px rgba(215, 38, 61, 0); }
        100% { box-shadow: 0 0 0 0 rgba(215, 38, 61, 0); }
    }
    #voice-toast {
        position: fixed; left: 50%; bottom: 110px; transform: translateX(-50%); z-index: 60;
        max-width: min(92vw, 460px); background: var(--neutral-900); color: #fff; font-size: 15px;
        padding: 10px 16px; border-radius: 12px; box-shadow: 0 8px 24px rgba(0,0,0,.2);
    }

    /* ===== TOMBOL AKSI PESAN: salin / edit / coba lagi ===== */
    .msg-actions { display: flex; align-items: center; gap: 2px; height: 32px; opacity: 0; transition: opacity .15s ease; }
    .msg-row:hover .msg-actions, .msg-actions:focus-within { opacity: 1; }
    @media (hover: none) { .msg-actions { opacity: 1; } }
    .act-btn {
        display: grid; place-items: center; width: 30px; height: 30px; border-radius: 8px;
        color: var(--neutral-600); transition: color .15s ease, background-color .15s ease;
    }
    .act-btn:hover { color: var(--red-700); background: var(--red-100); }
    .act-btn.done { color: var(--success); }
    .act-btn:disabled { opacity: .4; cursor: not-allowed; }
    .edit-box textarea { field-sizing: content; min-height: 3rem; max-height: 16rem; }

    /* ===== CHIP HALAMAN REFERENSI ===== */
    .page-chip {
        display: inline-grid; place-items: center; min-width: 30px; height: 28px; padding: 0 9px;
        border-radius: 9999px; border: 1px solid #F0A9AF; background: #fff;
        color: var(--red-600); font-size: 13px; font-weight: 600; line-height: 1;
        transition: background-color .15s ease, border-color .15s ease, color .15s ease, transform .1s ease;
    }
    .page-chip:hover { background: var(--red-100); border-color: var(--red-600); }
    .page-chip:active { transform: scale(.95); }
    .page-chip.is-current { background: var(--red-600); border-color: var(--red-600); color: #fff; }

    /* ===== TOMBOL "↓" MELAYANG ===== */
    #scroll-down { transition: opacity .18s ease, transform .18s var(--ease); }
    #scroll-down[data-show="false"] { opacity: 0; transform: translateY(8px); pointer-events: none; }

    /* ===== PANEL DOKUMEN PDF ===== */
    #pdf-viewer { transition: transform .2s var(--ease), visibility .2s; }
    #pdf-viewer[aria-hidden="true"] { transform: translateX(100%); visibility: hidden; }
    #pdf-backdrop { transition: opacity .2s ease; }
    #pdf-backdrop[data-show="false"] { opacity: 0; pointer-events: none; }
    #pdf-page::-webkit-outer-spin-button, #pdf-page::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    #pdf-page { -moz-appearance: textfield; }

    /* Layar kecil: kotak input & sapaan lebih ringkas */
    @media (max-width: 639px) {
        #chat-form.hero-form #message-input { min-height: 64px; }
        #message-input { font-size: 16px !important; }
        #chat-area.is-empty #messages-container { padding-bottom: 2rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .typing-dot, #mic-button.listening, #doc-preview, .pv-skeleton, .msg-in { animation: none; }
        .pv-img, #pdf-viewer, #pdf-backdrop, #scroll-down { transition: none; }
    }
@endverbatim
</style>
@endpush

{{-- HEADER: ikon + judul + subjudul --}}
@section('header')
    <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-white text-tk-600 grid place-items-center shadow-sm shrink-0" aria-hidden="true">
        @include('layouts.partials.icon', ['name' => 'chat', 'class' => 'h-5 w-5 sm:h-6 sm:w-6'])
    </div>
    <div class="min-w-0 flex-1">
        <h1 class="text-[17px] sm:text-[19px] font-semibold leading-tight tracking-tight text-white truncate">Asisten Akreditasi Prodi</h1>
        <p class="text-[13px] sm:text-sm text-white/85 truncate">Tanya jawab seputar isi dokumen standar akreditasi</p>
    </div>
@endsection

{{-- Riwayat chat: tampil di sidebar di bawah menu "Tanya Asisten AI", mengisi sisa tinggi sampai area profil --}}
@section('sidebar_extra')
    <div id="history-panel" class="flex-1 min-h-[160px] flex flex-col pt-3">
        <div class="flex items-center gap-2 shrink-0">
            <button type="button" id="new-chat"
                    class="flex-1 flex items-center justify-center gap-2 px-3 py-2.5 rounded-lg bg-white text-tk-700 text-[14.5px] font-semibold shadow-sm hover:bg-tk-100 active:scale-[.98] transition duration-150">
                @include('layouts.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4 shrink-0'])
                Buat baru
            </button>
            <button type="button" id="search-toggle" title="Cari riwayat" aria-label="Cari riwayat" aria-expanded="false" aria-controls="search-box"
                    class="shrink-0 p-2.5 rounded-lg text-white hover:bg-white/[.10] transition-colors duration-150">
                @include('layouts.partials.icon', ['name' => 'search', 'class' => 'h-5 w-5'])
            </button>
        </div>
        <div id="search-box" class="hidden pt-2 shrink-0">
            <input id="search-input" type="search" placeholder="Cari riwayat chat..." autocomplete="off" aria-label="Cari riwayat chat"
                   class="w-full bg-white/10 placeholder:text-white/85 text-[15px] text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-white/40 transition">
        </div>
        <div id="history-list" class="flex-1 min-h-0 overflow-y-auto overscroll-contain mt-3 -mr-2 pr-1" aria-label="Riwayat chat"></div>
    </div>
@endsection

@section('content')
    @php
        $pengguna  = auth()->user();
        $peranNama = $pengguna?->roles->pluck('nama')->first();
        $sapaan    = trim((string) ($pengguna->name ?? '')) ?: ($peranNama ?: 'Bapak/Ibu');
    @endphp

    <div class="relative flex-1 min-h-0 flex flex-col">
    <!-- CHAT AREA -->
    <main id="chat-area" class="flex-1 overflow-y-auto">
        <div class="max-w-[860px] mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-6" id="messages-container">

            <!-- Sapaan awal (chat baru): kotak input dipindah ke sini lewat JS -->
            <div id="welcome" class="w-full flex flex-col items-center text-center">
                <div class="w-12 h-12 rounded-2xl bg-tk-700 text-white grid place-items-center shadow-sm" aria-hidden="true">
                    @include('layouts.partials.icon', ['name' => 'chat', 'class' => 'h-6 w-6'])
                </div>
                <h2 class="mt-4 text-[26px] md:text-[34px] font-semibold tracking-tight text-neutral-900 leading-tight break-words max-w-full">Selamat datang, {{ $sapaan }}</h2>
                @if ($peranNama && $peranNama !== $sapaan)
                    <span class="mt-2 inline-flex items-center rounded-full bg-tk-100 text-tk-700 text-[13px] font-semibold px-3 py-1">{{ $peranNama }}</span>
                @endif
                <p class="mt-3 text-[16px] md:text-[17px] text-neutral-600 max-w-[560px]">Silakan ajukan pertanyaan seputar dokumen, indikator, atau standar akreditasi.</p>
                <div id="hero-slot" class="w-full max-w-[720px] mt-8 text-left"></div>
            </div>

        </div>
    </main>

    <!-- Tombol "↓" melayang: muncul saat pengguna menggulir ke atas -->
    <button type="button" id="scroll-down" data-show="false" aria-label="Gulir ke pesan terbaru" title="Ke pesan terbaru"
            class="absolute left-1/2 -translate-x-1/2 bottom-4 z-10 w-10 h-10 rounded-full bg-white border border-neutral-200 text-neutral-900 shadow-[0_4px_14px_rgba(31,35,40,0.14)] grid place-items-center hover:border-tk-500 hover:text-tk-700">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
    </button>
    </div>

@verbatim
    <!-- INPUT AREA -->
    <footer id="input-footer" class="shrink-0 px-3 sm:px-4 pb-3 sm:pb-4 pt-2">
        <div id="footer-inner" class="max-w-[860px] mx-auto">
            <form id="chat-form" class="flex items-end gap-2 p-2">
                <textarea
                    id="message-input"
                    rows="1"
                    maxlength="2000"
                    placeholder="Tulis pertanyaan seputar akreditasi di sini..."
                    class="flex-1 resize-none max-h-40 bg-transparent px-3 py-2.5 text-[17px] text-neutral-900 placeholder:text-gray-400 focus:outline-none"
                ></textarea>
                <div id="form-actions" class="flex items-center gap-1.5 shrink-0">
                <button
                    type="button"
                    id="mic-button"
                    aria-label="Mulai bicara"
                    title="Bicara (ketik dengan suara)"
                    aria-pressed="false"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 11a7 7 0 01-14 0m7 7v4m-4 0h8M12 3a3 3 0 00-3 3v5a3 3 0 006 0V6a3 3 0 00-3-3z"/>
                    </svg>
                </button>
                <button
                    type="submit"
                    id="send-button"
                    aria-label="Kirim pesan"
                    class="shrink-0 grid place-items-center"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5"/>
                    </svg>
                </button>
                </div>
            </form>
            <p id="footer-caption" class="text-[13px] text-neutral-600 mt-2.5 text-center">Jawaban dihasilkan AI dari dokumen standar akreditasi, periksa kembali rujukannya.</p>
        </div>
    </footer>

    <div id="voice-toast" class="hidden" role="status" aria-live="polite"></div>

    <!-- KOTAK PRATINJAU DOKUMEN (muncul saat kursor diarahkan ke referensi) -->
    <div id="doc-preview" class="hidden fixed z-50 pointer-events-none bg-white border border-neutral-200 rounded-2xl overflow-hidden" style="width:320px">
        <div class="flex items-center gap-2 px-3 py-2 bg-tk-600 text-white">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 opacity-90" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span id="doc-preview-title" class="flex-1 min-w-0 truncate text-xs font-semibold tracking-wide">Dokumen</span>
            <span id="doc-preview-count" class="shrink-0 text-[10px] font-semibold bg-white/20 rounded-full px-2 py-0.5"></span>
        </div>
        <div class="p-2 bg-tk-50">
            <div id="doc-preview-grid" class="hidden grid gap-2"></div>
            <img id="doc-preview-img" alt="Pratinjau halaman dokumen" class="w-full min-h-[120px] object-contain rounded-lg border border-gray-200 bg-gray-50 pv-page">
            <p id="doc-preview-msg" class="hidden text-xs text-neutral-600 py-6 px-2 text-center">Pratinjau tidak tersedia. Klik untuk membuka dokumen.</p>
        </div>
        <p id="doc-preview-cap" class="text-[11px] text-neutral-600 text-center py-1.5 px-2 border-t border-gray-100 bg-gray-50/80"></p>
    </div>
@endverbatim

    <!-- MENU ⋯ RIWAYAT (Ganti nama / Hapus) -->
    <div id="history-menu" role="menu" class="hidden fixed z-[70] w-44 bg-white rounded-xl border border-neutral-200 shadow-[0_10px_30px_rgba(31,35,40,0.18)] py-1 text-[14px] text-neutral-900">
        <button type="button" role="menuitem" data-act="rename" class="w-full flex items-center gap-2.5 px-3 py-2 text-left hover:bg-gray-100 transition-colors duration-150">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-neutral-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
            Ganti nama
        </button>
        <button type="button" role="menuitem" data-act="delete" class="w-full flex items-center gap-2.5 px-3 py-2 text-left text-tk-700 hover:bg-tk-50 transition-colors duration-150">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
            Hapus
        </button>
    </div>

    <!-- PANEL DOKUMEN PDF: dibuka dari chip halaman referensi, langsung ke halaman yang dipilih -->
    <div id="pdf-backdrop" data-show="false" class="fixed inset-0 z-[55] bg-neutral-900/40"></div>
    <aside id="pdf-viewer" role="dialog" aria-modal="true" aria-labelledby="pdf-title" aria-hidden="true"
           class="fixed inset-y-0 right-0 z-[60] w-full sm:w-[min(680px,94vw)] bg-white border-l border-neutral-200 shadow-2xl flex flex-col">
        <div class="flex items-center gap-3 px-4 py-3 border-b border-neutral-200 shrink-0">
            <div class="w-9 h-9 rounded-lg bg-tk-100 text-tk-600 grid place-items-center shrink-0" aria-hidden="true">
                @include('layouts.partials.icon', ['name' => 'document'])
            </div>
            <div class="min-w-0 flex-1">
                <p id="pdf-title" class="font-semibold text-neutral-900 truncate">Dokumen</p>
                <p id="pdf-sub" class="text-[13px] text-neutral-600">Memuat dokumen…</p>
            </div>
            <a id="pdf-newtab" href="#" target="_blank" rel="noopener noreferrer" title="Buka di tab baru" aria-label="Buka di tab baru"
               class="shrink-0 p-2 rounded-lg text-neutral-600 hover:bg-gray-100 hover:text-neutral-900 transition-colors duration-150">
                @include('layouts.partials.icon', ['name' => 'external'])
            </a>
            <button type="button" id="pdf-close" title="Tutup (Esc)" aria-label="Tutup panel dokumen"
                    class="shrink-0 p-2 rounded-lg text-neutral-600 hover:bg-gray-100 hover:text-neutral-900 transition-colors duration-150">
                @include('layouts.partials.icon', ['name' => 'close'])
            </button>
        </div>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2.5 border-b border-neutral-200 shrink-0">
            <div class="flex items-center gap-1">
                <button type="button" id="pdf-prev" aria-label="Halaman sebelumnya" class="p-1.5 rounded-lg text-neutral-900 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed transition-colors duration-150">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                </button>
                <label class="flex items-center gap-1.5 text-[14px] text-neutral-600">
                    <span>Hlm.</span>
                    <input id="pdf-page" type="number" min="1" inputmode="numeric" aria-label="Nomor halaman"
                           class="w-14 text-center rounded-lg border border-neutral-200 px-1.5 py-1 text-neutral-900 focus:outline-none focus:border-tk-500 focus:ring-4 focus:ring-tk-500/15 transition">
                    <span id="pdf-total">/ –</span>
                </label>
                <button type="button" id="pdf-next" aria-label="Halaman berikutnya" class="p-1.5 rounded-lg text-neutral-900 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed transition-colors duration-150">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </button>
            </div>
            <div id="pdf-refs" class="flex flex-wrap items-center gap-1.5 sm:ml-auto"></div>
        </div>
        <div id="pdf-body" class="flex-1 min-h-0 overflow-auto bg-[#ECEEF1] p-3 sm:p-4">
            <div id="pdf-loading" class="pv-skeleton mx-auto rounded-lg border border-neutral-200 w-full max-w-[600px]" style="aspect-ratio:1/1.414"></div>
            <canvas id="pdf-canvas" class="hidden mx-auto bg-white rounded shadow-[0_1px_3px_rgba(0,0,0,0.12),0_8px_24px_-8px_rgba(0,0,0,0.18)]"></canvas>
            <div id="pdf-error" class="hidden mx-auto max-w-[460px] mt-10 bg-warn-bg border-l-4 border-warn rounded-r-xl px-4 py-3 text-[15px] text-neutral-900">
                <p class="font-semibold">⚠️ Dokumen tidak dapat dimuat di panel.</p>
                <p class="mt-1 text-neutral-600">Coba buka dokumen di tab baru.</p>
                <a id="pdf-error-link" href="#" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex items-center gap-1.5 font-semibold text-warn hover:underline">
                    Buka di tab baru @include('layouts.partials.icon', ['name' => 'external', 'class' => 'h-4 w-4'])
                </a>
            </div>
        </div>
    </aside>
@endsection

@push('scripts')
<script>
    // Rating Likert di bawah jawaban (Analisis Relevansi Jawaban): hanya Kaprodi & Tim Akreditasi
    window.SIAKRED_CHAT = { bolehMenilai: @json($bolehMenilai), urlRating: @json(route('chat.rating')), userId: @json(auth()->id()), sesiMilikSaya: @json($sesiMilikSaya), logMilikSaya: @json($logMilikSaya) };
</script>
@verbatim
<script>
(function () {
    const form = document.getElementById('chat-form');
    const input = document.getElementById('message-input');
    const sendButton = document.getElementById('send-button');
    const messagesContainer = document.getElementById('messages-container');
    const chatArea = document.getElementById('chat-area');
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    // ===== RIWAYAT CHAT (disimpan di localStorage browser) =====
    // Satu kunci per akun, supaya riwayat tidak terlihat akun lain di komputer yang sama
    const STORE_KEY_LAMA = 'akreditasi_chats';
    const STORE_KEY = STORE_KEY_LAMA + '_u' + SIAKRED_CHAT.userId;
    const MAX_CHATS = 100;
    function newId() { return 'sess-' + crypto.randomUUID(); }
    function loadChats() {
        try { const v = JSON.parse(localStorage.getItem(STORE_KEY)); return Array.isArray(v) ? v : []; }
        catch (e) { return []; }
    }
    function saveChats() {
        try { localStorage.setItem(STORE_KEY, JSON.stringify(chats)); } catch (e) { console.warn(e); }
    }
    // Riwayat lama dipakai bersama semua akun: pindahkan hanya percakapan yang tercatat milik akun ini
    function pindahkanRiwayatLama() {
        try {
            const lama = JSON.parse(localStorage.getItem(STORE_KEY_LAMA));
            if (!Array.isArray(lama)) return;
            const sesi = new Set(SIAKRED_CHAT.sesiMilikSaya);
            const log = new Set(SIAKRED_CHAT.logMilikSaya);
            const milikSaya = function (c) {
                return !!c && (sesi.has(c.id)
                    || (Array.isArray(c.messages) && c.messages.some(function (m) { return m && log.has(m.logId); })));
            };
            const pindah = lama.filter(milikSaya);
            if (!pindah.length) return;
            const kini = loadChats();
            const ada = new Set(kini.map(function (c) { return c.id; }));
            const gabung = kini.concat(pindah.filter(function (c) { return !ada.has(c.id); }));
            localStorage.setItem(STORE_KEY, JSON.stringify(gabung));
            const sisa = lama.filter(function (c) { return !milikSaya(c); });
            if (sisa.length) localStorage.setItem(STORE_KEY_LAMA, JSON.stringify(sisa));
            else localStorage.removeItem(STORE_KEY_LAMA);
        } catch (e) { console.warn(e); }
    }
    pindahkanRiwayatLama();
    let chats = loadChats();
    let currentId = newId();   // sekaligus dipakai sebagai sessionId (memori percakapan)
    let searchQuery = '';
    let busy = false;   // true selama menunggu jawaban (mencegah edit/coba lagi ganda)

    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const historyList = document.getElementById('history-list');
    const searchBox = document.getElementById('search-box');
    const searchInput = document.getElementById('search-input');

    const AVATAR = '<div class="w-9 h-9 shrink-0 mt-0.5 rounded-full bg-tk-700 text-white grid place-items-center shadow-sm" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8-1.05 0-2.06-.16-3-.46L3 21l1.5-4.5A7.94 7.94 0 013 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg></div>';
    const ERROR_TITLE = 'Maaf, sistem sedang mengalami gangguan.';

    // ===== AUTO-SCROLL + TOMBOL "↓" MELAYANG =====
    const scrollDownBtn = document.getElementById('scroll-down');
    let bulkRender = false;   // true saat menggambar ulang seluruh percakapan (tanpa animasi)
    function distanceFromBottom() {
        return chatArea.scrollHeight - chatArea.scrollTop - chatArea.clientHeight;
    }
    function isNearBottom() { return distanceFromBottom() < 160; }
    function updateScrollButton() {
        const show = !chatArea.classList.contains('is-empty') && distanceFromBottom() > 240;
        scrollDownBtn.dataset.show = show ? 'true' : 'false';
    }
    function scrollToBottom(smooth) {
        chatArea.scrollTo({ top: chatArea.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
        updateScrollButton();
    }
    // Jawaban baru: bila lebih tinggi dari layar, tampilkan dari awal jawabannya
    // (supaya bisa langsung dibaca); bila pendek, gulir ke paling bawah.
    function revealMessage(el) {
        const top = el.offsetTop - 16;
        if (el.offsetHeight > chatArea.clientHeight * 0.8) {
            chatArea.scrollTo({ top: top, behavior: 'smooth' });
        } else {
            scrollToBottom(true);
        }
        setTimeout(updateScrollButton, 350);
    }
    chatArea.addEventListener('scroll', updateScrollButton, { passive: true });
    scrollDownBtn.addEventListener('click', function () { scrollToBottom(true); });

    // ===== RENDER MARKDOWN (BARU) =====
    // Semua link hasil Markdown dibuka di tab baru
    if (window.DOMPurify) {
        DOMPurify.addHook('afterSanitizeAttributes', function (node) {
            if (node.tagName === 'A') {
                node.setAttribute('target', '_blank');
                node.setAttribute('rel', 'noopener noreferrer');
            }
        });
    }

    // Jika backend sudah mengirim daftar "sources" (chip Referensi),
    // bagian "Sumber"/"Referensi" di dalam teks Markdown dibuang supaya tidak dobel.
    function stripSourceSection(text) {
        return text.replace(/\n+(?:#{1,6}\s*)?\**\s*(?:Sumber|Referensi)\s*:?\s*\**\s*\n[\s\S]*$/i, '').trim();
    }

    // Tautan dokumen: penampil di aplikasi (/asisten-ai/dokumen/{kunci}, butuh login), atau
    // tautan Google Drive di riwayat lama. Kunci 16 dokumen resmi sama dengan ID Drive lama,
    // jadi tautan lama pun dibuka di aplikasi, tidak diarahkan ke Google Drive.
    const POLA_DOKUMEN = /(?:https?:\/\/drive\.google\.com\/file\/d\/|\/asisten-ai\/dokumen\/)([\w-]+)/i;
    function urlDokumen(id, page) {
        return '/asisten-ai/dokumen/' + encodeURIComponent(id) + '?page=' + (page || 1);
    }

    // Ubah bagian "Referensi" di jawaban chatbot (tautan Markdown ke dokumen)
    // menjadi kartu Referensi. Satu kartu per file, halaman digabung.
    function extractDriveRefs(text) {
        const m = text.match(/\n+(?:#{1,6}\s*)?\**\s*(?:Sumber|Referensi)\s*:?\s*\**\s*\n([\s\S]*)$/i);
        if (!m) return null;
        const sources = [];
        const byId = {};
        m[1].split('\n').forEach(function (raw) {
            const line = raw.trim();
            if (!line) return;
            const url = line.match(/(?:https?:\/\/drive\.google\.com\/file\/d\/|(?:https?:\/\/[^\s\/)\]>]+)?\/asisten-ai\/dokumen\/)([\w-]+)[^\s)\]>]*/i);
            if (!url) return;
            // Label: isi [ ... ] pada tautan Markdown, atau teks sebelum URL
            const lm = line.match(/\[([^\]]+)\]\(/);
            let label = lm ? lm[1] : line.slice(0, url.index);
            label = label.replace(/^\s*(?:\d+[.)]|[-*+])\s*/, '')   // nomor "1." atau bullet
                         .replace(/(^|[\s(\[])=+/g, '$1')            // buang "=" sisa metadata
                         .replace(/[\[\]*_`]/g, ' ').replace(/\s+/g, ' ').trim();
            const pm = label.match(/(?:hlm|halaman|hal)\.?\s*:?\s*(\d+(?:\s*(?:,|&|dan|-)\s*\d+)*)/i);
            const pages = pm ? pm[1].split(/\D+/).filter(Boolean).map(Number) : [1];
            label = label.replace(/\s*[\(,].*$/, '').replace(/\.pdf$/i, '')
                         .replace(/^\d+(?:[._\s]\d+)*[._\s]+(?=[A-Za-z])/, '').replace(/_/g, ' ').trim();
            const id = url[1];
            if (byId[id]) { byId[id].pages = byId[id].pages.concat(pages); return; }
            byId[id] = { label: label || 'Dokumen', pages: pages, fileId: id };
            sources.push(byId[id]);
        });
        if (!sources.length) return null;
        sources.forEach(function (s) {
            s.pages = Array.from(new Set(s.pages)).sort(function (a, b) { return a - b; });
            s.page = s.pages.join(', ');
            s.url = urlDokumen(s.fileId, s.pages[0]);
            s.fallback = '';   // tidak ada gambar dari luar: pratinjau dirender dari PDF di server
        });
        return { text: text.slice(0, m.index).trim(), sources: sources };
    }

    // Chip dari backend hanya membawa 1 halaman + tanpa ID file (preview jadi cover).
    // Di sini: ambil ID file dari URL, baca SEMUA halaman dari teks jawaban
    // ("Halaman: 7, 11, 12"), dan gabungkan jadi satu chip per dokumen.
    function enrichSources(sources, text) {
        const byId = {};
        const out = [];
        sources.forEach(function (s) {
            const idm = s.fileId ? [null, s.fileId] : String(s.url || '').match(POLA_DOKUMEN);
            if (!idm) { out.push(s); return; }
            const id = idm[1];
            let pages = s.pages ? s.pages.slice() : String(s.page).split(/\D+/).filter(Boolean).map(Number);
            if (!s.pages && s.doc) {
                // Sama dengan cariRujukanTerdaftar() di backend: "_", spasi, "-" setara;
                // "-" atau ")" di akhir nama (mis. "Kemahasiswaan-", "Infokom (1)") opsional
                const name = s.doc.replace(/^[^A-Za-z0-9]+|[^A-Za-z0-9]+$/g, '').replace(/[^A-Za-z0-9]+/g, '[^A-Za-z0-9]+') + '\\)?[-_\\s]*';
                const re = new RegExp(name + '(?:\\.pdf)?[^()]*\\([^)]*?(?:Halaman|hlm\\.?)\\s*:?\\s*(\\d+(?:\\s*(?:,|&|dan|-)\\s*\\d+)*)', 'i');
                const m = text.match(re);
                if (m) pages = pages.concat(m[1].split(/\D+/).filter(Boolean).map(Number));
            }
            if (!byId[id]) {
                byId[id] = Object.assign({}, s, { fileId: id, pages: [] });
                out.push(byId[id]);
            }
            byId[id].pages = byId[id].pages.concat(pages);
        });
        out.forEach(function (s) {
            if (!s.pages) return;
            s.pages = Array.from(new Set(s.pages.filter(function (n) { return n > 0; }))).sort(function (a, b) { return a - b; });
            if (!s.pages.length) s.pages = [1];
            s.page = s.pages.join(', ');
            s.url = urlDokumen(s.fileId, s.pages[0]);
            s.fallback = '';
        });
        return out;
    }

    function renderMarkdown(text) {
        if (!window.marked || !window.DOMPurify) return null; // CDN gagal dimuat -> pakai teks biasa
        const html = marked.parse(text, { gfm: true, breaks: true });
        return DOMPurify.sanitize(html);
    }

    // ===== LINK DOKUMEN DI DALAM JAWABAN -> PRATINJAU HALAMAN =====
    // Cari link dokumen (penampil aplikasi atau Drive lama), ambil nomor halaman dari teks "hlm. 4, 7, 11"
    function enhanceDriveLinks(root) {
        root.querySelectorAll('a[href*="drive.google.com/file/d/"], a[href*="/asisten-ai/dokumen/"]').forEach(function (a) {
            const m = a.href.match(POLA_DOKUMEN);
            if (!m) return;
            const holder = a.closest('li, p');
            const ctx = a.textContent + ' ' + (holder ? holder.textContent : '');
            const pm = ctx.match(/(?:hlm|halaman|hal)\.?\s*(\d+(?:\s*[,&-]\s*\d+)*)/i);
            const pages = pm ? pm[1].split(/\D+/).filter(Boolean).map(Number) : [1];
            a.classList.add('ref-link');
            a.dataset.fileId = m[1];
            a.dataset.page = String(pages[0]);
            a.dataset.pages = pages.join(', ');
            a.dataset.fallback = '';
            a.href = urlDokumen(m[1], pages[0]);   // buka tab baru tetap di aplikasi, bukan di Google Drive
        });
    }

    // Render 1 halaman PDF menjadi gambar (di-cache supaya hover berikutnya instan)
    const pdfDocs = {};
    const pageImages = {};
    async function renderPdfPage(fileId, page) {
        const key = fileId + ':' + page;
        if (pageImages[key]) return pageImages[key];
        if (!window.pdfjsLib) throw new Error('pdf.js tidak tersedia');
        if (!pdfDocs[fileId]) {
            pdfDocs[fileId] = pdfjsLib.getDocument('/api/chat/doc/' + fileId).promise;
        }
        const pdf = await pdfDocs[fileId];
        const num = Math.min(Math.max(page, 1), pdf.numPages);
        const pg = await pdf.getPage(num);
        const base = pg.getViewport({ scale: 1 });
        const viewport = pg.getViewport({ scale: 640 / base.width });
        const canvas = document.createElement('canvas');
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        await pg.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise;
        pageImages[key] = canvas.toDataURL('image/jpeg', 0.85);
        return pageImages[key];
    }

    // ===== TOMBOL AKSI: SALIN / EDIT / COBA LAGI =====
    const ICON = {
        copy:  'M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z',
        check: 'M5 13l4 4L19 7',
        edit:  'M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z',
        retry: 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
        star:  'M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z'
    };

    // ===== RATING LIKERT 1–5 (Analisis Relevansi Jawaban) =====
    const KRITERIA_RATING = [
        ['skor_relevansi', 'Jawaban relevan dengan pertanyaan saya'],
        ['skor_kejelasan', 'Bahasa jawaban jelas dan mudah dipahami'],
        ['skor_rujukan', 'Rujukan dokumen tepat dan membantu'],
    ];
    const LABEL_SKALA = ['', 'Sangat tidak setuju', 'Tidak setuju', 'Netral', 'Setuju', 'Sangat setuju'];

    function buildRating(msg) {
        const panel = document.createElement('div');
        panel.hidden = true;
        panel.className = 'mt-2 bg-white border border-neutral-200 rounded-2xl px-4 py-3 text-[15px] shadow-sm';
        const nilai = Object.assign({}, msg.rating || {});

        function ringkasan() {
            panel.innerHTML = '';
            const p = document.createElement('p');
            p.className = 'text-sm text-neutral-600';
            p.textContent = 'Terima kasih, penilaian tersimpan: relevansi ' + msg.rating.skor_relevansi
                + ', kejelasan ' + msg.rating.skor_kejelasan + ', rujukan ' + msg.rating.skor_rujukan + ' (skala 1–5). ';
            const ubah = document.createElement('button');
            ubah.type = 'button';
            ubah.className = 'text-tk-700 font-medium hover:underline';
            ubah.textContent = 'Ubah';
            ubah.addEventListener('click', formulir);
            p.appendChild(ubah);
            panel.appendChild(p);
        }

        function formulir() {
            panel.innerHTML = '';
            const judul = document.createElement('p');
            judul.className = 'text-sm font-semibold text-tk-700 mb-2';
            judul.textContent = 'Nilai jawaban ini (1 = sangat tidak setuju, 5 = sangat setuju)';
            panel.appendChild(judul);

            const kirim = document.createElement('button');
            function cekLengkap() {
                kirim.disabled = !KRITERIA_RATING.every(function (k) { return nilai[k[0]] >= 1; });
            }

            KRITERIA_RATING.forEach(function (k) {
                const row = document.createElement('div');
                row.className = 'flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-3 py-1.5';
                row.setAttribute('role', 'radiogroup');
                row.setAttribute('aria-label', k[1]);
                const label = document.createElement('span');
                label.className = 'sm:flex-1 text-sm text-neutral-900';
                label.textContent = k[1];
                row.appendChild(label);
                const skala = document.createElement('div');
                skala.className = 'flex gap-1';
                for (let s = 1; s <= 5; s++) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.textContent = s;
                    b.title = s + ' – ' + LABEL_SKALA[s];
                    b.setAttribute('role', 'radio');
                    b.dataset.s = s;
                    skala.appendChild(b);
                }
                function warnai() {
                    skala.querySelectorAll('button').forEach(function (b) {
                        const aktif = Number(b.dataset.s) === nilai[k[0]];
                        b.setAttribute('aria-checked', aktif ? 'true' : 'false');
                        b.className = 'w-9 h-9 rounded-lg border text-sm font-semibold transition-colors '
                            + (aktif ? 'bg-tk-700 border-tk-700 text-white' : 'border-gray-300 text-gray-600 hover:border-tk-500 hover:bg-tk-50');
                    });
                }
                skala.addEventListener('click', function (e) {
                    const b = e.target.closest('button');
                    if (!b) return;
                    nilai[k[0]] = Number(b.dataset.s);
                    warnai();
                    cekLengkap();
                });
                warnai();
                row.appendChild(skala);
                panel.appendChild(row);
            });

            const komentar = document.createElement('textarea');
            komentar.rows = 2;
            komentar.maxLength = 1000;
            komentar.placeholder = 'Komentar (opsional)';
            komentar.value = nilai.komentar || '';
            komentar.className = 'mt-2 w-full resize-none border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-tk-500 focus:ring-4 focus:ring-tk-500/15';
            panel.appendChild(komentar);

            const bawah = document.createElement('div');
            bawah.className = 'mt-2 flex items-center justify-end gap-3';
            const status = document.createElement('span');
            status.className = 'text-xs text-tk-700';
            status.setAttribute('role', 'status');
            kirim.type = 'button';
            kirim.textContent = 'Kirim penilaian';
            kirim.className = 'px-4 py-2 rounded-lg text-sm font-semibold text-white bg-tk-700 hover:bg-tk-500 disabled:opacity-50 disabled:cursor-not-allowed transition-colors';
            kirim.addEventListener('click', async function () {
                kirim.disabled = true;
                status.textContent = 'Menyimpan…';
                try {
                    const res = await fetch(SIAKRED_CHAT.urlRating, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                        body: JSON.stringify(Object.assign({ chat_log_id: msg.logId }, nilai, { komentar: komentar.value.trim() || null })),
                    });
                    const data = await res.json().catch(function () { return {}; });
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan penilaian.');
                    msg.rating = data.rating;
                    Object.assign(nilai, data.rating);
                    saveChats();
                    ringkasan();
                } catch (e) {
                    status.textContent = e.message;
                    cekLengkap();
                }
            });
            bawah.appendChild(status);
            bawah.appendChild(kirim);
            panel.appendChild(bawah);
            cekLengkap();
        }

        if (msg.rating) ringkasan(); else formulir();
        return panel;
    }
    function iconSvg(path) {
        return '<svg xmlns="http://www.w3.org/2000/svg" class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="' + path + '"/></svg>';
    }
    function actionBtn(label, iconPath, handler) {
        const b = document.createElement('button');
        b.type = 'button';
        b.title = label;
        b.setAttribute('aria-label', label);
        b.className = 'act-btn';
        b.innerHTML = iconSvg(iconPath);
        b.addEventListener('click', function (e) { handler(e, b); });
        return b;
    }

    async function copyText(text) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch (e) {
            // cadangan untuk http / browser lama
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.cssText = 'position:fixed;opacity:0;top:0;left:0;';
            document.body.appendChild(ta);
            ta.select();
            let ok = false;
            try { ok = document.execCommand('copy'); } catch (_) {}
            ta.remove();
            return ok;
        }
    }
    function copyButton(getText) {
        return actionBtn('Salin', ICON.copy, async function (e, btn) {
            const ok = await copyText(getText());
            if (!ok) return;
            btn.classList.add('done');
            btn.title = 'Tersalin';
            btn.innerHTML = iconSvg(ICON.check);
            setTimeout(function () {
                btn.classList.remove('done');
                btn.title = 'Salin';
                btn.innerHTML = iconSvg(ICON.copy);
            }, 1500);
        });
    }

    // Kirim ulang pertanyaan ke-userIdx: jawaban/pesan setelahnya dibuang,
    // lalu dijawab ulang. Jika newText diisi, pertanyaan diganti (dipakai oleh Edit).
    function resendFrom(userIdx, newText) {
        if (busy) return;
        const c = getChat(currentId);
        if (!c) return;
        const m = c.messages[userIdx];
        if (!m || m.role !== 'user') return;
        if (typeof newText === 'string') {
            m.text = newText;
            if (userIdx === 0) c.title = newText.replace(/\s+/g, ' ').slice(0, 60);
        }
        c.messages.length = userIdx + 1;
        c.updated = Date.now();
        chats.sort(function (x, y) { return y.updated - x.updated; });
        saveChats();
        renderHistory();
        renderChat(c);
        sendMessage(m.text);
    }

    function lastUserIndex(c) {
        for (let i = c.messages.length - 1; i >= 0; i--) {
            if (c.messages[i].role === 'user') return i;
        }
        return -1;
    }

    function retryAi(idx) {
        const c = getChat(currentId);
        if (!c) return;
        // idx null = pesan gangguan koneksi (tidak tersimpan) -> ulangi pertanyaan terakhir
        const u = (idx === null || idx === undefined) ? lastUserIndex(c) : idx - 1;
        if (u >= 0) resendFrom(u);
    }

    function startEdit(wrapper, idx) {
        if (busy) return;
        const c = getChat(currentId);
        if (!c || !c.messages[idx]) return;
        const original = c.messages[idx].text;

        wrapper.innerHTML = '';
        const box = document.createElement('div');
        box.className = 'edit-box w-full max-w-[85%] sm:max-w-[75%] bg-white border border-neutral-200 rounded-2xl p-3 shadow-sm focus-within:border-tk-500 focus-within:ring-4 focus-within:ring-tk-500/15 transition';

        const ta = document.createElement('textarea');
        ta.className = 'w-full resize-none bg-transparent px-2 py-1 text-[17px] leading-[1.6] text-neutral-900 focus:outline-none';
        ta.maxLength = 2000;
        ta.value = original;

        const row = document.createElement('div');
        row.className = 'flex justify-end gap-2 mt-2';

        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.textContent = 'Batal';
        cancel.className = 'px-4 py-2 rounded-lg text-[15px] font-medium text-gray-600 hover:bg-gray-100 transition-colors';

        const save = document.createElement('button');
        save.type = 'button';
        save.textContent = 'Kirim';
        save.className = 'px-4 py-2 rounded-lg text-[15px] font-semibold text-white bg-tk-700 hover:bg-tk-500 disabled:opacity-50 disabled:cursor-not-allowed transition-colors';

        function submitEdit() {
            const v = ta.value.trim();
            if (!v) return;
            if (v === original.trim()) { renderChat(getChat(currentId)); return; }
            resendFrom(idx, v);
        }
        cancel.addEventListener('click', function () { renderChat(getChat(currentId)); });
        save.addEventListener('click', submitEdit);
        ta.addEventListener('input', function () { save.disabled = !ta.value.trim(); });
        ta.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); submitEdit(); }
            else if (e.key === 'Escape') { e.preventDefault(); renderChat(getChat(currentId)); }
        });

        row.appendChild(cancel);
        row.appendChild(save);
        box.appendChild(ta);
        box.appendChild(row);
        wrapper.appendChild(box);
        ta.focus();
        ta.setSelectionRange(ta.value.length, ta.value.length);
    }

    function appendUserMessage(text, idx) {
        const wrapper = document.createElement('div');
        wrapper.className = 'msg-row flex flex-col items-end' + (bulkRender ? '' : ' msg-in');
        wrapper.innerHTML = `
            <div class="max-w-[85%] sm:max-w-[75%] bg-tk-900 text-white rounded-2xl rounded-br-[4px] shadow-[0_2px_8px_-2px_rgba(122,12,18,0.35)] selection:bg-white/30 px-4 sm:px-5 py-3 text-[17px] leading-[1.6] whitespace-pre-wrap break-words"></div>
        `;
        wrapper.firstElementChild.textContent = text;

        // tombol aksi hanya untuk pesan yang sudah tersimpan (punya indeks)
        if (typeof idx === 'number') {
            const actions = document.createElement('div');
            actions.className = 'msg-actions mt-1';
            actions.appendChild(copyButton(function () { return text; }));
            actions.appendChild(actionBtn('Edit', ICON.edit, function () { startEdit(wrapper, idx); }));
            actions.appendChild(actionBtn('Coba lagi', ICON.retry, function () { resendFrom(idx); }));
            wrapper.appendChild(actions);
        }

        messagesContainer.appendChild(wrapper);
        updateEmptyState();
        if (!bulkRender) scrollToBottom(true);
    }

    // Pesan gangguan sistem: kartu kuning (bukan merah brand), border kiri tebal, ikon ⚠️
    function appendErrorMessage(detail, idx) {
        const wrapper = document.createElement('div');
        wrapper.className = 'flex items-start gap-3 sm:gap-4' + (bulkRender ? '' : ' msg-in');
        wrapper.innerHTML = AVATAR + `
            <div class="msg-row min-w-0 w-full max-w-[720px]">
                <div role="alert" class="bg-warn-bg border border-[#FDE68A] border-l-4 border-l-warn rounded-r-2xl rounded-l-md px-4 sm:px-5 py-3.5 flex items-start gap-3">
                    <span class="text-xl leading-none mt-0.5" aria-hidden="true">⚠️</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-warn text-[16px]"></p>
                        <p class="err-detail mt-0.5 text-[15px] text-neutral-600"></p>
                        <button type="button" class="err-retry mt-2.5 inline-flex items-center gap-1.5 rounded-lg border border-[#FCD34D] bg-white px-3 py-1.5 text-[14px] font-semibold text-warn hover:bg-[#FEF3C7] transition-colors duration-150">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="${ICON.retry}"/></svg>
                            Coba lagi
                        </button>
                    </div>
                </div>
            </div>
        `;
        wrapper.querySelector('p').textContent = ERROR_TITLE;
        wrapper.querySelector('.err-detail').textContent = detail || 'Silakan coba beberapa saat lagi.';
        wrapper.querySelector('.err-retry').addEventListener('click', function () { retryAi(idx); });
        messagesContainer.appendChild(wrapper);
        updateEmptyState();
        if (!bulkRender) revealMessage(wrapper);
    }

    // Pesan gagal yang tersimpan sebelum ada penanda "error" (riwayat lama)
    function isLegacyError(m) {
        return /^Maaf, sistem sedang mengalami gangguan/i.test(String(m.text || ''))
            || /^Terjadi gangguan koneksi/i.test(String(m.text || ''));
    }

    function appendAiMessage(text, sources, idx) {
        // Utamakan daftar Referensi dari jawaban chatbot (tautannya dari metadata file_url).
        // Daftar "sources" dari backend hanya cadangan jika jawaban tidak memuat Referensi.
        const parsed = extractDriveRefs(text);
        if (parsed) {
            text = parsed.text;
            sources = parsed.sources;
        }
        const hasSources = Array.isArray(sources) && sources.length > 0;
        if (hasSources) sources = enrichSources(sources, text);
        const wrapper = document.createElement('div');
        wrapper.className = 'flex items-start gap-3 sm:gap-4' + (bulkRender ? '' : ' msg-in');
        wrapper.innerHTML = AVATAR + `
            <div class="msg-row min-w-0 w-full max-w-[720px]">
                <div class="bubble min-w-0 bg-white border border-neutral-200 rounded-2xl rounded-tl-[4px] px-4 sm:px-6 py-4 sm:py-5 shadow-[0_1px_2px_rgba(31,35,40,0.04)] text-[16.5px]">
                    <div class="msg-text chat-md"></div>
                </div>
            </div>
        `;
        const column = wrapper.lastElementChild;
        const bubble = column.firstElementChild;
        const target = bubble.querySelector('.msg-text');

        const cleanText = hasSources ? stripSourceSection(text) : text;
        const html = renderMarkdown(cleanText);
        if (html !== null) {
            target.innerHTML = html;
            enhanceDriveLinks(target);
        } else {
            target.classList.add('whitespace-pre-wrap');
            target.textContent = cleanText;
        }

        // Kalau ada referensi dokumen, tampilkan di bawah jawaban
        if (hasSources) {
            bubble.appendChild(buildReferences(sources));
        }

        // Tombol aksi: salin + coba lagi
        let copyPayload = cleanText.replace(/\*\*(.+?)\*\*/g, '$1');
        if (hasSources) {
            copyPayload += '\n\nReferensi:\n' + sources.map(function (s) {
                return '- ' + s.label + ', hlm. ' + s.page + ' (' + s.url + ')';
            }).join('\n');
        }
        const actions = document.createElement('div');
        actions.className = 'msg-actions mt-1';
        actions.appendChild(copyButton(function () { return copyPayload; }));
        actions.appendChild(actionBtn('Coba lagi', ICON.retry, function () { retryAi(idx); }));
        column.appendChild(actions);

        // Rating Likert: hanya untuk jawaban sukses yang tercatat (punya logId)
        const msg = typeof idx === 'number' ? (getChat(currentId) || { messages: [] }).messages[idx] : null;
        if (window.SIAKRED_CHAT && SIAKRED_CHAT.bolehMenilai && msg && msg.logId) {
            const panel = buildRating(msg);
            actions.appendChild(actionBtn('Nilai jawaban', ICON.star, function () {
                panel.hidden = !panel.hidden;
                if (!panel.hidden) scrollToBottom();
            }));
            column.appendChild(panel);
        }

        messagesContainer.appendChild(wrapper);
        updateEmptyState();
        if (!bulkRender) revealMessage(wrapper);
    }

    // ===== REFERENSI DOKUMEN + PRATINJAU SAAT HOVER =====
    const DOC_ICON = '<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>';

    // Referensi: satu kartu biru per dokumen. Nama dokumen = pratinjau semua halaman (hover),
    // setiap nomor halaman = chip terpisah yang bisa diklik -> panel PDF langsung di halaman itu.
    function buildReferences(sources) {
        const box = document.createElement('div');
        box.className = 'mt-5 pt-4 border-t border-neutral-200';

        const title = document.createElement('p');
        title.className = 'flex items-center gap-1.5 text-[13px] font-semibold uppercase tracking-wide text-neutral-600 mb-2.5';
        title.textContent = 'Referensi';
        box.appendChild(title);

        const list = document.createElement('div');
        list.className = 'flex flex-col gap-2';

        sources.forEach(function (s) {
            const fid = s.fileId || ((String(s.url || '').match(POLA_DOKUMEN) || [])[1]);
            const pgs = (s.pages && s.pages.length ? s.pages : String(s.page).split(/\D+/).filter(Boolean).map(Number));
            const pages = pgs.length ? pgs : [1];

            const card = document.createElement('div');
            card.className = 'flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3 bg-tk-100 border border-tk-200 rounded-xl px-3 py-2.5';

            // Nama dokumen (klik = buka halaman pertama yang dirujuk)
            const name = document.createElement(fid ? 'button' : 'a');
            name.className = 'ref-link min-w-0 flex-1 flex items-center gap-2 text-left text-[15px] font-semibold text-tk-700 hover:underline underline-offset-2 [&>svg]:text-tk-600';
            if (fid) {
                name.type = 'button';
                name.dataset.fileId = fid;
                name.dataset.openPdf = String(pages[0]);
            } else {
                name.href = s.url;
                name.target = '_blank';
                name.rel = 'noopener noreferrer';
            }
            name.dataset.title = s.label;
            name.dataset.preview = s.preview || '';
            name.dataset.fallback = s.fallback || '';
            name.dataset.page = s.page;
            name.dataset.pages = pages.join(', ');
            name.title = s.label;
            name.insertAdjacentHTML('afterbegin', DOC_ICON);
            const nameText = document.createElement('span');
            nameText.className = 'min-w-0 truncate';
            nameText.textContent = s.label;
            name.appendChild(nameText);
            card.appendChild(name);

            // Chip nomor halaman
            const chips = document.createElement('div');
            chips.className = 'flex flex-wrap items-center gap-1.5 pl-6 sm:pl-0';
            const lbl = document.createElement('span');
            lbl.className = 'text-[13px] text-neutral-600 mr-0.5';
            lbl.textContent = 'Hlm.';
            chips.appendChild(lbl);
            pages.forEach(function (p) {
                const chip = document.createElement(fid ? 'button' : 'a');
                chip.className = 'page-chip' + (fid ? ' ref-link' : '');
                chip.textContent = p;
                chip.title = 'Buka halaman ' + p;
                chip.setAttribute('aria-label', 'Buka ' + s.label + ' halaman ' + p);
                if (fid) {
                    chip.type = 'button';
                    chip.dataset.fileId = fid;
                    chip.dataset.openPdf = String(p);
                    chip.dataset.title = s.label;
                    chip.dataset.page = String(p);
                    chip.dataset.pages = String(p);
                    chip.dataset.allPages = pages.join(', ');
                    chip.dataset.fallback = s.fallback || '';
                } else {
                    // tanpa ID file (tidak bisa dirender di panel): buka tautan asli di tab baru
                    chip.href = String(s.url || '').replace(/#.*$/, '') + '#page=' + p;
                    chip.target = '_blank';
                    chip.rel = 'noopener noreferrer';
                }
                chips.appendChild(chip);
            });
            name.dataset.allPages = pages.join(', ');
            card.appendChild(chips);
            list.appendChild(card);
        });

        box.appendChild(list);
        return box;
    }

    const preview = document.getElementById('doc-preview');
    const previewImg = document.getElementById('doc-preview-img');
    const previewMsg = document.getElementById('doc-preview-msg');
    const previewCap = document.getElementById('doc-preview-cap');
    const previewGrid = document.getElementById('doc-preview-grid');
    const previewTitle = document.getElementById('doc-preview-title');
    const previewCount = document.getElementById('doc-preview-count');

    // "1_5_Standar_Dosen_Tendik (2020), hlm. 7" -> "Standar Dosen Tendik"
    function docTitle(link) {
        if (link.dataset.title) return link.dataset.title;
        let t = (link.textContent || '').replace(/\s*[\(,].*$/, '').trim();
        t = t.replace(/\.pdf$/i, '').replace(/^\d+(?:_\d+)*_/, '').replace(/_/g, ' ').trim();
        return t || 'Dokumen';
    }
    let currentLink = null;
    let lastMouse = { x: 0, y: 0 };

    // Atur ukuran kotak pratinjau. Satu halaman = 320 px. Beberapa halaman disusun dalam
    // grid (kolom x baris) dan ukuran gambar diperkecil otomatis supaya SEMUA halaman
    // muat di layar (kotak pratinjau tidak bisa di-scroll karena mengikuti kursor).
    function layoutPreview(n) {
        if (n <= 1) {
            preview.style.width = '320px';
            previewGrid.style.gridTemplateColumns = '';
            return;
        }
        const GAP = 8, PAD = 16, RATIO = 1.414, LABEL = 0, CAPTION = 72, MAXW = 230, MINW = 40; // CAPTION = tinggi kepala + kaki kotak
        const availW = window.innerWidth - 32;
        const availH = window.innerHeight - 32;

        let best = null;
        for (let cols = 1; cols <= n; cols++) {
            const rows = Math.ceil(n / cols);
            let w = Math.min(MAXW, Math.floor((availW - PAD - (cols - 1) * GAP) / cols));
            const maxWByHeight = Math.floor(((availH - PAD - CAPTION) / rows - GAP - LABEL) / RATIO);
            w = Math.min(w, maxWByHeight);
            // ukuran sama -> pilih yang berdampingan (sampai 3 kolom) daripada menumpuk ke bawah
            if (w >= MINW && (!best || w > best.w || (w === best.w && cols <= 3))) best = { cols: cols, w: w };
        }
        if (!best) {
            // terlalu banyak halaman untuk layar ini: pakai ukuran minimum
            const cols = Math.max(1, Math.floor((availW - PAD + GAP) / (MINW + GAP)));
            best = { cols: Math.min(cols, n), w: MINW };
        }

        previewGrid.style.gridTemplateColumns = 'repeat(' + best.cols + ', ' + best.w + 'px)';
        preview.style.width = (best.cols * best.w + (best.cols - 1) * GAP + PAD) + 'px';
    }

    function showPreview(link) {
        currentLink = link;

        // reset tampilan
        previewTitle.textContent = docTitle(link);
        previewCount.textContent = '';
        previewGrid.innerHTML = '';
        previewGrid.classList.add('hidden');
        layoutPreview(1);

        function showError() {
            if (currentLink !== link) return;
            previewGrid.classList.add('hidden');
            previewImg.classList.add('hidden');
            previewMsg.textContent = 'Pratinjau tidak tersedia. Klik link untuk membuka dokumen.';
            previewMsg.classList.remove('hidden');
            previewCap.textContent = '';
            positionPreview();
        }

        function useFallback() {
            if (currentLink !== link) return;
            if (!link.dataset.fallback) { showError(); return; }
            previewGrid.classList.add('hidden');
            layoutPreview(1);
            previewImg.dataset.stage = 'fallback';
            previewImg.onerror = showError;
            previewMsg.classList.add('hidden');
            previewImg.classList.remove('hidden');
            previewCap.textContent = 'Pratinjau halaman 1 dokumen';
            previewCount.textContent = 'Hlm. 1';
            previewImg.src = link.dataset.fallback;
        }

        // Link dari jawaban AI: render SEMUA halaman yang dirujuk langsung dari PDF
        if (link.dataset.fileId && window.pdfjsLib) {
            const fileId = link.dataset.fileId;
            // semua halaman yang dirujuk (tanpa duplikat, berurutan)
            const pages = Array.from(new Set(
                (link.dataset.pages || link.dataset.page || '1')
                    .split(', ').map(Number).filter(function (n) { return n > 0; })
            )).sort(function (x, y) { return x - y; });

            layoutPreview(pages.length);
            previewImg.classList.add('hidden');
            previewMsg.classList.add('hidden');
            previewGrid.classList.remove('hidden');
            previewCap.textContent = 'Halaman ' + pages.join(', ');
            previewCount.textContent = pages.length > 1 ? pages.length + ' halaman' : 'Hlm. ' + pages[0];
            preview.classList.remove('hidden');

            let failed = 0;
            pages.forEach(function (pageNo) {
                const cell = document.createElement('figure');
                cell.className = 'min-w-0 m-0';

                const holder = document.createElement('div');
                holder.className = 'pv-page pv-skeleton relative w-full rounded-lg border border-gray-200 overflow-hidden grid place-items-center text-[11px] text-gray-400';
                holder.style.aspectRatio = '1 / 1.414';
                holder.textContent = 'Memuat...';

                // lencana nomor halaman di pojok kiri atas
                const badge = document.createElement('span');
                badge.className = 'absolute top-1.5 left-1.5 z-10 bg-tk-600 text-white text-[10px] font-bold leading-none px-1.5 py-1 rounded-full shadow';
                badge.textContent = 'Hlm. ' + pageNo;

                cell.appendChild(holder);
                previewGrid.appendChild(cell);

                renderPdfPage(fileId, pageNo).then(function (url) {
                    if (currentLink !== link) return;
                    const img = document.createElement('img');
                    img.className = 'pv-img w-full block';
                    img.onload = function () {
                        img.classList.add('loaded');
                        positionPreview();
                    };
                    img.src = url;
                    holder.classList.remove('pv-skeleton', 'grid', 'place-items-center');
                    holder.classList.add('bg-white');
                    holder.style.aspectRatio = '';
                    holder.textContent = '';
                    holder.appendChild(img);
                    holder.appendChild(badge);
                    positionPreview();
                }).catch(function (err) {
                    console.warn('Pratinjau PDF hlm. ' + pageNo + ' gagal:', err);
                    failed++;
                    if (currentLink !== link) return;
                    holder.classList.remove('pv-skeleton');
                    holder.classList.add('bg-gray-50');
                    holder.textContent = 'Tidak tersedia';
                    holder.appendChild(badge);
                    // semua halaman gagal -> pakai gambar cadangan bila ada
                    if (failed === pages.length) useFallback();
                });
            });
            return;
        }

        // Chip "Referensi" dari backend (perilaku lama, satu gambar)
        previewCap.textContent = 'Halaman ' + link.dataset.page;
        previewCount.textContent = 'Hlm. ' + link.dataset.page;
        previewImg.classList.remove('hidden');
        previewMsg.classList.add('hidden');
        previewImg.onerror = function () {
            if (previewImg.dataset.stage === 'page' && link.dataset.fallback) {
                previewImg.dataset.stage = 'fallback';
                previewCap.textContent = 'Pratinjau halaman 1 dokumen';
                previewImg.src = link.dataset.fallback;
            } else {
                showError();
            }
        };
        previewImg.dataset.stage = 'page';
        previewImg.src = link.dataset.preview || link.dataset.fallback;
        preview.classList.remove('hidden');
    }

    function hidePreview() {
        currentLink = null;
        preview.classList.add('hidden');
    }

    // Posisi mengikuti kursor; juga dipanggil ulang setelah gambar selesai dirender (tinggi berubah)
    function positionPreview() {
        const gap = 16;
        const w = preview.offsetWidth;
        const h = preview.offsetHeight;
        let x = lastMouse.x + gap;
        let y = lastMouse.y + gap;
        if (x + w > window.innerWidth - 8) x = lastMouse.x - w - gap;
        if (y + h > window.innerHeight - 8) y = window.innerHeight - h - 8;
        preview.style.left = Math.max(8, x) + 'px';
        preview.style.top = Math.max(8, y) + 'px';
    }

    function movePreview(e) {
        lastMouse = { x: e.clientX, y: e.clientY };
        positionPreview();
    }

    function getChat(id) { return chats.find(function (c) { return c.id === id; }); }

    function addToChat(id, msg, titleHint) {
        let c = getChat(id);
        if (!c) {
            c = { id: id, title: (titleHint || 'Percakapan baru').replace(/\s+/g, ' ').slice(0, 60), updated: Date.now(), messages: [] };
            chats.unshift(c);
        }
        c.messages.push(msg);
        c.updated = Date.now();
        chats.sort(function (a, b) { return b.updated - a.updated; });
        if (chats.length > MAX_CHATS) chats.length = MAX_CHATS;
        saveChats();
        renderHistory();
        return c.messages.length - 1;
    }

    function clearMessages() {
        Array.from(messagesContainer.children).forEach(function (el) {
            if (el.id !== 'welcome') el.remove();
        });
        updateEmptyState();
    }

    // Gambar ulang seluruh percakapan dari data tersimpan
    function renderChat(c) {
        clearMessages();
        bulkRender = true;
        try {
            c.messages.forEach(function (m, i) {
                if (m.role === 'user') appendUserMessage(m.text, i);
                else if (m.error || isLegacyError(m)) appendErrorMessage(m.detail, i);
                else appendAiMessage(m.text, m.sources, i);
            });
        } finally {
            bulkRender = false;
        }
        updateEmptyState();
        scrollToBottom();
    }

    // Chat kosong -> sapaan + kotak input di tengah (seperti Claude).
    // Sudah ada pesan -> kotak input kembali ke bawah.
    const welcomeEl = document.getElementById('welcome');
    const heroSlot = document.getElementById('hero-slot');
    const inputFooter = document.getElementById('input-footer');
    const footerInner = document.getElementById('footer-inner');
    const footerCaption = document.getElementById('footer-caption');
    function updateEmptyState() {
        const empty = !Array.from(messagesContainer.children).some(function (el) { return el.id !== 'welcome'; });
        chatArea.classList.toggle('is-empty', empty);
        welcomeEl.hidden = !empty;
        inputFooter.classList.toggle('hidden', empty);
        form.classList.toggle('hero-form', empty);
        const target = empty ? heroSlot : footerInner;
        if (form.parentNode !== target) {
            if (empty) heroSlot.appendChild(form);
            else footerInner.insertBefore(form, footerCaption);
        }
        updateScrollButton();
    }

    // Tutup menu geser (layar kecil) lewat logika di layout
    function closeSidebar() {
        if (!backdrop.classList.contains('hidden')) document.getElementById('sidebar-close').click();
    }

    function newChat() {
        stopListening(true);
        currentId = newId();
        clearMessages();
        renderHistory();
        closeSidebar();
        chatArea.scrollTop = 0;
        input.focus();
    }

    function openChat(id) {
        stopListening(true);
        const c = getChat(id);
        if (!c) return;
        currentId = id;
        renderChat(c);
        renderHistory();
        closeSidebar();
    }

    function deleteChat(id) {
        chats = chats.filter(function (c) { return c.id !== id; });
        saveChats();
        if (id === currentId) newChat(); else renderHistory();
    }

    // Kelompok waktu riwayat: Hari ini / Kemarin / 7 hari terakhir / Lebih lama
    function historyGroup(ts) {
        const d = new Date();
        const today = new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
        const DAY = 86400000;
        if (ts >= today) return 'Hari ini';
        if (ts >= today - DAY) return 'Kemarin';
        if (ts >= today - 7 * DAY) return '7 hari terakhir';
        return 'Lebih lama';
    }

    let renamingId = null;   // riwayat yang sedang diganti namanya (input tampil di sidebar)

    function renderHistory() {
        closeHistoryMenu();
        const q = searchQuery.trim().toLowerCase();
        const list = chats.filter(function (c) {
            if (!q) return true;
            return c.title.toLowerCase().includes(q) ||
                c.messages.some(function (m) { return String(m.text).toLowerCase().includes(q); });
        });

        historyList.innerHTML = '';
        if (!list.length) {
            const p = document.createElement('p');
            p.className = 'px-3 py-2 text-sm text-white';
            p.textContent = q ? 'Tidak ada hasil.' : 'Belum ada riwayat.';
            historyList.appendChild(p);
            return;
        }

        let lastGroup = null;
        list.forEach(function (c) {
            const group = historyGroup(c.updated || 0);
            if (group !== lastGroup) {
                lastGroup = group;
                const h = document.createElement('p');
                h.className = 'px-3 pt-3 pb-1 first:pt-0 text-[11px] font-semibold uppercase tracking-wider text-white';
                h.textContent = group;
                historyList.appendChild(h);
            }

            const active = c.id === currentId;
            const row = document.createElement('div');
            row.className = 'hist-row relative flex items-center rounded-lg transition-colors duration-150 ' +
                (active ? 'bg-white/[.12] text-white' : 'text-white hover:bg-white/[.10]');

            if (renamingId === c.id) {
                const inp = document.createElement('input');
                inp.type = 'text';
                inp.maxLength = 60;
                inp.value = c.title;
                inp.setAttribute('aria-label', 'Nama baru riwayat');
                inp.className = 'w-full bg-white/10 text-white text-[14.5px] rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-white/50';
                let done = false;
                function finish(save) {
                    if (done) return;
                    done = true;
                    const v = inp.value.replace(/\s+/g, ' ').trim();
                    if (save && v && v !== c.title) { c.title = v.slice(0, 60); saveChats(); }
                    renamingId = null;
                    renderHistory();
                }
                inp.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') { e.preventDefault(); finish(true); }
                    else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); finish(false); }
                });
                inp.addEventListener('blur', function () { finish(true); });
                row.appendChild(inp);
                historyList.appendChild(row);
                setTimeout(function () { inp.focus(); inp.select(); }, 0);
                return;
            }

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.title = c.title;   // tooltip judul lengkap
            btn.className = 'flex-1 min-w-0 text-left truncate pl-3 pr-9 py-2 text-[14.5px]';
            btn.textContent = c.title;
            if (active) btn.setAttribute('aria-current', 'true');
            btn.addEventListener('click', function () { openChat(c.id); });

            const more = document.createElement('button');
            more.type = 'button';
            more.setAttribute('aria-label', 'Opsi untuk ' + c.title);
            more.setAttribute('aria-haspopup', 'menu');
            more.setAttribute('aria-expanded', 'false');
            more.title = 'Opsi';
            more.className = 'hist-more absolute right-1 p-1.5 rounded-md text-white hover:bg-white/15 transition duration-150';
            more.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>';
            more.addEventListener('click', function (e) {
                e.stopPropagation();
                if (menuFor === c.id) closeHistoryMenu(); else openHistoryMenu(c.id, more);
            });

            row.appendChild(btn);
            row.appendChild(more);
            historyList.appendChild(row);
        });
    }

    // ===== MENU ⋯ RIWAYAT =====
    const historyMenu = document.getElementById('history-menu');
    let menuFor = null, menuAnchor = null;
    function openHistoryMenu(id, anchor) {
        closeHistoryMenu();
        menuFor = id;
        menuAnchor = anchor;
        anchor.setAttribute('aria-expanded', 'true');
        historyMenu.classList.remove('hidden');
        const r = anchor.getBoundingClientRect();
        const mh = historyMenu.offsetHeight, mw = historyMenu.offsetWidth;
        let top = r.bottom + 4;
        if (top + mh > window.innerHeight - 8) top = r.top - mh - 4;
        historyMenu.style.top = Math.max(8, top) + 'px';
        historyMenu.style.left = Math.max(8, Math.min(r.right - mw, window.innerWidth - mw - 8)) + 'px';
        historyMenu.querySelector('button').focus();
    }
    function closeHistoryMenu() {
        if (menuAnchor) menuAnchor.setAttribute('aria-expanded', 'false');
        menuFor = null;
        menuAnchor = null;
        historyMenu.classList.add('hidden');
    }
    historyMenu.addEventListener('click', function (e) {
        const b = e.target.closest('[data-act]');
        if (!b || !menuFor) return;
        const id = menuFor;
        closeHistoryMenu();
        if (b.dataset.act === 'rename') {
            renamingId = id;
            renderHistory();
        } else if (b.dataset.act === 'delete') {
            if (confirm('Hapus riwayat chat ini?')) deleteChat(id);
        }
    });
    document.addEventListener('click', function (e) {
        if (menuFor && !historyMenu.contains(e.target)) closeHistoryMenu();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && menuFor) {
            const a = menuAnchor;
            closeHistoryMenu();
            if (a) a.focus();
        }
    });
    historyList.addEventListener('scroll', closeHistoryMenu, { passive: true });
    window.addEventListener('resize', closeHistoryMenu);

    document.getElementById('new-chat').addEventListener('click', newChat);
    const searchToggle = document.getElementById('search-toggle');
    searchToggle.addEventListener('click', function () {
        const hidden = searchBox.classList.toggle('hidden');
        searchToggle.setAttribute('aria-expanded', hidden ? 'false' : 'true');
        if (hidden) { searchQuery = ''; searchInput.value = ''; renderHistory(); }
        else searchInput.focus();
    });
    searchInput.addEventListener('input', function () { searchQuery = searchInput.value; renderHistory(); });
    renderHistory();

    // ===== INPUT SUARA (Web Speech API, bahasa Indonesia) =====
    const micButton = document.getElementById('mic-button');
    const voiceToast = document.getElementById('voice-toast');
    const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
    const defaultPlaceholder = input.placeholder;
    let recognition = null;
    let listening = false;
    let toastTimer = null;

    function showToast(msg) {
        voiceToast.textContent = msg;
        voiceToast.classList.remove('hidden');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { voiceToast.classList.add('hidden'); }, 4500);
    }

    function setListeningUI(on) {
        listening = on;
        micButton.classList.toggle('listening', on);
        micButton.setAttribute('aria-pressed', on ? 'true' : 'false');
        micButton.setAttribute('aria-label', on ? 'Hentikan rekaman' : 'Mulai bicara');
        micButton.title = on ? 'Hentikan rekaman' : 'Bicara (ketik dengan suara)';
        input.placeholder = on ? 'Mendengarkan... silakan bicara' : defaultPlaceholder;
    }

    // abort = true -> buang sisa hasil (dipakai saat pesan dikirim / pindah chat)
    function stopListening(abort) {
        if (!recognition) return;
        const r = recognition;
        if (abort) { r.onresult = null; r.onerror = null; }
        try { abort ? r.abort() : r.stop(); } catch (e) {}
        if (abort) { recognition = null; setListeningUI(false); }
    }

    function startListening() {
        const rec = new SpeechRec();
        rec.lang = 'id-ID';
        rec.continuous = true;
        rec.interimResults = true;
        rec.maxAlternatives = 1;

        // teks yang sudah ada di kotak dipertahankan, hasil suara ditambahkan di belakangnya
        let base = input.value;
        if (base && !/\s$/.test(base)) base += ' ';

        rec.onresult = function (ev) {
            let finalText = '', interim = '';
            for (let i = 0; i < ev.results.length; i++) {
                const t = ev.results[i][0].transcript;
                if (ev.results[i].isFinal) finalText += t; else interim += t;
            }
            input.value = (base + finalText + interim).slice(0, 2000);
            input.scrollTop = input.scrollHeight;
        };
        rec.onerror = function (ev) {
            if (ev.error === 'not-allowed' || ev.error === 'service-not-allowed') {
                showToast('Izin mikrofon ditolak. Izinkan mikrofon di pengaturan browser, lalu coba lagi.');
            } else if (ev.error === 'audio-capture') {
                showToast('Mikrofon tidak ditemukan. Periksa perangkat Anda.');
            } else if (ev.error === 'network') {
                showToast('Pengenalan suara membutuhkan koneksi internet.');
            } else if (ev.error === 'no-speech') {
                showToast('Suara tidak terdengar. Coba bicara lebih dekat ke mikrofon.');
            }
        };
        rec.onend = function () {
            if (recognition === rec) recognition = null;
            setListeningUI(false);
            input.focus();
        };

        recognition = rec;
        try {
            rec.start();
            setListeningUI(true);
        } catch (e) {
            recognition = null;
            setListeningUI(false);
        }
    }

    if (!SpeechRec) {
        // browser tidak mendukung (mis. Firefox) -> sembunyikan tombol
        micButton.style.display = 'none';
    } else {
        micButton.addEventListener('click', function () {
            if (listening) stopListening(false); else startListening();
        });
        // kalau pengguna mengetik manual saat merekam, hentikan rekaman agar tidak saling menimpa
        input.addEventListener('input', function () { if (listening) stopListening(false); });
    }

    function showTypingIndicator() {
        const wrapper = document.createElement('div');
        wrapper.className = 'flex items-start gap-3 sm:gap-4 msg-in';
        wrapper.id = 'typing-indicator';
        wrapper.innerHTML = AVATAR + `
            <div class="bg-white border border-neutral-200 rounded-2xl rounded-tl-[4px] px-5 py-4 shadow-[0_1px_2px_rgba(31,35,40,0.04)] flex items-center gap-3" role="status">
                <span class="flex items-center gap-1.5" aria-hidden="true">
                    <span class="typing-dot w-2 h-2 bg-tk-700 rounded-full inline-block"></span>
                    <span class="typing-dot w-2 h-2 bg-tk-700 rounded-full inline-block"></span>
                    <span class="typing-dot w-2 h-2 bg-tk-700 rounded-full inline-block"></span>
                </span>
                <span class="text-[14px] text-neutral-600">Asisten sedang menyusun jawaban…</span>
            </div>
        `;
        messagesContainer.appendChild(wrapper);
        scrollToBottom(true);
    }

    function removeTypingIndicator() {
        const el = document.getElementById('typing-indicator');
        if (el) el.remove();
    }

    async function sendMessage(text) {
        const convId = currentId;
        busy = true;
        showTypingIndicator();
        sendButton.disabled = true;

        try {
            const response = await fetch('/api/chat/send', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    chatInput: text,
                    sessionId: convId,
                }),
            });

            const data = await response.json();
            // Permintaan ditolak server (terlalu panjang, terlalu sering, sesi habis): tampilkan alasannya
            const alasan = response.status === 401 || response.status === 419
                ? 'Sesi login berakhir. Muat ulang halaman, lalu masuk lagi.'
                : (response.status === 422 || response.status === 429 ? data.message || null : null);
            const reply = data.reply || alasan || 'Maaf, tidak ada respons dari asisten.';
            // Backend hanya menyertakan "chat_log_id" pada jawaban sukses; tanpa itu = gangguan sistem
            const isError = !response.ok || !Object.prototype.hasOwnProperty.call(data, 'chat_log_id');
            const aiIdx = addToChat(convId, isError
                ? { role: 'ai', text: reply, sources: [], logId: null, error: true }
                : { role: 'ai', text: reply, sources: data.sources || [], logId: data.chat_log_id || null });
            removeTypingIndicator();
            if (convId === currentId) {
                if (isError) appendErrorMessage(alasan, aiIdx);
                else appendAiMessage(reply, data.sources, aiIdx);
            }

        } catch (error) {
            removeTypingIndicator();
            if (convId === currentId) appendErrorMessage('Koneksi terputus. Periksa jaringan Anda, lalu coba lagi.', null);
            console.error(error);
        } finally {
            busy = false;
            sendButton.disabled = false;
            input.focus();
        }
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        const text = input.value.trim();
        if (!text) return;

        stopListening(true);
        const userIdx = addToChat(currentId, { role: 'user', text: text }, text);
        appendUserMessage(text, userIdx);
        input.value = '';
        input.style.height = 'auto';
        sendMessage(text);
    });

    // Enter untuk kirim, Shift+Enter untuk baris baru
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            form.requestSubmit();
        }
    });

    // ===== PANEL DOKUMEN PDF (buka langsung di halaman yang dipilih) =====
    const viewer = {
        el: document.getElementById('pdf-viewer'),
        backdrop: document.getElementById('pdf-backdrop'),
        title: document.getElementById('pdf-title'),
        sub: document.getElementById('pdf-sub'),
        newTab: document.getElementById('pdf-newtab'),
        prev: document.getElementById('pdf-prev'),
        next: document.getElementById('pdf-next'),
        pageInput: document.getElementById('pdf-page'),
        total: document.getElementById('pdf-total'),
        refs: document.getElementById('pdf-refs'),
        body: document.getElementById('pdf-body'),
        canvas: document.getElementById('pdf-canvas'),
        loading: document.getElementById('pdf-loading'),
        error: document.getElementById('pdf-error'),
        errorLink: document.getElementById('pdf-error-link'),
        fileId: null, page: 1, numPages: 0, refPages: [], task: null, lastFocus: null, token: 0,
    };

    // Tab baru -> halaman penampil sendiri (pdf.js) yang PASTI menuju halaman ?page=N.
    // (Penampil PDF bawaan browser sering mengabaikan "#page=N", mis. Edge membuka posisi terakhir.)
    function docUrl(fileId, page) {
        const q = new URLSearchParams({ page: String(page) });
        if (viewer.title.textContent) q.set('title', viewer.title.textContent);
        if (viewer.refPages && viewer.refPages.length > 1) q.set('refs', viewer.refPages.join(','));
        return '/asisten-ai/dokumen/' + encodeURIComponent(fileId) + '?' + q.toString();
    }

    function viewerSetState(state) {   // 'loading' | 'ready' | 'error'
        viewer.loading.classList.toggle('hidden', state !== 'loading');
        viewer.canvas.classList.toggle('hidden', state !== 'ready');
        viewer.error.classList.toggle('hidden', state !== 'error');
    }

    function viewerUpdateChrome() {
        const p = viewer.page, n = viewer.numPages;
        viewer.pageInput.value = p;
        viewer.pageInput.max = n || '';
        viewer.total.textContent = '/ ' + (n || '–');
        viewer.sub.textContent = n ? 'Halaman ' + p + ' dari ' + n : 'Memuat dokumen…';
        viewer.prev.disabled = p <= 1;
        viewer.next.disabled = !n || p >= n;
        viewer.newTab.href = docUrl(viewer.fileId, p);
        viewer.errorLink.href = docUrl(viewer.fileId, p);
        viewer.refs.querySelectorAll('.page-chip').forEach(function (c) {
            const cur = Number(c.dataset.p) === p;
            c.classList.toggle('is-current', cur);
            c.setAttribute('aria-pressed', cur ? 'true' : 'false');
        });
    }

    async function viewerRender() {
        const token = ++viewer.token;
        viewerUpdateChrome();
        if (!window.pdfjsLib) { viewerSetState('error'); return; }
        if (viewer.canvas.classList.contains('hidden')) viewerSetState('loading');
        try {
            if (!pdfDocs[viewer.fileId]) pdfDocs[viewer.fileId] = pdfjsLib.getDocument('/api/chat/doc/' + viewer.fileId).promise;
            const pdf = await pdfDocs[viewer.fileId];
            if (token !== viewer.token) return;
            viewer.numPages = pdf.numPages;
            viewer.page = Math.min(Math.max(viewer.page, 1), pdf.numPages);
            viewerUpdateChrome();

            const pg = await pdf.getPage(viewer.page);
            if (token !== viewer.token) return;
            const base = pg.getViewport({ scale: 1 });
            const cssW = Math.min(viewer.body.clientWidth - 40, 900);
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const vp = pg.getViewport({ scale: (cssW / base.width) * dpr });

            if (viewer.task) { try { viewer.task.cancel(); } catch (e) {} }
            // gambar ke kanvas sementara agar halaman lama tidak berkedip saat berpindah
            const off = document.createElement('canvas');
            off.width = vp.width;
            off.height = vp.height;
            viewer.task = pg.render({ canvasContext: off.getContext('2d'), viewport: vp });
            await viewer.task.promise;
            if (token !== viewer.token) return;
            viewer.canvas.width = off.width;
            viewer.canvas.height = off.height;
            viewer.canvas.style.width = cssW + 'px';
            viewer.canvas.getContext('2d').drawImage(off, 0, 0);
            viewerSetState('ready');
            viewer.body.scrollTop = 0;
        } catch (err) {
            if (err && err.name === 'RenderingCancelledException') return;
            console.warn('Panel PDF gagal:', err);
            if (token !== viewer.token) return;
            delete pdfDocs[viewer.fileId];   // izinkan dicoba ulang saat dibuka lagi
            viewerSetState('error');
        }
    }

    function viewerGo(page) {
        if (!viewer.fileId) return;
        const n = viewer.numPages || Infinity;
        const p = Math.min(Math.max(parseInt(page, 10) || 1, 1), n);
        if (p === viewer.page && !viewer.canvas.classList.contains('hidden')) { viewerUpdateChrome(); return; }
        viewer.page = p;
        viewerRender();
    }

    function openViewer(fileId, page, title, refPages) {
        hidePreview();
        const sameDoc = viewer.fileId === fileId;
        viewer.fileId = fileId;
        viewer.page = Math.max(1, parseInt(page, 10) || 1);
        if (!sameDoc) {
            viewer.numPages = 0;
            viewerSetState('loading');
        }
        viewer.refPages = (refPages && refPages.length ? refPages : [viewer.page]);
        viewer.title.textContent = title || 'Dokumen';
        viewer.title.title = title || '';

        // chip halaman yang dirujuk jawaban, untuk lompat cepat di dalam panel
        viewer.refs.innerHTML = '';
        if (viewer.refPages.length > 1) {
            const lbl = document.createElement('span');
            lbl.className = 'text-[13px] text-neutral-600 mr-0.5';
            lbl.textContent = 'Dirujuk:';
            viewer.refs.appendChild(lbl);
            viewer.refPages.forEach(function (p) {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'page-chip';
                b.dataset.p = p;
                b.textContent = p;
                b.title = 'Ke halaman ' + p;
                b.addEventListener('click', function () { viewerGo(p); });
                viewer.refs.appendChild(b);
            });
        }

        if (viewer.el.getAttribute('aria-hidden') === 'true') {
            viewer.lastFocus = document.activeElement;
            viewer.el.setAttribute('aria-hidden', 'false');
            viewer.backdrop.dataset.show = 'true';
            setTimeout(function () { document.getElementById('pdf-close').focus(); }, 60);
        }
        viewerRender();
    }

    function closeViewer() {
        if (viewer.el.getAttribute('aria-hidden') === 'true') return;
        viewer.token++;
        if (viewer.task) { try { viewer.task.cancel(); } catch (e) {} }
        viewer.el.setAttribute('aria-hidden', 'true');
        viewer.backdrop.dataset.show = 'false';
        if (viewer.lastFocus && document.contains(viewer.lastFocus)) viewer.lastFocus.focus();
    }

    viewer.prev.addEventListener('click', function () { viewerGo(viewer.page - 1); });
    viewer.next.addEventListener('click', function () { viewerGo(viewer.page + 1); });
    viewer.pageInput.addEventListener('change', function () { viewerGo(viewer.pageInput.value); });
    viewer.pageInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); viewerGo(viewer.pageInput.value); }
    });
    document.getElementById('pdf-close').addEventListener('click', closeViewer);
    viewer.backdrop.addEventListener('click', closeViewer);
    document.addEventListener('keydown', function (e) {
        if (viewer.el.getAttribute('aria-hidden') === 'true') return;
        if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); closeViewer(); }
        else if (e.target === viewer.pageInput) return;
        else if (e.key === 'ArrowLeft') viewerGo(viewer.page - 1);
        else if (e.key === 'ArrowRight') viewerGo(viewer.page + 1);
    }, true);
    let viewerResizeTimer = null;
    window.addEventListener('resize', function () {
        if (viewer.el.getAttribute('aria-hidden') === 'true') return;
        clearTimeout(viewerResizeTimer);
        viewerResizeTimer = setTimeout(viewerRender, 200);
    });

    // Klik chip halaman / nama dokumen / link dokumen di dalam jawaban -> panel PDF
    messagesContainer.addEventListener('click', function (e) {
        const el = e.target.closest('[data-open-pdf], a.ref-link[data-file-id]');
        if (!el || !messagesContainer.contains(el)) return;
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) return;   // biarkan buka tab baru
        e.preventDefault();
        const all = String(el.dataset.allPages || el.dataset.pages || el.dataset.page || '1')
            .split(/\D+/).filter(Boolean).map(Number);
        const page = el.dataset.openPdf || el.dataset.page || all[0] || 1;
        openViewer(el.dataset.fileId, page, docTitle(el), Array.from(new Set(all)).sort(function (a, b) { return a - b; }));
    });

    // Pratinjau hanya untuk perangkat dengan mouse (di HP tidak ada hover)
    if (window.matchMedia('(hover: hover)').matches) {
        messagesContainer.addEventListener('mouseover', function (e) {
            const link = e.target.closest('.ref-link');
            if (!link || link === currentLink) return;
            showPreview(link);
            movePreview(e);
        });
        messagesContainer.addEventListener('mousemove', function (e) {
            if (currentLink) movePreview(e);
        });
        messagesContainer.addEventListener('mouseout', function (e) {
            const link = e.target.closest('.ref-link');
            if (link && !link.contains(e.relatedTarget)) hidePreview();
        });
        messagesContainer.addEventListener('click', hidePreview);
        chatArea.addEventListener('scroll', hidePreview);
    }

    // Deep link dari halaman indikator: /asisten-ai?q=... (dev.md §8.3).
    // Pertanyaan hanya diisikan ke kotak input, TIDAK langsung dikirim.
    const prefill = new URLSearchParams(window.location.search).get('q');
    if (prefill) {
        input.value = prefill.slice(0, input.maxLength > 0 ? input.maxLength : 2000);
        input.dispatchEvent(new Event('input'));
    }

    updateEmptyState();
    // Di HP jangan langsung fokus (keyboard akan menutupi layar), kecuali ada pertanyaan terisi
    if (prefill || window.matchMedia('(hover: hover)').matches) {
        input.focus();
        if (prefill) input.setSelectionRange(input.value.length, input.value.length);
    }
})();
</script>

@endverbatim
@endpush
