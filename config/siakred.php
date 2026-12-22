<?php

/*
|--------------------------------------------------------------------------
| SIAKRED — navigasi per peran & data referensi
|--------------------------------------------------------------------------
| Sidebar mengikuti markdowns/dev.md §6.1–6.4. Satu daftar menu dipakai
| bersama; 'roles' menentukan peran mana yang melihat item tsb. Item yang
| tidak cocok dengan peran pengguna TIDAK dirender sama sekali.
|
| Kunci item:
|   route, url  nama route & URL (halaman yang belum dibangun otomatis jadi
|               halaman "sedang disiapkan", lihat routes/web.php)
|   roles       daftar kode peran yang melihat item ini
|   icon        nama ikon di layouts/partials/icon.blade.php
|   badge       'verifikasi' | 'persetujuan' — angka antrean di samping menu
|   label       teks; boleh array [kode_peran => teks] bila berbeda per peran
| Grup dengan satu anak yang terlihat dirender sebagai tautan biasa.
*/

$ADM = 'administrator';
$KPR = 'kaprodi';
$TA  = 'tim_akreditasi';
$GKM = 'tim_gkm';
$SEMUA = [$ADM, $KPR, $TA, $GKM];

return [

         'menu' => [
        // Halaman awal: hanya administrator (Status Sistem)
        ['label' => 'Status Sistem', 'icon' => 'home', 'route' => 'dashboard', 'url' => '/', 'roles' => [$ADM]],

        // Disembunyikan dari menu SEMUA peran ('hide_for'). Halaman & route-nya tetap ada;
        // untuk menampilkannya lagi, keluarkan peran dari 'hide_for' (mis. [$ADM]).
        ['label' => 'Referensi Standar', 'icon' => 'book', 'hide_for' => $SEMUA, 'children' => [
            ['label' => 'Daftar Standar',   'route' => 'referensi.standar',   'url' => 'referensi/standar',   'roles' => [$KPR, $TA, $GKM]],
            ['label' => 'Daftar Indikator', 'route' => 'referensi.indikator', 'url' => 'referensi/indikator', 'roles' => [$KPR, $TA, $GKM]],
        ]],

        ['label' => 'Dokumen', 'icon' => 'document', 'route' => 'dokumen.index', 'url' => 'dokumen', 'roles' => [$ADM]],
        // Log Chatbot disembunyikan dari menu administrator (route tetap aktif).
        // Hapus 'hide_for' untuk menampilkannya lagi.
        ['label' => 'Log Chatbot', 'icon' => 'report', 'route' => 'chat-log.index', 'url' => 'log-chatbot', 'roles' => [$ADM], 'hide_for' => [$ADM]],
        // Pengujian Chatbot tampil di menu administrator (hasil Form UAT, uji akurasi & reliabilitas).
        ['label' => 'Pengujian Chatbot', 'icon' => 'check', 'route' => 'pengujian.index', 'url' => 'pengujian', 'roles' => [$ADM]],
        // Disembunyikan dari menu administrator. Route /log-aktivitas masih khusus administrator (peran:administrator),
        // jadi belum ada peran lain yang diberi menu ini; tambahkan peran di 'roles' bila route-nya kelak dibuka.
        ['label' => 'Log Aktivitas', 'icon' => 'clock',    'route' => 'log.index',     'url' => 'log-aktivitas', 'roles' => [$ADM], 'hide_for' => [$ADM]],

        ['label' => 'Pengaturan', 'icon' => 'cog', 'children' => [
            ['label' => 'Pengguna & Peran', 'route' => 'pengaturan.pengguna', 'url' => 'pengaturan/pengguna', 'roles' => [$ADM]],
        ]],

        // Tanya Asisten AI (beserta garis pemisahnya) disembunyikan dari menu administrator; peran lain tetap melihatnya.
        // Hapus 'hide_for' untuk menampilkannya lagi.
        ['divider' => true, 'hide_for' => [$ADM]],
        ['label' => 'Tanya Asisten AI', 'icon' => 'chat', 'route' => 'asisten-ai', 'url' => 'asisten-ai', 'roles' => $SEMUA, 'special' => true, 'hide_for' => [$ADM]],
    ],

    // Halaman yang sudah punya tampilan sendiri (tidak dibuatkan route placeholder).
    'built' => [
        'dashboard', 'asisten-ai', 'referensi.standar', 'referensi.indikator', 'pengaturan.pengguna',
        'dokumen.index', 'log.index', 'chat-log.index', 'pengujian.index',
    ],

    /*
    | Registri entitas (nama tabel) -> model & halaman. Dipakai Log Aktivitas
    | (tautan + restore) dan Dokumen Bukti (entitas yang boleh dilampiri).
    | 'route' = nama route modul (detail: {route}.show); anak memakai 'induk'.
    */
    'entitas' => [
        'program_studi'       => ['label' => 'Program Studi',          'model' => App\Models\ProgramStudi::class],
        'pegawai'             => ['label' => 'Pegawai',                'model' => App\Models\Pegawai::class],
        'pegawai_pendidikan'  => ['label' => 'Pendidikan pegawai',     'model' => App\Models\PegawaiPendidikan::class,  'induk' => ['pegawai', 'pegawai_id']],
        'pegawai_sertifikasi' => ['label' => 'Sertifikasi pegawai',    'model' => App\Models\PegawaiSertifikasi::class, 'induk' => ['pegawai', 'pegawai_id']],
        'pegawai_jabatan'     => ['label' => 'Jabatan pegawai',        'model' => App\Models\PegawaiJabatan::class,     'induk' => ['pegawai', 'pegawai_id']],
        'pegawai_rekognisi'   => ['label' => 'Rekognisi pegawai',      'model' => App\Models\PegawaiRekognisi::class,   'induk' => ['pegawai', 'pegawai_id']],
        'pegawai_penugasan'   => ['label' => 'Penugasan pegawai',      'model' => App\Models\PegawaiPenugasan::class,   'induk' => ['pegawai', 'pegawai_id']],

        'standar'             => ['label' => 'Standar',                'model' => App\Models\Standar::class],
        'indikator'           => ['label' => 'Indikator',              'model' => App\Models\Indikator::class],
        'periode'             => ['label' => 'Periode',                'model' => App\Models\Periode::class],
        'capaian_indikator'   => ['label' => 'Capaian indikator',      'model' => App\Models\CapaianIndikator::class],
    ],

    // Panel batasan di halaman Asisten AI (dev.md §8.4)
    'asisten' => [
        // Jumlah dokumen dihitung otomatis dari config/dokumen.php (lihat ChatController::index)
        'versi_standar'  => 'Standar 2020 Revisi 01',
    ],
];
