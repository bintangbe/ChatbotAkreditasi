<?php

namespace Tests\Feature\Chatbot;

use App\Models\Document;
use App\Models\User;
use App\Services\Chatbot\PemuatDokumen;
use App\Services\GoogleDriveService;
use App\Services\NotifikasiReferensi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/** Tombol Muat dan hapus dokumen beserta vektornya. Tanpa API asli. */
class HalamanDokumenTest extends TestCase
{
    use SkemaChatbot;

    private Document $dok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanSkema();
        Http::preventStrayRequests();

        config([
            'chatbot.pinecone.host'      => 'index-uji.svc.pinecone.io',
            'chatbot.pinecone.kunci'     => 'k',
            'chatbot.pinecone.namespace' => 'laravel-v1',
        ]);

        $this->dok = Document::create([
            'title' => '1.6', 'file_name' => '1_6_Standar_Sarpras_Pembelajaran.pdf', 'file_size' => 1,
            'google_drive_id' => 'DRV16', 'google_drive_link' => 'x',
        ]);

        $this->mock(NotifikasiReferensi::class)->shouldIgnoreMissing();
    }

    private function pengguna(string $peran): User
    {
        $roleId = DB::table('roles')->insertGetId(['kode' => $peran, 'nama' => $peran]);
        $u = User::factory()->create(['username' => 'u-' . $peran]);
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $roleId]);

        return $u;
    }

    public function test_muat_hanya_untuk_administrator(): void
    {
        $this->mock(PemuatDokumen::class)->shouldNotReceive('muat');

        $this->actingAs($this->pengguna('kaprodi'))
            ->postJson(route('dokumen.muat', $this->dok))
            ->assertForbidden();
    }

    public function test_muat_satu_dokumen(): void
    {
        $this->mock(PemuatDokumen::class)->shouldReceive('muat')->once()
            ->andReturn(['potongan' => 14, 'halaman_dipakai' => 14]);

        $this->actingAs($this->pengguna('administrator'))
            ->postJson(route('dokumen.muat', $this->dok))
            ->assertOk()
            ->assertJson(['ok' => true, 'potongan' => 14]);
    }

    public function test_muat_gagal_dilaporkan(): void
    {
        $this->mock(PemuatDokumen::class)->shouldReceive('muat')->andThrow(new RuntimeException('Kuota habis'));

        $this->actingAs($this->pengguna('administrator'))
            ->postJson(route('dokumen.muat', $this->dok))
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'pesan' => 'Kuota habis']);
    }

    public function test_hapus_dokumen_ikut_menghapus_vektor(): void
    {
        $this->mock(GoogleDriveService::class)->shouldReceive('delete')->with('DRV16')->once();

        Http::fake([
            'https://index-uji.svc.pinecone.io/vectors/list*' => Http::response(['vectors' => [['id' => 'DRV16#h1#0'], ['id' => 'DRV16#h2#0']]]),
            'https://index-uji.svc.pinecone.io/vectors/delete' => Http::response([]),
        ]);

        $this->actingAs($this->pengguna('administrator'))
            ->delete(route('dokumen.destroy', $this->dok))
            ->assertRedirect(route('dokumen.index'))
            ->assertSessionHas('sukses', fn ($p) => str_contains($p, '2 potongan'))
            ->assertSessionMissing('peringatan');

        $this->assertDatabaseMissing('documents', ['id' => $this->dok->id]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/vectors/delete') && $r['ids'] === ['DRV16#h1#0', 'DRV16#h2#0']);
    }

    public function test_pinecone_gagal_dokumen_tetap_terhapus_dengan_peringatan(): void
    {
        $this->mock(GoogleDriveService::class)->shouldReceive('delete')->once();

        Http::fake(['https://index-uji.svc.pinecone.io/*' => Http::response(['message' => 'down'], 503)]);

        $this->actingAs($this->pengguna('administrator'))
            ->delete(route('dokumen.destroy', $this->dok))
            ->assertRedirect(route('dokumen.index'))
            ->assertSessionHas('peringatan', fn ($p) => str_contains($p, 'DRV16#'));

        $this->assertDatabaseMissing('documents', ['id' => $this->dok->id]);
    }
}
