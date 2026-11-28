@php
    try {
        $rawSpesialis = app(\App\Services\DokterSemantic::class)
            ->opsiFilter()['spesialisasi'] ?? [];
    } catch (\Throwable $e) {
        report($e);
        $rawSpesialis = [];
    }

    $spesialisMenu = [];

    foreach ($rawSpesialis as $slug) {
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

<style>
    .xh-navbar-area {
        position: relative;
        z-index: 50;
        height: 70px;
        padding: 12px 24px;
        background: #0c2039;
    }

    .xh-navbar {
        position: relative;
        display: flex;
        align-items: center;
        justify-content: space-between;
        height: 100%;
        padding: 0 24px;
        border: 1px solid rgba(164, 204, 245, 0.20);
        border-radius: 14px;
        background: linear-gradient(
            110deg,
            rgba(40, 65, 94, 0.95),
            rgba(19, 40, 65, 0.95)
        );
        backdrop-filter: blur(18px);
        box-shadow: 0 4px 18px rgba(0, 0, 0, 0.12);
    }

    /* Logo */

    .xh-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        text-decoration: none;
        flex-shrink: 0;
    }

    .xh-brand-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 38px;
        height: 38px;
        border-radius: 10px;
        background: rgba(140, 207, 255, 0.10);
    }

    .xh-brand-icon img {
        width: 28px;
        height: 28px;
        object-fit: contain;
        filter: brightness(0) invert(1);
    }

    .xh-brand-name {
        font-family: 'Bebas Neue', sans-serif;
        font-size: 25px;
        letter-spacing: 1.2px;
        color: #ffffff;
        line-height: 1;
    }

    .xh-brand-name span {
        color: #8ed8ff;
    }

    /* Menu navigasi */

    .xh-navigation {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .xh-nav-link {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 9px;
        padding: 10px 17px;
        border: 1px solid transparent;
        border-radius: 9px;
        background: transparent;
        color: #d5e4f4;
        font-size: 14px;
        font-weight: 600;
        text-decoration: none;
        white-space: nowrap;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .xh-nav-link:hover {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.08);
    }

    .xh-nav-link.is-active,
    .xh-nav-link[aria-expanded="true"] {
        color: #a2dfff;
        background: rgba(100, 190, 255, 0.12);
        border-color: rgba(140, 207, 255, 0.16);
    }

    .xh-nav-icon {
        width: 17px;
        height: 17px;
        flex-shrink: 0;
    }

    .xh-chevron {
        width: 13px;
        height: 13px;
        color: #91c9ec;
        transition: transform 0.2s ease;
    }

    .xh-nav-link[aria-expanded="true"] .xh-chevron {
        transform: rotate(180deg);
    }

    /* Dropdown */

    .xh-dropdown {
        position: absolute;
        top: calc(100% + 12px);
        right: 0;
        width: min(850px, calc(100vw - 48px));
        max-height: calc(100vh - 100px);
        overflow-y: auto;
        padding: 28px;
        border: 1px solid rgba(160, 204, 244, 0.22);
        border-radius: 18px;
        background: #132b45;
        color: #ffffff;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.35);
    }

    .xh-dropdown.hidden {
        display: none;
    }

    .xh-dropdown:not(.hidden) {
        animation: xhDropdownIn 0.18s ease-out;
    }

    @keyframes xhDropdownIn {
        from {
            opacity: 0;
            transform: translateY(-6px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .xh-dropdown-heading {
        display: flex;
        align-items: center;
        gap: 14px;
        padding-bottom: 20px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.10);
    }

    .xh-dropdown-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 48px;
        height: 48px;
        flex-shrink: 0;
        border-radius: 13px;
        color: #9cddff;
        background: rgba(114, 199, 255, 0.12);
    }

    .xh-dropdown-icon svg {
        width: 25px;
        height: 25px;
    }

    .xh-dropdown-title {
        margin: 0;
        font-size: 22px;
        font-weight: 700;
        color: #ffffff;
    }

    .xh-dropdown-description {
        margin-top: 4px;
        color: #a7bdd3;
        font-size: 13px;
    }

    .xh-dropdown-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 7px 14px;
        margin-top: 20px;
    }

    .xh-dropdown-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 12px;
        border: 1px solid transparent;
        border-radius: 9px;
        color: #dce8f5;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .xh-dropdown-item:hover {
        color: #a2dfff;
        background: rgba(110, 190, 255, 0.10);
        border-color: rgba(110, 190, 255, 0.12);
    }

    .xh-dropdown-item svg {
        width: 15px;
        height: 15px;
        flex-shrink: 0;
        color: #7cc9f7;
    }

    .xh-dropdown-footer {
        margin-top: 22px;
        padding-top: 20px;
        border-top: 1px solid rgba(255, 255, 255, 0.10);
    }

    .xh-view-all {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        width: fit-content;
        padding: 12px 18px;
        border: 1px solid rgba(140, 207, 255, 0.20);
        border-radius: 10px;
        background: rgba(100, 190, 255, 0.12);
        color: #a2dfff;
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
        transition: background 0.2s ease;
    }

    .xh-view-all:hover {
        background: rgba(100, 190, 255, 0.23);
    }

    .xh-view-all svg {
        width: 20px;
        height: 20px;
    }

    .xh-empty-data {
        grid-column: 1 / -1;
        padding: 12px;
        color: #a7bdd3;
        font-size: 14px;
    }

    .xh-nav-link:focus-visible,
    .xh-dropdown-item:focus-visible,
    .xh-view-all:focus-visible,
    .xh-brand:focus-visible {
        outline: 2px solid #8ed8ff;
        outline-offset: 3px;
    }

    /* Responsif */

    @media (max-width: 768px) {
        .xh-navbar-area {
            padding: 7px 10px;
        }

        .xh-navbar {
            padding: 0 12px;
        }

        .xh-brand {
            gap: 7px;
        }

        .xh-brand-name {
            font-size: 21px;
        }

        .xh-brand-icon {
            width: 30px;
            height: 30px;
        }

        .xh-brand-icon img {
            width: 23px;
            height: 23px;
        }

        .xh-navigation {
            gap: 3px;
        }

        .xh-nav-link {
            padding: 9px 8px;
            gap: 5px;
            font-size: 12px;
        }

        .xh-nav-icon {
            display: none;
        }

        .xh-home-link {
            display: none;
        }

        .xh-dropdown {
            width: calc(100vw - 20px);
            padding: 20px;
        }

        .xh-dropdown-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 400px) {
        .xh-dropdown-grid {
            grid-template-columns: 1fr;
        }

        .xh-brand-name {
            font-size: 18px;
            letter-spacing: 0.5px;
        }

        .xh-nav-link {
            font-size: 11px;
            padding: 8px 5px;
        }

        .xh-navbar {
            padding: 0 8px;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .xh-navbar-area * {
            animation: none !important;
            transition: none !important;
        }
    }
</style>

<header class="xh-navbar-area">

    <div class="xh-navbar">

        {{-- Logo XtraHealth --}}

        <a href="{{ route('home') }}" class="xh-brand">

            <div class="xh-brand-icon">
                <img
                    src="{{ asset('images/logo.png') }}"
                    alt="Logo XtraHealth"
                >
            </div>

            <span class="xh-brand-name">
                XTRA<span>HEALTH</span>
            </span>

        </a>

        {{-- Navigasi utama --}}

        <nav class="xh-navigation" aria-label="Navigasi utama">

            <a
                href="{{ route('home') }}"
                class="xh-nav-link xh-home-link {{ request()->routeIs('home') ? 'is-active' : '' }}"
                @if(request()->routeIs('home')) aria-current="page" @endif
            >
                <svg class="xh-nav-icon" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.7"
                    stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 10l9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/>
                    <path d="M9 21v-8h6v8"/>
                </svg>

                Beranda
            </a>

            {{-- Menu dokter --}}

            <button
                type="button"
                data-menu="menu-dokter"
                aria-controls="menu-dokter"
                aria-expanded="false"
                class="xh-nav-link {{ request()->routeIs('dokter.*') ? 'is-active' : '' }}"
            >
                <svg class="xh-nav-icon" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.7"
                    stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 3v5a5 5 0 0 0 10 0V3"/>
                    <path d="M4 3h4M14 3h4"/>
                    <path d="M11 13v2a5 5 0 0 0 10 0v-2"/>
                    <circle cx="21" cy="11" r="2"/>
                </svg>

                Dokter

                <svg class="xh-chevron" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round">
                    <path d="m6 9 6 6 6-6"/>
                </svg>
            </button>

            {{-- Menu rumah sakit --}}

            <button
                type="button"
                data-menu="menu-rs"
                aria-controls="menu-rs"
                aria-expanded="false"
                class="xh-nav-link {{ request()->routeIs('rumah-sakit.*') ? 'is-active' : '' }}"
            >
                <svg class="xh-nav-icon" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.7"
                    stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="3" width="16" height="18" rx="2"/>
                    <path d="M12 6v6M9 9h6"/>
                    <path d="M9 21v-5h6v5"/>
                </svg>

                Rumah Sakit

                <svg class="xh-chevron" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round">
                    <path d="m6 9 6 6 6-6"/>
                </svg>
            </button>

        </nav>

        {{-- Dropdown dokter --}}

        <div
            id="menu-dokter"
            data-menu-panel
            class="xh-dropdown hidden"
        >

            <div class="xh-dropdown-heading">

                <div class="xh-dropdown-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.7"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 3v5a5 5 0 0 0 10 0V3"/>
                        <path d="M4 3h4M14 3h4"/>
                        <path d="M11 13v2a5 5 0 0 0 10 0v-2"/>
                        <circle cx="21" cy="11" r="2"/>
                    </svg>
                </div>

                <div>
                    <h2 class="xh-dropdown-title">
                        Direktori Dokter
                    </h2>

                    <p class="xh-dropdown-description">
                        Temukan dokter berdasarkan spesialisasi yang Anda butuhkan.
                    </p>
                </div>

            </div>

            @if ($dokterTersedia)

                <div class="xh-dropdown-grid">

                    @forelse ($spesialisMenu as $slug => $label)

                        <a
                            href="{{ route('dokter.index', ['spesialisasi' => $slug]) }}"
                            class="xh-dropdown-item"
                        >
                            <span>{{ $label }}</span>

                            <svg viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="m9 6 6 6-6 6"/>
                            </svg>
                        </a>

                    @empty

                        <p class="xh-empty-data">
                            Data spesialisasi belum tersedia.
                        </p>

                    @endforelse

                </div>

                <div class="xh-dropdown-footer">

                    <a href="{{ route('dokter.index') }}"
                        class="xh-view-all">

                        Lihat Semua Dokter

                        <svg viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 12h16M14 6l6 6-6 6"/>
                        </svg>

                    </a>

                </div>

            @else

                <p class="xh-empty-data">
                    Fitur daftar dokter belum tersedia.
                </p>

            @endif

        </div>

        {{-- Dropdown rumah sakit --}}

        <div
            id="menu-rs"
            data-menu-panel
            class="xh-dropdown hidden"
        >

            <div class="xh-dropdown-heading">

                <div class="xh-dropdown-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.7"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0z"/>
                        <circle cx="12" cy="10" r="3"/>
                    </svg>
                </div>

                <div>
                    <h2 class="xh-dropdown-title">
                        Direktori Rumah Sakit
                    </h2>

                    <p class="xh-dropdown-description">
                        Jelajahi fasilitas kesehatan di kabupaten dan kota Sumatera Utara.
                    </p>
                </div>

            </div>

            <div class="xh-dropdown-grid">

                @forelse ($kabkota as $item)

                    <a
                        href="{{ route('rumah-sakit.index', ['lokasi' => $item]) }}"
                        class="xh-dropdown-item"
                    >
                        <span>{{ $item }}</span>

                        <svg viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="m9 6 6 6-6 6"/>
                        </svg>
                    </a>

                @empty

                    <p class="xh-empty-data">
                        Data kabupaten dan kota belum tersedia.
                    </p>

                @endforelse

            </div>

            <div class="xh-dropdown-footer">

                <a href="{{ route('rumah-sakit.index') }}"
                    class="xh-view-all">

                    Lihat Semua Rumah Sakit

                    <svg viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 12h16M14 6l6 6-6 6"/>
                    </svg>

                </a>

            </div>

        </div>

    </div>

</header>
