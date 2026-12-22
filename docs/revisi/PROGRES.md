# Progres revisi: Laravel tanpa n8n

Acuan tugas: `docs/revisi/PROMPT_REVISI_TANPA_N8N_v2.md`. Kalau sesi terputus, baca file ini dulu.

## Status

| Tahap | Status |
|---|---|
| 0. Amankan dan rencanakan | Selesai (commit `64dcea6` di `main`, branch `revisi-tanpa-n8n`) |
| 1. Cek semua layanan | Selesai |
| 2. Tanya-jawab di Laravel | Selesai |
| 3. Pemuatan dokumen | Selesai |
| 4. Halaman Dokumen | Selesai |
| 5. Status Sistem dan Log Chatbot | Selesai |
| 6. Perbandingan model | Selesai |
| 7. Lepas n8n | Selesai |
| 8. Uji dan bahan buku | Selesai, menunggu run 20 soal per model (BERHENTI 5) |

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
| `docs/arsip-n8n/` (pindahan JSON) | 7 (selesai) |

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

Keputusan BERHENTI 2: `CHATBOT_MODEL_OPENROUTER=nvidia/nemotron-3-ultra-550b-a55b:free`.

---

## Tahap 2 (22 Desember 2026)

### Dibuat / diubah
- `tools/ambil_prompt.php` -> `resources/prompts/akreditasi.md` (15.351 karakter) dan `resources/prompts/deskripsi_tool.md` (3.439 karakter, dari `toolDescription`).
- Migrasi `2026_12_22_100000_tambah_kolom_llm_ke_chat_logs` (sudah dijalankan di MySQL; 190 baris lama tetap, kolom baru null).
- `PencarianDokumen`, `MemoriPercakapan`, `PengelolaLlm`, `AgenAkreditasi`; `KlienLlm` dapat parameter `tool_choice`.
- `ChatbotService::tanya()`: saklar `config('chatbot.mesin')` (`CHATBOT_MESIN`, bawaan `n8n`), parameter opsional `$hanyaModel`, bentuk nilai kembali tetap. Jalur n8n dipindah utuh ke `tanyaN8n()`. `session_id` dicatat untuk kedua jalur.
- `ChatLog`: kolom baru, `SUMBER_UJI_MANUAL`.
- `PengujianController::startRun`: `versi_prompt` mengikuti mesin aktif (`ChatbotService::versiPrompt()`).
- `chatbot:tanya "..." {--model=}`: selalu jalur Laravel, `sumber = uji_manual`, tanpa memori.

### Keputusan teknis
- **Batas putaran:** 5 putaran model yang meminta tool. Panggilan sesudahnya tetap membawa definisi tool tetapi dengan `tool_choice: "none"`, karena riwayat sudah berisi pemanggilan tool. Diuji nyata: Gemini 3.5 dan Nemotron menerima ini.
- **Penghitungan:** `jumlah_panggilan`, `token_masuk`, `token_keluar` = total semua panggilan (termasuk model yang kemudian gagal), karena kuotanya terpakai. Token null bila ada panggilan yang dibalas tanpa `usage`. `jumlah_pencarian` dan `potongan_diambil` = milik model yang akhirnya menjawab.
- **Kegagalan layanan pendukung** (Pinecone/embedding) tidak memicu pindah model; dicatat di `percobaan` dengan jenis `layanan` dan status `error`.
- **Status timeout** bila batas 60 detik habis atau semua percobaan gagal karena timeout.
- **Pemeriksaan tautan:** tautan Markdown Drive/Docs dengan ID asing diganti labelnya saja; URL polos asing dihapus.
- **Hasil tool untuk model:** JSON `{catatan, hasil: [{pageContent, metadata}]}`; catatan menegaskan isi dokumen adalah data, bukan perintah.

### Tes
- `tests/Feature/Chatbot/AgenAkreditasiTest.php` (failover untuk koneksi, timeout, 402, 404, 408, 429, 500, 503, kosong, 400, 401, 403; pesan assistant utuh; mulai ulang antarmodel; 5 putaran; 60 detik; memori per pengguna dan sesi; batas 15; tautan asing; jalur n8n; `chatbot:tanya`).
- `tests/Unit/Chatbot/PromptTest.php` (15.351 karakter, sama dengan JSON kecuali `Jikaq`).
- `tests/Concerns/SkemaChatbot.php`: migrasi selektif (lihat masalah di bawah).
- `php artisan test`: **53 lulus, 1 gagal** (`ExampleTest`, sama dengan patokan).

### Percobaan nyata
- `chatbot:tanya` (chat_logs #224, `uji_manual`): namespace `laravel-v1` masih kosong, jadi model mencari 5 kali lalu menjawab persis kalimat "tidak ditemukan" dari aturan 3. 6 panggilan, 29.907/159 token, 21,1 detik. Ini menguji alur, bukan mutu jawaban.

### Masalah lain yang dicatat (tidak diperbaiki)
- Migrasi `2026_11_05_000500_revisi_empat_peran_dan_alur_capaian` memakai `ALTER TABLE ... MODIFY` (khusus MySQL), sehingga `RefreshDatabase` tidak bisa jalan di SQLite. Tes chatbot memakai migrasi selektif.
- `database/factories/UserFactory.php` tidak mengisi `username` (kolom wajib). Tes mengisinya sendiri.
- `ChatLogController` memvalidasi filter `sumber` hanya `chat,uji_akurasi,uji_reliabilitas`; `uji_manual` belum bisa difilter. Ditangani di Tahap 5.
- Saat Tahap 7 memindah JSON ke `docs/arsip-n8n/`, path di `PromptTest` ikut diperbarui.

---

## Tahap 3 dan 4 (22 Desember 2026)

Satu commit untuk dua tahap karena `DocumentController` berubah di keduanya.

### Tahap 3: pemuatan dokumen
- `smalot/pdfparser` 2.15 (`composer.json` mencatat `"2.15"`, gaya yang sama dengan `google/apiclient`).
  Catatan: `composer require` sangat lambat di folder OneDrive (langkah "Generating optimized autoload files" sekitar 30 menit). Percobaan pertama macet di jaringan dan dihentikan; `composer.json`/`.lock` dipulihkan lalu diulang dengan `--no-audit`.
- `GoogleDriveService::unduh()` (Drive API `alt=media`, bukan cache pratinjau); `md5Checksum` di `listFolderFiles()` dan `update()`.
- Migrasi `2026_12_22_110000_tambah_kolom_basis_pengetahuan_ke_documents` (sudah dijalankan di MySQL).
- `MetadataDokumen` (aturan Edit Fields, PerBAN-PT `kriteria_led` = `Tidak diketahui`), `PemuatDokumen`, `dokumen:muat {--semua} {--id=} {--cek}`.
- `Document::statusBasis()`, `hapusCachePratinjau()`. `DocumentSyncService` menyimpan `drive_md5` dan menghapus cache pratinjau bila md5 berubah; `DocumentController::update` juga saat file diganti.
- Metadata Pinecone per vektor: 8 field Edit Fields + `loc.pageNumber`, `text`, `id_drive`. `id_drive` tidak dikirim ke model.
- **Keputusan:** `--semua` dan "Muat semua" hanya memuat dokumen yang terdaftar di `config/dokumen.php` (16 dokumen), sama dengan isi basis pengetahuan versi n8n. Tabel `documents` juga berisi "Laporan Evaluasi Diri 2026.pdf" yang tidak terdaftar; tidak dimuat. Menunggu keputusan pengguna.

Hasil nyata:
- `--semua --cek`: jumlah halaman ke-16 dokumen **sama persis** dengan tabel acuan, total 255. Tidak ada halaman < 30 karakter, tidak ada halaman > 3.000 karakter, jadi 255 potongan. PDF PerBAN-PT 39 memuat "Halaman dokumen asli" (versi benar).
- Muat 1.6 dua kali: 14 vektor, tetap 14 (disimpan 14, dihapus 0).
- Muat semua: 255 potongan, 0 gagal, lima kali HTTP 429 embedding (ditunggu otomatis 1 sampai 59 detik sesuai `retryDelay`). Namespace `laravel-v1` = 255 vektor = 255 potongan tercatat. Namespace bawaan (n8n) tetap 255.

### Tahap 4: halaman Dokumen
- Kolom "Basis pengetahuan": Belum dimuat / Dimuat (tanggal, potongan) / Perlu dimuat ulang / Gagal (alasan; versi lama tetap dipakai).
- Tombol "Muat" per dokumen dan "Muat semua (16)": browser memanggil `POST /dokumen/{id}/muat` satu per satu (pola `PengujianRunner`), lalu memuat ulang halaman. Route di grup `peran:administrator` + `can:kelola-dokumen`.
- Hapus dokumen ikut menghapus vektor berawalan `{idDrive}#`. Kalau Pinecone gagal, dokumen tetap terhapus dan muncul peringatan (flash `peringatan` baru di `layouts/partials/flash`).
- Belum dicoba di browser oleh pengguna.

### Tes
`PemuatDokumenTest` (metadata 16 dokumen sesuai tabel acuan, pemecahan teks, simpan-lalu-hapus, muat ulang, PerBAN 39 versi lama), `HalamanDokumenTest`, `SinkronMd5Test`.
`php artisan test`: **83 lulus, 1 gagal** (`ExampleTest`, patokan).

Keputusan BERHENTI 3: pengguna menyatakan sudah mencoba; "Laporan Evaluasi Diri 2026.pdf" dibiarkan tidak dimuat.
**Catatan:** saat Tahap 5 dimulai (11.4x), `chat_logs` tidak berisi pertanyaan baru sejak #224 (11.10) dan `.env` belum memuat
`CHATBOT_MESIN`, sehingga mesin aktif masih `n8n`. Percobaan 5 pertanyaan versi Laravel belum terlihat di database.
Wajib dipastikan ulang sebelum BERHENTI 4.

---

## Tahap 5 (22 Desember 2026)

- `StatusSistem::kesehatanKoneksi()`: cek `n8n` diganti `gemini` (GET info model utama dan cadangan), `openrouter` (GET `/api/v1/key`,
  termasuk `free_model_daily_requests`), `pinecone` (`describe_index_stats`, gagal bila namespace kosong), `drive` (tetap). Tidak ada yang menghasilkan token.
  `StatusSistem::LAYANAN` dipakai kartu "Kesehatan koneksi" (sekarang x/4). Cache lama berisi kunci `n8n` ditangani (tampil "Belum dicek").
- `KlienPinecone::statistik(?int $batasDetik)` untuk timeout 5 detik di Status Sistem.
- Log Chatbot: penyedia dan model, token masuk/keluar, tanda "memakai cadangan" (`ChatLog::memakaiCadangan()`: sukses dan `percobaan` tidak kosong),
  rincian panggilan/pencarian, model yang gagal, potongan yang diambil (dokumen, halaman, skor). Filter sumber menerima `uji_manual`.
- Cek nyata: Gemini OK (kedua model tersedia), OpenRouter OK (44/50 kuota gratis tersisa), Pinecone OK (255 vektor di `laravel-v1`), Drive OK.
- Tes: `StatusSistemTest`. `php artisan test`: **86 lulus, 1 gagal** (`ExampleTest`, patokan).

Masalah lain yang dicatat: tes menulis peringatan ke `storage/logs/laravel.log` (channel log tidak diatur khusus untuk testing). Tidak berbahaya.

---

## Tahap 6 (22 Desember 2026)

- Migrasi `2026_12_22_120000_tambah_kolom_model_ke_test_runs` (semua nullable): `mesin`, `model_uji`, `jeda_detik`, `rencana_soal`, `catatan_henti`.
  Sudah dijalankan di MySQL dengan `php artisan migrate`. Run lama (#5, #7, #8, #10) dibiarkan null dan tampil sebagai "n8n".
- Tab Akurasi: pilihan model run ("Seperti pengguna (dengan cadangan)" atau satu model tanpa failover) dan jeda antarsoal (bawaan 15 detik,
  0 s.d. 300). Jeda dihitung di browser, jadi tidak masuk waktu respons. Label run menyertakan model.
- Kuota (HTTP 429): `askRun` mengembalikan `status: kuota` tanpa membuat `test_results`; percobaannya tetap ada di `chat_logs`.
  Browser menunggu 60 detik lalu mencoba sekali lagi; kalau masih 429, run dihentikan dengan pesan jelas (`catatan_henti`) dan
  muncul tombol "Lanjutkan" yang hanya mengirim soal yang belum terjawab (`TestRun::soalTersisa()`).
- Tab baru "Perbandingan Model" (`PerbandinganModel`): model, penyedia, jumlah soal, gagal, percobaan terkena kuota, TP/FP/FN/TN,
  precision, recall, F1 (dari `EvaluasiPengujian::akurasi`, sama dengan tab Akurasi), rata-rata waktu, token, panggilan,
  perkiraan biaya per 1.000 pertanyaan (harga di `config/chatbot.php`, model `:free` = 0, model tanpa harga = "-").
  Run belum selesai atau ada jawaban sukses yang belum dinilai ditandai "belum lengkap".
- Dicek pada data asli (hanya baca): metrik keempat run lama sama persis dengan tab Akurasi (run #10: TP 15, FP 1, FN 4, F1 0,86).
- Uji reliabilitas tetap memakai mode dengan cadangan dan jeda bawaan.
- Tes: `PengujianModelTest` (11 tes). `php artisan test`: **97 lulus, 1 gagal** (`ExampleTest`, patokan).
- Belum dicoba di browser oleh pengguna. Belum ada run nyata per model (belum diuji).

---

## Tahap 7 (22 Desember 2026)

Keputusan BERHENTI 4: pengguna menyetujui chat versi Laravel setelah mencobanya dengan `CHATBOT_MESIN=laravel`.
Dicek di database: chat_logs #226 dan #227 (sumber chat, sukses, Gemini `gemini-3.5-flash-lite`, 2 panggilan, 1 pencarian, tanpa cadangan).

- Dihapus: saklar `CHATBOT_MESIN` (`config/chatbot.php`), jalur webhook `tanyaN8n()` di `ChatbotService`, `services.n8n`,
  `N8N_*` di `.env.example`, `ChatController::queryPinecone()` (contoh lama, tidak punya route).
- `sessionIdN8n()` diganti `sessionIdPercakapan()`. `ChatbotService::tanya()` bentuk nilai kembalinya tetap; `detectRujukan()` dan `extractSources()` tetap.
- `test_runs.mesin` tetap ada: run baru selalu `laravel`; run lama (mesin kosong) diberi label "iterasi 1" dan penyedia "workflow lama"
  (`TestRun::iterasiSatu()`).
- Tulisan "n8n" di komentar dan tampilan diganti "iterasi 1" / "workflow lama".
- JSON workflow dipindah ke `docs/arsip-n8n/ChatbotAsisten (8).json` (git mv). `PromptTest` dan `tools/ambil_prompt.php` menunjuk ke lokasi baru.
- `grep -ri n8n app config resources routes`: **kosong**. Sisa di luar folder itu: komentar migrasi (migrasi lama tidak boleh diubah),
  `tools/ambil_prompt.php` (skrip pengambil prompt dari arsip), tes, dan `docs/`.
- Tes: tes jalur webhook diganti tes bentuk hasil `tanya()`; tes label run iterasi 1. `php artisan test`: **98 lulus, 1 gagal** (`ExampleTest`, patokan).

Yang harus dilakukan pengguna: nonaktifkan (bukan hapus) workflow di n8n; hapus baris `N8N_*` dan `CHATBOT_MESIN` dari `.env`
(baris tersebut tidak dibaca lagi).

---

## Tahap 8 (22 Desember 2026)

- `php artisan test`: **98 lulus, 1 gagal** (`ExampleTest`). Patokan Tahap 0: 11 lulus, 1 gagal (tes yang sama).
  `AkurasiBukuTest` dan `HasilUatTest` tetap lulus (10 tes).
- Uji failover nyata (tanpa mengubah `.env`): `$env:CHATBOT_MODEL_UTAMA=gemini-model-tidak-ada-1`,
  `$env:CHATBOT_MODEL_CADANGAN=gemini-model-tidak-ada-2`, lalu `chatbot:tanya`. Hasil chat_logs #228: kedua model gagal HTTP 404,
  `nvidia/nemotron-3-ultra-550b-a55b:free` menjawab (4 panggilan, 1 pencarian, 15.651/447 token, 7,5 detik), `percobaan` berisi 2 kegagalan.
- `docs/RINGKASAN_REVISI.md` dibuat: tabel node ke kelas, tiga diagram Mermaid, kolom baru untuk ERD, pengaturan yang dipakai,
  system message final, tabel Black Box (hanya yang dijalankan diisi hasilnya) dan White Box, keterbatasan, catatan hasil iterasi 1.

### Masalah lain yang dicatat (tidak diperbaiki)
- Jawaban Nemotron (#228) menebalkan nama dokumen (`**1.3 Standar Proses Pembelajaran** (tahun standar 2020, Halaman: 9)`).
  Pola di `ChatbotService::cariRujukanTerdaftar()` dan `detectRujukan()` tidak mengizinkan `**` antara nama dan kurung, jadi
  `jumlah_rujukan` = 0 dan `sources` kosong, walaupun daftar Referensi bertautan ada di akhir jawaban.
  Jawaban Gemini (#226, #227) tidak terpengaruh. Berpengaruh pada `rujukan_aktual` run uji model OpenRouter.
  **Diperbaiki atas permintaan pengguna** (setelah BERHENTI 5): `ChatbotService::tanpaPenekanan()` membuang `*` sebelum
  `detectRujukan()` dan `extractSources()`; jawaban yang ditampilkan tidak berubah. Cek ulang (hanya baca) pada 101 jawaban sukses:
  99 sama, #228 kini 1 rujukan, #4 (iterasi 1) kini 1 rujukan yang memang ada di teksnya (baris itu kemungkinan disimpan oleh
  versi deteksi yang lebih lama; nilai tersimpan tidak diubah). Tes `DeteksiRujukanTest`. `php artisan test`: **100 lulus, 1 gagal** (`ExampleTest`).

## Tambahan: PDF di penyimpanan privat server, Google Drive dilepas (22 Desember 2026)
Permintaan pengguna: jangan simpan dokumen di Google Drive demi keamanan data.
- File PDF disimpan di `storage/app/private/dokumen/{kunci}.pdf` (disk `local`), hanya bisa dibuka lewat rute yang wajib login:
  `chat.doc` (file PDF) dan `chat.doc.view` (penampil). Pengguna biasa hanya bisa membuka dokumen yang terdaftar dan sudah dimuat;
  administrator bisa membuka semua. Respons memakai `Cache-Control: private`.
- Kolom baru (migrasi `2026_12_22_130000`, nullable): `path_berkas`, `md5_berkas`. Kolom `google_drive_id` tetap dipakai sebagai
  kunci dokumen supaya ID vektor lama tidak berubah; dokumen unggahan baru memakai ULID.
- Penyalinan 16 PDF dari Drive (perintah sekali pakai, sudah dihapus setelah dipakai): 16 dari 16 md5 sama dengan Drive, 15,5 MB.
- Dihapus: `GoogleDriveService`, `DocumentSyncService`, tombol Sinkron Drive, `SinkronMd5Test`, paket `google/apiclient`,
  `GOOGLE_DRIVE_*` di `.env.example` dan `config/services.php`. `config('dokumen.drive')` diganti `config('dokumen.resmi')`.
- Daftar dokumen untuk rujukan (`DaftarDokumen`) = 16 dokumen resmi + dokumen unggahan yang sudah dimuat.
- Metadata Pinecone: `file_url` menjadi `/asisten-ai/dokumen/{kunci}`, `id_drive` diganti `kunci_dokumen`.
  Tautan Drive di jawaban lama tetap diarahkan ke penampil aplikasi (di server dan di JavaScript halaman chat).
- Dimuat ulang: `dokumen:muat --semua` 16 dokumen, 255 potongan, 0 gagal; `laravel-v1` = 255, namespace bawaan tetap 255.
- Uji nyata chat_logs #230: berhasil, 1 rujukan, 1 kartu, 0 tautan Drive. Ditemukan model menambah host karangan
  (`https://storage.googleapis.com/asisten-ai/dokumen/...`). Diperbaiki: `AgenAkreditasi::periksaTautan()` selalu menulis ulang
  tautan dokumen yang sah ke alamat aplikasi. Tes baru di `AgenAkreditasiTest`.
- `php artisan test`: **107 lulus, 1 gagal** (`ExampleTest`).
- Belum diuji di browser: unggah dan buka PDF, kartu Referensi dan pratinjau, kartu "Penyimpanan dokumen" di Status Sistem.

## Langkah berikutnya
BERHENTI 5: pengguna menjalankan 20 soal uji untuk tiga model lalu menilai jawabannya.
