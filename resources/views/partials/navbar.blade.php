@php
    try {
        $rawSpesialis = app(\App\Services\DokterSemantic::class)
            ->opsiFilter()['spesialisasi'] ?? [];
    } catch (\Throwable $e) {
        report($e);
        $rawSpesialis = [];
    }

    // Ambil maksimal 16 spesialisasi yang rapi dari data scraping, lalu percantik teks tampilannya
    $spesialisMenu = [];
    foreach ($rawSpesialis as $slug) {
        // Lewati data scraping yang kepanjangan / kalimat nyasar
        if (strlen($slug) > 35 || str_contains($slug, 'adalah')) {
            continue;
        }

        $label = preg_replace('/^spesialisasi-/', 'Spesialis ', $slug);
        $label = ucwords(str_replace('-', ' ', $label));

        $spesialisMenu[$slug] = $label;

        if (count($spesialisMenu) >= 16) {
            break;
        }
    }

    try {
        $kabkota = app(\App\Services\RSSemantic::class)
            ->opsiFilter()['lokasi'] ?? [];
    } catch (\Throwable $e) {
        report($e);
        $kabkota = [];
    }

    $dokterTersedia = \Illuminate\Support\Facades\Route::has('dokter.index');
@endphp

<header class="relative z-50 flex h-16 items-center justify-between bg-white px-10">
    <a href="{{ route('home') }}" class="flex items-center gap-3">
        <img src="{{ asset('images/logo.png') }}" alt="SUMUTCARE" class="h-9">
        <span class="font-display text-2xl text-brand">SUMUTCARE</span>
    </a>

    <nav class="flex items-center gap-10 text-lg">
        <button type="button" data-menu="menu-dokter" aria-expanded="false"
            class="group flex items-center gap-2">
            Dokter
            <svg class="h-3.5 w-3.5 text-brand transition group-aria-expanded:rotate-180"
                viewBox="0 0 20 20" fill="currentColor">
                <path d="M5 7l5 6 5-6z"/>
            </svg>
        </button>

        <button type="button" data-menu="menu-rs" aria-expanded="false"
            class="group flex items-center gap-2">
            Rumah Sakit
            <svg class="h-3.5 w-3.5 text-brand transition group-aria-expanded:rotate-180"
                viewBox="0 0 20 20" fill="currentColor">
                <path d="M5 7l5 6 5-6z"/>
            </svg>
        </button>

        <button type="button" aria-label="Cari">
            <svg class="h-7 w-7 text-brand" viewBox="0 0 24 24"
                fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="7"/>
                <path d="M20 20l-4-4"/>
            </svg>
        </button>
    </nav>

    {{-- PANEL DOKTER --}}
    <div id="menu-dokter" data-menu-panel
        class="hidden absolute right-10 top-full mt-2 max-h-[calc(100vh-5rem)] w-[min(60rem,calc(100vw-5rem))] overflow-y-auto rounded-2xl bg-white p-8 shadow-2xl">

        <h2 class="text-3xl font-extrabold">Dokter</h2>

        @if ($dokterTersedia)
            <div class="mt-6 grid grid-flow-col grid-rows-8 gap-x-10">
                @forelse ($spesialisMenu as $slug => $label)
                    <a href="{{ route('dokter.index', ['spesialisasi' => $slug]) }}"
                        class="flex items-center justify-between gap-4 rounded-md px-3 py-2 text-sm font-bold hover:bg-sky/10">
                        <span>{{ $label }}</span>
                        <svg class="h-4 w-4 shrink-0 text-sky"
                            viewBox="0 0 20 20" fill="none"
                            stroke="currentColor" stroke-width="3">
                            <path d="M7 4l6 6-6 6"/>
                        </svg>
                    </a>
                @empty
                    <p class="px-3 py-2 text-sm text-gray-500">
                        Data spesialisasi belum tersedia
                    </p>
                @endforelse
            </div>

            <a href="{{ route('dokter.index') }}"
                class="mt-6 inline-flex items-center gap-3 font-semibold text-sky">
                Lihat Semua Dokter
                <svg class="h-6 w-6" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 12h16M14 6l6 6-6 6"/>
                </svg>
            </a>
        @else
            <p class="mt-6 text-sm text-gray-500">
                Fitur daftar dokter belum tersedia.
            </p>
        @endif
    </div>

    {{-- PANEL RUMAH SAKIT --}}
    <div id="menu-rs" data-menu-panel
        class="hidden absolute right-10 top-full mt-2 max-h-[calc(100vh-5rem)] w-[min(60rem,calc(100vw-5rem))] overflow-y-auto rounded-2xl bg-white p-8 shadow-2xl">

        <h2 class="font-serif text-3xl font-semibold">
            Kabupaten atau Kota
        </h2>

        <div class="mt-6 grid grid-flow-col grid-rows-11 gap-x-10">
            @forelse ($kabkota as $item)
                <a href="{{ route('rumah-sakit.index', ['lokasi' => $item]) }}"
                    class="flex items-center justify-between gap-4 rounded-md px-3 py-1.5 text-sm font-bold hover:bg-sky/10">
                    <span>{{ $item }}</span>
                    <svg class="h-4 w-4 shrink-0 text-sky"
                        viewBox="0 0 20 20" fill="none"
                        stroke="currentColor" stroke-width="3">
                        <path d="M7 4l6 6-6 6"/>
                    </svg>
                </a>
            @empty
                <p class="px-3 py-2 text-sm text-gray-500">
                    Data belum tersedia
                </p>
            @endforelse
        </div>

        <a href="{{ route('rumah-sakit.index') }}"
            class="mt-6 inline-flex items-center gap-3 font-semibold text-sky">
            Lihat Semua Rumah Sakit
            <svg class="h-6 w-6" viewBox="0 0 24 24"
                fill="none" stroke="currentColor" stroke-width="2">
                <path d="M4 12h16M14 6l6 6-6 6"/>
            </svg>
        </a>
    </div>
</header>