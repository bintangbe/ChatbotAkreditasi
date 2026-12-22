<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Status baca notifikasi "Update Informasi Keterbaruan Referensi" milik pengguna yang login. */
class NotifikasiController extends Controller
{
    /** Dipanggil saat panel lonceng dibuka (fetch) atau dari tombol "Tandai semua dibaca". */
    public function bacaSemua(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : back();
    }
}
