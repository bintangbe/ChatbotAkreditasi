<?php

namespace App\Services\Chatbot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Embedding dokumen dan pertanyaan dengan satu model Gemini (pengganti node
 * "Embeddings Google Gemini"). Memakai endpoint native batchEmbedContents karena
 * hanya endpoint ini yang menerima taskType (RETRIEVAL_DOCUMENT / RETRIEVAL_QUERY).
 */
class KlienEmbedding
{
    public const DOKUMEN    = 'RETRIEVAL_DOCUMENT';
    public const PERTANYAAN = 'RETRIEVAL_QUERY';

    // Jeda bertahap saat kuota habis dan server tidak menyebut lama tunggu (detik)
    private const JEDA_BERTAHAP = [15, 30, 60, 120, 120];

    /**
     * @param  list<string>  $teks
     * @param  bool  $bolehMenunggu  true saat memuat dokumen: HTTP 429 ditunggu lalu diulang.
     *                               false saat pengguna chat: langsung gagal.
     * @param  callable(string): void|null  $lapor  pesan progres (mis. "menunggu kuota 30 detik")
     * @return list<list<float>>  satu vektor per teks, urutan sama
     */
    public function sematkan(array $teks, string $jenisTugas, int $dimensi, bool $bolehMenunggu = false, ?callable $lapor = null): array
    {
        $cfg   = config('chatbot.embedding');
        $kunci = trim((string) ($cfg['kunci'] ?? ''));

        if ($kunci === '' || empty($cfg['model'])) {
            throw new RuntimeException('GEMINI_API_KEY atau CHATBOT_MODEL_EMBEDDING belum diisi.');
        }

        $model  = 'models/' . preg_replace('#^models/#', '', $cfg['model']);
        $url    = rtrim($cfg['url_dasar'], '/') . '/' . $model . ':batchEmbedContents';
        $hasil  = [];

        foreach (array_chunk(array_values($teks), max(1, (int) $cfg['ukuran_batch'])) as $batch) {
            $body = ['requests' => array_map(fn (string $t) => [
                'model'                => $model,
                'content'              => ['parts' => [['text' => $t]]],
                'taskType'             => $jenisTugas,
                'outputDimensionality' => $dimensi,
            ], $batch)];

            $percobaan = 0;

            while (true) {
                try {
                    $res = Http::withHeaders(['x-goog-api-key' => $kunci])
                        ->acceptJson()
                        ->connectTimeout(10)
                        ->timeout((int) ($cfg['batas_waktu'] ?? 30))
                        ->post($url, $body);
                } catch (ConnectionException $e) {
                    if ($bolehMenunggu && $percobaan < count(self::JEDA_BERTAHAP)) {
                        $this->tunggu(self::JEDA_BERTAHAP[$percobaan++], 'koneksi gagal', $lapor);

                        continue;
                    }

                    throw new RuntimeException('Embedding gagal terhubung: ' . GagalLlm::ringkas($e->getMessage()), 0, $e);
                }

                if ($res->status() === 429 && $bolehMenunggu && $percobaan < count(self::JEDA_BERTAHAP)) {
                    $detik = GagalLlm::retryAfterDari($res) ?? self::JEDA_BERTAHAP[$percobaan];
                    $percobaan++;
                    $this->tunggu($detik, 'kuota embedding habis (HTTP 429)', $lapor);

                    continue;
                }

                if ($res->failed()) {
                    throw new RuntimeException('Embedding gagal, HTTP ' . $res->status() . ': ' . GagalLlm::ringkas($res->body()));
                }

                break;
            }

            $vektor = $res->json('embeddings');
            if (!is_array($vektor) || count($vektor) !== count($batch)) {
                throw new RuntimeException('Jumlah embedding dari Gemini tidak sama dengan jumlah teks.');
            }

            foreach ($vektor as $v) {
                $nilai = $v['values'] ?? null;
                if (!is_array($nilai) || count($nilai) !== $dimensi) {
                    throw new RuntimeException('Dimensi embedding ' . (is_array($nilai) ? count($nilai) : 0) . ', seharusnya ' . $dimensi . '.');
                }

                $hasil[] = $this->normalisasi($nilai);
            }
        }

        return $hasil;
    }

    /** @return list<float> */
    public function sematkanPertanyaan(string $teks, int $dimensi): array
    {
        return $this->sematkan([$teks], self::PERTANYAAN, $dimensi)[0];
    }

    /**
     * Gemini hanya menormalkan vektor berdimensi penuh (3072). Vektor yang dipotong
     * (mis. 768) dinormalkan di sini supaya skor cosine/dotproduct tetap sebanding.
     *
     * @param  list<float>  $v
     * @return list<float>
     */
    private function normalisasi(array $v): array
    {
        $panjang = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v)));

        return $panjang > 0 ? array_map(fn ($x) => $x / $panjang, $v) : $v;
    }

    private function tunggu(int $detik, string $alasan, ?callable $lapor): void
    {
        if ($lapor) {
            $lapor("{$alasan}, menunggu {$detik} detik");
        }

        Sleep::for($detik)->seconds();
    }
}
