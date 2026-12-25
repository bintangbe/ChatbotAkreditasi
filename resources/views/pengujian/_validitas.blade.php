{{-- Tab 3: Analisis Relevansi Jawaban — hasil Form UAT Bagian A (+ rekap rating aplikasi bila ada) --}}
@php
    use App\Services\EvaluasiPengujian;

    $dec = fn ($v, $d = 2) => $v === null ? '–' : number_format($v, $d, ',', '.');
    $baris = array_values($rekap['kriteria']);

    $uatA = EvaluasiPengujian::uat('validitas');
    $uatB = EvaluasiPengujian::uat('reliabilitas');
@endphp

@include('pengujian._uat', [
    'uat'    => $uatA,
    'huruf'  => 'A',
    'id'     => 'uat-validitas',
    'sumber' => 'Sumber: Form UAT Bagian A (Google Form), 3–4 Desember 2026. Data diimpor dari hasil form, bukan dari tombol rating aplikasi.',
])

<section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
    <div class="px-4 sm:px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-[17px] font-semibold">Rekapitulasi Penilaian per Responden</h2>
            <p class="text-sm text-gray-500">Rata-rata responden = jumlah {{ $uatA['jumlah_butir'] }} skor responden ÷ {{ $uatA['jumlah_butir'] }}.</p>
        </div>
        <button type="button" data-salin="uat-responden" class="rounded-xl border border-brand-200 text-brand-800 hover:bg-brand-50 px-4 py-2 text-sm font-medium">Salin tabel</button>
    </div>
    <div class="overflow-x-auto">
        <table id="uat-responden" class="w-full text-[15px]">
            <thead class="bg-gray-50 text-left text-sm text-gray-600">
                <tr>
                    <th class="px-4 py-2.5 font-medium">Kode</th>
                    <th class="px-4 py-2.5 font-medium">Jabatan/Peran</th>
                    <th class="px-4 py-2.5 font-medium">Tanggal</th>
                    <th class="px-4 py-2.5 font-medium text-right">Rata-rata Validitas</th>
                    <th class="px-4 py-2.5 font-medium">Status</th>
                    <th class="px-4 py-2.5 font-medium text-right">Rata-rata Reliabilitas</th>
                    <th class="px-4 py-2.5 font-medium">Status</th>
                    <th class="px-4 py-2.5 font-medium">Catatan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 align-top">
                @foreach ($uatA['responden'] as $i => $r)
                    @php $rb = $uatB['responden'][$i] ?? null; @endphp
                    <tr>
                        <td class="px-4 py-2.5 font-medium">{{ $r['kode'] }}</td>
                        <td class="px-4 py-2.5">{{ $r['jabatan'] }}</td>
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ $r['tanggal'] }}</td>
                        <td class="px-4 py-2.5 text-right tabular-nums">{{ EvaluasiPengujian::angkaUat($r['rata']) }}</td>
                        <td class="px-4 py-2.5">{{ $r['kategori'] ?? '–' }}</td>
                        <td class="px-4 py-2.5 text-right tabular-nums">{{ EvaluasiPengujian::angkaUat($rb['rata'] ?? null) }}</td>
                        <td class="px-4 py-2.5">{{ $rb['kategori'] ?? '–' }}</td>
                        <td class="px-4 py-2.5 text-sm text-gray-700 min-w-[16rem]">{{ $r['catatan'] ?: '–' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

@if ($rekap['n'] > 0)
<h2 class="text-[17px] font-semibold pt-2">Rating jawaban dari aplikasi</h2>

<section class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
        <p class="text-sm text-gray-500">Jawaban dinilai</p>
        <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $rekap['n'] }}</p>
    </div>
    <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
        <p class="text-sm text-gray-500">Responden</p>
        <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $penilai }}</p>
        <p class="text-xs text-gray-400">Kaprodi &amp; Tim Akreditasi</p>
    </div>
    <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
        <p class="text-sm text-gray-500">Rata-rata keseluruhan</p>
        <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $dec($rekap['keseluruhan']['rata']) }}</p>
        <p class="text-xs text-gray-400">dari skala 5</p>
    </div>
    <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
        <p class="text-sm text-gray-500">Kategori</p>
        <p class="text-2xl font-bold text-brand-700">{{ $rekap['keseluruhan']['kategori'] ?? '–' }}</p>
        <p class="text-xs text-gray-400 tabular-nums">{{ $rekap['keseluruhan']['persen'] === null ? '' : $dec($rekap['keseluruhan']['persen'], 1) . '% dari skor maksimum' }}</p>
    </div>
</section>

<section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
    <div class="px-4 sm:px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-[17px] font-semibold">Rekapitulasi skor Likert per kriteria</h2>
            <p class="text-sm text-gray-500">Tombol Salin menyalin tabel dalam format yang bisa langsung ditempel ke Word / Excel.</p>
        </div>
        <button type="button" data-salin="tabel-likert" class="rounded-xl border border-brand-200 text-brand-800 hover:bg-brand-50 px-4 py-2 text-sm font-medium">Salin tabel</button>
    </div>
    <div class="overflow-x-auto">
        <table id="tabel-likert" class="w-full text-[15px]">
            <thead class="bg-gray-50 text-left text-sm text-gray-600">
                <tr>
                    <th class="px-4 py-2.5 font-medium">No</th>
                    <th class="px-4 py-2.5 font-medium">Aspek penilaian</th>
                    <th class="px-4 py-2.5 font-medium text-right">n</th>
                    <th class="px-4 py-2.5 font-medium text-right">Rata-rata</th>
                    <th class="px-4 py-2.5 font-medium text-right">Simpangan baku</th>
                    <th class="px-4 py-2.5 font-medium text-right">Persentase</th>
                    <th class="px-4 py-2.5 font-medium">Kategori</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 tabular-nums">
                @foreach ($baris as $i => $k)
                    <tr>
                        <td class="px-4 py-2.5">{{ $i + 1 }}</td>
                        <td class="px-4 py-2.5">{{ $k['label'] }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $k['n'] }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $dec($k['rata']) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $dec($k['sd']) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $k['persen'] === null ? '–' : $dec($k['persen'], 1) . '%' }}</td>
                        <td class="px-4 py-2.5">{{ $k['kategori'] ?? '–' }}</td>
                    </tr>
                @endforeach
                @php $all = $rekap['keseluruhan']; @endphp
                <tr class="font-semibold bg-brand-50/50">
                    <td class="px-4 py-2.5"></td>
                    <td class="px-4 py-2.5">{{ $all['label'] }}</td>
                    <td class="px-4 py-2.5 text-right">{{ $all['n'] }}</td>
                    <td class="px-4 py-2.5 text-right">{{ $dec($all['rata']) }}</td>
                    <td class="px-4 py-2.5 text-right">{{ $dec($all['sd']) }}</td>
                    <td class="px-4 py-2.5 text-right">{{ $all['persen'] === null ? '–' : $dec($all['persen'], 1) . '%' }}</td>
                    <td class="px-4 py-2.5">{{ $all['kategori'] ?? '–' }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="px-4 sm:px-5 py-3 text-xs text-gray-500 border-t border-gray-100">
        Persentase = rata-rata ÷ 5 × 100%. Simpangan baku sampel (n−1). Kategori rata-rata (interval 0,8):
        @foreach (array_reverse(EvaluasiPengujian::KATEGORI_LIKERT) as $j => [$batas, $label])
            {{ $j ? '·' : '' }} {{ $label }} ≥ {{ number_format($batas, 2, ',', '.') }}
        @endforeach
    </p>
</section>

<section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
    <div class="px-4 sm:px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-[17px] font-semibold">Sebaran jawaban responden</h2>
        <button type="button" data-salin="tabel-sebaran" class="rounded-xl border border-brand-200 text-brand-800 hover:bg-brand-50 px-4 py-2 text-sm font-medium">Salin tabel</button>
    </div>
    <div class="overflow-x-auto">
        <table id="tabel-sebaran" class="w-full text-[15px] tabular-nums">
            <thead class="bg-gray-50 text-sm text-gray-600">
                <tr>
                    <th class="px-4 py-2.5 font-medium text-left">Aspek penilaian</th>
                    @foreach ([1 => 'STS', 2 => 'TS', 3 => 'N', 4 => 'S', 5 => 'SS'] as $s => $singkat)
                        <th class="px-4 py-2.5 font-medium text-right" title="Skor {{ $s }}">{{ $s }} ({{ $singkat }})</th>
                    @endforeach
                    <th class="px-4 py-2.5 font-medium text-right">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($baris as $k)
                    <tr>
                        <td class="px-4 py-2.5">{{ $k['label'] }}</td>
                        @foreach ($k['sebaran'] as $jml)
                            <td class="px-4 py-2.5 text-right">{{ $jml }}</td>
                        @endforeach
                        <td class="px-4 py-2.5 text-right">{{ $k['n'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="px-4 sm:px-5 py-3 text-xs text-gray-500 border-t border-gray-100">STS = Sangat Tidak Setuju, TS = Tidak Setuju, N = Netral, S = Setuju, SS = Sangat Setuju.</p>
</section>

<section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
    <h2 class="px-4 sm:px-5 py-4 text-[17px] font-semibold border-b border-gray-100">Rating terbaru</h2>
    <ul class="divide-y divide-gray-100">
        @forelse ($ratings->take(50) as $rt)
            <li class="px-4 sm:px-5 py-3 text-sm">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="font-medium text-[15px]">{{ $rt->user?->name ?? 'Pengguna dihapus' }}</span>
                    <span class="text-gray-500">{{ $rt->user?->roles->pluck('nama')->implode(', ') }}</span>
                    <span class="tabular-nums text-gray-600">Relevansi {{ $rt->skor_relevansi }} · Kejelasan {{ $rt->skor_kejelasan }} · Rujukan {{ $rt->skor_rujukan }}</span>
                    <span class="text-gray-400 sm:ml-auto">{{ $rt->updated_at?->format('d/m/Y H:i') }}</span>
                </div>
                <p class="mt-1 text-gray-600 truncate">Pertanyaan: {{ $rt->chatLog?->pertanyaan ?? '–' }}</p>
                @if ($rt->komentar)
                    <p class="mt-1 italic text-gray-700 break-words">“{{ $rt->komentar }}”</p>
                @endif
            </li>
        @empty
            <li class="px-5 py-10 text-center text-gray-500">
                Belum ada rating. Kaprodi dan Tim Akreditasi dapat menilai setiap jawaban di halaman Tanya Asisten AI (tombol bintang di bawah jawaban).
            </li>
        @endforelse
    </ul>
</section>
@endif

@include('pengujian._salin-script')
