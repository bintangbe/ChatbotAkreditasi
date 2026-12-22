<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\GagalLlm;
use App\Services\Chatbot\KlienEmbedding;
use App\Services\Chatbot\KlienLlm;
use App\Services\Chatbot\KlienPinecone;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;
use Tests\TestCase;

/** KlienLlm, KlienEmbedding, KlienPinecone. Semua HTTP dipalsukan: tidak memakai kuota asli. */
class KlienLayananTest extends TestCase
{
    private const URL_GEMINI = 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'chatbot.penyedia.gemini.kunci'     => 'kunci-gemini-uji',
            'chatbot.penyedia.openrouter.kunci' => 'kunci-or-uji',
            'chatbot.model.utama.nama'          => 'gemini-uji',
            'chatbot.model.openrouter.nama'     => 'org/model-uji:free',
            'chatbot.suhu'                      => null,
            'chatbot.embedding.kunci'           => 'kunci-gemini-uji',
            'chatbot.pinecone.host'             => 'index-uji.svc.pinecone.io',
            'chatbot.pinecone.kunci'            => 'kunci-pinecone-uji',
            'chatbot.pinecone.namespace'        => 'laravel-v1',
        ]);
    }

    private function model(string $slot = 'utama'): array
    {
        return app(KlienLlm::class)->modelDariSlot($slot);
    }

    public function test_pesan_assistant_dengan_field_tak_dikenal_dikirim_kembali_utuh(): void
    {
        // Thought signature Gemini 3 ada di tool_calls[].extra_content; objek kosong harus tetap {}
        $balasan = '{"choices":[{"finish_reason":"tool_calls","message":{"role":"assistant","content":null,'
            . '"extra_kosong":{},"tool_calls":[{"id":"call_1","type":"function","function":{"name":"cari_dokumen",'
            . '"arguments":"{\"kata_kunci\":\"sarpras\"}"},"extra_content":{"google":{"thought_signature":"SIG123"}}}]}}],'
            . '"usage":{"prompt_tokens":10,"completion_tokens":5}}';

        Http::fake([self::URL_GEMINI => Http::sequence()
            ->push($balasan, 200, ['Content-Type' => 'application/json'])
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Jawaban akhir']]]])]);

        $llm = app(KlienLlm::class);
        $r1 = $llm->panggil($this->model(), [['role' => 'user', 'content' => 'tanya']]);

        $this->assertSame('cari_dokumen', $r1['tool_calls'][0]['nama']);
        $this->assertSame(['kata_kunci' => 'sarpras'], $r1['tool_calls'][0]['argumen']);

        $r2 = $llm->panggil($this->model(), [
            ['role' => 'user', 'content' => 'tanya'],
            $r1['pesan'],
            ['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => 'hasil'],
        ]);
        $this->assertSame('Jawaban akhir', $r2['konten']);

        $kedua = Http::recorded()[1][0]->body();
        $this->assertStringContainsString('"extra_content":{"google":{"thought_signature":"SIG123"}}', $kedua);
        $this->assertStringContainsString('"extra_kosong":{}', $kedua);
    }

    public function test_tanpa_temperature_bila_suhu_kosong_dan_batas_token_8192(): void
    {
        Http::fake([self::URL_GEMINI => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'ok']]]])]);

        $r = app(KlienLlm::class)->panggil($this->model(), [['role' => 'user', 'content' => 'x']]);

        Http::assertSent(function (Request $req) {
            return !array_key_exists('temperature', $req->data())
                && $req['max_tokens'] === 8192
                && $req->hasHeader('Authorization', 'Bearer kunci-gemini-uji')
                && !str_contains($req->url(), 'kunci-gemini-uji');
        });

        // usage tidak ada: token null, bukan perkiraan
        $this->assertNull($r['token_masuk']);
        $this->assertNull($r['token_keluar']);
    }

    public function test_temperature_dikirim_bila_suhu_diisi(): void
    {
        config(['chatbot.suhu' => 0.2]);
        Http::fake([self::URL_GEMINI => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'ok']]]])]);

        app(KlienLlm::class)->panggil($this->model(), [['role' => 'user', 'content' => 'x']]);

        Http::assertSent(fn (Request $req) => $req['temperature'] === 0.2);
    }

    /** @return array<string, array{int, string}> */
    public static function kodeHttp(): array
    {
        return [
            '429 kuota' => [429, GagalLlm::HTTP],
            '503'       => [503, GagalLlm::HTTP],
            '404 model' => [404, GagalLlm::HTTP],
            '401 kunci' => [401, GagalLlm::KONFIGURASI],
            '400'       => [400, GagalLlm::KONFIGURASI],
            '403'       => [403, GagalLlm::KONFIGURASI],
        ];
    }

    #[DataProvider('kodeHttp')]
    public function test_jenis_kegagalan_http(int $kode, string $jenis): void
    {
        Http::fake([self::URL_GEMINI => Http::response(['error' => ['message' => 'gagal']], $kode, ['Retry-After' => '7'])]);

        try {
            app(KlienLlm::class)->panggil($this->model(), [['role' => 'user', 'content' => 'x']]);
            $this->fail('Seharusnya melempar GagalLlm');
        } catch (GagalLlm $e) {
            $this->assertSame($jenis, $e->jenis);
            $this->assertSame($kode, $e->statusHttp);
            $this->assertSame(7, $e->retryAfter);
        }
    }

    public function test_jawaban_kosong_dan_error_berstatus_200(): void
    {
        Http::fake(['https://openrouter.ai/*' => Http::sequence()
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '  ']]]])
            ->push(['error' => ['code' => 429, 'message' => 'rate limited']])]);

        $llm = app(KlienLlm::class);

        try {
            $llm->panggil($this->model('openrouter'), [['role' => 'user', 'content' => 'x']]);
            $this->fail('Seharusnya gagal');
        } catch (GagalLlm $e) {
            $this->assertSame(GagalLlm::KOSONG, $e->jenis);
        }

        try {
            $llm->panggil($this->model('openrouter'), [['role' => 'user', 'content' => 'x']]);
            $this->fail('Seharusnya gagal');
        } catch (GagalLlm $e) {
            $this->assertSame(GagalLlm::HTTP, $e->jenis);
            $this->assertSame(429, $e->statusHttp);
        }
    }

    public function test_model_tanpa_kunci_atau_nama_tidak_siap(): void
    {
        $llm = app(KlienLlm::class);
        $this->assertTrue($llm->siap($this->model()));

        config(['chatbot.model.openrouter.nama' => '']);
        $this->assertFalse($llm->siap($this->model('openrouter')));

        config(['chatbot.penyedia.gemini.kunci' => '']);
        $this->assertFalse($llm->siap($this->model()));
    }

    public function test_embedding_memakai_task_type_dimensi_dan_header(): void
    {
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/models/*' => Http::response([
            'embeddings' => [['values' => [3.0, 4.0]], ['values' => [0.0, 2.0]]],
        ])]);

        $v = app(KlienEmbedding::class)->sematkan(['a', 'b'], KlienEmbedding::DOKUMEN, 2);

        $this->assertEqualsWithDelta([0.6, 0.8], $v[0], 1e-9); // dinormalkan
        $this->assertEqualsWithDelta([0.0, 1.0], $v[1], 1e-9);

        Http::assertSent(fn (Request $req) => str_ends_with($req->url(), 'models/gemini-embedding-001:batchEmbedContents')
            && $req->hasHeader('x-goog-api-key', 'kunci-gemini-uji')
            && $req['requests'][0]['taskType'] === 'RETRIEVAL_DOCUMENT'
            && $req['requests'][0]['outputDimensionality'] === 2);
    }

    public function test_embedding_menunggu_saat_429_hanya_bila_diizinkan(): void
    {
        Sleep::fake();

        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => 'kuota'], 429, ['Retry-After' => '12'])
            ->push(['embeddings' => [['values' => [1.0, 0.0]]]])
            ->push(['error' => 'kuota'], 429)]);

        $klien = app(KlienEmbedding::class);
        $this->assertCount(1, $klien->sematkan(['a'], KlienEmbedding::DOKUMEN, 2, true));
        Sleep::assertSleptTimes(1);
        Sleep::assertSequence([Sleep::for(12)->seconds()]);

        // Saat chat (tidak boleh menunggu): langsung gagal
        $this->expectException(RuntimeException::class);
        $klien->sematkanPertanyaan('a', 2);
    }

    public function test_pinecone_hanya_menulis_ke_namespace_baru(): void
    {
        Http::fake([
            'https://index-uji.svc.pinecone.io/vectors/upsert' => Http::response(['upsertedCount' => 1]),
            'https://index-uji.svc.pinecone.io/vectors/list*'  => Http::sequence()
                ->push(['vectors' => [['id' => 'abc#h1#0']], 'pagination' => ['next' => 'tok']])
                ->push(['vectors' => [['id' => 'abc#h2#0']]]),
        ]);

        $p = app(KlienPinecone::class);
        $p->upsert([['id' => 'abc#h1#0', 'values' => [0.1], 'metadata' => ['x' => 'y']]]);
        $this->assertSame(['abc#h1#0', 'abc#h2#0'], $p->daftarId('abc#'));

        Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/vectors/upsert')
            && $req['namespace'] === 'laravel-v1'
            && $req->hasHeader('Api-Key', 'kunci-pinecone-uji'));

        // Namespace bawaan (versi n8n) tidak boleh disentuh
        config(['chatbot.pinecone.namespace' => '']);
        $this->expectException(RuntimeException::class);
        $p->hapus(['abc#h1#0']);
    }
}
