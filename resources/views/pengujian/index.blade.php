@extends('layouts.app')

@section('title', 'Pengujian Chatbot')
@section('breadcrumb', 'Evaluasi')

@php
    $tabs = [
        'akurasi'      => ['Uji Akurasi', 'Bank pertanyaan & confusion matrix'],
        'reliabilitas' => ['Uji Reliabilitas', 'Form UAT Bagian B & uji berulang'],
        'validitas'    => ['Uji Validitas', 'Form UAT Bagian A'],
        'perbandingan' => ['Perbandingan Model', 'Metrik akurasi per model'],
    ];
@endphp

@section('content')
<main class="page-scroll flex-1 overflow-y-auto">
    <div class="max-w-[1200px] mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-6">
        @include('layouts.partials.flash')

        <nav class="bg-white border border-brand-100 rounded-2xl p-1.5 grid grid-cols-2 lg:grid-cols-4 gap-1" aria-label="Metode pengujian">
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
 * server (tiap request menunggu jawaban chatbot), menampilkan progres, dan
 * memuat ulang halaman ke run tsb. setelah selesai.
 *
 * Kuota gratis dihitung per menit dan per hari, jadi:
 *  - ada jeda antarsoal (jeda_detik run; tidak ikut dihitung sebagai waktu respons
 *    karena waktu respons diukur di server),
 *  - bila server membalas status "kuota" (HTTP 429), tunggu 60 detik lalu coba sekali lagi,
 *  - bila masih "kuota", run dihentikan dengan catatan dan bisa dilanjutkan nanti.
 *
 * Pemakaian: PengujianRunner.mulai({ jenis, model_uji, jeda_detik, ... }, panelEl)
 *            PengujianRunner.lanjutkan(runId, jenis, panelEl)
 */
window.PengujianRunner = (function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const URL_START = @json(route('pengujian.run.start'));
    const URL_ASK = @json(route('pengujian.run.ask', ['run' => '__RUN__']));
    const URL_FINISH = @json(route('pengujian.run.finish', ['run' => '__RUN__']));
    const URL_RESUME = @json(route('pengujian.run.resume', ['run' => '__RUN__']));
    const URL_STOP = @json(route('pengujian.run.stop', ['run' => '__RUN__']));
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

    // Tunggu sambil menampilkan hitung mundur; berhenti lebih cepat bila tombol Hentikan ditekan
    function tunggu(detik, teks, awalan, dihentikan) {
        return new Promise(function (selesai) {
            let sisa = detik;
            (function detak() {
                if (sisa <= 0 || dihentikan()) return selesai();
                teks.textContent = awalan + ' (' + sisa + ' dtk)…';
                sisa--;
                setTimeout(detak, 1000);
            })();
        });
    }

    function siapkanPanel(panel) {
        const el = {
            bar: panel.querySelector('[data-bar]'),
            teks: panel.querySelector('[data-teks]'),
            daftar: panel.querySelector('[data-daftar]'),
            stop: panel.querySelector('[data-stop]'),
            berhenti: false,
        };
        el.stop.onclick = function () { el.berhenti = true; el.stop.disabled = true; el.stop.textContent = 'Menghentikan…'; };
        panel.hidden = false;
        el.stop.hidden = false;
        el.stop.disabled = false;
        el.stop.textContent = 'Hentikan';
        el.bar.style.width = '0';
        el.daftar.innerHTML = '';
        el.teks.textContent = 'Menyiapkan run…';
        window.onbeforeunload = function () { return 'Pengujian sedang berjalan.'; };
        return el;
    }

    async function jalankan(run, el) {
        const total = run.items.length;
        const dihentikan = function () { return el.berhenti; };
        let alasanHenti = null;

        for (let i = 0; i < total && !el.berhenti; i++) {
            const item = run.items[i];
            const li = document.createElement('li');
            li.className = 'flex items-start gap-2 text-sm';
            li.innerHTML = '<span class="mt-0.5 shrink-0 w-14 text-xs font-medium text-gray-400">…</span><span class="min-w-0 truncate"></span>';
            li.lastElementChild.textContent = item.pertanyaan;
            el.daftar.prepend(li);
            const badge = li.firstElementChild;

            let r = null;
            for (let coba = 1; coba <= 2 && !el.berhenti; coba++) {
                el.teks.textContent = 'Mengirim ' + (i + 1) + ' dari ' + total + (coba > 1 ? ' (coba lagi)' : '') + '…';
                try {
                    r = await post(URL_ASK.replace('__RUN__', run.run_id), item);
                } catch (e) {
                    r = { status: 'gagal', pesan: e.message };
                }
                if (r.status !== 'kuota' || coba === 2) break;
                badge.textContent = 'kuota';
                await tunggu(run.tunggu_kuota, el.teks, 'Kuota model penuh (HTTP 429). Menunggu lalu mencoba sekali lagi', dihentikan);
            }
            if (!r) break; // dihentikan saat menunggu

            if (r.status === 'kuota') {
                badge.textContent = 'kuota';
                badge.className = 'mt-0.5 shrink-0 w-14 text-xs font-medium text-amber-700';
                alasanHenti = 'Kuota model habis (HTTP 429) pada soal ' + (i + 1) + ' dari ' + total
                    + ', juga setelah menunggu ' + run.tunggu_kuota + ' detik. Kemungkinan kuota harian sudah habis; lanjutkan run ini nanti atau besok.';
                break;
            }

            const ok = r.status === 'success';
            badge.textContent = ok ? (r.durasi_ms / 1000).toFixed(1) + ' dtk' : (r.status === 'gagal' ? 'gagal' : r.status);
            badge.className = 'mt-0.5 shrink-0 w-14 text-xs font-medium ' + (ok ? 'text-emerald-700' : 'text-brand-700');
            if (r.pesan) li.title = r.pesan;
            el.bar.style.width = Math.round((i + 1) / total * 100) + '%';

            // Jeda antarsoal (tidak ikut waktu respons yang diukur server)
            if (i < total - 1 && run.jeda_detik > 0) {
                await tunggu(run.jeda_detik, el.teks, 'Jeda antarsoal', dihentikan);
            }
        }

        window.onbeforeunload = null;

        if (alasanHenti) {
            // Run TIDAK ditandai selesai, supaya bisa dilanjutkan dari soal yang belum terjawab
            try { await post(URL_STOP.replace('__RUN__', run.run_id), { alasan: alasanHenti }); } catch (e) { /* tetap tampilkan pesan */ }
            el.stop.hidden = true;
            el.teks.textContent = alasanHenti + ' Membuka run…';
            setTimeout(function () { window.location = URL_HASIL + '?tab=' + run.jenis + '&run=' + run.run_id; }, 6000);
            return;
        }

        try { await post(URL_FINISH.replace('__RUN__', run.run_id)); } catch (e) { /* run tetap bisa dibuka */ }
        el.teks.textContent = el.berhenti ? 'Dihentikan. Membuka hasil…' : 'Selesai. Membuka hasil…';
        window.location = URL_HASIL + '?tab=' + run.jenis + '&run=' + run.run_id;
    }

    async function mulai(payload, panel) {
        const el = siapkanPanel(panel);
        let run;
        try {
            run = await post(URL_START, payload);
        } catch (e) {
            el.teks.textContent = 'Gagal memulai: ' + e.message;
            el.stop.hidden = true;
            window.onbeforeunload = null;
            return false;
        }
        await jalankan(run, el);
    }

    async function lanjutkan(runId, panel) {
        const el = siapkanPanel(panel);
        let run;
        try {
            run = await post(URL_RESUME.replace('__RUN__', runId));
        } catch (e) {
            el.teks.textContent = 'Gagal melanjutkan: ' + e.message;
            el.stop.hidden = true;
            window.onbeforeunload = null;
            return false;
        }
        await jalankan(run, el);
    }

    return { mulai: mulai, lanjutkan: lanjutkan };
})();
</script>
@endpush
