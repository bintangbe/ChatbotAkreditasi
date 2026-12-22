<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\GoogleDriveService;
use App\Services\PenyimpananDokumen;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sekali jalan: salin semua PDF dokumen dari Google Drive ke penyimpanan privat server.
 * Isi dicek dengan md5 dari Drive. File di Drive tidak dihapus atau diubah.
 * Dihapus bersama kode Google Drive setelah pemindahan selesai.
 */
class DokumenPindahLokal extends Command
{
    protected $signature = 'dokumen:pindah-lokal {--cek : Hanya laporkan, tidak menyalin}';

    protected $description = 'Salin PDF dokumen dari Google Drive ke penyimpanan privat server (sekali jalan)';

    public function handle(GoogleDriveService $drive, PenyimpananDokumen $penyimpanan): int
    {
        $baris = [];
        $gagal = 0;

        foreach (Document::orderBy('id')->get() as $d) {
            $kunci = $d->google_drive_id;

            if ($penyimpanan->ada($d) && md5($penyimpanan->isi($d)) === $d->md5_berkas) {
                $baris[] = [$d->id, $d->file_name, 'sudah ada', $d->md5_berkas];
                continue;
            }

            try {
                // Cache pratinjau lama hanya dipakai bila md5-nya sama dengan md5 di Drive
                $cache = storage_path('app/dokumen/' . $kunci . '.pdf');
                $isi = is_file($cache) ? file_get_contents($cache) : false;
                $sumber = 'cache';

                $unduhan = $drive->unduh($kunci);
                if ($isi === false || md5($isi) !== $unduhan['md5']) {
                    $isi = $unduhan['isi'];
                    $sumber = 'Drive';
                }

                if ($unduhan['md5'] !== null && md5($isi) !== $unduhan['md5']) {
                    throw new \RuntimeException('md5 tidak cocok dengan Drive');
                }

                if ($this->option('cek')) {
                    $baris[] = [$d->id, $d->file_name, "siap disalin dari {$sumber}", md5($isi)];
                    continue;
                }

                $h = $penyimpanan->simpan($kunci, $isi);
                $d->update(['path_berkas' => $h['path'], 'md5_berkas' => $h['md5'], 'file_size' => $h['ukuran']]);
                $baris[] = [$d->id, $d->file_name, "disalin dari {$sumber}", $h['md5']];
            } catch (Throwable $e) {
                $gagal++;
                $baris[] = [$d->id, $d->file_name, 'GAGAL: ' . mb_substr($e->getMessage(), 0, 80), '-'];
            }
        }

        $this->table(['ID', 'File', 'Hasil', 'md5'], $baris);
        $this->line(count($baris) . ' dokumen, ' . $gagal . ' gagal.');

        return $gagal ? self::FAILURE : self::SUCCESS;
    }
}
