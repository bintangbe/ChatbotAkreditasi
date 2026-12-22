<?php

namespace App\Services;

use App\Models\ChatLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Satu-satunya jalur ke webhook n8n: dipakai halaman Tanya Asisten AI dan
 * modul Pengujian Chatbot. Setiap pertanyaan dicatat ke chat_logs
 * (durasi, status, rujukan terdeteksi, pesan error).
 */
class ChatbotService
{
    public const PESAN_GAGAL = 'Maaf, sistem sedang mengalami gangguan. Silakan coba beberapa saat lagi.';

    /**
     * @return array{reply: string, sources: array, status: string, durasi_ms: int, rujukan: list<string>, log: ?ChatLog}
     *   reply   teks untuk ditampilkan (PESAN_GAGAL bila gagal)
     *   sources chip referensi bertautan (hanya dokumen terdaftar)
     *   rujukan rujukan yang terdeteksi (dokumen + pasal), sama dengan chat_logs.rujukan_terdeteksi
     */
    public function tanya(string $pertanyaan, ?int $userId, string $sessionId, string $sumber = ChatLog::SUMBER_CHAT): array
    {
        $mulai    = microtime(true);
        $durasiMs = 0;
        $status   = ChatLog::STATUS_ERROR;
        $jawaban  = null;
        $errorMsg = null;
        $reply    = self::PESAN_GAGAL;

        try {
            $response = Http::timeout(30)->post(config('services.n8n.webhook_url'), [
                'chatInput' => $pertanyaan,
                'sessionId' => $sessionId,
            ]);

            $durasiMs = $this->durasiSejak($mulai);
            $rawBody  = $response->body();

            // Catat respons mentah ke log (untuk debugging developer, tidak tampil ke user)
            Log::info('Respons mentah n8n: ' . $rawBody);

            // Kalau n8n merespons dengan status error (4xx/5xx, termasuk HTTP 500)
            if ($response->failed()) {
                Log::error('n8n merespons dengan status gagal: ' . $response->status() . ' | Body: ' . $rawBody);

                // 408/504 = n8n atau proxy di depannya kehabisan waktu
                $status   = in_array($response->status(), [408, 504], true) ? ChatLog::STATUS_TIMEOUT : ChatLog::STATUS_ERROR;
                $errorMsg = 'HTTP ' . $response->status() . ': ' . mb_substr($rawBody, 0, 2000);
            } else {
                $jawabanN8n = json_decode($rawBody, true);

                if (is_array($jawabanN8n)) {
                    if (isset($jawabanN8n['output'])) {
                        $reply = $jawabanN8n['output'];
                    } elseif (isset($jawabanN8n[0]['output'])) {
                        $reply = $jawabanN8n[0]['output'];
                    } elseif (isset($jawabanN8n['text'])) {
                        $reply = $jawabanN8n['text'];
                    } else {
                        // JSON valid tapi strukturnya tidak dikenali
                        Log::warning('Struktur respons n8n tidak dikenali: ' . $rawBody);
                        $errorMsg = 'Struktur respons n8n tidak dikenali';
                    }
                } else {
                    // Bukan JSON sama sekali
                    Log::warning('Respons n8n bukan JSON valid: ' . $rawBody);
                    $errorMsg = 'Respons n8n bukan JSON valid';
                }

                // Jawaban hanya dianggap sukses kalau benar-benar didapat dari n8n
                if ($errorMsg === null) {
                    $status  = ChatLog::STATUS_SUCCESS;
                    $jawaban = (string) $reply;
                } else {
                    $errorMsg .= ': ' . mb_substr($rawBody, 0, 2000);
                }
            }
        } catch (\Exception $e) {
            Log::error('Error Laravel saat menghubungi n8n: ' . $e->getMessage());

            // cURL error 28 = melewati batas Http::timeout()
            $isTimeout = $e instanceof ConnectionException
                && (str_contains($e->getMessage(), 'cURL error 28') || stripos($e->getMessage(), 'timed out') !== false);

            $status   = $isTimeout ? ChatLog::STATUS_TIMEOUT : ChatLog::STATUS_ERROR;
            $durasiMs = $durasiMs ?: $this->durasiSejak($mulai);
            $errorMsg = get_class($e) . ': ' . $e->getMessage();
        }

        $rujukan = $jawaban !== null ? $this->detectRujukan($jawaban) : [];

        return [
            'reply'     => (string) $reply,
            'sources'   => $status === ChatLog::STATUS_SUCCESS ? $this->extractSources($jawaban) : [],
            'status'    => $status,
            'durasi_ms' => $durasiMs,
            'rujukan'   => $rujukan,
            'log'       => $this->catatChat($userId, $sumber, $pertanyaan, $jawaban, $status, $durasiMs, $rujukan, $errorMsg),
        ];
    }

    private function durasiSejak(float $mulai): int
    {
        return (int) round((microtime(true) - $mulai) * 1000);
    }

    /**
     * Simpan satu baris chat_logs. Kegagalan menulis log tidak boleh
     * menggagalkan jawaban ke pengguna, jadi errornya hanya dicatat.
     */
    private function catatChat(
        ?int $userId,
        string $sumber,
        string $pertanyaan,
        ?string $jawaban,
        string $status,
        int $durasiMs,
        array $rujukan,
        ?string $errorMessage,
    ): ?ChatLog {
        try {
            return ChatLog::create([
                'user_id'            => $userId,
                'sumber'             => $sumber,
                'pertanyaan'         => $pertanyaan,
                'jawaban'            => $jawaban,
                'status'             => $status,
                'durasi_ms'          => $durasiMs,
                'jumlah_rujukan'     => count($rujukan),
                'rujukan_terdeteksi' => $rujukan ?: null,
                'versi_prompt'       => config('services.n8n.prompt_version', 'v1.0'),
                'error_message'      => $errorMessage,
            ]);
        } catch (Throwable $e) {
            Log::error('Gagal menyimpan chat_logs: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Daftar rujukan unik yang dikutip di jawaban, untuk dicatat di chat_logs:
     *  - dokumen + halaman (contoh: "1_7_Standar_Pengelolaan_Pembelajaran hal. 9"),
     *    termasuk dokumen yang belum terdaftar di config/dokumen.php
     *  - pasal/ayat (contoh: "Pasal 5 ayat (2)")
     *
     * @return list<string>
     */
    public function detectRujukan(string $text): array
    {
        $rujukan = [];

        // 1) Dokumen terdaftar (nama dicocokkan longgar, lihat cariRujukanTerdaftar)
        $terdaftar = $this->cariRujukanTerdaftar($text);
        foreach ($terdaftar as $r) {
            $rujukan[] = $r['doc'] . ' hal. ' . $r['page'];
        }

        // 2) Dokumen lain yang belum terdaftar: kosongkan dulu bagian yang sudah
        //    dikenali supaya tidak tercatat dua kali dengan nama terpotong
        foreach (array_reverse($terdaftar) as $r) {
            $text = substr_replace($text, str_repeat(' ', $r['panjang']), $r['offset'], $r['panjang']);
        }

        $dokumenPattern = '/\b([A-Za-z0-9]+(?:_[A-Za-z0-9]+)+)(?:\.pdf)?\s*\([^)]*?Halaman:?\s*(\d+)[^)]*\)/u';
        if (preg_match_all($dokumenPattern, $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $rujukan[] = $m[1] . ' hal. ' . (int) $m[2];
            }
        }

        $pasalPattern = '/\bPasal\s+\d+[A-Z]?(?:\s+ayat\s*\(?\d+\)?)?/iu';
        if (preg_match_all($pasalPattern, $text, $matches)) {
            foreach ($matches[0] as $pasal) {
                // Seragamkan penulisan: "pasal 5 ayat 2" -> "Pasal 5 ayat (2)"
                $pasal = preg_replace('/\s+/', ' ', trim($pasal));
                $pasal = preg_replace('/^pasal/i', 'Pasal', $pasal);
                $pasal = preg_replace('/ayat\s*\(?(\d+)\)?/i', 'ayat ($1)', $pasal);
                $rujukan[] = $pasal;
            }
        }

        return array_values(array_unique($rujukan));
    }

    /**
     * Cari rujukan dokumen di teks jawaban, misalnya:
     *   1_7_Standar_Pengelolaan_Pembelajaran (tahun standar 2020, Halaman: 9)
     * lalu ubah menjadi link Google Drive + gambar pratinjau.
     * Link HANYA dibuat dari daftar di config/dokumen.php, bukan dari teks AI.
     */
    public function extractSources(string $text): array
    {
        $drive = config('dokumen.drive', []);
        $sources = [];

        foreach ($this->cariRujukanTerdaftar($text) as ['doc' => $doc, 'page' => $page]) {
            if ($page < 1) {
                continue;
            }

            $key = $doc . '#' . $page;
            if (isset($sources[$key])) {
                continue; // hindari referensi dobel
            }

            $fileId = $drive[$doc];

            // "1_7_Standar_Pengelolaan_Pembelajaran-" -> "Standar Pengelolaan Pembelajaran"
            $label = trim(str_replace('_', ' ', preg_replace('/^\d+(?:_\d+)*_/', '', $doc)), ' -');

            $sources[$key] = [
                'doc'      => $doc,
                'label'    => $label,
                'page'     => $page,
                // Klik: buka dokumen di Google Drive pada halaman terkait
                'url'      => "https://drive.google.com/file/d/{$fileId}/view#page={$page}",
                // Hover: gambar halaman (hasil tools/render_previews.py)
                'preview'  => asset("previews/{$doc}/p{$page}.jpg"),
                // Cadangan kalau gambar halaman belum ada: thumbnail Drive (halaman 1)
                'fallback' => "https://drive.google.com/thumbnail?id={$fileId}&sz=w600",
            ];
        }

        return array_values($sources);
    }

    /**
     * Cari kutipan "<nama dokumen> (… Halaman: N …)" untuk setiap dokumen di
     * config/dokumen.php. Nama dicocokkan secara longgar: "_", spasi, dan "-"
     * dianggap setara, huruf besar/kecil diabaikan, dan "-" atau ")" di akhir
     * nama boleh ada atau tidak. Dengan begitu nama seperti
     * "5_2_Standar_Kemahasiswaan-" atau "… LAM Infokom (1)" tetap dikenali.
     *
     * @return list<array{doc: string, page: int, offset: int, panjang: int}> urut sesuai posisi di teks
     */
    private function cariRujukanTerdaftar(string $text): array
    {
        $hasil = [];

        foreach (array_keys(config('dokumen.drive', [])) as $doc) {
            $bagian = preg_split('/[^A-Za-z0-9]+/', $doc, -1, PREG_SPLIT_NO_EMPTY);
            if (!$bagian) {
                continue;
            }

            $nama = implode('[^A-Za-z0-9]+', array_map(fn ($b) => preg_quote($b, '/'), $bagian));
            $pola = '/(?<![A-Za-z0-9])' . $nama . '\)?[-_\s]*(?:\.pdf)?\s*\([^)]*?Halaman:?\s*(\d+)[^)]*\)/iu';

            if (preg_match_all($pola, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($matches as $m) {
                    $hasil[] = [
                        'doc'     => $doc,
                        'page'    => (int) $m[1][0],
                        'offset'  => $m[0][1],
                        'panjang' => strlen($m[0][0]),
                    ];
                }
            }
        }

        usort($hasil, fn ($a, $b) => $a['offset'] <=> $b['offset']);

        return $hasil;
    }
}
