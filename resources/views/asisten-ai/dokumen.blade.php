<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $judul }} · Hlm. {{ $halaman }} · SIAKRED</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<style>
    :root {
        --red-900: #7A0C12; --red-100: #FDECEE; --red-500: #D7263D;
        --neutral-900: #1F2328; --neutral-600: #57606A; --neutral-200: #E5E7EB;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; height: 100%; }
    body { font-family: "Instrument Sans", ui-sans-serif, system-ui, sans-serif; color: var(--neutral-900); background: #E9EBEE; display: flex; flex-direction: column; }
    :focus-visible { outline: 2px solid #fff; outline-offset: 2px; }

    /* Bilah atas: merah tua bermotif (sama dengan .facet-bg di layout aplikasi) */
    .bar {
        flex-shrink: 0; color: #fff; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
        padding: 10px 16px; box-shadow: 0 1px 3px rgba(0,0,0,.25); position: relative; z-index: 2;
        background-color: var(--red-900);
        background-image:
            linear-gradient(118deg, rgba(255,255,255,.08) 0 26%, transparent 26% 100%),
            linear-gradient(62deg, transparent 0 52%, rgba(255,255,255,.05) 52% 74%, transparent 74% 100%),
            linear-gradient(155deg, transparent 0 40%, rgba(0,0,0,.14) 40% 61%, transparent 61% 100%),
            repeating-linear-gradient(45deg, rgba(255,255,255,.035) 0 1px, transparent 1px 7px),
            repeating-linear-gradient(-45deg, rgba(0,0,0,.08) 0 1px, transparent 1px 7px);
    }
    .doc { display: flex; align-items: center; gap: 10px; min-width: 0; flex: 1 1 260px; }
    .doc-icon { width: 36px; height: 36px; border-radius: 10px; background: #fff; color: var(--red-900); display: grid; place-items: center; flex-shrink: 0; }
    .doc-title { font-weight: 600; font-size: 15px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .doc-sub { font-size: 13px; opacity: .9; }
    .group { display: flex; align-items: center; gap: 4px; }
    .btn {
        display: inline-grid; place-items: center; height: 34px; min-width: 34px; padding: 0 8px; border-radius: 8px;
        border: 0; background: transparent; color: #fff; cursor: pointer; font: inherit; font-size: 14px; text-decoration: none;
        transition: background-color .15s ease;
    }
    .btn:hover:not(:disabled) { background: rgba(255,255,255,.15); }
    .btn:disabled { opacity: .4; cursor: not-allowed; }
    .page-input {
        width: 56px; height: 32px; text-align: center; border-radius: 8px; border: 1px solid rgba(255,255,255,.35);
        background: rgba(255,255,255,.12); color: #fff; font: inherit; font-size: 14px; -moz-appearance: textfield;
    }
    .page-input::-webkit-outer-spin-button, .page-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .page-input:focus { outline: none; border-color: #fff; background: rgba(255,255,255,.2); }
    .muted { font-size: 14px; opacity: .9; }
    .refs { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .chip {
        display: inline-grid; place-items: center; min-width: 30px; height: 28px; padding: 0 9px; border-radius: 9999px;
        border: 1px solid rgba(255,255,255,.45); background: transparent; color: #fff; font: inherit; font-size: 13px; font-weight: 600;
        cursor: pointer; transition: background-color .15s ease, color .15s ease;
    }
    .chip:hover { background: rgba(255,255,255,.15); }
    .chip.is-current { background: #fff; color: var(--red-900); border-color: #fff; }

    /* Halaman-halaman PDF */
    #scroller { flex: 1; overflow: auto; padding: 20px 12px 40px; }
    .page {
        position: relative; margin: 0 auto 16px; background: #fff; border-radius: 4px;
        box-shadow: 0 1px 3px rgba(0,0,0,.12), 0 8px 24px -8px rgba(0,0,0,.18);
        scroll-margin-top: 16px;
    }
    .page canvas { display: block; width: 100%; height: 100%; border-radius: 4px; }
    .page .num {
        position: absolute; top: 8px; left: 8px; background: var(--red-900); color: #fff; font-size: 11px; font-weight: 700;
        padding: 4px 8px; border-radius: 9999px; box-shadow: 0 1px 3px rgba(0,0,0,.2);
    }
    .page.target { outline: 3px solid var(--red-500); outline-offset: 3px; }
    .skeleton {
        position: absolute; inset: 0; border-radius: 4px;
        background: linear-gradient(100deg, #fafafa 30%, #fdecee 50%, #fafafa 70%); background-size: 200% 100%;
        animation: shimmer 1.3s infinite linear;
    }
    @keyframes shimmer { from { background-position: 200% 0; } to { background-position: -200% 0; } }
    .state { max-width: 460px; margin: 60px auto; background: #FFFBEB; border-left: 4px solid #B45309; border-radius: 0 12px 12px 0; padding: 14px 18px; font-size: 15px; }
    .state a { color: #B45309; font-weight: 600; }
    @media (prefers-reduced-motion: reduce) { .skeleton { animation: none; } }
</style>
</head>
<body>
    <header class="bar">
        <div class="doc">
            <div class="doc-icon" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
            <div style="min-width:0">
                <div class="doc-title" title="{{ $judul }}">{{ $judul }}</div>
                <div class="doc-sub" id="sub">Memuat dokumen…</div>
            </div>
        </div>

        <div class="group" role="group" aria-label="Navigasi halaman">
            <button class="btn" id="prev" aria-label="Halaman sebelumnya">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </button>
            <input class="page-input" id="page" type="number" min="1" inputmode="numeric" value="{{ $halaman }}" aria-label="Nomor halaman">
            <span class="muted" id="total">/ –</span>
            <button class="btn" id="next" aria-label="Halaman berikutnya">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
        </div>

        <div class="group" role="group" aria-label="Perbesaran">
            <button class="btn" id="zoom-out" aria-label="Perkecil">−</button>
            <span class="muted" id="zoom-label" style="min-width:44px;text-align:center">100%</span>
            <button class="btn" id="zoom-in" aria-label="Perbesar">+</button>
        </div>

        @if (count($dirujuk) > 1)
            <div class="refs" aria-label="Halaman yang dirujuk">
                <span class="muted">Dirujuk:</span>
                @foreach ($dirujuk as $p)
                    <button type="button" class="chip" data-p="{{ $p }}" title="Ke halaman {{ $p }}">{{ $p }}</button>
                @endforeach
            </div>
        @endif

        <a class="btn" href="{{ $urlPdf }}" target="_blank" rel="noopener noreferrer" title="Buka file PDF asli" aria-label="Buka file PDF asli">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
        </a>
    </header>

    <main id="scroller" aria-label="Isi dokumen"></main>

<script>
(function () {
    const URL_PDF = @json($urlPdf);
    let target = @json($halaman);
    const scroller = document.getElementById('scroller');
    const pageInput = document.getElementById('page');
    const totalEl = document.getElementById('total');
    const subEl = document.getElementById('sub');
    const prevBtn = document.getElementById('prev');
    const nextBtn = document.getElementById('next');
    const zoomLabel = document.getElementById('zoom-label');
    const chips = Array.from(document.querySelectorAll('.chip'));

    let pdf = null, baseW = 0, baseH = 0, zoom = 1, current = target;
    const pages = [];          // { el, canvas, rendered, task }

    function fitWidth() { return Math.min(scroller.clientWidth - 24, 900); }
    function cssWidth() { return Math.round(fitWidth() * zoom); }

    function fail() {
        scroller.innerHTML = '<div class="state" role="alert"><p style="margin:0;font-weight:600">⚠️ Dokumen tidak dapat dimuat.</p>'
            + '<p style="margin:6px 0 8px;color:#57606A">Coba buka file PDF aslinya.</p>'
            + '<a href="' + URL_PDF + '" target="_blank" rel="noopener noreferrer">Buka file PDF</a></div>';
        subEl.textContent = 'Gagal memuat';
    }

    function setCurrent(n, fromScroll) {
        current = n;
        pageInput.value = n;
        subEl.textContent = 'Halaman ' + n + ' dari ' + pdf.numPages;
        document.title = document.title.replace(/Hlm\. \d+/, 'Hlm. ' + n);
        prevBtn.disabled = n <= 1;
        nextBtn.disabled = n >= pdf.numPages;
        chips.forEach(function (c) { c.classList.toggle('is-current', Number(c.dataset.p) === n); });
        if (!fromScroll) history.replaceState(null, '', location.pathname + location.search.replace(/([?&])page=\d+/, '$1page=' + n));
    }

    function sizePages() {
        const w = cssWidth();
        const h = Math.round(w * baseH / baseW);
        pages.forEach(function (p) { p.el.style.width = w + 'px'; p.el.style.height = h + 'px'; });
    }

    async function renderPage(i) {
        const p = pages[i];
        if (p.rendered === zoom) return;
        p.rendered = zoom;
        try {
            const pg = await pdf.getPage(i + 1);
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const vp = pg.getViewport({ scale: (cssWidth() / pg.getViewport({ scale: 1 }).width) * dpr });
            const canvas = document.createElement('canvas');
            canvas.width = vp.width; canvas.height = vp.height;
            if (p.task) { try { p.task.cancel(); } catch (e) {} }
            p.task = pg.render({ canvasContext: canvas.getContext('2d'), viewport: vp });
            await p.task.promise;
            if (p.rendered !== zoom) return;
            p.el.querySelectorAll('canvas, .skeleton').forEach(function (n) { n.remove(); });
            p.el.insertBefore(canvas, p.el.firstChild);
        } catch (e) {
            if (e && e.name === 'RenderingCancelledException') return;
            p.rendered = null;
        }
    }

    function goTo(n, smooth) {
        n = Math.min(Math.max(parseInt(n, 10) || 1, 1), pdf.numPages);
        pages[n - 1].el.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
        setCurrent(n);
    }

    async function start() {
        if (!window.pdfjsLib) { fail(); return; }
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        try {
            pdf = await pdfjsLib.getDocument(URL_PDF).promise;
            const first = await pdf.getPage(1);
            const vp = first.getViewport({ scale: 1 });
            baseW = vp.width; baseH = vp.height;
        } catch (e) { console.warn(e); fail(); return; }

        totalEl.textContent = '/ ' + pdf.numPages;
        pageInput.max = pdf.numPages;
        target = Math.min(Math.max(target, 1), pdf.numPages);

        for (let i = 0; i < pdf.numPages; i++) {
            const el = document.createElement('section');
            el.className = 'page' + (i + 1 === target ? ' target' : '');
            el.id = 'hlm-' + (i + 1);
            el.dataset.i = i;
            el.setAttribute('aria-label', 'Halaman ' + (i + 1));
            el.innerHTML = '<div class="skeleton"></div><span class="num">Hlm. ' + (i + 1) + '</span>';
            scroller.appendChild(el);
            pages.push({ el: el, rendered: null, task: null });
        }
        sizePages();

        // Render hanya halaman yang terlihat (+ sedikit di sekitarnya)
        const io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) { if (en.isIntersecting) renderPage(Number(en.target.dataset.i)); });
        }, { root: scroller, rootMargin: '600px 0px' });
        pages.forEach(function (p) { io.observe(p.el); });

        // Langsung ke halaman yang dipilih
        await renderPage(target - 1);
        goTo(target, false);
        setTimeout(function () { pages[target - 1].el.classList.remove('target'); }, 2500);

        // Nomor halaman mengikuti posisi gulir
        let ticking = false;
        scroller.addEventListener('scroll', function () {
            if (ticking) return;
            ticking = true;
            requestAnimationFrame(function () {
                ticking = false;
                const mid = scroller.scrollTop + scroller.clientHeight * 0.35;
                let n = 1;
                for (let i = 0; i < pages.length; i++) { if (pages[i].el.offsetTop <= mid) n = i + 1; else break; }
                if (n !== current) setCurrent(n, true);
            });
        }, { passive: true });
    }

    prevBtn.addEventListener('click', function () { if (pdf) goTo(current - 1, true); });
    nextBtn.addEventListener('click', function () { if (pdf) goTo(current + 1, true); });
    pageInput.addEventListener('change', function () { if (pdf) goTo(pageInput.value, true); });
    pageInput.addEventListener('keydown', function (e) { if (e.key === 'Enter' && pdf) { e.preventDefault(); goTo(pageInput.value, true); } });
    chips.forEach(function (c) { c.addEventListener('click', function () { if (pdf) goTo(c.dataset.p, true); }); });

    function setZoom(z) {
        if (!pdf) return;
        const keep = current;
        zoom = Math.min(Math.max(Math.round(z * 100) / 100, 0.5), 3);
        zoomLabel.textContent = Math.round(zoom * 100) + '%';
        sizePages();
        goTo(keep, false);
        pages.forEach(function (p, i) {
            const r = p.el.getBoundingClientRect(), s = scroller.getBoundingClientRect();
            if (r.bottom > s.top - 600 && r.top < s.bottom + 600) renderPage(i);
        });
    }
    document.getElementById('zoom-in').addEventListener('click', function () { setZoom(zoom + 0.25); });
    document.getElementById('zoom-out').addEventListener('click', function () { setZoom(zoom - 0.25); });

    document.addEventListener('keydown', function (e) {
        if (!pdf || e.target === pageInput) return;
        if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); goTo(current - 1, true); }
        else if (e.key === 'ArrowRight' || e.key === 'PageDown') { e.preventDefault(); goTo(current + 1, true); }
    });

    let resizeTimer = null;
    window.addEventListener('resize', function () {
        if (!pdf) return;
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () { setZoom(zoom); }, 200);
    });

    start();
})();
</script>
</body>
</html>
