<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Pengaturan > Pengguna & Peran (CRUD pengguna lewat web, khusus administrator).
 *
 * Lapisan proteksi: (1) route middleware peran:administrator di routes/web.php,
 * (2) middleware controller "can:kelola-pengguna" (Gate di AppServiceProvider).
 */
class PenggunaController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:kelola-pengguna')];
    }

    public function index()
    {
        return view('pengaturan.pengguna', [
            'users' => User::with('roles')->orderBy('name')->paginate(25),
            'roles' => Role::withCount('users')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('tambah', [
            'name'     => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')],
            'email'    => ['required', 'string', 'email', 'max:200', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'role'     => ['required', Rule::exists('roles', 'kode')],
        ], $this->pesan());

        // Isian program studi sudah dihapus dari form: non-administrator otomatis memakai prodi bawaan (S1 Sistem Informasi)
        $prodiId = $data['role'] !== 'administrator' ? $this->prodiDefault() : null;

        try {
            DB::transaction(function () use ($data, $prodiId) {
                $user = User::create([
                    'name'     => $data['name'],
                    'username' => $data['username'],
                    'email'    => $data['email'],
                    'password' => Hash::make($data['password']),
                    'prodi_id' => $prodiId,
                    'is_aktif' => true,
                ]);

                $user->roles()->sync([Role::where('kode', $data['role'])->value('id')]);
            });
        } catch (Throwable $e) {
            Log::error('Tambah pengguna gagal: ' . $e->getMessage(), ['exception' => $e]);

            return back()
                ->withInput($request->except('password'))
                ->withErrors(['name' => $this->pesanGagal('Pengguna gagal ditambahkan. Silakan coba lagi.', $e)], 'tambah');
        }

        return redirect()->route('pengaturan.pengguna')->with('sukses', 'Pengguna "' . $data['name'] . '" berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validateWithBag('ubah', [
            'edit_name'     => ['required', 'string', 'max:255'],
            'edit_username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user->id)],
            'edit_email'    => ['required', 'string', 'email', 'max:200', Rule::unique('users', 'email')->ignore($user->id)],
            'password'      => ['nullable', 'string', 'min:8', 'max:100'],
            'edit_role'     => ['required', Rule::exists('roles', 'kode')],
        ], $this->pesan('edit_'));

        // Pengaman: administrator tidak boleh menurunkan perannya sendiri (bisa terkunci dari sistem)
        if ($user->is($request->user()) && $data['edit_role'] !== 'administrator') {
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['edit_role' => 'Anda tidak dapat mengubah peran akun Anda sendiri dari Administrator.'], 'ubah');
        }

        try {
            DB::transaction(function () use ($user, $data) {
                $atribut = [
                    'name'     => $data['edit_name'],
                    'username' => $data['edit_username'],
                    'email'    => $data['edit_email'],
                ];

                // Prodi tidak lagi diisi lewat form: yang sudah ada dibiarkan,
                // non-administrator yang belum punya prodi diberi prodi bawaan.
                if ($user->prodi_id === null && $data['edit_role'] !== 'administrator') {
                    $atribut['prodi_id'] = $this->prodiDefault();
                }

                // Password hanya diganti bila diisi
                if (!empty($data['password'])) {
                    $atribut['password'] = Hash::make($data['password']);
                }

                $user->update($atribut);
                $user->roles()->sync([Role::where('kode', $data['edit_role'])->value('id')]);
            });
        } catch (Throwable $e) {
            Log::error("Ubah pengguna #{$user->id} gagal: " . $e->getMessage(), ['exception' => $e]);

            return back()
                ->withInput($request->except('password'))
                ->withErrors(['edit_name' => $this->pesanGagal('Pengguna gagal diperbarui. Silakan coba lagi.', $e)], 'ubah');
        }

        return redirect()->route('pengaturan.pengguna')->with('sukses', 'Pengguna "' . $data['edit_name'] . '" berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        // Pengaman: akun yang sedang dipakai login tidak boleh dihapus
        if ($user->is($request->user())) {
            return back()->withErrors(['hapus' => 'Anda tidak dapat menghapus akun yang sedang Anda gunakan.']);
        }

        $nama = $user->name;

        try {
            DB::transaction(function () use ($user) {
                $user->roles()->detach();

                // Soft delete menjaga riwayat/relasi data (created_by, log, dsb.). Username & email
                // dilepas dulu agar bisa dipakai lagi oleh pengguna baru (kolomnya bersifat unik).
                $user->forceFill([
                    'username' => Str::limit($user->username, 80, '') . '~del' . $user->id,
                    'email'    => 'del' . $user->id . '~' . $user->email,
                    'is_aktif' => false,
                ])->save();

                $user->delete();
            });
        } catch (Throwable $e) {
            Log::error("Hapus pengguna #{$user->id} gagal: " . $e->getMessage(), ['exception' => $e]);

            return back()->withErrors(['hapus' => $this->pesanGagal('Pengguna gagal dihapus, data tidak diubah. Silakan coba lagi.', $e)]);
        }

        return redirect()->route('pengaturan.pengguna')->with('sukses', 'Pengguna "' . $nama . '" berhasil dihapus.');
    }

    /** ID prodi bawaan untuk non-administrator: S1 Sistem Informasi. */
    private function prodiDefault(): ?int
    {
        $id = ProgramStudi::where('kode', 'S1-SI-SBY')->value('id')
            ?? ProgramStudi::where('jenjang', 'S1')->where('nama', 'Sistem Informasi')->value('id');

        return $id ? (int) $id : null;
    }

    /** Pesan validasi Bahasa Indonesia. $p = awalan nama field ('' untuk tambah, 'edit_' untuk ubah). */
    private function pesan(string $p = ''): array
    {
        return [
            "{$p}name.required"     => 'Nama lengkap wajib diisi.',
            "{$p}name.max"          => 'Nama lengkap maksimal 255 karakter.',
            "{$p}username.required" => 'Username wajib diisi.',
            "{$p}username.max"      => 'Username maksimal 100 karakter.',
            "{$p}username.regex"    => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan strip.',
            "{$p}username.unique"   => 'Username sudah dipakai pengguna lain.',
            "{$p}email.required"    => 'Email wajib diisi.',
            "{$p}email.email"       => 'Format email tidak valid.',
            "{$p}email.max"         => 'Email maksimal 200 karakter.',
            "{$p}email.unique"      => 'Email sudah dipakai pengguna lain.',
            "password.required"      => 'Password wajib diisi.',
            "password.min"           => 'Password minimal 8 karakter.',
            "password.max"           => 'Password maksimal 100 karakter.',
            "{$p}role.required"     => 'Peran wajib dipilih.',
            "{$p}role.exists"       => 'Peran yang dipilih tidak valid.',
        ];
    }

    private function pesanGagal(string $pesan, Throwable $e): string
    {
        return config('app.debug') ? $pesan . ' (' . $e->getMessage() . ')' : $pesan;
    }
}
