<?php

namespace App\Console\Commands;

use App\Services\Chatbot\GagalLlm;
use App\Services\Chatbot\KlienEmbedding;
use App\Services\Chatbot\KlienLlm;
use App\Services\Chatbot\KlienPinecone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cek semua layanan chatbot sebelum dipakai: kunci API, index Pinecone,
 * embedding, dan satu putaran tool lengkap per model. Isi kunci tidak pernah ditampilkan.
 */
class ChatbotCek extends Command
{
    protected $signature = 'chatbot:cek
        {--openrouter= : Model OpenRouter tambahan yang ikut dicoba, dipisah koma}
        {--lewati-llm : Jangan memanggil model (hemat kuota)}
        {--hanya-kandidat : Hanya coba model dari --openrouter, lewati slot di .env}';

    protected $description = 'Cek kunci API, Pinecone, embedding, dan putaran tool setiap model';

    // Hasil tool palsu: kalau kode ini muncul di jawaban, berarti hasil tool benar-benar dibaca model
    private const KODE_UJI = 'MERAH-42';

    public function handle(KlienLlm $llm, KlienEmbedding $embedding, KlienPinecone $pinecone): int
    {
        $this->cekKunci();
        $dimensi = $this->cekPinecone($pinecone);
        $this->cekEmbedding($embedding, $dimensi);

        if (!$this->option('lewati-llm')) {
            $this->cekModel($llm);
        }

        $this->kandidatOpenRouter();

        return self::SUCCESS;
    }

    private function cekKunci(): void
    {
        $this->info('1. Kunci dan konfigurasi');

        $status = fn ($v) => trim((string) $v) !== '' ? 'terisi' : 'KOSONG';

        $this->table(['Kunci', 'Status'], [
            ['GEMINI_API_KEY', $status(config('chatbot.penyedia.gemini.kunci'))],
            ['OPENROUTER_API_KEY', $status(config('chatbot.penyedia.openrouter.kunci'))],
            ['PINECONE_HOST', $status(config('chatbot.pinecone.host'))],
            ['PINECONE_API_KEY', $status(config('chatbot.pinecone.kunci'))],
        ]);

        $baris = [];
        foreach (config('chatbot.urutan') as $slot) {
            $m = config("chatbot.model.{$slot}");
            $baris[] = [$slot, $m['penyedia'], $m['nama'] ?: '(kosong, dilewati)'];
        }
        $baris[] = ['embedding', 'gemini', config('chatbot.embedding.model')];
        $this->table(['Slot', 'Penyedia', 'Model'], $baris);

        $this->line('Namespace Pinecone: ' . config('chatbot.pinecone.namespace')
            . ' | suhu: ' . (config('chatbot.suhu') === null ? 'tidak dikirim (bawaan model)' : config('chatbot.suhu')));
        $this->newLine();
    }

    private function cekPinecone(KlienPinecone $pinecone): ?int
    {
        $this->info('2. Pinecone');

        try {
            $stat = $pinecone->statistik();
        } catch (Throwable $e) {
            $this->error('   Gagal: ' . $e->getMessage());
            $this->newLine();

            return null;
        }

        $metrik = $stat['metric'];
        if ($metrik === null) {
            try {
                $metrik = $pinecone->metrik();
            } catch (Throwable $e) {
                $metrik = 'tidak terbaca (' . GagalLlm::ringkas($e->getMessage(), 120) . ')';
            }
        }

        $this->line("   Dimensi: {$stat['dimension']} | metrik: " . ($metrik ?? 'tidak terbaca') . " | total vektor: {$stat['totalVectorCount']}");

        $baris = [];
        foreach ($stat['namespaces'] as $nama => $jumlah) {
            $baris[] = [$nama === '' ? '(bawaan, versi n8n)' : $nama, $jumlah];
        }
        if (!array_key_exists($pinecone->namespace(), $stat['namespaces'])) {
            $baris[] = [$pinecone->namespace() . ' (belum ada, dibuat saat dokumen pertama dimuat)', 0];
        }
        $this->table(['Namespace', 'Jumlah vektor'], $baris);
        $this->newLine();

        return $stat['dimension'] ?: null;
    }

    private function cekEmbedding(KlienEmbedding $embedding, ?int $dimensi): void
    {
        $this->info('3. Embedding');

        if (!$dimensi) {
            $this->warn('   Dilewati: dimensi index tidak diketahui.');
            $this->newLine();

            return;
        }

        try {
            $mulai = microtime(true);
            $v = $embedding->sematkanPertanyaan('standar sarana prasarana pembelajaran', $dimensi);
            $ms = (int) round((microtime(true) - $mulai) * 1000);
            $norma = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v)));

            $this->line(sprintf('   OK: %d dimensi (sama dengan index), norma %.4f, %d ms', count($v), $norma, $ms));
        } catch (Throwable $e) {
            $this->error('   Gagal: ' . $e->getMessage());
        }

        $this->newLine();
    }

    private function cekModel(KlienLlm $llm): void
    {
        $this->info('4. Putaran tool per model (minta tool -> terima hasil -> jawab)');

        $models = $this->option('hanya-kandidat') ? [] : array_map(fn ($slot) => $llm->modelDariSlot($slot), config('chatbot.urutan'));
        foreach (array_filter(array_map('trim', explode(',', (string) $this->option('openrouter')))) as $nama) {
            $models[] = ['slot' => 'kandidat', 'penyedia' => 'openrouter', 'nama' => $nama];
        }

        $baris = [];
        foreach ($models as $m) {
            if (!$llm->siap($m)) {
                $baris[] = [$m['slot'], $m['nama'] ?? '-', 'dilewati (nama model atau kunci kosong)', '', '', '', ''];

                continue;
            }

            $baris[] = $this->satuPutaran($llm, $m);
        }

        $this->table(['Slot', 'Model', 'Hasil', 'Kata kunci tool', 'Field tambahan', 'Token (masuk/keluar)', 'Waktu'], $baris);
        $this->line('   "Field tambahan" = field di pesan assistant selain role/content/tool_calls (mis. extra_content berisi thought signature).');
        $this->newLine();
    }

    private function satuPutaran(KlienLlm $llm, array $m): array
    {
        $tools = [[
            'type'     => 'function',
            'function' => [
                'name'        => 'cari_dokumen',
                'description' => 'Mencari isi dokumen uji. Wajib dipanggil sebelum menjawab.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => ['kata_kunci' => ['type' => 'string', 'description' => 'Kata kunci pencarian']],
                    'required'   => ['kata_kunci'],
                ],
            ],
        ]];

        $pesan = [
            ['role' => 'system', 'content' => 'Kamu asisten uji. Selalu panggil tool cari_dokumen sebelum menjawab, lalu jawab singkat berdasarkan hasilnya.'],
            ['role' => 'user', 'content' => 'Apa kode uji yang tertulis di dokumen contoh?'],
        ];

        $mulai = microtime(true);
        $masuk = 0;
        $keluar = 0;
        $tokenLengkap = true;

        try {
            $r1 = $llm->panggil($m, $pesan, $tools);
            $this->tambahToken($r1, $masuk, $keluar, $tokenLengkap);

            if (!$r1['tool_calls']) {
                return [$m['slot'], $m['nama'], 'GAGAL: model tidak meminta tool', '-', $this->fieldTambahan($r1), $this->teksToken($masuk, $keluar, $tokenLengkap), $this->detik($mulai)];
            }

            $tc = $r1['tool_calls'][0];

            // Pesan assistant dikirim kembali apa adanya (objek mentah)
            $pesan[] = $r1['pesan'];
            $pesan[] = ['role' => 'tool', 'tool_call_id' => $tc['id'], 'content' => 'Hasil pencarian: kode uji dokumen contoh adalah ' . self::KODE_UJI . '.'];

            $r2 = $llm->panggil($m, $pesan, $tools);
            $this->tambahToken($r2, $masuk, $keluar, $tokenLengkap);

            $hasil = str_contains((string) $r2['konten'], self::KODE_UJI)
                ? 'OK'
                : ($r2['tool_calls'] ? 'GAGAL: meminta tool lagi' : 'GAGAL: jawaban tanpa hasil tool');

            $dilaporkan = $r2['model_dilaporkan'] && $r2['model_dilaporkan'] !== $m['nama'] ? ' (server: ' . $r2['model_dilaporkan'] . ')' : '';

            return [$m['slot'], $m['nama'] . $dilaporkan, $hasil, (string) ($tc['argumen']['kata_kunci'] ?? '-'), $this->fieldTambahan($r1), $this->teksToken($masuk, $keluar, $tokenLengkap), $this->detik($mulai)];
        } catch (GagalLlm $e) {
            return [$m['slot'], $m['nama'], 'GAGAL (' . $e->jenis . '): ' . GagalLlm::ringkas($e->getMessage(), 140), '-', '-', $this->teksToken($masuk, $keluar, $tokenLengkap), $this->detik($mulai)];
        }
    }

    private function tambahToken(array $r, int &$masuk, int &$keluar, bool &$lengkap): void
    {
        if ($r['token_masuk'] === null || $r['token_keluar'] === null) {
            $lengkap = false;
        }
        $masuk += (int) $r['token_masuk'];
        $keluar += (int) $r['token_keluar'];
    }

    private function teksToken(int $masuk, int $keluar, bool $lengkap): string
    {
        return "{$masuk}/{$keluar}" . ($lengkap ? '' : ' (usage tidak lengkap)');
    }

    private function fieldTambahan(array $r): string
    {
        $lain = array_values(array_diff(array_keys(get_object_vars($r['pesan'])), ['role', 'content', 'tool_calls', 'refusal']));

        // Gemini 3 bisa menaruh thought signature di dalam tiap tool_calls[]
        foreach ($r['pesan']->tool_calls ?? [] as $tc) {
            foreach (array_diff(array_keys(get_object_vars($tc)), ['id', 'type', 'function', 'index']) as $f) {
                $lain[] = 'tool_calls[].' . $f;
            }
        }

        return $lain ? implode(', ', array_unique($lain)) : '-';
    }

    private function detik(float $mulai): string
    {
        return number_format(microtime(true) - $mulai, 1, ',', '') . ' s';
    }

    /**
     * Model OpenRouter yang memenuhi syarat: ID berakhiran ":free", mendukung tools,
     * bukan buatan Google, konteks minimal 64 ribu token. Endpoint daftar model publik.
     */
    private function kandidatOpenRouter(): void
    {
        $this->info('5. Kandidat model OpenRouter (:free, tools, bukan Google, konteks >= 64K)');

        try {
            $res = Http::acceptJson()->timeout(20)->get('https://openrouter.ai/api/v1/models');
        } catch (Throwable $e) {
            $this->error('   Gagal mengambil daftar: ' . GagalLlm::ringkas($e->getMessage()));

            return;
        }

        if ($res->failed()) {
            $this->error('   Gagal mengambil daftar: HTTP ' . $res->status());

            return;
        }

        $semua = $res->json('data') ?? [];
        $lolos = array_values(array_filter($semua, fn ($m) => str_ends_with((string) ($m['id'] ?? ''), ':free')
            && in_array('tools', $m['supported_parameters'] ?? [], true)
            && !str_starts_with((string) $m['id'], 'google/')
            && (int) ($m['context_length'] ?? 0) >= 64000));

        usort($lolos, fn ($a, $b) => (int) $b['context_length'] <=> (int) $a['context_length']);

        $this->line('   ' . count($semua) . ' model terdaftar, ' . count($lolos) . ' memenuhi syarat.');
        $this->table(['ID', 'Konteks', 'Maks keluar'], array_map(fn ($m) => [
            $m['id'],
            number_format((int) $m['context_length'], 0, ',', '.'),
            isset($m['top_provider']['max_completion_tokens']) ? number_format((int) $m['top_provider']['max_completion_tokens'], 0, ',', '.') : '-',
        ], $lolos));

        foreach (['z-ai/glm-5.3:free', 'nvidia/nemotron-3-ultra-550b-a55b:free'] as $calon) {
            $ada = collect($semua)->firstWhere('id', $calon);
            $this->line("   Kandidat awal {$calon}: " . (!$ada ? 'tidak tersedia'
                : (collect($lolos)->firstWhere('id', $calon) ? 'tersedia dan memenuhi syarat' : 'tersedia tetapi tidak memenuhi syarat')));
        }
    }
}
