<?php

namespace App\Services\Chatbot;

use RuntimeException;

/**
 * Kegagalan satu panggilan LLM. Jenisnya dipakai PengelolaLlm untuk
 * memutuskan pindah model dan untuk dicatat di chat_logs.percobaan.
 */
class GagalLlm extends RuntimeException
{
    public const KONEKSI     = 'koneksi';
    public const TIMEOUT     = 'timeout';
    public const HTTP        = 'http';
    public const KOSONG      = 'jawaban_kosong';
    public const KONFIGURASI = 'konfigurasi'; // 400/401/403, atau kunci/model belum diisi

    public function __construct(
        public readonly string $jenis,
        string $pesan,
        public readonly ?int $statusHttp = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($pesan);
    }

    /** Dari kode HTTP gagal: 400, 401, 403 = salah konfigurasi; selain itu gangguan biasa. */
    public static function dariHttp(int $status, string $body, ?int $retryAfter = null): self
    {
        $jenis = in_array($status, [400, 401, 403], true) ? self::KONFIGURASI : self::HTTP;

        return new self($jenis, 'HTTP ' . $status . ': ' . self::ringkas($body), $status, $retryAfter);
    }

    /**
     * Lama menunggu (detik) yang diminta server saat HTTP 429: header Retry-After,
     * atau retryDelay di body error Google ("30s"). Null bila tidak ada.
     */
    public static function retryAfterDari(\Illuminate\Http\Client\Response $res): ?int
    {
        $header = $res->header('Retry-After');
        if (is_numeric($header)) {
            return max(1, (int) ceil((float) $header));
        }

        if (preg_match('/"retryDelay"\s*:\s*"(\d+(?:\.\d+)?)s"/', $res->body(), $m)) {
            return max(1, (int) ceil((float) $m[1]));
        }

        return null;
    }

    public static function ringkas(string $teks, int $maks = 300): string
    {
        return mb_strimwidth(preg_replace('/\s+/', ' ', $teks) ?? $teks, 0, $maks, '…');
    }
}
