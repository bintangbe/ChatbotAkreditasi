<?php

namespace Tests\Feature;

use App\Models\TestQuestion;
use App\Models\TestResult;
use App\Services\EvaluasiPengujian;
use Tests\TestCase;

/**
 * Uji akurasi harus sama dengan Buku TA subbab 5.3.5 (Tabel 5.12):
 * TP = 15, FP = 1 (nomor 6), FN = 4 (nomor 1, 7, 11, 17) -> precision 0,94, recall 0,79, F1 0,86.
 */
class AkurasiBukuTest extends TestCase
{
    private function hasil(int $akurasi, ?int $bebasInfoKeliru, string $kategori = 'lintas_dokumen'): TestResult
    {
        $r = new TestResult([
            'skor_akurasi'      => $kategori === 'luar_cakupan' ? null : $akurasi,
            'skor_spesifisitas' => $bebasInfoKeliru,
        ]);
        $r->dinilai_pada = now();
        $r->setRelation('question', new TestQuestion(['kategori' => $kategori]));

        return $r;
    }

    public function test_tabel_5_12_sesuai_buku(): void
    {
        $valid = [2, 3, 4, 5, 8, 9, 10, 12, 13, 14, 15, 16, 18, 19, 20];
        $results = collect(range(1, 20))->map(fn ($no) => match (true) {
            in_array($no, $valid, true) => $this->hasil(1, 1),
            $no === 6                   => $this->hasil(0, 0), // memuat isi di luar dokumen -> FP
            default                     => $this->hasil(0, 1), // melewatkan poin inti -> FN
        });

        $m = EvaluasiPengujian::akurasi($results);

        $this->assertSame([15, 1, 4, 0], [$m['tp'], $m['fp'], $m['fn'], $m['tn']]);
        $this->assertSame(93.8, $m['presisi']);
        $this->assertSame(78.9, $m['recall']);
        $this->assertSame(85.7, $m['f1']);
        // Persis seperti buku: 15/(15+1) = 0,94; 15/(15+4) = 0,79; 2 × (0,94 × 0,79)/(0,94 + 0,79) = 0,86
        $this->assertSame(0.94, $m['presisi_desimal']);
        $this->assertSame(0.79, $m['recall_desimal']);
        $this->assertSame(0.86, $m['f1_desimal']);
        $this->assertNull($m['spesifisitas'], 'FP dari kasus positif tidak ikut spesifisitas');
    }

    public function test_kasus_positif_salah_tanpa_tanda_info_keliru_tetap_fn(): void
    {
        $m = EvaluasiPengujian::akurasi(collect([$this->hasil(0, null), $this->hasil(1, null)]));

        $this->assertSame([1, 0, 1], [$m['tp'], $m['fp'], $m['fn']]);
    }

    public function test_kasus_negatif_tidak_berubah(): void
    {
        $m = EvaluasiPengujian::akurasi(collect([
            $this->hasil(0, 1, 'luar_cakupan'),
            $this->hasil(0, 0, 'luar_cakupan'),
        ]));

        $this->assertSame([1, 1], [$m['tn'], $m['fp']]);
        $this->assertSame(50.0, $m['spesifisitas']);
    }
}
