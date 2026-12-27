<?php

namespace Tests\Unit\Chatbot;

use App\Services\ChatbotService;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/** Rujukan tetap dikenali walau model menebalkan nama dokumen (gaya jawaban Nemotron, chat_logs #228). */
class DeteksiRujukanTest extends TestCase
{
    use SkemaChatbot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanSkema(); // DaftarDokumen membaca tabel documents
    }

    private const TEBAL = 'Berdasarkan dokumen **1.3 Standar Proses Pembelajaran** (tahun standar 2020, Halaman: 9), '
        . 'peninjauan dilakukan **di setiap akhir semester** sesuai **Pasal 5** ayat 2.';

    private const BIASA = 'Berdasarkan dokumen 1.3 Standar Proses Pembelajaran (tahun standar 2020, Halaman: 9), '
        . 'peninjauan dilakukan di setiap akhir semester sesuai Pasal 5 ayat 2.';

    public function test_nama_dokumen_tebal_tetap_terdeteksi(): void
    {
        $s = app(ChatbotService::class);

        $this->assertSame(
            ['1_3_Standar_Proses_Pembelajaran hal. 9', 'Pasal 5 ayat (2)'],
            $s->detectRujukan(self::TEBAL)
        );
        $this->assertSame($s->detectRujukan(self::BIASA), $s->detectRujukan(self::TEBAL));
    }

    public function test_kartu_referensi_dari_nama_tebal(): void
    {
        $sumber = app(ChatbotService::class)->extractSources(self::TEBAL);

        $this->assertCount(1, $sumber);
        $this->assertSame('1_3_Standar_Proses_Pembelajaran', $sumber[0]['doc']);
        $this->assertSame(9, $sumber[0]['page']);
        $this->assertSame('/asisten-ai/dokumen/1P-lybZqY89PKsmUm2L_X7J_AGruP_oxh?page=9', $sumber[0]['url']);
        $this->assertSame('1P-lybZqY89PKsmUm2L_X7J_AGruP_oxh', $sumber[0]['fileId']);
        $this->assertSame('', $sumber[0]['fallback']); // tidak ada gambar dari Google Drive
    }

    /** Judul resmi yang diwajibkan prompt berbeda dari nama file; dulu tidak pernah tercatat. */
    public function test_judul_resmi_semua_dokumen_terdeteksi(): void
    {
        $s = app(ChatbotService::class);
        $metadata = new \App\Services\Chatbot\MetadataDokumen();

        foreach (config('dokumen.resmi') as $doc => $kunci) {
            $judul = $metadata->dari($doc . '.pdf', $kunci)['judul_dokumen'];
            $teks = "Berdasarkan dokumen {$judul} (tahun standar 2025, Halaman: 9), berikut adalah";

            $this->assertSame([$doc . ' hal. 9'], $s->detectRujukan($teks), $judul);
            $this->assertSame([$kunci], array_column($s->extractSources($teks), 'fileId'), $judul);
        }
    }

    /** Jawaban nyata uji akurasi versi Laravel: kode "1.5" tidak ditulis. */
    public function test_judul_tanpa_kode_terdeteksi_sekali(): void
    {
        $s = app(ChatbotService::class);

        $this->assertSame(['1_5_Standar_Dosen_Tendik hal. 7'], $s->detectRujukan('Berdasarkan dokumen Standar Dosen Tendik (tahun standar 2020, Halaman: 7), berikut'));
        $this->assertCount(1, $s->extractSources('Berdasarkan dokumen 1.5 Standar Dosen Tendik (tahun standar 2020, Halaman: 7), berikut'));
    }

    public function test_bentuk_singkat_perban_tidak_tertukar(): void
    {
        $s = app(ChatbotService::class);
        $p39 = 'Lampiran PerBAN-PT 39 2025 Kriteria Melampaui SN DIkti Prodi LAM Infokom hal. 32';
        $p11 = 'Lampiran PerBAN-PT 11 2025 Standar Unggul LAM Infokom (1) hal. 2';

        $this->assertSame([$p39], $s->detectRujukan('Peraturan BAN-PT No. 39 Tahun 2025 (Halaman: 32)'));
        $this->assertSame([$p39], $s->detectRujukan('PerBAN-PT 39/2025 (Halaman: 32)'));
        $this->assertSame([$p11, $p39], $s->detectRujukan(
            'Peraturan BAN-PT Nomor 11 Tahun 2025 (Halaman: 2) dan Peraturan BAN-PT No. 39 Tahun 2025 tentang Kriteria LAM (Halaman: 32)'
        ));
        $this->assertSame([], $s->detectRujukan('Peraturan BAN-PT No. 5 Tahun 2024 (Halaman: 1)'));
    }

    /** "Halaman: 8, 9" dulu hanya tercatat hal. 8 (chat_logs #231 dan #232). */
    public function test_beberapa_halaman_dalam_satu_kurung(): void
    {
        $s = app(ChatbotService::class);

        $this->assertSame(
            ['1_3_Standar_Proses_Pembelajaran hal. 8', '1_3_Standar_Proses_Pembelajaran hal. 9'],
            $s->detectRujukan('Lihat 1.3 Standar Proses Pembelajaran (tahun standar 2020, Halaman: 8, 9).')
        );
        $this->assertSame(
            ['1_3_Standar_Proses_Pembelajaran hal. 8', '1_3_Standar_Proses_Pembelajaran hal. 9'],
            $s->detectRujukan('Lihat **1.3 Standar Proses Pembelajaran** (Halaman: 8 dan 9).')
        );
        $this->assertSame(
            ['1_3_Standar_Proses_Pembelajaran hal. 8', '1_3_Standar_Proses_Pembelajaran hal. 9', '1_3_Standar_Proses_Pembelajaran hal. 10'],
            $s->detectRujukan('Lihat 1.3 Standar Proses Pembelajaran (Halaman: 8-10).')
        );
        $this->assertSame(
            ['Dokumen_Lain_Kampus hal. 3', 'Dokumen_Lain_Kampus hal. 5'],
            $s->detectRujukan('Lihat Dokumen_Lain_Kampus (Halaman: 3, 5).')
        );

        $sumber = $s->extractSources('Lihat 1.3 Standar Proses Pembelajaran (tahun standar 2020, Halaman: 8, 9).');
        $this->assertSame([8, 9], array_column($sumber, 'page'));
    }
}
