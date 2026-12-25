<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * "Update Informasi Keterbaruan Referensi": dikirim ke Kaprodi, Tim Akreditasi, dan Tim GKM
 * setiap kali administrator menambah, mengubah, menghapus, atau menyinkronkan dokumen referensi.
 * Disimpan di tabel `notifications` (channel database), dikirim langsung tanpa antrean.
 */
class ReferensiDiperbarui extends Notification
{
    /**
     * @param string        $aksi   ditambahkan | diperbarui | dihapus | sinkron
     * @param string        $pesan  kalimat yang ditampilkan ke pengguna
     * @param string|null   $judul  judul dokumen (null untuk sinkronisasi)
     * @param string|null   $oleh   nama administrator
     */
    public function __construct(
        public string $aksi,
        public string $pesan,
        public ?string $judul = null,
        public ?string $oleh = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'aksi'  => $this->aksi,
            'pesan' => $this->pesan,
            'judul' => $this->judul,
            'oleh'  => $this->oleh,
        ];
    }
}
