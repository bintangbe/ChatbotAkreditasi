<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestResult extends Model
{
    protected $table = 'test_results';

    protected $fillable = [
        'test_run_id',
        'test_question_id',
        'chat_log_id',
        'pertanyaan_dikirim',
        'jawaban_aktual',
        'rujukan_aktual',
        'status',
        'durasi_ms',
        'skor_akurasi',
        'skor_spesifisitas',
        'skor_ketepatan_rujukan',
        'catatan',
        'dinilai_oleh',
        'dinilai_pada',
    ];

    protected function casts(): array
    {
        return [
            'rujukan_aktual'         => 'array',
            'durasi_ms'              => 'integer',
            'skor_akurasi'           => 'integer',
            'skor_spesifisitas'      => 'integer',
            'skor_ketepatan_rujukan' => 'integer',
            'dinilai_pada'           => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(TestRun::class, 'test_run_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TestQuestion::class, 'test_question_id');
    }

    public function chatLog(): BelongsTo
    {
        return $this->belongsTo(ChatLog::class);
    }

    public function sudahDinilai(): bool
    {
        return $this->dinilai_pada !== null;
    }

    /**
     * Nama dokumen (tanpa halaman) dari rujukan_aktual, mis. "1_1_Standar_X hal. 5" -> "1_1_Standar_X".
     * Pasal tidak ikut dihitung.
     *
     * @return list<string> urut & unik
     */
    public function dokumenRujukan(): array
    {
        $docs = [];
        foreach ($this->rujukan_aktual ?? [] as $r) {
            if (preg_match('/^(.+) hal\. \d+$/u', (string) $r, $m)) {
                $docs[$m[1]] = true;
            }
        }
        $docs = array_keys($docs);
        sort($docs);

        return $docs;
    }
}
