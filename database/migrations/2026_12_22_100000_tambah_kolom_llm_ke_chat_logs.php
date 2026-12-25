<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rincian jawaban versi Laravel. Semua nullable: baris lama (versi n8n) dibiarkan null.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_logs', function (Blueprint $table) {
            $table->string('session_id', 150)->nullable()->after('sumber');
            $table->string('penyedia', 30)->nullable()->after('versi_prompt');   // gemini | openrouter
            $table->string('model', 150)->nullable()->after('penyedia');         // model yang menjawab
            $table->unsignedSmallInteger('jumlah_panggilan')->nullable()->after('model'); // panggilan LLM, termasuk yang gagal
            $table->unsignedSmallInteger('jumlah_pencarian')->nullable()->after('jumlah_panggilan');
            $table->unsignedInteger('token_masuk')->nullable()->after('jumlah_pencarian');
            $table->unsignedInteger('token_keluar')->nullable()->after('token_masuk');
            $table->json('percobaan')->nullable()->after('token_keluar');        // model yang gagal dan alasannya
            $table->json('potongan_diambil')->nullable()->after('percobaan');    // ID vektor, dokumen, halaman, skor

            $table->index('session_id');
        });
    }

    public function down(): void
    {
        Schema::table('chat_logs', function (Blueprint $table) {
            $table->dropIndex(['session_id']);
            $table->dropColumn([
                'session_id', 'penyedia', 'model', 'jumlah_panggilan', 'jumlah_pencarian',
                'token_masuk', 'token_keluar', 'percobaan', 'potongan_diambil',
            ]);
        });
    }
};
