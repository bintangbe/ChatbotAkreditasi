<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentSyncService;
use App\Services\GoogleDriveService;
use App\Services\NotifikasiReferensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Manajemen dokumen yang tersinkron dengan Google Drive (khusus administrator).
 *
 * Lapisan proteksi: (1) route middleware peran:administrator di routes/web.php,
 * (2) middleware controller "can:kelola-dokumen" di bawah (Gate di AppServiceProvider),
 * sehingga semua aksi tetap terkunci walau suatu route kelak salah didaftarkan.
 */
class DocumentController extends Controller implements HasMiddleware
{
    /** Batas ukuran file dalam KB (20 MB). Samakan dengan upload_max_filesize & post_max_size di php.ini. */
    public const MAKS_KB = 20480;

    public static function middleware(): array
    {
        return [new Middleware('can:kelola-dokumen')];
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $documents = Document::with('uploader')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . $q . '%';

                $query->where(function ($w) use ($like) {
                    $w->where('title', 'like', $like)
                        ->orWhere('file_name', 'like', $like)
                        ->orWhereHas('uploader', fn ($u) => $u->where('name', 'like', $like));
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('dokumen.index', [
            'documents' => $documents,
            'total'     => Document::count(),
            'q'         => $q,
            'maksMb'    => self::MAKS_KB / 1024,
        ]);
    }

    public function store(Request $request, GoogleDriveService $drive, NotifikasiReferensi $notifikasi): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'file'  => ['required', 'file', 'mimes:pdf', 'max:' . self::MAKS_KB],
        ], [
            'title.required' => 'Judul dokumen wajib diisi.',
            'title.max'      => 'Judul dokumen maksimal 255 karakter.',
            'file.required'  => 'Pilih file yang akan diunggah.',
            'file.uploaded'  => 'File gagal diunggah ke server. Periksa ukuran file (maks. ' . (self::MAKS_KB / 1024) . ' MB) dan batas upload_max_filesize di php.ini.',
            'file.mimes'     => 'Format file harus PDF.',
            'file.max'       => 'Ukuran file maksimal ' . (self::MAKS_KB / 1024) . ' MB.',
        ]);

        $file      = $request->file('file');
        $namaDrive = $this->namaDrive($data['title'], $file->getClientOriginalExtension());
        $mime      = $file->getMimeType() ?: $file->getClientMimeType();
        $size      = (int) $file->getSize();

        $driveFile = null;

        try {
            // 1) Unggah dulu ke Drive (panggilan jaringan lama, jangan ditahan di dalam transaksi DB)
            $driveFile = $drive->upload($file, $namaDrive);

            // 2) Simpan metadata dalam transaksi
            DB::beginTransaction();

            Document::create([
                'title'             => $data['title'],
                'file_name'         => $namaDrive,
                'mime_type'         => $mime,
                'file_size'         => $size,
                'google_drive_id'   => $driveFile['id'],
                'google_drive_link' => $driveFile['webViewLink'],
                'uploaded_by'       => $request->user()->id,
            ]);

            DB::commit();
        } catch (Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            Log::error('Upload dokumen ke Google Drive gagal: ' . $e->getMessage(), ['exception' => $e]);

            // DB sudah di-rollback; file di Drive harus ikut dibersihkan supaya tidak jadi yatim
            if ($driveFile) {
                try {
                    $drive->delete($driveFile['id']);
                } catch (Throwable $cleanup) {
                    Log::warning("File Drive {$driveFile['id']} gagal dibersihkan: " . $cleanup->getMessage());
                }
            }

            return back()->withInput()->withErrors(['file' => $this->pesanGagal('Dokumen gagal diunggah ke Google Drive. Silakan coba lagi.', $e)]);
        }

        $notifikasi->ditambahkan($data['title'], $request->user());

        return redirect()->route('dokumen.index')->with('sukses', 'Dokumen "' . $data['title'] . '" berhasil diunggah ke Google Drive.');
    }

    /** Sinkronkan tabel dokumen dengan isi folder Google Drive. */
    public function sync(Request $request, DocumentSyncService $sync, NotifikasiReferensi $notifikasi): RedirectResponse
    {
        try {
            $h = $sync->jalankan();
        } catch (Throwable $e) {
            Log::error('Sinkronisasi Google Drive gagal: ' . $e->getMessage(), ['exception' => $e]);

            return back()->withErrors(['sinkron' => $this->pesanGagal('Sinkronisasi dengan Google Drive gagal, data tidak diubah.', $e)]);
        }

        $notifikasi->sinkron($h, $request->user());

        return redirect()->route('dokumen.index')->with(
            'sukses',
            "Sinkronisasi selesai: {$h['baru']} dokumen baru, {$h['diperbarui']} diperbarui, {$h['dihapus']} dihapus. Total {$h['total']} dokumen."
        );
    }

    /** Ubah judul (dan opsional ganti file). Nama file di Drive ikut diperbarui. */
    public function update(Request $request, Document $document, GoogleDriveService $drive, NotifikasiReferensi $notifikasi): RedirectResponse
    {
        $data = $request->validateWithBag('edit', [
            'edit_title' => ['required', 'string', 'max:255'],
            'edit_file'  => ['nullable', 'file', 'mimes:pdf', 'max:' . self::MAKS_KB],
        ], [
            'edit_title.required' => 'Judul dokumen wajib diisi.',
            'edit_title.max'      => 'Judul dokumen maksimal 255 karakter.',
            'edit_file.uploaded'  => 'File gagal diunggah ke server. Periksa ukuran file (maks. ' . (self::MAKS_KB / 1024) . ' MB) dan batas upload_max_filesize di php.ini.',
            'edit_file.mimes'     => 'Format file harus PDF.',
            'edit_file.max'       => 'Ukuran file maksimal ' . (self::MAKS_KB / 1024) . ' MB.',
        ]);

        $fileBaru  = $request->file('edit_file');
        $ekstensi  = $fileBaru ? $fileBaru->getClientOriginalExtension() : pathinfo($document->file_name, PATHINFO_EXTENSION);
        $namaDrive = $this->namaDrive($data['edit_title'], $ekstensi);

        if (!$fileBaru && $data['edit_title'] === $document->title && $namaDrive === $document->file_name) {
            return redirect()->route('dokumen.index')->with('sukses', 'Tidak ada perubahan pada dokumen.');
        }

        $judulLama = $document->title;

        try {
            DB::beginTransaction();

            $document->update([
                'title'     => $data['edit_title'],
                'file_name' => $namaDrive,
            ]);

            // Perbarui Drive sebelum commit: kalau gagal, perubahan di database ikut dibatalkan
            $info = $drive->update($document->google_drive_id, $namaDrive, $fileBaru);

            $document->update([
                'google_drive_link' => $info['webViewLink'] ?: $document->google_drive_link,
                'mime_type'         => $info['mimeType'] ?: $document->mime_type,
                'file_size'         => $info['size'] ?: $document->file_size,
            ]);

            DB::commit();
        } catch (Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            Log::error("Ubah dokumen #{$document->id} gagal: " . $e->getMessage(), ['exception' => $e]);

            return back()->withInput()->withErrors(
                ['edit_title' => $this->pesanGagal('Dokumen gagal diperbarui di Google Drive, data tidak diubah. Silakan coba lagi.', $e)],
                'edit'
            );
        }

        $notifikasi->diperbarui($data['edit_title'], $judulLama, (bool) $fileBaru, $request->user());

        return redirect()->route('dokumen.index')->with('sukses', 'Dokumen "' . $data['edit_title'] . '" berhasil diperbarui di Google Drive dan database.');
    }

    public function destroy(Request $request, Document $document, GoogleDriveService $drive, NotifikasiReferensi $notifikasi): RedirectResponse
    {
        $judul = $document->title;

        try {
            DB::beginTransaction();

            // Hapus baris DB dulu. Kalau penghapusan di Drive gagal, rollback
            // mengembalikan baris tsb. sehingga DB dan Drive tetap konsisten.
            $document->delete();
            $drive->delete($document->google_drive_id);

            DB::commit();
        } catch (Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            Log::error("Hapus dokumen #{$document->id} gagal: " . $e->getMessage(), ['exception' => $e]);

            return back()->withErrors(['hapus' => $this->pesanGagal('Dokumen gagal dihapus dari Google Drive, data tidak diubah. Silakan coba lagi.', $e)]);
        }

        $notifikasi->dihapus($judul, $request->user());

        return redirect()->route('dokumen.index')->with('sukses', 'Dokumen "' . $judul . '" dihapus dari Google Drive dan database.');
    }

    /** Nama file di Drive = judul + ekstensi. Karakter kontrol dan garis miring diganti spasi. */
    private function namaDrive(string $judul, string $ekstensi): string
    {
        $bersih = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $judul);
        $bersih = trim($bersih ?? $judul);
        $ekstensi = strtolower(ltrim($ekstensi, '.'));

        return $ekstensi !== '' ? $bersih . '.' . $ekstensi : $bersih;
    }

    private function pesanGagal(string $pesan, Throwable $e): string
    {
        return config('app.debug') ? $pesan . ' (' . $e->getMessage() . ')' : $pesan;
    }
}
