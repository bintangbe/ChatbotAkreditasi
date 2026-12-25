<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatRating extends Model
{
    /** Kriteria Likert: kolom => label untuk tampilan & tabel skripsi. */
    public const KRITERIA = [
        'skor_relevansi' => 'Relevansi jawaban',
        'skor_kejelasan' => 'Kejelasan bahasa',
        'skor_rujukan'   => 'Ketepatan rujukan',
    ];

    protected $table = 'chat_ratings';

    protected $fillable = [
        'chat_log_id',
        'user_id',
        'skor_relevansi',
        'skor_kejelasan',
        'skor_rujukan',
        'komentar',
    ];

    protected function casts(): array
    {
        return [
            'skor_relevansi' => 'integer',
            'skor_kejelasan' => 'integer',
            'skor_rujukan'   => 'integer',
        ];
    }

    public function chatLog(): BelongsTo
    {
        return $this->belongsTo(ChatLog::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
