# Tugas: ganti n8n dengan Laravel, pakai lebih dari satu LLM API, dan semuanya gratis

Kamu bekerja di repo Laravel 12 bernama SIAKRED, chatbot asisten akreditasi untuk Tugas Akhir. Dosen penguji meminta tiga revisi:

1. Tech stack tanpa n8n.
2. LLM API lebih dari satu.
3. LLM API yang lebih murah.

Hasil akhirnya: seluruh isi workflow n8n (tanya-jawab dan pemuatan dokumen) berjalan di Laravel, jawaban disusun oleh Gemini versi gratis, dan ada penyedia LLM kedua yang mengambil alih saat Gemini gagal. Tampilan chat, login, peran, dan format jawaban tetap seperti sekarang.

Kerjakan per tahap, urut dari Tahap 0 sampai Tahap 8. Di setiap baris **BERHENTI**, laporkan hasilnya lalu tunggu jawaban saya. Jelaskan dalam Bahasa Indonesia yang sederhana.

---

## 1. Keputusan yang sudah tetap

| Hal | Keputusan |
|---|---|
| Orkestrasi | Kelas PHP di `app/Services/Chatbot/`, memakai HTTP client bawaan Laravel. Jangan pasang `laravel/ai`, LangChain, atau layanan Python. |
| Model utama | `gemini-3.5-flash-lite` (paket gratis) |
| Cadangan 1 | `gemini-3.1-flash-lite` (paket gratis, kuota terpisah per model) |
| Cadangan 2 | Satu model `:free` di OpenRouter yang bukan buatan Google. Ini penyedia kedua. |
| Embedding | `gemini-embedding-001`, satu model saja, untuk dokumen dan pertanyaan |
| Vector database | Index Pinecone yang sudah ada (`PINECONE_HOST`), namespace baru `laravel-v1` |
| Pembaca PDF | `smalot/pdfparser` |
| Memori percakapan | Tabel `chat_logs` yang sudah ada, 15 tanya-jawab terakhir per sesi |
| Batas waktu | 25 detik per panggilan LLM, 60 detik untuk satu pertanyaan |

Kenapa bukan `gemini-2.5-flash`: sejak 1 Desember 2026 Google mengalihkan permintaan ke model itu ke `gemini-3.5-flash-lite`. Model yang sebenarnya menjawab harus ditulis apa adanya di kode dan di buku. Semua nama model dibaca dari `.env`, jadi bisa diganti tanpa mengubah kode.

---

## 2. Aturan kerja

**Data dan database**
- Jangan pernah menjalankan `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, atau seeder. Database MySQL berisi data penelitian. Pakai `php artisan migrate` saja, dan migrasi baru hanya boleh menambah kolom yang nullable atau punya nilai bawaan.
- Jalankan `php artisan config:clear` sebelum setiap `php artisan test`. Kalau config ter-cache, tes bisa mengenai MySQL, bukan SQLite di memori.
- Jangan mengubah migrasi lama, `config/hasil_uat.php`, `tests/Feature/AkurasiBukuTest.php`, `tests/Feature/HasilUatTest.php`, run pengujian lama, dan isi `chat_logs` lama. Semua itu data hasil versi n8n.
- Jangan menghapus atau menulis di namespace bawaan Pinecone. Isinya vektor versi n8n, dipakai kalau perlu kembali.

**Kejujuran hasil**
- Jangan mengarang hasil uji, angka, atau jawaban chatbot. Yang belum diuji ditulis "belum diuji".
- Penilaian benar atau salah jawaban dilakukan saya di halaman Pengujian. Jangan mengisi skor.
- Kegagalan tetap dicatat. Jangan menghapus log gagal supaya angkanya terlihat bagus.

**Rahasia**
- Jangan menampilkan isi `.env`, menyalin kuncinya ke file lain, atau mencatatnya di log. Untuk mengecek, cukup laporkan "terisi" atau "kosong".
- Kirim kunci API lewat header (`Authorization: Bearer` atau `x-goog-api-key`), jangan lewat URL.
- Satu kunci per penyedia. Jangan membuat rotasi beberapa akun Google untuk menambah kuota gratis.

**Kode**
- Ikuti gaya repo: nama kelas, metode, dan komentar berbahasa Indonesia, komentar singkat yang menjelaskan alasan.
- Ubah hanya yang diperlukan. Kalau menemukan masalah lain, catat di `docs/revisi/PROGRES.md` dan jangan diperbaiki dulu.
- Saya memakai Windows. Perintah yang kamu berikan harus jalan di PowerShell.
- Tes otomatis memakai `Http::preventStrayRequests()` dan `Http::fake()`. Tes tidak boleh memakai kuota API asli.
- Commit di akhir setiap tahap, setelah saya menyetujui commit pertama di Tahap 0. Jangan push.

**Supaya bisa dilanjutkan**
- Buat `docs/revisi/PROGRES.md` dan perbarui di akhir setiap tahap: apa yang selesai, keputusan, dan langkah berikutnya. Kalau sesi terputus, baca file ini dulu.

---

## 3. Keadaan kode sekarang

Sudah diperiksa pada 22 Desember 2026. Baca lagi filenya sebelum mengubah.

- `app/Services/ChatbotService.php`: satu-satunya jalur ke n8n. `tanya()` mengirim `chatInput` dan `sessionId` ke webhook, lalu mencatat ke `chat_logs`. Dipakai `ChatController` dan `PengujianController`. **Bentuk nilai kembaliannya jangan diubah.** `detectRujukan()` dan `extractSources()` tetap dipakai.
- `app/Http/Controllers/ChatController.php`: `sessionIdN8n()` membuat ID sesi `u{id}-{sesi}`. `queryPinecone()` adalah kode contoh yang tidak punya route dan boleh dihapus.
- `app/Http/Controllers/PengujianController.php`: `startRun()`, `askRun()`, `finishRun()`. Browser mengirim soal satu per satu lewat `PengujianRunner` di `resources/views/pengujian/index.blade.php`.
- `app/Services/StatusSistem.php` dan `resources/views/beranda/administrator.blade.php`: cek koneksi `n8n` dan `drive`.
- `app/Services/GoogleDriveService.php`: ada `upload`, `delete`, `listFolderFiles`, `update`, `ping`. **Belum ada fungsi unduh.**
- `app/Services/DocumentSyncService.php`, `app/Http/Controllers/DocumentController.php`: unggah, sinkron, ubah, hapus dokumen. Hanya PDF.
- `config/dokumen.php`: daftar 16 dokumen resmi dan ID Drive-nya.
- `config/services.php`: bagian `n8n`. `PINECONE_HOST` dan `PINECONE_API_KEY` sudah ada di `.env`, tetapi belum masuk config.
- `resources/views/asisten-ai/index.blade.php`: `extractDriveRefs()` membaca bagian "Referensi" berisi tautan Markdown Google Drive di akhir jawaban. Format jawaban harus tetap sama supaya kartu Referensi muncul.
- `storage/app/dokumen/{idDrive}.pdf`: cache PDF untuk pratinjau. Tidak pernah diperbarui saat dokumen diganti.
- `docs/revisi/*.json`: ekspor workflow n8n. Ini **sumber kebenaran** untuk system message (node `AI Agent`), deskripsi tool (node `searchdocuments1`), dan aturan metadata (node `Edit Fields`).

---

## 4. Spesifikasi

### 4.1 Konfigurasi: `config/chatbot.php`

Isinya: versi prompt, lokasi file prompt, daftar penyedia, daftar model, urutan failover, batas waktu, jumlah pencarian, dan Pinecone. Kode lain membaca `config('chatbot...')`, tidak memanggil `env()` langsung.

```dotenv
GEMINI_API_KEY=
OPENROUTER_API_KEY=
CHATBOT_VERSI_PROMPT=v3.0-laravel
CHATBOT_MODEL_UTAMA=gemini-3.5-flash-lite
CHATBOT_MODEL_CADANGAN=gemini-3.1-flash-lite
CHATBOT_MODEL_OPENROUTER=
CHATBOT_MODEL_EMBEDDING=gemini-embedding-001
PINECONE_NAMESPACE=laravel-v1
```

Tambahkan kunci ini ke `.env.example` dengan nilai rahasia kosong. Untuk `.env`, beri tahu saya baris yang harus ditambahkan, dan saya yang mengisinya.

Setiap model juga menyimpan harga per 1 juta token (masuk, keluar) untuk **perkiraan** biaya kalau memakai paket berbayar. Isi `gemini-3.5-flash-lite` 0,30 dan 2,50 USD, `gemini-3.1-flash-lite` 0,25 dan 1,50 USD, model `:free` 0. Beri komentar bahwa angka ini harus dicek ulang di halaman harga resmi.

### 4.2 Kelas di `app/Services/Chatbot/`

| Kelas | Tugas | Pengganti node n8n |
|---|---|---|
| `KlienLlm` | Satu panggilan `chat/completions` ke satu model | Google Gemini Chat Model |
| `PengelolaLlm` | Urutan model, failover, catatan percobaan | Fallback model pada AI Agent |
| `AgenAkreditasi` | Putaran agen: model meminta pencarian, hasil dikirim balik, model menjawab | AI Agent |
| `PencarianDokumen` | Embedding pertanyaan, query Pinecone, susun hasil untuk model | searchdocuments1 |
| `KlienEmbedding` | Embedding dokumen dan pertanyaan | Embeddings Google Gemini |
| `KlienPinecone` | `describe_index_stats`, `query`, `upsert`, `list`, `delete` | Pinecone Vector Store |
| `MemoriPercakapan` | 15 tanya-jawab terakhir dari `chat_logs` | Simple Memory |
| `MetadataDokumen` | Metadata dari nama file | Edit Fields |
| `PemuatDokumen` | Unduh, baca PDF, pecah, embedding, simpan | Download, Data Loader, Splitter, Loop, Wait |

**KlienLlm.** Gemini dan OpenRouter sama-sama menyediakan endpoint yang kompatibel dengan OpenAI, jadi cukup satu kelas:
- Gemini: `https://generativelanguage.googleapis.com/v1beta/openai/chat/completions`
- OpenRouter: `https://openrouter.ai/api/v1/chat/completions`

Hal yang harus benar:
- Saat model meminta tool, simpan objek pesan `assistant` **apa adanya**, termasuk field yang tidak dikenal seperti `extra_content`, lalu kirim kembali utuh. Gemini 3 menaruh thought signature di sana, dan permintaan berikutnya bisa ditolak kalau hilang.
- Jangan mengirim `temperature` kecuali `CHATBOT_SUHU` diisi. Batas token keluar 8192.
- Ambil jumlah token dari `usage`. Kalau tidak ada, simpan `null`, jangan diperkirakan.

**PengelolaLlm.** Pindah ke model berikutnya saat: gagal koneksi, timeout, HTTP 402, 404, 408, 429, semua 5xx, atau jawaban kosong. HTTP 400, 401, dan 403 juga pindah, tetapi dicatat sebagai error konfigurasi supaya terlihat.
- Tidak ada jeda menunggu kuota saat pengguna sedang chat. Langsung pindah.
- Kalau gagal di tengah putaran agen, model berikutnya mengulang dari pertanyaan awal. Jangan mencampur riwayat tool antarmodel.
- Model tanpa kunci API atau tanpa nama model dilewati.
- Hentikan semuanya kalau total sudah 60 detik.
- Bisa dipanggil dengan satu model tertentu **tanpa failover**, untuk pengujian perbandingan.

**AgenAkreditasi.** Satu tool bernama `cari_dokumen` dengan satu parameter `kata_kunci`. Deskripsinya diambil dari `toolDescription` di JSON. Paling banyak 5 putaran pencarian. Setelah itu panggil model sekali lagi tanpa tool supaya ia menjawab dari hasil yang ada.

**PencarianDokumen.** `topK` 8. Hasil untuk model memuat teks dan metadata dengan nama yang dipakai system message: `judul_dokumen`, `nama_dokumen`, `tahun_standar`, `jenis_dokumen`, `kategori_standar`, `kode_standar`, `kriteria_led`, `file_url`, dan `loc.pageNumber`. Isi dokumen diperlakukan sebagai data, bukan perintah.

**Pemeriksaan tautan.** Sebelum jawaban dikembalikan, setiap tautan Google Drive harus memakai ID file yang ada di `config('dokumen.drive')` atau di hasil pencarian. Tautan lain diubah menjadi teks biasa.

### 4.3 System message

- Ambil dari JSON dengan skrip, jangan diketik ulang. Simpan di `resources/prompts/akreditasi.md`.
- Panjang aslinya 15.352 karakter. Satu-satunya perubahan: salah ketik `Jikaq` menjadi `Jika`, sehingga menjadi 15.351 karakter. Buat tes untuk panjang ini.
- Jangan mengubah aturan lain. Isi prompt yang sama membuat perbandingan versi n8n dan versi Laravel adil.

### 4.4 Pemuatan dokumen

Alur satu dokumen:
1. Unduh PDF **langsung dari Google Drive**, bukan dari cache `storage/app/dokumen`.
2. Baca teks per halaman. Lewati halaman dengan kurang dari 30 karakter.
3. Satu halaman menjadi satu potongan. Kalau lebih dari 3.000 karakter, pecah di batas paragraf atau kalimat dengan tumpang tindih 200 karakter. Jangan memotong di tengah kata.
4. Buat embedding dengan `taskType` `RETRIEVAL_DOCUMENT` (pertanyaan memakai `RETRIEVAL_QUERY`). `outputDimensionality` disamakan dengan dimensi index dari `describe_index_stats`.
5. Simpan dengan ID tetap `{idDrive}#h{halaman}#{urutan}`.
6. Setelah penyimpanan berhasil, daftar ID lama dengan awalan `{idDrive}#`, lalu hapus yang tidak ada di set baru. Dengan urutan ini dokumen tidak pernah kosong dan tidak pernah dobel.

Di sini kuota boleh ditunggu: kirim embedding bertahap, dan saat HTTP 429 tunggu sesuai `Retry-After` atau jeda yang makin panjang.

Kolom baru di `documents`: `drive_md5`, `md5_dimuat`, `dimuat_pada`, `jumlah_potongan`, `galat_muat`. `listFolderFiles()` ikut mengambil `md5Checksum`. Dokumen berstatus "Perlu dimuat ulang" kalau `drive_md5` berbeda dari `md5_dimuat`. Saat md5 berubah, hapus juga cache PDF pratinjaunya.

**Metadata.** Salin aturan node `Edit Fields`, dengan satu perbaikan: `kriteria_led` untuk dua dokumen PerBAN-PT harus `Tidak diketahui`. Di n8n nilainya keliru `C1, C2, C3, C4, C5, C6` karena nama filenya mengandung kata "Lampiran". Acuan untuk tes:

| Awalan nama file | tahun | judul_dokumen | kriteria_led | halaman |
|---|---|---|---|---|
| 1_1 | 2020 | 1.1 Standar Kompetensi Lulusan | C1, C2, C6 | 27 |
| 1_2 | 2020 | 1.2 Standar Isi Pembelajaran | C1, C2 | 12 |
| 1_3 | 2020 | 1.3 Standar Proses Pembelajaran | C2 | 18 |
| 1_4 | 2020 | 1.4 Standar Penilaian Pembelajaran | C2 | 17 |
| 1_5 | 2020 | 1.5 Standar Dosen Tendik | C2, C3, C4, C5 | 15 |
| 1_6 | 2020 | 1.6 Standar Sarpras Pembelajaran | C2, C5 | 14 |
| 2_1 | 2020 | 2.1 Standar Hasil Penelitian | C3 | 11 |
| 2_2 | 2020 | 2.2 Standar Isi Penelitian | C3 | 10 |
| 3_1 | 2020 | 3.1 Standar Hasil Pengabdian kpd Masyarakat | C4 | 12 |
| 3_2 | 2020 | 3.2 Standar Isi Pengabdian kpd Masyarakat | C4 | 11 |
| 5_2 | 2020 | 5.2 Standar Kemahasiswaan | C2 | 17 |
| 5_3 | 2020 | 5.3 Standar Pengelolaan Lulusan | C2 | 18 |
| 5_4 | 2020 | 5.4 Standar Tata Kelola | C1, C5, C6 | 17 |
| Lampiran_standar SPMI | 2024 | Lampiran Standar SPMI | C1, C2, C3, C4, C5, C6 | 5 |
| Lampiran PerBAN-PT 11 | 2025 | Peraturan BAN-PT No. 11 Tahun 2025 tentang Standar Unggul LAM INFOKOM | Tidak diketahui | 6 |
| Lampiran PerBAN-PT 39 | 2025 | Peraturan BAN-PT No. 39 Tahun 2025 tentang Kriteria Melampaui SN Dikti Prodi LAM INFOKOM | Tidak diketahui | 45 |

Total 255 halaman. Kalau jumlah halaman berbeda, laporkan, jangan dipaksa cocok.

**Khusus PerBAN-PT 39.** System message mengandalkan versi PDF yang memuat tulisan "Halaman dokumen asli". Kalau teks hasil unduhan tidak memuat tulisan itu, berarti Drive masih berisi versi lama. Jangan muat dokumen itu dulu, dan beri tahu saya untuk mengganti filenya di Drive.

### 4.5 Kolom baru di `chat_logs`

`session_id` (berindeks), `penyedia`, `model`, `jumlah_panggilan`, `jumlah_pencarian`, `token_masuk`, `token_keluar`, `percobaan` (JSON: model yang gagal dan alasannya), `potongan_diambil` (JSON: ID vektor, dokumen, halaman, skor). Baris lama dibiarkan `null`.

`potongan_diambil` dipakai untuk membedakan jawaban salah karena dokumennya tidak terambil atau karena model salah menyusun.

Memori hanya mengambil baris sukses dengan `sumber = chat`, `session_id` yang sama, **dan** `user_id` yang sama.

---

## 5. Tahap pengerjaan

### Tahap 0: amankan dan rencanakan
1. Baca file di bagian 3 dan JSON n8n di `docs/revisi/`. Kalau JSON tidak ada, berhenti dan minta filenya.
2. Cek `php -v`, `composer -V`, `git status`, dan ekstensi PHP `mbstring` serta `zlib`. Repo ini punya sekitar 70 perubahan yang belum di-commit, termasuk `ChatbotService` dan modul Pengujian.
3. Beri saya perintah untuk mencadangkan database MySQL, lalu tunggu saya menjalankannya.
4. Jalankan tes sekarang sebagai patokan, dan catat tes yang memang sudah gagal sebelum ada perubahan.
5. Tulis rencana singkat: file baru, file yang diubah, dan migrasi.

**BERHENTI 1.** Tunjukkan rencana dan baris `.env` yang harus saya isi. Minta izin untuk commit keadaan sekarang di `main`, lalu membuat branch `revisi-tanpa-n8n`.

### Tahap 1: cek semua layanan
1. Buat `config/chatbot.php`, `KlienLlm`, `KlienEmbedding`, dan `KlienPinecone`.
2. Buat perintah `php artisan chatbot:cek` yang melaporkan: kunci terisi atau kosong, dimensi dan metrik index Pinecone, namespace yang ada, satu embedding contoh, dan satu putaran tool lengkap (minta tool, terima hasil, jawab) untuk setiap model.
3. Ambil daftar model OpenRouter dari `https://openrouter.ai/api/v1/models`. Saring yang ID-nya berakhiran `:free`, mendukung `tools`, bukan buatan Google, dan konteksnya minimal 64 ribu token. Usulkan 3 model. Kandidat awal: `z-ai/glm-5.3:free` dan `nvidia/nemotron-3-ultra-550b-a55b:free`, kalau keduanya masih tersedia dan mendukung tool.

**BERHENTI 2.** Tunjukkan hasil `chatbot:cek` dan 3 model itu. Saya yang memilih. Kalau ada layanan yang gagal, jelaskan penyebabnya sebelum lanjut.

### Tahap 2: tanya-jawab di Laravel
1. Buat migrasi `chat_logs`, file prompt, `PencarianDokumen`, `MemoriPercakapan`, `PengelolaLlm`, dan `AgenAkreditasi`.
2. Ubah isi `ChatbotService::tanya()` supaya memakai `AgenAkreditasi`. Tambahkan saklar `CHATBOT_MESIN=laravel|n8n`, bawaan `n8n`, supaya bisa dibandingkan selama masa pindah.
3. Status tetap `success`, `error`, atau `timeout`, dan pesan gagal ke pengguna tetap sama.
4. Buat perintah `php artisan chatbot:tanya "pertanyaan" {--model=}` untuk mencoba dari terminal. Catat dengan `sumber = uji_manual` supaya tidak ikut terhitung di Status Sistem.
5. Tes: failover untuk setiap jenis kegagalan, pesan `assistant` dikirim kembali utuh, batas 5 putaran, batas 60 detik, memori tidak bocor antarpengguna, dan tautan asing dibuang.

### Tahap 3: pemuatan dokumen
1. Pasang `smalot/pdfparser`. Buat `unduh()` di `GoogleDriveService`, lalu `MetadataDokumen`, `PemuatDokumen`, dan migrasi `documents`.
2. Buat perintah `php artisan dokumen:muat {--semua} {--id=} {--cek}`. `--cek` hanya membaca dan melaporkan, tanpa menulis ke Pinecone.
3. Jalankan `--semua --cek`, lalu muat satu dokumen (1.6), lalu muat dokumen itu sekali lagi. Jumlah vektornya harus tetap sama.
4. Muat semua dokumen. Bandingkan jumlah vektor di namespace `laravel-v1` dengan jumlah potongan yang tercatat.

### Tahap 4: halaman Dokumen
1. Tambahkan kolom "Basis pengetahuan": Belum dimuat, Dimuat (tanggal, jumlah potongan), Perlu dimuat ulang, atau Gagal (alasannya).
2. Tambahkan tombol "Muat" per dokumen dan "Muat semua". Browser mengirim satu dokumen per permintaan, seperti pola `PengujianRunner`, jadi tidak perlu queue worker. Hanya Administrator.
3. Menghapus dokumen ikut menghapus vektornya. Kalau Pinecone gagal, dokumen tetap terhapus dan muncul peringatan.

**BERHENTI 3.** Ubah `CHATBOT_MESIN` ke `laravel` lewat saya. Beri saya 5 pertanyaan coba: satu bunyi standar, satu lintas dokumen, satu kriteria LAM INFOKOM, satu di luar cakupan, dan satu pertanyaan lanjutan yang butuh memori. Tunggu hasil percobaan saya.

### Tahap 5: Status Sistem dan Log Chatbot
1. Ganti cek `n8n` dengan `gemini`, `openrouter`, `pinecone`, dan `drive`. Cek memakai endpoint yang tidak menghasilkan token: `GET` daftar atau info model Gemini, `GET https://openrouter.ai/api/v1/key`, dan `describe_index_stats`.
2. Tampilkan sisa kuota harian OpenRouter dari `free_model_daily_requests` kalau tersedia.
3. Di Log Chatbot, tampilkan penyedia, model, token, dan tanda "memakai cadangan".

### Tahap 6: perbandingan model di halaman Pengujian
1. Saat memulai run, pilih "Seperti pengguna (dengan cadangan)" atau satu model tertentu. Simpan pilihannya di `test_runs` dan tampilkan di label run.
2. Run dengan satu model berjalan tanpa failover.
3. Kuota gratis dihitung per menit dan per hari. Beri jeda antarsoal yang bisa diatur (bawaan 15 detik), dan jangan masukkan jeda ini ke waktu respons. Kalau tetap kena 429, tunggu satu menit dan coba sekali lagi. Kalau masih gagal, hentikan run dengan pesan jelas, dan sediakan tombol "Lanjutkan" yang hanya mengirim soal yang belum terjawab. Percobaan yang gagal tetap ada di `chat_logs`.
4. Tambahkan tab "Perbandingan Model": model, penyedia, jumlah soal, jumlah gagal, TP, FP, FN, TN, precision, recall, F1, rata-rata waktu, rata-rata token, dan perkiraan biaya per 1.000 pertanyaan. Pakai `EvaluasiPengujian` yang sudah ada, jangan membuat rumus baru. Run yang belum selesai dinilai diberi tanda "belum lengkap".

### Tahap 7: lepas n8n
**BERHENTI 4.** Pastikan saya setuju chat versi Laravel sudah benar.
1. Hapus `CHATBOT_MESIN`, jalur webhook, `services.n8n`, kunci `N8N_*` di `.env.example`, `queryPinecone()`, dan tulisan "n8n" di tampilan serta komentar. Ganti nama `sessionIdN8n()`.
2. Simpan JSON workflow di `docs/arsip-n8n/` sebagai arsip iterasi 1.
3. Cari `n8n` di `app`, `config`, `resources`, dan `routes`. Hasilnya harus kosong.
4. Ingatkan saya untuk **menonaktifkan**, bukan menghapus, workflow di n8n, dan menghapus baris `N8N_*` dari `.env`.

### Tahap 8: uji dan bahan buku
1. Jalankan semua tes otomatis, lalu bandingkan dengan patokan Tahap 0.
2. Uji failover yang nyata tanpa mengubah `.env`: di satu jendela PowerShell, isi `$env:CHATBOT_MODEL_UTAMA` dan `$env:CHATBOT_MODEL_CADANGAN` dengan nama model yang tidak ada, lalu jalankan `chatbot:tanya`. OpenRouter harus menjawab, dan kedua kegagalan harus tercatat di kolom `percobaan`.
3. Buat `docs/RINGKASAN_REVISI.md` untuk bahan revisi buku, berisi:
   - tabel node n8n ke kelas Laravel;
   - diagram arsitektur, alur tanya-jawab, dan alur pemuatan dokumen dalam Mermaid;
   - kolom baru per tabel untuk ERD;
   - model, penyedia, suhu, dimensi dan metrik Pinecone, ukuran potongan, serta topK yang benar-benar dipakai;
   - system message final;
   - tabel uji Black Box dan White Box. Kolom hasil hanya diisi untuk yang benar-benar dijalankan;
   - keterbatasan: kuota harian gratis, isi permintaan paket gratis Gemini dipakai Google untuk mengembangkan produknya, dan daftar model gratis OpenRouter bisa berubah.
4. Tulis bahwa F1 0,86 dan UAT 4,26/4,10 adalah hasil iterasi 1 (versi n8n), bukan hasil sistem ini.

**BERHENTI 5.** Beri saya langkah menjalankan 20 pertanyaan uji untuk tiga model. Sebutkan perkiraan jumlah permintaan yang terpakai per model dari data `jumlah_panggilan`, supaya saya bisa membaginya per hari.

---

## 6. Selesai kalau

- [ ] Chat, Pengujian, dan pemuatan dokumen berjalan dengan n8n dimatikan.
- [ ] Ada dua penyedia LLM dari perusahaan berbeda, dan failover terbukti lewat tes serta percobaan nyata.
- [ ] Semua layanan LLM memakai paket gratis.
- [ ] Kartu Referensi dan pratinjau halaman tetap muncul.
- [ ] Memuat dokumen dua kali tidak menambah vektor.
- [ ] Data penelitian lama tidak berubah, dan dua tes angka buku tetap lulus.
- [ ] `docs/RINGKASAN_REVISI.md` lengkap, tanpa angka karangan.

Mulai dari Tahap 0.
