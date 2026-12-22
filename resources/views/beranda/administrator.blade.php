@extends('layouts.app')

@section('title', 'Status Sistem')
@section('breadcrumb', 'Administrator')

@php
    use Illuminate\Support\Carbon;

    $belum      = $basis['belum_terdaftar'];
    $layanan    = \App\Services\StatusSistem::LAYANAN;
    $jumlahOk   = collect(array_keys($layanan))->filter(fn ($k) => $koneksi[$k]['ok'] ?? false)->count();
    $koneksiOk  = $jumlahOk === count($layanan);
    $angka      = fn ($v, $d = 1) => $v === null ? '–' : number_format($v, $d, ',', '.');
    $dariTanggal = now()->subDays(7)->toDateString();
@endphp

@section('content')
<main class="page-scroll flex-1 overflow-y-auto">
    <div class="max-w-[1200px] mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-6">
        @include('layouts.partials.flash')

        {{-- Kartu status utama --}}
        <section class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
            @include('beranda._stat', [
                'label' => 'Pengguna aktif', 'nilai' => $penggunaAktif,
                'ket' => 'dari ' . $penggunaTotal . ' akun', 'href' => route('pengaturan.pengguna'),
            ])

            @include('beranda._stat', [
                'label' => 'Basis pengetahuan',
                'nilai' => $basis['total'] . ' dokumen',
                'ket'   => 'Sinkron terakhir: ' . ($basis['sinkron_terakhir']
                    ? Carbon::parse($basis['sinkron_terakhir'])->timezone(config('app.timezone'))->translatedFormat('d M Y H:i')
                    : 'belum tercatat'),
                'peringatan' => $belum
                    ? count($belum) . ' dokumen belum terdaftar di config/dokumen.php, rujukannya tidak bisa diklik: ' . implode(', ', array_slice($belum, 0, 3)) . (count($belum) > 3 ? ', …' : '')
                    : null,
                'nada'  => $belum ? 'perhatian' : 'normal',
                'href'  => route('dokumen.index'),
            ])

            {{-- Kesehatan koneksi: satu baris status per layanan, bukan satu angka --}}
            <div class="bg-white border {{ $koneksiOk ? 'border-brand-100' : 'border-brand-300' }} rounded-2xl px-4 py-4 sm:px-5 sm:py-5">
                <div class="flex items-start justify-between gap-2">
                    <p class="text-[13px] sm:text-sm text-gray-500">Kesehatan koneksi</p>
                    <a href="{{ route('dashboard', ['cek_ulang' => 1]) }}" class="text-[13px] text-brand-700 hover:underline shrink-0">Cek ulang</a>
                </div>
                <p class="mt-1 text-[22px] sm:text-[28px] font-bold leading-tight {{ $koneksiOk ? 'text-brand-700' : 'text-brand-600' }}">{{ $jumlahOk }}/{{ count($layanan) }} terhubung</p>
                <ul class="mt-2 space-y-1.5 text-[13px]">
                    @foreach ($layanan as $k => $nama)
                        @php $c = $koneksi[$k] ?? ['ok' => false, 'pesan' => 'Belum dicek, klik Cek ulang']; @endphp
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $c['ok'] ? 'bg-emerald-500' : 'bg-brand-600' }}" aria-hidden="true"></span>
                            <span class="min-w-0 break-words">
                                <span class="font-medium">{{ $nama }}:</span>
                                <span class="{{ $c['ok'] ? 'text-gray-500' : 'text-brand-700' }}">{{ $c['pesan'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-gray-400">Dicek {{ Carbon::parse($koneksi['dicek_pada'])->timezone(config('app.timezone'))->format('H:i') }} · disimpan 3 menit</p>
            </div>

        </section>

        {{-- Aktivitas chatbot & Pengujian chatbot terakhir. Ubah ke false untuk menyembunyikannya. --}}
        @php $tampilkanStatistikChatbot = true; @endphp
        @if ($tampilkanStatistikChatbot)
        {{-- Aktivitas chatbot 7 hari --}}
        <section>
            <div class="flex items-baseline justify-between gap-3 mb-3">
                <h2 class="text-[17px] font-semibold">Aktivitas chatbot · 7 hari terakhir</h2>
                <a href="{{ route('chat-log.index', ['dari' => $dariTanggal]) }}" class="text-sm text-brand-700 hover:underline shrink-0">Lihat Log Chatbot</a>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                @include('beranda._stat', [
                    'label' => 'Total pertanyaan', 'nilai' => number_format($chat['total'], 0, ',', '.'),
                    'ket'   => $chat['sukses'] . ' berhasil dijawab',
                ])
                @include('beranda._stat', [
                    'label' => 'Gagal (error)',
                    'nilai' => $chat['persen_gagal'] === null ? '–' : $angka($chat['persen_gagal']) . '%',
                    'ket'   => $chat['gagal'] . ' error · ' . $chat['timeout'] . ' timeout',
                    'nada'  => $chat['gagal'] ? 'perhatian' : 'normal',
                    'href'  => route('chat-log.index', ['dari' => $dariTanggal, 'status' => 'error']),
                ])
                @include('beranda._stat', [
                    'label' => 'Rata-rata waktu respons',
                    'nilai' => $chat['rata_detik'] === null ? '–' : $angka($chat['rata_detik']) . ' dtk',
                    'ket'   => 'dari jawaban sukses',
                ])
                @include('beranda._stat', [
                    'label' => 'Jawaban tanpa rujukan',
                    'nilai' => $chat['tanpa_rujukan'],
                    'ket'   => $chat['sukses']
                        ? $angka($chat['tanpa_rujukan'] / $chat['sukses'] * 100) . '% jawaban sukses · risiko halusinasi'
                        : 'Risiko halusinasi',
                    'nada'  => $chat['tanpa_rujukan'] ? 'perhatian' : 'normal',
                ])
            </div>
        </section>

        {{-- Ringkasan pengujian terakhir (modul Pengujian Chatbot) --}}
        @php
            $ma = $uji['akurasi']['metrik'] ?? null;
            $mr = $uji['reliabilitas']['metrik'] ?? null;
            $persen = fn ($v) => $v === null ? '–' : $angka($v) . '%';
        @endphp
        <section>
            <div class="flex items-baseline justify-between gap-3 mb-3">
                <h2 class="text-[17px] font-semibold">Pengujian chatbot terakhir</h2>
                <a href="{{ route('pengujian.index') }}" class="text-sm text-brand-700 hover:underline shrink-0">Buka Pengujian Chatbot</a>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                @include('beranda._stat', [
                    'label' => 'Akurasi',
                    'nilai' => $ma ? ($ma['akurasi_desimal'] === null ? '–' : $angka($ma['akurasi_desimal'], 2)) : 'Belum diuji',
                    'ket'   => $ma
                        ? 'Run #' . $uji['akurasi']['run']->id . ' · ' . $ma['dinilai'] . '/' . $ma['total'] . ' dinilai'
                        : 'Jalankan uji akurasi',
                    'nada'  => $ma && $ma['dinilai'] < $ma['total'] ? 'perhatian' : 'normal',
                    'href'  => route('pengujian.index', ['tab' => 'akurasi']),
                ])
                @include('beranda._stat', [
                    'label' => 'Skor F1',
                    'nilai' => $ma && $ma['f1_desimal'] !== null ? $angka($ma['f1_desimal'], 2) : '–',
                    'ket'   => $ma ? ($ma['jumlah_negatif'] > 0 ? 'Spesifisitas ' . ($ma['spesifisitas_desimal'] === null ? '–' : $angka($ma['spesifisitas_desimal'], 2)) . ' · ' : '') . 'rujukan tepat ' . ($ma['ketepatan_rujukan_desimal'] === null ? '–' : $angka($ma['ketepatan_rujukan_desimal'], 2)) : 'Dari run akurasi terakhir',
                    'href'  => route('pengujian.index', ['tab' => 'akurasi']),
                ])
                @include('beranda._stat', [
                    'label' => 'Konsistensi rujukan',
                    'nilai' => $mr ? ($mr['konsistensi_desimal'] === null ? '–' : $angka($mr['konsistensi_desimal'], 2)) : 'Belum diuji',
                    'ket'   => $mr ? 'Run #' . $uji['reliabilitas']['run']->id . ' · ' . $mr['n'] . ' ulangan · Jaccard ' . ($mr['rata_jaccard_desimal'] === null ? '–' : $angka($mr['rata_jaccard_desimal'], 2)) : 'Jalankan uji reliabilitas',
                    'href'  => route('pengujian.index', ['tab' => 'reliabilitas']),
                ])
                @include('beranda._stat', [
                    'label' => 'Validitas pengguna',
                    'nilai' => $uji['validitas_uat']['rata'] === null ? 'Belum ada' : $angka($uji['validitas_uat']['rata'], 2) . ' / 5',
                    'ket'   => $uji['validitas_uat']['n'] ? $uji['validitas_uat']['kategori'] . ' · ' . $uji['validitas_uat']['n'] . ' penilaian Form UAT' : 'Hasil Form UAT Bagian A',
                    'href'  => route('pengujian.index', ['tab' => 'validitas']),
                ])
            </div>
        </section>
        @endif

        {{-- Pintasan --}}
        <section>
            <h2 class="text-[17px] font-semibold mb-3">Pintasan</h2>
            @php
                $kartu = 'bg-white border border-brand-100 hover:border-brand-300 rounded-2xl p-4 flex items-center gap-3 transition-colors text-left w-full';
                $ikonKelas = 'w-10 h-10 shrink-0 rounded-xl bg-brand-50 text-brand-700 grid place-items-center';
            @endphp
            <div class="grid sm:grid-cols-2 gap-3">
                <a href="{{ route('dokumen.index') }}#form-unggah" class="{{ $kartu }}">
                    <div class="{{ $ikonKelas }}">@include('layouts.partials.icon', ['name' => 'upload'])</div>
                    <div class="min-w-0">
                        <p class="font-medium text-[15px]">Unggah Dokumen</p>
                        <p class="text-sm text-gray-500 truncate">Tambah file ke Google Drive</p>
                    </div>
                </a>

                {{-- Sinkron = POST, jadi pakai form (sama dengan tombol di halaman Dokumen) --}}
                <form method="POST" action="{{ route('dokumen.sync') }}"
                      onsubmit="const b=this.querySelector('button'); b.disabled=true; b.querySelector('[data-label]').textContent='Menyinkronkan…';">
                    @csrf
                    <button type="submit" class="{{ $kartu }} disabled:opacity-60 disabled:cursor-wait">
                        <div class="{{ $ikonKelas }}">@include('layouts.partials.icon', ['name' => 'database'])</div>
                        <div class="min-w-0">
                            <p class="font-medium text-[15px]" data-label>Sinkron Drive</p>
                            <p class="text-sm text-gray-500 truncate">Samakan database dengan folder Drive</p>
                        </div>
                    </button>
                </form>

                {{-- Pintasan Tanya Asisten AI disembunyikan. Ubah ke true untuk menampilkannya lagi. --}}
                @php $tampilkanAsistenAi = false; @endphp
                @if ($tampilkanAsistenAi)
                <a href="{{ route('asisten-ai') }}" class="{{ $kartu }}">
                    <div class="{{ $ikonKelas }}">@include('layouts.partials.icon', ['name' => 'chat'])</div>
                    <div class="min-w-0">
                        <p class="font-medium text-[15px]">Tanya Asisten AI</p>
                        <p class="text-sm text-gray-500 truncate">Mulai percakapan baru</p>
                    </div>
                </a>
                @endif
            </div>
        </section>
    </div>
</main>
@endsection
