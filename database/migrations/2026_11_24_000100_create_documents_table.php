<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Riwayat dokumen yang diunggah admin ke Google Drive
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->string('file_name', 255);                 // nama file asli saat diunggah
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->default(0); // byte
            $table->string('google_drive_id', 100)->unique();
            $table->string('google_drive_link', 500);         // webViewLink
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
