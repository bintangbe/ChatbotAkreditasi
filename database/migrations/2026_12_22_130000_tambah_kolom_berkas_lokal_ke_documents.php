<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PDF disimpan di penyimpanan privat server, bukan Google Drive. Nullable: diisi saat file dipindahkan/diunggah.
// google_drive_id tetap dipakai sebagai kunci dokumen (nama kolom lama), supaya ID vektor dan tautan tidak berubah.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('path_berkas', 255)->nullable()->after('google_drive_link'); // relatif terhadap disk "local"
            $table->string('md5_berkas', 32)->nullable()->after('path_berkas');         // md5 file yang tersimpan
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['path_berkas', 'md5_berkas']);
        });
    }
};
