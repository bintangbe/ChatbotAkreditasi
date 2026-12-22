<?php

namespace App\Services;

use App\Models\Document;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Menyelaraskan tabel `documents` dengan isi folder Google Drive:
 *  - file baru di Drive            -> dibuat di database (uploaded_by = null)
 *  - file yang namanya/ukurannya/isinya (md5) berubah -> diperbarui
 *  - baris yang filenya sudah tidak ada di Drive -> dihapus dari database
 */
class DocumentSyncService
{
    public function __construct(private GoogleDriveService $drive)
    {
    }

    /**
     * @return array{baru: int, diperbarui: int, dihapus: int, total: int}
     */
    public function jalankan(): array
    {
        // Baca Drive lebih dulu. Kalau gagal, exception keluar sebelum database disentuh,
        // jadi data lokal tidak pernah terhapus gara-gara Drive tidak terbaca.
        $files = collect($this->drive->listFolderFiles())->keyBy('id');

        $stat = ['baru' => 0, 'diperbarui' => 0, 'dihapus' => 0];

        DB::transaction(function () use ($files, &$stat) {
            $ada = Document::query()->get()->keyBy('google_drive_id');

            foreach ($files as $id => $f) {
                $doc = $ada->get($id);

                if (!$doc) {
                    $baru = new Document([
                        'title'             => $this->judulDari($f['name']),
                        'file_name'         => $f['name'],
                        'mime_type'         => $f['mimeType'],
                        'file_size'         => $f['size'],
                        'google_drive_id'   => $id,
                        'google_drive_link' => $f['webViewLink'],
                        'drive_md5'         => $f['md5Checksum'] ?? null,
                        'uploaded_by'       => null,
                    ]);

                    if ($f['createdTime']) {
                        $waktu = Carbon::parse($f['createdTime']);
                        $baru->created_at = $waktu;
                        $baru->updated_at = $waktu;
                    }

                    $baru->save();
                    $stat['baru']++;

                    continue;
                }

                // Nama diubah langsung di Drive -> judul ikut menyesuaikan
                if ($doc->file_name !== $f['name']) {
                    $doc->title     = $this->judulDari($f['name']);
                    $doc->file_name = $f['name'];
                }

                $doc->mime_type         = $f['mimeType'];
                $doc->file_size         = $f['size'];
                $doc->google_drive_link = $f['webViewLink'];

                // Isi file diganti langsung di Drive: cache pratinjau usang, dan
                // status basis pengetahuan menjadi "Perlu dimuat ulang"
                $md5 = $f['md5Checksum'] ?? null;
                if ($md5 !== null && $doc->drive_md5 !== $md5) {
                    if ($doc->drive_md5 !== null) {
                        $doc->hapusCachePratinjau();
                    }
                    $doc->drive_md5 = $md5;
                }

                if ($doc->isDirty()) {
                    $doc->save();
                    $stat['diperbarui']++;
                }
            }

            foreach ($ada as $id => $doc) {
                if (!$files->has($id)) {
                    $doc->delete();
                    $stat['dihapus']++;
                }
            }
        });

        $stat['total'] = Document::count();

        // Ditampilkan di Status Sistem sebagai "sinkron terakhir"
        Cache::forever(StatusSistem::CACHE_SINKRON, now()->toIso8601String());

        return $stat;
    }

    /** Judul = nama file tanpa ekstensi. */
    private function judulDari(string $namaFile): string
    {
        $judul = trim(pathinfo($namaFile, PATHINFO_FILENAME));

        return mb_substr($judul !== '' ? $judul : $namaFile, 0, 255);
    }
}
