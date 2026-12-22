<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ReferensiDiperbarui;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Mengirim "Update Informasi Keterbaruan Referensi" ke pengguna non-admin
 * setiap ada perubahan dokumen referensi di menu Dokumen (administrator).
 */
class NotifikasiReferensi
{
    /** Peran yang menerima notifikasi (pengguna Asisten AI). */
    public const PERAN_PENERIMA = ['kaprodi', 'tim_akreditasi', 'tim_gkm'];

    public function ditambahkan(string $judul, ?User $oleh): void
    {
        $this->kirim('ditambahkan', 'Dokumen referensi baru ditambahkan: "' . $judul . '".', $judul, $oleh);
    }

    public function diperbarui(string $judul, ?string $judulLama, bool $fileDiganti, ?User $oleh): void
    {
        $pesan = $fileDiganti
            ? 'Isi dokumen referensi "' . $judul . '" diperbarui ke versi terbaru.'
            : 'Dokumen referensi diperbarui: "' . $judul . '".';

        if ($judulLama !== null && $judulLama !== $judul) {
            $pesan .= ' (sebelumnya "' . $judulLama . '")';
        }

        $this->kirim('diperbarui', $pesan, $judul, $oleh);
    }

    public function dihapus(string $judul, ?User $oleh): void
    {
        $this->kirim('dihapus', 'Dokumen referensi "' . $judul . '" dihapus dan tidak lagi menjadi rujukan Asisten AI.', $judul, $oleh);
    }

    /** Kegagalan notifikasi hanya dicatat: tidak boleh membatalkan perubahan dokumen yang sudah tersimpan. */
    private function kirim(string $aksi, string $pesan, ?string $judul, ?User $oleh): void
    {
        try {
            $penerima = User::query()
                ->where('is_aktif', true)
                ->whereHas('roles', fn ($q) => $q->whereIn('kode', self::PERAN_PENERIMA))
                ->when($oleh, fn ($q) => $q->whereKeyNot($oleh->getKey()))
                ->get();

            if ($penerima->isNotEmpty()) {
                Notification::sendNow($penerima, new ReferensiDiperbarui($aksi, $pesan, $judul, $oleh?->name));
            }
        } catch (Throwable $e) {
            Log::warning('Notifikasi keterbaruan referensi gagal dikirim: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
