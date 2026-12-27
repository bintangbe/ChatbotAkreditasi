<?php

namespace Tests\Concerns;

/**
 * Membuat tabel yang dibutuhkan tes chatbot di SQLite memori.
 *
 * RefreshDatabase tidak bisa dipakai: migrasi 2026_11_05_000500 memakai
 * "ALTER TABLE ... MODIFY" yang khusus MySQL. Migrasi lama tidak boleh diubah,
 * jadi tes hanya menjalankan migrasi yang relevan. Database memori kosong lagi
 * di setiap tes karena aplikasi dibuat ulang.
 */
trait SkemaChatbot
{
    protected function siapkanSkema(): void
    {
        $this->artisan('migrate', ['--path' => [
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/0001_01_01_000001_create_cache_table.php',
            'database/migrations/2026_11_05_000100_create_periode_and_program_studi_tables.php',
            'database/migrations/2026_11_05_000200_create_roles_and_extend_users_tables.php',
            'database/migrations/2026_11_24_000100_create_documents_table.php',
            'database/migrations/2026_11_27_000100_create_chat_logs_table.php',
            'database/migrations/2026_11_27_000200_create_pengujian_chatbot_tables.php',
            'database/migrations/2026_12_22_100000_tambah_kolom_llm_ke_chat_logs.php',
            'database/migrations/2026_12_22_110000_tambah_kolom_basis_pengetahuan_ke_documents.php',
            'database/migrations/2026_12_22_120000_tambah_kolom_model_ke_test_runs.php',
            'database/migrations/2026_12_22_130000_tambah_kolom_berkas_lokal_ke_documents.php',
            'database/migrations/2026_12_26_100000_tambah_nama_dimuat_ke_documents.php',
        ]])->assertExitCode(0);
    }
}
