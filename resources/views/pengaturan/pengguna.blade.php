@extends('layouts.app')

@section('title', 'Pengguna & Peran')
@section('breadcrumb', 'Pengaturan')

@section('content')
@php
    $urutanPeran = array_keys(config('permissions.daftar', []));
    $idSaya = auth()->id();

    // Buka lagi dialog yang validasinya gagal (Laravel mengirim balik isian lama)
    $buka = [
        'tambah' => $errors->getBag('tambah')->any(),
        'ubah'   => ($errors->getBag('ubah')->any() && old('edit_id')) ? (int) old('edit_id') : null,
    ];
    $oldUbah = [
        'name'     => old('edit_name'),
        'username' => old('edit_username'),
        'email'    => old('edit_email'),
        'role'     => old('edit_role'),
    ];
    $btnBrand = 'inline-flex items-center gap-2 rounded-xl bg-brand-700 hover:bg-brand-800 disabled:opacity-70 disabled:cursor-not-allowed text-white font-medium transition-colors';
@endphp
<main class="page-scroll flex-1 overflow-y-auto">
    <div class="max-w-[1200px] mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-6">

        @include('layouts.partials.flash')

        {{-- Pengguna --}}
        <section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
            <div class="px-4 sm:px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
                <h2 class="text-[17px] font-semibold">Pengguna ({{ $users->total() }})</h2>
                @can('kelola-pengguna')
                    <button type="button" id="btn-tambah" class="{{ $btnBrand }} px-4 py-2 text-sm whitespace-nowrap">
                        @include('layouts.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])
                        Tambah Pengguna
                    </button>
                @endcan
            </div>

            <ul class="divide-y divide-gray-100">
                @forelse ($users as $u)
                    @php
                        $kodeRoles = $u->roles->pluck('kode');
                        $peranForm = collect($urutanPeran)->first(fn ($k) => $kodeRoles->contains($k)) ?? ($kodeRoles->first() ?? '');
                        $diriSendiri = (int) $u->id === (int) $idSaya;
                    @endphp
                    <li class="px-4 sm:px-5 py-3.5 flex flex-col lg:flex-row lg:items-center gap-2 lg:gap-4">
                        <div class="min-w-0 lg:flex-1">
                            <p class="font-medium text-[15px] truncate">
                                {{ $u->name }}
                                @if ($diriSendiri)
                                    <span class="ml-1 text-xs font-normal text-brand-800 bg-brand-50 border border-brand-100 rounded-full px-2 py-0.5">Anda</span>
                                @endif
                                @unless ($u->is_aktif)
                                    <span class="ml-1 text-xs font-normal text-gray-500 border border-gray-300 rounded-full px-2 py-0.5">nonaktif</span>
                                @endunless
                            </p>
                            <p class="text-sm text-gray-500 truncate">{{ $u->username }} · {{ $u->email }}</p>
                        </div>

                        <div class="flex flex-wrap gap-1.5 lg:justify-end">
                            @forelse ($u->roles as $r)
                                <span class="text-xs font-medium bg-brand-50 text-brand-800 border border-brand-100 rounded-full px-2.5 py-0.5">{{ $r->nama }}</span>
                            @empty
                                <span class="text-xs text-gray-400">Tanpa peran</span>
                            @endforelse
                        </div>

                        @can('kelola-pengguna')
                        <div class="flex items-center gap-2 lg:justify-end whitespace-nowrap">
                            <button type="button"
                                    class="btn-edit inline-flex items-center gap-1.5 rounded-lg border border-brand-200 text-brand-800 hover:bg-brand-50 px-3 py-1.5 text-sm font-medium"
                                    data-id="{{ $u->id }}"
                                    data-name="{{ $u->name }}"
                                    data-username="{{ $u->username }}"
                                    data-email="{{ $u->email }}"
                                    data-role="{{ $peranForm }}"
                                    data-multi="{{ $kodeRoles->count() > 1 ? '1' : '0' }}"
                                    data-self="{{ $diriSendiri ? '1' : '0' }}"
                                    data-action="{{ route('pengguna.update', $u) }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/></svg>
                                Edit
                            </button>
                            <button type="button"
                                    class="btn-hapus inline-flex items-center gap-1.5 rounded-lg border border-gray-300 text-gray-700 hover:border-brand-500 hover:text-brand-700 hover:bg-brand-50 disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:border-gray-300 disabled:hover:text-gray-700 disabled:hover:bg-transparent px-3 py-1.5 text-sm font-medium"
                                    data-name="{{ $u->name }}"
                                    data-action="{{ route('pengguna.destroy', $u) }}"
                                    @if ($diriSendiri) disabled title="Akun yang sedang Anda gunakan tidak dapat dihapus" @endif>
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                Hapus
                            </button>
                        </div>
                        @endcan
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-gray-500">Belum ada pengguna.</li>
                @endforelse
            </ul>

            @if ($users->hasPages())
                <div class="px-4 sm:px-5 py-3 border-t border-gray-100 flex justify-between text-sm">
                    <a href="{{ $users->previousPageUrl() ?? '#' }}" class="{{ $users->onFirstPage() ? 'text-gray-300 pointer-events-none' : 'text-brand-700 hover:underline' }}">Sebelumnya</a>
                    <span class="text-gray-500">{{ $users->currentPage() }} / {{ $users->lastPage() }}</span>
                    <a href="{{ $users->nextPageUrl() ?? '#' }}" class="{{ $users->hasMorePages() ? 'text-brand-700 hover:underline' : 'text-gray-300 pointer-events-none' }}">Berikutnya</a>
                </div>
            @endif
        </section>

        {{-- Peran --}}
        <section class="bg-white border border-brand-100 rounded-2xl overflow-hidden">
            <h2 class="px-4 sm:px-5 py-4 text-[17px] font-semibold border-b border-gray-100">Peran</h2>
            <ul class="divide-y divide-gray-100">
                @foreach ($roles as $r)
                    <li class="px-4 sm:px-5 py-3 flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-[15px]">{{ $r->nama }} <code class="ml-1 text-xs text-gray-500">{{ $r->kode }}</code></p>
                            <p class="text-sm text-gray-500">{{ $r->deskripsi }}</p>
                        </div>
                        <span class="shrink-0 text-sm text-gray-500">{{ $r->users_count }} pengguna</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</main>

@can('kelola-pengguna')
{{-- ===== DIALOG TAMBAH ===== --}}
<dialog id="dlg-tambah" class="m-auto w-[calc(100%-2rem)] max-w-xl rounded-2xl p-0 shadow-xl backdrop:bg-black/40">
    <form id="form-tambah" method="POST" action="{{ route('pengguna.store') }}">
        @csrf
        <h3 class="px-5 py-4 text-[17px] font-semibold border-b border-gray-100">Tambah Pengguna</h3>

        @include('pengaturan.partials.form-pengguna', ['p' => '', 'bag' => 'tambah'])

        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" data-tutup class="rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 px-4 py-2 text-sm font-medium">Batal</button>
            <button id="btn-simpan-tambah" type="submit" class="{{ $btnBrand }} px-4 py-2 text-sm">
                <svg id="spin-tambah" class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span id="label-tambah">Simpan</span>
            </button>
        </div>
    </form>
</dialog>

{{-- ===== DIALOG UBAH ===== --}}
<dialog id="dlg-ubah" class="m-auto w-[calc(100%-2rem)] max-w-xl rounded-2xl p-0 shadow-xl backdrop:bg-black/40">
    <form id="form-ubah" method="POST" action="#">
        @csrf
        @method('PUT')
        <input type="hidden" name="edit_id" id="edit-id" value="{{ old('edit_id') }}">
        <h3 class="px-5 py-4 text-[17px] font-semibold border-b border-gray-100">Edit Pengguna</h3>

        <div class="px-5 pt-4 space-y-2">
            <p id="catatan-self" class="hidden rounded-xl border border-brand-100 bg-brand-50 text-brand-800 px-3.5 py-2 text-[13.5px]">
                Ini akun Anda sendiri, peran Administrator tidak dapat diubah agar Anda tidak terkunci dari sistem.
            </p>
            <p id="catatan-multi" class="hidden rounded-xl border border-amber-200 bg-amber-50 text-amber-800 px-3.5 py-2 text-[13.5px]">
                Pengguna ini memiliki lebih dari satu peran. Menyimpan akan menggantinya dengan satu peran yang dipilih di bawah.
            </p>
        </div>

        @include('pengaturan.partials.form-pengguna', ['p' => 'edit_', 'bag' => 'ubah'])

        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" data-tutup class="rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 px-4 py-2 text-sm font-medium">Batal</button>
            <button id="btn-simpan-ubah" type="submit" class="{{ $btnBrand }} px-4 py-2 text-sm">
                <svg id="spin-ubah" class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span id="label-ubah">Simpan perubahan</span>
            </button>
        </div>
    </form>
</dialog>

{{-- ===== DIALOG HAPUS ===== --}}
<dialog id="dlg-hapus" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl p-0 shadow-xl backdrop:bg-black/40">
    <form id="form-hapus" method="POST" action="#">
        @csrf
        @method('DELETE')
        <h3 class="px-5 py-4 text-[17px] font-semibold border-b border-gray-100">Hapus Pengguna?</h3>
        <div class="px-5 py-5 text-[15px] text-gray-700 space-y-2">
            <p>Pengguna <strong id="hapus-nama" class="break-words"></strong> akan dihapus dan tidak bisa lagi masuk ke SIAKRED.</p>
            <p class="text-sm text-gray-500">Riwayat aktivitas dan data yang pernah dibuatnya tetap tersimpan.</p>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" data-tutup class="rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 px-4 py-2 text-sm font-medium">Batal</button>
            <button id="btn-konfirmasi-hapus" type="submit" class="{{ $btnBrand }} px-4 py-2 text-sm">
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
    const BUKA          = @json($buka);
    const OLD_UBAH      = @json($oldUbah);

    const $ = function (id) { return document.getElementById(id); };
    const f = function (p, nama) { return $('f-' + p + nama); };

    function kunci(tombol, spin, label, teks) {
        tombol.disabled = true;
        spin.classList.remove('hidden');
        label.textContent = teks;
    }

    function hapusPesanServer(dlg) {
        dlg.querySelectorAll('[data-err]').forEach(function (e) { e.remove(); });
    }

    // Semua dialog: tutup lewat Batal atau klik latar gelap
    ['dlg-tambah', 'dlg-ubah', 'dlg-hapus'].forEach(function (id) {
        const dlg = $(id);
        if (!dlg) return;
        dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
        dlg.querySelectorAll('[data-tutup]').forEach(function (b) {
            b.addEventListener('click', function () { dlg.close(); });
        });
    });

    // ===== Tambah =====
    const dlgTambah = $('dlg-tambah');
    if (dlgTambah) {
        $('btn-tambah').addEventListener('click', function () {
            ['name', 'username', 'email', 'password', 'role'].forEach(function (n) { f('', n).value = ''; });
            hapusPesanServer(dlgTambah);
            dlgTambah.showModal();
            f('', 'name').focus();
        });

        $('form-tambah').addEventListener('submit', function () {
            kunci($('btn-simpan-tambah'), $('spin-tambah'), $('label-tambah'), 'Menyimpan…');
        });
    }

    // ===== Ubah =====
    const dlgUbah = $('dlg-ubah');

    function bukaUbah(tombol, lama) {
        const nilai = lama || {
            name: tombol.dataset.name, username: tombol.dataset.username, email: tombol.dataset.email,
            role: tombol.dataset.role
        };
        const diriSendiri = tombol.dataset.self === '1';

        $('form-ubah').action = tombol.dataset.action;
        $('edit-id').value    = tombol.dataset.id;
        f('edit_', 'name').value     = nilai.name || '';
        f('edit_', 'username').value = nilai.username || '';
        f('edit_', 'email').value    = nilai.email || '';
        f('edit_', 'password').value = '';
        f('edit_', 'role').value     = nilai.role || '';

        // Akun sendiri: peran selain Administrator dinonaktifkan (server juga menolak)
        Array.prototype.forEach.call(f('edit_', 'role').options, function (o) {
            o.disabled = diriSendiri && o.value !== '' && o.value !== 'administrator';
        });
        $('catatan-self').classList.toggle('hidden', !diriSendiri);
        $('catatan-multi').classList.toggle('hidden', tombol.dataset.multi !== '1');

        if (!lama) hapusPesanServer(dlgUbah);
        dlgUbah.showModal();
        f('edit_', 'name').focus();
    }

    if (dlgUbah) {
        document.querySelectorAll('.btn-edit').forEach(function (b) {
            b.addEventListener('click', function () { bukaUbah(b, null); });
        });

        $('form-ubah').addEventListener('submit', function () {
            kunci($('btn-simpan-ubah'), $('spin-ubah'), $('label-ubah'), 'Menyimpan…');
        });
    }

    // ===== Hapus =====
    const dlgHapus = $('dlg-hapus');
    if (dlgHapus) {
        document.querySelectorAll('.btn-hapus').forEach(function (b) {
            b.addEventListener('click', function () {
                if (b.disabled) return;
                $('form-hapus').action = b.dataset.action;
                $('hapus-nama').textContent = '“' + b.dataset.name + '”';
                dlgHapus.showModal();
            });
        });

        $('form-hapus').addEventListener('submit', function () {
            kunci($('btn-konfirmasi-hapus'), $('spin-hapus'), $('label-hapus'), 'Menghapus…');
        });
    }

    // Validasi server gagal -> buka lagi dialog yang bersangkutan dengan isian sebelumnya
    if (BUKA.tambah && dlgTambah) {
        dlgTambah.showModal();
    } else if (BUKA.ubah && dlgUbah) {
        const tombol = document.querySelector('.btn-edit[data-id="' + BUKA.ubah + '"]');
        if (tombol) bukaUbah(tombol, OLD_UBAH);
    }

    // Tombol Kembali di browser: pulihkan tombol yang sempat terkunci
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        [['btn-simpan-tambah', 'spin-tambah', 'label-tambah', 'Simpan'],
         ['btn-simpan-ubah', 'spin-ubah', 'label-ubah', 'Simpan perubahan'],
         ['btn-konfirmasi-hapus', 'spin-hapus', 'label-hapus', 'Ya, hapus']].forEach(function (t) {
            if (!$(t[0])) return;
            $(t[0]).disabled = false;
            $(t[1]).classList.add('hidden');
            $(t[2]).textContent = t[3];
        });
    });
})();
</script>
@endpush
