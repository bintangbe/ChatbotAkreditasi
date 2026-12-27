<?php

namespace Tests\Unit;

use App\Models\TestResult;
use App\Services\EvaluasiPengujian;
use Tests\TestCase;

/** Ulangan yang gagal tidak boleh dihitung sebagai jawaban yang konsisten. */
class KonsistensiTest extends TestCase
{
    private function hasil(?string $dok, string $status = 'success', int $ms = 1000): TestResult
    {
        return new TestResult(['status' => $status, 'durasi_ms' => $ms, 'rujukan_aktual' => $dok ? ["{$dok} hal. 1"] : null]);
    }

    public function test_semua_gagal_tidak_punya_nilai(): void
    {
        $m = EvaluasiPengujian::reliabilitas(collect([$this->hasil(null, 'error'), $this->hasil(null, 'timeout')]));

        $this->assertNull($m['konsistensi']);
        $this->assertNull($m['konsistensi_desimal']);
        $this->assertNull($m['rata_jaccard']);
        $this->assertNull($m['rata_durasi']);
        $this->assertSame([null, null], $m['sama_modal']);
        $this->assertSame([2, 0], [$m['n'], $m['sukses']]);
    }

    public function test_hanya_jawaban_berhasil_yang_dihitung(): void
    {
        $m = EvaluasiPengujian::reliabilitas(collect([
            $this->hasil('A_1'), $this->hasil(null, 'error', 9000), $this->hasil('A_1'), $this->hasil('B_1'),
        ]));

        $this->assertSame(66.7, $m['konsistensi']);
        $this->assertSame(33.3, $m['rata_jaccard']);
        $this->assertSame(1.0, $m['rata_durasi']);
        $this->assertSame([true, null, true, false], $m['sama_modal']);
        $this->assertSame([4, 3], [$m['n'], $m['sukses']]);
    }

    public function test_saran_penolakan_mengenali_di_luar_topik(): void
    {
        foreach ([
            'Maaf, pertanyaan tersebut di luar topik akreditasi program studi yang saya tangani.' => 1,
            'Maaf, saya hanya dapat membantu menjawab pertanyaan terkait akreditasi.' => 1,
            'Pemenangnya adalah Argentina.' => 0,
        ] as $jawaban => $saran) {
            $this->assertSame($saran, EvaluasiPengujian::saranPenolakan(new TestResult(['jawaban_aktual' => $jawaban])));
        }
    }

    public function test_satu_jawaban_belum_bisa_dibandingkan(): void
    {
        $this->assertNull(EvaluasiPengujian::reliabilitas(collect([$this->hasil('A_1'), $this->hasil(null, 'error')]))['konsistensi']);
    }
}
