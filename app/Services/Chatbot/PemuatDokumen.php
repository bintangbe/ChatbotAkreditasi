<?php

namespace App\Services\Chatbot;

use App\Models\Document;
use App\Services\GoogleDriveService;
use RuntimeException;
use Smalot\PdfParser\Config as KonfigurasiPdf;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Memuat satu dokumen ke basis pengetahuan (pengganti node Download file, Data Loader,
 * Text Splitter, Loop Over Items, Wait, dan Pinecone insert).
 *
 * Urutan aman: simpan vektor baru dulu, baru hapus vektor lama yang tidak terpakai.
 * ID vektor tetap ({idDrive}#h{halaman}#{urutan}), jadi memuat ulang menimpa, tidak
 * menambah; dokumen tidak pernah kosong dan tidak pernah dobel.
 */
class PemuatDokumen
{
    public const MAKS_KARAKTER   = 3000; // chunkSize iterasi 1
    public const TUMPANG_TINDIH  = 200;  // chunkOverlap iterasi 1
    public const MIN_KARAKTER    = 30;   // halaman lebih pendek dari ini dilewati

    // PDF PerBAN-PT 39 yang benar memuat label ini di setiap elemen penilaian (lihat deskripsi tool)
    public const PENANDA_PERBAN_39 = 'Halaman dokumen asli';

    public function __construct(
        private GoogleDriveService $drive,
        private MetadataDokumen $metadata,
        private KlienEmbedding $embedding,
        private KlienPinecone $pinecone,
        private PencarianDokumen $pencarian,
    ) {
    }

    /**
     * @param  bool  $hanyaCek  true = hanya unduh, baca, dan pecah; tidak menulis ke Pinecone maupun database
     * @param  callable(string): void|null  $lapor
     * @return array{nama: string, md5: ?string, halaman_total: int, halaman_dipakai: int, halaman_dilewati: list<int>,
     *               potongan: int, karakter: int, metadata: array, disimpan: ?int, dihapus: ?int}
     */
    public function muat(Document $dokumen, bool $hanyaCek = false, ?callable $lapor = null): array
    {
        $lapor ??= fn () => null;

        try {
            $hasil = $this->jalankan($dokumen, $hanyaCek, $lapor);
        } catch (Throwable $e) {
            if (!$hanyaCek) {
                // Vektor lama tetap utuh karena penghapusan hanya terjadi setelah penyimpanan berhasil
                $dokumen->forceFill(['galat_muat' => mb_substr($e->getMessage(), 0, 2000)])->save();
            }

            throw $e;
        }

        return $hasil;
    }

    private function jalankan(Document $dokumen, bool $hanyaCek, callable $lapor): array
    {
        $idDrive = $dokumen->google_drive_id;

        $lapor('mengunduh dari Google Drive');
        $unduhan = $this->drive->unduh($idDrive);

        if (!str_starts_with($unduhan['isi'], '%PDF')) {
            throw new RuntimeException('File di Drive bukan PDF.');
        }

        $nama = $unduhan['nama'] !== '' ? $unduhan['nama'] : $dokumen->file_name;
        $meta = $this->metadata->dari($nama, $idDrive);

        $lapor('membaca teks PDF');
        $halaman = $this->bacaHalaman($unduhan['isi']);
        unset($unduhan['isi']);

        $this->periksaPerban39($nama, $halaman);

        $potongan = [];
        $dilewati = [];
        foreach ($halaman as $nomor => $teks) {
            if (mb_strlen($teks) < self::MIN_KARAKTER) {
                $dilewati[] = $nomor;

                continue;
            }

            foreach ($this->pecah($teks) as $urutan => $isi) {
                $potongan[] = ['id' => "{$idDrive}#h{$nomor}#{$urutan}", 'halaman' => $nomor, 'teks' => $isi];
            }
        }

        if (!$potongan) {
            throw new RuntimeException('Tidak ada teks yang terbaca dari PDF (mungkin hasil pindai tanpa OCR).');
        }

        $laporan = [
            'nama'             => $nama,
            'md5'              => $unduhan['md5'],
            'halaman_total'    => count($halaman),
            'halaman_dipakai'  => count($halaman) - count($dilewati),
            'halaman_dilewati' => $dilewati,
            'potongan'         => count($potongan),
            'karakter'         => array_sum(array_map(fn ($p) => mb_strlen($p['teks']), $potongan)),
            'metadata'         => $meta,
            'disimpan'         => null,
            'dihapus'          => null,
        ];

        if ($hanyaCek) {
            return $laporan;
        }

        $lapor('membuat embedding ' . count($potongan) . ' potongan');
        $vektor = $this->embedding->sematkan(
            array_column($potongan, 'teks'),
            KlienEmbedding::DOKUMEN,
            $this->pencarian->dimensi(),
            true, // pemuatan boleh menunggu kuota
            $lapor,
        );

        $lapor('menyimpan ke Pinecone');
        $laporan['disimpan'] = $this->pinecone->upsert(array_map(fn ($p, $v) => [
            'id'       => $p['id'],
            'values'   => $v,
            'metadata' => $meta + [
                'loc.pageNumber' => $p['halaman'],
                'text'           => $p['teks'],
                'id_drive'       => $idDrive,
            ],
        ], $potongan, $vektor));

        // Baru setelah simpan berhasil: hapus ID lama yang tidak ada di set baru
        $baru = array_flip(array_column($potongan, 'id'));
        $usang = array_values(array_filter($this->pinecone->daftarId($idDrive . '#'), fn ($id) => !isset($baru[$id])));
        if ($usang) {
            $this->pinecone->hapus($usang);
        }
        $laporan['dihapus'] = count($usang);

        if ($dokumen->drive_md5 !== null && $unduhan['md5'] !== null && $dokumen->drive_md5 !== $unduhan['md5']) {
            $dokumen->hapusCachePratinjau();
        }

        $dokumen->forceFill([
            'drive_md5'       => $unduhan['md5'],
            'md5_dimuat'      => $unduhan['md5'],
            'dimuat_pada'     => now(),
            'jumlah_potongan' => count($potongan),
            'galat_muat'      => null,
        ])->save();

        return $laporan;
    }

    /** @return array<int, string> nomor halaman (mulai 1) => teks yang sudah dirapikan */
    public function bacaHalaman(string $isiPdf): array
    {
        $konfigurasi = new KonfigurasiPdf();
        $konfigurasi->setRetainImageContent(false); // gambar tidak dibutuhkan, hemat memori

        $pdf = (new Parser([], $konfigurasi))->parseContent($isiPdf);

        $hasil = [];
        foreach (array_values($pdf->getPages()) as $i => $page) {
            $hasil[$i + 1] = $this->rapikan($page->getText());
        }

        return $hasil;
    }

    private function rapikan(string $teks): string
    {
        $teks = mb_convert_encoding($teks, 'UTF-8', 'UTF-8'); // buang byte UTF-8 rusak
        $teks = str_replace(["\r\n", "\r", "\t", "\u{00A0}"], ["\n", "\n", ' ', ' '], $teks);
        $teks = preg_replace('/[ ]{2,}/u', ' ', $teks);
        $teks = preg_replace('/ *\n */u', "\n", $teks);
        $teks = preg_replace('/\n{3,}/u', "\n\n", $teks);

        return trim($teks);
    }

    /**
     * Satu halaman satu potongan. Halaman lebih dari 3.000 karakter dipecah di batas
     * paragraf, lalu kalimat, lalu baris, lalu spasi, dengan tumpang tindih sekitar
     * 200 karakter. Potongan tidak pernah dimulai atau diakhiri di tengah kata.
     *
     * @return list<string>
     */
    public function pecah(string $teks): array
    {
        $teks = trim($teks);
        if (mb_strlen($teks) <= self::MAKS_KARAKTER) {
            return [$teks];
        }

        $hasil = [];
        $mulai = 0;
        $panjang = mb_strlen($teks);

        while ($mulai < $panjang) {
            $sisa = mb_substr($teks, $mulai);

            if (mb_strlen($sisa) <= self::MAKS_KARAKTER) {
                $hasil[] = trim($sisa);
                break;
            }

            $jendela = mb_substr($sisa, 0, self::MAKS_KARAKTER);
            $potong = $this->titikPotong($jendela, mb_substr($sisa, self::MAKS_KARAKTER, 1));
            $hasil[] = trim(mb_substr($jendela, 0, $potong));

            // Mundur sejauh tumpang tindih, lalu maju ke awal kata berikutnya
            $berikut = max(1, $potong - self::TUMPANG_TINDIH);
            while ($berikut < $potong && !preg_match('/\s/u', mb_substr($jendela, $berikut - 1, 1))) {
                $berikut++;
            }
            $mulai += $berikut;
        }

        return array_values(array_filter($hasil, fn ($p) => $p !== ''));
    }

    /** Posisi potong terbaik di dalam jendela (panjang karakter potongan). */
    private function titikPotong(string $jendela, string $hurufSesudah): int
    {
        $min = (int) (self::MAKS_KARAKTER / 2); // jangan menghasilkan potongan terlalu pendek

        foreach (['/\n\n/u', '/[.!?;:]["\')]?\s/u', '/\n/u', '/\s/u'] as $pola) {
            if (preg_match_all($pola, $jendela, $m, PREG_OFFSET_CAPTURE)) {
                $terakhir = end($m[0]);
                // offset PREG berupa byte: ubah ke posisi karakter
                $pos = mb_strlen(substr($jendela, 0, $terakhir[1] + strlen($terakhir[0])));
                if ($pos >= $min) {
                    return $pos;
                }
            }
        }

        // Tanpa spasi sama sekali (sangat jarang): potong di batas jendela,
        // kecuali kalau huruf sesudahnya bagian dari kata yang sama dan ada spasi sebelumnya
        if ($hurufSesudah !== '' && !preg_match('/\s/u', $hurufSesudah) && preg_match('/\s(?=\S*$)/u', $jendela, $x, PREG_OFFSET_CAPTURE)) {
            return mb_strlen(substr($jendela, 0, $x[0][1] + 1));
        }

        return mb_strlen($jendela);
    }

    /**
     * System message mengandalkan PDF PerBAN-PT 39 versi yang memuat label
     * "Halaman dokumen asli". Kalau tidak ada, Drive masih berisi versi lama.
     *
     * @param  array<int, string>  $halaman
     */
    private function periksaPerban39(string $nama, array $halaman): void
    {
        $n = mb_strtolower($nama);
        if (!str_contains($n, 'perban') || !str_contains($n, '39')) {
            return;
        }

        foreach ($halaman as $teks) {
            if (stripos($teks, self::PENANDA_PERBAN_39) !== false) {
                return;
            }
        }

        throw new RuntimeException('PDF PerBAN-PT 39 di Drive tidak memuat tulisan "' . self::PENANDA_PERBAN_39
            . '". Kemungkinan masih versi lama: ganti filenya di Drive dengan versi yang memuat label tersebut, lalu muat ulang.');
    }
}
