<?php

namespace App\Http\Controllers;

use App\Models\ChatLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Log Chatbot: riwayat tanya-jawab Asisten AI beserta status, durasi, rujukan, model, dan token. */
class ChatLogController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'status'  => ['nullable', 'in:success,error,timeout'],
            'sumber'  => ['nullable', 'in:chat,uji_akurasi,uji_reliabilitas,uji_manual'],
            'q'       => ['nullable', 'string', 'max:200'],
            'dari'    => ['nullable', 'date'],
            'sampai'  => ['nullable', 'date'],
        ]);

        $query = ChatLog::query()
            ->when($filter['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['sumber'] ?? null, fn ($q, $v) => $q->where('sumber', $v))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('pertanyaan', 'like', '%' . addcslashes($v, '%_\\') . '%'))
            ->when($filter['dari'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($filter['sampai'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()));

        // Ringkasan dihitung dari hasil filter yang sama
        $ringkasan = (clone $query)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as sukses")
            ->selectRaw("SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) as gagal")
            ->selectRaw("SUM(CASE WHEN status = 'timeout' THEN 1 ELSE 0 END) as timeout")
            ->selectRaw("AVG(CASE WHEN status = 'success' THEN durasi_ms END) as rata_durasi")
            ->selectRaw("AVG(CASE WHEN status = 'success' THEN jumlah_rujukan END) as rata_rujukan")
            ->first();

        $log = $query->with('user')
            ->latest('created_at')->latest('id')
            ->paginate(30)->withQueryString();

        return view('chat-log.index', [
            'log'       => $log,
            'filter'    => $filter,
            'ringkasan' => $ringkasan,
            'users'     => User::withTrashed()->whereIn('id', ChatLog::whereNotNull('user_id')->distinct()->select('user_id'))
                ->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
