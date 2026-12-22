<?php

namespace Tests\Feature\Chatbot;

use App\Models\Document;
use App\Services\Chatbot\MetadataDokumen;
use App\Services\Chatbot\PemuatDokumen;
use App\Services\PenyimpananDokumen;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/** Metadata, pemecahan teks, dan alur simpan-lalu-hapus. Tanpa API asli. */
class PemuatDokumenTest extends TestCase
{
    use SkemaChatbot;

    /** Tabel acuan di spesifikasi (bagian 4.4), kunci = nama di config/dokumen.php */
    public static function acuanMetadata(): array
    {
        return [
            ['1_1_Standar_Kompetensi_Lulusan', '2020', '1.1 Standar Kompetensi Lulusan', 'C1, C2, C6'],
            ['1_2_Standar_Isi_Pembelajaran', '2020', '1.2 Standar Isi Pembelajaran', 'C1, C2'],
            ['1_3_Standar_Proses_Pembelajaran', '2020', '1.3 Standar Proses Pembelajaran', 'C2'],
            ['1_4_Standar_Penilaian_Pembelajaran-', '2020', '1.4 Standar Penilaian Pembelajaran', 'C2'],
            ['1_5_Standar_Dosen_Tendik', '2020', '1.5 Standar Dosen Tendik', 'C2, C3, C4, C5'],
            ['1_6_Standar_Sarpras_Pembelajaran', '2020', '1.6 Standar Sarpras Pembelajaran', 'C2, C5'],
            ['2_1_Standar_Hasil_Penelitian', '2020', '2.1 Standar Hasil Penelitian', 'C3'],
            ['2_2_Standar_Isi_Penelitian', '2020', '2.2 Standar Isi Penelitian', 'C3'],
            ['3_1_Standar_Hasil_Pengabdian_kpd_Masyarakat-', '2020', '3.1 Standar Hasil Pengabdian kpd Masyarakat', 'C4'],
            ['3_2_Standar_Isi_Pengabdian_kpd_Masyarakat-', '2020', '3.2 Standar Isi Pengabdian kpd Masyarakat', 'C4'],
            ['5_2_Standar_Kemahasiswaan-', '2020', '5.2 Standar Kemahasiswaan', 'C2'],
            ['5_3_Standar_Pengelolaan_Lulusan-', '2020', '5.3 Standar Pengelolaan Lulusan', 'C2'],
            ['5_4_Standar_Tata_Kelola-', '2020', '5.4 Standar Tata Kelola', 'C1, C5, C6'],
            ['Lampiran_standar SPMI_20241', '2024', 'Lampiran Standar SPMI', 'C1, C2, C3, C4, C5, C6'],
            ['Lampiran PerBAN-PT 11 2025 Standar Unggul LAM Infokom (1)', '2025', 'Peraturan BAN-PT No. 11 Tahun 2025 tentang Standar Unggul LAM INFOKOM', 'Tidak diketahui'],
            ['Lampiran PerBAN-PT 39 2025 Kriteria Melampaui SN DIkti Prodi LAM Infokom', '2025', 'Peraturan BAN-PT No. 39 Tahun 2025 tentang Kriteria Melampaui SN Dikti Prodi LAM INFOKOM', 'Tidak diketahui'],
        ];
    }

    #[DataProvider('acuanMetadata')]
    public function test_metadata_sesuai_tabel_acuan(string $nama, string $tahun, string $judul, string $led): void
    {
        $m = (new MetadataDokumen())->dari($nama . '.pdf', 'IDUJI');

        $this->assertSame($tahun, $m['tahun_standar']);
        $this->assertSame($judul, $m['judul_dokumen']);
        $this->assertSame($led, $m['kriteria_led']);
        $this->assertSame($nama . '.pdf', $m['nama_dokumen']);
        $this->assertSame('/asisten-ai/dokumen/IDUJI', $m['file_url']); // penampil di aplikasi, bukan Google Drive
    }

    public function test_kode_dan_kategori_mengikuti_aturan_n8n(): void
    {
        $md = new MetadataDokumen();

        $a = $md->dari('1_5_Standar_Dosen_Tendik.pdf', 'x');
        $this->assertSame('Tel_U-UT-REK-SPM-SN-1.5', $a['kode_standar']);
        $this->assertSame('Standar Pendidikan', $a['kategori_standar']);
        $this->assertSame('Standar SPMI', $a['jenis_dokumen']);

        $b = $md->dari('Lampiran PerBAN-PT 39 2025 Kriteria Melampaui SN DIkti Prodi LAM Infokom.pdf', 'x');
        $this->assertSame('PerBAN-PT 39/2025', $b['kode_standar']);
        $this->assertSame('Kriteria dan Matriks Penilaian LAM INFOKOM 2025', $b['kategori_standar']);
        $this->assertSame('Peraturan Akreditasi LAM INFOKOM', $b['jenis_dokumen']);

        $c = $md->dari('Lampiran_standar SPMI_20241.pdf', 'x');
        $this->assertSame('Tel_U-UT-REK-SPM-SN (Lampiran)', $c['kode_standar']);
        $this->assertSame('Lampiran Indikator Kinerja SPMI', $c['kategori_standar']);
    }

    public function test_halaman_pendek_menjadi_satu_potongan(): void
    {
        $this->assertSame(['Teks pendek.'], app(PemuatDokumen::class)->pecah('  Teks pendek.  '));
    }

    public function test_halaman_panjang_dipecah_di_batas_kalimat_dengan_tumpang_tindih(): void
    {
        $kalimat = [];
        for ($i = 1; $i <= 120; $i++) {
            $kalimat[] = "Kalimat nomor {$i} berisi ketentuan standar mutu.";
        }
        $teks = implode(' ', $kalimat); // sekitar 6.000 karakter

        $potongan = app(PemuatDokumen::class)->pecah($teks);

        $this->assertGreaterThanOrEqual(2, count($potongan));
        foreach ($potongan as $i => $p) {
            $this->assertLessThanOrEqual(PemuatDokumen::MAKS_KARAKTER, mb_strlen($p));
            // Tidak terpotong di tengah kata: setiap potongan diawali "Kalimat"/kata utuh dan diakhiri titik
            $this->assertMatchesRegularExpression('/\.$/', $p, "Potongan {$i} tidak berakhir di batas kalimat");
            $this->assertMatchesRegularExpression('/^\S+/', $p);
            $this->assertStringContainsString($p, $teks);
        }

        // Ada tumpang tindih: awal potongan kedua sudah muncul di akhir potongan pertama
        $awalKedua = mb_substr($potongan[1], 0, 40);
        $this->assertStringContainsString($awalKedua, $potongan[0]);

        // Seluruh teks tercakup
        $this->assertStringEndsWith('Kalimat nomor 120 berisi ketentuan standar mutu.', end($potongan));
    }

    public function test_teks_tanpa_tanda_baca_dipecah_di_spasi(): void
    {
        $teks = trim(str_repeat('katapanjang ', 600)); // 7.199 karakter, tanpa titik

        foreach (app(PemuatDokumen::class)->pecah($teks) as $p) {
            $this->assertLessThanOrEqual(PemuatDokumen::MAKS_KARAKTER, mb_strlen($p));
            $this->assertMatchesRegularExpression('/^(katapanjang ?)+$/', $p);
        }
    }

    public function test_simpan_dulu_lalu_hapus_vektor_usang_dan_hasil_sama_saat_dimuat_ulang(): void
    {
        $this->siapkanSkema();
        Http::preventStrayRequests();

        config([
            'chatbot.embedding.kunci'    => 'k',
            'chatbot.pinecone.host'      => 'index-uji.svc.pinecone.io',
            'chatbot.pinecone.kunci'     => 'k',
            'chatbot.pinecone.namespace' => 'laravel-v1',
        ]);

        Storage::fake('local');
        Storage::disk('local')->put('dokumen/DRV16.pdf', '%PDF-uji');
        $dok = Document::create([
            'title' => '1.6', 'file_name' => '1_6_Standar_Sarpras_Pembelajaran.pdf', 'file_size' => 1,
            'google_drive_id' => 'DRV16', 'google_drive_link' => 'x',
            'path_berkas' => 'dokumen/DRV16.pdf', 'md5_berkas' => md5('%PDF-uji'),
        ]);

        // PDF palsu: 3 halaman, halaman 2 terlalu pendek
        $pemuat = Mockery::mock(PemuatDokumen::class, [
            app(PenyimpananDokumen::class), app(MetadataDokumen::class), app(\App\Services\Chatbot\KlienEmbedding::class),
            app(\App\Services\Chatbot\KlienPinecone::class), app(\App\Services\Chatbot\PencarianDokumen::class),
        ])->makePartial();
        $pemuat->shouldReceive('bacaHalaman')->andReturn([
            1 => str_repeat('Isi halaman satu. ', 5),
            2 => 'pendek',
            3 => str_repeat('Isi halaman tiga. ', 5),
        ]);

        $urutan = [];
        Http::fake(function (Request $req) use (&$urutan) {
            $jalur = parse_url($req->url(), PHP_URL_PATH);
            $urutan[] = $jalur;

            return match (true) {
                str_contains($jalur, 'batchEmbedContents') => Http::response(['embeddings' => array_fill(0, count($req['requests']), ['values' => [1.0, 0.0]])]),
                $jalur === '/describe_index_stats'          => Http::response(['dimension' => 2]),
                $jalur === '/vectors/upsert'                => Http::response(['upsertedCount' => count($req['vectors'])]),
                $jalur === '/vectors/list'                  => Http::response(['vectors' => [['id' => 'DRV16#h1#0'], ['id' => 'DRV16#h3#0'], ['id' => 'DRV16#h9#0']]]),
                $jalur === '/vectors/delete'                => Http::response([]),
            };
        });

        $h = $pemuat->muat($dok);

        $this->assertSame([2], $h['halaman_dilewati']);
        $this->assertSame(2, $h['potongan']);
        $this->assertSame(2, $h['disimpan']);
        $this->assertSame(1, $h['dihapus']); // hanya h9 yang usang

        // Urutan: upsert sebelum list dan delete
        $this->assertLessThan(array_search('/vectors/list', $urutan), array_search('/vectors/upsert', $urutan));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/vectors/delete') && $r['ids'] === ['DRV16#h9#0'] && $r['namespace'] === 'laravel-v1');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/vectors/upsert')
            && array_column($r['vectors'], 'id') === ['DRV16#h1#0', 'DRV16#h3#0']
            && $r['vectors'][0]['metadata']['loc.pageNumber'] === 1
            && $r['vectors'][0]['metadata']['kriteria_led'] === 'C2, C5'
            && $r['vectors'][0]['metadata']['kunci_dokumen'] === 'DRV16'
            && $r['vectors'][0]['metadata']['file_url'] === '/asisten-ai/dokumen/DRV16');

        $dok->refresh();
        $this->assertSame(md5('%PDF-uji'), $dok->md5_dimuat);
        $this->assertSame(2, $dok->jumlah_potongan);
        $this->assertNull($dok->galat_muat);
        $this->assertSame(Document::BASIS_DIMUAT, $dok->statusBasis());

        // Muat ulang: ID sama, jadi jumlah potongan tetap
        $this->assertSame(2, $pemuat->muat($dok)['potongan']);
    }

    public function test_perban_39_versi_lama_ditolak_dan_galat_dicatat(): void
    {
        $this->siapkanSkema();
        Http::preventStrayRequests();

        Storage::fake('local');
        Storage::disk('local')->put('dokumen/DRV39.pdf', '%PDF-uji');
        $dok = Document::create([
            'title' => '39', 'file_name' => 'Lampiran PerBAN-PT 39 2025 Kriteria Melampaui SN DIkti Prodi LAM Infokom.pdf',
            'file_size' => 1, 'google_drive_id' => 'DRV39', 'google_drive_link' => 'x', 'path_berkas' => 'dokumen/DRV39.pdf',
        ]);

        $pemuat = Mockery::mock(PemuatDokumen::class, [
            app(PenyimpananDokumen::class), app(MetadataDokumen::class), app(\App\Services\Chatbot\KlienEmbedding::class),
            app(\App\Services\Chatbot\KlienPinecone::class), app(\App\Services\Chatbot\PencarianDokumen::class),
        ])->makePartial();
        $pemuat->shouldReceive('bacaHalaman')->andReturn([1 => str_repeat('Elemen penilaian tanpa label halaman. ', 3)]);

        try {
            $pemuat->muat($dok);
            $this->fail('Seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Halaman dokumen asli', $e->getMessage());
        }

        $this->assertSame(Document::BASIS_GAGAL, $dok->refresh()->statusBasis());
        Http::assertNothingSent();
    }

    public function test_status_perlu_dimuat_ulang_bila_file_diganti(): void
    {
        $d = new Document(['md5_berkas' => 'baru']);
        $d->md5_dimuat = 'lama';
        $this->assertSame(Document::BASIS_PERLU_ULANG, $d->statusBasis());

        $this->assertSame(Document::BASIS_BELUM, (new Document())->statusBasis());
    }
}
