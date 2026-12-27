<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Nama file saat dokumen terakhir dimuat ke Pinecone. Judul di jawaban chatbot berasal dari nama ini,
// jadi kalau nama file diubah, dokumen perlu dimuat ulang.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('nama_dimuat')->nullable()->after('md5_dimuat');
        });

        DB::table('documents')->whereNotNull('md5_dimuat')->update(['nama_dimuat' => DB::raw('file_name')]);
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('nama_dimuat');
        });
    }
};
