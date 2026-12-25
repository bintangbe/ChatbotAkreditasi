<?php

namespace App\Services\Chatbot;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Urutan model dan failover (pengganti opsi fallback model pada node "AI Agent").
 *
 * Setiap model menjalankan putaran agen dari pertanyaan awal. Kalau model gagal
 * di tengah putaran, model berikutnya mulai dari awal juga: riwayat tool antarmodel
 * tidak dicampur (thought signature Gemini hanya sah untuk model yang membuatnya).
 * Saat pengguna chat tidak ada jeda menunggu kuota: langsung pindah model.
 */
class PengelolaLlm
{
    public function __construct(private KlienLlm $llm)
    {
    }

    /**
     * @param  callable(callable $panggil, array $model): mixed  $putaran
     *         Dijalankan sekali per model. $panggil(array $pesan, array $tools = [], ?string $pilihanTool = null)
     *         memanggil model ini dengan sisa waktu yang benar dan mencatat token.
     * @param  string|null  $hanyaModel  nama model untuk uji perbandingan: TANPA failover
     * @return array{berhasil: bool, status: string, hasil: mixed, model: ?array, percobaan: list<array>,
     *               jumlah_panggilan: int, token_masuk: ?int, token_keluar: ?int, galat: ?string}
     */
    public function jalankan(callable $putaran, ?string $hanyaModel = null): array
    {
        $mulai = microtime(true);
        $batas = (float) config('chatbot.batas_waktu.pertanyaan', 60);

        $daftar = $hanyaModel !== null
            ? [$this->llm->modelDariNama($hanyaModel)]
            : array_map(fn ($slot) => $this->llm->modelDariSlot($slot), config('chatbot.urutan', []));

        $stat = ['jumlah_panggilan' => 0, 'token_masuk' => 0, 'token_keluar' => 0, 'token_lengkap' => true, 'ada_token' => false];
        $percobaan = [];
        $habisWaktu = false;

        foreach ($daftar as $model) {
            if (!$this->llm->siap($model)) {
                continue; // tanpa kunci API atau tanpa nama model: dilewati
            }

            $sisa = $batas - (microtime(true) - $mulai);
            if ($sisa <= 0) {
                $habisWaktu = true;
                break;
            }

            $panggil = function (array $pesan, array $tools = [], ?string $pilihanTool = null) use ($model, $mulai, $batas, &$stat) {
                $stat['jumlah_panggilan']++;

                $r = $this->llm->panggil($model, $pesan, $tools, $batas - (microtime(true) - $mulai), $pilihanTool);

                // Token dijumlah dari semua panggilan yang dibalas, termasuk milik model yang
                // kemudian gagal, karena kuotanya tetap terpakai. null bila usage tidak ada.
                $stat['ada_token'] = true;
                if ($r['token_masuk'] === null || $r['token_keluar'] === null) {
                    $stat['token_lengkap'] = false;
                }
                $stat['token_masuk'] += (int) $r['token_masuk'];
                $stat['token_keluar'] += (int) $r['token_keluar'];

                return $r;
            };

            try {
                $hasil = $putaran($panggil, $model);

                return $this->ringkasan(true, 'success', $hasil, $model, $percobaan, $stat, null);
            } catch (GagalLlm $e) {
                $percobaan[] = $this->catatGagal($model, $e, $mulai);
            } catch (Throwable $e) {
                // Gangguan di luar model (mis. Pinecone atau embedding): pindah model tidak menolong
                $percobaan[] = [
                    'model'    => $model['nama'],
                    'penyedia' => $model['penyedia'],
                    'jenis'    => 'layanan',
                    'status'   => null,
                    'pesan'    => GagalLlm::ringkas(get_class($e) . ': ' . $e->getMessage()),
                    'detik'    => round(microtime(true) - $mulai, 1),
                ];
                Log::error('Chatbot: layanan pendukung gagal: ' . $e->getMessage());

                return $this->ringkasan(false, 'error', null, null, $percobaan, $stat, end($percobaan)['pesan']);
            }

            if ((microtime(true) - $mulai) >= $batas) {
                $habisWaktu = true;
                break;
            }
        }

        if (!$percobaan && !$habisWaktu) {
            return $this->ringkasan(false, 'error', null, null, [], $stat, 'Tidak ada model yang siap (nama model atau kunci API kosong).');
        }

        // timeout bila batas 60 detik habis atau semua kegagalan berupa timeout
        $semuaTimeout = $percobaan && collect($percobaan)->every(fn ($p) => $p['jenis'] === GagalLlm::TIMEOUT);
        $status = $habisWaktu || $semuaTimeout ? 'timeout' : 'error';

        $galat = $habisWaktu
            ? 'Batas waktu ' . (int) $batas . ' detik per pertanyaan habis'
            : 'Semua model gagal';

        return $this->ringkasan(false, $status, null, null, $percobaan, $stat, $galat);
    }

    private function catatGagal(array $model, GagalLlm $e, float $mulai): array
    {
        $catatan = [
            'model'    => $model['nama'],
            'penyedia' => $model['penyedia'],
            'jenis'    => $e->jenis,
            'status'   => $e->statusHttp,
            'pesan'    => GagalLlm::ringkas($e->getMessage()),
            'detik'    => round(microtime(true) - $mulai, 1),
        ];

        // 400/401/403 biasanya salah kunci atau nama model: dibuat mencolok di log
        if ($e->jenis === GagalLlm::KONFIGURASI) {
            Log::error("Chatbot: model {$model['nama']} gagal karena konfigurasi: " . $catatan['pesan']);
        } else {
            Log::warning("Chatbot: model {$model['nama']} gagal ({$e->jenis}), pindah ke model berikutnya: " . $catatan['pesan']);
        }

        return $catatan;
    }

    private function ringkasan(bool $berhasil, string $status, mixed $hasil, ?array $model, array $percobaan, array $stat, ?string $galat): array
    {
        $adaToken = $stat['ada_token'] && $stat['token_lengkap'];

        return [
            'berhasil'         => $berhasil,
            'status'           => $status,
            'hasil'            => $hasil,
            'model'            => $model,
            'percobaan'        => $percobaan,
            'jumlah_panggilan' => $stat['jumlah_panggilan'],
            'token_masuk'      => $adaToken ? $stat['token_masuk'] : null,
            'token_keluar'     => $adaToken ? $stat['token_keluar'] : null,
            'galat'            => $galat,
        ];
    }
}
