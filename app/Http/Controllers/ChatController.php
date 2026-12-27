<?php

namespace App\Http\Controllers;

use App\Models\ChatLog;
use App\Models\ChatRating;
use App\Models\Document;
use App\Services\ChatbotService;
use App\Services\DaftarDokumen;
use App\Services\PenyimpananDokumen;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    /** Peran yang diminta memberi rating Likert pada jawaban (Analisis Relevansi Jawaban). */
    public const PERAN_PENILAI = ['kaprodi', 'tim_akreditasi'];

    public function index(Request $request, DaftarDokumen $daftar)
    {
        return view('asisten-ai.index', [
            // Dokumen yang bisa dirujuk chatbot (DaftarDokumen)
            'jumlahDokumen' => count($daftar->semua()),
            // Penilaian jawaban (rating Likert) disembunyikan untuk semua peran.
            // Untuk menampilkannya lagi: $request->user()->hasRole(...self::PERAN_PENILAI)
            'bolehMenilai'  => false,
            'sesiMilikSaya' => $this->sesiMilik($request->user()->id),
            // Log lama belum mencatat session_id, jadi pemiliknya dikenali dari ID jawaban
            'logMilikSaya'  => ChatLog::where('user_id', $request->user()->id)
                ->where('sumber', ChatLog::SUMBER_CHAT)->whereNull('session_id')->pluck('id')->all(),
        ]);
    }

    /**
     * ID percakapan (tanpa awalan "u{id}-") milik pengguna ini. Dipakai browser untuk memindahkan
     * riwayat lama, yang dulu disimpan bersama untuk semua akun, hanya ke pemiliknya.
     *
     * @return list<string>
     */
    private function sesiMilik(int $userId): array
    {
        $awalan = 'u' . $userId . '-';

        return ChatLog::where('user_id', $userId)->where('sumber', ChatLog::SUMBER_CHAT)
            ->where('session_id', 'like', $awalan . 'sess-%')
            ->distinct()->pluck('session_id')
            ->map(fn ($s) => substr($s, strlen($awalan)))->values()->all();
    }

    public function sendMessage(Request $request, ChatbotService $chatbot)
    {
        $maks = (int) config('chatbot.batas_chat.maks_karakter', 2000);
        $data = $request->validate(['chatInput' => ['required', 'string', 'max:' . $maks]], [
            'chatInput.required' => 'Pertanyaan wajib diisi.',
            'chatInput.string'   => 'Pertanyaan harus berupa teks.',
            'chatInput.max'      => "Pertanyaan maksimal {$maks} karakter.",
        ]);

        $hasil = $chatbot->tanya(
            $data['chatInput'],
            $request->user()?->id,
            $this->sessionIdPercakapan($request),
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
     * Session ID untuk memori percakapan (chat_logs.session_id): satu per percakapan di browser
     * (sessionId "sess-<uuid>" dari halaman Asisten AI), sehingga percakapan yang
     * berbeda tidak saling berbagi konteks.
     *
     * Diberi awalan ID pengguna supaya memori milik pengguna lain tidak bisa
     * dibaca walaupun sessionId-nya diketahui. Bila kosong / formatnya tidak
     * valid, kembali ke session Laravel (perilaku lama).
     */
    private function sessionIdPercakapan(Request $request): string
    {
        $dariBrowser = $request->input('sessionId');
        $sesi = is_string($dariBrowser) && preg_match('/^[A-Za-z0-9_-]{8,100}$/', $dariBrowser) ? $dariBrowser : session()->getId();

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
     * Sajikan PDF dokumen untuk pratinjau halaman (pdf.js di browser) dan penampil.
     * File dibaca dari penyimpanan privat server; route ini butuh login.
     *
     * Keamanan: pengguna biasa hanya bisa membuka dokumen di DaftarDokumen (yang menjadi
     * rujukan chatbot). Administrator boleh membuka semua dokumen untuk memeriksanya.
     */
    public function document(Request $request, string $fileId, DaftarDokumen $daftar, PenyimpananDokumen $penyimpanan)
    {
        $dokumen = $this->dokumenBoleh($request, $fileId, $daftar);
        abort_unless($penyimpanan->ada($dokumen), 404);

        $nama = preg_replace('/[^A-Za-z0-9 ._()-]+/', '_', $dokumen->file_name) ?: 'dokumen.pdf';

        // response()->file mendukung HTTP Range, jadi pdf.js bisa memuat per bagian.
        // "private": boleh disimpan browser pengguna ini saja, tidak oleh proxy bersama.
        // setPrivate() wajib: BinaryFileResponse memasang "public" secara bawaan dan menimpa header.
        return response()->file($penyimpanan->pathAbsolut($dokumen), [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => 'inline; filename="' . $nama . '"',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate()->setMaxAge(3600);
    }

    /** Penampil PDF (tab baru) yang langsung menuju halaman ?page=N. PDF-nya diambil dari route chat.doc. */
    public function lihatDokumen(Request $request, string $fileId, DaftarDokumen $daftar)
    {
        $dokumen = $this->dokumenBoleh($request, $fileId, $daftar);

        $dirujuk = collect(explode(',', (string) $request->query('refs', '')))
            ->map(fn ($p) => (int) trim($p))->filter(fn ($p) => $p > 0 && $p < 10000)
            ->unique()->sort()->values()->all();

        return view('asisten-ai.dokumen', [
            'urlPdf'  => route('chat.doc', $fileId, false),
            'halaman' => max(1, (int) $request->query('page', 1)),
            'judul'   => mb_substr(trim((string) $request->query('title', '')) ?: $dokumen->title, 0, 150),
            'dirujuk' => $dirujuk,
        ]);
    }

    private function dokumenBoleh(Request $request, string $kunci, DaftarDokumen $daftar): Document
    {
        $dokumen = Document::where('google_drive_id', $kunci)->first();

        abort_unless($dokumen && ($daftar->terdaftar($kunci) || $request->user()?->can('kelola-dokumen')), 404);

        return $dokumen;
    }
}
