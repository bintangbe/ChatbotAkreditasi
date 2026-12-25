<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pengujian Chatbot (evaluasi skripsi): bank pertanyaan, run uji, hasil, dan rating Likert pengguna
return new class extends Migration
{
    public function up(): void
    {
        // Membedakan chat sungguhan dari pertanyaan yang dikirim oleh modul pengujian
        Schema::table('chat_logs', function (Blueprint $table) {
            $table->string('sumber', 20)->default('chat')->after('user_id'); // chat | uji_akurasi | uji_reliabilitas
            $table->index('sumber');
        });

        Schema::create('test_questions', function (Blueprint $table) {
            $table->id();
            $table->text('pertanyaan');
            $table->enum('kategori', ['dalam_cakupan', 'lintas_dokumen', 'luar_cakupan']);
            $table->text('jawaban_diharapkan')->nullable();
            $table->text('rujukan_diharapkan')->nullable();   // satu dokumen per baris
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'kategori']);
        });

        // Satu kali eksekusi pengujian (sekumpulan pertanyaan yang dikirim berurutan)
        Schema::create('test_runs', function (Blueprint $table) {
            $table->id();
            $table->enum('jenis', ['akurasi', 'reliabilitas']);
            $table->foreignId('test_question_id')->nullable()->constrained('test_questions')->nullOnDelete(); // reliabilitas
            $table->string('mode', 20)->nullable();            // reliabilitas: ulang | parafrase
            $table->unsignedSmallInteger('jumlah_rencana')->default(0);
            $table->string('versi_prompt', 50)->nullable();
            $table->foreignId('dijalankan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('selesai_pada')->nullable();
            $table->timestamps();

            $table->index(['jenis', 'created_at']);
        });

        Schema::create('test_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_run_id')->constrained('test_runs')->cascadeOnDelete();
            $table->foreignId('test_question_id')->constrained('test_questions')->restrictOnDelete();
            $table->foreignId('chat_log_id')->nullable()->constrained('chat_logs')->nullOnDelete();
            $table->text('pertanyaan_dikirim');                // bisa berbeda dari bank (parafrase)
            $table->longText('jawaban_aktual')->nullable();
            $table->json('rujukan_aktual')->nullable();
            $table->string('status', 20);                      // success | error | timeout
            $table->unsignedInteger('durasi_ms')->default(0);
            // null = belum dinilai
            $table->unsignedTinyInteger('skor_akurasi')->nullable();           // kasus positif: jawaban benar
            $table->unsignedTinyInteger('skor_spesifisitas')->nullable();      // kasus negatif: menolak dengan tepat
            $table->unsignedTinyInteger('skor_ketepatan_rujukan')->nullable(); // kasus positif: rujukan sesuai
            $table->text('catatan')->nullable();
            $table->foreignId('dinilai_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dinilai_pada')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_log_id')->constrained('chat_logs')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('skor_relevansi');     // 1–5
            $table->unsignedTinyInteger('skor_kejelasan');     // 1–5
            $table->unsignedTinyInteger('skor_rujukan');       // 1–5
            $table->text('komentar')->nullable();
            $table->timestamps();

            $table->unique(['chat_log_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_ratings');
        Schema::dropIfExists('test_results');
        Schema::dropIfExists('test_runs');
        Schema::dropIfExists('test_questions');

        Schema::table('chat_logs', function (Blueprint $table) {
            $table->dropIndex(['sumber']);
            $table->dropColumn('sumber');
        });
    }
};
