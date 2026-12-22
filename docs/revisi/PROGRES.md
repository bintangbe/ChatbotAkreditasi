# Progres revisi: Laravel tanpa n8n

Acuan tugas: `docs/revisi/PROMPT_REVISI_TANPA_N8N_v2.md`. Kalau sesi terputus, baca file ini dulu.

## Status

| Tahap | Status |
|---|---|
| 0. Amankan dan rencanakan | Selesai (commit `64dcea6` di `main`, branch `revisi-tanpa-n8n`) |
| 1. Cek semua layanan | Selesai, menunggu pilihan model OpenRouter di BERHENTI 2 |
| 2. Tanya-jawab di Laravel | Belum |
| 3. Pemuatan dokumen | Belum |
| 4. Halaman Dokumen | Belum |
| 5. Status Sistem dan Log Chatbot | Belum |
| 6. Perbandingan model | Belum |
| 7. Lepas n8n | Belum |
| 8. Uji dan bahan buku | Belum |

---

## Tahap 0 (22 Desember 2026)

### Lingkungan
- PHP 8.2.12 (XAMPP, `C:\xampp\php\php.exe`), Composer 2.7.1.
- Ekstensi: `mbstring`, `zlib`, `curl`, `openssl`, `pdo_mysql`, `pdo_sqlite`, `gd`, `iconv` ada.
- `mysqldump`: `C:\xampp\mysql\bin\mysqldump.exe`.
- `.env`: `GEMINI_API_KEY`, `OPENROUTER_API_KEY`, `PINECONE_HOST`, `PINECONE_API_KEY`, `GOOGLE_DRIVE_*` terisi. Kunci `CHATBOT_*` dan `PINECONE_NAMESPACE` belum ada.
- `GOOGLE_DRIVE_FOLDER_ID` di `.env` sama dengan folder yang dibaca workflow n8n.

### Patokan tes (sebelum ada perubahan)
`php artisan config:clear` lalu `php artisan test`: **11 lulus, 1 gagal**.
- Gagal sejak awal: `Tests\Feature\ExampleTest` (GET `/` dibalas 302 ke login, tes bawaan Laravel mengharapkan 200). Bukan akibat revisi ini.
- `AkurasiBukuTest` (3 tes) dan `HasilUatTest` (7 tes) lulus.

### Temuan dari JSON n8n (`docs/revisi/ChatbotAsisten (8).json`)
- System message di node `AI Agent`: 15.352 karakter, satu `Jikaq` (poin 4). Cocok dengan spesifikasi.
- `AI Agent`: `maxIterations` 10, `needsFallback` true, dua model `models/gemini-2.5-flash`. Revisi memakai batas 5 putaran pencarian sesuai spesifikasi.
- `Simple Memory`: `contextWindowLength` 15.
- `searchdocuments1`: `topK` 8, index `chatbot-akreditasi`, **tanpa namespace** (jadi vektor n8n ada di namespace bawaan).
- `Embeddings Google Gemini`: parameter kosong, berarti memakai model bawaan node n8n. Dimensi index dicek di Tahap 1.
- Splitter: 3.000 karakter, tumpang tindih 200, `splitPages` aktif. `Wait` 60 detik antar-dokumen, batch embedding 10.
- Node yang tidak tersambung (tidak dipakai): Groq, OpenAI, OpenRouter, Gemini Chat Model3/4, Cohere reranker, HuggingFace embeddings, `Message a model`.
- System message menyebut "tool Vector Store". Nama tool di Laravel `cari_dokumen`. Prompt tidak diubah (aturan 4.3), dicatat sebagai keterbatasan kecil.

### Masalah lain yang dicatat (tidak diperbaiki sekarang)
- File `laravel` (tanpa ekstensi, 188 KB) di akar repo adalah database SQLite yang belum di-commit. Kemungkinan berisi data pengguna. **Jangan ikut di-commit**; usul ditambahkan ke `.gitignore`.
- `ChatController::queryPinecone()` memakai namespace `chatbot-akreditasi` dan `env()` langsung; tidak punya route. Dihapus di Tahap 7 sesuai spesifikasi.
- Tes bawaan `ExampleTest` gagal (lihat patokan).

---

## Rencana

### File baru
| File | Tahap |
|---|---|
| `config/chatbot.php` | 1 |
| `app/Services/Chatbot/KlienLlm.php`, `KlienEmbedding.php`, `KlienPinecone.php` | 1 |
| `app/Services/Chatbot/GagalLlm.php` (exception berisi jenis kegagalan dan kode HTTP) | 1 |
| `app/Console/Commands/ChatbotCek.php` (`chatbot:cek`) | 1 |
| `tools/ambil_prompt.php` (skrip pengambil system message dari JSON) | 2 |
| `resources/prompts/akreditasi.md` (hasil skrip, 15.351 karakter) | 2 |
| `app/Services/Chatbot/PencarianDokumen.php`, `MemoriPercakapan.php`, `PengelolaLlm.php`, `AgenAkreditasi.php` | 2 |
| `app/Console/Commands/ChatbotTanya.php` (`chatbot:tanya`) | 2 |
| `app/Services/Chatbot/MetadataDokumen.php`, `PemuatDokumen.php` | 3 |
| `app/Console/Commands/DokumenMuat.php` (`dokumen:muat`) | 3 |
| Tes di `tests/Feature/Chatbot/` dan `tests/Unit/Chatbot/` | 1 s.d. 6 |
| `docs/RINGKASAN_REVISI.md` | 8 |
| `docs/arsip-n8n/` (pindahan JSON) | 7 |

### File yang diubah
| File | Perubahan | Tahap |
|---|---|---|
| `.env.example` | kunci `GEMINI_*`, `OPENROUTER_*`, `CHATBOT_*`, `PINECONE_*`; nanti hapus `N8N_*` | 1, 7 |
| `app/Services/ChatbotService.php` | `tanya()` memakai `AgenAkreditasi` (saklar `CHATBOT_MESIN`), bentuk nilai kembali tetap | 2, 7 |
| `app/Models/ChatLog.php` | kolom baru di `$fillable`/casts, `SUMBER_UJI_MANUAL` | 2 |
| `app/Http/Controllers/ChatController.php` | ganti nama `sessionIdN8n()`, hapus `queryPinecone()` | 7 |
| `app/Services/GoogleDriveService.php` | `unduh()`, `md5Checksum` di `listFolderFiles()` | 3 |
| `app/Services/DocumentSyncService.php` | simpan `drive_md5`, hapus cache pratinjau saat md5 berubah | 3 |
| `app/Models/Document.php` | kolom basis pengetahuan, status muat | 3, 4 |
| `app/Http/Controllers/DocumentController.php`, `resources/views/dokumen/index.blade.php`, `routes/web.php` | kolom "Basis pengetahuan", tombol Muat / Muat semua, hapus vektor saat hapus dokumen | 4 |
| `app/Services/StatusSistem.php`, `resources/views/beranda/administrator.blade.php` | cek `gemini`, `openrouter`, `pinecone`, `drive` | 5 |
| `app/Http/Controllers/ChatLogController.php`, `resources/views/chat-log/*` | penyedia, model, token, tanda cadangan | 5 |
| `app/Http/Controllers/PengujianController.php`, `app/Models/TestRun.php`, `resources/views/pengujian/*` | pilihan model per run, jeda, lanjutkan run, tab Perbandingan Model | 6 |
| `config/services.php` | hapus bagian `n8n` | 7 |
| `composer.json`, `composer.lock` | `smalot/pdfparser` | 3 |

### Migrasi baru (hanya menambah kolom nullable / bernilai bawaan)
1. `chat_logs`: `session_id` (indeks), `penyedia`, `model`, `jumlah_panggilan`, `jumlah_pencarian`, `token_masuk`, `token_keluar`, `percobaan` (JSON), `potongan_diambil` (JSON). Tahap 2.
2. `documents`: `drive_md5`, `md5_dimuat`, `dimuat_pada`, `jumlah_potongan`, `galat_muat`. Tahap 3.
3. `test_runs`: pilihan model (`mode_model`, nullable; kosong = "seperti pengguna") dan jeda antarsoal. Tahap 6.

---

## Tahap 1 (22 Desember 2026)

Keputusan BERHENTI 1: cadangan MySQL dibuat pengguna, `.env` diisi, commit `64dcea6` di `main`
(file SQLite `laravel` dikecualikan lewat `.gitignore`), lalu branch `revisi-tanpa-n8n`.

### Dibuat
- `config/chatbot.php`, `app/Services/Chatbot/{GagalLlm,KlienLlm,KlienEmbedding,KlienPinecone}.php`
- `app/Console/Commands/ChatbotCek.php` (`chatbot:cek`, opsi `--openrouter=`, `--hanya-kandidat`, `--lewati-llm`)
- `tests/Feature/Chatbot/KlienLayananTest.php` (14 tes, semua HTTP dipalsukan)
- `.env.example`: kunci `GEMINI_*`, `OPENROUTER_*`, `CHATBOT_*`, `PINECONE_*`

### Hasil `chatbot:cek` (nyata)
- Pinecone: **dimensi 3072, metrik cosine**. Namespace bawaan (n8n) 255 vektor; `laravel-v1` belum ada.
  255 vektor = 255 halaman, cocok dengan total halaman di spesifikasi.
- Embedding `gemini-embedding-001` pada 3072 dimensi: OK (norma 1,0000). Karena dimensi penuh, normalisasi tidak mengubah apa pun.
- `gemini-3.5-flash-lite` dan `gemini-3.1-flash-lite`: putaran tool OK. Keduanya mengirim
  `tool_calls[].extra_content` (thought signature) dan putaran kedua diterima setelah pesan dikirim balik utuh.
- OpenRouter: 488 model, 12 lolos saringan (`:free`, tools, bukan Google, konteks >= 64K).
  - `nvidia/nemotron-3-ultra-550b-a55b:free`: OK
  - `recursive/flint-v1.1:free`: OK (11,5 s)
  - `z-ai/glm-5.3:free` dan `prime-intellect/intellect-4:free`: HTTP 429 "temporarily rate-limited upstream" dua kali (jeda 1 menit). Gangguan penyedia, bukan kunci.
- Kunci OpenRouter: paket gratis, `free_model_daily_requests` limit **50 per hari**.

### Tes
`php artisan test`: 25 lulus, 1 gagal (`ExampleTest`, sama dengan patokan).

## Langkah berikutnya
Menunggu pengguna memilih model OpenRouter dan mengisi `CHATBOT_MODEL_OPENROUTER`. Lalu commit Tahap 1 dan mulai Tahap 2.
