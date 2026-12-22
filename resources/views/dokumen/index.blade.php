@extends('layouts.app')

@section('title', 'Dokumen')
@section('breadcrumb', 'Unggah ke Google Drive')

@section('content')
@php
    // Buka lagi dialog Edit bila validasi edit gagal (data lama dikirim balik oleh Laravel)
    $bukaEdit = ($errors->getBag('edit')->any() && old('edit_id'))
        ? ['id' => (int) old('edit_id'), 'judul' => old('edit_title')]
        : null;
@endphp
<main class="page-scroll flex-1 overflow-y-auto">
    <div class="max-w-[1200px] mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-6">

        @include('layouts.partials.flash')

        @can('kelola-dokumen')
        {{-- ===== FORM UNGGAH ===== --}}
        <section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
            <h2 class="px-4 sm:px-5 py-4 text-[17px] font-semibold border-b border-gray-100">Unggah Dokumen</h2>

            <form id="form-unggah" method="POST" action="{{ route('dokumen.store') }}" enctype="multipart/form-data" novalidate
                  class="px-4 sm:px-5 py-5 space-y-4">
                @csrf

                <div>
                    <label for="title" class="block text-sm font-medium text-gray-700 mb-1">Judul dokumen</label>
                    <input id="title" name="title" type="text" maxlength="255" value="{{ old('title') }}" required
                           class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-[15px] focus:outline-none focus:ring-2 focus:ring-brand-300 focus:border-brand-500"
                           placeholder="Contoh: Laporan Evaluasi Diri 2026">
                    <p id="err-title" class="hidden mt-1 text-sm text-brand-700"></p>
                </div>

                <div>
                    <label for="file" class="block text-sm font-medium text-gray-700 mb-1">File</label>
                    <input id="file" name="file" type="file" required
                           accept=".pdf,application/pdf"
                           class="block w-full text-[15px] text-gray-700 rounded-xl border border-gray-300 bg-white
                                  file:mr-3 file:border-0 file:bg-brand-50 file:text-brand-800 file:font-medium file:px-4 file:py-2.5 file:cursor-pointer hover:file:bg-brand-100">
                    <p class="mt-1 text-[13px] text-gray-500">Format : PDF</p>
                    <p id="err-file" class="hidden mt-1 text-sm text-brand-700"></p>
                </div>

                <div class="flex items-center gap-3">
                    <button id="btn-unggah" type="submit"
                            class="inline-flex items-center gap-2 rounded-xl bg-brand-700 hover:bg-brand-800 disabled:opacity-70 disabled:cursor-not-allowed text-white font-medium px-5 py-2.5 text-[15px] transition-colors">
                        <svg id="spin-unggah" class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span id="label-unggah">Unggah ke Google Drive</span>
                    </button>
                    <p id="status-unggah" class="hidden text-sm text-gray-500" role="status">Sedang mengunggah, jangan tutup halaman ini…</p>
                </div>
            </form>
        </section>
        @endcan

        {{-- ===== RIWAYAT ===== --}}
        <section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
            <div class="px-4 sm:px-5 py-4 border-b border-gray-100 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h2 class="text-[17px] font-semibold">Riwayat Dokumen ({{ $total }})</h2>
                    @if ($q !== '')
                        <p class="text-[13px] text-gray-500">{{ $documents->total() }} hasil untuk “{{ $q }}”</p>
                    @endif
                </div>

                <div class="flex flex-col sm:flex-row gap-2 sm:items-center">
                    {{-- Pencarian --}}
                    <form method="GET" action="{{ route('dokumen.index') }}" class="flex items-center gap-2" role="search">
                        <div class="relative">
                            <span class="absolute inset-y-0 left-3 flex items-center text-gray-400 pointer-events-none">
                                @include('layouts.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4'])
                            </span>
                            <input type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Cari judul, nama file, pengunggah"
                                   class="w-full sm:w-72 rounded-xl border border-gray-300 pl-9 pr-3 py-2 text-[14.5px] focus:outline-none focus:ring-2 focus:ring-brand-300 focus:border-brand-500">
                        </div>
                        <button type="submit" class="rounded-xl border border-brand-200 text-brand-800 hover:bg-brand-50 px-3.5 py-2 text-sm font-medium">Cari</button>
                        @if ($q !== '')
                            <a href="{{ route('dokumen.index') }}" class="text-sm text-brand-700 hover:underline whitespace-nowrap">Reset</a>
                        @endif
                    </form>

                    @can('kelola-dokumen')
                    {{-- Sinkronkan dengan isi folder Drive --}}
                    <form id="form-sinkron" method="POST" action="{{ route('dokumen.sync') }}">
                        @csrf
                        <button id="btn-sinkron" type="submit"
                                class="inline-flex items-center gap-2 rounded-xl bg-brand-700 hover:bg-brand-800 disabled:opacity-70 disabled:cursor-not-allowed text-white font-medium px-4 py-2 text-sm transition-colors whitespace-nowrap">
                            <svg id="ikon-sinkron" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/>
                            </svg>
                            <span id="label-sinkron">Sinkronkan Drive</span>
                        </button>
                    </form>
                    <button id="btn-muat-semua" type="button"
                            class="inline-flex items-center gap-2 rounded-xl border border-brand-200 text-brand-800 hover:bg-brand-50 disabled:opacity-70 disabled:cursor-not-allowed font-medium px-4 py-2 text-sm whitespace-nowrap"
                            title="Muat ulang {{ count($idMuatSemua) }} dokumen resmi (config/dokumen.php) ke basis pengetahuan chatbot, satu per satu">
                        <span id="label-muat-semua">Muat semua ({{ count($idMuatSemua) }})</span>
                    </button>
                    @endcan
                </div>
            </div>

            @can('kelola-dokumen')
            <p id="status-muat" class="hidden px-4 sm:px-5 py-2.5 text-sm border-b border-gray-100 bg-gray-50 text-gray-700" role="status"></p>
            @endcan

            <div class="overflow-x-auto">
                <table class="w-full text-left text-[14.5px]">
                    <thead class="bg-gray-50 text-gray-600 text-[13px] uppercase tracking-wide">
                        <tr>
                            <th class="px-4 sm:px-5 py-3 font-semibold">Dokumen</th>
                            <th class="px-4 py-3 font-semibold whitespace-nowrap">Ukuran</th>
                            <th class="px-4 py-3 font-semibold whitespace-nowrap">Diunggah oleh</th>
                            <th class="px-4 py-3 font-semibold whitespace-nowrap">Waktu</th>
                            <th class="px-4 py-3 font-semibold whitespace-nowrap">Basis pengetahuan</th>
                            @can('kelola-dokumen')
                                <th class="px-4 sm:px-5 py-3 font-semibold text-right">Aksi</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($documents as $doc)
                            <tr>
                                <td class="px-4 sm:px-5 py-3.5 min-w-[240px]">
                                    <a href="{{ $doc->google_drive_link }}" target="_blank" rel="noopener noreferrer"
                                       class="inline-flex items-start gap-1.5 font-medium text-brand-800 hover:text-brand-600 hover:underline"
                                       title="Buka di Google Drive">
                                        <span>{{ $doc->title }}</span>
                                        <span class="mt-0.5 shrink-0">@include('layouts.partials.icon', ['name' => 'external', 'class' => 'h-3.5 w-3.5'])</span>
                                    </a>
                                    <p class="text-[13px] text-gray-500 break-all">{{ $doc->file_name }}</p>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap text-gray-600">{{ $doc->file_size > 0 ? $doc->ukuranTampil() : '—' }}</td>
                                <td class="px-4 py-3.5 whitespace-nowrap text-gray-600">
                                    @if ($doc->uploader)
                                        {{ $doc->uploader->name }}
                                    @else
                                        <span class="text-gray-400 italic">Langsung di Google Drive</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap text-gray-600">{{ $doc->created_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                                <td class="px-4 py-3.5 min-w-[180px] text-[13px]">
                                    @php $dimuatPada = $doc->dimuat_pada?->timezone(config('app.timezone'))->format('d M Y H:i'); @endphp
                                    @switch($doc->statusBasis())
                                        @case(\App\Models\Document::BASIS_DIMUAT)
                                            <span class="inline-block rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 px-2 py-0.5 font-medium">Dimuat</span>
                                            <p class="mt-1 text-gray-500 whitespace-nowrap">{{ $dimuatPada }} · {{ $doc->jumlah_potongan }} potongan</p>
                                            @break
                                        @case(\App\Models\Document::BASIS_PERLU_ULANG)
                                            <span class="inline-block rounded-full bg-amber-50 text-amber-900 border border-amber-200 px-2 py-0.5 font-medium">Perlu dimuat ulang</span>
                                            <p class="mt-1 text-gray-500 whitespace-nowrap">File di Drive berubah sejak {{ $dimuatPada }}</p>
                                            @break
                                        @case(\App\Models\Document::BASIS_GAGAL)
                                            <span class="inline-block rounded-full bg-brand-50 text-brand-800 border border-brand-200 px-2 py-0.5 font-medium">Gagal</span>
                                            <p class="mt-1 text-gray-600 break-words max-w-[280px]" title="{{ $doc->galat_muat }}">{{ \Illuminate\Support\Str::limit($doc->galat_muat, 160) }}</p>
                                            @if ($dimuatPada)
                                                <p class="mt-0.5 text-gray-400 whitespace-nowrap">Versi {{ $dimuatPada }} masih dipakai</p>
                                            @endif
                                            @break
                                        @default
                                            <span class="inline-block rounded-full bg-gray-100 text-gray-600 border border-gray-200 px-2 py-0.5 font-medium">Belum dimuat</span>
                                    @endswitch
                                </td>
                                @can('kelola-dokumen')
                                <td class="px-4 sm:px-5 py-3.5">
                                    <div class="flex items-center justify-end gap-2 whitespace-nowrap">
                                        <button type="button"
                                                class="btn-muat inline-flex items-center gap-1.5 rounded-lg border border-brand-200 text-brand-800 hover:bg-brand-50 disabled:opacity-60 disabled:cursor-not-allowed px-3 py-1.5 text-sm font-medium"
                                                data-id="{{ $doc->id }}" data-judul="{{ $doc->title }}"
                                                title="Muat dokumen ini ke basis pengetahuan chatbot">
                                            Muat
                                        </button>
                                        <button type="button"
                                                class="btn-edit inline-flex items-center gap-1.5 rounded-lg border border-brand-200 text-brand-800 hover:bg-brand-50 px-3 py-1.5 text-sm font-medium"
                                                data-id="{{ $doc->id }}"
                                                data-judul="{{ $doc->title }}"
                                                data-action="{{ route('dokumen.update', $doc) }}">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/></svg>
                                            Edit
                                        </button>
                                        <button type="button"
                                                class="btn-hapus inline-flex items-center gap-1.5 rounded-lg border border-gray-300 text-gray-700 hover:border-brand-500 hover:text-brand-700 hover:bg-brand-50 px-3 py-1.5 text-sm font-medium"
                                                data-judul="{{ $doc->title }}"
                                                data-action="{{ route('dokumen.destroy', $doc) }}">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                                @endcan
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-gray-500">
                                    @if ($q !== '')
                                        Tidak ada dokumen yang cocok dengan “{{ $q }}”.
                                    @else
                                        Belum ada dokumen. Unggah dokumen baru atau klik “Sinkronkan Drive” untuk mengambil isi folder Google Drive.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($documents->hasPages())
                <div class="px-4 sm:px-5 py-3 border-t border-gray-100 flex justify-between text-sm">
                    <a href="{{ $documents->previousPageUrl() ?? '#' }}" class="{{ $documents->onFirstPage() ? 'text-gray-300 pointer-events-none' : 'text-brand-700 hover:underline' }}">Sebelumnya</a>
                    <span class="text-gray-500">{{ $documents->currentPage() }} / {{ $documents->lastPage() }}</span>
                    <a href="{{ $documents->nextPageUrl() ?? '#' }}" class="{{ $documents->hasMorePages() ? 'text-brand-700 hover:underline' : 'text-gray-300 pointer-events-none' }}">Berikutnya</a>
                </div>
            @endif
        </section>
    </div>
</main>

@can('kelola-dokumen')
{{-- ===== DIALOG EDIT ===== --}}
<dialog id="dlg-edit" class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl p-0 shadow-xl backdrop:bg-black/40">
    <form id="form-edit" method="POST" action="#" enctype="multipart/form-data" novalidate>
        @csrf
        @method('PUT')
        <input type="hidden" name="edit_id" id="edit-id" value="{{ old('edit_id') }}">

        <h3 class="px-5 py-4 text-[17px] font-semibold border-b border-gray-100">Edit Dokumen</h3>

        <div class="px-5 py-5 space-y-4">
            @if ($errors->getBag('edit')->any())
                <div role="alert" class="rounded-xl border border-brand-200 bg-brand-50 text-brand-800 px-3.5 py-2.5 text-sm">
                    @foreach ($errors->getBag('edit')->all() as $e)
                        <p>{{ $e }}</p>
                    @endforeach
                </div>
            @endif

            <div>
                <label for="edit-title" class="block text-sm font-medium text-gray-700 mb-1">Judul dokumen</label>
                <input id="edit-title" name="edit_title" type="text" maxlength="255" required
                       class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-[15px] focus:outline-none focus:ring-2 focus:ring-brand-300 focus:border-brand-500">
                <p class="mt-1 text-[13px] text-gray-500">Nama file di Google Drive ikut diperbarui mengikuti judul ini.</p>
                <p id="err-edit-title" class="hidden mt-1 text-sm text-brand-700"></p>
            </div>

            <div>
                <label for="edit-file" class="block text-sm font-medium text-gray-700 mb-1">Ganti file <span class="font-normal text-gray-400">(opsional)</span></label>
                <input id="edit-file" name="edit_file" type="file" accept=".pdf,application/pdf"
                       class="block w-full text-[15px] text-gray-700 rounded-xl border border-gray-300 bg-white
                              file:mr-3 file:border-0 file:bg-brand-50 file:text-brand-800 file:font-medium file:px-4 file:py-2.5 file:cursor-pointer hover:file:bg-brand-100">
                <p class="mt-1 text-[13px] text-gray-500">Kosongkan jika hanya ingin mengubah judul. Format : PDF</p>
                <p id="err-edit-file" class="hidden mt-1 text-sm text-brand-700"></p>
            </div>
        </div>

        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" data-tutup class="rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 px-4 py-2 text-sm font-medium">Batal</button>
            <button id="btn-simpan-edit" type="submit"
                    class="inline-flex items-center gap-2 rounded-xl bg-brand-700 hover:bg-brand-800 disabled:opacity-70 disabled:cursor-not-allowed text-white font-medium px-4 py-2 text-sm">
                <svg id="spin-edit" class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span id="label-edit">Simpan perubahan</span>
            </button>
        </div>
    </form>
</dialog>

{{-- ===== DIALOG HAPUS ===== --}}
<dialog id="dlg-hapus" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl p-0 shadow-xl backdrop:bg-black/40">
    <form id="form-hapus" method="POST" action="#">
        @csrf
        @method('DELETE')

        <h3 class="px-5 py-4 text-[17px] font-semibold border-b border-gray-100">Hapus Dokumen?</h3>
        <div class="px-5 py-5 text-[15px] text-gray-700 space-y-2">
            <p>Dokumen <strong id="hapus-judul" class="break-words"></strong> akan dihapus <strong>permanen</strong> dari Google Drive, dari database, dan dari basis pengetahuan chatbot.</p>
            <p class="text-sm text-gray-500">Tindakan ini tidak dapat dibatalkan.</p>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" data-tutup class="rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 px-4 py-2 text-sm font-medium">Batal</button>
            <button id="btn-konfirmasi-hapus" type="submit"
                    class="inline-flex items-center gap-2 rounded-xl bg-brand-700 hover:bg-brand-800 disabled:opacity-70 disabled:cursor-not-allowed text-white font-medium px-4 py-2 text-sm">
                <svg id="spin-hapus" class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span id="label-hapus">Ya, hapus</span>
            </button>
        </div>
    </form>
</dialog>
@endcan
@endsection

@push('scripts')
<script>
(function () {
    const MAKS_BYTE = {{ \App\Http\Controllers\DocumentController::MAKS_KB }} * 1024;
    const EKSTENSI  = ['pdf'];
    const BUKA_EDIT = @json($bukaEdit);

    function $(id) { return document.getElementById(id); }

    function tampilError(el, pesan) {
        if (!el) return;
        el.textContent = pesan || '';
        el.classList.toggle('hidden', !pesan);
    }

    // Validasi judul wajib diisi
    function cekJudul(input, errEl) {
        const pesan = input.value.trim() === '' ? 'Judul dokumen wajib diisi.' : '';
        tampilError(errEl, pesan);
        return pesan === '';
    }

    // Validasi file: ekstensi, ukuran, tidak kosong. Bila $wajib = false, boleh tidak memilih file.
    function cekFile(input, errEl, wajib) {
        const f = input.files[0];
        let pesan = '';

        if (!f) {
            pesan = wajib ? 'Pilih file yang akan diunggah.' : '';
        } else {
            const ext = (f.name.split('.').pop() || '').toLowerCase();
            if (!EKSTENSI.includes(ext)) {
                pesan = 'Format file harus PDF.';
            } else if (f.size > MAKS_BYTE) {
                pesan = 'Ukuran file maksimal ' + (MAKS_BYTE / 1048576) + ' MB.';
            } else if (f.size === 0) {
                pesan = 'File kosong, pilih file lain.';
            }
        }

        tampilError(errEl, pesan);
        return pesan === '';
    }

    function kunciTombol(tombol, spin, label, teks) {
        tombol.disabled = true;
        if (spin) spin.classList.remove('hidden');
        if (label) label.textContent = teks;
    }

    // ===== Form unggah =====
    const formUnggah = $('form-unggah');
    if (formUnggah) {
        const judul = $('title'), berkas = $('file');

        judul.addEventListener('input', function () { cekJudul(judul, $('err-title')); });
        berkas.addEventListener('change', function () { cekFile(berkas, $('err-file'), true); });

        formUnggah.addEventListener('submit', function (e) {
            // Jangan pakai && agar kedua pesan error tampil sekaligus
            const okJudul = cekJudul(judul, $('err-title'));
            const okFile  = cekFile(berkas, $('err-file'), true);

            if (!okJudul || !okFile) {
                e.preventDefault();
                return;
            }

            kunciTombol($('btn-unggah'), $('spin-unggah'), $('label-unggah'), 'Mengunggah…');
            $('status-unggah').classList.remove('hidden');
        });
    }

    // ===== Sinkronkan Drive =====
    const formSinkron = $('form-sinkron');
    if (formSinkron) {
        formSinkron.addEventListener('submit', function () {
            kunciTombol($('btn-sinkron'), null, $('label-sinkron'), 'Menyinkronkan…');
            $('ikon-sinkron').classList.add('animate-spin');
        });
    }

    // ===== Dialog (Edit & Hapus) =====
    const dlgEdit  = $('dlg-edit');
    const dlgHapus = $('dlg-hapus');

    [dlgEdit, dlgHapus].forEach(function (dlg) {
        if (!dlg) return;
        // Klik pada latar gelap (di luar kartu) menutup dialog
        dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
        dlg.querySelectorAll('[data-tutup]').forEach(function (b) {
            b.addEventListener('click', function () { dlg.close(); });
        });
    });

    function bukaDialogEdit(tombol, judulPakai) {
        $('form-edit').action = tombol.dataset.action;
        $('edit-id').value    = tombol.dataset.id;
        $('edit-title').value = judulPakai !== undefined && judulPakai !== null ? judulPakai : tombol.dataset.judul;
        $('edit-file').value  = '';
        tampilError($('err-edit-title'), '');
        tampilError($('err-edit-file'), '');
        dlgEdit.showModal();
        $('edit-title').focus();
    }

    if (dlgEdit) {
        document.querySelectorAll('.btn-edit').forEach(function (b) {
            b.addEventListener('click', function () { bukaDialogEdit(b); });
        });

        const judulEdit = $('edit-title'), fileEdit = $('edit-file');
        judulEdit.addEventListener('input', function () { cekJudul(judulEdit, $('err-edit-title')); });
        fileEdit.addEventListener('change', function () { cekFile(fileEdit, $('err-edit-file'), false); });

        $('form-edit').addEventListener('submit', function (e) {
            const okJudul = cekJudul(judulEdit, $('err-edit-title'));
            const okFile  = cekFile(fileEdit, $('err-edit-file'), false);

            if (!okJudul || !okFile) {
                e.preventDefault();
                return;
            }

            kunciTombol($('btn-simpan-edit'), $('spin-edit'), $('label-edit'), 'Menyimpan…');
        });

        // Validasi server gagal -> buka lagi dialog dengan isian sebelumnya
        if (BUKA_EDIT) {
            const tombol = document.querySelector('.btn-edit[data-id="' + BUKA_EDIT.id + '"]');
            if (tombol) bukaDialogEdit(tombol, BUKA_EDIT.judul);
        }
    }

    if (dlgHapus) {
        document.querySelectorAll('.btn-hapus').forEach(function (b) {
            b.addEventListener('click', function () {
                $('form-hapus').action = b.dataset.action;
                $('hapus-judul').textContent = '“' + b.dataset.judul + '”';
                dlgHapus.showModal();
            });
        });

        $('form-hapus').addEventListener('submit', function () {
            kunciTombol($('btn-konfirmasi-hapus'), $('spin-hapus'), $('label-hapus'), 'Menghapus…');
        });
    }

    // ===== Muat ke basis pengetahuan =====
    // Satu dokumen per permintaan (seperti PengujianRunner), jadi tidak butuh queue worker
    const MUAT_SEMUA = @json($idMuatSemua ?? []);
    const URL_MUAT   = @json(route('dokumen.muat', ['document' => '__ID__']));
    const csrf       = document.querySelector('meta[name="csrf-token"]').content;
    const statusMuat = $('status-muat');

    function tulisStatus(teks) {
        if (!statusMuat) return;
        statusMuat.textContent = teks;
        statusMuat.classList.remove('hidden');
    }

    async function muatSatu(id) {
        const res = await fetch(URL_MUAT.replace('__ID__', id), {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        let data = {};
        try { data = await res.json(); } catch (e) { /* bukan JSON, mis. halaman error */ }
        return { ok: res.ok && data.ok, pesan: data.pesan || data.message || ('HTTP ' + res.status) };
    }

    function kunciSemuaTombolMuat(kunci) {
        document.querySelectorAll('.btn-muat, #btn-muat-semua').forEach(function (b) { b.disabled = kunci; });
    }

    document.querySelectorAll('.btn-muat').forEach(function (b) {
        b.addEventListener('click', async function () {
            kunciSemuaTombolMuat(true);
            b.textContent = 'Memuat…';
            tulisStatus('Memuat "' + b.dataset.judul + '"… Jangan tutup halaman ini. Bisa beberapa menit bila kuota embedding sedang penuh.');
            const h = await muatSatu(b.dataset.id);
            tulisStatus((h.ok ? 'Selesai: ' : 'Gagal: ') + h.pesan + ' Memuat ulang halaman…');
            setTimeout(function () { location.reload(); }, h.ok ? 800 : 2500);
        });
    });

    const btnMuatSemua = $('btn-muat-semua');
    if (btnMuatSemua) {
        btnMuatSemua.addEventListener('click', async function () {
            if (!MUAT_SEMUA.length) { tulisStatus('Tidak ada dokumen resmi di tabel. Jalankan Sinkronkan Drive dulu.'); return; }
            if (!confirm('Muat ulang ' + MUAT_SEMUA.length + ' dokumen ke basis pengetahuan? Jangan tutup halaman sampai selesai.')) return;

            kunciSemuaTombolMuat(true);
            const gagal = [];
            for (let i = 0; i < MUAT_SEMUA.length; i++) {
                const d = MUAT_SEMUA[i];
                $('label-muat-semua').textContent = 'Memuat ' + (i + 1) + '/' + MUAT_SEMUA.length + '…';
                tulisStatus('(' + (i + 1) + '/' + MUAT_SEMUA.length + ') Memuat "' + d.judul + '"… Jangan tutup halaman ini.');
                const h = await muatSatu(d.id);
                if (!h.ok) gagal.push(d.judul + ': ' + h.pesan);
            }
            tulisStatus('Selesai. ' + (MUAT_SEMUA.length - gagal.length) + ' berhasil, ' + gagal.length + ' gagal.'
                + (gagal.length ? ' ' + gagal.join(' | ') : '') + ' Memuat ulang halaman…');
            setTimeout(function () { location.reload(); }, gagal.length ? 5000 : 1500);
        });
    }

    // Tombol Kembali di browser: pulihkan tombol yang sempat terkunci
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        if ($('btn-unggah')) { $('btn-unggah').disabled = false; $('spin-unggah').classList.add('hidden'); $('label-unggah').textContent = 'Unggah ke Google Drive'; $('status-unggah').classList.add('hidden'); }
        if ($('btn-sinkron')) { $('btn-sinkron').disabled = false; $('ikon-sinkron').classList.remove('animate-spin'); $('label-sinkron').textContent = 'Sinkronkan Drive'; }
        if ($('btn-simpan-edit')) { $('btn-simpan-edit').disabled = false; $('spin-edit').classList.add('hidden'); $('label-edit').textContent = 'Simpan perubahan'; }
        if ($('btn-konfirmasi-hapus')) { $('btn-konfirmasi-hapus').disabled = false; $('spin-hapus').classList.add('hidden'); $('label-hapus').textContent = 'Ya, hapus'; }
    });
})();
</script>
@endpush
