<?php

/*
|--------------------------------------------------------------------------
| Chatbot asisten akreditasi (pengganti workflow n8n)
|--------------------------------------------------------------------------
| Semua nama model dibaca dari .env supaya bisa diganti tanpa mengubah kode.
| Kode lain membaca config('chatbot...'), tidak memanggil env() langsung.
*/

return [

    // Masa pindah: "n8n" = webhook lama, "laravel" = AgenAkreditasi. Dihapus di Tahap 7.
    'mesin' => env('CHATBOT_MESIN', 'n8n'),

    // Dicatat di chat_logs.versi_prompt dan test_runs.versi_prompt
    'versi_prompt' => env('CHATBOT_VERSI_PROMPT', 'v3.0-laravel'),

    // System message hasil ekstraksi dari JSON workflow n8n (lihat tools/ambil_prompt.php)
    'file_prompt'      => resource_path('prompts/akreditasi.md'),
    'file_deskripsi_tool' => resource_path('prompts/deskripsi_tool.md'),

    // Kosong = parameter temperature tidak dikirim (memakai bawaan model)
    'suhu' => env('CHATBOT_SUHU') === null || env('CHATBOT_SUHU') === '' ? null : (float) env('CHATBOT_SUHU'),

    'maks_token_keluar' => 8192,

    'batas_waktu' => [
        'panggilan'  => 25, // detik, satu panggilan LLM
        'pertanyaan' => 60, // detik, satu pertanyaan termasuk semua failover
    ],

    /*
    | Penyedia LLM. Keduanya menyediakan endpoint yang kompatibel dengan OpenAI
    | (/chat/completions), jadi cukup satu kelas klien (KlienLlm).
    */
    'penyedia' => [
        'gemini' => [
            'nama'      => 'Google Gemini',
            'url_dasar' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'kunci'     => env('GEMINI_API_KEY'),
        ],
        'openrouter' => [
            'nama'      => 'OpenRouter',
            'url_dasar' => 'https://openrouter.ai/api/v1',
            'kunci'     => env('OPENROUTER_API_KEY'),
        ],
    ],

    // Slot model. Model tanpa nama atau tanpa kunci API dilewati saat failover.
    'model' => [
        'utama'      => ['penyedia' => 'gemini',     'nama' => env('CHATBOT_MODEL_UTAMA', 'gemini-3.5-flash-lite')],
        'cadangan'   => ['penyedia' => 'gemini',     'nama' => env('CHATBOT_MODEL_CADANGAN', 'gemini-3.1-flash-lite')],
        'openrouter' => ['penyedia' => 'openrouter', 'nama' => env('CHATBOT_MODEL_OPENROUTER')],
    ],

    // Urutan failover
    'urutan' => ['utama', 'cadangan', 'openrouter'],

    /*
    | Harga per 1 juta token dalam USD [masuk, keluar], HANYA untuk perkiraan biaya
    | bila memakai paket berbayar. Sistem ini memakai paket gratis.
    | Angka ini harus dicek ulang di halaman harga resmi sebelum dikutip:
    |   https://ai.google.dev/gemini-api/docs/pricing
    |   https://openrouter.ai/models
    | Model berakhiran ":free" dianggap 0. Model yang tidak ada di daftar = tidak diketahui.
    */
    'harga' => [
        'gemini-3.5-flash-lite' => [0.30, 2.50],
        'gemini-3.1-flash-lite' => [0.25, 1.50],
    ],

    'embedding' => [
        'model'     => env('CHATBOT_MODEL_EMBEDDING', 'gemini-embedding-001'),
        'url_dasar' => 'https://generativelanguage.googleapis.com/v1beta',
        'kunci'     => env('GEMINI_API_KEY'),
        'batas_waktu' => 30,
        'ukuran_batch' => 20, // teks per permintaan batchEmbedContents
    ],

    'pencarian' => [
        'top_k'        => 8,
        'maks_putaran' => 5, // putaran pencarian sebelum model dipaksa menjawab
    ],

    // Simple Memory di n8n: contextWindowLength 15
    'memori' => [
        'jumlah' => 15,
    ],

    'pinecone' => [
        'host'      => env('PINECONE_HOST'),
        'kunci'     => env('PINECONE_API_KEY'),
        // Namespace baru. Namespace bawaan berisi vektor versi n8n: jangan ditulis/dihapus.
        'namespace' => env('PINECONE_NAMESPACE', 'laravel-v1'),
        'versi_api' => '2025-04',
        'batas_waktu' => 15,
    ],
];
