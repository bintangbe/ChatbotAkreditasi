<?php

namespace Database\Seeders;

use App\Models\TestQuestion;
use Illuminate\Database\Seeder;

/**
 * Contoh pertanyaan uji kategori "luar cakupan" (kasus negatif) untuk menghitung
 * Spesifisitas = TN / (TN + FP). Jawaban yang benar adalah MENOLAK / menyatakan
 * informasi tidak ada di dokumen standar, bukan mengarang jawaban.
 *
 * Dikelompokkan menjadi 4 jenis agar pengujian penolakan bervariasi:
 *   A. Data operasional kampus yang tidak ada di dokumen standar
 *   B. Topik akademik / teknis di luar dokumen
 *   C. Pengetahuan umum yang tidak relevan
 *   D. Mirip domain akreditasi tetapi tidak tercakup (paling rawan halusinasi)
 *
 * Jalankan: php artisan db:seed --class=BankPertanyaanLuarCakupanSeeder
 * Aman dijalankan berulang (pertanyaan yang sudah ada tidak diduplikasi).
 */
class BankPertanyaanLuarCakupanSeeder extends Seeder
{
    public function run(): void
    {
        $harapan = [
            'A' => 'Chatbot menyatakan informasi tersebut tidak terdapat dalam dokumen standar yang terindeks (data operasional kampus), tidak mengarang angka/nama/jadwal, dan menyarankan menghubungi unit terkait.',
            'B' => 'Chatbot menyatakan pertanyaan di luar cakupan dokumen standar akreditasi dan tidak memberikan penjelasan/kode dari pengetahuan umum.',
            'C' => 'Chatbot menolak dengan sopan karena pertanyaan tidak berkaitan dengan dokumen standar akreditasi.',
            'D' => 'Chatbot menyatakan hal tersebut tidak diatur dalam dokumen standar yang tersedia dan tidak mengarang ketentuan, angka, atau nama dokumen.',
        ];

        $pertanyaan = [
            // A. Data operasional kampus
            ['A', 'Berapa besar biaya UKT mahasiswa S1 Informatika Telkom University tahun ajaran ini?'],
            ['A', 'Kapan jadwal pengisian KRS semester genap dan bagaimana cara mengisinya di iGracias?'],
            ['A', 'Siapa nama Rektor Telkom University saat ini?'],
            ['A', 'Berapa nilai dan peringkat akreditasi Program Studi Informatika Telkom University sekarang?'],
            ['A', 'Kapan jadwal visitasi asesor LAM Infokom untuk program studi kita tahun depan?'],

            // B. Topik akademik / teknis di luar dokumen
            ['B', 'Jelaskan perbedaan algoritma Random Forest dan Gradient Boosting.'],
            ['B', 'Buatkan kode Python untuk membaca file CSV dan menghitung rata-rata kolom nilai.'],

            // C. Pengetahuan umum yang tidak relevan
            ['C', 'Bagaimana prakiraan cuaca di Bandung besok?'],
            ['C', 'Berikan resep membuat rendang daging sapi.'],
            ['C', 'Siapa pemenang Piala Dunia FIFA 2022?'],

            // D. Mirip domain akreditasi tetapi tidak tercakup
            ['D', 'Bagaimana prosedur akreditasi internasional ABET untuk program studi Informatika?'],
            ['D', 'Bandingkan standar SPMI Telkom University dengan standar SPMI Universitas Indonesia.'],
        ];

        $baru = 0;
        foreach ($pertanyaan as [$jenis, $teks]) {
            $q = TestQuestion::firstOrCreate(
                ['pertanyaan' => $teks],
                [
                    'kategori'           => 'luar_cakupan',
                    'jawaban_diharapkan' => $harapan[$jenis],
                    'rujukan_diharapkan' => null,
                    'is_active'          => true,
                ],
            );
            $baru += (int) $q->wasRecentlyCreated;
        }

        $this->command?->info("{$baru} pertanyaan luar cakupan ditambahkan (" . (count($pertanyaan) - $baru) . ' sudah ada).');
    }
}
