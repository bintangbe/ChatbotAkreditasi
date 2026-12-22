<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Catatan setiap tanya-jawab Asisten AI (request ke n8n beserta hasilnya)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('pertanyaan');
            $table->longText('jawaban')->nullable();
            $table->enum('status', ['success', 'error', 'timeout']);
            $table->unsignedInteger('durasi_ms')->default(0);         // waktu respons n8n
            $table->unsignedInteger('jumlah_rujukan')->default(0);    // jumlah rujukan unik di jawaban
            $table->json('rujukan_terdeteksi')->nullable();           // daftar dokumen/pasal yang dikutip
            $table->string('versi_prompt', 50)->nullable()->default('v1.0');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_logs');
    }
};
