{{--
    Hasil Form UAT satu bagian (dipakai tab Analisis Relevansi Jawaban & Analisis Konsistensi Jawaban).
    Variabel: $uat (EvaluasiPengujian::uat()), $huruf ('A'|'B'), $sumber (teks keterangan), $id (prefix id tabel)
--}}
@php
    use App\Services\EvaluasiPengujian;

    $f = fn ($v) => EvaluasiPengujian::angkaUat($v);
    $all = $uat['keseluruhan'];
    $judulBagian = $uat['bagian'] === 'validitas' ? 'Validitas' : 'Reliabilitas';
    $nadaKategori = function (?string $k) {
        return match (true) {
            $k === null => 'bg-gray-50 text-gray-600 border-gray-200',
            str_starts_with($k, 'Sangat Tidak'), str_starts_with($k, 'Tidak') => 'bg-brand-50 text-brand-800 border-brand-200',
            $k === 'Netral' => 'bg-amber-50 text-amber-800 border-amber-200',
            default => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        };
    };
    $label = [5 => 'Sangat Setuju', 4 => 'Setuju', 3 => 'Netral', 2 => 'Tidak Setuju', 1 => 'Sangat Tidak Setuju'];
@endphp

<section class="space-y-3">
    <div>
        <h2 class="text-[17px] font-semibold">Hasil Form UAT Bagian {{ $huruf }} ({{ $judulBagian }})</h2>
        <p class="text-xs text-gray-500">{{ $sumber }}</p>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
            <p class="text-sm text-gray-500">Responden</p>
            <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $uat['jumlah_responden'] }}</p>
        </div>
        <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
            <p class="text-sm text-gray-500">Penilaian</p>
            <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $all['n'] }}</p>
            <p class="text-xs text-gray-400">{{ $uat['jumlah_butir'] }} butir × {{ $uat['jumlah_responden'] }} responden</p>
        </div>
        <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
            <p class="text-sm text-gray-500">Rata-rata keseluruhan</p>
            <p class="text-2xl font-bold text-brand-700 tabular-nums">{{ $f($all['rata']) }}</p>
            <p class="text-xs text-gray-400 tabular-nums">{{ $all['jumlah'] }} / {{ $all['n'] }} · skala 5</p>
        </div>
        <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
            <p class="text-sm text-gray-500">Kategori</p>
            <p class="text-2xl font-bold text-brand-700">{{ $all['kategori'] ?? '–' }}</p>
        </div>
    </div>
</section>

<section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
    <div class="px-4 sm:px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-[17px] font-semibold">Penilaian {{ strtolower($judulBagian) }} per butir pertanyaan</h2>
            <p class="text-sm text-gray-500">Rata-rata butir = jumlah skor {{ $uat['jumlah_responden'] }} responden ÷ {{ $uat['jumlah_responden'] }}.</p>
        </div>
        <button type="button" data-salin="{{ $id }}-butir" class="rounded-xl border border-brand-200 text-brand-800 hover:bg-brand-50 px-4 py-2 text-sm font-medium">Salin tabel</button>
    </div>
    <div class="overflow-x-auto">
        <table id="{{ $id }}-butir" class="w-full text-[15px]">
            <thead class="bg-gray-50 text-left text-sm text-gray-600">
                <tr>
                    <th class="px-4 py-2.5 font-medium">No</th>
                    <th class="px-4 py-2.5 font-medium">Topik Pertanyaan</th>
                    @foreach ($uat['responden'] as $r)
                        <th class="px-3 py-2.5 font-medium text-center">{{ $r['kode'] }}</th>
                    @endforeach
                    <th class="px-4 py-2.5 font-medium text-right">Rata-rata</th>
                    <th class="px-4 py-2.5 font-medium">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 tabular-nums">
                @foreach ($uat['butir'] as $b)
                    <tr>
                        <td class="px-4 py-2.5">{{ $b['no'] }}</td>
                        <td class="px-4 py-2.5">{{ $b['topik'] }}</td>
                        @foreach ($b['skor'] as $s)
                            <td class="px-3 py-2.5 text-center">{{ $s }}</td>
                        @endforeach
                        <td class="px-4 py-2.5 text-right">{{ $f($b['rata']) }}</td>
                        <td class="px-4 py-2.5">{{ $b['kategori'] ?? '–' }}</td>
                    </tr>
                @endforeach
                <tr class="font-semibold bg-brand-50/50">
                    <td class="px-4 py-2.5" colspan="{{ 2 + $uat['jumlah_responden'] }}">Rata-rata keseluruhan</td>
                    <td class="px-4 py-2.5 text-right">{{ $f($all['rata']) }}</td>
                    <td class="px-4 py-2.5">{{ $all['kategori'] ?? '–' }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="px-4 sm:px-5 py-3 text-xs text-gray-500 border-t border-gray-100">
        Kategori (interval 0,8):
        @foreach (array_reverse(EvaluasiPengujian::KATEGORI_UAT[$uat['bagian']]) as $j => [$batas, $lbl])
            {{ $j ? '·' : '' }} {{ $lbl }} {{ number_format($batas, 2, ',', '.') }}–{{ number_format([1.80, 2.60, 3.40, 4.20, 5.00][$j], 2, ',', '.') }}
        @endforeach
        · Ringkasan butir:
        @foreach (array_filter($uat['jumlah_kategori']) as $lbl => $jml)
            {{ $jml }} {{ $lbl }}{{ $loop->last ? '' : ',' }}
        @endforeach
    </p>
</section>

<div class="grid lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-6 items-start">
    {{-- Diagram batang horizontal rata-rata tiap butir --}}
    <section class="bg-white border border-brand-100 rounded-2xl p-4 sm:p-5">
        <h2 class="text-[17px] font-semibold mb-3">Rata-rata {{ strtolower($judulBagian) }} tiap butir</h2>
        <ul class="space-y-1.5 text-sm">
            @foreach ($uat['butir'] as $b)
                <li class="grid grid-cols-[2rem_minmax(0,1fr)_3rem] sm:grid-cols-[2rem_minmax(0,14rem)_minmax(0,1fr)_3rem] items-center gap-2" title="{{ $b['topik'] }}: {{ $f($b['rata']) }} ({{ $b['kategori'] }})">
                    <span class="text-gray-500 tabular-nums text-right">{{ $b['no'] }}</span>
                    <span class="hidden sm:block truncate text-gray-700">{{ $b['topik'] }}</span>
                    <span class="h-3 rounded-full bg-brand-50 overflow-hidden">
                        <span class="block h-full rounded-full {{ $b['kategori'] === 'Netral' ? 'bg-amber-500' : 'bg-brand-600' }}" style="width: {{ round($b['rata'] / 5 * 100, 1) }}%"></span>
                    </span>
                    <span class="tabular-nums text-gray-700 text-right">{{ $f($b['rata']) }}</span>
                </li>
            @endforeach
        </ul>
        <div class="mt-2 grid grid-cols-[2rem_minmax(0,1fr)_3rem] sm:grid-cols-[2rem_minmax(0,14rem)_minmax(0,1fr)_3rem] gap-2 text-xs text-gray-400" aria-hidden="true">
            <span></span><span class="hidden sm:block"></span>
            <span class="flex justify-between tabular-nums">@foreach (range(0, 5) as $t)<span>{{ $t }}</span>@endforeach</span>
            <span></span>
        </div>
    </section>

    {{-- Sebaran skor --}}
    <section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
        <div class="px-4 sm:px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-[17px] font-semibold">Sebaran skor</h2>
            <button type="button" data-salin="{{ $id }}-sebaran" class="rounded-xl border border-brand-200 text-brand-800 hover:bg-brand-50 px-4 py-2 text-sm font-medium">Salin tabel</button>
        </div>
        <table id="{{ $id }}-sebaran" class="w-full text-[15px] tabular-nums">
            <thead class="bg-gray-50 text-sm text-gray-600">
                <tr>
                    <th class="px-4 py-2.5 font-medium text-left">Skor</th>
                    <th class="px-4 py-2.5 font-medium text-right">Jumlah</th>
                    <th class="px-4 py-2.5 font-medium text-right">Persentase</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($uat['sebaran'] as $skor => $jml)
                    <tr>
                        <td class="px-4 py-2.5">{{ $skor }} <span class="text-sm text-gray-500">({{ $label[$skor] }})</span></td>
                        <td class="px-4 py-2.5 text-right">{{ $jml }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $all['n'] ? number_format($jml / $all['n'] * 100, 1, ',', '.') : '0' }}%</td>
                    </tr>
                @endforeach
                <tr class="font-semibold bg-brand-50/50">
                    <td class="px-4 py-2.5">Total</td>
                    <td class="px-4 py-2.5 text-right">{{ $all['n'] }}</td>
                    <td class="px-4 py-2.5 text-right">100%</td>
                </tr>
            </tbody>
        </table>
    </section>
</div>
