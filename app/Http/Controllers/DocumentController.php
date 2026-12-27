<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\Chatbot\KlienPinecone;
use App\Services\Chatbot\PemuatDokumen;
use App\Services\DaftarDokumen;
use App\Services\NotifikasiReferensi;
use App\Services\PenyimpananDokumen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Manajemen dokumen (khusus administrator). File PDF disimpan di penyimpanan privat
 * server (PenyimpananDokumen), tidak di layanan pihak ketiga.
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
            // "Muat semua" hanya untuk 16 dokumen resmi, sama dengan isi basis pengetahuan iterasi 1
            'idMuatSemua' => Document::whereIn('google_drive_id', array_values(config('dokumen.resmi', [])))
                ->orderBy('file_name')->get(['id', 'title'])->map(fn ($d) => ['id' => $d->id, 'judul' => $d->title])->values(),
        ]);
    }

    public function store(Request $request, PenyimpananDokumen $penyimpanan, NotifikasiReferensi $notifikasi): RedirectResponse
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

        $file     = $request->file('file');
        $namaFile = $this->namaFile($data['title'], $file->getClientOriginalExtension());
        $kunci    = $penyimpanan->buatKunci();
        $berkas   = null;

        try {
            $berkas = $penyimpanan->simpanUnggahan($kunci, $file);

            Document::create([
                'title'             => $data['title'],
                'file_name'         => $namaFile,
                'mime_type'         => 'application/pdf',
                'file_size'         => $berkas['ukuran'],
                'google_drive_id'   => $kunci, // kunci dokumen (nama kolom lama)
                'google_drive_link' => DaftarDokumen::urlLihat($kunci),
                'path_berkas'       => $berkas['path'],
                'md5_berkas'        => $berkas['md5'],
                'uploaded_by'       => $request->user()->id,
            ]);
        } catch (Throwable $e) {
            Log::error('Unggah dokumen gagal: ' . $e->getMessage(), ['exception' => $e]);

            // Baris database tidak jadi dibuat: file yang sudah tersimpan dibersihkan supaya tidak yatim
            if ($berkas) {
                $penyimpanan->disk()->delete($berkas['path']);
            }

            return back()->withInput()->withErrors(['file' => $this->pesanGagal('Dokumen gagal diunggah. Silakan coba lagi.', $e)]);
        }

        $notifikasi->ditambahkan($data['title'], $request->user());

        return redirect()->route('dokumen.index')->with('sukses', 'Dokumen "' . $data['title'] . '" berhasil diunggah. Klik "Muat" agar isinya dipakai chatbot.');
    }

    /** Ubah judul (dan opsional ganti file). Kunci dokumen tetap, jadi ID vektor dan tautan tidak berubah. */
    public function update(Request $request, Document $document, PenyimpananDokumen $penyimpanan, NotifikasiReferensi $notifikasi): RedirectResponse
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

        $fileBaru = $request->file('edit_file');
        $ekstensi = $fileBaru ? $fileBaru->getClientOriginalExtension() : pathinfo($document->file_name, PATHINFO_EXTENSION);
        $namaFile = $this->namaFile($data['edit_title'], $ekstensi);

        if (!$fileBaru && $data['edit_title'] === $document->title && $namaFile === $document->file_name) {
            return redirect()->route('dokumen.index')->with('sukses', 'Tidak ada perubahan pada dokumen.');
        }

        $judulLama = $document->title;
        $perubahan = ['title' => $data['edit_title'], 'file_name' => $namaFile];

        try {
            if ($fileBaru) {
                // File lama ditimpa. Vektor lama tetap dipakai sampai dokumen dimuat ulang
                // (status "Perlu dimuat ulang" karena md5_berkas berbeda dengan md5_dimuat).
                $berkas = $penyimpanan->simpanUnggahan($document->kunci(), $fileBaru);
                $perubahan += [
                    'mime_type'   => 'application/pdf',
                    'file_size'   => $berkas['ukuran'],
                    'path_berkas' => $berkas['path'],
                    'md5_berkas'  => $berkas['md5'],
                ];
            }

            $document->update($perubahan);
        } catch (Throwable $e) {
            Log::error("Ubah dokumen #{$document->id} gagal: " . $e->getMessage(), ['exception' => $e]);

            return back()->withInput()->withErrors(
                ['edit_title' => $this->pesanGagal('Dokumen gagal diperbarui. Silakan coba lagi.', $e)],
                'edit'
            );
        }

        $notifikasi->diperbarui($data['edit_title'], $judulLama, (bool) $fileBaru, $request->user());

        return redirect()->route('dokumen.index')->with('sukses', 'Dokumen "' . $data['edit_title'] . '" berhasil diperbarui.'
            . ($document->statusBasis() === Document::BASIS_PERLU_ULANG ? ' Klik "Muat" agar chatbot memakai versi yang baru.' : ''));
    }

    /**
     * Muat satu dokumen ke basis pengetahuan (Pinecone). Dipanggil lewat fetch dari
     * halaman Dokumen, satu dokumen per permintaan, jadi tidak butuh queue worker.
     */
    public function muat(Document $document, PemuatDokumen $pemuat): JsonResponse
    {
        // Embedding bisa menunggu kuota (HTTP 429) beberapa kali
        @set_time_limit(900);

        try {
            $h = $pemuat->muat($document);
        } catch (Throwable $e) {
            Log::error("Muat dokumen #{$document->id} gagal: " . $e->getMessage());

            return response()->json(['ok' => false, 'pesan' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok'       => true,
            'potongan' => $h['potongan'],
            'pesan'    => "{$h['potongan']} potongan dari {$h['halaman_dipakai']} halaman dimuat.",
        ]);
    }

    public function destroy(Request $request, Document $document, PenyimpananDokumen $penyimpanan, NotifikasiReferensi $notifikasi, KlienPinecone $pinecone): RedirectResponse
    {
        $judul = $document->title;
        $kunci = $document->kunci();

        try {
            $document->delete();
        } catch (Throwable $e) {
            Log::error("Hapus dokumen #{$document->id} gagal: " . $e->getMessage(), ['exception' => $e]);

            return back()->withErrors(['hapus' => $this->pesanGagal('Dokumen gagal dihapus, data tidak diubah. Silakan coba lagi.', $e)]);
        }

        $notifikasi->dihapus($judul, $request->user());

        $pesan = 'Dokumen "' . $judul . '" dihapus dari server dan database.';
        $peringatan = [];

        try {
            $penyimpanan->hapus($document);
        } catch (Throwable $e) {
            Log::warning("File dokumen {$kunci} gagal dihapus dari penyimpanan: " . $e->getMessage());
            $peringatan[] = 'File PDF-nya gagal dihapus dari penyimpanan server (storage/app/private/dokumen/' . $kunci . '.pdf).';
        }

        // Vektornya ikut dihapus. Kalau Pinecone gagal, dokumen tetap terhapus dan admin diberi peringatan.
        try {
            $ids = $pinecone->daftarId($kunci . '#');
            if ($ids) {
                $pinecone->hapus($ids);
            }
            $pesan .= ' ' . count($ids) . ' potongan di basis pengetahuan ikut dihapus.';
        } catch (Throwable $e) {
            Log::warning("Vektor dokumen {$kunci} gagal dihapus dari Pinecone: " . $e->getMessage());
            $peringatan[] = 'Potongan dokumen ini di basis pengetahuan (Pinecone) gagal dihapus dan mungkin masih muncul di jawaban chatbot. '
                . 'ID awalan untuk dihapus manual: ' . $kunci . '#';
        }

        $redirect = redirect()->route('dokumen.index')->with('sukses', $pesan);

        return $peringatan ? $redirect->with('peringatan', implode(' ', $peringatan)) : $redirect;
    }

    /** Nama file = judul + ekstensi. Karakter kontrol dan garis miring diganti spasi. */
    private function namaFile(string $judul, string $ekstensi): string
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
