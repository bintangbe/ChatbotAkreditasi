<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\Chatbot\KlienPinecone;
use App\Services\Chatbot\PemuatDokumen;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Memuat dokumen ke basis pengetahuan (Pinecone namespace PINECONE_NAMESPACE).
 *  --semua : 16 dokumen resmi (yang terdaftar di config/dokumen.php)
 *  --id=   : satu dokumen, berdasarkan ID tabel documents atau ID Google Drive
 *  --cek   : hanya unduh, baca, dan pecah; tidak menulis ke Pinecone maupun database
 */
class DokumenMuat extends Command
{
    protected $signature = 'dokumen:muat
        {--semua : Muat semua dokumen yang terdaftar di config/dokumen.php}
        {--id= : ID dokumen (tabel documents) atau ID Google Drive}
        {--cek : Hanya membaca dan melaporkan, tanpa menulis}';

    protected $description = 'Muat dokumen PDF dari Google Drive ke basis pengetahuan Pinecone';

    public function handle(PemuatDokumen $pemuat, KlienPinecone $pinecone): int
    {
        $dokumen = $this->pilihDokumen();
        if ($dokumen === null) {
            return self::FAILURE;
        }

        $cek = (bool) $this->option('cek');
        $this->info(($cek ? 'Cek (tanpa menulis) ' : 'Memuat ') . $dokumen->count() . ' dokumen ke namespace "' . $pinecone->namespace() . '"');

        $baris = [];
        $gagal = 0;
        $total = ['halaman' => 0, 'potongan' => 0];

        foreach ($dokumen as $d) {
            $this->line("- {$d->file_name}");

            try {
                $h = $pemuat->muat($d, $cek, fn (string $pesan) => $this->line("    {$pesan}"));
            } catch (Throwable $e) {
                $gagal++;
                $this->error('    GAGAL: ' . $e->getMessage());
                $baris[] = [$d->id, $d->file_name, '-', '-', '-', '-', '-', 'GAGAL'];

                continue;
            }

            $total['halaman'] += $h['halaman_total'];
            $total['potongan'] += $h['potongan'];

            $baris[] = [
                $d->id,
                $h['metadata']['judul_dokumen'],
                $h['halaman_total'],
                $h['halaman_dilewati'] ? implode(',', $h['halaman_dilewati']) : '-',
                $h['potongan'],
                $h['metadata']['tahun_standar'] . ' / ' . $h['metadata']['kriteria_led'],
                $cek ? '-' : "{$h['disimpan']} / {$h['dihapus']}",
                'OK',
            ];
        }

        $this->newLine();
        $this->table(['ID', 'Judul', 'Halaman', 'Dilewati (<30 kar.)', 'Potongan', 'Tahun / kriteria LED', 'Disimpan / dihapus', 'Status'], $baris);
        $this->line("Total: {$total['halaman']} halaman, {$total['potongan']} potongan, {$gagal} gagal.");

        if (!$cek) {
            $this->bandingkan($pinecone);
        }

        return $gagal ? self::FAILURE : self::SUCCESS;
    }

    /** @return Collection<int, Document>|null */
    private function pilihDokumen(): ?Collection
    {
        if ($id = trim((string) $this->option('id'))) {
            $d = ctype_digit($id) ? Document::find((int) $id) : Document::where('google_drive_id', $id)->first();
            if (!$d) {
                $this->error("Dokumen {$id} tidak ada di tabel documents. Jalankan Sinkronisasi di halaman Dokumen dulu.");

                return null;
            }

            return collect([$d]);
        }

        if ($this->option('semua')) {
            // Hanya dokumen resmi: basis pengetahuan iterasi 1 juga hanya berisi dokumen ini
            $resmi = array_values(config('dokumen.drive', []));
            $dokumen = Document::whereIn('google_drive_id', $resmi)->orderBy('file_name')->get();

            $hilang = count($resmi) - $dokumen->count();
            if ($hilang > 0) {
                $this->warn("{$hilang} dokumen di config/dokumen.php belum ada di tabel documents (jalankan Sinkronisasi).");
            }

            $lain = Document::whereNotIn('google_drive_id', $resmi)->pluck('file_name');
            if ($lain->isNotEmpty()) {
                $this->warn('Tidak ikut dimuat (tidak terdaftar di config/dokumen.php): ' . $lain->implode(', '));
            }

            return $dokumen;
        }

        $this->error('Pilih --semua atau --id=.');

        return null;
    }

    /** Jumlah vektor di namespace dibandingkan dengan jumlah potongan yang tercatat. */
    private function bandingkan(KlienPinecone $pinecone): void
    {
        try {
            $stat = $pinecone->statistik();
        } catch (Throwable $e) {
            $this->warn('Statistik Pinecone tidak terbaca: ' . $e->getMessage());

            return;
        }

        $diPinecone = $stat['namespaces'][$pinecone->namespace()] ?? 0;
        $tercatat = (int) Document::sum('jumlah_potongan');

        $this->line("Vektor di namespace \"{$pinecone->namespace()}\": {$diPinecone} | potongan tercatat di database: {$tercatat}"
            . ($diPinecone === $tercatat ? ' (sama)' : ' (BERBEDA; statistik Pinecone bisa tertinggal beberapa detik, cek lagi dengan chatbot:cek)'));
    }
}
