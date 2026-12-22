<?php

namespace Tests\Feature;

use App\Services\EvaluasiPengujian;
use Tests\TestCase;

/**
 * Memastikan rekap Form UAT (config/hasil_uat.php) sama persis dengan angka di buku TA
 * (Tabel 5.13, 5.14, 5.15). Tidak memakai database.
 */
class HasilUatTest extends TestCase
{
    private function teks(array $nilai): array
    {
        return array_map(fn ($v) => EvaluasiPengujian::angkaUat($v), $nilai);
    }

    public function test_rata_rata_butir_validitas(): void
    {
        $uat = EvaluasiPengujian::uat('validitas');

        $this->assertSame(
            ['4,25', '3,75', '4,00', '4,25', '4,00', '4,00', '4,25', '4,50', '4,50', '3,75',
             '4,75', '4,50', '4,50', '4,50', '4,25', '4,50', '3,75', '3,75', '4,75', '4,75'],
            $this->teks(array_column($uat['butir'], 'rata'))
        );
    }

    public function test_rata_rata_butir_reliabilitas(): void
    {
        $uat = EvaluasiPengujian::uat('reliabilitas');

        $this->assertSame(
            ['4,00', '4,00', '3,75', '3,75', '4,25', '4,25', '5,00', '4,25', '4,00', '4,25',
             '4,00', '4,50', '3,75', '4,50', '3,75', '4,50', '4,25', '3,25', '3,75', '4,25'],
            $this->teks(array_column($uat['butir'], 'rata'))
        );
    }

    public function test_rata_rata_per_responden(): void
    {
        $this->assertSame(['4,50', '3,95', '4,15', '4,45'],
            $this->teks(array_column(EvaluasiPengujian::uat('validitas')['responden'], 'rata')));
        $this->assertSame(['4,75', '4,45', '4,25', '2,95'],
            $this->teks(array_column(EvaluasiPengujian::uat('reliabilitas')['responden'], 'rata')));
    }

    public function test_rata_rata_keseluruhan(): void
    {
        $v = EvaluasiPengujian::uat('validitas');
        $this->assertSame(4, $v['jumlah_responden']);
        $this->assertSame(341, $v['keseluruhan']['jumlah']);
        $this->assertSame(80, $v['keseluruhan']['n']);
        $this->assertSame('4,26', EvaluasiPengujian::angkaUat($v['keseluruhan']['rata']));
        $this->assertSame('Sangat Valid', $v['keseluruhan']['kategori']);

        $r = EvaluasiPengujian::uat('reliabilitas');
        $this->assertSame(328, $r['keseluruhan']['jumlah']);
        $this->assertSame(80, $r['keseluruhan']['n']);
        $this->assertSame('4,10', EvaluasiPengujian::angkaUat($r['keseluruhan']['rata']));
        $this->assertSame('Konsisten', $r['keseluruhan']['kategori']);
    }

    public function test_jumlah_kategori_butir(): void
    {
        $v = EvaluasiPengujian::uat('validitas')['jumlah_kategori'];
        $this->assertSame(13, $v['Sangat Valid']);
        $this->assertSame(7, $v['Valid']);
        $this->assertSame(0, $v['Netral'] + $v['Tidak Valid'] + $v['Sangat Tidak Valid']);

        $r = EvaluasiPengujian::uat('reliabilitas');
        $k = $r['jumlah_kategori'];
        $this->assertSame(10, $k['Sangat Konsisten']);
        $this->assertSame(9, $k['Konsisten']);
        $this->assertSame(1, $k['Netral']);
        $this->assertSame(0, $k['Tidak Konsisten'] + $k['Sangat Tidak Konsisten']);

        $netral = array_values(array_filter($r['butir'], fn ($b) => $b['kategori'] === 'Netral'));
        $this->assertSame(18, $netral[0]['no']);
    }

    public function test_sebaran_skor(): void
    {
        $this->assertSame([5 => 31, 4 => 42, 3 => 4, 2 => 3, 1 => 0], EvaluasiPengujian::uat('validitas')['sebaran']);
        $this->assertSame([5 => 33, 4 => 32, 3 => 7, 2 => 6, 1 => 2], EvaluasiPengujian::uat('reliabilitas')['sebaran']);
    }

    public function test_batas_kategori_interval(): void
    {
        $this->assertSame('Valid', EvaluasiPengujian::kategoriUat('validitas', 4.20));
        $this->assertSame('Sangat Valid', EvaluasiPengujian::kategoriUat('validitas', 4.21));
        $this->assertSame('Netral', EvaluasiPengujian::kategoriUat('reliabilitas', 3.40));
        $this->assertSame('Konsisten', EvaluasiPengujian::kategoriUat('reliabilitas', 3.41));
        $this->assertSame('Sangat Tidak Konsisten', EvaluasiPengujian::kategoriUat('reliabilitas', 1.80));
    }
}
