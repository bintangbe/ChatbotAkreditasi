<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    protected $table = 'documents';

    protected $fillable = [
        'title',
        'file_name',
        'mime_type',
        'file_size',
        'google_drive_id',
        'google_drive_link',
        'uploaded_by',
        'path_berkas',
        'md5_berkas',
    ];

    // Status basis pengetahuan (Pinecone)
    public const BASIS_BELUM       = 'belum';
    public const BASIS_DIMUAT      = 'dimuat';
    public const BASIS_PERLU_ULANG = 'perlu_ulang';
    public const BASIS_GAGAL       = 'gagal';

    protected function casts(): array
    {
        return [
            'file_size'       => 'integer',
            'dimuat_pada'     => 'datetime',
            'jumlah_potongan' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    /** Ukuran file yang mudah dibaca, mis. "1,4 MB". */
    public function ukuranTampil(): string
    {
        $bytes = (int) $this->file_size;

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, ',', '.') . ' KB';
        }

        return $bytes . ' B';
    }

    /**
     * Kunci dokumen. Disimpan di kolom google_drive_id (nama kolom lama, migrasi lama tidak
     * diubah): untuk 16 dokumen resmi berisi ID Drive lama, untuk unggahan baru berisi ULID.
     * Dipakai sebagai nama file di server, awalan ID vektor, dan alamat penampil.
     */
    public function kunci(): string
    {
        return (string) $this->google_drive_id;
    }

    /**
     * Gagal       : percobaan muat terakhir gagal (vektor lama, bila ada, tetap dipakai)
     * Belum       : belum pernah berhasil dimuat
     * Perlu ulang : file di server atau nama dokumen sudah diganti sejak terakhir dimuat
     * Dimuat      : isi basis pengetahuan sama dengan file di server
     */
    public function statusBasis(): string
    {
        return match (true) {
            $this->galat_muat !== null                                              => self::BASIS_GAGAL,
            $this->md5_dimuat === null                                              => self::BASIS_BELUM,
            $this->md5_berkas !== null && $this->md5_berkas !== $this->md5_dimuat   => self::BASIS_PERLU_ULANG,
            $this->nama_dimuat !== null && $this->nama_dimuat !== $this->file_name  => self::BASIS_PERLU_ULANG,
            default                                                                 => self::BASIS_DIMUAT,
        };
    }
}
