<?php

namespace App\Services;

use App\Models\Document;

/**
 * Dokumen yang boleh dirujuk chatbot: 16 dokumen resmi di config/dokumen.php,
 * ditambah dokumen lain yang sudah diunggah dan dimuat di halaman Dokumen.
 * Hanya dokumen di daftar ini yang dibuatkan kartu Referensi dan boleh dibuka
 * oleh pengguna non-administrator.
 *
 * Didaftarkan "scoped" di AppServiceProvider: hasilnya disimpan selama satu permintaan,
 * karena halaman indikator memanggilnya untuk setiap baris.
 */
class DaftarDokumen
{
    /** @var array<string, string>|null */
    private ?array $simpanan = null;

    /** @return array<string, string> nama dokumen (nama file tanpa .pdf) => kunci */
    public function semua(): array
    {
        return $this->simpanan ??= $this->baca();
    }

    /** @return array<string, string> */
    private function baca(): array
    {
        $daftar = config('dokumen.resmi', []);

        $dimuat = Document::whereNotNull('md5_dimuat')->whereNotNull('path_berkas')
            ->orderBy('id')->get(['file_name', 'nama_dimuat', 'google_drive_id']);

        foreach ($dimuat as $d) {
            // Nama saat dimuat: judul inilah yang dikutip chatbot sampai dokumen dimuat ulang
            $daftar[pathinfo($d->nama_dimuat ?? $d->file_name, PATHINFO_FILENAME)] ??= $d->google_drive_id;
        }

        return $daftar;
    }

    /** @return list<string> */
    public function kunci(): array
    {
        return array_values(array_unique($this->semua()));
    }

    public function terdaftar(string $kunci): bool
    {
        return in_array($kunci, $this->semua(), true);
    }

    /** Alamat penampil dokumen di aplikasi (butuh login). Relatif, supaya tidak bergantung pada APP_URL. */
    public static function urlLihat(string $kunci, ?int $halaman = null): string
    {
        return '/asisten-ai/dokumen/' . rawurlencode($kunci) . ($halaman ? '?page=' . $halaman : '');
    }
}
