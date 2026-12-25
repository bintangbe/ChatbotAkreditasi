<?php

namespace App\Services\Chatbot;

use App\Models\ChatLog;

/**
 * Riwayat percakapan dari chat_logs (pengganti node "Simple Memory", contextWindowLength 15).
 * Hanya tanya-jawab sukses dari halaman chat, sesi yang sama, DAN pengguna yang sama,
 * supaya memori pengguna lain tidak terbaca walau session_id-nya diketahui.
 */
class MemoriPercakapan
{
    /** @return list<array{role: string, content: string}> urut dari yang paling lama */
    public function riwayat(?int $userId, string $sessionId): array
    {
        if ($userId === null || trim($sessionId) === '') {
            return [];
        }

        $logs = ChatLog::query()
            ->where('sumber', ChatLog::SUMBER_CHAT)
            ->where('status', ChatLog::STATUS_SUCCESS)
            ->where('session_id', $sessionId)
            ->where('user_id', $userId)
            ->whereNotNull('jawaban')
            ->latest('id')
            ->limit((int) config('chatbot.memori.jumlah', 15))
            ->get(['id', 'pertanyaan', 'jawaban'])
            ->reverse();

        $pesan = [];
        foreach ($logs as $log) {
            $pesan[] = ['role' => 'user', 'content' => (string) $log->pertanyaan];
            $pesan[] = ['role' => 'assistant', 'content' => (string) $log->jawaban];
        }

        return $pesan;
    }
}
