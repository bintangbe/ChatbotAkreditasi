<?php

namespace App\Services\Chatbot;

use App\Services\DaftarDokumen;

/**
 * Putaran agen (pengganti node "AI Agent"): model meminta pencarian lewat tool
 * cari_dokumen, hasilnya dikirim balik, lalu model menyusun jawaban.
 */
class AgenAkreditasi
{
    public function __construct(
        private PengelolaLlm $pengelola,
        private PencarianDokumen $pencarian,
        private MemoriPercakapan $memori,
        private DaftarDokumen $daftar,
    ) {
    }

    /**
     * @param  string|null  $hanyaModel  satu model tanpa failover (uji perbandingan)
     * @return array{status: string, jawaban: ?string, penyedia: ?string, model: ?string, percobaan: list<array>,
     *               jumlah_panggilan: int, jumlah_pencarian: ?int, token_masuk: ?int, token_keluar: ?int,
     *               potongan_diambil: list<array>, galat: ?string}
     */
    public function jawab(string $pertanyaan, ?int $userId, string $sessionId, ?string $hanyaModel = null): array
    {
        $awal = array_merge(
            [['role' => 'system', 'content' => $this->pencarian->bacaFile(config('chatbot.file_prompt'))]],
            $this->memori->riwayat($userId, $sessionId),
            [['role' => 'user', 'content' => $pertanyaan]],
        );

        $tools = [$this->pencarian->definisiTool()];
        $maksPutaran = (int) config('chatbot.pencarian.maks_putaran', 5);

        $h = $this->pengelola->jalankan(function (callable $panggil) use ($awal, $tools, $maksPutaran) {
            // Setiap model mulai dari pesan awal yang sama
            $pesan = $awal;
            $putaran = 0;
            $jumlahCari = 0;
            $potongan = [];
            $kunciDokumen = [];

            while (true) {
                // Setelah batas putaran: definisi tool tetap dikirim (riwayat berisi pemanggilan tool),
                // tetapi tool_choice "none" memaksa model menjawab dari hasil yang sudah ada
                $r = $putaran < $maksPutaran
                    ? $panggil($pesan, $tools)
                    : $panggil($pesan, $tools, 'none');

                if (!$r['tool_calls'] || $putaran >= $maksPutaran) {
                    if (trim((string) $r['konten']) === '') {
                        throw new GagalLlm(GagalLlm::KOSONG, 'Model tidak memberi jawaban setelah batas pencarian');
                    }

                    return [
                        'jawaban'  => $r['konten'],
                        'pencarian' => $jumlahCari,
                        'potongan' => $potongan,
                        'kunci'    => $kunciDokumen,
                    ];
                }

                $putaran++;
                // Pesan assistant dikirim kembali APA ADANYA (termasuk thought signature)
                $pesan[] = $r['pesan'];

                foreach ($r['tool_calls'] as $tc) {
                    if ($tc['nama'] !== PencarianDokumen::NAMA_TOOL) {
                        $isi = json_encode(['galat' => 'Tool tidak dikenal. Gunakan ' . PencarianDokumen::NAMA_TOOL . '.']);
                    } else {
                        $hasil = $this->pencarian->cari((string) ($tc['argumen']['kata_kunci'] ?? ''));
                        $jumlahCari++;
                        $isi = $hasil['teks'];
                        $potongan = array_merge($potongan, $hasil['potongan']);
                        $kunciDokumen = array_merge($kunciDokumen, $hasil['kunci']);
                    }

                    $pesan[] = ['role' => 'tool', 'tool_call_id' => $tc['id'], 'content' => $isi];
                }
            }
        }, $hanyaModel);

        $jawaban = $h['berhasil'] ? $this->periksaTautan($h['hasil']['jawaban'], $h['hasil']['kunci']) : null;

        return [
            'status'           => $h['status'],
            'jawaban'          => $jawaban,
            'penyedia'         => $h['model']['penyedia'] ?? null,
            'model'            => $h['model']['nama'] ?? null,
            'percobaan'        => $h['percobaan'],
            'jumlah_panggilan' => $h['jumlah_panggilan'],
            'jumlah_pencarian' => $h['berhasil'] ? $h['hasil']['pencarian'] : null,
            'token_masuk'      => $h['token_masuk'],
            'token_keluar'     => $h['token_keluar'],
            'potongan_diambil' => $h['berhasil'] ? $h['hasil']['potongan'] : [],
            'galat'            => $h['galat'],
        ];
    }

    /**
     * Tautan dokumen di jawaban (penampil aplikasi /asisten-ai/dokumen/{kunci}, atau tautan
     * Google Drive lama) hanya boleh menunjuk ke dokumen terdaftar (DaftarDokumen) atau yang
     * muncul di hasil pencarian. Tautan yang sah selalu ditulis ulang menjadi alamat penampil
     * aplikasi: model kadang menambah host karangan di depan alamat relatif (mis.
     * "https://storage.googleapis.com/asisten-ai/dokumen/..."), dan tautan Drive lama juga
     * diarahkan ke aplikasi. Tautan lain diubah menjadi teks biasa: tautan Markdown tinggal
     * labelnya, URL polos dihapus.
     *
     * @param  list<string>  $kunciTambahan  kunci dokumen dari hasil pencarian
     */
    public function periksaTautan(string $jawaban, array $kunciTambahan = []): string
    {
        $boleh = array_flip(array_merge($this->daftar->kunci(), $kunciTambahan));

        // null = tidak sah; string = URL yang dipakai
        $periksa = function (string $url) use ($boleh): ?string {
            if (!preg_match('#/asisten-ai/dokumen/([A-Za-z0-9_-]+)#', $url, $m)
                && !preg_match('#(?:/d/|[?&]id=)([A-Za-z0-9_-]+)#', $url, $m)) {
                return null;
            }

            if (!isset($boleh[$m[1]])) {
                return null;
            }

            $halaman = preg_match('#[\#?&]page=(\d+)#', $url, $p) ? (int) $p[1] : null;

            return DaftarDokumen::urlLihat($m[1], $halaman);
        };

        $pola = '(?:(?:https?://)?(?:drive|docs)\.google\.com/[^\s)\]>]*|(?:https?://[^\s/)\]>]+)?/asisten-ai/dokumen/[^\s)\]>]*)';

        // 1) Tautan Markdown [label](url)
        $jawaban = preg_replace_callback('#\[([^\]]*)\]\((' . $pola . ')\)#i', function ($m) use ($periksa) {
            $url = $periksa($m[2]);

            return $url === null ? $m[1] : '[' . $m[1] . '](' . $url . ')';
        }, $jawaban);

        // 2) URL polos yang tersisa (yang ada di dalam tautan Markdown sudah diperiksa di langkah 1)
        return preg_replace_callback('#(?<!\]\()' . $pola . '#i', fn ($m) => $periksa($m[0]) ?? '', $jawaban);
    }
}
