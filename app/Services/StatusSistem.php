<?php

namespace App\Services;

use App\Models\ChatLog;
use App\Models\Document;
use App\Models\TestRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Data untuk halaman Status Sistem (beranda administrator). */
class StatusSistem
{
    public const CACHE_KONEKSI   = 'status_sistem.koneksi';
    public const CACHE_SINKRON   = 'dokumen.sinkron_terakhir';
    private const DETIK_KONEKSI  = 180; // 3 menit
    private const TIMEOUT_DETIK  = 5;

    public function __construct(private GoogleDriveService $drive)
    {
    }

    /**
     * Dokumen di tabel `documents` dibandingkan dengan config/dokumen.php.
     * Dokumen dianggap terdaftar bila nama filenya (tanpa ekstensi) ada sebagai
     * kunci di config DAN menunjuk ke ID Drive yang sama. Hanya dokumen seperti
     * itu yang rujukannya di jawaban chatbot bisa dijadikan tautan.
     *
     * @return array{total: int, terdaftar_config: int, belum_terdaftar: list<string>, sinkron_terakhir: ?string}
     */
    public function basisPengetahuan(): array
    {
        $config = config('dokumen.drive', []);

        $belum = Document::orderBy('file_name')->get(['file_name', 'google_drive_id'])
            ->filter(fn ($d) => ($config[pathinfo($d->file_name, PATHINFO_FILENAME)] ?? null) !== $d->google_drive_id)
            ->map(fn ($d) => pathinfo($d->file_name, PATHINFO_FILENAME))
            ->values()
            ->all();

        return [
            'total'            => Document::count(),
            'terdaftar_config' => count($config),
            'belum_terdaftar'  => $belum,
            'sinkron_terakhir' => Cache::get(self::CACHE_SINKRON),
        ];
    }

    /**
     * Cek ringan koneksi n8n & Google Drive, di-cache 3 menit.
     * n8n dicek lewat endpoint /healthz, BUKAN webhook chat, supaya tidak
     * menjalankan workflow LLM dan memakan kuota.
     *
     * @return array{n8n: array{ok: bool, pesan: string}, drive: array{ok: bool, pesan: string}, dicek_pada: string}
     */
    public function kesehatanKoneksi(bool $segarkan = false): array
    {
        if ($segarkan) {
            Cache::forget(self::CACHE_KONEKSI);
        }

        return Cache::remember(self::CACHE_KONEKSI, self::DETIK_KONEKSI, fn () => [
            'n8n'        => $this->cekN8n(),
            'drive'      => $this->cekDrive(),
            'dicek_pada' => now()->toIso8601String(),
        ]);
    }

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

    /** @return array{ok: bool, pesan: string} */
    private function cekN8n(): array
    {
        $url = $this->urlHealthN8n();
        if (!$url) {
            return ['ok' => false, 'pesan' => 'N8N_WEBHOOK_URL belum diisi'];
        }

        try {
            $res = Http::timeout(self::TIMEOUT_DETIK)->acceptJson()->get($url);

            return $res->successful()
                ? ['ok' => true, 'pesan' => 'Server n8n aktif']
                : ['ok' => false, 'pesan' => 'HTTP ' . $res->status() . ' dari ' . $url];
        } catch (Throwable $e) {
            return ['ok' => false, 'pesan' => 'Tidak terjangkau: ' . $this->ringkas($e->getMessage())];
        }
    }

    /** @return array{ok: bool, pesan: string} */
    private function cekDrive(): array
    {
        try {
            $this->drive->ping(self::TIMEOUT_DETIK);

            return ['ok' => true, 'pesan' => 'Autentikasi & folder OK'];
        } catch (Throwable $e) {
            return ['ok' => false, 'pesan' => $this->ringkas($e->getMessage())];
        }
    }

    /** N8N_HEALTH_URL bila diisi; selain itu {skema}://{host}:{port}/healthz dari URL webhook. */
    private function urlHealthN8n(): ?string
    {
        if ($url = config('services.n8n.health_url')) {
            return $url;
        }

        $p = parse_url((string) config('services.n8n.webhook_url'));
        if (empty($p['scheme']) || empty($p['host'])) {
            return null;
        }

        return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . '/healthz';
    }

    private function ringkas(string $pesan): string
    {
        return mb_strimwidth(preg_replace('/\s+/', ' ', $pesan), 0, 160, '…');
    }
}
