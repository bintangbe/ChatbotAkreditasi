<?php

namespace App\Services;

use App\Models\ChatLog;
use App\Services\Chatbot\AgenAkreditasi;
use App\Services\Chatbot\MetadataDokumen;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Satu-satunya jalur tanya-jawab chatbot: dipakai halaman Tanya Asisten AI dan
 * modul Pengujian Chatbot. Setiap pertanyaan dicatat ke chat_logs
 * (durasi, status, rujukan terdeteksi, pesan error, model, token).
 * Jawaban dibuat AgenAkreditasi (Gemini, model cadangan, OpenRouter) dengan Pinecone.
 */
class ChatbotService
{
    /**
     * Daftar halaman setelah "Halaman:", mis. "9", "8, 9", "8 dan 9", "8-10", "8 s.d. 10".
     * Dibaca daftarHalaman().
     */
    private const POLA_HALAMAN = '(\d+(?:\s*(?:,|&|dan|[-–]|s\.?\s*d\.?)\s*\d+)*)';

    /** Rentang halaman yang lebih panjang dari ini hanya dicatat ujung-ujungnya. */
    private const MAKS_RENTANG = 30;

    public const PESAN_GAGAL = 'Maaf, sistem sedang mengalami gangguan. Silakan coba beberapa saat lagi.';

    public function __construct(private AgenAkreditasi $agen, private DaftarDokumen $daftar, private MetadataDokumen $metadata)
    {
    }

    /**
     * @return array{reply: string, sources: array, status: string, durasi_ms: int, rujukan: list<string>, log: ?ChatLog}
     *   reply   teks untuk ditampilkan (PESAN_GAGAL bila gagal)
     *   sources chip referensi bertautan (hanya dokumen terdaftar)
     *   rujukan rujukan yang terdeteksi (dokumen + pasal), sama dengan chat_logs.rujukan_terdeteksi
     */
    public function tanya(string $pertanyaan, ?int $userId, string $sessionId, string $sumber = ChatLog::SUMBER_CHAT, ?string $hanyaModel = null): array
    {
        $h = $this->jawabAgen($pertanyaan, $userId, $sessionId, $hanyaModel);

        $status  = $h['status'];
        $jawaban = $status === ChatLog::STATUS_SUCCESS ? $h['jawaban'] : null;
        $rujukan = $jawaban !== null ? $this->detectRujukan($jawaban) : [];

        return [
            'reply'     => $jawaban ?? self::PESAN_GAGAL,
            'sources'   => $jawaban !== null ? $this->extractSources($jawaban) : [],
            'status'    => $status,
            'durasi_ms' => $h['durasi_ms'],
            'rujukan'   => $rujukan,
            'log'       => $this->catatChat($userId, $sumber, $sessionId, $pertanyaan, $jawaban, $status, $h['durasi_ms'], $rujukan, $h['galat'], $h['rincian'] ?? []),
        ];
    }

    /**
     * Jalankan AgenAkreditasi dan ubah hasilnya ke bentuk yang dicatat di chat_logs.
     *
     * @return array{status: string, jawaban: ?string, durasi_ms: int, galat: ?string, rincian: array}
     */
    private function jawabAgen(string $pertanyaan, ?int $userId, string $sessionId, ?string $hanyaModel): array
    {
        // 60 detik untuk model + waktu pencarian; jangan sampai dihentikan PHP lebih dulu
        @set_time_limit((int) config('chatbot.batas_waktu.pertanyaan', 60) + 30);

        $mulai = microtime(true);

        try {
            $h = $this->agen->jawab($pertanyaan, $userId, $sessionId, $hanyaModel);
        } catch (Throwable $e) {
            // Mis. file prompt tidak terbaca: tetap dicatat sebagai error, pengguna melihat PESAN_GAGAL
            Log::error('Chatbot gagal: ' . $e->getMessage());

            return [
                'status'    => ChatLog::STATUS_ERROR,
                'jawaban'   => null,
                'durasi_ms' => $this->durasiSejak($mulai),
                'galat'     => get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 2000),
                'rincian'   => [],
            ];
        }

        $galat = $h['galat'];
        if ($h['status'] !== ChatLog::STATUS_SUCCESS && $h['percobaan']) {
            $galat .= ' | ' . implode(' | ', array_map(
                fn ($p) => "{$p['model']}: {$p['jenis']} {$p['pesan']}",
                $h['percobaan']
            ));
        }

        return [
            'status'    => $h['status'],
            'jawaban'   => $h['jawaban'],
            'durasi_ms' => $this->durasiSejak($mulai),
            'galat'     => $galat !== null ? mb_substr($galat, 0, 2000) : null,
            'rincian'   => [
                'penyedia'         => $h['penyedia'],
                'model'            => $h['model'],
                'jumlah_panggilan' => $h['jumlah_panggilan'],
                'jumlah_pencarian' => $h['jumlah_pencarian'],
                'token_masuk'      => $h['token_masuk'],
                'token_keluar'     => $h['token_keluar'],
                'percobaan'        => $h['percobaan'] ?: null,
                'potongan_diambil' => $h['potongan_diambil'] ?: null,
            ],
        ];
    }

    /** Versi prompt yang sedang dipakai, dicatat di chat_logs dan test_runs. */
    public function versiPrompt(): string
    {
        return (string) config('chatbot.versi_prompt');
    }

    private function durasiSejak(float $mulai): int
    {
        return (int) round((microtime(true) - $mulai) * 1000);
    }

    /**
     * Simpan satu baris chat_logs. Kegagalan menulis log tidak boleh
     * menggagalkan jawaban ke pengguna, jadi errornya hanya dicatat.
     */
    private function catatChat(
        ?int $userId,
        string $sumber,
        string $sessionId,
        string $pertanyaan,
        ?string $jawaban,
        string $status,
        int $durasiMs,
        array $rujukan,
        ?string $errorMessage,
        array $rincian = [],
    ): ?ChatLog {
        try {
            return ChatLog::create($rincian + [
                'user_id'            => $userId,
                'sumber'             => $sumber,
                'session_id'         => mb_substr($sessionId, 0, 150),
                'pertanyaan'         => $pertanyaan,
                'jawaban'            => $jawaban,
                'status'             => $status,
                'durasi_ms'          => $durasiMs,
                'jumlah_rujukan'     => count($rujukan),
                'rujukan_terdeteksi' => $rujukan ?: null,
                'versi_prompt'       => $this->versiPrompt(),
                'error_message'      => $errorMessage,
            ]);
        } catch (Throwable $e) {
            Log::error('Gagal menyimpan chat_logs: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Daftar rujukan unik yang dikutip di jawaban, untuk dicatat di chat_logs:
     *  - dokumen + halaman (contoh: "1_7_Standar_Pengelolaan_Pembelajaran hal. 9"),
     *    termasuk dokumen yang belum terdaftar (DaftarDokumen)
     *  - pasal/ayat (contoh: "Pasal 5 ayat (2)")
     *
     * @return list<string>
     */
    public function detectRujukan(string $text): array
    {
        $text = $this->tanpaPenekanan($text);
        $rujukan = [];

        // 1) Dokumen terdaftar (nama dicocokkan longgar, lihat cariRujukanTerdaftar)
        $terdaftar = $this->cariRujukanTerdaftar($text, $this->daftar->semua());
        foreach ($terdaftar as $r) {
            $rujukan[] = $r['doc'] . ' hal. ' . $r['page'];
        }

        // 2) Dokumen lain yang belum terdaftar: kosongkan dulu bagian yang sudah
        //    dikenali supaya tidak tercatat dua kali dengan nama terpotong
        foreach (array_reverse($terdaftar) as $r) {
            $text = substr_replace($text, str_repeat(' ', $r['panjang']), $r['offset'], $r['panjang']);
        }

        $dokumenPattern = '/\b([A-Za-z0-9]+(?:_[A-Za-z0-9]+)+)(?:\.pdf)?\s*\([^)]*?Halaman:?\s*' . self::POLA_HALAMAN . '[^)]*\)/u';
        if (preg_match_all($dokumenPattern, $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                foreach ($this->daftarHalaman($m[2]) as $hal) {
                    $rujukan[] = $m[1] . ' hal. ' . $hal;
                }
            }
        }

        $pasalPattern = '/\bPasal\s+\d+[A-Z]?(?:\s+ayat\s*\(?\d+\)?)?/iu';
        if (preg_match_all($pasalPattern, $text, $matches)) {
            foreach ($matches[0] as $pasal) {
                // Seragamkan penulisan: "pasal 5 ayat 2" -> "Pasal 5 ayat (2)"
                $pasal = preg_replace('/\s+/', ' ', trim($pasal));
                $pasal = preg_replace('/^pasal/i', 'Pasal', $pasal);
                $pasal = preg_replace('/ayat\s*\(?(\d+)\)?/i', 'ayat ($1)', $pasal);
                $rujukan[] = $pasal;
            }
        }

        return array_values(array_unique($rujukan));
    }

    /**
     * Cari rujukan dokumen di teks jawaban, misalnya:
     *   1_7_Standar_Pengelolaan_Pembelajaran (tahun standar 2020, Halaman: 9)
     * lalu ubah menjadi tautan penampil dokumen di aplikasi + gambar pratinjau.
     * Tautan HANYA dibuat dari DaftarDokumen, bukan dari teks AI.
     */
    public function extractSources(string $text): array
    {
        $daftar = $this->daftar->semua();
        $sources = [];

        foreach ($this->cariRujukanTerdaftar($this->tanpaPenekanan($text), $daftar) as ['doc' => $doc, 'page' => $page]) {
            if ($page < 1) {
                continue;
            }

            $key = $doc . '#' . $page;
            if (isset($sources[$key])) {
                continue; // hindari referensi dobel
            }

            $fileId = $daftar[$doc];

            // "1_7_Standar_Pengelolaan_Pembelajaran-" -> "Standar Pengelolaan Pembelajaran"
            $label = trim(str_replace('_', ' ', preg_replace('/^\d+(?:_\d+)*_/', '', $doc)), ' -');

            $sources[$key] = [
                'doc'      => $doc,
                'label'    => $label,
                'page'     => $page,
                'fileId'   => $fileId,
                // Klik: buka penampil dokumen di aplikasi (butuh login) pada halaman terkait
                'url'      => DaftarDokumen::urlLihat($fileId, $page),
                // Hover: gambar halaman (hasil tools/render_previews.py)
                'preview'  => asset("previews/{$doc}/p{$page}.jpg"),
                // Tidak ada cadangan dari luar: pratinjau dirender dari PDF di server
                'fallback' => '',
            ];
        }

        return array_values($sources);
    }

    /**
     * Buang tanda tebal/miring Markdown ("*") sebelum mencari rujukan. Sebagian model
     * menebalkan nama dokumen, mis. "**1.3 Standar Proses Pembelajaran** (…, Halaman: 9)",
     * sehingga "**" memisahkan nama dari kurung dan rujukan tidak dikenali.
     * Hanya untuk pencocokan; jawaban yang ditampilkan tidak diubah.
     */
    private function tanpaPenekanan(string $text): string
    {
        return str_replace('*', '', $text);
    }

    /**
     * Ubah teks daftar halaman ("8, 9", "8 dan 9", "8-10") menjadi nomor halaman unik.
     *
     * @return list<int>
     */
    private function daftarHalaman(string $teks): array
    {
        preg_match_all('/(\d+)|([-–]|s\.?\s*d\.?)/u', $teks, $bagian, PREG_SET_ORDER);

        $halaman = [];
        $rentang = false;
        foreach ($bagian as $b) {
            if (($b[1] ?? '') === '') {
                $rentang = true; // pemisah rentang: angka berikutnya adalah ujung rentang
                continue;
            }

            $n = (int) $b[1];
            $awal = end($halaman);
            if ($rentang && $awal !== false && $n > $awal && $n - $awal <= self::MAKS_RENTANG) {
                array_push($halaman, ...range($awal + 1, $n));
            } else {
                $halaman[] = $n;
            }
            $rentang = false;
        }

        return array_values(array_unique($halaman));
    }

    /**
     * Cari kutipan "<nama dokumen> (… Halaman: N …)" untuk setiap dokumen di
     * DaftarDokumen. Nama dicocokkan secara longgar: "_", spasi, dan "-"
     * dianggap setara, huruf besar/kecil diabaikan, dan "-" atau ")" di akhir
     * nama boleh ada atau tidak. Dengan begitu nama seperti
     * "5_2_Standar_Kemahasiswaan-" atau "… LAM Infokom (1)" tetap dikenali.
     * Judul resmi (metadata judul_dokumen, yang wajib dipakai model) juga dikenali.
     *
     * @return list<array{doc: string, page: int, offset: int, panjang: int}> urut sesuai posisi di teks
     */
    private function cariRujukanTerdaftar(string $text, array $daftar): array
    {
        $hasil = [];

        foreach (array_keys($daftar) as $doc) {
            $nama = $this->polaNama((string) $doc);
            if ($nama === null) {
                continue;
            }

            $pola = '/(?<![A-Za-z0-9])' . $nama . '\)?[-_\s]*(?:\.pdf)?\s*\([^)]*?Halaman:?\s*' . self::POLA_HALAMAN . '[^)]*\)/iu';

            if (preg_match_all($pola, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($matches as $m) {
                    // "Halaman: 8, 9" menjadi dua rujukan (hal. 8 dan hal. 9)
                    foreach ($this->daftarHalaman($m[1][0]) as $hal) {
                        $hasil[] = [
                            'doc'     => $doc,
                            'page'    => $hal,
                            'offset'  => $m[0][1],
                            'panjang' => strlen($m[0][0]),
                        ];
                    }
                }
            }
        }

        usort($hasil, fn ($a, $b) => $a['offset'] <=> $b['offset']);

        return $hasil;
    }

    /**
     * Pola regex semua nama yang mungkin ditulis model untuk satu dokumen: nama file, judul
     * resmi dari MetadataDokumen, dan untuk PerBAN-PT juga bentuk singkatnya
     * ("PerBAN-PT 39/2025", "Peraturan BAN-PT No. 39 Tahun 2025").
     */
    private function polaNama(string $doc): ?string
    {
        $pola = [];
        $judul = $this->metadata->dari($doc . '.pdf', '')['judul_dokumen'];
        // Model kadang menghilangkan kode di depan judul: "Standar Dosen Tendik" untuk "1.5 Standar Dosen Tendik"
        foreach ([$doc, $judul, preg_replace('/^\d\.\d\s+(?=Standar\s)/', '', $judul)] as $nama) {
            $bagian = preg_split('/[^A-Za-z0-9]+/', $nama, -1, PREG_SPLIT_NO_EMPTY);
            if ($bagian) {
                $pola[] = implode('[^A-Za-z0-9]+', array_map(fn ($b) => preg_quote($b, '/'), $bagian));
            }
        }

        if (preg_match('/perban-?pt\s+(\d+)\s+(\d{4})/i', $doc, $m)) {
            $pola[] = '(?:Peraturan\s+BAN|PerBAN)[-\s]*PT\s+(?:(?:No\.?|Nomor)\s*)?' . $m[1]
                . '(?:\s*\/\s*|\s+(?:Tahun\s+)?)' . $m[2] . '(?:\s+tentang\s[^()\n]{1,150}?)?';
        }

        return $pola ? '(?:' . implode('|', array_unique($pola)) . ')' : null;
    }
}
