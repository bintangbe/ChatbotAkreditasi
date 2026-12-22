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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Manajemen dokumen Google Drive: hanya peran administrator.
        // Dipakai oleh middleware 'can:kelola-dokumen' (DocumentController) dan @can di Blade.
        Gate::define('kelola-dokumen', fn (User $user) => $user->hasRole('administrator'));

        // Manajemen pengguna (tambah/ubah/hapus): hanya peran administrator.
        Gate::define('kelola-pengguna', fn (User $user) => $user->hasRole('administrator'));
    }
}
