{{--
    Isian pengguna dipakai bersama dialog Tambah ($p = '') dan Ubah ($p = 'edit_').
    $bag = nama error bag ('tambah' | 'ubah'); $roles dari controller.
    Password tidak pernah diisi ulang dari old() agar tidak ikut tersimpan di sesi.
--}}
@php
    $kolom = 'w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-[15px] focus:outline-none focus:ring-2 focus:ring-brand-300 focus:border-brand-500';
    $bagErr = $errors->getBag($bag);
@endphp

<div class="px-5 py-5 space-y-4">
    <div>
        <label for="f-{{ $p }}name" class="block text-sm font-medium text-gray-700 mb-1">Nama lengkap</label>
        <input id="f-{{ $p }}name" name="{{ $p }}name" type="text" maxlength="255" required value="{{ old($p . 'name') }}" class="{{ $kolom }}">
        @if ($m = $bagErr->first($p . 'name'))<p data-err class="mt-1 text-sm text-brand-700">{{ $m }}</p>@endif
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="f-{{ $p }}username" class="block text-sm font-medium text-gray-700 mb-1">Username</label>
            <input id="f-{{ $p }}username" name="{{ $p }}username" type="text" maxlength="100" required autocomplete="off"
                   value="{{ old($p . 'username') }}" class="{{ $kolom }}">
            @if ($m = $bagErr->first($p . 'username'))<p data-err class="mt-1 text-sm text-brand-700">{{ $m }}</p>@endif
        </div>
        <div>
            <label for="f-{{ $p }}email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
            <input id="f-{{ $p }}email" name="{{ $p }}email" type="email" maxlength="200" required autocomplete="off"
                   value="{{ old($p . 'email') }}" class="{{ $kolom }}">
            @if ($m = $bagErr->first($p . 'email'))<p data-err class="mt-1 text-sm text-brand-700">{{ $m }}</p>@endif
        </div>
    </div>

    <div>
        <label for="f-{{ $p }}password" class="block text-sm font-medium text-gray-700 mb-1">
            @if ($p === '') Password @else Password baru <span class="font-normal text-gray-400">(opsional)</span> @endif
        </label>
        <input id="f-{{ $p }}password" name="password" type="password" minlength="8" maxlength="100" autocomplete="new-password"
               @if ($p === '') required @endif class="{{ $kolom }}">
        <p class="mt-1 text-[13px] text-gray-500">
            @if ($p === '') Minimal 8 karakter. @else Kosongkan jika tidak ingin mengubah password. Jika diisi, minimal 8 karakter. @endif
        </p>
        @if ($m = $bagErr->first('password'))<p data-err class="mt-1 text-sm text-brand-700">{{ $m }}</p>@endif
    </div>

    <div>
        <div>
            <label for="f-{{ $p }}role" class="block text-sm font-medium text-gray-700 mb-1">Peran</label>
            <select id="f-{{ $p }}role" name="{{ $p }}role" required class="{{ $kolom }} bg-white">
                <option value="">Pilih peran…</option>
                @foreach ($roles as $r)
                    <option value="{{ $r->kode }}" @selected(old($p . 'role') === $r->kode)>{{ $r->nama }} ({{ $r->kode }})</option>
                @endforeach
            </select>
            @if ($m = $bagErr->first($p . 'role'))<p data-err class="mt-1 text-sm text-brand-700">{{ $m }}</p>@endif
        </div>
    </div>
</div>
