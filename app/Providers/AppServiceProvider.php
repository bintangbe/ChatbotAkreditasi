<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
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
        // Manajemen dokumen (unggah, ganti, hapus, muat): hanya peran administrator.
        // Dipakai oleh middleware 'can:kelola-dokumen' (DocumentController) dan @can di Blade.
        Gate::define('kelola-dokumen', fn (User $user) => $user->hasRole('administrator'));

        // Manajemen pengguna (tambah/ubah/hapus): hanya peran administrator.
        Gate::define('kelola-pengguna', fn (User $user) => $user->hasRole('administrator'));
    }
}
