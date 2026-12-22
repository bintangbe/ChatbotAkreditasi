<?php

/*
|--------------------------------------------------------------------------
| Hasil Form UAT (uji validitas & reliabilitas jawaban chatbot)
|--------------------------------------------------------------------------
| Data mentah dari Form UAT (Google Form) yang diisi 4 responden. Disimpan
| sebagai berkas data, BUKAN tabel database (ERD aplikasi tidak memuat tabel UAT).
| Dihitung oleh App\Services\EvaluasiPengujian::uat('validitas'|'reliabilitas').
|
| Format butir: skor per responden, urut R1, R2, R3, R4.
|   validitas    = Bagian A (kesesuaian jawaban dengan dokumen rujukan)
|   reliabilitas = Bagian B (konsistensi jawaban)
*/

return [
    'sumber' => 'Form UAT (Google Form), diunduh dalam format CSV, sama dengan Lampiran 5 buku TA',

    'skala' => ['jenis' => 'Likert', 'min' => 1, 'maks' => 5],

    // Tanpa nama responden: hanya kode dan jabatan/peran.
    'responden' => [
        ['kode' => 'R1', 'jabatan' => 'Ketua Program Studi',           'tanggal' => '4 Desember 2026', 'catatan' => null],
        ['kode' => 'R2', 'jabatan' => 'GKM',                           'tanggal' => '4 Desember 2026', 'catatan' => 'Perlu peningkatan response time'],
        ['kode' => 'R3', 'jabatan' => 'Asisten Ahli / Tim Akreditasi', 'tanggal' => '4 Desember 2026', 'catatan' => 'Buat pertanyaan sesuai bidang lalu arahkan pada responden sesuai bidangnya saja, karena penentuan validitas melihat dari referensi jawaban chatbotnya juga yang itu biasanya diketahui oleh dosen sesuai bidangnya.'],
        ['kode' => 'R4', 'jabatan' => 'Asisten Ahli / Tim Akreditasi', 'tanggal' => '3 Desember 2026', 'catatan' => null],
    ],

    'butir' => [
        ['no' => 1,  'topik' => 'Penyusunan kurikulum',                        'validitas' => [5, 4, 4, 4], 'reliabilitas' => [5, 5, 4, 2]],
        ['no' => 2,  'topik' => 'Fleksibilitas pembelajaran',                  'validitas' => [5, 4, 4, 2], 'reliabilitas' => [5, 5, 4, 2]],
        ['no' => 3,  'topik' => 'Kualifikasi dosen program sarjana',           'validitas' => [3, 4, 4, 5], 'reliabilitas' => [5, 5, 4, 1]],
        ['no' => 4,  'topik' => 'Verifikasi dan validasi soal ujian',          'validitas' => [4, 4, 4, 5], 'reliabilitas' => [5, 4, 4, 2]],
        ['no' => 5,  'topik' => 'Kepuasan pengguna lulusan',                   'validitas' => [5, 4, 4, 3], 'reliabilitas' => [5, 4, 5, 3]],
        ['no' => 6,  'topik' => 'Sarana dan prasarana pembelajaran',           'validitas' => [5, 3, 4, 4], 'reliabilitas' => [5, 4, 5, 3]],
        ['no' => 7,  'topik' => 'Ketersediaan dan komponen RPS',               'validitas' => [4, 4, 4, 5], 'reliabilitas' => [5, 5, 5, 5]],
        ['no' => 8,  'topik' => 'Pengukuran PLO melalui tracer study',         'validitas' => [5, 4, 4, 5], 'reliabilitas' => [5, 5, 4, 3]],
        ['no' => 9,  'topik' => 'Roadmap penelitian (Kriteria 3)',             'validitas' => [5, 4, 4, 5], 'reliabilitas' => [5, 5, 4, 2]],
        ['no' => 10, 'topik' => 'Target dosen S3 dan Asisten Ahli',            'validitas' => [5, 4, 4, 2], 'reliabilitas' => [5, 5, 4, 3]],
        ['no' => 11, 'topik' => 'Hasil penelitian dan PkM dalam pembelajaran', 'validitas' => [5, 4, 5, 5], 'reliabilitas' => [5, 5, 5, 1]],
        ['no' => 12, 'topik' => 'Prinsip, teknik, dan instrumen penilaian',    'validitas' => [5, 4, 4, 5], 'reliabilitas' => [5, 4, 4, 5]],
        ['no' => 13, 'topik' => 'Kualifikasi dan jumlah tenaga kependidikan',  'validitas' => [5, 4, 4, 5], 'reliabilitas' => [4, 4, 4, 3]],
        ['no' => 14, 'topik' => 'Jumlah dosen tetap dan pelatihan dosen',      'validitas' => [5, 4, 4, 5], 'reliabilitas' => [5, 4, 5, 4]],
        ['no' => 15, 'topik' => 'Prestasi mahasiswa',                          'validitas' => [4, 4, 4, 5], 'reliabilitas' => [4, 4, 4, 3]],
        ['no' => 16, 'topik' => 'Pelatihan karier dan career days',            'validitas' => [5, 4, 4, 5], 'reliabilitas' => [5, 5, 4, 4]],
        ['no' => 17, 'topik' => 'Tahap Penetapan budaya mutu (Kriteria 1)',    'validitas' => [3, 4, 4, 4], 'reliabilitas' => [4, 4, 4, 5]],
        ['no' => 18, 'topik' => 'Kurikulum berbasis OBE (Kriteria 2)',         'validitas' => [2, 4, 4, 5], 'reliabilitas' => [3, 4, 4, 2]],
        ['no' => 19, 'topik' => 'Roadmap PkM (Kriteria 4)',                    'validitas' => [5, 4, 5, 5], 'reliabilitas' => [5, 4, 4, 2]],
        ['no' => 20, 'topik' => 'Peninjau dan waktu peninjauan RPS',           'validitas' => [5, 4, 5, 5], 'reliabilitas' => [5, 4, 4, 4]],
    ],
];
