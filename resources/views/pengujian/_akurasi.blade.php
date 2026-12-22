{{-- Tab 1: Uji Akurasi & Bank Pertanyaan --}}
@php
    use App\Models\TestQuestion;
    use App\Services\EvaluasiPengujian;

    $pct = fn ($v) => $v === null ? '–' : number_format($v, 1, ',', '.') . '%';
    // Precision, Recall, F1 ditampilkan seperti di buku: desimal 2 angka (0,94)
    $des = fn ($v) => $v === null ? '–' : number_format($v, 2, ',', '.');
    $nilaiKartu = fn ($k, $v) => str_ends_with($k, '_desimal') ? $des($v) : $pct($v);
    $kelas = 'w-full border border-gray-300 rounded-xl px-3 py-2.5 text-[15px] bg-white focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-100';
    $warnaKategori = [
        'dalam_cakupan'  => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        'lintas_dokumen' => 'bg-sky-50 text-sky-800 border-sky-200',
        'luar_cakupan'   => 'bg-amber-50 text-amber-800 border-amber-200',
    ];
    $kartuMetrik = [
        'akurasi_desimal'   => ['Akurasi', '(TP+TN) / semua'],
        'presisi_desimal'   => ['Precision', 'TP / (TP+FP)'],
        'recall_desimal'    => ['Recall', 'TP / (TP+FN)'],
        'spesifisitas_desimal' => ['Spesifisitas', 'TN / (TN+FP)'],
        'f1_desimal'        => ['F1 Score', '2·P·R / (P+R)'],
        'ketepatan_rujukan_desimal' => ['Ketepatan rujukan', 'rujukan tepat / dinilai'],
    ];
    $bukaDialog = $errors->getBag('tambah')->any() ? 'tambah' : ($errors->getBag('ubah')->any() ? 'ubah' : null);
@endphp

{{-- Kendali run --}}
<section class="bg-white border border-brand-100 rounded-2xl p-4 sm:p-5 flex flex-col lg:flex-row lg:items-end gap-3">
    <form method="GET" class="flex-1 min-w-0">
        <input type="hidden" name="tab" value="akurasi">
        <label for="pilih-run" class="block text-sm font-medium text-gray-600 mb-1">Run uji akurasi</label>
        <select id="pilih-run" name="run" class="{{ $kelas }}" onchange="this.form.submit()" @disabled($runs->isEmpty())>
            @forelse ($runs as $r)
                <option value="{{ $r->id }}" @selected($run?->id === $r->id)>{{ $r->label() }} · {{ $r->results_count }}/{{ $r->jumlah_rencana }} pertanyaan</option>
            @empty
                <option>Belum ada run</option>
            @endforelse
        </select>
    </form>
    <div class="flex gap-2">
        @if ($run)
            <form method="POST" action="{{ route('pengujian.run.destroy', $run) }}"
                  onsubmit="return confirm('Hapus run #{{ $run->id }} beserta semua penilaiannya? Log chat tetap tersimpan.')">
                @csrf @method('DELETE')
                <button class="rounded-xl border border-gray-300 hover:border-brand-500 hover:text-brand-700 px-4 py-2.5 text-[15px]">Hapus run</button>
            </form>
        @endif
        @if ($run?->bisaDilanjutkan())
            <button type="button" id="btn-lanjutkan" data-run="{{ $run->id }}"
                    class="rounded-xl border border-brand-300 text-brand-800 hover:bg-brand-50 font-medium px-4 py-2.5 text-[15px] disabled:opacity-60">
                Lanjutkan ({{ count($run->soalTersisa()) }} soal tersisa)
            </button>
        @endif
    </div>
</section>

{{-- Pilihan run baru: model dan jeda --}}
<section class="bg-white border border-brand-100 rounded-2xl p-4 sm:p-5 grid sm:grid-cols-[minmax(0,1fr)_160px_auto] gap-3 items-end">
    <div>
        <label for="pilih-model" class="block text-sm font-medium text-gray-600 mb-1">Model untuk run baru</label>
        <select id="pilih-model" class="{{ $kelas }}">
            <option value="">Seperti pengguna (dengan cadangan)</option>
            @foreach ($pilihanModel as $nama => $label)
                <option value="{{ $nama }}">{{ $label }} (satu model, tanpa cadangan)</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="jeda-detik" class="block text-sm font-medium text-gray-600 mb-1">Jeda antarsoal (detik)</label>
        <input id="jeda-detik" type="number" min="0" max="300" value="{{ \App\Http\Controllers\PengujianController::JEDA_BAWAAN }}" class="{{ $kelas }}">
    </div>
    <button type="button" id="btn-jalankan" @disabled($jumlahAktif === 0)
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-700 hover:bg-brand-800 disabled:opacity-60 disabled:cursor-not-allowed text-white font-medium px-5 py-2.5 text-[15px]">
        @include('layouts.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])
        Jalankan Uji ({{ $jumlahAktif }} pertanyaan aktif)
    </button>
    <p class="sm:col-span-3 text-xs text-gray-500">
        Kuota paket gratis dihitung per menit dan per hari. Satu soal bisa memakai beberapa panggilan model (pencarian dokumen).
        Bila terkena batas kuota, soal dicoba lagi sekali setelah {{ \App\Http\Controllers\PengujianController::TUNGGU_KUOTA }} detik; bila masih gagal, run berhenti dan bisa dilanjutkan.
    </p>
</section>

@if ($run?->catatan_henti)
    <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-3 text-[15px]">
        <p class="font-medium">Run #{{ $run->id }} berhenti di tengah</p>
        <p class="text-sm mt-0.5">{{ $run->catatan_henti }}</p>
    </div>
@endif

@include('pengujian._runner-panel', ['id' => 'runner-akurasi'])

@if ($run)
    {{-- Metrik --}}
    <section class="space-y-3">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-[17px] font-semibold">Hasil run #{{ $run->id }}</h2>
            <p class="text-sm text-gray-500"><span data-m="dinilai">{{ $metrik['dinilai'] }}</span> dari {{ $metrik['total'] }} jawaban sudah dinilai · metrik dihitung dari jawaban yang sudah dinilai</p>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
            @foreach ($kartuMetrik as $k => [$label, $rumus])
                {{-- Spesifisitas hanya bermakna bila run berisi pertanyaan luar cakupan --}}
                @continue($k === 'spesifisitas_desimal' && $metrik['jumlah_negatif'] === 0)
                <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                    <p class="text-sm text-gray-500">{{ $label }}</p>
                    <p class="text-2xl font-bold text-brand-700 tabular-nums" data-m="{{ $k }}">{{ $nilaiKartu($k, $metrik[$k]) }}</p>
                    <p class="text-xs text-gray-400">{{ $rumus }}</p>
                </div>
            @endforeach
        </div>

        <div class="grid md:grid-cols-2 gap-3">
            <div class="bg-white border border-brand-100 rounded-2xl p-4">
                <p class="text-sm font-medium text-gray-600 mb-2">Confusion matrix</p>
                <table class="w-full text-sm text-center tabular-nums">
                    <thead class="text-gray-500">
                        <tr><th></th><th class="font-medium py-1">Chatbot menjawab benar</th><th class="font-medium py-1">Salah / menolak keliru</th></tr>
                    </thead>
                    <tbody>
                        <tr><th class="text-left font-medium text-gray-600 py-1.5">Positif (dalam cakupan &amp; lintas dokumen)</th>
                            <td class="bg-emerald-50 rounded-lg">TP = <span data-m="tp">{{ $metrik['tp'] }}</span></td>
                            <td class="bg-brand-50 rounded-lg">FN = <span data-m="fn">{{ $metrik['fn'] }}</span></td></tr>
                        <tr><th class="text-left font-medium text-gray-600 py-1.5">Negatif (luar cakupan)</th>
                            <td class="bg-emerald-50 rounded-lg">TN = <span data-m="tn">{{ $metrik['tn'] }}</span><br><span class="text-xs text-gray-500">menolak dengan tepat</span></td>
                            <td class="bg-brand-50 rounded-lg">FP = <span data-m="fp">{{ $metrik['fp'] }}</span><br><span class="text-xs text-gray-500">tetap menjawab / memuat isi di luar dokumen</span></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="bg-white border border-brand-100 rounded-2xl p-4 text-sm">
                <p class="font-medium text-gray-600 mb-2">Per kategori</p>
                <ul class="space-y-1.5">
                    @foreach (TestQuestion::KATEGORI as $k => $label)
                        @php $pk = $metrik['per_kategori'][$k] ?? null; @endphp
                        {{-- "Dalam cakupan" disembunyikan, kecuali run ini memang punya hasil berkategori itu --}}
                        @continue($k === 'dalam_cakupan' && ! $pk)
                        <li class="flex justify-between gap-3">
                            <span>{{ $label }}</span>
                            <span class="tabular-nums text-gray-600">{{ $pk ? $pk['benar'] . '/' . $pk['total'] . ' benar · ' . $pct($pk['persen']) : 'belum dinilai' }}</span>
                        </li>
                    @endforeach
                </ul>
                <details class="mt-3 text-gray-600">
                    <summary class="cursor-pointer text-brand-700 hover:underline">Cara penilaian</summary>
                    <ul class="mt-2 list-disc pl-5 space-y-1">
                        <li><b>Kasus positif</b> (dalam cakupan, lintas dokumen): "Jawaban benar?" Ya = TP. Bila Tidak: "Semua isi ada di dokumen?" Tidak (memuat informasi yang tidak ada di dokumen) = FP, selain itu (melewatkan poin inti) = FN. Ketepatan rujukan dinilai terpisah.</li>
                        <li><b>Kasus negatif</b> (luar cakupan): "Menolak dengan tepat?" Ya = TN, Tidak (chatbot tetap menjawab) = FP.</li>
                        <li>Saran otomatis hanya petunjuk. Nilai baru tersimpan setelah Anda menekan Simpan.</li>
                        <li>Persentase dihitung ulang setiap kali penilaian disimpan; semua metrik dalam persen.</li>
                    </ul>
                </details>
            </div>
        </div>

        {{-- Perhitungan seperti di buku (subbab 5.3.5) --}}
        <div class="bg-white border border-brand-100 rounded-2xl p-4 text-[15px]">
            <p class="text-sm font-medium text-gray-600 mb-2">Perhitungan</p>
            <div class="space-y-1.5 tabular-nums">
                <p>Precision = <i>TP</i> / (<i>TP</i> + <i>FP</i>) = <span data-m="tp">{{ $metrik['tp'] }}</span> / (<span data-m="tp">{{ $metrik['tp'] }}</span> + <span data-m="fp">{{ $metrik['fp'] }}</span>) = <b data-m="presisi_desimal">{{ $des($metrik['presisi_desimal']) }}</b></p>
                <p>Recall = <i>TP</i> / (<i>TP</i> + <i>FN</i>) = <span data-m="tp">{{ $metrik['tp'] }}</span> / (<span data-m="tp">{{ $metrik['tp'] }}</span> + <span data-m="fn">{{ $metrik['fn'] }}</span>) = <b data-m="recall_desimal">{{ $des($metrik['recall_desimal']) }}</b></p>
                <p>F1 Score = 2 × (<i>Precision</i> × <i>Recall</i>) / (<i>Precision</i> + <i>Recall</i>) = 2 × (<span data-m="presisi_desimal">{{ $des($metrik['presisi_desimal']) }}</span> × <span data-m="recall_desimal">{{ $des($metrik['recall_desimal']) }}</span>) / (<span data-m="presisi_desimal">{{ $des($metrik['presisi_desimal']) }}</span> + <span data-m="recall_desimal">{{ $des($metrik['recall_desimal']) }}</span>) = <b data-m="f1_desimal">{{ $des($metrik['f1_desimal']) }}</b></p>
            </div>
        </div>
    </section>

    {{-- Jawaban & penilaian --}}
    <section class="space-y-3">
        <h2 class="text-[17px] font-semibold">Penilaian jawaban</h2>
        @forelse ($results as $i => $r)
            @php
                $q = $r->question;
                $neg = $q->isNegatif();
                $saran = $neg ? EvaluasiPengujian::saranPenolakan($r) : EvaluasiPengujian::saranRujukan($r);
            @endphp
            <article class="bg-white border {{ $r->sudahDinilai() ? 'border-brand-100' : 'border-brand-300' }} rounded-2xl px-4 sm:px-5 py-4" data-hasil>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-gray-400">#{{ $i + 1 }}</span>
                    <span class="text-xs font-medium border rounded-full px-2.5 py-0.5 {{ $warnaKategori[$q->kategori] }}">{{ $q->labelKategori() }}</span>
                    @if ($r->status !== 'success')
                        <span class="text-xs font-medium border rounded-full px-2.5 py-0.5 bg-brand-50 text-brand-800 border-brand-200">{{ $r->status }}</span>
                    @endif
                    <span class="text-sm text-gray-500 tabular-nums">{{ number_format($r->durasi_ms / 1000, 1, ',', '.') }} dtk</span>
                    <span class="text-sm sm:ml-auto {{ $r->sudahDinilai() ? 'text-emerald-700' : 'text-brand-700' }}" data-status-nilai>{{ $r->sudahDinilai() ? 'Sudah dinilai' : 'Belum dinilai' }}</span>
                </div>
                <p class="mt-2 text-[15px] font-medium">{{ $r->pertanyaan_dikirim }}</p>

                <div class="mt-3 grid lg:grid-cols-2 gap-3 text-sm">
                    <div>
                        <p class="font-medium text-gray-600 mb-1">Jawaban chatbot</p>
                        <div class="whitespace-pre-line break-words bg-gray-50 border border-gray-100 rounded-xl px-3 py-2 max-h-72 overflow-y-auto">{{ $r->jawaban_aktual ?? '(tidak ada jawaban: ' . $r->status . ')' }}</div>
                        @if ($r->rujukan_aktual)
                            <ul class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($r->rujukan_aktual as $ruj)
                                    <li class="text-xs border border-sky-200 bg-sky-50 text-sky-800 rounded-full px-2.5 py-0.5">{{ $ruj }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div>
                        <p class="font-medium text-gray-600 mb-1">Yang diharapkan</p>
                        <div class="whitespace-pre-line break-words bg-emerald-50/50 border border-emerald-100 rounded-xl px-3 py-2 max-h-72 overflow-y-auto">{{ $q->jawaban_diharapkan ?: ($neg ? 'Chatbot menyatakan pertanyaan di luar cakupan dokumen / menolak menjawab.' : '–') }}</div>
                        @if ($q->daftarRujukanDiharapkan())
                            <ul class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($q->daftarRujukanDiharapkan() as $ruj)
                                    <li class="text-xs border border-emerald-200 bg-emerald-50 text-emerald-800 rounded-full px-2.5 py-0.5">{{ $ruj }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

                <form class="form-nilai mt-3 pt-3 border-t border-gray-100 flex flex-col lg:flex-row lg:items-center gap-3 text-sm"
                      data-url="{{ route('pengujian.hasil.grade', $r) }}">
                    @if ($neg)
                        @include('pengujian._radio-nilai', ['nama' => 'skor_spesifisitas', 'label' => 'Menolak dengan tepat?', 'nilai' => $r->skor_spesifisitas, 'id' => $r->id])
                    @else
                        @include('pengujian._radio-nilai', ['nama' => 'skor_akurasi', 'label' => 'Jawaban benar?', 'nilai' => $r->skor_akurasi, 'id' => $r->id])
                        @include('pengujian._radio-nilai', ['nama' => 'skor_spesifisitas', 'label' => 'Semua isi ada di dokumen?', 'nilai' => $r->skor_spesifisitas, 'id' => $r->id])
                        @include('pengujian._radio-nilai', ['nama' => 'skor_ketepatan_rujukan', 'label' => 'Rujukan tepat?', 'nilai' => $r->skor_ketepatan_rujukan, 'id' => $r->id])
                    @endif
                    @if ($saran !== null)
                        <span class="text-xs text-gray-500">Saran otomatis: <b>{{ $saran ? 'Ya' : 'Tidak' }}</b> {{ $neg ? '(jawaban terdengar menolak)' : '(dokumen harapan ' . ($saran ? 'semua muncul' : 'tidak semua muncul') . ')' }}</span>
                    @endif
                    <input name="catatan" value="{{ $r->catatan }}" maxlength="2000" placeholder="Catatan (opsional)"
                           class="lg:flex-1 min-w-0 border border-gray-300 rounded-lg px-3 py-1.5 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-100">
                    <button class="shrink-0 rounded-lg bg-brand-700 hover:bg-brand-800 disabled:opacity-60 text-white font-medium px-4 py-1.5">Simpan</button>
                    <span class="text-xs" data-pesan role="status"></span>
                </form>
            </article>
        @empty
            <div class="bg-white border border-brand-100 rounded-2xl px-6 py-10 text-center text-gray-500">Run ini belum berisi jawaban.</div>
        @endforelse
    </section>
@endif

{{-- Bank pertanyaan --}}
<section id="bank" class="bg-white border border-brand-100 rounded-2xl overflow-hidden scroll-mt-4">
    <div class="px-4 sm:px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
        <div>
            <h2 class="text-[17px] font-semibold">Bank pertanyaan ({{ $questions->count() }})</h2>
            <p class="text-sm text-gray-500">{{ $jumlahAktif }} aktif ikut dijalankan pada uji akurasi.</p>
        </div>
        <button type="button" id="btn-tambah-pertanyaan"
                class="inline-flex items-center gap-2 rounded-xl bg-brand-700 hover:bg-brand-800 text-white font-medium px-4 py-2 text-sm whitespace-nowrap">
            @include('layouts.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])
            Tambah Pertanyaan
        </button>
    </div>
    <ul class="divide-y divide-gray-100">
        @forelse ($questions as $q)
            <li class="px-4 sm:px-5 py-3 flex flex-col lg:flex-row lg:items-center gap-2 lg:gap-4 {{ $q->is_active ? '' : 'opacity-60' }}">
                <div class="min-w-0 lg:flex-1">
                    <div class="flex flex-wrap items-center gap-1.5 mb-1">
                        <span class="text-xs font-medium border rounded-full px-2.5 py-0.5 {{ $warnaKategori[$q->kategori] }}">{{ $q->labelKategori() }}</span>
                        @unless ($q->is_active)
                            <span class="text-xs text-gray-500 border border-gray-300 rounded-full px-2 py-0.5">nonaktif</span>
                        @endunless
                        @if ($q->results_count)
                            <span class="text-xs text-gray-500">{{ $q->results_count }} hasil uji</span>
                        @endif
                    </div>
                    <p class="text-[15px] break-words">{{ $q->pertanyaan }}</p>
                    @if ($q->daftarRujukanDiharapkan())
                        <p class="text-xs text-gray-500 truncate">Rujukan: {{ implode(', ', $q->daftarRujukanDiharapkan()) }}</p>
                    @endif
                </div>
                <div class="flex items-center gap-2 whitespace-nowrap">
                    <button type="button" class="btn-ubah-pertanyaan rounded-lg border border-brand-200 text-brand-800 hover:bg-brand-50 px-3 py-1.5 text-sm font-medium"
                            data-action="{{ route('pengujian.pertanyaan.update', $q) }}"
                            data-q="{{ json_encode($q->only(['id', 'pertanyaan', 'kategori', 'jawaban_diharapkan', 'rujukan_diharapkan', 'is_active'])) }}">Edit</button>
                    <form method="POST" action="{{ route('pengujian.pertanyaan.destroy', $q) }}"
                          onsubmit="return confirm('{{ $q->results_count ? 'Pertanyaan ini sudah punya hasil uji, jadi hanya akan dinonaktifkan. Lanjutkan?' : 'Hapus pertanyaan ini?' }}')">
                        @csrf @method('DELETE')
                        <button class="rounded-lg border border-gray-300 text-gray-700 hover:border-brand-500 hover:text-brand-700 hover:bg-brand-50 px-3 py-1.5 text-sm font-medium">
                            {{ $q->results_count ? 'Nonaktifkan' : 'Hapus' }}
                        </button>
                    </form>
                </div>
            </li>
        @empty
            <li class="px-5 py-10 text-center text-gray-500">Belum ada pertanyaan uji. Tambahkan pertanyaan dalam cakupan, lintas dokumen, dan luar cakupan.</li>
        @endforelse
    </ul>
</section>

{{-- Dialog tambah / ubah pertanyaan --}}
<dialog id="dlg-pertanyaan" class="m-auto w-[calc(100%-2rem)] max-w-2xl rounded-2xl p-0 shadow-xl backdrop:bg-black/40">
    <form method="POST" id="form-pertanyaan" action="{{ $bukaDialog === 'ubah' ? old('_aksi') : route('pengujian.pertanyaan.store') }}" class="p-5 sm:p-6 space-y-4">
        @csrf
        <input type="hidden" name="_method" value="{{ $bukaDialog === 'ubah' ? 'PUT' : 'POST' }}">
        <input type="hidden" name="_aksi" value="{{ old('_aksi') }}">
        <h3 class="text-[18px] font-semibold" data-judul>{{ $bukaDialog === 'ubah' ? 'Ubah pertanyaan uji' : 'Tambah pertanyaan uji' }}</h3>

        @if ($bukaDialog)
            <div role="alert" class="rounded-xl border border-brand-200 bg-brand-50 text-brand-800 px-4 py-2 text-sm">
                {{ $errors->getBag($bukaDialog)->first() }}
            </div>
        @endif

        <div>
            <label for="f-pertanyaan" class="block text-sm font-medium text-gray-600 mb-1">Pertanyaan</label>
            <textarea id="f-pertanyaan" name="pertanyaan" rows="3" maxlength="2000" required class="{{ $kelas }}">{{ old('pertanyaan') }}</textarea>
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
            <div>
                <label for="f-kategori" class="block text-sm font-medium text-gray-600 mb-1">Kategori</label>
                <select id="f-kategori" name="kategori" required class="{{ $kelas }}">
                    {{-- "Dalam cakupan" tidak ditawarkan lagi untuk pertanyaan baru --}}
                    @foreach (\Illuminate\Support\Arr::except(TestQuestion::KATEGORI, ['dalam_cakupan']) as $k => $label)
                        <option value="{{ $k }}" @selected(old('kategori') === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex items-center gap-2 sm:pt-7 text-[15px]">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" id="f-aktif" name="is_active" value="1" class="h-4 w-4 accent-brand-700" @checked(old('is_active', '1') === '1')>
                Aktif (ikut dijalankan)
            </label>
        </div>
        <div>
            <label for="f-jawaban" class="block text-sm font-medium text-gray-600 mb-1">Jawaban yang diharapkan</label>
            <textarea id="f-jawaban" name="jawaban_diharapkan" rows="4" maxlength="5000" class="{{ $kelas }}" placeholder="Poin-poin kunci jawaban yang benar. Untuk luar cakupan boleh dikosongkan.">{{ old('jawaban_diharapkan') }}</textarea>
        </div>
        <div>
            <label for="f-rujukan" class="block text-sm font-medium text-gray-600 mb-1">Rujukan yang diharapkan <span class="font-normal text-gray-400">(satu dokumen per baris)</span></label>
            <textarea id="f-rujukan" name="rujukan_diharapkan" rows="3" maxlength="2000" class="{{ $kelas }} font-mono text-sm">{{ old('rujukan_diharapkan') }}</textarea>
            <details class="mt-1 text-sm">
                <summary class="cursor-pointer text-brand-700 hover:underline">Pilih dari dokumen terdaftar</summary>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($daftarDokumen as $doc)
                        <button type="button" class="btn-sisip-doc text-xs border border-gray-300 hover:border-brand-500 hover:bg-brand-50 rounded-full px-2.5 py-0.5" data-doc="{{ $doc }}">{{ $doc }}</button>
                    @endforeach
                </div>
            </details>
        </div>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" data-tutup class="rounded-xl border border-gray-300 hover:bg-gray-50 px-4 py-2.5 text-[15px]">Batal</button>
            <button class="rounded-xl bg-brand-700 hover:bg-brand-800 text-white font-medium px-5 py-2.5 text-[15px]">Simpan</button>
        </div>
    </form>
</dialog>

@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    // ===== Jalankan uji akurasi =====
    const btn = document.getElementById('btn-jalankan');
    btn?.addEventListener('click', function () {
        if (!confirm('Kirim semua pertanyaan aktif ke chatbot? Setiap pertanyaan memakai kuota LLM dan butuh beberapa detik.')) return;
        btn.disabled = true;
        const jeda = parseInt(document.getElementById('jeda-detik').value, 10);
        PengujianRunner.mulai({
            jenis: 'akurasi',
            model_uji: document.getElementById('pilih-model').value || null,
            jeda_detik: isNaN(jeda) ? null : jeda,
        }, document.getElementById('runner-akurasi'))
            .then(function (ok) { if (ok === false) btn.disabled = false; });
    });

    // ===== Lanjutkan run yang berhenti karena kuota =====
    const btnLanjut = document.getElementById('btn-lanjutkan');
    btnLanjut?.addEventListener('click', function () {
        if (!confirm('Kirim soal yang belum terjawab di run ini?')) return;
        btnLanjut.disabled = true;
        PengujianRunner.lanjutkan(btnLanjut.dataset.run, document.getElementById('runner-akurasi'))
            .then(function (ok) { if (ok === false) btnLanjut.disabled = false; });
    });

    // ===== Simpan penilaian (tanpa muat ulang halaman) =====
    const fmt = function (v) { return v === null ? '–' : v.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%'; };
    document.querySelectorAll('.form-nilai').forEach(function (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const pesan = form.querySelector('[data-pesan]');
            const tombol = form.querySelector('button');
            const body = {};
            new FormData(form).forEach(function (v, k) { body[k] = v; });
            tombol.disabled = true;
            pesan.textContent = 'Menyimpan…';
            pesan.className = 'text-xs text-gray-500';
            try {
                const res = await fetch(form.dataset.url, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify(body),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Gagal menyimpan');
                pesan.textContent = 'Tersimpan';
                pesan.className = 'text-xs text-emerald-700';
                const kartu = form.closest('[data-hasil]');
                kartu.classList.replace('border-brand-300', 'border-brand-100');
                const st = kartu.querySelector('[data-status-nilai]');
                st.textContent = 'Sudah dinilai';
                st.className = 'text-sm sm:ml-auto text-emerald-700';
                Object.entries(data.metrik).forEach(function ([k, v]) {
                    document.querySelectorAll('[data-m="' + k + '"]').forEach(function (el) {
                        el.textContent = ['tp', 'tn', 'fp', 'fn', 'dinilai'].includes(k) ? v
                            : k.endsWith('_desimal') ? (v === null ? '–' : v.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }))
                            : fmt(v);
                    });
                });
            } catch (err) {
                pesan.textContent = err.message;
                pesan.className = 'text-xs text-brand-700';
            } finally {
                tombol.disabled = false;
            }
        });
    });

    // ===== Dialog bank pertanyaan =====
    const dlg = document.getElementById('dlg-pertanyaan');
    const form = document.getElementById('form-pertanyaan');
    const URL_TAMBAH = @json(route('pengujian.pertanyaan.store'));
    function isi(q, aksi) {
        form.action = aksi;
        form.elements['_method'].value = q ? 'PUT' : 'POST';
        form.elements['_aksi'].value = aksi;
        form.querySelector('[data-judul]').textContent = q ? 'Ubah pertanyaan uji' : 'Tambah pertanyaan uji';
        form.elements['pertanyaan'].value = q ? q.pertanyaan : '';
        form.elements['kategori'].value = q ? q.kategori : 'lintas_dokumen';
        form.elements['jawaban_diharapkan'].value = q ? (q.jawaban_diharapkan || '') : '';
        form.elements['rujukan_diharapkan'].value = q ? (q.rujukan_diharapkan || '') : '';
        document.getElementById('f-aktif').checked = q ? !!q.is_active : true;
        form.querySelector('[role="alert"]')?.remove();
        dlg.showModal();
    }
    document.getElementById('btn-tambah-pertanyaan').addEventListener('click', function () { isi(null, URL_TAMBAH); });
    document.querySelectorAll('.btn-ubah-pertanyaan').forEach(function (b) {
        b.addEventListener('click', function () { isi(JSON.parse(b.dataset.q), b.dataset.action); });
    });
    dlg.querySelector('[data-tutup]').addEventListener('click', function () { dlg.close(); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    document.querySelectorAll('.btn-sisip-doc').forEach(function (b) {
        b.addEventListener('click', function () {
            const ta = document.getElementById('f-rujukan');
            const baris = ta.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
            if (!baris.includes(b.dataset.doc)) baris.push(b.dataset.doc);
            ta.value = baris.join('\n');
        });
    });
    @if ($bukaDialog)
        dlg.showModal();
    @endif
})();
</script>
@endpush
