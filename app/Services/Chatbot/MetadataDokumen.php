<?php

namespace App\Services\Chatbot;

use App\Services\DaftarDokumen;

/**
 * Metadata dokumen dari nama file (pengganti node "Edit Fields").
 * Aturan disalin dari workflow iterasi 1, dengan satu perbaikan: dokumen PerBAN-PT
 * diberi kriteria_led "Tidak diketahui". Di iterasi 1 nilainya keliru "C1, ..., C6"
 * karena nama filenya mengandung kata "Lampiran".
 */
class MetadataDokumen
{
    private const TIDAK_DIKETAHUI = 'Tidak diketahui';

    private const PETA_LED = [
        '1.1' => 'C1, C2, C6', '1.2' => 'C1, C2', '1.3' => 'C2', '1.4' => 'C2',
        '1.5' => 'C2, C3, C4, C5', '1.6' => 'C2, C5', '2.1' => 'C3', '2.2' => 'C3',
        '3.1' => 'C4', '3.2' => 'C4', '5.2' => 'C2', '5.3' => 'C2', '5.4' => 'C1, C5, C6',
    ];

    /**
     * @param  string  $namaFile  nama file, termasuk ".pdf"
     * @param  string  $kunci     kunci dokumen (documents.google_drive_id)
     * @return array{nama_dokumen: string, tahun_standar: string, jenis_dokumen: string, kategori_standar: string,
     *               file_url: string, kode_standar: string, kriteria_led: string, judul_dokumen: string}
     */
    public function dari(string $namaFile, string $kunci): array
    {
        $n = mb_strtolower($namaFile);
        $perban = str_contains($n, 'perban');
        $lampiran = str_contains($n, 'lampiran');
        $kode = preg_match('/^([0-9])_([0-9])_/', $namaFile, $m) ? $m[1] . '.' . $m[2] : null;

        return [
            'nama_dokumen'     => $namaFile,
            'tahun_standar'    => $this->tahun($n, $perban, $lampiran),
            'jenis_dokumen'    => $perban ? 'Peraturan Akreditasi LAM INFOKOM' : ($lampiran ? 'Lampiran Standar SPMI' : 'Standar SPMI'),
            'kategori_standar' => $this->kategori($n, $perban, $lampiran),
            // Penampil di aplikasi (butuh login), bukan tautan Google Drive
            'file_url'         => DaftarDokumen::urlLihat($kunci),
            'kode_standar'     => $this->kodeStandar($kode, $n, $perban, $lampiran),
            'kriteria_led'     => $this->kriteriaLed($kode, $perban, $lampiran),
            'judul_dokumen'    => $this->judul($namaFile),
        ];
    }

    private function tahun(string $n, bool $perban, bool $lampiran): string
    {
        if ($perban) {
            return '2025';
        }
        if ($lampiran) {
            return '2024';
        }

        return preg_match('/^[1-5]_[0-9]_/', $n) ? '2020' : self::TIDAK_DIKETAHUI;
    }

    private function kategori(string $n, bool $perban, bool $lampiran): string
    {
        return match (true) {
            $perban && str_contains($n, '39') => 'Kriteria dan Matriks Penilaian LAM INFOKOM 2025',
            $perban                           => 'Standar Akreditasi LAM INFOKOM 2025',
            $lampiran                         => 'Lampiran Indikator Kinerja SPMI',
            str_starts_with($n, '1_')         => 'Standar Pendidikan',
            str_starts_with($n, '2_')         => 'Standar Penelitian',
            str_starts_with($n, '3_')         => 'Standar Pengabdian kepada Masyarakat',
            str_starts_with($n, '5_')         => 'Standar Bidang Non-Akademik',
            default                           => self::TIDAK_DIKETAHUI,
        };
    }

    private function kodeStandar(?string $kode, string $n, bool $perban, bool $lampiran): string
    {
        return match (true) {
            $kode !== null                    => 'Tel_U-UT-REK-SPM-SN-' . $kode,
            $perban && str_contains($n, '39') => 'PerBAN-PT 39/2025',
            $perban                           => 'PerBAN-PT 11/2025',
            $lampiran                         => 'Tel_U-UT-REK-SPM-SN (Lampiran)',
            default                           => self::TIDAK_DIKETAHUI,
        };
    }

    private function kriteriaLed(?string $kode, bool $perban, bool $lampiran): string
    {
        if ($kode !== null) {
            return self::PETA_LED[$kode] ?? self::TIDAK_DIKETAHUI;
        }

        // Perbaikan dari iterasi 1: PerBAN-PT dicek lebih dulu daripada "lampiran"
        if ($perban) {
            return self::TIDAK_DIKETAHUI;
        }

        return $lampiran ? 'C1, C2, C3, C4, C5, C6' : self::TIDAK_DIKETAHUI;
    }

    private function judul(string $namaFile): string
    {
        $asli = preg_replace('/\.pdf$/i', '', $namaFile);
        $n = mb_strtolower($asli);

        if (str_contains($n, 'perban') && str_contains($n, '39')) {
            return 'Peraturan BAN-PT No. 39 Tahun 2025 tentang Kriteria Melampaui SN Dikti Prodi LAM INFOKOM';
        }
        if (str_contains($n, 'perban')) {
            return 'Peraturan BAN-PT No. 11 Tahun 2025 tentang Standar Unggul LAM INFOKOM';
        }
        if (str_contains($n, 'lampiran')) {
            return 'Lampiran Standar SPMI';
        }
        if (preg_match('/^([0-9])_([0-9])_(.*)$/', $asli, $m)) {
            return $m[1] . '.' . $m[2] . ' ' . trim(preg_replace('/_+/', ' ', preg_replace('/-+[0-9]*$/', '', $m[3])));
        }

        return trim(preg_replace('/_+/', ' ', $asli));
    }
}
