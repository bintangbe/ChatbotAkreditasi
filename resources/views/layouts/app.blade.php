<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'SIAKRED') · Akreditasi Prodi</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = {
    theme: {
        extend: {
            fontFamily: { sans: ['"Instrument Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
            colors: {
                brand: {
                    50: '#FFF3F3', 100: '#FFE1E2', 200: '#FFC4C7', 300: '#FF9A9F',
                    500: '#E0262F', 600: '#C8161F', 700: '#A8101A', 800: '#870D16', 900: '#5E0A10'
                },
                // Design tokens (nilainya sama dengan CSS variables di :root bawah)
                tk: { 50: '#FFF7F8', 100: '#FDECEE', 200: '#F6C6CB', 500: '#D7263D', 600: '#7A0C12', 700: '#A8111C', 900: '#7A0C12' },
                neutral: { 900: '#1F2328', 600: '#57606A', 200: '#E5E7EB' },
                warn: { DEFAULT: '#B45309', bg: '#FFFBEB' },
                ok:   { DEFAULT: '#15803D', bg: '#F0FDF4' },
                info: { DEFAULT: '#1D4ED8', bg: '#EFF6FF', border: '#BFDBFE', hover: '#DBEAFE' }
            }
        }
    }
}
</script>
<style>
    /* ===== DESIGN TOKENS ===== */
    :root {
        --red-900: #7A0C12;   /* merah tua: latar sidebar & header (bermotif) */
        --red-700: #A8111C;   /* warna utama: tombol kirim, ikon bot, link aktif */
        --red-600: #7A0C12;   /* aksen referensi (sama dengan --red-900) */
        --red-500: #D7263D;   /* hover & focus ring */
        --red-100: #FDECEE;   /* bubble pertanyaan pengguna */
        --red-50:  #FFF7F8;   /* latar area konten */
        --neutral-900: #1F2328;
        --neutral-600: #57606A;
        --neutral-200: #E5E7EB;
        --white: #FFFFFF;
        --warning: #B45309; --warning-bg: #FFFBEB;
        --success: #15803D; --success-bg: #F0FDF4;
        --info: #1D4ED8;    --info-bg: #EFF6FF;
        --ease: cubic-bezier(.2, .7, .3, 1);
    }
    /* Merah tua bermotif: bidang segitiga besar (gradien bertepi tegas)
       + tekstur belah ketupat halus. Dipakai header & sidebar. */
    .facet-bg {
        background-color: var(--red-900);
        background-image:
            linear-gradient(118deg, rgba(255,255,255,.08) 0 26%, transparent 26% 100%),
            linear-gradient(62deg, transparent 0 52%, rgba(255,255,255,.05) 52% 74%, transparent 74% 100%),
            linear-gradient(155deg, transparent 0 40%, rgba(0,0,0,.14) 40% 61%, transparent 61% 100%),
            linear-gradient(22deg, rgba(0,0,0,.10) 0 24%, transparent 24% 100%),
            repeating-linear-gradient(45deg, rgba(255,255,255,.035) 0 1px, transparent 1px 7px),
            repeating-linear-gradient(-45deg, rgba(0,0,0,.08) 0 1px, transparent 1px 7px);
    }
    /* Sidebar tinggi: bidang segitiga dibuat dalam satuan px agar tidak memanjang */
    #sidebar.facet-bg {
        background-image:
            linear-gradient(150deg, rgba(255,255,255,.07) 0 180px, transparent 180px 100%),
            linear-gradient(32deg, transparent 0 62%, rgba(255,255,255,.05) 62% 80%, transparent 80% 100%),
            linear-gradient(115deg, transparent 0 46%, rgba(0,0,0,.14) 46% 63%, transparent 63% 100%),
            linear-gradient(200deg, transparent 0 78%, rgba(0,0,0,.10) 78% 100%),
            repeating-linear-gradient(45deg, rgba(255,255,255,.035) 0 1px, transparent 1px 7px),
            repeating-linear-gradient(-45deg, rgba(0,0,0,.08) 0 1px, transparent 1px 7px);
    }
    .nav-group > summary { list-style: none; }
    .nav-group > summary::-webkit-details-marker { display: none; }
    .nav-group[open] .nav-chevron { transform: rotate(90deg); }
    #sidebar nav::-webkit-scrollbar { width: 4px; }
    #sidebar nav::-webkit-scrollbar-thumb { background-color: rgba(255,255,255,.2); border-radius: 9999px; }
    .page-scroll::-webkit-scrollbar { width: 6px; }
    .page-scroll::-webkit-scrollbar-thumb { background-color: #f0c4c6; border-radius: 9999px; }
    /* Fokus keyboard yang jelas di seluruh aplikasi */
    :focus-visible { outline: 2px solid var(--red-500); outline-offset: 2px; }
    #sidebar :focus-visible, .app-header :focus-visible { outline-color: #fff; }
    @media (prefers-reduced-motion: reduce) { #sidebar { transition: none; } }
</style>
@stack('head')
</head>
<body class="h-[100dvh] bg-tk-50 text-gray-800 font-sans antialiased flex overflow-hidden">

    @include('layouts.partials.sidebar')

    <div class="flex-1 min-w-0 h-full flex flex-col">

        {{-- HEADER: putih, garis bawah tipis + bayangan sangat halus --}}
        <header class="app-header facet-bg relative z-10 text-white shadow-[0_1px_3px_rgba(122,12,18,0.25)] shrink-0">
            <div class="@yield('header_width', 'max-w-[1200px]') mx-auto px-4 sm:px-6 py-3 sm:py-4 flex items-center gap-3 sm:gap-4">
                <button type="button" id="menu-toggle" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false"
                        class="lg:hidden -ml-2 p-2 rounded-lg text-white hover:bg-white/15 transition-colors duration-150 shrink-0">
                    @include('layouts.partials.icon', ['name' => 'menu', 'class' => 'h-6 w-6'])
                </button>
                @hasSection('header')
                    @yield('header')
                @else
                    <div class="min-w-0">
                        @hasSection('breadcrumb')
                            <p class="text-[13px] sm:text-sm text-white/85 truncate">@yield('breadcrumb')</p>
                        @endif
                        <h1 class="text-[19px] sm:text-[22px] font-semibold leading-tight tracking-tight truncate">@yield('title', 'SIAKRED')</h1>
                    </div>
                @endif
                @include('layouts.partials.notifikasi')
            </div>
        </header>

        @yield('content')
    </div>

<script>
(function () {
    // Sidebar geser (layar < 1024px)
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const toggle = document.getElementById('menu-toggle');
    function setOpen(open) {
        sidebar.classList.toggle('-translate-x-full', !open);
        backdrop.classList.toggle('hidden', !open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    toggle.addEventListener('click', function () { setOpen(true); });
    document.getElementById('sidebar-close').addEventListener('click', function () { setOpen(false); });
    backdrop.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !backdrop.classList.contains('hidden')) setOpen(false);
    });
    // Kembali ke layar lebar: bersihkan status menu geser
    window.matchMedia('(min-width: 1024px)').addEventListener('change', function (e) {
        if (e.matches) setOpen(false);
    });
})();
</script>
@stack('scripts')
</body>
</html>
