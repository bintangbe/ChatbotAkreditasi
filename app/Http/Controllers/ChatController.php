<?php

namespace App\Http\Controllers;

use App\Models\ChatLog;
use App\Models\ChatRating;
use App\Services\ChatbotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatController extends Controller
{
    /** Peran yang diminta memberi rating Likert pada jawaban (Uji Validitas Pengguna). */
    public const PERAN_PENILAI = ['kaprodi', 'tim_akreditasi'];

    public function index(Request $request)
    {
        return view('asisten-ai.index', [
            // Dokumen yang terdaftar (dan bisa dibuatkan tautan rujukan) di config/dokumen.php
            'jumlahDokumen' => count(config('dokumen.drive', [])),
            // Penilaian jawaban (rating Likert) disembunyikan untuk semua peran.
            // Untuk menampilkannya lagi: $request->user()->hasRole(...self::PERAN_PENILAI)
            'bolehMenilai'  => false,
        ]);
    }

    public function queryPinecone()
    {
        // Mengambil API key dari file .env
        $apiKey = env('PINECONE_API_KEY');
        $host = env('PINECONE_HOST');

        // Contoh memanggil REST API Pinecone menggunakan Laravel HTTP Client
        $response = Http::withHeaders([
            'Api-Key' => $apiKey,
            'Content-Type' => 'application/json'
        ])->post("https://{$host}/query", [
            'topK' => 3,
            'vector' => [/* nilai vektor Anda */],
            'namespace' => 'chatbot-akreditasi'
        ]);

        return $response->json();
    }

    public function sendMessage(Request $request, ChatbotService $chatbot)
    {
        $hasil = $chatbot->tanya(
            (string) $request->input('chatInput', ''),
            $request->user()?->id,
            $this->sessionIdN8n($request),
        );

        $data = ['reply' => $hasil['reply']];

        if ($hasil['status'] === ChatLog::STATUS_SUCCESS) {
            $data['sources'] = $hasil['sources'];
            // Dipakai widget rating Likert di bawah jawaban
            $data['chat_log_id'] = $hasil['log']?->id;
        }

        return response()->json($data, 200);
    }

    /**
     * Session ID untuk memori percakapan di n8n: satu per percakapan di browser
     * (sessionId "sess-<uuid>" dari halaman Asisten AI), sehingga percakapan yang
     * berbeda tidak saling berbagi konteks.
     *
     * Diberi awalan ID pengguna supaya memori milik pengguna lain tidak bisa
     * dibaca walaupun sessionId-nya diketahui. Bila kosong / formatnya tidak
     * valid, kembali ke session Laravel (perilaku lama).
     */
    private function sessionIdN8n(Request $request): string
    {
        $dariBrowser = (string) $request->input('sessionId', '');
        $sesi = preg_match('/^[A-Za-z0-9_-]{8,100}$/', $dariBrowser) ? $dariBrowser : session()->getId();

        return 'u' . ($request->user()?->id ?? 0) . '-' . $sesi;
    }

    /**
     * Simpan rating Likert (1–5) untuk satu jawaban. Hanya pemilik percakapan
     * yang boleh menilai; menilai ulang akan memperbarui nilai sebelumnya.
     */
    public function rate(Request $request)
    {
        $data = $request->validate([
            'chat_log_id'    => ['required', 'integer'],
            'skor_relevansi' => ['required', 'integer', 'between:1,5'],
            'skor_kejelasan' => ['required', 'integer', 'between:1,5'],
            'skor_rujukan'   => ['required', 'integer', 'between:1,5'],
            'komentar'       => ['nullable', 'string', 'max:1000'],
        ]);

        $log = ChatLog::where('id', $data['chat_log_id'])
            ->where('user_id', $request->user()->id)
            ->where('status', ChatLog::STATUS_SUCCESS)
            ->firstOrFail();

        $rating = ChatRating::updateOrCreate(
            ['chat_log_id' => $log->id, 'user_id' => $request->user()->id],
            [
                'skor_relevansi' => $data['skor_relevansi'],
                'skor_kejelasan' => $data['skor_kejelasan'],
                'skor_rujukan'   => $data['skor_rujukan'],
                'komentar'       => $data['komentar'] ?? null,
            ],
        );

        return response()->json([
            'ok'     => true,
            'rating' => $rating->only(['skor_relevansi', 'skor_kejelasan', 'skor_rujukan', 'komentar']),
        ]);
    }

    /**
     * Sajikan PDF dokumen akreditasi untuk pratinjau halaman (pdf.js di browser).
     *
     * Browser tidak boleh mengambil file Google Drive langsung (diblokir CORS),
     * jadi Laravel mengunduhnya sekali, menyimpannya di storage/app/dokumen,
     * lalu menyajikannya dari domain sendiri.
     *
     * Keamanan: hanya ID file yang terdaftar di config/dokumen.php yang dilayani,
     * sehingga endpoint ini tidak bisa dipakai sebagai proxy ke file lain.
     */
    public function document(string $fileId)
    {
        abort_unless(in_array($fileId, config('dokumen.drive', []), true), 404);

        $dir  = storage_path('app/dokumen');
        $path = "{$dir}/{$fileId}.pdf";

        if (!is_file($path) || filesize($path) < 1024) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }

            $tmp = $path . '.tmp';

            try {
                $response = Http::timeout(120)
                    ->sink($tmp)
                    ->get('https://drive.usercontent.google.com/download', [
                        'id'      => $fileId,
                        'export'  => 'download',
                        'confirm' => 't', // lewati halaman peringatan "tidak bisa scan virus" untuk file besar
                    ]);

                // Pastikan yang terunduh benar-benar PDF, bukan halaman HTML login/error Drive
                $head = is_file($tmp) ? file_get_contents($tmp, false, null, 0, 4) : '';

                if ($response->failed() || $head !== '%PDF') {
                    Log::error("Gagal mengunduh PDF Drive {$fileId} | status: {$response->status()}");
                    @unlink($tmp);
                    abort(502, 'Dokumen tidak dapat diambil.');
                }

                rename($tmp, $path);
            } catch (\Illuminate\Http\Exceptions\HttpResponseException | \Symfony\Component\HttpKernel\Exception\HttpException $e) {
                throw $e;
            } catch (\Throwable $e) {
                Log::error("Error mengunduh PDF Drive {$fileId}: " . $e->getMessage());
                @unlink($tmp);
                abort(502, 'Dokumen tidak dapat diambil.');
            }
        }

        // response()->file mendukung HTTP Range, jadi pdf.js bisa memuat per bagian
        return response()->file($path, [
            'Content-Type'  => 'application/pdf',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
