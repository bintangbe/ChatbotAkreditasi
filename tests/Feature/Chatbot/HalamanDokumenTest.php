<?php

namespace Tests\Feature\Chatbot;

use App\Models\Document;
use App\Models\User;
use App\Services\Chatbot\PemuatDokumen;
use App\Services\NotifikasiReferensi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/**
 * Halaman Dokumen dengan penyimpanan privat server: unggah, ganti file, hapus (beserta vektor),
 * tombol Muat, dan siapa yang boleh membuka PDF. Tanpa API asli, penyimpanan dipalsukan.
 */
class HalamanDokumenTest extends TestCase
{
    use SkemaChatbot;

    private const PDF = "%PDF-1.4\n% dokumen uji\n";

    private Document $dok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanSkema();
        Http::preventStrayRequests();
        Storage::fake('local');

        config([
            'chatbot.pinecone.host'      => 'index-uji.svc.pinecone.io',
            'chatbot.pinecone.kunci'     => 'k',
            'chatbot.pinecone.namespace' => 'laravel-v1',
            'dokumen.resmi'              => ['1_6_Standar_Sarpras_Pembelajaran' => 'DRV16'],
        ]);

        Storage::disk('local')->put('dokumen/DRV16.pdf', self::PDF);
        $this->dok = Document::create([
            'title' => '1.6', 'file_name' => '1_6_Standar_Sarpras_Pembelajaran.pdf', 'file_size' => strlen(self::PDF),
            'google_drive_id' => 'DRV16', 'google_drive_link' => 'x',
            'path_berkas' => 'dokumen/DRV16.pdf', 'md5_berkas' => md5(self::PDF),
        ]);

        $this->mock(NotifikasiReferensi::class)->shouldIgnoreMissing();
    }

    private function pengguna(string $peran): User
    {
        $roleId = DB::table('roles')->where('kode', $peran)->value('id')
            ?? DB::table('roles')->insertGetId(['kode' => $peran, 'nama' => $peran]);
        $u = User::factory()->create(['username' => 'u-' . $peran . '-' . uniqid()]);
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $roleId]);

        return $u;
    }

    private function pdf(string $nama, string $isi = self::PDF): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, $isi);
    }

    public function test_unggah_disimpan_di_penyimpanan_privat(): void
    {
        $this->actingAs($this->pengguna('administrator'))
            ->post(route('dokumen.store'), ['title' => '6_1_Standar_Baru', 'file' => $this->pdf('apa saja.pdf')])
            ->assertRedirect(route('dokumen.index'))
            ->assertSessionHas('sukses');

        $d = Document::where('title', '6_1_Standar_Baru')->firstOrFail();

        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $d->kunci());
        $this->assertSame('dokumen/' . $d->kunci() . '.pdf', $d->path_berkas);
        $this->assertSame(md5(self::PDF), $d->md5_berkas);
        $this->assertSame('6_1_Standar_Baru.pdf', $d->file_name);
        Storage::disk('local')->assertExists($d->path_berkas);
        $this->assertSame(Document::BASIS_BELUM, $d->statusBasis());
    }

    public function test_unggah_bukan_pdf_ditolak(): void
    {
        $this->actingAs($this->pengguna('administrator'))
            ->post(route('dokumen.store'), ['title' => 'Bukan PDF', 'file' => UploadedFile::fake()->createWithContent('x.pdf', 'teks biasa')])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('documents', ['title' => 'Bukan PDF']);
        $this->assertSame(['dokumen/DRV16.pdf'], Storage::disk('local')->allFiles('dokumen'));
    }

    public function test_ganti_file_membuat_perlu_dimuat_ulang(): void
    {
        $this->dok->forceFill(['md5_dimuat' => md5(self::PDF), 'dimuat_pada' => now()])->save();
        $baru = self::PDF . "% versi baru\n";

        $this->actingAs($this->pengguna('administrator'))
            ->put(route('dokumen.update', $this->dok), ['edit_title' => '1.6', 'edit_file' => $this->pdf('baru.pdf', $baru)])
            ->assertRedirect(route('dokumen.index'));

        $d = $this->dok->fresh();
        $this->assertSame('DRV16', $d->kunci()); // kunci tetap: ID vektor dan tautan tidak berubah
        $this->assertSame(md5($baru), $d->md5_berkas);
        $this->assertSame($baru, Storage::disk('local')->get('dokumen/DRV16.pdf'));
        $this->assertSame(Document::BASIS_PERLU_ULANG, $d->statusBasis());
    }

    public function test_ganti_judul_membuat_perlu_dimuat_ulang(): void
    {
        $this->dok->forceFill(['md5_dimuat' => md5(self::PDF), 'nama_dimuat' => $this->dok->file_name])->save();
        $this->assertSame(Document::BASIS_DIMUAT, $this->dok->statusBasis());

        $this->actingAs($this->pengguna('administrator'))
            ->put(route('dokumen.update', $this->dok), ['edit_title' => 'Standar Sarpras Baru'])
            ->assertRedirect(route('dokumen.index'));

        $this->assertSame(Document::BASIS_PERLU_ULANG, $this->dok->fresh()->statusBasis());
        // Sampai dimuat ulang, chatbot masih mengutip nama lama
        $this->assertArrayHasKey('1_6_Standar_Sarpras_Pembelajaran', (new \App\Services\DaftarDokumen())->semua());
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

    public function test_hapus_dokumen_ikut_menghapus_file_dan_vektor(): void
    {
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
        Storage::disk('local')->assertMissing('dokumen/DRV16.pdf');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/vectors/delete') && $r['ids'] === ['DRV16#h1#0', 'DRV16#h2#0']);
    }

    public function test_pinecone_gagal_dokumen_tetap_terhapus_dengan_peringatan(): void
    {
        Http::fake(['https://index-uji.svc.pinecone.io/*' => Http::response(['message' => 'down'], 503)]);

        $this->actingAs($this->pengguna('administrator'))
            ->delete(route('dokumen.destroy', $this->dok))
            ->assertRedirect(route('dokumen.index'))
            ->assertSessionHas('peringatan', fn ($p) => str_contains($p, 'DRV16#'));

        $this->assertDatabaseMissing('documents', ['id' => $this->dok->id]);
    }

    public function test_pdf_hanya_untuk_pengguna_yang_login(): void
    {
        $this->get(route('chat.doc', 'DRV16'))->assertRedirect(route('login'));
        $this->get(route('chat.doc.view', 'DRV16'))->assertRedirect(route('login'));
    }

    public function test_pengguna_biasa_membuka_dokumen_terdaftar_dari_server(): void
    {
        $r = $this->actingAs($this->pengguna('kaprodi'))->get(route('chat.doc', 'DRV16'))->assertOk();

        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('private', $r->headers->get('Cache-Control'));
        $this->assertSame(self::PDF, file_get_contents($r->baseResponse->getFile()->getPathname()));

        $this->actingAs($this->pengguna('kaprodi'))->get(route('chat.doc.view', ['fileId' => 'DRV16', 'page' => 3]))->assertOk();
    }

    public function test_dokumen_belum_dimuat_hanya_untuk_administrator(): void
    {
        Storage::disk('local')->put('dokumen/lain.pdf', self::PDF);
        Document::create([
            'title' => 'Lain', 'file_name' => 'Lain.pdf', 'file_size' => 1, 'google_drive_id' => 'lain',
            'google_drive_link' => 'x', 'path_berkas' => 'dokumen/lain.pdf', 'md5_berkas' => md5(self::PDF),
        ]);

        $this->actingAs($this->pengguna('kaprodi'))->get(route('chat.doc', 'lain'))->assertNotFound();
        $this->actingAs($this->pengguna('kaprodi'))->get(route('chat.doc', 'tidak-ada'))->assertNotFound();
        $this->actingAs($this->pengguna('administrator'))->get(route('chat.doc', 'lain'))->assertOk();
    }
}
