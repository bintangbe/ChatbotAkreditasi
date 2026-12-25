<?php

namespace App\Services\Chatbot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use stdClass;

/**
 * Satu panggilan /chat/completions ke satu model (pengganti node "Google Gemini Chat Model").
 * Gemini dan OpenRouter sama-sama kompatibel dengan format OpenAI, jadi cukup satu kelas.
 *
 * Pesan assistant dari model disimpan sebagai objek mentah (stdClass), bukan array,
 * supaya field yang tidak dikenal (mis. extra_content berisi thought signature Gemini 3)
 * terkirim kembali utuh, termasuk objek kosong yang akan berubah jadi [] bila lewat array.
 */
class KlienLlm
{
    /**
     * Model dari slot config('chatbot.model'), misalnya "utama".
     *
     * @return array{slot: string, penyedia: string, nama: ?string}
     */
    public function modelDariSlot(string $slot): array
    {
        $m = config("chatbot.model.{$slot}");

        return [
            'slot'     => $slot,
            'penyedia' => (string) ($m['penyedia'] ?? ''),
            'nama'     => isset($m['nama']) && trim((string) $m['nama']) !== '' ? trim((string) $m['nama']) : null,
        ];
    }

    /**
     * Model dari namanya (untuk uji satu model). Kalau namanya sama dengan salah satu
     * slot, penyedia slot itu yang dipakai; selain itu nama berbentuk "org/model" = OpenRouter.
     *
     * @return array{slot: string, penyedia: string, nama: string}
     */
    public function modelDariNama(string $nama): array
    {
        foreach (array_keys(config('chatbot.model', [])) as $slot) {
            $m = $this->modelDariSlot($slot);
            if ($m['nama'] === $nama) {
                return $m;
            }
        }

        return ['slot' => 'khusus', 'penyedia' => str_contains($nama, '/') ? 'openrouter' : 'gemini', 'nama' => $nama];
    }

    /** Model bisa dipanggil bila namanya terisi dan penyedianya punya kunci API. */
    public function siap(array $model): bool
    {
        return $model['nama'] !== null && trim((string) config("chatbot.penyedia.{$model['penyedia']}.kunci")) !== '';
    }

    /**
     * @param  array{penyedia: string, nama: ?string}  $model
     * @param  list<array|stdClass>  $pesan   riwayat pesan format OpenAI
     * @param  list<array>  $tools            definisi tool format OpenAI (boleh kosong)
     * @param  float|null  $batasDetik        sisa waktu pertanyaan; dipakai bila lebih kecil dari batas per panggilan
     * @param  string|null  $pilihanTool      "none" = model dilarang memanggil tool (definisi tetap dikirim
     *                                        karena riwayat pesan sudah berisi pemanggilan tool)
     * @return array{pesan: stdClass, konten: ?string, tool_calls: list<array{id: string, nama: string, argumen: array}>,
     *               token_masuk: ?int, token_keluar: ?int, selesai: ?string, model_dilaporkan: ?string, durasi_ms: int}
     *
     * @throws GagalLlm
     */
    public function panggil(array $model, array $pesan, array $tools = [], ?float $batasDetik = null, ?string $pilihanTool = null): array
    {
        $penyedia = config("chatbot.penyedia.{$model['penyedia']}");
        $kunci    = trim((string) ($penyedia['kunci'] ?? ''));

        if (!$penyedia || $kunci === '' || empty($model['nama'])) {
            throw new GagalLlm(GagalLlm::KONFIGURASI, 'Kunci API atau nama model belum diisi');
        }

        $body = [
            'model'      => $model['nama'],
            'messages'   => $pesan,
            'max_tokens' => (int) config('chatbot.maks_token_keluar', 8192),
        ];

        // temperature hanya dikirim bila CHATBOT_SUHU diisi
        if (config('chatbot.suhu') !== null) {
            $body['temperature'] = (float) config('chatbot.suhu');
        }

        if ($tools) {
            $body['tools'] = $tools;

            if ($pilihanTool !== null) {
                $body['tool_choice'] = $pilihanTool;
            }
        }

        $timeout = (float) config('chatbot.batas_waktu.panggilan', 25);
        if ($batasDetik !== null) {
            $timeout = min($timeout, $batasDetik);
        }
        if ($timeout <= 0) {
            throw new GagalLlm(GagalLlm::TIMEOUT, 'Batas waktu pertanyaan sudah habis');
        }

        $mulai = microtime(true);

        try {
            $res = Http::withToken($kunci) // kunci lewat header, tidak lewat URL
                ->acceptJson()
                ->withHeaders(['X-Title' => (string) config('app.name', 'SIAKRED')])
                ->connectTimeout(min(10, $timeout))
                ->timeout($timeout)
                ->post(rtrim($penyedia['url_dasar'], '/') . '/chat/completions', $body);
        } catch (ConnectionException $e) {
            $pesanGalat = $e->getMessage();
            $timeoutKah = str_contains($pesanGalat, 'cURL error 28') || stripos($pesanGalat, 'timed out') !== false;

            throw new GagalLlm($timeoutKah ? GagalLlm::TIMEOUT : GagalLlm::KONEKSI, GagalLlm::ringkas($pesanGalat));
        }

        $durasiMs = (int) round((microtime(true) - $mulai) * 1000);

        if ($res->failed()) {
            throw GagalLlm::dariHttp($res->status(), $res->body(), GagalLlm::retryAfterDari($res));
        }

        $data = json_decode($res->body());

        // OpenRouter kadang membalas HTTP 200 berisi {"error": {...}} bila penyedia di belakangnya gagal
        if (is_object($data) && isset($data->error)) {
            $kode = is_numeric($data->error->code ?? null) ? (int) $data->error->code : 502;

            throw GagalLlm::dariHttp($kode, json_encode($data->error));
        }

        $pesanAsisten = $data->choices[0]->message ?? null;
        if (!$pesanAsisten instanceof stdClass) {
            throw new GagalLlm(GagalLlm::KOSONG, 'Respons tanpa choices[0].message: ' . GagalLlm::ringkas($res->body()));
        }

        $toolCalls = [];
        foreach ($pesanAsisten->tool_calls ?? [] as $tc) {
            $argumen = json_decode((string) ($tc->function->arguments ?? ''), true);
            $toolCalls[] = [
                'id'     => (string) ($tc->id ?? ''),
                'nama'   => (string) ($tc->function->name ?? ''),
                'argumen' => is_array($argumen) ? $argumen : [],
            ];
        }

        $konten = is_string($pesanAsisten->content ?? null) ? $pesanAsisten->content : null;

        if (!$toolCalls && trim((string) $konten) === '') {
            throw new GagalLlm(GagalLlm::KOSONG, 'Model membalas tanpa teks dan tanpa permintaan tool (finish_reason: '
                . ($data->choices[0]->finish_reason ?? '-') . ')');
        }

        // Jumlah token hanya dari usage; tidak diperkirakan bila tidak ada
        $usage = $data->usage ?? null;

        return [
            'pesan'        => $pesanAsisten,
            'konten'       => $konten,
            'tool_calls'   => $toolCalls,
            'token_masuk'  => isset($usage->prompt_tokens) ? (int) $usage->prompt_tokens : null,
            'token_keluar' => isset($usage->completion_tokens) ? (int) $usage->completion_tokens : null,
            'selesai'      => $data->choices[0]->finish_reason ?? null,
            // Nama model menurut server; bisa berbeda dari yang diminta bila penyedia mengalihkan
            'model_dilaporkan' => isset($data->model) ? (string) $data->model : null,
            'durasi_ms'    => $durasiMs,
        ];
    }
}
