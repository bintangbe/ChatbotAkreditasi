<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestRun extends Model
{
    protected $table = 'test_runs';

    protected $fillable = [
        'jenis',
        'test_question_id',
        'mode',
        'jumlah_rencana',
        'versi_prompt',
        'dijalankan_oleh',
        'selesai_pada',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_rencana' => 'integer',
            'selesai_pada'   => 'datetime',
        ];
    }

    public function results(): HasMany
    {
        return $this->hasMany(TestResult::class)->orderBy('id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TestQuestion::class, 'test_question_id');
    }

    public function penguji(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dijalankan_oleh')->withTrashed();
    }

    /** Label singkat untuk pilihan run, mis. "#3 · 27/11/2026 14:05 · prompt v1.0". */
    public function label(): string
    {
        return '#' . $this->id . ' · ' . $this->created_at?->format('d/m/Y H:i')
            . ($this->versi_prompt ? ' · prompt ' . $this->versi_prompt : '')
            . ($this->selesai_pada ? '' : ' · belum selesai');
    }
}
