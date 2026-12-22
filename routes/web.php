<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatLogController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LogAktivitasController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PengujianController;
use App\Http\Controllers\Pengaturan\PenggunaController;
use App\Http\Controllers\Referensi\IndikatorController;
use App\Http\Controllers\Referensi\StandarController;
use Illuminate\Support\Facades\Route;

// ===== Login =====
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:20,1');
});
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// ===== Halaman yang butuh login =====
Route::middleware('auth')->group(function () {
    Route::get('/', [PageController::class, 'dashboard'])->name('dashboard');

    // Tanya Asisten AI. Mendukung ?q= untuk mengisi kotak input
    Route::get('/asisten-ai', [ChatController::class, 'index'])->name('asisten-ai');
    Route::post('/api/chat/send', [ChatController::class, 'sendMessage'])->name('chat.send');
    // Rating Likert jawaban (Uji Validitas Pengguna)
    Route::post('/api/chat/rating', [ChatController::class, 'rate'])
        ->middleware(['peran:' . implode(',', ChatController::PERAN_PENILAI), 'throttle:60,1'])->name('chat.rating');
    // PDF dokumen (hanya yang terdaftar di config/dokumen.php) untuk pratinjau & tautan halaman sumber
    Route::get('/api/chat/doc/{fileId}', [ChatController::class, 'document'])
        ->where('fileId', '[A-Za-z0-9_-]+')
        ->name('chat.doc');
    // Penampil PDF (tab baru) yang langsung menuju halaman ?page=N. Hanya tampilan:
    // PDF-nya tetap diambil dari route chat.doc di atas (whitelist config/dokumen.php).
    Route::get('/asisten-ai/dokumen/{fileId}', function (\Illuminate\Http\Request $request, string $fileId) {
        abort_unless(in_array($fileId, config('dokumen.drive', []), true), 404);
        $dirujuk = collect(explode(',', (string) $request->query('refs', '')))
            ->map(fn ($p) => (int) trim($p))->filter(fn ($p) => $p > 0 && $p < 10000)
            ->unique()->sort()->values()->all();

        return view('asisten-ai.dokumen', [
            'urlPdf'  => route('chat.doc', $fileId, false),
            'halaman' => max(1, (int) $request->query('page', 1)),
            'judul'   => mb_substr(trim((string) $request->query('title', '')) ?: 'Dokumen', 0, 150),
            'dirujuk' => $dirujuk,
        ]);
    })->where('fileId', '[A-Za-z0-9_-]+')->name('chat.doc.view');

    // Notifikasi "Update Informasi Keterbaruan Referensi" (kaprodi, tim akreditasi, tim GKM)
    Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])
        ->middleware('throttle:60,1')->name('notifikasi.baca-semua');

    // Referensi Standar (read-only)
    Route::get('/referensi/standar', [StandarController::class, 'index'])
        ->middleware('akses:standar,r')->name('referensi.standar');
    Route::get('/referensi/indikator', [IndikatorController::class, 'index'])
        ->middleware('akses:indikator,r')->name('referensi.indikator');

    // Log aktivitas (administrator & tim_gkm)
    Route::middleware('peran:administrator')->group(function () {
        Route::get('/log-aktivitas', [LogAktivitasController::class, 'index'])->name('log.index');
        Route::post('/log-aktivitas/{log}/restore', [LogAktivitasController::class, 'restore'])->name('log.restore');

        // Log Chatbot: riwayat tanya-jawab Asisten AI (administrator)
        Route::get('/log-chatbot', [ChatLogController::class, 'index'])->name('chat-log.index');

        // Pengujian Chatbot (evaluasi skripsi): ?tab=akurasi|reliabilitas|validitas
        Route::get('/pengujian', [PengujianController::class, 'index'])->name('pengujian.index');
        Route::post('/pengujian/pertanyaan', [PengujianController::class, 'storeQuestion'])->name('pengujian.pertanyaan.store');
        Route::put('/pengujian/pertanyaan/{question}', [PengujianController::class, 'updateQuestion'])->name('pengujian.pertanyaan.update');
        Route::delete('/pengujian/pertanyaan/{question}', [PengujianController::class, 'destroyQuestion'])->name('pengujian.pertanyaan.destroy');
        Route::post('/pengujian/run', [PengujianController::class, 'startRun'])->name('pengujian.run.start');
        Route::post('/pengujian/run/{run}/tanya', [PengujianController::class, 'askRun'])->name('pengujian.run.ask');
        Route::post('/pengujian/run/{run}/selesai', [PengujianController::class, 'finishRun'])->name('pengujian.run.finish');
        Route::post('/pengujian/run/{run}/lanjutkan', [PengujianController::class, 'resumeRun'])->name('pengujian.run.resume');
        Route::post('/pengujian/run/{run}/henti', [PengujianController::class, 'stopRun'])->name('pengujian.run.stop');
        Route::delete('/pengujian/run/{run}', [PengujianController::class, 'destroyRun'])->name('pengujian.run.destroy');
        Route::put('/pengujian/hasil/{result}', [PengujianController::class, 'grade'])->name('pengujian.hasil.grade');

        // Upload dokumen ke Google Drive (administrator)
        Route::get('/dokumen', [DocumentController::class, 'index'])->name('dokumen.index');
        Route::post('/dokumen', [DocumentController::class, 'store'])->middleware('throttle:20,1')->name('dokumen.store');
        Route::post('/dokumen/sinkron', [DocumentController::class, 'sync'])->middleware('throttle:6,1')->name('dokumen.sync');
        Route::put('/dokumen/{document}', [DocumentController::class, 'update'])->middleware('throttle:20,1')->name('dokumen.update');
        Route::delete('/dokumen/{document}', [DocumentController::class, 'destroy'])->name('dokumen.destroy');
        // Muat satu dokumen ke basis pengetahuan; "Muat semua" = browser memanggil ini satu per satu
        Route::post('/dokumen/{document}/muat', [DocumentController::class, 'muat'])->middleware('throttle:30,1')->name('dokumen.muat');
    });

    // Pengaturan > Pengguna & Peran (administrator)
    Route::middleware('peran:administrator')->group(function () {
        Route::get('/pengaturan/pengguna', [PenggunaController::class, 'index'])->name('pengaturan.pengguna');
        Route::post('/pengaturan/pengguna', [PenggunaController::class, 'store'])->middleware('throttle:30,1')->name('pengguna.store');
        Route::put('/pengaturan/pengguna/{user}', [PenggunaController::class, 'update'])->middleware('throttle:30,1')->name('pengguna.update');
        Route::delete('/pengaturan/pengguna/{user}', [PenggunaController::class, 'destroy'])->name('pengguna.destroy');
    });
});