<?php

/*
|--------------------------------------------------------------------------
| Dokumen akreditasi resmi (basis pengetahuan chatbot)
|--------------------------------------------------------------------------
| Kiri : nama dokumen persis seperti yang muncul di jawaban chatbot
|        (nama file tanpa ".pdf").
| Kanan: kunci dokumen = kolom documents.google_drive_id. Untuk 16 dokumen ini
|        nilainya ID Google Drive lama; dipertahankan supaya ID vektor di Pinecone
|        dan tautan lama tetap berlaku. File PDF-nya sekarang di penyimpanan privat
|        server (storage/app/private/dokumen/{kunci}.pdf), bukan di Google Drive.
|
| Dokumen lain yang diunggah di halaman Dokumen dan sudah dimuat otomatis ikut
| dikenali (lihat App\Services\DaftarDokumen), jadi tidak perlu ditambahkan di sini.
| Daftar ini dipakai tombol "Muat semua" dan perintah dokumen:muat --semua.
*/

return [
    'resmi' => [
        '3_1_Standar_Hasil_Pengabdian_kpd_Masyarakat-' => '144Hh7ponId5PeRsJSWVNkhFK4jAWXTIQ',
        '1_4_Standar_Penilaian_Pembelajaran-'   => '1zAmAcSed0w7HLsaiCy1TFbx0t4uXLS7y',
        '1_1_Standar_Kompetensi_Lulusan'   => '1dpmccFw8cOhKy5msFs1L0zp3pzOsIY9X',
        '1_2_Standar_Isi_Pembelajaran'   => '12n8rgJFDitHirr-R2lIRgNn-aZvMSXXT',
        '1_3_Standar_Proses_Pembelajaran'   => '1P-lybZqY89PKsmUm2L_X7J_AGruP_oxh',
        '1_5_Standar_Dosen_Tendik'   => '1wpbAOKWpiUvx7KsJQeUaCHB0WYp6IoGh',
        '1_6_Standar_Sarpras_Pembelajaran'   => '1Gf2EQXEN41WvRob9Dkqd5ARKPd-fX5jR',
        '3_2_Standar_Isi_Pengabdian_kpd_Masyarakat-'   => '17z82qtvMtHaSwsWgxKNyoDd2gywdP82F',
        '2_1_Standar_Hasil_Penelitian'   => '1-pojmFBp1a6qzaCyAedN8rWt6jprTeHK',
        '2_2_Standar_Isi_Penelitian'   => '1XVcAKIQnoeo27BjLG6GRmGuZAyrvEz8f',
        '5_2_Standar_Kemahasiswaan-'   => '1s4zAn_flJ-nVWltZoIpAPdwOiO5J93qL',
        '5_3_Standar_Pengelolaan_Lulusan-'   => '16iXcQMggC7DhHVLUvyaolu83D0PLbnku',
        '5_4_Standar_Tata_Kelola-'   => '1EJDZcwVJJvHrwhgRZQLijufZGAzYJZT5',
        'Lampiran_standar SPMI_20241'   => '1LOR8HiqFW_WUdTQs2gpcZPWc1d30wjBj',
        'Lampiran PerBAN-PT 11 2025 Standar Unggul LAM Infokom (1)'   => '1OIa28F_v5aAn9ogPK7bBKlhkq6gxyCkd',
        'Lampiran PerBAN-PT 39 2025 Kriteria Melampaui SN DIkti Prodi LAM Infokom'   => '1JdfxQARPE3glP8BKFWFCYqq564b3p0X8',
    ],
];