<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Masuk · SIAKRED</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = {
    theme: { extend: {
        fontFamily: { sans: ['"Instrument Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
        colors: { brand: { 50: '#FFF7F8', 100: '#FDECEE', 200: '#F6C6CB', 500: '#D7263D', 600: '#7A0C12', 700: '#5E0A0E', 800: '#7A0C12' } }
    } }
}
</script>
<style>
    /* Merah tua bermotif (sama dengan .facet-bg di layouts/app.blade.php):
       bidang segitiga besar + tekstur belah ketupat halus */
    .facet-bg {
        background-color: #7A0C12;
        background-image:
            linear-gradient(150deg, rgba(255,255,255,.07) 0 260px, transparent 260px 100%),
            linear-gradient(32deg, transparent 0 60%, rgba(255,255,255,.05) 60% 80%, transparent 80% 100%),
            linear-gradient(115deg, transparent 0 44%, rgba(0,0,0,.14) 44% 62%, transparent 62% 100%),
            linear-gradient(200deg, transparent 0 76%, rgba(0,0,0,.10) 76% 100%),
            linear-gradient(330deg, rgba(255,255,255,.04) 0 22%, transparent 22% 100%),
            repeating-linear-gradient(45deg, rgba(255,255,255,.035) 0 1px, transparent 1px 7px),
            repeating-linear-gradient(-45deg, rgba(0,0,0,.08) 0 1px, transparent 1px 7px);
    }
    :focus-visible { outline: 2px solid #D7263D; outline-offset: 2px; }
</style>
</head>
<body class="min-h-[100dvh] bg-[#FFF7F8] text-gray-800 font-sans antialiased flex flex-col lg:flex-row">

    {{-- Panel merek: atas (HP) / kiri (desktop) --}}
    <div class="facet-bg text-white lg:w-[42%] lg:min-h-[100dvh] px-6 py-8 sm:px-10 lg:py-14 flex flex-col">
        <div class="flex items-center gap-3">
            <div class="bg-white rounded-xl p-1.5 shrink-0">
                <img src="{{ asset('images/logo-telkom.png') }}" alt="Logo Telkom University" class="h-11 sm:h-12 w-auto block">
            </div>
            <div>
                <p class="text-[19px] font-bold leading-tight">SIAKRED</p>
                <p class="text-sm text-white/85">Telkom University Surabaya</p>
            </div>
        </div>
        <div class="hidden lg:block mt-auto">
            <h1 class="text-[34px] font-bold leading-tight tracking-tight">Sistem Informasi Akreditasi Program Studi</h1>
            <p class="mt-3 text-[17px] text-white/85 max-w-[440px]">Asisten chatbot yang membantu menelusuri standar mutu, indikator, dan bukti pendukung akreditasi program studi.</p>
        </div>
    </div>

    {{-- Form --}}
    <main class="flex-1 flex items-start lg:items-center justify-center px-4 py-8 sm:py-12">
        <div class="w-full max-w-[420px]">
            <h2 class="text-[26px] sm:text-[28px] font-bold tracking-tight text-[#1F2328]">Masuk</h2>
            <p class="mt-1 text-[15px] text-[#57606A]">Gunakan akun SIAKRED Anda.</p>

            <form method="POST" action="{{ route('login') }}" class="mt-7 space-y-5" novalidate>
                @csrf

                @if ($errors->any())
                    <div role="alert" class="rounded-xl border border-brand-200 bg-brand-50 text-brand-800 px-4 py-3 text-[15px]">
                        {{ $errors->first() }}
                    </div>
                @endif

                <div>
                    <label for="login" class="block text-[15px] font-medium mb-1.5">Username atau email</label>
                    <input id="login" name="login" type="text" value="{{ old('login') }}" required autofocus autocomplete="username"
                           class="w-full bg-white border border-gray-300 rounded-xl px-4 py-3 text-[16px] focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/15 transition duration-150">
                </div>

                <div>
                    <label for="password" class="block text-[15px] font-medium mb-1.5">Kata sandi</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                           class="w-full bg-white border border-gray-300 rounded-xl px-4 py-3 text-[16px] focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/15 transition duration-150">
                </div>

                <label class="flex items-center gap-2.5 text-[15px] text-gray-600 select-none">
                    <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-gray-300 accent-[#7A0C12]" @checked(old('remember'))>
                    Ingat saya
                </label>

                <button type="submit" class="w-full bg-brand-600 hover:bg-brand-700 active:scale-[.99] shadow-[0_2px_8px_-2px_rgba(122,12,18,0.35)] text-white text-[16px] font-semibold rounded-xl py-3 transition duration-150">
                    Masuk
                </button>
            </form>

            <p class="mt-8 text-sm text-[#57606A] text-center">Belum punya akun? Hubungi Admin SPM.</p>
        </div>
    </main>
</body>
</html>
