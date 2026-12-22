<?php

namespace App\Services;

use App\Models\ChatLog;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Services\Chatbot\KlienLlm;

/**
 * Tab "Perbandingan Model" di halaman Pengujian: satu baris per run uji akurasi.
 * Metrik confusion matrix memakai EvaluasiPengujian::akurasi() yang sama dengan tab Akurasi.
 */
class PerbandinganModel
{
    public function __construct(private KlienLlm $llm)
    {
    }

    /** @return list<array> urut dari run terbaru */
    public function semua(): array
    {
        return TestRun::where('jenis', 'akurasi')->latest('id')->get()
            ->map(fn (TestRun $run) => $this->baris($run))
            ->all();
    }

    public function baris(TestRun $run): array
    {
        $results = $run->results()->with(['question', 'chatLog'])->get();
        $sukses = $results->where('status', ChatLog::STATUS_SUCCESS);
        $logSukses = $sukses->map(fn (TestResult $r) => $r->chatLog)->filter();
        $metrik = EvaluasiPengujian::akurasi($results);

        // Semua panggilan run ini, termasuk percobaan yang terkena kuota (tidak punya test_result)
        $semuaLog = ChatLog::where('session_id', 'like', 'uji-' . $run->id . '-%')->get(['jumlah_panggilan', 'status']);

        $denganToken = $logSukses->filter(fn (ChatLog $l) => $l->token_masuk !== null && $l->token_keluar !== null);

        return [
            'run'              => $run,
            'model'            => $run->labelModel(),
            'penyedia'         => $this->penyedia($run),
            'model_menjawab'   => $logSukses->whereNotNull('model')->countBy('model')->sortDesc()->all(),
            'jumlah_soal'      => $results->count(),
            'rencana'          => $run->jumlah_rencana,
            'gagal'            => $results->count() - $sukses->count(),
            'terkena_kuota'    => $semuaLog->count() - $results->count() > 0 ? $semuaLog->count() - $results->count() : 0,
            'metrik'           => $metrik,
            'rata_detik'       => $sukses->isEmpty() ? null : round($sukses->avg('durasi_ms') / 1000, 1),
            'rata_token_masuk' => $denganToken->isEmpty() ? null : (int) round($denganToken->avg('token_masuk')),
            'rata_token_keluar' => $denganToken->isEmpty() ? null : (int) round($denganToken->avg('token_keluar')),
            'rata_panggilan'   => $logSukses->whereNotNull('jumlah_panggilan')->isEmpty() ? null : round($logSukses->avg('jumlah_panggilan'), 1),
            'total_panggilan'  => $semuaLog->whereNotNull('jumlah_panggilan')->isEmpty() ? null : (int) $semuaLog->sum('jumlah_panggilan'),
            'biaya_per_1000'   => $this->biayaPer1000($denganToken->values()->all(), $logSukses->count()),
            // Belum lengkap: run belum selesai, atau ada jawaban sukses yang belum dinilai
            'belum_lengkap'    => $run->selesai_pada === null || $metrik['dinilai'] < $sukses->count(),
        ];
    }

    private function penyedia(TestRun $run): string
    {
        if ($run->iterasiSatu()) {
            return 'workflow lama';
        }

        if ($run->model_uji) {
            return $this->llm->modelDariNama($run->model_uji)['penyedia'] === 'openrouter' ? 'OpenRouter' : 'Google Gemini';
        }

        return 'Gemini + OpenRouter (cadangan)';
    }

    /**
     * Harga per 1 juta token [masuk, keluar] dalam USD, hanya untuk PERKIRAAN paket berbayar.
     * Model ":free" = 0. Model yang tidak ada di config/chatbot.php = tidak diketahui (null).
     *
     * @return array{0: float, 1: float}|null
     */
    public static function harga(?string $model): ?array
    {
        if ($model === null) {
            return null;
        }

        $daftar = config('chatbot.harga', []);
        if (isset($daftar[$model])) {
            return [(float) $daftar[$model][0], (float) $daftar[$model][1]];
        }

        return str_ends_with($model, ':free') ? [0.0, 0.0] : null;
    }

    /**
     * Perkiraan biaya (USD) untuk 1.000 pertanyaan = rata-rata biaya per jawaban sukses x 1.000.
     * Harga memakai model yang menjawab; token mencakup semua panggilan pertanyaan itu.
     * Null bila ada jawaban tanpa data token atau dengan harga model yang tidak diketahui.
     *
     * @param  list<ChatLog>  $logs  log sukses yang punya data token
     */
    private function biayaPer1000(array $logs, int $jumlahSukses): ?float
    {
        if (!$logs || count($logs) < $jumlahSukses) {
            return null;
        }

        $total = 0.0;
        foreach ($logs as $l) {
            $h = self::harga($l->model);
            if ($h === null) {
                return null;
            }
            $total += $l->token_masuk / 1_000_000 * $h[0] + $l->token_keluar / 1_000_000 * $h[1];
        }

        return round($total / count($logs) * 1000, 2);
    }
}
