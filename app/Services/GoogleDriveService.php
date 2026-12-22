<?php

namespace App\Services;

use Google\Client as GoogleClient;
use Google\Http\MediaFileUpload;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\Permission;
use Google\Service\Exception as GoogleServiceException;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Unggah / hapus file di Google Drive memakai OAuth2 (refresh token).
 * Konfigurasi dibaca dari config('services.google_drive') -> .env GOOGLE_DRIVE_*.
 */
class GoogleDriveService
{
    private const TOKEN_CACHE_KEY = 'google_drive.access_token';

    // Harus kelipatan 256 KB (aturan resumable upload Google)
    private const CHUNK_SIZE = 5 * 1024 * 1024;

    private ?GoogleClient $client = null;
    private ?Drive $drive = null;

    /**
     * Unggah file ke folder GOOGLE_DRIVE_FOLDER_ID, lalu buat permission
     * "siapa saja yang punya link boleh melihat" (reader).
     *
     * @return array{id: string, webViewLink: string}
     */
    public function upload(UploadedFile $file, ?string $name = null): array
    {
        $folderId = $this->folderId();

        $client = $this->client();
        $drive  = $this->drive();

        $metadata = new DriveFile([
            'name'    => $name ?: $file->getClientOriginalName(),
            'parents' => [$folderId],
        ]);
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        $result = null;
        $handle = null;

        // Mode "defer": create() tidak langsung dikirim, dipakai oleh MediaFileUpload
        $client->setDefer(true);

        try {
            /** @var \Psr\Http\Message\RequestInterface $request */
            $request = $drive->files->create($metadata, [
                'fields'            => 'id,webViewLink',
                'supportsAllDrives' => true,
            ]);

            $media = new MediaFileUpload($client, $request, $mime, null, true, self::CHUNK_SIZE);
            $media->setFileSize($file->getSize());

            $handle = fopen($file->getRealPath(), 'rb');
            if ($handle === false) {
                throw new RuntimeException('File sementara tidak dapat dibaca.');
            }

            $status = false;
            while (!$status && !feof($handle)) {
                $chunk  = fread($handle, self::CHUNK_SIZE);
                $status = $media->nextChunk($chunk);
            }

            $result = $status;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            $client->setDefer(false);
        }

        if (!$result instanceof DriveFile || empty($result->id)) {
            throw new RuntimeException('Google Drive tidak mengembalikan ID file setelah unggah.');
        }

        $fileId = $result->id;

        // Atur permission agar bisa dilihat. Kalau gagal, jangan tinggalkan file yatim di Drive.
        try {
            $drive->permissions->create(
                $fileId,
                new Permission(['type' => 'anyone', 'role' => 'reader']),
                ['supportsAllDrives' => true]
            );
        } catch (Throwable $e) {
            try {
                $this->delete($fileId);
            } catch (Throwable $cleanup) {
                Log::warning("Gagal membersihkan file Drive {$fileId} setelah permission gagal: " . $cleanup->getMessage());
            }

            throw $e;
        }

        return [
            'id'          => $fileId,
            'webViewLink' => $result->webViewLink ?: "https://drive.google.com/file/d/{$fileId}/view",
        ];
    }

    /**
     * Hapus permanen file dari Drive. File yang sudah tidak ada (404)
     * dianggap berhasil supaya data di database tetap bisa dibersihkan.
     */
    public function delete(string $fileId): void
    {
        try {
            $this->drive()->files->delete($fileId, ['supportsAllDrives' => true]);
        } catch (GoogleServiceException $e) {
            if ($e->getCode() === 404) {
                Log::warning("File Drive {$fileId} sudah tidak ada saat dihapus.");

                return;
            }

            throw $e;
        }
    }

    /**
     * Daftar semua file (bukan sub-folder) yang ada langsung di folder target.
     * Melempar exception bila folder tidak bisa diakses, sehingga pemanggil
     * tidak pernah mengira folder "kosong" padahal sebenarnya gagal dibaca.
     *
     * @return list<array{id: string, name: string, mimeType: string, size: int, webViewLink: string, createdTime: ?string, md5Checksum: ?string}>
     */
    public function listFolderFiles(): array
    {
        $folderId = $this->folderId();
        $drive    = $this->drive();

        try {
            $folder = $drive->files->get($folderId, [
                'fields'            => 'id,mimeType,trashed',
                'supportsAllDrives' => true,
            ]);
        } catch (GoogleServiceException $e) {
            if ($e->getCode() === 404) {
                throw new RuntimeException(
                    'Folder Google Drive tidak ditemukan atau tidak dapat diakses oleh akun yang dipakai. Periksa GOOGLE_DRIVE_FOLDER_ID.',
                    0,
                    $e
                );
            }

            throw $e;
        }

        if ($folder->getMimeType() !== 'application/vnd.google-apps.folder' || $folder->getTrashed()) {
            throw new RuntimeException('GOOGLE_DRIVE_FOLDER_ID bukan folder yang valid (atau folder ada di tempat sampah).');
        }

        $files     = [];
        $pageToken = null;

        do {
            $params = [
                'q'                         => "'{$folderId}' in parents and trashed = false and mimeType != 'application/vnd.google-apps.folder'",
                'fields'                    => 'nextPageToken, files(id, name, mimeType, size, webViewLink, createdTime, md5Checksum)',
                'pageSize'                  => 200,
                'orderBy'                   => 'createdTime desc',
                'supportsAllDrives'         => true,
                'includeItemsFromAllDrives' => true,
            ];

            if ($pageToken) {
                $params['pageToken'] = $pageToken;
            }

            $response = $drive->files->listFiles($params);

            foreach ($response->getFiles() as $f) {
                $files[] = $this->normalize($f);
            }

            $pageToken = $response->getNextPageToken();
        } while ($pageToken);

        return $files;
    }

    /**
     * Ubah nama file di Drive dan, bila $file diberikan, ganti isinya juga.
     * ID file dan webViewLink tidak berubah.
     *
     * @return array{id: string, name: string, mimeType: string, size: int, webViewLink: string, createdTime: ?string, md5Checksum: ?string}
     */
    public function update(string $fileId, string $name, ?UploadedFile $file = null): array
    {
        $params = [
            'fields'            => 'id,name,mimeType,size,webViewLink,createdTime,md5Checksum',
            'supportsAllDrives' => true,
        ];

        if ($file) {
            $content = file_get_contents($file->getRealPath());
            if ($content === false) {
                throw new RuntimeException('File sementara tidak dapat dibaca.');
            }

            $params += [
                'data'       => $content,
                'mimeType'   => $file->getMimeType() ?: 'application/octet-stream',
                'uploadType' => 'multipart',
            ];
        }

        $result = $this->drive()->files->update($fileId, new DriveFile(['name' => $name]), $params);

        return $this->normalize($result);
    }

    /**
     * Unduh isi file langsung dari Drive API (bukan dari cache pratinjau storage/app/dokumen),
     * supaya yang dimuat ke basis pengetahuan selalu versi terbaru di Drive.
     *
     * @return array{isi: string, nama: string, md5: ?string}
     */
    public function unduh(string $fileId, int $timeout = 120): array
    {
        $url = 'https://www.googleapis.com/drive/v3/files/' . rawurlencode($fileId);

        $meta = $this->permintaanDrive($timeout)->get($url, [
            'fields'            => 'id,name,mimeType,md5Checksum,trashed',
            'supportsAllDrives' => 'true',
        ]);
        $this->periksaRespons($meta, $fileId);

        $isi = $this->permintaanDrive($timeout)->get($url, [
            'alt'               => 'media',
            'supportsAllDrives' => 'true',
        ]);
        $this->periksaRespons($isi, $fileId);

        return [
            'isi'  => $isi->body(),
            'nama' => (string) $meta->json('name'),
            'md5'  => $meta->json('md5Checksum'),
        ];
    }

    private function permintaanDrive(int $timeout): \Illuminate\Http\Client\PendingRequest
    {
        $token = $this->client()->getAccessToken()['access_token'] ?? null;

        return Http::withToken((string) $token)->connectTimeout(10)->timeout($timeout);
    }

    private function periksaRespons(\Illuminate\Http\Client\Response $res, string $fileId): void
    {
        if ($res->status() === 401) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            throw new RuntimeException('Token Google Drive ditolak (401). Periksa GOOGLE_DRIVE_REFRESH_TOKEN.');
        }

        if ($res->status() === 404) {
            throw new RuntimeException("File Drive {$fileId} tidak ditemukan atau tidak bisa diakses.");
        }

        if ($res->failed()) {
            throw new RuntimeException('Google Drive membalas HTTP ' . $res->status() . " untuk file {$fileId}.");
        }
    }

    /**
     * Cek ringan untuk Status Sistem: refresh token masih sah dan folder
     * target bisa dibaca. Hanya satu request metadata (tanpa daftar file),
     * dengan timeout pendek agar halaman tidak menggantung.
     */
    public function ping(int $timeout = 5): void
    {
        $folderId = $this->folderId();
        $token    = $this->client()->getAccessToken()['access_token'] ?? null;

        $res = Http::withToken((string) $token)
            ->timeout($timeout)
            ->get("https://www.googleapis.com/drive/v3/files/{$folderId}", [
                'fields'            => 'id,trashed',
                'supportsAllDrives' => 'true',
            ]);

        if ($res->status() === 401) {
            // Token di cache sudah tidak berlaku: buang agar diminta ulang berikutnya
            Cache::forget(self::TOKEN_CACHE_KEY);
            throw new RuntimeException('Token Google Drive ditolak (401). Periksa GOOGLE_DRIVE_REFRESH_TOKEN.');
        }

        if ($res->status() === 404) {
            throw new RuntimeException('Folder Drive tidak ditemukan / tidak bisa diakses. Periksa GOOGLE_DRIVE_FOLDER_ID.');
        }

        if ($res->failed()) {
            throw new RuntimeException('Google Drive membalas HTTP ' . $res->status() . '.');
        }

        if ($res->json('trashed')) {
            throw new RuntimeException('Folder Drive ada di tempat sampah.');
        }
    }

    private function normalize(DriveFile $f): array
    {
        return [
            'id'          => (string) $f->getId(),
            'name'        => (string) $f->getName(),
            'mimeType'    => (string) $f->getMimeType(),
            'size'        => (int) $f->getSize(),
            'webViewLink' => $f->getWebViewLink() ?: 'https://drive.google.com/file/d/' . $f->getId() . '/view',
            'createdTime' => $f->getCreatedTime(),
            'md5Checksum' => $f->getMd5Checksum() ?: null,
        ];
    }

    /** ID folder dari .env, divalidasi agar salah isi (mis. URL lengkap) langsung ketahuan. */
    private function folderId(): string
    {
        $id = trim((string) config('services.google_drive.folder_id'));

        if ($id === '') {
            throw new RuntimeException('GOOGLE_DRIVE_FOLDER_ID belum diisi di .env.');
        }

        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            throw new RuntimeException(
                'GOOGLE_DRIVE_FOLDER_ID tidak valid. Isi hanya ID folder (bagian setelah /folders/ dan sebelum tanda ?), bukan URL lengkap.'
            );
        }

        return $id;
    }

    private function drive(): Drive
    {
        return $this->drive ??= new Drive($this->client());
    }

    private function client(): GoogleClient
    {
        if ($this->client) {
            return $this->client;
        }

        $cfg = config('services.google_drive', []);

        foreach (['client_id', 'client_secret', 'refresh_token'] as $key) {
            if (empty($cfg[$key])) {
                throw new RuntimeException('Konfigurasi Google Drive belum lengkap: GOOGLE_DRIVE_' . strtoupper($key));
            }
        }

        $client = new GoogleClient();
        $client->setApplicationName(config('app.name', 'SIAKRED'));
        $client->setClientId($cfg['client_id']);
        $client->setClientSecret($cfg['client_secret']);
        $client->setScopes([Drive::DRIVE]);
        $client->setAccessType('offline');
        $client->setHttpClient(new GuzzleClient(['timeout' => 120, 'connect_timeout' => 10]));

        // Access token berlaku ~1 jam: simpan di cache supaya tidak minta token baru tiap unggah
        $token = Cache::get(self::TOKEN_CACHE_KEY);

        if (!is_array($token) || empty($token['access_token'])) {
            $token = $client->fetchAccessTokenWithRefreshToken($cfg['refresh_token']);

            if (isset($token['error'])) {
                throw new RuntimeException(
                    'Gagal memperbarui token Google Drive: ' . ($token['error_description'] ?? $token['error'])
                );
            }

            $token['created'] ??= time();
            Cache::put(self::TOKEN_CACHE_KEY, $token, max(60, (int) ($token['expires_in'] ?? 3600) - 120));
        }

        $client->setAccessToken($token);

        return $this->client = $client;
    }
}
