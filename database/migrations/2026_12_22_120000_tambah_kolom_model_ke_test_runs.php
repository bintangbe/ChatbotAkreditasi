<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Perbandingan model di halaman Pengujian. Semua nullable: run lama (versi n8n) dibiarkan null.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_runs', function (Blueprint $table) {
            $table->string('mesin', 20)->nullable()->after('versi_prompt');        // n8n | laravel (null = run lama, n8n)
            $table->string('model_uji', 150)->nullable()->after('mesin');          // null = seperti pengguna (dengan cadangan)
            $table->unsignedSmallInteger('jeda_detik')->nullable()->after('model_uji'); // jeda antarsoal, tidak masuk waktu respons
            $table->json('rencana_soal')->nullable()->after('jeda_detik');        // urutan soal, untuk tombol Lanjutkan
            $table->text('catatan_henti')->nullable()->after('selesai_pada');     // alasan run berhenti di tengah (mis. kuota)
        });
    }

    public function down(): void
    {
        Schema::table('test_runs', function (Blueprint $table) {
            $table->dropColumn(['mesin', 'model_uji', 'jeda_detik', 'rencana_soal', 'catatan_henti']);
        });
    }
};
