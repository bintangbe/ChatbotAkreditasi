<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Daftar dokumen dibaca sekali per permintaan (lihat DaftarDokumen)
        $this->app->scoped(\App\Services\DaftarDokumen::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Batas pertanyaan Asisten AI per pengguna (config/chatbot.php 'batas_chat')
        RateLimiter::for('chat', function (Request $request) {
            $id = $request->user()?->id ?? $request->ip();
            $tolak = fn (string $pesan) => fn ($req, array $headers) => response()->json(['message' => $pesan], 429, $headers);

            return [
                Limit::perMinute((int) config('chatbot.batas_chat.per_menit', 10))->by('chat-menit:' . $id)
                    ->response($tolak('Terlalu banyak pertanyaan dalam satu menit. Tunggu sebentar, lalu coba lagi.')),
                Limit::perDay((int) config('chatbot.batas_chat.per_hari', 200))->by('chat-hari:' . $id)
                    ->response($tolak('Batas pertanyaan harian Anda sudah tercapai. Silakan lanjutkan besok.')),
            ];
        });

        // Manajemen dokumen (unggah, ganti, hapus, muat): hanya peran administrator.
        // Dipakai oleh middleware 'can:kelola-dokumen' (DocumentController) dan @can di Blade.
        Gate::define('kelola-dokumen', fn (User $user) => $user->hasRole('administrator'));

        // Manajemen pengguna (tambah/ubah/hapus): hanya peran administrator.
        Gate::define('kelola-pengguna', fn (User $user) => $user->hasRole('administrator'));
    }
}
