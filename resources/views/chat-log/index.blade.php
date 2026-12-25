@extends('layouts.app')

@section('title', 'Log Chatbot')
@section('breadcrumb', 'Asisten AI')

@php
    $kelas = 'w-full border border-gray-300 rounded-xl px-3 py-2.5 text-[15px] bg-white focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-100';
    $labelStatus = ['success' => 'Sukses', 'error' => 'Error', 'timeout' => 'Timeout'];
    $labelSumber = ['chat' => 'Chat pengguna', 'uji_akurasi' => 'Uji akurasi', 'uji_reliabilitas' => 'Analisis konsistensi jawaban', 'uji_manual' => 'Uji manual (terminal)'];
    $labelPenyedia = ['gemini' => 'Gemini', 'openrouter' => 'OpenRouter'];
    $angka = fn ($v) => $v === null ? '–' : number_format($v, 0, ',', '.');
    $warnaStatus = [
        'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        'error'   => 'bg-brand-50 text-brand-800 border-brand-200',
        'timeout' => 'bg-amber-50 text-amber-800 border-amber-200',
    ];
    $durasi = fn ($ms) => $ms === null ? '–' : ($ms >= 1000 ? number_format($ms / 1000, 1, ',', '.') . ' dtk' : (int) $ms . ' ms');

    $total     = (int) $ringkasan->total;
    $persenOk  = $total ? round($ringkasan->sukses / $total * 100) : 0;
@endphp

@section('content')
<main class="page-scroll flex-1 overflow-y-auto">
    <div class="max-w-[1100px] mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-4">
        @include('layouts.partials.flash')

        {{-- Ringkasan (mengikuti filter) --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                <p class="text-sm text-gray-500">Total pertanyaan</p>
                <p class="text-2xl font-semibold tabular-nums">{{ number_format($total, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                <p class="text-sm text-gray-500">Berhasil dijawab</p>
                <p class="text-2xl font-semibold tabular-nums">{{ $persenOk }}%</p>
                <p class="text-xs text-gray-500 tabular-nums">{{ (int) $ringkasan->gagal }} error · {{ (int) $ringkasan->timeout }} timeout</p>
            </div>
            <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                <p class="text-sm text-gray-500">Rata-rata waktu respons</p>
                <p class="text-2xl font-semibold tabular-nums">{{ $durasi($ringkasan->rata_durasi) }}</p>
                <p class="text-xs text-gray-500">dari jawaban sukses</p>
            </div>
            <div class="bg-white border border-brand-100 rounded-2xl px-4 py-3">
                <p class="text-sm text-gray-500">Rata-rata rujukan</p>
                <p class="text-2xl font-semibold tabular-nums">{{ $ringkasan->rata_rujukan === null ? '–' : number_format($ringkasan->rata_rujukan, 1, ',', '.') }}</p>
                <p class="text-xs text-gray-500">per jawaban sukses</p>
            </div>
        </div>

        <form method="GET" class="bg-white border border-brand-100 rounded-2xl p-4 grid sm:grid-cols-2 lg:grid-cols-[repeat(6,minmax(0,1fr))_auto] gap-3 items-end">
            <div>
                <label for="q" class="block text-sm font-medium text-gray-600 mb-1">Cari pertanyaan</label>
                <input id="q" type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Kata kunci…" class="{{ $kelas }}">
            </div>
            <div>
                <label for="user_id" class="block text-sm font-medium text-gray-600 mb-1">Pengguna</label>
                <select id="user_id" name="user_id" class="{{ $kelas }}">
                    <option value="">Semua</option>
                    @foreach ($users as $id => $nama)
                        <option value="{{ $id }}" @selected(($filter['user_id'] ?? null) == $id)>{{ $nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="status" class="block text-sm font-medium text-gray-600 mb-1">Status</label>
                <select id="status" name="status" class="{{ $kelas }}">
                    <option value="">Semua</option>
                    @foreach ($labelStatus as $v => $l)
                        <option value="{{ $v }}" @selected(($filter['status'] ?? null) === $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="sumber" class="block text-sm font-medium text-gray-600 mb-1">Sumber</label>
                <select id="sumber" name="sumber" class="{{ $kelas }}">
                    <option value="">Semua</option>
                    @foreach ($labelSumber as $v => $l)
                        <option value="{{ $v }}" @selected(($filter['sumber'] ?? null) === $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="dari" class="block text-sm font-medium text-gray-600 mb-1">Dari</label>
                <input id="dari" type="date" name="dari" value="{{ $filter['dari'] ?? '' }}" class="{{ $kelas }}">
            </div>
            <div>
                <label for="sampai" class="block text-sm font-medium text-gray-600 mb-1">Sampai</label>
                <input id="sampai" type="date" name="sampai" value="{{ $filter['sampai'] ?? '' }}" class="{{ $kelas }}">
            </div>
            <div class="flex gap-2">
                <button class="flex-1 bg-brand-600 hover:bg-brand-700 text-white text-[15px] font-medium rounded-xl px-5 py-2.5">Terapkan</button>
                @if (array_filter($filter))
                    <a href="{{ route('chat-log.index') }}" class="flex-1 text-center border border-gray-300 hover:bg-gray-50 text-[15px] rounded-xl px-4 py-2.5">Reset</a>
                @endif
            </div>
        </form>

        <p class="text-sm text-gray-500">{{ $log->total() }} percakapan</p>

        @if ($log->isEmpty())
            <div class="bg-white border border-brand-100 rounded-2xl px-6 py-12 text-center text-gray-500 text-[15px]">Belum ada percakapan tercatat.</div>
        @else
            <ul class="space-y-3">
                @foreach ($log as $l)
                    <li class="bg-white border border-brand-100 rounded-2xl px-4 sm:px-5 py-3.5">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="text-xs font-medium border rounded-full px-2.5 py-0.5 {{ $warnaStatus[$l->status] ?? '' }}">{{ $labelStatus[$l->status] ?? $l->status }}</span>
                            <span class="text-sm text-gray-500 tabular-nums">{{ $durasi($l->durasi_ms) }}</span>
                            @if ($l->status === 'success')
                                <span class="text-sm text-gray-500">{{ $l->jumlah_rujukan }} rujukan</span>
                            @endif
                            @if ($l->sumber !== 'chat')
                                <span class="text-xs font-medium border rounded-full px-2.5 py-0.5 bg-violet-50 text-violet-800 border-violet-200">{{ $labelSumber[$l->sumber] ?? $l->sumber }}</span>
                            @endif
                            @if ($l->model)
                                <span class="text-xs text-gray-600" title="Penyedia / model yang menjawab">{{ $labelPenyedia[$l->penyedia] ?? $l->penyedia }} · {{ $l->model }}</span>
                            @endif
                            @if ($l->memakaiCadangan())
                                <span class="text-xs font-medium border rounded-full px-2.5 py-0.5 bg-amber-50 text-amber-900 border-amber-200" title="Model sebelumnya gagal, dijawab oleh model cadangan">memakai cadangan</span>
                            @endif
                            @if ($l->token_masuk !== null || $l->token_keluar !== null)
                                <span class="text-xs text-gray-400 tabular-nums" title="Token masuk / keluar, semua panggilan">{{ $angka($l->token_masuk) }} / {{ $angka($l->token_keluar) }} token</span>
                            @endif
                            @if ($l->versi_prompt)
                                <span class="text-xs text-gray-400">prompt {{ $l->versi_prompt }}</span>
                            @endif
                            <span class="text-sm text-gray-500 sm:ml-auto">{{ $l->user?->name ?? 'Tanpa akun' }} · {{ $l->created_at?->format('d/m/Y H:i') }}</span>
                        </div>

                        <p class="mt-2 text-[15px] font-medium whitespace-pre-line break-words">{{ Str::limit($l->pertanyaan, 300) }}</p>

                        <details class="mt-2">
                            <summary class="cursor-pointer text-sm text-brand-700 hover:underline select-none">
                                {{ $l->status === 'success' ? 'Lihat jawaban' : 'Lihat detail error' }}
                            </summary>
                            <div class="mt-2 space-y-3 text-sm">
                                @if (mb_strlen($l->pertanyaan) > 300)
                                    <div>
                                        <p class="font-medium text-gray-600 mb-1">Pertanyaan lengkap</p>
                                        <p class="whitespace-pre-line break-words">{{ $l->pertanyaan }}</p>
                                    </div>
                                @endif

                                @if ($l->jawaban !== null)
                                    <div>
                                        <p class="font-medium text-gray-600 mb-1">Jawaban</p>
                                        <div class="whitespace-pre-line break-words bg-gray-50 border border-gray-100 rounded-xl px-3 py-2 max-h-96 overflow-y-auto">{{ $l->jawaban }}</div>
                                    </div>
                                @endif

                                @if ($l->rujukan_terdeteksi)
                                    <div>
                                        <p class="font-medium text-gray-600 mb-1">Rujukan terdeteksi</p>
                                        <ul class="flex flex-wrap gap-1.5">
                                            @foreach ($l->rujukan_terdeteksi as $r)
                                                <li class="text-xs border border-sky-200 bg-sky-50 text-sky-800 rounded-full px-2.5 py-0.5">{{ $r }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                @if ($l->jumlah_panggilan !== null)
                                    <div>
                                        <p class="font-medium text-gray-600 mb-1">Rincian proses</p>
                                        <p class="text-gray-700">{{ $l->jumlah_panggilan }} panggilan LLM · {{ $l->jumlah_pencarian ?? '–' }} pencarian dokumen · token masuk {{ $angka($l->token_masuk) }}, keluar {{ $angka($l->token_keluar) }}</p>
                                    </div>
                                @endif

                                @if ($l->percobaan)
                                    <div>
                                        <p class="font-medium text-gray-600 mb-1">Model yang gagal lebih dulu</p>
                                        <ul class="space-y-1 text-xs">
                                            @foreach ($l->percobaan as $p)
                                                <li class="bg-amber-50 border border-amber-100 rounded-lg px-2.5 py-1.5 break-words">
                                                    <span class="font-medium">{{ $p['model'] ?? '-' }}</span>
                                                    · {{ $p['jenis'] ?? '-' }}{{ !empty($p['status']) ? ' HTTP ' . $p['status'] : '' }}
                                                    · {{ $p['detik'] ?? '–' }} dtk · {{ $p['pesan'] ?? '' }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                @if ($l->potongan_diambil)
                                    <div>
                                        <p class="font-medium text-gray-600 mb-1">Potongan dokumen yang diambil ({{ count($l->potongan_diambil) }})</p>
                                        <ul class="flex flex-wrap gap-1.5">
                                            @foreach ($l->potongan_diambil as $p)
                                                <li class="text-xs border border-gray-200 bg-gray-50 text-gray-700 rounded-full px-2.5 py-0.5" title="{{ $p['id'] ?? '' }}">
                                                    {{ preg_replace('/\.pdf$/i', '', (string) ($p['dokumen'] ?? $p['id'] ?? '')) }} h{{ $p['halaman'] ?? '?' }} · {{ number_format((float) ($p['skor'] ?? 0), 3, ',', '') }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                @if ($l->error_message)
                                    <div>
                                        <p class="font-medium text-gray-600 mb-1">Pesan error</p>
                                        <pre class="whitespace-pre-wrap break-all text-xs bg-brand-50 border border-brand-100 text-brand-900 rounded-xl px-3 py-2 max-h-64 overflow-y-auto">{{ $l->error_message }}</pre>
                                    </div>
                                @endif
                            </div>
                        </details>
                    </li>
                @endforeach
            </ul>

            @if ($log->hasPages())
                <nav class="mt-4 flex items-center justify-between gap-3 text-[15px]" aria-label="Halaman">
                    <a href="{{ $log->previousPageUrl() ?? '#' }}" class="px-4 py-2 rounded-xl border {{ $log->onFirstPage() ? 'border-gray-200 text-gray-300 pointer-events-none' : 'border-gray-300 bg-white hover:bg-gray-50' }}">Sebelumnya</a>
                    <span class="text-gray-500">Halaman {{ $log->currentPage() }} dari {{ $log->lastPage() }}</span>
                    <a href="{{ $log->nextPageUrl() ?? '#' }}" class="px-4 py-2 rounded-xl border {{ $log->hasMorePages() ? 'border-gray-300 bg-white hover:bg-gray-50' : 'border-gray-200 text-gray-300 pointer-events-none' }}">Berikutnya</a>
                </nav>
            @endif
        @endif
    </div>
</main>
@endsection
