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
        'mesin',
        'model_uji',
        'jeda_detik',
        'rencana_soal',
        'catatan_henti',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_rencana' => 'integer',
            'selesai_pada'   => 'datetime',
            'jeda_detik'     => 'integer',
            'rencana_soal'   => 'array',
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

    /** Label singkat untuk pilihan run, mis. "#3 · 27/11/2026 14:05 · prompt v1.0 · gemini-3.1-flash-lite". */
    public function label(): string
    {
        return '#' . $this->id . ' · ' . $this->created_at?->format('d/m/Y H:i')
            . ($this->versi_prompt ? ' · prompt ' . $this->versi_prompt : '')
            . ' · ' . $this->labelModel()
            . ($this->selesai_pada ? '' : ' · belum selesai');
    }

    /** "iterasi 1" untuk run versi lama, nama model untuk run satu model, atau "dengan cadangan". */
    public function labelModel(): string
    {
        if ($this->iterasiSatu()) {
            return 'iterasi 1';
        }

        return $this->model_uji ?: 'seperti pengguna (dengan cadangan)';
    }

    /** Run dari iterasi 1 (workflow lama): mesin kosong. */
    public function iterasiSatu(): bool
    {
        return $this->mesin !== 'laravel';
    }

    /**
     * Soal yang belum terjawab (untuk tombol Lanjutkan). Soal dikirim berurutan dan
     * kegagalan karena kuota tidak dicatat sebagai hasil, jadi soal ke-n hasil
     * pertama sudah terjawab dan sisanya belum.
     *
     * @return list<array{test_question_id: int, pertanyaan: string}>
     */
    public function soalTersisa(): array
    {
        return array_values(array_slice($this->rencana_soal ?? [], $this->results()->count()));
    }

    /** Run berhenti di tengah dan masih bisa dilanjutkan. */
    public function bisaDilanjutkan(): bool
    {
        return $this->selesai_pada === null && $this->rencana_soal !== null
            && $this->results()->count() < $this->jumlah_rencana;
    }
}
