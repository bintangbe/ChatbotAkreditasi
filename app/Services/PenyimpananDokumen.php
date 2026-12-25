<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Penyimpanan PDF dokumen di server sendiri (disk "local" = storage/app/private).
 * Folder ini tidak bisa diakses lewat URL; file hanya disajikan lewat route yang
 * butuh login (chat.doc), jadi tidak ada file yang dibagikan ke pihak ketiga.
 */
class PenyimpananDokumen
{
    public const FOLDER = 'dokumen';

    public function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    /** Kunci baru untuk dokumen yang diunggah. Hanya huruf kecil dan angka, aman untuk URL dan ID vektor. */
    public function buatKunci(): string
    {
        return Str::lower((string) Str::ulid());
    }

    public function pathUntuk(string $kunci): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $kunci)) {
            throw new RuntimeException('Kunci dokumen tidak valid.');
        }

        return self::FOLDER . '/' . $kunci . '.pdf';
    }

    /**
     * Simpan isi PDF untuk kunci tertentu (menimpa yang lama).
     *
     * @return array{path: string, md5: string, ukuran: int}
     */
    public function simpan(string $kunci, string $isi): array
    {
        if (!str_starts_with($isi, '%PDF')) {
            throw new RuntimeException('File bukan PDF.');
        }

        $path = $this->pathUntuk($kunci);

        // Tulis ke file sementara lalu ganti nama, supaya file lama tidak rusak bila penulisan gagal
        $sementara = $path . '.tmp';
        if (!$this->disk()->put($sementara, $isi)) {
            throw new RuntimeException('File gagal disimpan di server.');
        }
        $this->disk()->delete($path);
        if (!$this->disk()->move($sementara, $path)) {
            $this->disk()->delete($sementara);
            throw new RuntimeException('File gagal disimpan di server.');
        }

        return ['path' => $path, 'md5' => md5($isi), 'ukuran' => strlen($isi)];
    }

    /** @return array{path: string, md5: string, ukuran: int} */
    public function simpanUnggahan(string $kunci, UploadedFile $file): array
    {
        $isi = file_get_contents($file->getRealPath());
        if ($isi === false) {
            throw new RuntimeException('File sementara tidak dapat dibaca.');
        }

        return $this->simpan($kunci, $isi);
    }

    public function ada(Document $dokumen): bool
    {
        return $dokumen->path_berkas !== null && $this->disk()->exists($dokumen->path_berkas);
    }

    /** Path absolut, untuk response()->file(). */
    public function pathAbsolut(Document $dokumen): string
    {
        if (!$this->ada($dokumen)) {
            throw new RuntimeException("File dokumen \"{$dokumen->title}\" tidak ada di penyimpanan server.");
        }

        return $this->disk()->path($dokumen->path_berkas);
    }

    public function isi(Document $dokumen): string
    {
        $isi = $this->disk()->get($this->pathTersimpan($dokumen));
        if ($isi === null) {
            throw new RuntimeException("File dokumen \"{$dokumen->title}\" tidak dapat dibaca.");
        }

        return $isi;
    }

    public function hapus(Document $dokumen): void
    {
        if ($dokumen->path_berkas !== null) {
            $this->disk()->delete($dokumen->path_berkas);
        }
    }

    private function pathTersimpan(Document $dokumen): string
    {
        if (!$this->ada($dokumen)) {
            throw new RuntimeException("File dokumen \"{$dokumen->title}\" tidak ada di penyimpanan server.");
        }

        return $dokumen->path_berkas;
    }
}
