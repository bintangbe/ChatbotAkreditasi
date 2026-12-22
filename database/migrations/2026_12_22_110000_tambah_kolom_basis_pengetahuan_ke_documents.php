<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Status pemuatan dokumen ke basis pengetahuan (Pinecone). Semua nullable.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('drive_md5', 32)->nullable()->after('google_drive_link');   // md5 file di Drive saat sinkron terakhir
            $table->string('md5_dimuat', 32)->nullable()->after('drive_md5');          // md5 file yang terakhir berhasil dimuat
            $table->timestamp('dimuat_pada')->nullable()->after('md5_dimuat');
            $table->unsignedInteger('jumlah_potongan')->nullable()->after('dimuat_pada');
            $table->text('galat_muat')->nullable()->after('jumlah_potongan');         // alasan gagal muat terakhir
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['drive_md5', 'md5_dimuat', 'dimuat_pada', 'jumlah_potongan', 'galat_muat']);
        });
    }
};
