<?php

namespace App\Console\Commands;

use App\Models\ChatLog;
use App\Services\ChatbotService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Mencoba chatbot versi Laravel dari terminal. Selalu memakai jalur Laravel
 * (apa pun isi CHATBOT_MESIN) dan dicatat dengan sumber "uji_manual" supaya
 * tidak ikut terhitung di Status Sistem. Tanpa memori percakapan.
 */
class ChatbotTanya extends Command
{
    protected $signature = 'chatbot:tanya
        {pertanyaan : Pertanyaan untuk chatbot}
        {--model= : Satu model tertentu, tanpa failover (mis. gemini-3.1-flash-lite)}';

    protected $description = 'Tanya chatbot versi Laravel dari terminal (dicatat sebagai uji_manual)';

    public function handle(ChatbotService $chatbot): int
    {
        config(['chatbot.mesin' => 'laravel']);

        $model = trim((string) $this->option('model')) ?: null;
        $this->line('Mengirim pertanyaan' . ($model ? " ke {$model} (tanpa failover)" : ' (urutan failover dari .env)') . '...');

        $h = $chatbot->tanya(
            (string) $this->argument('pertanyaan'),
            null,
            'cli-' . Str::uuid(),
            ChatLog::SUMBER_UJI_MANUAL,
            $model,
        );

        $log = $h['log'];

        $this->newLine();
        $this->line($h['reply']);
        $this->newLine();

        $this->table(['Rincian', 'Nilai'], [
            ['Status', $h['status']],
            ['Waktu', number_format($h['durasi_ms'] / 1000, 1, ',', '') . ' detik'],
            ['Penyedia / model', ($log?->penyedia ?? '-') . ' / ' . ($log?->model ?? '-')],
            ['Panggilan LLM', $log?->jumlah_panggilan ?? '-'],
            ['Pencarian dokumen', $log?->jumlah_pencarian ?? '-'],
            ['Token masuk / keluar', ($log?->token_masuk ?? 'tidak ada') . ' / ' . ($log?->token_keluar ?? 'tidak ada')],
            ['Rujukan terdeteksi', count($h['rujukan'])],
            ['ID chat_logs', $log?->id ?? 'gagal dicatat'],
        ]);

        foreach ($log?->percobaan ?? [] as $p) {
            $this->warn("Gagal: {$p['model']} ({$p['penyedia']}) {$p['jenis']}" . ($p['status'] ? " HTTP {$p['status']}" : '') . " setelah {$p['detik']} dtk: {$p['pesan']}");
        }

        if ($log?->potongan_diambil) {
            $this->table(['Potongan diambil', 'Halaman', 'Skor'], array_map(
                fn ($p) => [$p['dokumen'] ?? $p['id'], $p['halaman'] ?? '-', $p['skor']],
                $log->potongan_diambil
            ));
        }

        if ($h['status'] !== ChatLog::STATUS_SUCCESS && $log?->error_message) {
            $this->error(Str::limit($log->error_message, 600));
        }

        return $h['status'] === ChatLog::STATUS_SUCCESS ? self::SUCCESS : self::FAILURE;
    }
}
