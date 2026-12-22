<?php

namespace Tests\Feature\Chatbot;

use App\Models\ChatLog;
use App\Services\GoogleDriveService;
use App\Services\StatusSistem;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/** Status Sistem memeriksa empat layanan tanpa endpoint yang menghasilkan token. */
class StatusSistemTest extends TestCase
{
    use SkemaChatbot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanSkema();
        Http::preventStrayRequests();

        config([
            'chatbot.penyedia.gemini.kunci'     => 'kg',
            'chatbot.penyedia.openrouter.kunci' => 'ko',
            'chatbot.model.utama.nama'          => 'gemini-utama',
            'chatbot.model.cadangan.nama'       => 'gemini-cadangan',
            'chatbot.model.openrouter.nama'     => 'nvidia/model:free',
            'chatbot.pinecone.host'             => 'index-uji.svc.pinecone.io',
            'chatbot.pinecone.kunci'            => 'kp',
            'chatbot.pinecone.namespace'        => 'laravel-v1',
        ]);

        $this->mock(GoogleDriveService::class)->shouldReceive('ping');
    }

    public function test_empat_layanan_dicek_tanpa_memakai_token(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/*' => Http::response(['name' => 'models/x']),
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => [
                'free_model_daily_requests' => ['used' => 8, 'limit' => 50, 'remaining' => 42],
            ]]),
            'https://index-uji.svc.pinecone.io/describe_index_stats' => Http::response([
                'dimension' => 3072, 'namespaces' => ['' => ['vectorCount' => 255], 'laravel-v1' => ['vectorCount' => 255]],
            ]),
        ]);

        $k = app(StatusSistem::class)->kesehatanKoneksi(true);

        $this->assertTrue($k['gemini']['ok']);
        $this->assertSame('gemini-utama & gemini-cadangan tersedia', $k['gemini']['pesan']);
        $this->assertTrue($k['openrouter']['ok']);
        $this->assertSame(['used' => 8, 'limit' => 50, 'remaining' => 42], $k['openrouter']['kuota']);
        $this->assertStringContainsString('42/50 tersisa', $k['openrouter']['pesan']);
        $this->assertTrue($k['pinecone']['ok']);
        $this->assertStringContainsString('255 vektor di namespace laravel-v1', $k['pinecone']['pesan']);
        $this->assertTrue($k['drive']['ok']);
        $this->assertArrayNotHasKey('n8n', $k);

        // Tidak ada panggilan pembuat teks atau embedding
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'chat/completions') || str_contains($r->url(), 'embed'));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_ends_with($r->url(), 'models/gemini-utama')
            && $r->hasHeader('x-goog-api-key', 'kg') && !str_contains($r->url(), 'kg'));
    }

    public function test_kegagalan_dilaporkan_per_layanan(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-cadangan' => Http::response([], 404),
            'https://generativelanguage.googleapis.com/v1beta/models/*' => Http::response([]),
            'https://openrouter.ai/api/v1/key' => Http::response([], 401),
            'https://index-uji.svc.pinecone.io/*' => Http::response(['dimension' => 3072, 'namespaces' => []]),
        ]);

        $k = app(StatusSistem::class)->kesehatanKoneksi(true);

        $this->assertFalse($k['gemini']['ok']);
        $this->assertSame('gemini-cadangan: HTTP 404', $k['gemini']['pesan']);
        $this->assertFalse($k['openrouter']['ok']);
        $this->assertStringContainsString('kunci ditolak', $k['openrouter']['pesan']);
        $this->assertFalse($k['pinecone']['ok']);
        $this->assertStringContainsString('kosong', $k['pinecone']['pesan']);
    }

    public function test_tanda_memakai_cadangan(): void
    {
        $biasa = new ChatLog(['status' => 'success', 'percobaan' => null]);
        $cadangan = new ChatLog(['status' => 'success', 'percobaan' => [['model' => 'gemini-utama', 'jenis' => 'http']]]);
        $gagal = new ChatLog(['status' => 'error', 'percobaan' => [['model' => 'x']]]);

        $this->assertFalse($biasa->memakaiCadangan());
        $this->assertTrue($cadangan->memakaiCadangan());
        $this->assertFalse($gagal->memakaiCadangan());
    }
}
