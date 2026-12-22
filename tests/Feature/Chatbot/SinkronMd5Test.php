<?php

namespace Tests\Feature\Chatbot;

use App\Models\Document;
use App\Services\DocumentSyncService;
use App\Services\GoogleDriveService;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/** Sinkron Drive menyimpan md5; md5 berubah -> perlu dimuat ulang dan cache pratinjau dihapus. */
class SinkronMd5Test extends TestCase
{
    use SkemaChatbot;

    private string $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanSkema();

        $this->cache = storage_path('app/dokumen/ID-UJI-MD5.pdf');
    }

    protected function tearDown(): void
    {
        @unlink($this->cache);
        parent::tearDown();
    }

    private function driveBerisi(string $md5): void
    {
        $this->mock(GoogleDriveService::class)->shouldReceive('listFolderFiles')->andReturn([[
            'id' => 'ID-UJI-MD5', 'name' => '1_6_Standar_Sarpras_Pembelajaran.pdf', 'mimeType' => 'application/pdf',
            'size' => 10, 'webViewLink' => 'x', 'createdTime' => null, 'md5Checksum' => $md5,
        ]]);
    }

    public function test_md5_berubah_membuat_perlu_dimuat_ulang_dan_menghapus_cache(): void
    {
        $dok = Document::create([
            'title' => 'x', 'file_name' => '1_6_Standar_Sarpras_Pembelajaran.pdf', 'file_size' => 10,
            'google_drive_id' => 'ID-UJI-MD5', 'google_drive_link' => 'x', 'drive_md5' => 'lama',
        ]);
        $dok->forceFill(['md5_dimuat' => 'lama', 'dimuat_pada' => now(), 'jumlah_potongan' => 3])->save();

        @mkdir(dirname($this->cache), 0775, true);
        file_put_contents($this->cache, '%PDF lama');

        $this->driveBerisi('baru');
        app(DocumentSyncService::class)->jalankan();

        $dok->refresh();
        $this->assertSame('baru', $dok->drive_md5);
        $this->assertSame(Document::BASIS_PERLU_ULANG, $dok->statusBasis());
        $this->assertFileDoesNotExist($this->cache);
    }

    public function test_md5_sama_tidak_menyentuh_cache(): void
    {
        Document::create([
            'title' => 'x', 'file_name' => '1_6_Standar_Sarpras_Pembelajaran.pdf', 'file_size' => 10,
            'google_drive_id' => 'ID-UJI-MD5', 'google_drive_link' => 'x', 'drive_md5' => 'sama',
        ]);

        @mkdir(dirname($this->cache), 0775, true);
        file_put_contents($this->cache, '%PDF');

        $this->driveBerisi('sama');
        app(DocumentSyncService::class)->jalankan();

        $this->assertFileExists($this->cache);
    }
}
