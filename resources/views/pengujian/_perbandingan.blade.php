{{-- Tab 4: Perbandingan Model (satu baris per run uji akurasi) --}}
@php
    $des = fn ($v) => $v === null ? '–' : number_format($v, 2, ',', '.');
    $angka = fn ($v, $d = 0) => $v === null ? '–' : number_format($v, $d, ',', '.');
@endphp

<section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
    <div class="px-4 sm:px-5 py-4 border-b border-gray-100">
        <h2 class="text-[17px] font-semibold">Perbandingan Model</h2>
        <p class="text-sm text-gray-500 mt-0.5">
            Satu baris per run uji akurasi. TP, FP, FN, TN, precision, recall, dan F1 dihitung dengan rumus yang sama dengan tab Uji Akurasi,
            hanya dari jawaban yang sudah dinilai. Untuk membandingkan model, mulai run baru di tab Uji Akurasi dan pilih satu model.
        </p>
    </div>

    @if (!$baris)
        <p class="px-5 py-10 text-center text-gray-500 text-[15px]">Belum ada run uji akurasi.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-[14px]">
                <thead class="bg-gray-50 text-gray-600 text-[12px] uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Run / model</th>
                        <th class="px-3 py-3 font-semibold">Penyedia</th>
                        <th class="px-3 py-3 font-semibold text-right" title="Soal dengan hasil / rencana">Soal</th>
                        <th class="px-3 py-3 font-semibold text-right" title="Hasil berstatus error atau timeout">Gagal</th>
                        <th class="px-3 py-3 font-semibold text-right">TP</th>
                        <th class="px-3 py-3 font-semibold text-right">FP</th>
                        <th class="px-3 py-3 font-semibold text-right">FN</th>
                        <th class="px-3 py-3 font-semibold text-right">TN</th>
                        <th class="px-3 py-3 font-semibold text-right">Precision</th>
                        <th class="px-3 py-3 font-semibold text-right">Recall</th>
                        <th class="px-3 py-3 font-semibold text-right">F1</th>
                        <th class="px-3 py-3 font-semibold text-right" title="Rata-rata waktu respons jawaban sukses, tanpa jeda antarsoal">Waktu</th>
                        <th class="px-3 py-3 font-semibold text-right" title="Rata-rata token masuk / keluar per jawaban sukses (semua panggilan)">Token</th>
                        <th class="px-3 py-3 font-semibold text-right" title="Rata-rata panggilan LLM per jawaban sukses">Panggilan</th>
                        <th class="px-4 py-3 font-semibold text-right" title="Perkiraan bila memakai paket berbayar, dari harga di config/chatbot.php">Biaya / 1.000 tanya</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($baris as $b)
                        @php $m = $b['metrik']; @endphp
                        <tr class="{{ $b['belum_lengkap'] ? 'bg-amber-50/40' : '' }}">
                            <td class="px-4 py-3 min-w-[220px]">
                                <a href="{{ route('pengujian.index', ['tab' => 'akurasi', 'run' => $b['run']->id]) }}" class="font-medium text-brand-800 hover:underline">#{{ $b['run']->id }}</a>
                                <span class="font-medium">{{ $b['model'] }}</span>
                                @if ($b['belum_lengkap'])
                                    <span class="ml-1 text-xs font-medium border rounded-full px-2 py-0.5 bg-amber-50 text-amber-900 border-amber-200"
                                          title="Run belum selesai atau ada jawaban yang belum dinilai">belum lengkap</span>
                                @endif
                                <p class="text-xs text-gray-500">
                                    {{ $b['run']->created_at?->format('d/m/Y H:i') }} · prompt {{ $b['run']->versi_prompt ?? '–' }}
                                    · dinilai {{ $m['dinilai'] }}
                                </p>
                                @if (count($b['model_menjawab']) > 1 || (!$b['run']->model_uji && $b['model_menjawab']))
                                    <p class="text-xs text-gray-500">Dijawab: {{ collect($b['model_menjawab'])->map(fn ($n, $mdl) => "{$mdl} ×{$n}")->implode(', ') }}</p>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-gray-600">{{ $b['penyedia'] }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $b['jumlah_soal'] }}/{{ $b['rencana'] }}</td>
                            <td class="px-3 py-3 text-right tabular-nums" title="{{ $b['terkena_kuota'] ? $b['terkena_kuota'] . ' percobaan lain terkena kuota (tidak dihitung sebagai hasil)' : '' }}">
                                {{ $b['gagal'] }}@if ($b['terkena_kuota'])<span class="text-amber-700"> +{{ $b['terkena_kuota'] }}k</span>@endif
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $m['tp'] }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $m['fp'] }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $m['fn'] }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $m['tn'] }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $des($m['presisi_desimal']) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $des($m['recall_desimal']) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums font-semibold">{{ $des($m['f1_desimal']) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums whitespace-nowrap">{{ $b['rata_detik'] === null ? '–' : $angka($b['rata_detik'], 1) . ' dtk' }}</td>
                            <td class="px-3 py-3 text-right tabular-nums whitespace-nowrap">{{ $angka($b['rata_token_masuk']) }} / {{ $angka($b['rata_token_keluar']) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $angka($b['rata_panggilan'], 1) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $b['biaya_per_1000'] === null ? '–' : 'US$ ' . $angka($b['biaya_per_1000'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 sm:px-5 py-3 border-t border-gray-100 text-xs text-gray-500 space-y-1">
            <p>"+Nk" = percobaan yang terkena batas kuota lalu dikirim ulang; tetap tercatat di Log Chatbot, tidak dihitung sebagai hasil.</p>
            <p>Biaya adalah perkiraan bila memakai paket berbayar, dihitung dari token yang tercatat dan harga per 1 juta token di config/chatbot.php
               (harus dicek ulang di halaman harga resmi). Sistem ini memakai paket gratis. Model ":free" = US$ 0. "–" = data token atau harga tidak ada.</p>
            <p>Run iterasi 1 (workflow lama, sebelum revisi) tidak mencatat model dan token, jadi kolom tersebut kosong.</p>
        </div>
    @endif
</section>
