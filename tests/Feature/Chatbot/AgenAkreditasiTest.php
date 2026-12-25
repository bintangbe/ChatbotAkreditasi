<?php

namespace Tests\Feature\Chatbot;

use App\Models\ChatLog;
use App\Models\User;
use App\Services\Chatbot\AgenAkreditasi;
use App\Services\ChatbotService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/**
 * Tanya-jawab versi Laravel: failover, putaran tool, batas, memori, tautan.
 * Semua HTTP dipalsukan; tidak memakai kuota API asli.
 */
class AgenAkreditasiTest extends TestCase
{
    use SkemaChatbot;

    private const URL_GEMINI = 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions';
    private const URL_OR     = 'https://openrouter.ai/api/v1/chat/completions';
    private const ID_SARPRAS = '1Gf2EQXEN41WvRob9Dkqd5ARKPd-fX5jR'; // 1.6 di config/dokumen.php

    /** @var array<string, list<mixed>> antrean respons per nama model */
    private array $antrean = [];

    /** @var list<array{model: string, body: array, raw: string}> */
    private array $terkirim = [];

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
            'chatbot.embedding.kunci'           => 'kunci-gemini-uji',
            'chatbot.pinecone.host'             => 'index-uji.svc.pinecone.io',
            'chatbot.pinecone.kunci'            => 'kunci-pinecone-uji',
            'chatbot.pinecone.namespace'        => 'laravel-v1',
            'chatbot.batas_waktu.pertanyaan'    => 60,
        ]);

        $llm = function (Request $req) {
            $this->terkirim[] = ['model' => $req['model'], 'body' => $req->data(), 'raw' => $req->body()];
            $respons = array_shift($this->antrean[$req['model']]);

            return is_callable($respons) ? $respons() : $respons;
        };

        Http::fake([
            self::URL_GEMINI => $llm,
            self::URL_OR     => $llm,
            'https://generativelanguage.googleapis.com/v1beta/models/*' => Http::response(['embeddings' => [['values' => [1.0, 0.0, 0.0]]]]),
            'https://index-uji.svc.pinecone.io/describe_index_stats' => Http::response(['dimension' => 3, 'namespaces' => []]),
            'https://index-uji.svc.pinecone.io/query' => Http::response(['matches' => [[
                'id'       => self::ID_SARPRAS . '#h3#0',
                'score'    => 0.81234,
                'metadata' => [
                    'text'            => 'Indikator sarana prasarana pembelajaran ...',
                    'judul_dokumen'   => '1.6 Standar Sarpras Pembelajaran',
                    'nama_dokumen'    => '1_6_Standar_Sarpras_Pembelajaran.pdf',
                    'tahun_standar'   => '2020',
                    'file_url'        => '/asisten-ai/dokumen/' . self::ID_SARPRAS,
                    'loc.pageNumber'  => 3,
                    'kunci_dokumen'   => self::ID_SARPRAS, // bukan metadata untuk model
                ],
            ]]]),
        ]);
    }

    private function jawaban(string $teks, ?array $usage = ['prompt_tokens' => 100, 'completion_tokens' => 20]): mixed
    {
        $body = ['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => $teks]]]];
        if ($usage) {
            $body['usage'] = $usage;
        }

        return Http::response($body);
    }

    private function mintaTool(string $kataKunci = 'sarpras', string $id = 'call_1'): mixed
    {
        // Bentuk persis Gemini 3: thought signature di tool_calls[].extra_content
        return Http::response(
            '{"choices":[{"finish_reason":"tool_calls","message":{"role":"assistant","content":null,"tool_calls":[{"id":"' . $id
            . '","type":"function","function":{"name":"cari_dokumen","arguments":"{\"kata_kunci\":\"' . $kataKunci
            . '\"}"},"extra_content":{"google":{"thought_signature":"SIG-' . $id . '"}}}]}}],"usage":{"prompt_tokens":50,"completion_tokens":5}}',
            200,
            ['Content-Type' => 'application/json'],
        );
    }

    private function tanya(string $pertanyaan = 'Apa indikator standar sarpras?', ?int $userId = null, string $sesi = 'u1-sesi-uji', ?string $model = null): array
    {
        return app(ChatbotService::class)->tanya($pertanyaan, $userId, $sesi, ChatLog::SUMBER_CHAT, $model);
    }

    public function test_putaran_tool_lengkap_dan_pesan_assistant_dikirim_utuh(): void
    {
        $this->antrean['gemini-utama'] = [$this->mintaTool(), $this->jawaban('Jawaban berdasar dokumen.')];

        $h = $this->tanya();

        $this->assertSame('success', $h['status']);
        $this->assertSame('Jawaban berdasar dokumen.', $h['reply']);

        // Panggilan kedua membawa pesan assistant utuh + hasil tool
        $kedua = $this->terkirim[1];
        $this->assertStringContainsString('"extra_content":{"google":{"thought_signature":"SIG-call_1"}}', $kedua['raw']);
        $pesanTool = collect($kedua['body']['messages'])->firstWhere('role', 'tool');
        $this->assertSame('call_1', $pesanTool['tool_call_id']);
        $isi = json_decode($pesanTool['content'], true);
        $this->assertSame('1.6 Standar Sarpras Pembelajaran', $isi['hasil'][0]['metadata']['judul_dokumen']);
        $this->assertSame(3, $isi['hasil'][0]['metadata']['loc.pageNumber']);
        $this->assertArrayNotHasKey('kunci_dokumen', $isi['hasil'][0]['metadata']);

        // System message dari file prompt
        $this->assertSame('system', $kedua['body']['messages'][0]['role']);
        $this->assertSame(15351, mb_strlen($kedua['body']['messages'][0]['content']));

        $log = ChatLog::latest('id')->first();
        $this->assertSame('gemini', $log->penyedia);
        $this->assertSame('gemini-utama', $log->model);
        $this->assertSame(2, $log->jumlah_panggilan);
        $this->assertSame(1, $log->jumlah_pencarian);
        $this->assertSame(150, $log->token_masuk);
        $this->assertSame(25, $log->token_keluar);
        $this->assertNull($log->percobaan);
        $this->assertSame('u1-sesi-uji', $log->session_id);
        $this->assertSame('v3.0-laravel', $log->versi_prompt);
        $this->assertSame([['id' => self::ID_SARPRAS . '#h3#0', 'dokumen' => '1_6_Standar_Sarpras_Pembelajaran.pdf', 'halaman' => 3, 'skor' => 0.8123]], $log->potongan_diambil);
    }

    /** @return array<string, array{mixed, string}> */
    public static function kegagalan(): array
    {
        return [
            'koneksi'   => ['koneksi', 'koneksi'],
            'timeout'   => ['timeout', 'timeout'],
            'kode 402'  => [402, 'http'],
            'kode 404'  => [404, 'http'],
            'kode 408'  => [408, 'http'],
            'kode 429'  => [429, 'http'],
            'kode 500'  => [500, 'http'],
            'kode 503'  => [503, 'http'],
            'kosong'    => ['kosong', 'jawaban_kosong'],
            'kode 400'  => [400, 'konfigurasi'],
            'kode 401'  => [401, 'konfigurasi'],
            'kode 403'  => [403, 'konfigurasi'],
        ];
    }

    #[DataProvider('kegagalan')]
    public function test_failover_ke_model_berikutnya(mixed $gagal, string $jenis): void
    {
        $respons = match ($gagal) {
            'koneksi' => fn () => Http::failedConnection('cURL error 7: Failed to connect'),
            'timeout' => fn () => Http::failedConnection('cURL error 28: Operation timed out'),
            'kosong'  => $this->jawaban(''),
            default   => Http::response(['error' => ['message' => 'gagal']], $gagal),
        };

        $this->antrean['gemini-utama'] = [$respons];
        $this->antrean['gemini-cadangan'] = [$this->jawaban('Jawaban dari cadangan.')];

        $h = $this->tanya();

        $this->assertSame('success', $h['status']);
        $this->assertSame('Jawaban dari cadangan.', $h['reply']);

        $log = ChatLog::latest('id')->first();
        $this->assertSame('gemini-cadangan', $log->model);
        $this->assertCount(1, $log->percobaan);
        $this->assertSame('gemini-utama', $log->percobaan[0]['model']);
        $this->assertSame($jenis, $log->percobaan[0]['jenis']);
    }

    public function test_gagal_di_tengah_putaran_model_berikutnya_mulai_dari_awal(): void
    {
        $this->antrean['gemini-utama'] = [$this->mintaTool('kata pertama'), Http::response([], 503)];
        $this->antrean['gemini-cadangan'] = [Http::response([], 429)];
        $this->antrean['nvidia/model-uji:free'] = [$this->jawaban('Jawaban OpenRouter.')];

        $h = $this->tanya();

        $this->assertSame('Jawaban OpenRouter.', $h['reply']);

        // Model berikutnya hanya menerima system + pertanyaan, tanpa riwayat tool model lain
        $this->assertSame(['system', 'user'], array_column($this->terkirim[2]['body']['messages'], 'role'));
        $this->assertSame(['system', 'user'], array_column($this->terkirim[3]['body']['messages'], 'role'));

        $log = ChatLog::latest('id')->first();
        $this->assertSame('openrouter', $log->penyedia);
        $this->assertSame(['gemini-utama', 'gemini-cadangan'], array_column($log->percobaan, 'model'));
        $this->assertSame(4, $log->jumlah_panggilan);
    }

    public function test_semua_model_gagal_mencatat_error_dan_pesan_gagal_tetap(): void
    {
        $this->antrean['gemini-utama'] = [Http::response([], 429)];
        $this->antrean['gemini-cadangan'] = [Http::response([], 429)];
        $this->antrean['nvidia/model-uji:free'] = [Http::response([], 500)];

        $h = $this->tanya();

        $this->assertSame('error', $h['status']);
        $this->assertSame(ChatbotService::PESAN_GAGAL, $h['reply']);
        $this->assertSame([], $h['sources']);

        $log = ChatLog::latest('id')->first();
        $this->assertSame('error', $log->status);
        $this->assertNull($log->jawaban);
        $this->assertCount(3, $log->percobaan);
        $this->assertStringContainsString('Semua model gagal', $log->error_message);
    }

    public function test_model_tanpa_nama_dilewati(): void
    {
        config(['chatbot.model.utama.nama' => '']);
        $this->antrean['gemini-cadangan'] = [$this->jawaban('Dari cadangan.')];

        $this->assertSame('Dari cadangan.', $this->tanya()['reply']);
        $this->assertNull(ChatLog::latest('id')->first()->percobaan);
    }

    public function test_satu_model_tanpa_failover(): void
    {
        $this->antrean['gemini-cadangan'] = [Http::response([], 429)];

        $h = $this->tanya(model: 'gemini-cadangan');

        $this->assertSame('error', $h['status']);
        $this->assertSame(['gemini-cadangan'], array_column($this->terkirim, 'model'));
    }

    public function test_batas_lima_putaran_lalu_menjawab_tanpa_tool(): void
    {
        $this->antrean['gemini-utama'] = [
            $this->mintaTool('a', 'c1'), $this->mintaTool('b', 'c2'), $this->mintaTool('c', 'c3'),
            $this->mintaTool('d', 'c4'), $this->mintaTool('e', 'c5'),
            $this->jawaban('Jawaban dari hasil yang ada.'),
        ];

        $h = $this->tanya();

        $this->assertSame('Jawaban dari hasil yang ada.', $h['reply']);
        $this->assertCount(6, $this->terkirim);

        // Lima panggilan pertama boleh memakai tool; panggilan terakhir dipaksa menjawab
        foreach (array_slice($this->terkirim, 0, 5) as $t) {
            $this->assertArrayNotHasKey('tool_choice', $t['body']);
        }
        $this->assertSame('none', $this->terkirim[5]['body']['tool_choice']);

        $log = ChatLog::latest('id')->first();
        $this->assertSame(5, $log->jumlah_pencarian);
        $this->assertSame(6, $log->jumlah_panggilan);
    }

    public function test_batas_waktu_pertanyaan_menghentikan_failover(): void
    {
        config(['chatbot.batas_waktu.pertanyaan' => 1]);

        $this->antrean['gemini-utama'] = [function () {
            usleep(1_100_000); // melewati batas 1 detik

            return Http::response([], 503);
        }];
        $this->antrean['gemini-cadangan'] = [$this->jawaban('Tidak boleh sampai sini.')];

        $h = $this->tanya();

        $this->assertSame('timeout', $h['status']);
        $this->assertSame(['gemini-utama'], array_column($this->terkirim, 'model'));
        $this->assertStringContainsString('Batas waktu', ChatLog::latest('id')->first()->error_message);
    }

    public function test_memori_hanya_dari_pengguna_dan_sesi_yang_sama(): void
    {
        $a = User::factory()->create(['username' => 'pengguna-a']);
        $b = User::factory()->create(['username' => 'pengguna-b']);

        $catat = fn (array $isi) => ChatLog::create($isi + ['status' => 'success', 'sumber' => 'chat', 'session_id' => 'sesi-sama', 'jawaban' => 'jawab']);

        $catat(['user_id' => $a->id, 'pertanyaan' => 'PERTANYAAN-A-LAMA']);
        $catat(['user_id' => $b->id, 'pertanyaan' => 'RAHASIA-B']);                       // pengguna lain, sesi sama
        $catat(['user_id' => $a->id, 'pertanyaan' => 'SESI-LAIN-A', 'session_id' => 'x']); // sesi lain
        $catat(['user_id' => $a->id, 'pertanyaan' => 'GAGAL-A', 'status' => 'error']);     // tidak sukses
        $catat(['user_id' => $a->id, 'pertanyaan' => 'UJI-A', 'sumber' => 'uji_akurasi']); // bukan chat

        $this->antrean['gemini-utama'] = [$this->jawaban('ok')];
        $this->tanya('Pertanyaan lanjutan', $a->id, 'sesi-sama');

        $isi = $this->terkirim[0]['raw'];
        $this->assertStringContainsString('PERTANYAAN-A-LAMA', $isi);
        foreach (['RAHASIA-B', 'SESI-LAIN-A', 'GAGAL-A', 'UJI-A'] as $tidakBoleh) {
            $this->assertStringNotContainsString($tidakBoleh, $isi);
        }
    }

    public function test_memori_paling_banyak_lima_belas_tanya_jawab(): void
    {
        $a = User::factory()->create(['username' => 'pengguna-a']);
        for ($i = 1; $i <= 17; $i++) {
            ChatLog::create(['user_id' => $a->id, 'status' => 'success', 'sumber' => 'chat', 'session_id' => 's', 'pertanyaan' => "Q{$i}#", 'jawaban' => 'j']);
        }

        $this->antrean['gemini-utama'] = [$this->jawaban('ok')];
        $this->tanya('baru', $a->id, 's');

        $pesan = $this->terkirim[0]['body']['messages'];
        $this->assertCount(1 + 30 + 1, $pesan); // system + 15 pasang + pertanyaan baru
        $this->assertSame('Q3#', $pesan[1]['content']);
        $this->assertSame('Q17#', $pesan[29]['content']);
    }

    public function test_tautan_dokumen_asing_dibuang_dari_jawaban(): void
    {
        $asing = '1AsingAsingAsingAsingAsing123';
        $this->antrean['gemini-utama'] = [$this->jawaban(
            "Isi jawaban.\n\nReferensi:\n"
            . '1. [1.6 Standar Sarpras Pembelajaran (2020, Halaman 3)](/asisten-ai/dokumen/' . self::ID_SARPRAS . ")\n"
            . '2. [Dokumen karangan (Halaman 9)](/asisten-ai/dokumen/' . $asing . ")\n"
            . '3. Lihat juga http://localhost/asisten-ai/dokumen/' . $asing . "\n"
            . '4. [Karangan Drive](https://drive.google.com/file/d/' . $asing . '/view)'
        )];

        $h = $this->tanya();

        $this->assertStringContainsString('(/asisten-ai/dokumen/' . self::ID_SARPRAS . ')', $h['reply']);
        $this->assertStringContainsString('2. Dokumen karangan (Halaman 9)', $h['reply']);
        $this->assertStringContainsString('4. Karangan Drive', $h['reply']);
        $this->assertStringNotContainsString($asing, $h['reply']);
    }

    public function test_tautan_drive_lama_diganti_ke_penampil_aplikasi(): void
    {
        $agen = app(AgenAkreditasi::class);
        $teks = '[1.6 Sarpras, hlm. 3](https://drive.google.com/file/d/' . self::ID_SARPRAS . '/view#page=3) dan https://drive.google.com/file/d/' . self::ID_SARPRAS . '/view';

        $this->assertSame(
            '[1.6 Sarpras, hlm. 3](/asisten-ai/dokumen/' . self::ID_SARPRAS . '?page=3) dan /asisten-ai/dokumen/' . self::ID_SARPRAS,
            $agen->periksaTautan($teks)
        );
    }

    public function test_host_karangan_di_tautan_dokumen_diganti_ke_aplikasi(): void
    {
        // Terjadi nyata (chat_logs #230): model menambah host di depan alamat relatif
        $teks = '[1.5 Standar Dosen Tendik, hlm. 10](https://storage.googleapis.com/asisten-ai/dokumen/' . self::ID_SARPRAS . ')';

        $this->assertSame(
            '[1.5 Standar Dosen Tendik, hlm. 10](/asisten-ai/dokumen/' . self::ID_SARPRAS . ')',
            app(AgenAkreditasi::class)->periksaTautan($teks)
        );
    }

    public function test_tautan_dari_hasil_pencarian_diizinkan(): void
    {
        config(['dokumen.resmi' => []]);

        $agen = app(AgenAkreditasi::class);
        $teks = '[Dok](/asisten-ai/dokumen/IDHASIL123?page=2)';

        $this->assertSame($teks, $agen->periksaTautan($teks, ['IDHASIL123']));
        $this->assertSame('Dok', $agen->periksaTautan($teks, []));
    }

    public function test_hasil_tanya_tetap_berbentuk_sama_dan_dicatat(): void
    {
        $this->antrean['gemini-utama'] = [$this->jawaban('Jawaban.')];

        $h = $this->tanya();

        $this->assertSame(['reply', 'sources', 'status', 'durasi_ms', 'rujukan', 'log'], array_keys($h));
        $log = ChatLog::latest('id')->first();
        $this->assertSame('u1-sesi-uji', $log->session_id);
        $this->assertSame(config('chatbot.versi_prompt'), $log->versi_prompt);
    }

    public function test_perintah_chatbot_tanya_dicatat_sebagai_uji_manual(): void
    {
        $this->antrean['gemini-utama'] = [$this->jawaban('Jawaban terminal.')];

        $this->artisan('chatbot:tanya', ['pertanyaan' => 'Tes dari terminal'])->assertExitCode(0);

        $log = ChatLog::latest('id')->first();
        $this->assertSame(ChatLog::SUMBER_UJI_MANUAL, $log->sumber);
        $this->assertSame('gemini-utama', $log->model);
    }
}
