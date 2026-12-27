{{-- Tab 2: Analisis Konsistensi Jawaban — hasil Form UAT Bagian B + uji konsistensi rujukan berulang --}}
@php
    $pct = fn ($v) => $v === null ? '–' : number_format($v, 1, ',', '.') . '%';
    $kelas = 'w-full border border-gray-300 rounded-xl px-3 py-2.5 text-[15px] bg-white focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-100';
@endphp

@include('pengujian._uat', [
    'uat'    => App\Services\EvaluasiPengujian::uat('reliabilitas'),
    'huruf'  => 'B',
    'id'     => 'uat-reliabilitas',
    'sumber' => 'Sumber: Form UAT Bagian B (Google Form), 3–4 Desember 2026.',
])

<h2 class="text-[17px] font-semibold pt-2">Uji konsistensi rujukan (pengujian berulang)</h2>

{{-- Form jalankan --}}
<section class="bg-white border border-brand-100 rounded-2xl p-4 sm:p-5 space-y-4">
    <div>
        <h2 class="text-[17px] font-semibold">Jalankan analisis konsistensi jawaban</h2>
        <p class="text-sm text-gray-500">Kirim satu pertanyaan beberapa kali, atau bandingkan dengan variasi parafrasenya. Setiap kiriman memakai sesi baru, jadi saling independen.</p>
    </div>
    @if ($questions->isEmpty())
        <p class="text-[15px] text-gray-500">Belum ada pertanyaan aktif. Tambahkan dulu di tab <a href="{{ route('pengujian.index', ['tab' => 'akurasi']) }}#bank" class="text-brand-700 hover:underline">Uji Akurasi › Bank pertanyaan</a>.</p>
    @else
        <form id="form-reliabilitas" class="space-y-3">
            <div>
                <label for="r-pertanyaan" class="block text-sm font-medium text-gray-600 mb-1">Pertanyaan dari bank uji</label>
                <select id="r-pertanyaan" name="test_question_id" class="{{ $kelas }}">
                    @foreach ($questions as $q)
                        <option value="{{ $q->id }}">[{{ $q->labelKategori() }}] {{ Str::limit($q->pertanyaan, 140) }}</option>
                    @endforeach
                </select>
            </div>
            <fieldset class="grid sm:grid-cols-2 gap-3">
                <legend class="sr-only">Mode</legend>
                <label class="flex gap-3 rounded-xl border border-gray-300 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/50 p-3 cursor-pointer">
                    <input type="radio" name="mode" value="ulang" checked class="mt-1 accent-brand-700">
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium">Ulangi pertanyaan yang sama</span>
                        <span class="mt-2 flex items-center gap-2 text-sm text-gray-600">
                            <select name="ulang" class="border border-gray-300 rounded-lg px-2 py-1 bg-white">
                                @foreach ([3, 5, 10] as $n)
                                    <option value="{{ $n }}" @selected($n === 5)>{{ $n }}×</option>
                                @endforeach
                            </select>
                            berturut-turut
                        </span>
                    </span>
                </label>
                <label class="flex gap-3 rounded-xl border border-gray-300 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/50 p-3 cursor-pointer">
                    <input type="radio" name="mode" value="parafrase" class="mt-1 accent-brand-700">
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium">Bandingkan parafrase</span>
                        <textarea name="parafrase" rows="3" maxlength="5000" placeholder="Satu variasi pertanyaan per baris (pertanyaan asli otomatis ikut)"
                                  class="mt-2 w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm bg-white focus:outline-none focus:border-brand-600"></textarea>
                    </span>
                </label>
            </fieldset>
            <div class="flex justify-end">
                <button id="btn-reliabilitas" class="inline-flex items-center gap-2 rounded-xl bg-brand-700 hover:bg-brand-800 disabled:opacity-60 text-white font-medium px-5 py-2.5 text-[15px]">
                    @include('layouts.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])
                    Jalankan
                </button>
            </div>
        </form>
    @endif
</section>

@include('pengujian._runner-panel', ['id' => 'runner-reliabilitas'])

@if ($runs->isNotEmpty())
    <section class="bg-white border border-brand-100 rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-end gap-3">
        <form method="GET" class="flex-1 min-w-0">
            <input type="hidden" name="tab" value="reliabilitas">
            <label for="pilih-run-r" class="block text-sm font-medium text-gray-600 mb-1">Run analisis konsistensi jawaban</label>
            <select id="pilih-run-r" name="run" class="{{ $kelas }}" onchange="this.form.submit()">
                @foreach ($runs as $r)
                    <option value="{{ $r->id }}" @selected($run?->id === $r->id)>
                        {{ $r->label() }} · {{ $r->mode === 'parafrase' ? 'parafrase' : $r->jumlah_rencana . '× ulang' }} · {{ Str::limit($r->question?->pertanyaan ?? '(pertanyaan dihapus)', 60) }}
                    </option>
                @endforeach
            </select>
        </form>
        <form method="POST" action="{{ route('pengujian.run.destroy', $run) }}" onsubmit="return confirm('Hapus run #{{ $run->id }}?')">
            @csrf @method('DELETE')
            <button class="rounded-xl border border-gray-300 hover:border-brand-500 hover:text-brand-700 px-4 py-2.5 text-[15px]">Hapus run</button>
        </form>
    </section>

    <section class="space-y-3">
        <div>
            <h2 class="text-[17px] font-semibold">Hasil run #{{ $run->id }}</h2>
            <p class="text-sm text-gray-500 break-words">{{ $run->question?->pertanyaan }}</p>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                <p class="text-sm text-gray-500">Konsistensi rujukan</p>
                <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $metrik['konsistensi_desimal'] === null ? '–' : number_format($metrik['konsistensi_desimal'], 2, ',', '.') }}</p>
                <p class="text-xs text-gray-400">jawaban berhasil dengan himpunan dokumen = mayoritas</p>
            </div>
            <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                <p class="text-sm text-gray-500">Rata-rata kemiripan (Jaccard)</p>
                <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $metrik['rata_jaccard_desimal'] === null ? '–' : number_format($metrik['rata_jaccard_desimal'], 2, ',', '.') }}</p>
                <p class="text-xs text-gray-400">|A∩B| / |A∪B| tiap pasangan</p>
            </div>
            <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                <p class="text-sm text-gray-500">Berhasil dijawab</p>
                <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $metrik['sukses'] }}/{{ $metrik['n'] }}</p>
                <p class="text-xs text-gray-400">error / timeout tidak ikut dihitung</p>
            </div>
            <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                <p class="text-sm text-gray-500">Rata-rata waktu respons</p>
                <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $metrik['rata_durasi'] === null ? '–' : number_format($metrik['rata_durasi'], 1, ',', '.') . ' dtk' }}</p>
            </div>
        </div>

        <div class="bg-white border border-brand-100 rounded-2xl p-4">
            <p class="text-sm font-medium text-gray-600 mb-2">Kemunculan dokumen rujukan</p>
            @if ($metrik['frekuensi'])
                <ul class="space-y-2 text-sm">
                    @foreach ($metrik['frekuensi'] as $doc => $jml)
                        <li class="grid grid-cols-[minmax(0,1fr)_auto] sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] items-center gap-3">
                            <span class="truncate" title="{{ $doc }}">{{ $doc }}</span>
                            <span class="hidden sm:block h-2 rounded-full bg-brand-50 overflow-hidden"><span class="block h-full bg-brand-600" style="width: {{ round($jml / $metrik['sukses'] * 100) }}%"></span></span>
                            <span class="tabular-nums text-gray-600">{{ $jml }}/{{ $metrik['sukses'] }} ({{ $pct($jml / $metrik['sukses'] * 100) }})</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-gray-500">Tidak ada dokumen rujukan terdeteksi di semua jawaban.</p>
            @endif
        </div>

        {{-- Respons berdampingan --}}
        <div class="overflow-x-auto pb-2">
            <div class="grid grid-flow-col auto-cols-[minmax(300px,1fr)] gap-3">
                @foreach ($results as $i => $r)
                    @php $sama = $metrik['sama_modal'][$i] ?? null; @endphp
                    <article class="bg-white border {{ $sama ? 'border-brand-100' : 'border-amber-300' }} rounded-2xl p-4 flex flex-col gap-2 text-sm">
                        <div class="flex items-center gap-2">
                            <span class="font-semibold">{{ $run->mode === 'parafrase' ? ($i === 0 ? 'Asli' : 'Parafrase ' . $i) : 'Ulangan ' . ($i + 1) }}</span>
                            <span class="text-gray-500 tabular-nums">{{ number_format($r->durasi_ms / 1000, 1, ',', '.') }} dtk</span>
                            <span class="ml-auto text-xs font-medium border rounded-full px-2 py-0.5 {{ $sama ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">{{ $sama === null ? 'gagal, tidak dihitung' : ($sama ? 'sama dgn mayoritas' : 'berbeda') }}</span>
                        </div>
                        @if ($run->mode === 'parafrase')
                            <p class="text-gray-600 italic break-words">“{{ $r->pertanyaan_dikirim }}”</p>
                        @endif
                        <div class="whitespace-pre-line break-words bg-gray-50 border border-gray-100 rounded-xl px-3 py-2 h-72 overflow-y-auto">{{ $r->jawaban_aktual ?? '(tidak ada jawaban: ' . $r->status . ')' }}</div>
                        <ul class="flex flex-wrap gap-1.5">
                            @forelse ($r->dokumenRujukan() as $doc)
                                <li class="text-xs border border-sky-200 bg-sky-50 text-sky-800 rounded-full px-2.5 py-0.5">{{ $doc }}</li>
                            @empty
                                <li class="text-xs text-gray-400">tanpa rujukan dokumen</li>
                            @endforelse
                        </ul>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
@endif

@push('scripts')
<script>
(function () {
    const form = document.getElementById('form-reliabilitas');
    if (!form) return;
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        const mode = form.elements['mode'].value;
        const payload = {
            jenis: 'reliabilitas',
            test_question_id: form.elements['test_question_id'].value,
            mode: mode,
            ulang: mode === 'ulang' ? Number(form.elements['ulang'].value) : null,
            parafrase: mode === 'parafrase' ? form.elements['parafrase'].value : null,
        };
        const btn = document.getElementById('btn-reliabilitas');
        btn.disabled = true;
        PengujianRunner.mulai(payload, document.getElementById('runner-reliabilitas'))
            .then(function (ok) { if (ok === false) btn.disabled = false; });
    });
})();
</script>
@endpush

@include('pengujian._salin-script')
