{{-- Lonceng "Update Informasi Keterbaruan Referensi" (Kaprodi, Tim Akreditasi, Tim GKM).
     Notifikasi dibuat saat administrator mengubah dokumen referensi (App\Services\NotifikasiReferensi). --}}
@php
    $userNotif = auth()->user();
    $tampilNotif = $userNotif && $userNotif->hasRole(...\App\Services\NotifikasiReferensi::PERAN_PENERIMA);
    // Penanda dari LoginController; diambil di semua peran supaya tidak tertinggal di sesi
    $baruLogin = session()->pull('popup_notif_referensi', false);
@endphp

@if ($tampilNotif)
    @php
        $jenisNotif = \App\Notifications\ReferensiDiperbarui::class;
        $belumDibaca = $userNotif->unreadNotifications()->where('type', $jenisNotif)->count();
        $popupNotif = $baruLogin && $belumDibaca > 0
            ? $userNotif->unreadNotifications()->where('type', $jenisNotif)->latest()->limit(5)->get()
            : collect();
        $daftarNotif = $userNotif->notifications()->where('type', $jenisNotif)->latest()->limit(8)->get();
        $gayaAksi = [
            'ditambahkan' => ['plus', 'bg-ok-bg text-ok', 'Dokumen baru'],
            'diperbarui'  => ['document', 'bg-info-bg text-info', 'Dokumen diperbarui'],
            'dihapus'     => ['trash', 'bg-tk-100 text-tk-700', 'Dokumen dihapus'],
            'sinkron'     => ['refresh', 'bg-warn-bg text-warn', 'Sinkronisasi'],
        ];
    @endphp

    <div class="relative ml-auto shrink-0" id="notif-wrap">
        <button type="button" id="notif-toggle"
                class="relative p-2 rounded-lg text-white hover:bg-white/15 transition-colors duration-150"
                aria-haspopup="true" aria-expanded="false" aria-controls="notif-panel"
                aria-label="Update Informasi Keterbaruan Referensi{{ $belumDibaca ? ', ' . $belumDibaca . ' belum dibaca' : '' }}"
                title="Update Informasi Keterbaruan Referensi">
            @include('layouts.partials.icon', ['name' => 'bell', 'class' => 'h-6 w-6'])
            @if ($belumDibaca > 0)
                <span id="notif-badge"
                      class="absolute -top-0.5 -right-0.5 min-w-[20px] h-5 px-1 rounded-full bg-white text-brand-700 text-[11px] font-bold grid place-items-center ring-2 ring-[#7A0C12]">
                    {{ $belumDibaca > 9 ? '9+' : $belumDibaca }}
                </span>
            @endif
        </button>

        <div id="notif-panel" role="region" aria-label="Update Informasi Keterbaruan Referensi"
             class="hidden absolute right-0 mt-2 w-[min(380px,calc(100vw-2rem))] bg-white text-neutral-900 rounded-xl border border-neutral-200 shadow-[0_24px_48px_-12px_rgba(31,35,40,.28)] overflow-hidden z-50">
            <div class="px-4 py-3 border-b border-neutral-200 bg-tk-50">
                <p class="text-[15px] font-semibold leading-tight">Update Informasi Keterbaruan Referensi</p>
                <p class="text-[13px] text-neutral-600 mt-0.5">Perubahan dokumen yang menjadi rujukan Asisten AI</p>
            </div>

            @if ($daftarNotif->isEmpty())
                <p class="px-4 py-8 text-center text-sm text-neutral-600">Belum ada pembaruan referensi.</p>
            @else
                <ul class="max-h-[60vh] overflow-y-auto divide-y divide-neutral-200">
                    @foreach ($daftarNotif as $n)
                        @php
                            [$ikon, $warna, $label] = $gayaAksi[$n->data['aksi'] ?? ''] ?? ['info', 'bg-tk-100 text-tk-700', 'Referensi'];
                            $judulDok = $n->data['judul'] ?? null;
                        @endphp
                        <li class="px-4 py-3 flex gap-3 {{ $n->read_at ? '' : 'bg-tk-50/70' }}">
                            <span class="w-8 h-8 shrink-0 rounded-lg grid place-items-center {{ $warna }}">
                                @include('layouts.partials.icon', ['name' => $ikon, 'class' => 'h-4 w-4'])
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-semibold uppercase tracking-wide text-neutral-600 flex items-center gap-1.5">
                                    {{ $label }}
                                    @unless ($n->read_at)
                                        <span class="w-1.5 h-1.5 rounded-full bg-tk-500" aria-label="belum dibaca"></span>
                                    @endunless
                                </p>
                                <p class="text-sm leading-snug mt-0.5 break-words">{{ $n->data['pesan'] ?? '' }}</p>
                                <p class="text-xs text-neutral-600 mt-1">
                                    {{ $n->created_at->diffForHumans() }}
                                    @if (!empty($n->data['oleh'])) · oleh {{ $n->data['oleh'] }} @endif
                                </p>
                                @if ($judulDok && in_array($n->data['aksi'] ?? '', ['ditambahkan', 'diperbarui'], true))
                                    <a href="{{ route('asisten-ai', ['q' => 'Apa isi pokok dokumen "' . $judulDok . '"?']) }}"
                                       class="inline-block mt-1.5 text-xs font-semibold text-tk-700 hover:underline">Tanyakan ke Asisten AI →</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    @if ($popupNotif->isNotEmpty())
        {{-- Popup sekali setelah login bila ada pembaruan referensi yang belum dibaca --}}
        <div id="notif-popup" class="fixed inset-0 z-[60] grid place-items-center p-4 bg-black/45"
             role="dialog" aria-modal="true" aria-labelledby="notif-popup-judul">
            <div class="w-full max-w-[460px] bg-white text-neutral-900 rounded-2xl shadow-[0_24px_48px_-12px_rgba(31,35,40,.35)] overflow-hidden">
                <div class="facet-bg text-white px-5 py-4 flex items-center gap-3">
                    <span class="w-10 h-10 shrink-0 rounded-xl bg-white text-tk-600 grid place-items-center">
                        @include('layouts.partials.icon', ['name' => 'bell', 'class' => 'h-5 w-5'])
                    </span>
                    <div class="min-w-0">
                        <h2 id="notif-popup-judul" class="text-[16px] font-semibold leading-tight">Update Informasi Keterbaruan Referensi</h2>
                        <p class="text-[13px] text-white/85">{{ $belumDibaca }} pembaruan dokumen sejak Anda terakhir membaca</p>
                    </div>
                </div>
                <ul class="max-h-[50vh] overflow-y-auto divide-y divide-neutral-200">
                    @foreach ($popupNotif as $n)
                        @php [$ikon, $warna, $label] = $gayaAksi[$n->data['aksi'] ?? ''] ?? ['info', 'bg-tk-100 text-tk-700', 'Referensi']; @endphp
                        <li class="px-5 py-3 flex gap-3">
                            <span class="w-8 h-8 shrink-0 rounded-lg grid place-items-center {{ $warna }}">
                                @include('layouts.partials.icon', ['name' => $ikon, 'class' => 'h-4 w-4'])
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm leading-snug break-words">{{ $n->data['pesan'] ?? '' }}</p>
                                <p class="text-xs text-neutral-600 mt-0.5">{{ $n->created_at->diffForHumans() }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($belumDibaca > $popupNotif->count())
                    <p class="px-5 pb-1 text-xs text-neutral-600">+{{ $belumDibaca - $popupNotif->count() }} pembaruan lain, lihat di ikon lonceng.</p>
                @endif
                <div class="px-5 py-4 border-t border-neutral-200 flex justify-end gap-2">
                    <button type="button" id="notif-popup-nanti"
                            class="px-4 py-2 rounded-lg text-sm font-medium text-neutral-600 hover:bg-neutral-200/60">Nanti</button>
                    <button type="button" id="notif-popup-ok"
                            class="px-4 py-2 rounded-lg text-sm font-semibold bg-tk-700 text-white hover:bg-tk-500">Mengerti</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Inline: partial ini dirender setelah @stack('head'), jadi @push('head') tidak akan ikut --}}
    <style>
        /* Panel & popup berlatar putih di dalam header: cincin fokus putih bawaan header tidak terlihat */
        .app-header #notif-panel :focus-visible, .app-header #notif-popup :focus-visible { outline-color: var(--red-500); }
    </style>

    @push('scripts')
    <script>
    (function () {
        const wrap = document.getElementById('notif-wrap');
        const btn = document.getElementById('notif-toggle');
        const panel = document.getElementById('notif-panel');
        let sudahDitandai = false;

        function setOpen(open) {
            panel.classList.toggle('hidden', !open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            // Panel dibuka = notifikasi dianggap sudah dibaca
            if (open) tandaiDibaca();
        }

        function tandaiDibaca() {
            if (!sudahDitandai && document.getElementById('notif-badge')) {
                sudahDitandai = true;
                fetch(@json(route('notifikasi.baca-semua')), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                }).then(function (r) {
                    if (r.ok) document.getElementById('notif-badge')?.remove();
                }).catch(function () { sudahDitandai = false; });
            }
        }

        // Popup setelah login: "Mengerti" = tandai dibaca, "Nanti" = tetap ada di lonceng
        const popup = document.getElementById('notif-popup');
        if (popup) {
            const tutupPopup = function (baca) {
                popup.remove();
                if (baca) tandaiDibaca();
                btn.focus();
            };
            document.getElementById('notif-popup-ok').addEventListener('click', function () { tutupPopup(true); });
            document.getElementById('notif-popup-nanti').addEventListener('click', function () { tutupPopup(false); });
            popup.addEventListener('click', function (e) { if (e.target === popup) tutupPopup(false); });
            document.getElementById('notif-popup-ok').focus();
        }

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            setOpen(panel.classList.contains('hidden'));
        });
        document.addEventListener('click', function (e) {
            if (!wrap.contains(e.target)) setOpen(false);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            const p = document.getElementById('notif-popup');
            if (p) { p.remove(); btn.focus(); return; }
            if (!panel.classList.contains('hidden')) { setOpen(false); btn.focus(); }
        });
    })();
    </script>
    @endpush
@endif
