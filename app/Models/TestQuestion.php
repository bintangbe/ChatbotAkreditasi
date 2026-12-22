<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestQuestion extends Model
{
    public const KATEGORI = [
        'dalam_cakupan'  => 'Dalam cakupan',
        'lintas_dokumen' => 'Lintas dokumen',
        'luar_cakupan'   => 'Luar cakupan',
    ];

    protected $table = 'test_questions';

    protected $fillable = [
        'pertanyaan',
        'kategori',
        'jawaban_diharapkan',
        'rujukan_diharapkan',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** Kasus negatif: chatbot seharusnya menolak / menyatakan di luar cakupan. */
    public function isNegatif(): bool
    {
        return $this->kategori === 'luar_cakupan';
    }

    public function labelKategori(): string
    {
        return self::KATEGORI[$this->kategori] ?? $this->kategori;
    }

    /** @return list<string> nama dokumen yang diharapkan, satu per baris */
    public function daftarRujukanDiharapkan(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $this->rujukan_diharapkan))));
    }

    public function results(): HasMany
    {
        return $this->hasMany(TestResult::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
