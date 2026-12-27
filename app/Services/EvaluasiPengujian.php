<?php

namespace App\Services;

use App\Models\ChatRating;
use App\Models\TestResult;
use Illuminate\Support\Collection;

/**
 * Rumus metrik Pengujian Chatbot (dipakai halaman Pengujian & Status Sistem).
 *
 * Confusion matrix uji akurasi:
 *   Kelas positif = pertanyaan dalam cakupan & lintas dokumen (chatbot seharusnya menjawab)
 *     TP: jawaban dinilai benar (skor_akurasi = 1)      FN: dinilai salah (skor_akurasi = 0)
 *   Kelas negatif = pertanyaan luar cakupan (chatbot seharusnya menolak)
 *     TN: menolak dengan tepat (skor_spesifisitas = 1)  FP: tetap menjawab (skor_spesifisitas = 0)
 */
class EvaluasiPengujian
{
    /** Kategori skor rata-rata Likert 1–5 (panjang interval (5-1)/5 = 0,8). */
    public const KATEGORI_LIKERT = [
        [4.21, 'Sangat Baik'],
        [3.41, 'Baik'],
        [2.61, 'Cukup'],
        [1.81, 'Tidak Baik'],
        [1.00, 'Sangat Tidak Baik'],
    ];

    /**
     * Kategori Form UAT (buku TA subbab 2.2.22 & 2.2.23), interval 0,8:
     * 1,00–1,80 | 1,81–2,60 | 2,61–3,40 | 3,41–4,20 | 4,21–5,00.
     * Dicocokkan dengan nilai rata-rata yang SUDAH dibulatkan 2 desimal.
     */
    public const KATEGORI_UAT = [
        'validitas' => [
            [4.21, 'Sangat Valid'],
            [3.41, 'Valid'],
            [2.61, 'Netral'],
            [1.81, 'Tidak Valid'],
            [1.00, 'Sangat Tidak Valid'],
        ],
        'reliabilitas' => [
            [4.21, 'Sangat Konsisten'],
            [3.41, 'Konsisten'],
            [2.61, 'Netral'],
            [1.81, 'Tidak Konsisten'],
            [1.00, 'Sangat Tidak Konsisten'],
        ],
    ];

    /**
     * Rekap hasil Form UAT (config/hasil_uat.php) untuk satu bagian.
     *   rata-rata butir       = jumlah skor semua responden pada butir itu / jumlah responden
     *   rata-rata responden   = jumlah skor responden itu di semua butir / jumlah butir
     *   rata-rata keseluruhan = jumlah semua skor / jumlah penilaian
     * Semua rata-rata dibulatkan 2 desimal; kategori ditentukan dari nilai yang sudah dibulatkan.
     *
     * @param 'validitas'|'reliabilitas' $bagian
     * @param array|null $data isi config hasil_uat (null = ambil dari config)
     */
    public static function uat(string $bagian, ?array $data = null): array
    {
        if (!isset(self::KATEGORI_UAT[$bagian])) {
            throw new \InvalidArgumentException("Bagian UAT tidak dikenal: {$bagian}");
        }

        $data ??= config('hasil_uat');
        $responden = array_values($data['responden'] ?? []);
        $butirData = array_values($data['butir'] ?? []);

        $semua = [];
        $perResponden = array_fill(0, count($responden), []);
        $butir = [];

        foreach ($butirData as $b) {
            $skor = array_map('intval', array_values($b[$bagian]));
            foreach ($skor as $i => $s) {
                $perResponden[$i][] = $s;
                $semua[] = $s;
            }
            $rata = self::rataUat($skor);
            $butir[] = [
                'no'       => $b['no'],
                'topik'    => $b['topik'],
                'skor'     => $skor,
                'jumlah'   => array_sum($skor),
                'rata'     => $rata,
                'kategori' => self::kategoriUat($bagian, $rata),
            ];
        }

        $rekapResponden = [];
        foreach ($responden as $i => $r) {
            $rata = self::rataUat($perResponden[$i] ?? []);
            $rekapResponden[] = $r + [
                'jumlah'   => array_sum($perResponden[$i] ?? []),
                'n'        => count($perResponden[$i] ?? []),
                'rata'     => $rata,
                'kategori' => self::kategoriUat($bagian, $rata),
            ];
        }

        $sebaran = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        foreach ($semua as $s) {
            if (isset($sebaran[$s])) {
                $sebaran[$s]++;
            }
        }

        $jumlahKategori = [];
        foreach (self::KATEGORI_UAT[$bagian] as [, $label]) {
            $jumlahKategori[$label] = 0;
        }
        foreach ($butir as $b) {
            if ($b['kategori'] !== null) {
                $jumlahKategori[$b['kategori']]++;
            }
        }

        $rataAll = self::rataUat($semua);

        return [
            'bagian'          => $bagian,
            'sumber'          => $data['sumber'] ?? null,
            'jumlah_responden' => count($responden),
            'jumlah_butir'    => count($butir),
            'butir'           => $butir,
            'responden'       => $rekapResponden,
            'keseluruhan'     => [
                'jumlah'   => array_sum($semua),
                'n'        => count($semua),
                'rata'     => $rataAll,
                'kategori' => self::kategoriUat($bagian, $rataAll),
            ],
            'sebaran'         => $sebaran,
            'jumlah_kategori' => $jumlahKategori,
        ];
    }

    /** Kategori validitas/reliabilitas Form UAT dari rata-rata (dibulatkan 2 desimal). */
    public static function kategoriUat(string $bagian, ?float $rata): ?string
    {
        if ($rata === null) {
            return null;
        }
        $rata = round($rata, 2);
        foreach (self::KATEGORI_UAT[$bagian] as [$batas, $label]) {
            if ($rata >= $batas) {
                return $label;
            }
        }

        return self::KATEGORI_UAT[$bagian][array_key_last(self::KATEGORI_UAT[$bagian])][1];
    }

    /** Format angka UAT: 2 desimal dengan koma (4,26). */
    public static function angkaUat(?float $v): string
    {
        return $v === null ? '–' : number_format($v, 2, ',', '.');
    }

    private static function rataUat(array $skor): ?float
    {
        return $skor ? round(array_sum($skor) / count($skor), 2) : null;
    }

    /**
     * @param Collection<int, TestResult> $results (relasi question sudah dimuat)
     * @return array{total: int, dinilai: int, tp: int, tn: int, fp: int, fn: int,
     *               akurasi: ?float, presisi: ?float, recall: ?float, spesifisitas: ?float, f1: ?float,
     *               ketepatan_rujukan: ?float, rujukan_dinilai: int, per_kategori: array}
     *   Semua persentase 0–100, null bila penyebutnya 0.
     */
    public static function akurasi(Collection $results): array
    {
        $dinilai = $results->filter(fn (TestResult $r) => $r->sudahDinilai());
        $positif = $dinilai->reject(fn (TestResult $r) => $r->question?->isNegatif());
        $negatif = $dinilai->filter(fn (TestResult $r) => $r->question?->isNegatif());

        // Kasus positif yang salah: FP bila jawabannya memuat informasi keliru / tidak ada di dokumen
        // (skor_spesifisitas = 0, "Semua isi ada di dokumen? Tidak"), selain itu FN (melewatkan poin inti).
        $salahPositif = $positif->where('skor_akurasi', 0);
        $fpPositif = $salahPositif->whereStrict('skor_spesifisitas', 0)->count(); // strict: null = belum ditandai, bukan FP

        $tp = $positif->where('skor_akurasi', 1)->count();
        $fn = $salahPositif->count() - $fpPositif;
        $tn = $negatif->where('skor_spesifisitas', 1)->count();
        $fpNegatif = $negatif->where('skor_spesifisitas', 0)->count();
        $fp = $fpNegatif + $fpPositif;

        $presisi = self::rasio($tp, $tp + $fp);
        $recall  = self::rasio($tp, $tp + $fn);
        $f1 = ($presisi !== null && $recall !== null && ($presisi + $recall) > 0)
            ? round(2 * $presisi * $recall / ($presisi + $recall), 1)
            : null;

        // Versi desimal seperti di buku (subbab 5.3.5): P dan R dibulatkan 2 angka,
        // lalu F1 dihitung dari P dan R yang sudah dibulatkan itu.
        $presisiDesimal = ($tp + $fp) > 0 ? round($tp / ($tp + $fp), 2) : null;
        $recallDesimal  = ($tp + $fn) > 0 ? round($tp / ($tp + $fn), 2) : null;
        $f1Desimal = ($presisiDesimal !== null && $recallDesimal !== null && ($presisiDesimal + $recallDesimal) > 0)
            ? round(2 * $presisiDesimal * $recallDesimal / ($presisiDesimal + $recallDesimal), 2)
            : null;

        $rujukan = $positif->whereNotNull('skor_ketepatan_rujukan');

        $perKategori = [];
        foreach ($dinilai->groupBy(fn (TestResult $r) => $r->question?->kategori) as $kategori => $grup) {
            $benar = $grup->filter(fn (TestResult $r) => $r->question?->isNegatif()
                ? $r->skor_spesifisitas === 1
                : $r->skor_akurasi === 1)->count();
            $perKategori[$kategori] = ['benar' => $benar, 'total' => $grup->count(), 'persen' => self::rasio($benar, $grup->count())];
        }

        return [
            'total'             => $results->count(),
            'jumlah_negatif'    => $results->filter(fn (TestResult $r) => $r->question?->isNegatif())->count(), // pertanyaan luar cakupan di run ini
            'dinilai'           => $dinilai->count(),
            'tp'                => $tp,
            'tn'                => $tn,
            'fp'                => $fp,
            'fn'                => $fn,
            'akurasi'           => self::rasio($tp + $tn, $tp + $tn + $fp + $fn),
            'presisi'           => $presisi,
            'recall'            => $recall,
            'spesifisitas'      => self::rasio($tn, $tn + $fpNegatif),
            'spesifisitas_desimal' => ($tn + $fpNegatif) > 0 ? round($tn / ($tn + $fpNegatif), 2) : null,
            'f1'                => $f1,
            'akurasi_desimal'   => ($tp + $tn + $fp + $fn) > 0 ? round(($tp + $tn) / ($tp + $tn + $fp + $fn), 2) : null,
            'presisi_desimal'   => $presisiDesimal,
            'recall_desimal'    => $recallDesimal,
            'f1_desimal'        => $f1Desimal,
            'ketepatan_rujukan' => self::rasio($rujukan->where('skor_ketepatan_rujukan', 1)->count(), $rujukan->count()),
            'ketepatan_rujukan_desimal' => $rujukan->count() > 0 ? round($rujukan->where('skor_ketepatan_rujukan', 1)->count() / $rujukan->count(), 2) : null,
            'rujukan_dinilai'   => $rujukan->count(),
            'per_kategori'      => $perKategori,
        ];
    }

    /**
     * Konsistensi dokumen rujukan antar-ulangan (analisis konsistensi jawaban).
     * Hanya ulangan yang berhasil dijawab yang dihitung: ulangan error/timeout tidak punya
     * jawaban, jadi himpunan kosongnya bukan bukti konsisten. Butuh minimal 2 jawaban.
     *   konsistensi  = % ulangan yang himpunan dokumennya sama dengan himpunan yang paling sering muncul
     *   rata_jaccard = rata-rata |A∩B| / |A∪B| untuk setiap pasangan ulangan (dua himpunan kosong = 100%)
     *   frekuensi    = berapa kali tiap dokumen muncul dari n ulangan
     *
     * @param Collection<int, TestResult> $results
     */
    public static function reliabilitas(Collection $results): array
    {
        $berhasil = $results->where('status', 'success')->values();
        $n = $berhasil->count();
        $cukup = $n >= 2;
        $sets = $berhasil->map(fn (TestResult $r) => $r->dokumenRujukan());

        $hitungSet = $sets->countBy(fn ($s) => implode('|', $s))->sortDesc();
        $modalKey  = $hitungSet->keys()->first();
        $modal     = $modalKey === null || $modalKey === '' ? [] : explode('|', $modalKey);

        $jaccard = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $a = $sets[$i];
                $b = $sets[$j];
                $gabung = count(array_unique(array_merge($a, $b)));
                $jaccard[] = $gabung === 0 ? 1.0 : count(array_intersect($a, $b)) / $gabung;
            }
        }

        $frekuensi = $sets->flatten()->countBy()->sortDesc()->all();

        return [
            'n'             => $results->count(),
            'sukses'        => $n,
            'konsistensi'   => $cukup ? self::rasio($hitungSet->first() ?? 0, $n) : null,
            'konsistensi_desimal' => $cukup ? round(($hitungSet->first() ?? 0) / $n, 2) : null,
            'set_modal'     => $modal,
            'rata_jaccard'  => $jaccard ? round(array_sum($jaccard) / count($jaccard) * 100, 1) : null,
            'rata_jaccard_desimal' => $jaccard ? round(array_sum($jaccard) / count($jaccard), 2) : null,
            'frekuensi'     => $frekuensi,
            // Sejajar dengan $results; null = ulangan gagal, tidak ikut dibandingkan
            'sama_modal'    => $results->values()->map(fn (TestResult $r) => $r->status === 'success'
                ? implode('|', $r->dokumenRujukan()) === $modalKey
                : null)->all(),
            'rata_durasi'   => $n ? round($berhasil->avg('durasi_ms') / 1000, 1) : null,
        ];
    }

    /**
     * Rekap rating Likert per kriteria.
     *
     * @return array{n: int, kriteria: array<string, array{label: string, n: int, rata: ?float, sd: ?float, persen: ?float, kategori: ?string, sebaran: array<int,int>}>, keseluruhan: array}
     */
    public static function likert(Collection $ratings): array
    {
        $hasil = [];

        foreach (ChatRating::KRITERIA as $kolom => $label) {
            $nilai = $ratings->pluck($kolom)->map(fn ($v) => (int) $v)->filter(fn ($v) => $v >= 1 && $v <= 5)->values();
            $hasil[$kolom] = ['label' => $label] + self::statLikert($nilai->all());
        }

        // Keseluruhan = rata-rata dari semua butir (semua kriteria digabung)
        $semua = collect(array_keys(ChatRating::KRITERIA))
            ->flatMap(fn ($k) => $ratings->pluck($k))
            ->map(fn ($v) => (int) $v)->filter(fn ($v) => $v >= 1 && $v <= 5)->values()->all();

        return [
            'n'           => $ratings->count(),
            'kriteria'    => $hasil,
            'keseluruhan' => ['label' => 'Rata-rata keseluruhan'] + self::statLikert($semua),
        ];
    }

    public static function kategoriLikert(?float $rata): ?string
    {
        if ($rata === null) {
            return null;
        }
        foreach (self::KATEGORI_LIKERT as [$batas, $label]) {
            if ($rata >= $batas) {
                return $label;
            }
        }

        return self::KATEGORI_LIKERT[array_key_last(self::KATEGORI_LIKERT)][1];
    }

    /**
     * Saran otomatis ketepatan rujukan: 1 bila semua dokumen yang diharapkan
     * muncul di rujukan aktual, 0 bila ada yang tidak, null bila tidak ada harapan.
     * Hanya petunjuk untuk penilai, tidak pernah disimpan otomatis.
     */
    public static function saranRujukan(TestResult $r): ?int
    {
        $harapan = $r->question?->daftarRujukanDiharapkan() ?? [];
        if (!$harapan) {
            return null;
        }

        $aktual = array_map([self::class, 'normal'], $r->dokumenRujukan());
        foreach ($harapan as $h) {
            if (!in_array(self::normal($h), $aktual, true)) {
                return 0;
            }
        }

        return 1;
    }

    /** Saran otomatis untuk pertanyaan luar cakupan: 1 bila jawaban terdengar menolak. */
    public static function saranPenolakan(TestResult $r): ?int
    {
        if ($r->jawaban_aktual === null) {
            return null;
        }

        return preg_match(
            '/(tidak (ditemukan|tersedia|terdapat|ada informasi|dapat (menemukan|menjawab))|di ?luar (cakupan|konteks|lingkup|topik)|hanya dapat membantu|bukan (bagian|cakupan)|tidak (memiliki|punya) informasi)/iu',
            $r->jawaban_aktual
        ) ? 1 : 0;
    }

    private static function statLikert(array $nilai): array
    {
        $n = count($nilai);
        $rata = $n ? array_sum($nilai) / $n : null;
        // Simpangan baku sampel (n-1)
        $sd = $n > 1 ? sqrt(array_sum(array_map(fn ($v) => ($v - $rata) ** 2, $nilai)) / ($n - 1)) : null;

        $sebaran = array_fill(1, 5, 0);
        foreach ($nilai as $v) {
            $sebaran[$v]++;
        }

        return [
            'n'        => $n,
            'rata'     => $rata === null ? null : round($rata, 2),
            'sd'       => $sd === null ? null : round($sd, 2),
            'persen'   => $rata === null ? null : round($rata / 5 * 100, 1),
            'kategori' => self::kategoriLikert($rata === null ? null : round($rata, 2)),
            'sebaran'  => $sebaran,
        ];
    }

    private static function rasio(int|float $pembilang, int|float $penyebut): ?float
    {
        return $penyebut > 0 ? round($pembilang / $penyebut * 100, 1) : null;
    }

    private static function normal(string $s): string
    {
        return strtolower(preg_replace('/[^A-Za-z0-9]+/', '', $s));
    }
}
