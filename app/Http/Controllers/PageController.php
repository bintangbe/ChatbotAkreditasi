<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\StatusSistem;
use Illuminate\Http\Request;

class PageController extends Controller
{
    /** Halaman awal: administrator melihat Status Sistem, peran lain langsung ke Tanya Asisten AI. */
    public function dashboard(Request $request, StatusSistem $status)
    {
        return match ($request->user()->peranUtama()) {
            'administrator' => $this->statusSistem($request, $status),
            'kaprodi', 'tim_akreditasi', 'tim_gkm' => redirect()->route('asisten-ai'),
            default         => view('beranda.tanpa-peran'),
        };
    }

    // §6.1 — Status Sistem
    private function statusSistem(Request $request, StatusSistem $status)
    {
        // ?cek_ulang=1 -> abaikan cache 3 menit dan cek koneksi sekarang
        if ($request->boolean('cek_ulang')) {
            $status->kesehatanKoneksi(segarkan: true);

            return redirect()->route('dashboard');
        }

        return view('beranda.administrator', [
            'penggunaAktif' => User::where('is_aktif', true)->count(),
            'penggunaTotal' => User::count(),
            'basis'         => $status->basisPengetahuan(),
            'koneksi'       => $status->kesehatanKoneksi(),
            'chat'          => $status->aktivitasChatbot(),
            'uji'           => $status->pengujianTerakhir(),
        ]);
    }

    // Halaman menu yang belum dibangun (lihat config/siakred.php)
    public function placeholder(Request $request)
    {
        return view('pages.placeholder', [
            'judul' => $request->route()->defaults['judul'] ?? 'Halaman',
            'grup'  => $request->route()->defaults['grup'] ?? null,
        ]);
    }
}