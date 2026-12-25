<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatLog extends Model
{
    public const STATUS_SUCCESS = 'success';
    public const STATUS_ERROR   = 'error';
    public const STATUS_TIMEOUT = 'timeout';

    public const SUMBER_CHAT        = 'chat';
    public const SUMBER_AKURASI     = 'uji_akurasi';
    public const SUMBER_RELIABILITAS = 'uji_reliabilitas';
    // Pertanyaan dari perintah chatbot:tanya; tidak dihitung di Status Sistem
    public const SUMBER_UJI_MANUAL  = 'uji_manual';

    protected $table = 'chat_logs';

    protected $fillable = [
        'user_id',
        'sumber',
        'pertanyaan',
        'jawaban',
        'status',
        'durasi_ms',
        'jumlah_rujukan',
        'rujukan_terdeteksi',
        'versi_prompt',
        'error_message',
        'session_id',
        'penyedia',
        'model',
        'jumlah_panggilan',
        'jumlah_pencarian',
        'token_masuk',
        'token_keluar',
        'percobaan',
        'potongan_diambil',
    ];

    protected function casts(): array
    {
        return [
            'durasi_ms'          => 'integer',
            'jumlah_rujukan'     => 'integer',
            'rujukan_terdeteksi' => 'array',
            'jumlah_panggilan'   => 'integer',
            'jumlah_pencarian'   => 'integer',
            'token_masuk'        => 'integer',
            'token_keluar'       => 'integer',
            'percobaan'          => 'array',
            'potongan_diambil'   => 'array',
        ];
    }

    /** Dijawab model cadangan: ada model lain yang gagal lebih dulu (failover). */
    public function memakaiCadangan(): bool
    {
        return $this->status === self::STATUS_SUCCESS && !empty($this->percobaan);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(ChatRating::class);
    }
}
