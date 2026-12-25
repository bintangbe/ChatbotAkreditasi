<?php

namespace App\Services\Chatbot;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * REST Pinecone untuk index yang sudah ada (pengganti node "Pinecone Vector Store").
 *
 * Semua penulisan dan penghapusan HANYA ke namespace config('chatbot.pinecone.namespace').
 * Namespace bawaan ("") berisi vektor iterasi 1 dan sengaja tidak bisa disentuh dari sini.
 */
class KlienPinecone
{
    private const MAKS_UPSERT = 100;  // vektor per permintaan (batas aman ukuran 2 MB)
    private const MAKS_HAPUS  = 1000; // ID per permintaan delete

    public function namespace(): string
    {
        return (string) config('chatbot.pinecone.namespace');
    }

    /**
     * @return array{dimension: int, totalVectorCount: int, namespaces: array<string, int>, metric: ?string}
     */
    public function statistik(?int $batasDetik = null): array
    {
        $data = $this->periksa($this->http(true, $batasDetik)->post($this->url('/describe_index_stats'), new \stdClass()))->json();

        $ns = [];
        foreach ($data['namespaces'] ?? [] as $nama => $isi) {
            $ns[(string) $nama] = (int) ($isi['vectorCount'] ?? 0);
        }

        return [
            'dimension'        => (int) ($data['dimension'] ?? 0),
            'totalVectorCount' => (int) ($data['totalVectorCount'] ?? 0),
            'namespaces'       => $ns,
            'metric'           => $data['metric'] ?? null,
        ];
    }

    /**
     * Metrik index dari control plane (api.pinecone.io), dicocokkan lewat host.
     * Dipakai bila describe_index_stats tidak menyertakan metrik.
     */
    public function metrik(): ?string
    {
        $res = $this->periksa($this->http(false)->get('https://api.pinecone.io/indexes'));
        $host = $this->host();

        foreach ($res->json('indexes') ?? [] as $idx) {
            if (isset($idx['host']) && $this->tanpaSkema($idx['host']) === $host) {
                return $idx['metric'] ?? null;
            }
        }

        return null;
    }

    /**
     * @param  list<float>  $vektor
     * @return list<array{id: string, score: float, metadata: array}>
     */
    public function query(array $vektor, int $topK): array
    {
        $res = $this->periksa($this->http()->post($this->url('/query'), [
            'namespace'       => $this->namespaceAman(),
            'vector'          => $vektor,
            'topK'            => $topK,
            'includeMetadata' => true,
            'includeValues'   => false,
        ]));

        return array_map(fn ($m) => [
            'id'       => (string) $m['id'],
            'score'    => (float) ($m['score'] ?? 0),
            'metadata' => $m['metadata'] ?? [],
        ], $res->json('matches') ?? []);
    }

    /**
     * @param  list<array{id: string, values: list<float>, metadata: array}>  $vektor
     */
    public function upsert(array $vektor): int
    {
        $ns = $this->namespaceAman();
        $jumlah = 0;

        foreach (array_chunk($vektor, self::MAKS_UPSERT) as $batch) {
            $res = $this->periksa($this->http()->post($this->url('/vectors/upsert'), [
                'vectors'   => $batch,
                'namespace' => $ns,
            ]));
            $jumlah += (int) $res->json('upsertedCount', count($batch));
        }

        return $jumlah;
    }

    /**
     * Semua ID vektor dengan awalan tertentu (mis. "{idDrive}#").
     *
     * @return list<string>
     */
    public function daftarId(string $awalan): array
    {
        $ids   = [];
        $token = null;

        do {
            $param = ['namespace' => $this->namespaceAman(), 'prefix' => $awalan, 'limit' => 100];
            if ($token) {
                $param['paginationToken'] = $token;
            }

            $res = $this->periksa($this->http()->get($this->url('/vectors/list'), $param));

            foreach ($res->json('vectors') ?? [] as $v) {
                $ids[] = (string) $v['id'];
            }

            $token = $res->json('pagination.next');
        } while ($token);

        return $ids;
    }

    /** @param list<string> $ids */
    public function hapus(array $ids): void
    {
        $ns = $this->namespaceAman();

        foreach (array_chunk(array_values($ids), self::MAKS_HAPUS) as $batch) {
            $this->periksa($this->http()->post($this->url('/vectors/delete'), [
                'ids'       => $batch,
                'namespace' => $ns,
            ]));
        }
    }

    /** Pengaman: tolak namespace kosong supaya vektor iterasi 1 tidak pernah tertimpa. */
    private function namespaceAman(): string
    {
        $ns = trim($this->namespace());
        if ($ns === '') {
            throw new RuntimeException('PINECONE_NAMESPACE kosong. Namespace bawaan berisi vektor iterasi 1 dan tidak boleh dipakai.');
        }

        return $ns;
    }

    private function http(bool $denganVersi = true, ?int $batasDetik = null): PendingRequest
    {
        $kunci = trim((string) config('chatbot.pinecone.kunci'));
        if ($kunci === '') {
            throw new RuntimeException('PINECONE_API_KEY belum diisi.');
        }

        $header = ['Api-Key' => $kunci];
        if ($denganVersi) {
            $header['X-Pinecone-API-Version'] = (string) config('chatbot.pinecone.versi_api');
        }

        return Http::withHeaders($header)
            ->acceptJson()
            ->connectTimeout(min(10, $batasDetik ?? 10))
            ->timeout($batasDetik ?? (int) config('chatbot.pinecone.batas_waktu', 15));
    }

    private function host(): string
    {
        $host = $this->tanpaSkema((string) config('chatbot.pinecone.host'));
        if ($host === '') {
            throw new RuntimeException('PINECONE_HOST belum diisi.');
        }

        return $host;
    }

    private function tanpaSkema(string $host): string
    {
        return rtrim(preg_replace('#^https?://#i', '', trim($host)), '/');
    }

    private function url(string $jalur): string
    {
        return 'https://' . $this->host() . $jalur;
    }

    private function periksa(Response $res): Response
    {
        if ($res->failed()) {
            throw new RuntimeException('Pinecone membalas HTTP ' . $res->status() . ': ' . GagalLlm::ringkas($res->body()));
        }

        return $res;
    }
}
