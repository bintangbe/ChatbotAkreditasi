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
}
