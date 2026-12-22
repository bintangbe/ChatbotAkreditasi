<?php

namespace Tests\Feature\Chatbot;

use App\Models\ChatLog;
use App\Models\TestQuestion;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Services\PerbandinganModel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/**
 * Tahap 6: run per model, jeda, kuota (429), Lanjutkan, dan tab Perbandingan Model.
 * Semua HTTP dipalsukan; tidak memakai kuota API asli.
 */
class PengujianModelTest extends TestCase
{
    use SkemaChatbot;

    private const URL_GEMINI = 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions';
    private const URL_OR     = 'https://openrouter.ai/api/v1/chat/completions';

    /** @var array<string, list<mixed>> antrean respons per nama model */
    private array $antrean = [];

    /** @var list<string> model yang dipanggil, berurutan */
    private array $terkirim = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanSkema();
        Http::preventStrayRequests();

        config([
            'chatbot.penyedia.gemini.kunci'     => 'kunci-gemini-uji',
            'chatbot.penyedia.openrouter.kunci' => 'kunci-or-uji',
            'chatbot.model.utama.nama'          => 'gemini-utama',
            'chatbot.model.cadangan.nama'       => 'gemini-cadangan',
            'chatbot.model.openrouter.nama'     => 'nvidia/model-uji:free',
            'chatbot.harga'                     => ['gemini-utama' => [0.30, 2.50]],
        ]);

        $llm = function (Request $req) {
            $this->terkirim[] = $req['model'];

            return array_shift($this->antrean[$req['model']]) ?? Http::response([], 500);
        };
        Http::fake([self::URL_GEMINI => $llm, self::URL_OR => $llm]);

        $roleId = DB::table('roles')->insertGetId(['kode' => 'administrator', 'nama' => 'administrator']);
        $this->admin = User::factory()->create(['username' => 'u-admin']);
        DB::table('user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => $roleId]);

        foreach (['Soal satu?', 'Soal dua?', 'Soal tiga?'] as $p) {
            TestQuestion::create(['pertanyaan' => $p, 'kategori' => 'dalam_cakupan', 'is_active' => true]);
        }
    }

    private function jawaban(string $teks): mixed
    {
        return Http::response([
            'choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => $teks]]],
            'usage'   => ['prompt_tokens' => 1000, 'completion_tokens' => 100],
        ]);
    }

    private function mulai(array $data = []): array
    {
        return $this->actingAs($this->admin)
            ->postJson(route('pengujian.run.start'), ['jenis' => 'akurasi'] + $data)
            ->assertOk()->json();
    }

    private function kirim(TestRun $run, array $item)
    {
        return $this->actingAs($this->admin)->postJson(route('pengujian.run.ask', $run), $item);
    }

    public function test_run_satu_model_disimpan_dan_tampil_di_label(): void
    {
        $d = $this->mulai(['model_uji' => 'gemini-cadangan', 'jeda_detik' => 20]);
        $run = TestRun::find($d['run_id']);

        $this->assertSame('laravel', $run->mesin);
        $this->assertSame('gemini-cadangan', $run->model_uji);
        $this->assertSame(20, $run->jeda_detik);
        $this->assertSame(20, $d['jeda_detik']);
        $this->assertSame(60, $d['tunggu_kuota']);
        $this->assertCount(3, $run->rencana_soal);
        $this->assertStringContainsString('gemini-cadangan', $run->label());
    }

    public function test_run_tanpa_pilihan_model_memakai_jeda_bawaan_dan_cadangan(): void
    {
        $d = $this->mulai();
        $run = TestRun::find($d['run_id']);

        $this->assertSame('laravel', $run->mesin);
        $this->assertNull($run->model_uji);
        $this->assertSame(15, $d['jeda_detik']);
        $this->assertStringContainsString('dengan cadangan', $run->label());
    }

    public function test_run_lama_diberi_label_iterasi_1(): void
    {
        $run = TestRun::create(['jenis' => 'akurasi', 'jumlah_rencana' => 1, 'selesai_pada' => now()]);

        $this->assertStringContainsString('iterasi 1', $run->label());
        $this->assertSame('workflow lama', app(PerbandinganModel::class)->baris($run)['penyedia']);
    }

    public function test_model_di_luar_pilihan_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('pengujian.run.start'), ['jenis' => 'akurasi', 'model_uji' => 'model-asing'])
            ->assertStatus(422);
    }

    public function test_run_satu_model_tidak_failover(): void
    {
        $d = $this->mulai(['model_uji' => 'gemini-cadangan']);
        $run = TestRun::find($d['run_id']);
        $this->antrean['gemini-cadangan'] = [Http::response([], 503)];

        $this->kirim($run, $d['items'][0])->assertOk()->assertJson(['status' => 'error']);

        $this->assertSame(['gemini-cadangan'], $this->terkirim);
        $this->assertSame(1, $run->results()->count()); // kegagalan biasa tetap dicatat sebagai hasil
    }

    public function test_kuota_tidak_jadi_hasil_tetapi_tercatat_di_chat_logs(): void
    {
        $d = $this->mulai(['model_uji' => 'gemini-utama']);
        $run = TestRun::find($d['run_id']);
        $this->antrean['gemini-utama'] = [Http::response(['error' => ['message' => 'quota']], 429)];

        $this->kirim($run, $d['items'][0])->assertOk()->assertJson(['status' => 'kuota']);

        $this->assertSame(0, $run->results()->count());
        $log = ChatLog::latest('id')->first();
        $this->assertSame('error', $log->status);
        $this->assertSame(ChatLog::SUMBER_AKURASI, $log->sumber);
        $this->assertSame(429, (int) $log->percobaan[0]['status']);
        $this->assertStringStartsWith('uji-' . $run->id . '-', $log->session_id);
    }

    public function test_berhenti_lalu_lanjutkan_hanya_soal_tersisa(): void
    {
        $d = $this->mulai(['model_uji' => 'gemini-utama']);
        $run = TestRun::find($d['run_id']);
        $this->antrean['gemini-utama'] = [$this->jawaban('Jawaban satu.')];

        $this->kirim($run, $d['items'][0])->assertOk()->assertJson(['status' => 'success']);

        $this->actingAs($this->admin)
            ->postJson(route('pengujian.run.stop', $run), ['alasan' => 'Kuota habis'])
            ->assertOk();
        $this->assertSame('Kuota habis', $run->fresh()->catatan_henti);
        $this->assertNull($run->fresh()->selesai_pada);

        $lanjut = $this->actingAs($this->admin)->postJson(route('pengujian.run.resume', $run))->assertOk()->json();

        $this->assertSame(array_slice($d['items'], 1), $lanjut['items']);
        $this->assertNull($run->fresh()->catatan_henti);
    }

    public function test_run_selesai_tidak_bisa_dilanjutkan(): void
    {
        $d = $this->mulai(['model_uji' => 'gemini-utama']);
        $this->actingAs($this->admin)->postJson(route('pengujian.run.finish', $d['run_id']))->assertOk();

        $this->actingAs($this->admin)->postJson(route('pengujian.run.resume', $d['run_id']))->assertStatus(409);
    }

    public function test_baris_perbandingan(): void
    {
        $d = $this->mulai(['model_uji' => 'gemini-utama']);
        $run = TestRun::find($d['run_id']);
        $this->antrean['gemini-utama'] = [
            Http::response([], 429),          // percobaan kuota, tidak jadi hasil
            $this->jawaban('Jawaban satu.'),
            $this->jawaban('Jawaban dua.'),
            Http::response([], 500),          // gagal biasa
        ];

        $this->kirim($run, $d['items'][0])->assertJson(['status' => 'kuota']);
        $this->kirim($run, $d['items'][0])->assertJson(['status' => 'success']);
        $this->kirim($run, $d['items'][1])->assertJson(['status' => 'success']);
        $this->kirim($run, $d['items'][2])->assertJson(['status' => 'error']);

        $b = app(PerbandinganModel::class)->baris($run->fresh());

        $this->assertSame('gemini-utama', $b['model']);
        $this->assertSame('Google Gemini', $b['penyedia']);
        $this->assertSame(3, $b['jumlah_soal']);
        $this->assertSame(1, $b['gagal']);
        $this->assertSame(1, $b['terkena_kuota']);
        $this->assertSame(1000, $b['rata_token_masuk']);
        $this->assertSame(100, $b['rata_token_keluar']);
        // (1000 x 0,30 + 100 x 2,50) / 1 juta x 1.000 pertanyaan = 0,55 USD
        $this->assertSame(0.55, $b['biaya_per_1000']);
        $this->assertTrue($b['belum_lengkap']); // belum selesai dan belum dinilai

        // Selesai dan semua jawaban sukses sudah dinilai: lengkap
        $this->actingAs($this->admin)->postJson(route('pengujian.run.finish', $run))->assertOk();
        TestResult::where('test_run_id', $run->id)->where('status', 'success')
            ->update(['skor_akurasi' => 1, 'skor_spesifisitas' => 1, 'dinilai_pada' => now()]);

        $b = app(PerbandinganModel::class)->baris($run->fresh());
        $this->assertFalse($b['belum_lengkap']);
        $this->assertSame(2, $b['metrik']['tp']);
    }

    public function test_harga_model(): void
    {
        $this->assertSame([0.30, 2.50], PerbandinganModel::harga('gemini-utama'));
        $this->assertSame([0.0, 0.0], PerbandinganModel::harga('nvidia/model-uji:free'));
        $this->assertNull(PerbandinganModel::harga('model-tanpa-harga'));
    }

    public function test_tab_perbandingan_tampil(): void
    {
        $this->mulai(['model_uji' => 'nvidia/model-uji:free']);

        $this->actingAs($this->admin)->get(route('pengujian.index', ['tab' => 'perbandingan']))
            ->assertOk()
            ->assertSee('nvidia/model-uji:free')
            ->assertSee('OpenRouter')
            ->assertSee('belum lengkap');
    }

    public function test_tab_akurasi_menampilkan_pilihan_model_dan_tombol_lanjutkan(): void
    {
        $this->mulai(['model_uji' => 'gemini-utama']);

        $this->actingAs($this->admin)->get(route('pengujian.index', ['tab' => 'akurasi']))
            ->assertOk()
            ->assertSee('pilih-model', false)
            ->assertSee('btn-lanjutkan', false);
    }
}
