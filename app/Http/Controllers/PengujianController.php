<?php

namespace App\Http\Controllers;

use App\Models\ChatLog;
use App\Models\ChatRating;
use App\Models\TestQuestion;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Services\ChatbotService;
use App\Services\EvaluasiPengujian;
use App\Services\PerbandinganModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Pengujian Chatbot untuk evaluasi skripsi (khusus administrator):
 *  - tab akurasi     : bank pertanyaan, jalankan uji, penilaian, metrik confusion matrix
 *  - tab reliabilitas: satu pertanyaan diulang / diparafrasekan, konsistensi rujukan
 *  - tab validitas   : rekap rating Likert dari Kaprodi & Tim Akreditasi
 *  - tab perbandingan: metrik uji akurasi per model (run satu model atau dengan cadangan)
 *
 * Pertanyaan dikirim SATU per request (dipanggil berurutan oleh browser), sehingga
 * tidak terkena batas waktu eksekusi PHP dan tidak butuh queue worker.
 */
class PengujianController extends Controller
{
    private const TAB = ['akurasi', 'reliabilitas', 'validitas', 'perbandingan'];

    // Jeda antarsoal bawaan (detik) supaya kuota gratis per menit tidak cepat habis
    public const JEDA_BAWAAN = 15;

    // Tunggu sebelum mencoba ulang soal yang terkena batas kuota (HTTP 429)
    public const TUNGGU_KUOTA = 60;

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), self::TAB, true) ? $request->query('tab') : 'akurasi';

        return view('pengujian.index', ['tab' => $tab] + match ($tab) {
            'akurasi'      => $this->dataAkurasi($request),
            'reliabilitas' => $this->dataReliabilitas($request),
            'validitas'    => $this->dataValiditas(),
            'perbandingan' => ['baris' => app(PerbandinganModel::class)->semua()],
        });
    }

    private function dataAkurasi(Request $request): array
    {
        $runs = TestRun::where('jenis', 'akurasi')->withCount('results')->latest('id')->get();
        $run  = $runs->firstWhere('id', (int) $request->query('run')) ?? $runs->first();

        $results = $run
            ? $run->results()->with(['question', 'chatLog:id'])->get()
            : collect();

        return [
            'runs'       => $runs,
            'run'        => $run,
            'results'    => $results,
            'metrik'     => EvaluasiPengujian::akurasi($results),
            'questions'  => TestQuestion::withCount('results')->orderByDesc('is_active')->orderBy('kategori')->orderBy('id')->get(),
            'jumlahAktif' => TestQuestion::where('is_active', true)->count(),
            'daftarDokumen' => array_keys(config('dokumen.drive', [])),
            'pilihanModel' => self::pilihanModel(),
        ];
    }

    private function dataReliabilitas(Request $request): array
    {
        $runs = TestRun::where('jenis', 'reliabilitas')->with('question')->withCount('results')->latest('id')->get();
        $run  = $runs->firstWhere('id', (int) $request->query('run')) ?? $runs->first();
        $results = $run ? $run->results()->get() : collect();

        return [
            'runs'      => $runs,
            'run'       => $run,
            'results'   => $results,
            'metrik'    => EvaluasiPengujian::reliabilitas($results),
            'questions' => TestQuestion::where('is_active', true)->orderBy('kategori')->orderBy('id')->get(),
            'pilihanModel' => self::pilihanModel(),
        ];
    }

    /** Model yang bisa dipilih untuk run satu model: nama model di slot config/chatbot.php. */
    public static function pilihanModel(): array
    {
        $hasil = [];
        foreach (config('chatbot.urutan', []) as $slot) {
            $m = config("chatbot.model.{$slot}");
            if (!empty($m['nama'])) {
                $hasil[$m['nama']] = ($m['penyedia'] === 'openrouter' ? 'OpenRouter' : 'Gemini') . ' · ' . $m['nama'];
            }
        }

        return $hasil;
    }

    private function dataValiditas(): array
    {
        $ratings = ChatRating::with(['user.roles', 'chatLog:id,pertanyaan,created_at'])->latest('id')->get();

        return [
            'rekap'   => EvaluasiPengujian::likert($ratings),
            'ratings' => $ratings,
            'penilai' => $ratings->pluck('user_id')->unique()->count(),
        ];
    }

    // ===== Bank pertanyaan =====

    public function storeQuestion(Request $request): RedirectResponse
    {
        $data = $this->validasiPertanyaan($request, 'tambah');
        TestQuestion::create($data + ['created_by' => $request->user()->id]);

        return redirect()->route('pengujian.index', ['tab' => 'akurasi'])->withFragment('bank')
            ->with('sukses', 'Pertanyaan uji ditambahkan.');
    }

    public function updateQuestion(Request $request, TestQuestion $question): RedirectResponse
    {
        $question->update($this->validasiPertanyaan($request, 'ubah'));

        return redirect()->route('pengujian.index', ['tab' => 'akurasi'])->withFragment('bank')
            ->with('sukses', 'Pertanyaan uji diperbarui.');
    }

    public function destroyQuestion(TestQuestion $question): RedirectResponse
    {
        // Hasil uji lama tetap dibutuhkan untuk laporan: nonaktifkan saja, jangan hapus
        if ($question->results()->exists()) {
            $question->update(['is_active' => false]);

            return redirect()->route('pengujian.index', ['tab' => 'akurasi'])->withFragment('bank')
                ->with('sukses', 'Pertanyaan sudah punya hasil uji, jadi dinonaktifkan (tidak dihapus) agar data hasil tetap utuh.');
        }

        $question->delete();

        return redirect()->route('pengujian.index', ['tab' => 'akurasi'])->withFragment('bank')
            ->with('sukses', 'Pertanyaan uji dihapus.');
    }

    private function validasiPertanyaan(Request $request, string $bag): array
    {
        $data = $request->validateWithBag($bag, [
            'pertanyaan'         => ['required', 'string', 'max:2000'],
            'kategori'           => ['required', Rule::in(array_keys(TestQuestion::KATEGORI))],
            'jawaban_diharapkan' => ['nullable', 'string', 'max:5000'],
            'rujukan_diharapkan' => ['nullable', 'string', 'max:2000'],
            'is_active'          => ['nullable', 'boolean'],
        ], [
            'pertanyaan.required' => 'Pertanyaan wajib diisi.',
            'kategori.required'   => 'Pilih kategori pertanyaan.',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    // ===== Menjalankan uji =====

    /**
     * Buat run baru dan kembalikan daftar pertanyaan yang harus dikirim browser satu per satu.
     *  akurasi     : semua pertanyaan aktif
     *  reliabilitas: satu pertanyaan, diulang N kali ("ulang") atau beberapa parafrase ("parafrase")
     */
    public function startRun(Request $request): JsonResponse
    {
        $data = $request->validate([
            'jenis'            => ['required', 'in:akurasi,reliabilitas'],
            'test_question_id' => ['required_if:jenis,reliabilitas', 'nullable', 'integer', 'exists:test_questions,id'],
            'mode'             => ['required_if:jenis,reliabilitas', 'nullable', 'in:ulang,parafrase'],
            'ulang'            => ['nullable', 'integer', 'between:2,10'],
            'parafrase'        => ['nullable', 'string', 'max:5000'],
            // Kosong = seperti pengguna (dengan cadangan); diisi = satu model tanpa failover
            'model_uji'        => ['nullable', 'string', Rule::in(array_keys(self::pilihanModel()))],
            'jeda_detik'       => ['nullable', 'integer', 'between:0,300'],
        ]);

        if ($data['jenis'] === 'akurasi') {
            $items = TestQuestion::where('is_active', true)->orderBy('kategori')->orderBy('id')->get()
                ->map(fn ($q) => ['test_question_id' => $q->id, 'pertanyaan' => $q->pertanyaan])->all();
        } else {
            $q = TestQuestion::findOrFail($data['test_question_id']);

            if ($data['mode'] === 'ulang') {
                $items = array_fill(0, (int) ($data['ulang'] ?? 3), ['test_question_id' => $q->id, 'pertanyaan' => $q->pertanyaan]);
            } else {
                // Pertanyaan asli + setiap baris parafrase
                $variasi = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($data['parafrase'] ?? '')))));
                $items = array_map(fn ($t) => ['test_question_id' => $q->id, 'pertanyaan' => Str::limit($t, 2000, '')], array_merge([$q->pertanyaan], $variasi));
            }
        }

        if (count($items) < ($data['jenis'] === 'akurasi' ? 1 : 2)) {
            return response()->json([
                'message' => $data['jenis'] === 'akurasi'
                    ? 'Belum ada pertanyaan aktif di bank pertanyaan.'
                    : 'Isi minimal satu parafrase (satu per baris) agar ada yang dibandingkan.',
            ], 422);
        }

        $modelUji = $data['model_uji'] ?? null;

        $run = TestRun::create([
            // Run satu model selalu lewat jalur Laravel; selain itu mengikuti CHATBOT_MESIN
            'mesin'            => $modelUji ? 'laravel' : (config('chatbot.mesin') === 'laravel' ? 'laravel' : 'n8n'),
            'model_uji'        => $modelUji,
            'jeda_detik'       => $data['jeda_detik'] ?? self::JEDA_BAWAAN,
            'rencana_soal'     => $items,
            'jenis'            => $data['jenis'],
            'test_question_id' => $data['jenis'] === 'reliabilitas' ? $data['test_question_id'] : null,
            'mode'             => $data['jenis'] === 'reliabilitas' ? $data['mode'] : null,
            'jumlah_rencana'   => count($items),
            'versi_prompt'     => $modelUji ? (string) config('chatbot.versi_prompt') : app(ChatbotService::class)->versiPrompt(),
            'dijalankan_oleh'  => $request->user()->id,
        ]);

        return response()->json($this->dataRunner($run, $items));
    }

    /** Lanjutkan run yang berhenti di tengah: hanya soal yang belum terjawab. */
    public function resumeRun(TestRun $run): JsonResponse
    {
        abort_unless($run->bisaDilanjutkan(), 409, 'Run ini sudah selesai atau tidak bisa dilanjutkan.');

        $run->update(['catatan_henti' => null]);

        return response()->json($this->dataRunner($run, $run->soalTersisa()));
    }

    /** Catat alasan run berhenti di tengah (mis. kuota habis). Run tetap belum selesai. */
    public function stopRun(Request $request, TestRun $run): JsonResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:1000']]);
        $run->update(['catatan_henti' => $data['alasan']]);

        return response()->json(['ok' => true]);
    }

    private function dataRunner(TestRun $run, array $items): array
    {
        return [
            'run_id'       => $run->id,
            'jenis'        => $run->jenis,
            'items'        => $items,
            'jeda_detik'   => $run->jeda_detik ?? self::JEDA_BAWAAN,
            'tunggu_kuota' => self::TUNGGU_KUOTA,
        ];
    }

    /** Kirim satu pertanyaan ke chatbot dan simpan hasilnya (chat_logs + test_results). */
    public function askRun(Request $request, TestRun $run, ChatbotService $chatbot): JsonResponse
    {
        abort_if($run->selesai_pada !== null, 409, 'Run ini sudah selesai.');
        abort_if($run->results()->count() >= $run->jumlah_rencana, 409, 'Semua pertanyaan run ini sudah dikirim.');

        $data = $request->validate([
            'test_question_id' => ['required', 'integer', 'exists:test_questions,id'],
            'pertanyaan'       => ['required', 'string', 'max:2000'],
        ]);

        if ($run->jenis === 'reliabilitas') {
            abort_unless((int) $data['test_question_id'] === (int) $run->test_question_id, 422);
        }

        // Satu pertanyaan bisa sampai 60 detik (semua model) ditambah pencarian
        @set_time_limit(120);

        // Run memakai mesin yang dipilih saat dimulai, walau CHATBOT_MESIN diubah di tengah run
        if ($run->mesin) {
            config(['chatbot.mesin' => $run->mesin]);
        }

        // Sesi baru untuk setiap pertanyaan: jawaban tidak terpengaruh memori
        // percakapan sebelumnya, sehingga setiap ulangan benar-benar independen.
        $hasil = $chatbot->tanya(
            $data['pertanyaan'],
            $request->user()->id,
            'uji-' . $run->id . '-' . Str::uuid(),
            $run->jenis === 'akurasi' ? ChatLog::SUMBER_AKURASI : ChatLog::SUMBER_RELIABILITAS,
            $run->model_uji,
        );

        // Terkena batas kuota (HTTP 429): belum dicatat sebagai hasil supaya soal ini bisa
        // dikirim ulang (browser menunggu lalu mencoba lagi, atau lewat tombol Lanjutkan).
        // Percobaannya tetap ada di chat_logs.
        if ($this->terkenaKuota($hasil)) {
            return response()->json([
                'status'      => 'kuota',
                'chat_log_id' => $hasil['log']?->id,
                'durasi_ms'   => $hasil['durasi_ms'],
            ]);
        }

        $result = TestResult::create([
            'test_run_id'        => $run->id,
            'test_question_id'   => $data['test_question_id'],
            'chat_log_id'        => $hasil['log']?->id,
            'pertanyaan_dikirim' => $data['pertanyaan'],
            'jawaban_aktual'     => $hasil['status'] === ChatLog::STATUS_SUCCESS ? $hasil['reply'] : null,
            'rujukan_aktual'     => $hasil['rujukan'] ?: null,
            'status'             => $hasil['status'],
            'durasi_ms'          => $hasil['durasi_ms'],
        ]);

        return response()->json([
            'id'        => $result->id,
            'status'    => $result->status,
            'durasi_ms' => $result->durasi_ms,
            'rujukan'   => count($hasil['rujukan']),
        ]);
    }

    /** Gagal dan setidaknya satu model menolak karena kuota (HTTP 429). */
    private function terkenaKuota(array $hasil): bool
    {
        if ($hasil['status'] === ChatLog::STATUS_SUCCESS) {
            return false;
        }

        return collect($hasil['log']?->percobaan ?? [])->contains(fn ($p) => (int) ($p['status'] ?? 0) === 429);
    }

    public function finishRun(TestRun $run): JsonResponse
    {
        $run->update(['selesai_pada' => now(), 'catatan_henti' => null]);

        return response()->json(['ok' => true]);
    }

    public function destroyRun(TestRun $run): RedirectResponse
    {
        $jenis = $run->jenis;
        $run->delete(); // test_results ikut terhapus (cascade); chat_logs tetap ada

        return redirect()->route('pengujian.index', ['tab' => $jenis])->with('sukses', "Run #{$run->id} dihapus.");
    }

    // ===== Penilaian =====

    public function grade(Request $request, TestResult $result): JsonResponse
    {
        $result->load('question');
        $negatif = $result->question->isNegatif();

        $data = $request->validate([
            'skor_akurasi'           => [$negatif ? 'nullable' : 'required', 'in:0,1'],
            'skor_ketepatan_rujukan' => ['nullable', 'in:0,1'],
            'skor_spesifisitas'      => [$negatif ? 'required' : 'nullable', 'in:0,1'],
            'catatan'                => ['nullable', 'string', 'max:2000'],
        ], [
            'skor_akurasi.required'      => 'Pilih apakah jawaban benar.',
            'skor_spesifisitas.required' => 'Pilih apakah chatbot menolak dengan tepat.',
        ]);

        $result->update([
            // Kasus negatif hanya dinilai spesifisitasnya, kasus positif akurasi + rujukan
            'skor_akurasi'           => $negatif ? null : (int) $data['skor_akurasi'],
            'skor_ketepatan_rujukan' => $negatif || !isset($data['skor_ketepatan_rujukan']) ? null : (int) $data['skor_ketepatan_rujukan'],
            // Kasus positif: skor_spesifisitas = "Semua isi ada di dokumen?" (0 + jawaban salah = FP)
            'skor_spesifisitas'      => isset($data['skor_spesifisitas']) ? (int) $data['skor_spesifisitas'] : null,
            'catatan'                => $data['catatan'] ?? null,
            'dinilai_oleh'           => $request->user()->id,
            'dinilai_pada'           => now(),
        ]);

        $metrik = EvaluasiPengujian::akurasi($result->run->results()->with('question')->get());

        return response()->json(['ok' => true, 'metrik' => $metrik]);
    }
}
