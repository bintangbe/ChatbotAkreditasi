<?php

namespace App\Services;

use App\Models\ChatLog;
use App\Models\Document;
use App\Models\TestRun;
use App\Services\Chatbot\KlienPinecone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Data untuk halaman Status Sistem (beranda administrator). */
class StatusSistem
{
    public const CACHE_KONEKSI   = 'status_sistem.koneksi';
    private const DETIK_KONEKSI  = 180; // 3 menit
    private const TIMEOUT_DETIK  = 5;

    public function __construct(private PenyimpananDokumen $penyimpanan, private KlienPinecone $pinecone)
    {
    }

    /**
     * Ringkasan dokumen untuk kartu "Basis pengetahuan": berapa yang sudah dimuat ke
     * chatbot, mana yang belum (atau perlu dimuat ulang), dan mana yang filenya tidak ada di server.
     *
     * @return array{total: int, dimuat: int, belum_dimuat: list<string>, tanpa_berkas: list<string>}
     */
    public function basisPengetahuan(): array
    {
        $dokumen = Document::orderBy('file_name')->get();

        return [
            'total'        => $dokumen->count(),
            'dimuat'       => $dokumen->filter(fn ($d) => $d->statusBasis() === Document::BASIS_DIMUAT)->count(),
            'belum_dimuat' => $dokumen->filter(fn ($d) => $d->statusBasis() !== Document::BASIS_DIMUAT)
                ->map(fn ($d) => pathinfo($d->file_name, PATHINFO_FILENAME))->values()->all(),
            'tanpa_berkas' => $dokumen->filter(fn ($d) => !$this->penyimpanan->ada($d))
                ->map(fn ($d) => pathinfo($d->file_name, PATHINFO_FILENAME))->values()->all(),
        ];
    }

    /**
     * Cek ringan semua layanan chatbot, di-cache 3 menit. Tidak ada yang menghasilkan
     * token: Gemini lewat info model, OpenRouter lewat info kunci, Pinecone lewat
     * describe_index_stats, penyimpanan dokumen lewat folder privat di server.
     *
     * @return array{gemini: array, openrouter: array, pinecone: array, penyimpanan: array, dicek_pada: string}
     *   setiap layanan: {ok: bool, pesan: string}; openrouter juga {kuota: ?array{used: int, limit: int, remaining: int}}
     */
    public function kesehatanKoneksi(bool $segarkan = false): array
    {
        if ($segarkan) {
            Cache::forget(self::CACHE_KONEKSI);
        }

        return Cache::remember(self::CACHE_KONEKSI, self::DETIK_KONEKSI, fn () => [
            'gemini'     => $this->cekGemini(),
            'openrouter' => $this->cekOpenRouter(),
            'pinecone'   => $this->cekPinecone(),
            'penyimpanan' => $this->cekPenyimpanan(),
            'dicek_pada' => now()->toIso8601String(),
        ]);
    }

    /** Nama layanan untuk tampilan, urut seperti di kartu Status Sistem. */
    public const LAYANAN = [
        'gemini'     => 'Google Gemini',
        'openrouter' => 'OpenRouter',
        'pinecone'   => 'Pinecone',
        'penyimpanan' => 'Penyimpanan dokumen',
    ];

    /**
     * Ringkasan chat_logs 7 hari terakhir.
     *
     * @return array{total: int, gagal: int, timeout: int, persen_gagal: ?float, rata_detik: ?float, sukses: int, tanpa_rujukan: int}
     */
    public function aktivitasChatbot(): array
    {
        // Hanya chat sungguhan; pertanyaan dari modul Pengujian Chatbot tidak dihitung
        $r = ChatLog::where('created_at', '>=', now()->subDays(7))
            ->where('sumber', ChatLog::SUMBER_CHAT)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) as gagal")
            ->selectRaw("SUM(CASE WHEN status = 'timeout' THEN 1 ELSE 0 END) as timeout")
            ->selectRaw("SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as sukses")
            ->selectRaw("AVG(CASE WHEN status = 'success' THEN durasi_ms END) as rata_ms")
            ->selectRaw("SUM(CASE WHEN status = 'success' AND jumlah_rujukan = 0 THEN 1 ELSE 0 END) as tanpa_rujukan")
            ->first();

        $total = (int) $r->total;

        return [
            'total'         => $total,
            'gagal'         => (int) $r->gagal,
            'timeout'       => (int) $r->timeout,
            'persen_gagal'  => $total ? round($r->gagal / $total * 100, 1) : null,
            'rata_detik'    => $r->rata_ms === null ? null : round($r->rata_ms / 1000, 1),
            'sukses'        => (int) $r->sukses,
            'tanpa_rujukan' => (int) $r->tanpa_rujukan,
        ];
    }

    /**
     * Ringkasan pengujian terakhir untuk kartu di Status Sistem.
     *
     * Validitas pengguna diambil dari hasil Form UAT Bagian A (config/hasil_uat.php), bukan chat_ratings.
     *
     * @return array{akurasi: ?array{run: TestRun, metrik: array}, reliabilitas: ?array{run: TestRun, metrik: array}, validitas_uat: array}
     */
    public function pengujianTerakhir(): array
    {
        $akurasi = TestRun::where('jenis', 'akurasi')->latest('id')->first();
        $reliabilitas = TestRun::where('jenis', 'reliabilitas')->latest('id')->first();

        return [
            'akurasi' => $akurasi ? [
                'run'    => $akurasi,
                'metrik' => EvaluasiPengujian::akurasi($akurasi->results()->with('question')->get()),
            ] : null,
            'reliabilitas' => $reliabilitas ? [
                'run'    => $reliabilitas,
                'metrik' => EvaluasiPengujian::reliabilitas($reliabilitas->results()->get()),
            ] : null,
            'validitas_uat' => EvaluasiPengujian::uat('validitas')['keseluruhan'],
        ];
    }

    /**
     * Info model utama dan cadangan (GET models/{nama}): memastikan kunci sah dan
     * model masih tersedia, tanpa memakai kuota pembuatan teks.
     *
     * @return array{ok: bool, pesan: string}
     */
    private function cekGemini(): array
    {
        $kunci = trim((string) config('chatbot.penyedia.gemini.kunci'));
        if ($kunci === '') {
            return ['ok' => false, 'pesan' => 'GEMINI_API_KEY belum diisi'];
        }

        $hasil = [];
        foreach (['utama', 'cadangan'] as $slot) {
            $nama = config("chatbot.model.{$slot}.nama");
            if (!$nama) {
                continue;
            }

            try {
                $res = Http::withHeaders(['x-goog-api-key' => $kunci])->timeout(self::TIMEOUT_DETIK)->acceptJson()
                    ->get('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($nama));
                $hasil[$nama] = $res->successful() ? null : 'HTTP ' . $res->status();
            } catch (Throwable $e) {
                $hasil[$nama] = 'tidak terjangkau';
            }
        }

        if (!$hasil) {
            return ['ok' => false, 'pesan' => 'Nama model Gemini belum diisi'];
        }

        $gagal = array_filter($hasil);
        if ($gagal) {
            return ['ok' => false, 'pesan' => implode(', ', array_map(fn ($m, $p) => "{$m}: {$p}", array_keys($gagal), $gagal))];
        }

        return ['ok' => true, 'pesan' => implode(' & ', array_keys($hasil)) . ' tersedia'];
    }

    /**
     * Info kunci OpenRouter (GET /api/v1/key), termasuk sisa kuota harian model gratis.
     *
     * @return array{ok: bool, pesan: string, kuota: ?array{used: int, limit: int, remaining: int}}
     */
    private function cekOpenRouter(): array
    {
        $kunci = trim((string) config('chatbot.penyedia.openrouter.kunci'));
        $model = config('chatbot.model.openrouter.nama');

        if ($kunci === '') {
            return ['ok' => false, 'pesan' => 'OPENROUTER_API_KEY belum diisi', 'kuota' => null];
        }

        try {
            $res = Http::withToken($kunci)->timeout(self::TIMEOUT_DETIK)->acceptJson()->get('https://openrouter.ai/api/v1/key');
        } catch (Throwable $e) {
            return ['ok' => false, 'pesan' => 'Tidak terjangkau: ' . $this->ringkas($e->getMessage()), 'kuota' => null];
        }

        if ($res->failed()) {
            return ['ok' => false, 'pesan' => 'HTTP ' . $res->status() . ($res->status() === 401 ? ' (kunci ditolak)' : ''), 'kuota' => null];
        }

        $k = $res->json('data.free_model_daily_requests');
        $kuota = is_array($k) && isset($k['limit'])
            ? ['used' => (int) ($k['used'] ?? 0), 'limit' => (int) $k['limit'], 'remaining' => (int) ($k['remaining'] ?? 0)]
            : null;

        return [
            'ok'    => (bool) $model,
            'pesan' => ($model ? $model : 'CHATBOT_MODEL_OPENROUTER belum diisi')
                . ($kuota ? " · kuota gratis hari ini {$kuota['remaining']}/{$kuota['limit']} tersisa" : ''),
            'kuota' => $kuota,
        ];
    }

    /** @return array{ok: bool, pesan: string} */
    private function cekPinecone(): array
    {
        try {
            $stat = $this->pinecone->statistik(self::TIMEOUT_DETIK);
        } catch (Throwable $e) {
            return ['ok' => false, 'pesan' => $this->ringkas($e->getMessage())];
        }

        $ns = $this->pinecone->namespace();
        $jumlah = $stat['namespaces'][$ns] ?? 0;

        // Namespace kosong = chatbot tidak punya bahan untuk menjawab
        return $jumlah > 0
            ? ['ok' => true, 'pesan' => number_format($jumlah, 0, ',', '.') . " vektor di namespace {$ns}"]
            : ['ok' => false, 'pesan' => "Namespace {$ns} kosong: muat dokumen di halaman Dokumen"];
    }

    /** Folder privat bisa ditulis dan semua dokumen di database punya file di server. @return array{ok: bool, pesan: string} */
    private function cekPenyimpanan(): array
    {
        try {
            $disk = $this->penyimpanan->disk();
            $uji = PenyimpananDokumen::FOLDER . '/.cek-tulis';
            if (!$disk->put($uji, 'ok')) {
                return ['ok' => false, 'pesan' => 'Folder storage/app/private/' . PenyimpananDokumen::FOLDER . ' tidak bisa ditulis'];
            }
            $disk->delete($uji);

            $dokumen = Document::all();
            $hilang = $dokumen->reject(fn ($d) => $this->penyimpanan->ada($d))->count();
            $bita = $dokumen->filter(fn ($d) => $this->penyimpanan->ada($d))->sum(fn ($d) => $disk->size($d->path_berkas));

            return $hilang === 0
                ? ['ok' => true, 'pesan' => $dokumen->count() . ' file PDF di folder privat server (' . number_format($bita / 1048576, 1, ',', '.') . ' MB)']
                : ['ok' => false, 'pesan' => "{$hilang} dari {$dokumen->count()} dokumen tidak punya file di server"];
        } catch (Throwable $e) {
            return ['ok' => false, 'pesan' => $this->ringkas($e->getMessage())];
        }
    }

    private function ringkas(string $pesan): string
    {
        return mb_strimwidth(preg_replace('/\s+/', ' ', $pesan), 0, 160, '…');
    }
}
