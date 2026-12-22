@extends('layouts.app')

@section('title', 'Pengujian Chatbot')
@section('breadcrumb', 'Evaluasi')

@php
    $tabs = [
        'akurasi'      => ['Uji Akurasi', 'Bank pertanyaan & confusion matrix'],
        'reliabilitas' => ['Uji Reliabilitas', 'Form UAT Bagian B & uji berulang'],
        'validitas'    => ['Uji Validitas', 'Form UAT Bagian A'],
    ];
@endphp

@section('content')
<main class="page-scroll flex-1 overflow-y-auto">
    <div class="max-w-[1200px] mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-6">
        @include('layouts.partials.flash')

        <nav class="bg-white border border-brand-100 rounded-2xl p-1.5 grid grid-cols-3 gap-1" aria-label="Metode pengujian">
            @foreach ($tabs as $kode => [$judul, $ket])
                <a href="{{ route('pengujian.index', ['tab' => $kode]) }}"
                   class="rounded-xl px-3 py-2.5 text-center sm:text-left transition-colors {{ $tab === $kode ? 'bg-brand-700 text-white' : 'hover:bg-brand-50 text-gray-700' }}"
                   @if ($tab === $kode) aria-current="page" @endif>
                    <span class="block text-[15px] font-semibold">{{ $judul }}</span>
                    <span class="hidden sm:block text-xs {{ $tab === $kode ? 'text-white/80' : 'text-gray-500' }}">{{ $ket }}</span>
                </a>
            @endforeach
        </nav>

        @include('pengujian._' . $tab)
    </div>
</main>
@endsection

@push('scripts')
<script>
/**
 * Runner pengujian: membuat run, lalu mengirim pertanyaan SATU per SATU ke
 * server (tiap request menunggu jawaban n8n), menampilkan progres, dan
 * memuat ulang halaman ke run tsb. setelah selesai.
 * Pemakaian: PengujianRunner.mulai({ jenis, ... }, panelEl)
 */
window.PengujianRunner = (function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const URL_START = @json(route('pengujian.run.start'));
    const URL_ASK = @json(route('pengujian.run.ask', ['run' => '__RUN__']));
    const URL_FINISH = @json(route('pengujian.run.finish', ['run' => '__RUN__']));
    const URL_HASIL = @json(route('pengujian.index'));

    async function post(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body || {}),
        });
        const data = await res.json().catch(function () { return {}; });
        if (!res.ok) {
            const pesan = data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : 'HTTP ' + res.status);
            throw new Error(pesan);
        }
        return data;
    }

    async function mulai(payload, panel) {
        const bar = panel.querySelector('[data-bar]');
        const teks = panel.querySelector('[data-teks]');
        const daftar = panel.querySelector('[data-daftar]');
        const stop = panel.querySelector('[data-stop]');
        let berhenti = false;
        stop.onclick = function () { berhenti = true; stop.disabled = true; stop.textContent = 'Menghentikan…'; };

        panel.hidden = false;
        stop.hidden = false;
        stop.disabled = false;
        stop.textContent = 'Hentikan';
        bar.style.width = '0';
        daftar.innerHTML = '';
        teks.textContent = 'Menyiapkan run…';
        window.onbeforeunload = function () { return 'Pengujian sedang berjalan.'; };

        let run;
        try {
            run = await post(URL_START, payload);
        } catch (e) {
            teks.textContent = 'Gagal memulai: ' + e.message;
            stop.hidden = true;
            window.onbeforeunload = null;
            return false;
        }

        const total = run.items.length;
        for (let i = 0; i < total && !berhenti; i++) {
            const item = run.items[i];
            teks.textContent = 'Mengirim ' + (i + 1) + ' dari ' + total + '…';
            const li = document.createElement('li');
            li.className = 'flex items-start gap-2 text-sm';
            li.innerHTML = '<span class="mt-0.5 shrink-0 w-14 text-xs font-medium text-gray-400">…</span><span class="min-w-0 truncate"></span>';
            li.lastElementChild.textContent = item.pertanyaan;
            daftar.prepend(li);
            const badge = li.firstElementChild;
            try {
                const r = await post(URL_ASK.replace('__RUN__', run.run_id), item);
                const ok = r.status === 'success';
                badge.textContent = ok ? (r.durasi_ms / 1000).toFixed(1) + ' dtk' : r.status;
                badge.className = 'mt-0.5 shrink-0 w-14 text-xs font-medium ' + (ok ? 'text-emerald-700' : 'text-brand-700');
            } catch (e) {
                badge.textContent = 'gagal';
                badge.className = 'mt-0.5 shrink-0 w-14 text-xs font-medium text-brand-700';
                li.title = e.message;
            }
            bar.style.width = Math.round((i + 1) / total * 100) + '%';
        }

        try { await post(URL_FINISH.replace('__RUN__', run.run_id)); } catch (e) { /* run tetap bisa dibuka */ }
        window.onbeforeunload = null;
        teks.textContent = berhenti ? 'Dihentikan. Membuka hasil…' : 'Selesai. Membuka hasil…';
        window.location = URL_HASIL + '?tab=' + payload.jenis + '&run=' + run.run_id;
    }

    return { mulai: mulai };
})();
</script>
@endpush
