@extends('layouts.app')

@section('title', 'Daftar Rumah Sakit - SUMUTCARE')

@section('content')
@php
    $activeFiltersCount = collect([
        request('q'),
        request('layanan'),
        request('spesialis'),
        request('hari'),
        request()->boolean('bpjs') ? '1' : null,
        request('asuransi'),
        request('lokasi'),
        request('jenis'),
        (request()->filled('lat') && request()->filled('lon')) ? '1' : null,
    ])->filter()->count();
@endphp

<style>
    .sc-page-wrap {
        max-width: 1280px;
        margin: 0 auto;
        padding: 1.75rem 1rem 3rem 1rem;
    }
    @media (min-width: 640px) {
        .sc-page-wrap {
            padding: 2rem 1.5rem 3.5rem 1.5rem;
        }
    }
    @media (min-width: 1024px) {
        .sc-page-wrap {
            padding: 2.25rem 2rem 4rem 2rem;
        }
    }

    /* Search & Filter Console */
    .sc-search-shell {
        max-width: 1120px;
        margin: 0 auto 2rem auto;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 20px;
        padding: 18px 20px 16px 20px;
        box-shadow: 0 10px 28px -12px rgba(15, 23, 42, 0.08), 0 2px 6px -1px rgba(15, 23, 42, 0.03);
    }

    /* Tier 1: Primary Search Bar */
    .sc-primary-row {
        display: grid;
        grid-template-columns: 1fr;
        gap: 10px;
        align-items: end;
    }
    @media (min-width: 768px) {
        .sc-primary-row {
            grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr) auto;
            gap: 12px;
        }
    }

    .sc-label {
        display: flex;
        align-items: center;
        gap: 5px;
        font-size: 11.5px;
        font-weight: 600;
        color: #475569;
        margin-bottom: 5px;
        letter-spacing: 0.01em;
    }

    .sc-input-wrap {
        position: relative;
        display: flex;
        align-items: center;
    }

    .sc-input-icon {
        position: absolute;
        left: 12px;
        width: 15px;
        height: 15px;
        color: #94a3b8;
        pointer-events: none;
    }

    .sc-primary-control {
        box-sizing: border-box;
        width: 100%;
        height: 42px;
        border-radius: 12px;
        border: 1px solid #cbd5e1;
        background-color: #f8fafc;
        padding: 0 12px 0 36px;
        font-size: 13px;
        color: #0f172a;
        outline: none;
        transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
    }
    .sc-primary-control:hover {
        border-color: #94a3b8;
        background-color: #ffffff;
    }
    .sc-primary-control:focus {
        border-color: #1e298b;
        background-color: #ffffff;
        box-shadow: 0 0 0 3px rgba(30, 41, 139, 0.1);
    }

    .sc-primary-actions {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .sc-btn-search {
        box-sizing: border-box;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        height: 42px;
        padding: 0 20px;
        border-radius: 12px;
        font-size: 13px;
        font-weight: 600;
        color: #ffffff;
        white-space: nowrap;
        cursor: pointer;
        box-shadow: 0 4px 12px -2px rgba(30, 41, 139, 0.28);
        transition: transform 0.12s ease, opacity 0.15s ease, box-shadow 0.15s ease;
    }
    .sc-btn-search:hover {
        opacity: 0.94;
        transform: translateY(-1px);
    }
    .sc-btn-search:disabled {
        opacity: 0.7;
        cursor: wait;
        transform: none;
    }

    .sc-btn-reset {
        box-sizing: border-box;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        height: 42px;
        padding: 0 14px;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background-color: #ffffff;
        font-size: 12.5px;
        font-weight: 600;
        color: #64748b;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .sc-btn-reset:hover {
        border-color: #cbd5e1;
        background-color: #f8fafc;
        color: #0f172a;
    }

    /* Tier 2: Secondary Attributes */
    .sc-secondary-row {
        margin-top: 14px;
        padding-top: 14px;
        border-top: 1px solid #f1f5f9;
        display: grid;
        grid-template-columns: 1fr;
        gap: 10px;
    }
    @media (min-width: 640px) {
        .sc-secondary-row {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (min-width: 960px) {
        .sc-secondary-row {
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 10px;
        }
    }

    .sc-sub-label {
        display: block;
        font-size: 11px;
        font-weight: 600;
        color: #64748b;
        margin-bottom: 4px;
    }

    .sc-sub-control {
        box-sizing: border-box;
        width: 100%;
        height: 36px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background-color: #f8fafc;
        padding: 0 10px;
        font-size: 12.5px;
        color: #1e293b;
        outline: none;
        transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
    }
    .sc-sub-control:hover {
        border-color: #cbd5e1;
        background-color: #ffffff;
    }
    .sc-sub-control:focus {
        border-color: #1e298b;
        background-color: #ffffff;
        box-shadow: 0 0 0 3px rgba(30, 41, 139, 0.08);
    }

    /* Tier 3: Quick Toggle Chips & Micro Hint */
    .sc-footer-row {
        margin-top: 12px;
        padding-top: 10px;
        border-top: 1px dashed #e2e8f0;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .sc-chip-group {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    .sc-chip {
        box-sizing: border-box;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        height: 32px;
        padding: 0 12px;
        border-radius: 9999px;
        border: 1px solid #e2e8f0;
        background-color: #f8fafc;
        font-size: 12px;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
        user-select: none;
        transition: all 0.15s ease;
    }
    .sc-chip:hover {
        border-color: #cbd5e1;
        background-color: #f1f5f9;
    }
    .sc-chip:has(input:checked) {
        border-color: #1e298b;
        background-color: #eef2ff;
        color: #1e298b;
    }
    .sc-chip input[type="checkbox"] {
        width: 14px;
        height: 14px;
        margin: 0;
        accent-color: #1e298b;
        cursor: pointer;
    }

    .sc-micro-note {
        font-size: 11px;
        color: #94a3b8;
        line-height: 1.4;
    }

    /* Result Status Pills */
    .sc-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 11px;
        border-radius: 9999px;
        background-color: #f1f5f9;
        border: 1px solid #e2e8f0;
        font-size: 11.5px;
        font-weight: 600;
        color: #475569;
    }
    .sc-status-pill--gps {
        background-color: #ecfdf5;
        border-color: #a7f3d0;
        color: #047857;
    }

    /* Hospital Cards Grid (4 Columns on Desktop) */
    .sc-rs-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 20px;
    }
    @media (min-width: 600px) {
        .sc-rs-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (min-width: 900px) {
        .sc-rs-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
    @media (min-width: 1180px) {
        .sc-rs-grid {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }
    }

    .sc-card {
        box-sizing: border-box;
        display: flex;
        flex-direction: column;
        min-width: 0;
        overflow: hidden;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        background-color: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }
    .sc-card:hover {
        transform: translateY(-3px);
        border-color: #cbd5e1;
        box-shadow: 0 12px 24px -10px rgba(15, 23, 42, 0.12);
    }

    .sc-card-media {
        position: relative;
        width: 100%;
        height: 162px;
        overflow: hidden;
        background-color: #f1f5f9;
        border-bottom: 1px solid #f1f5f9;
    }

    .sc-card-img {
        display: block;
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.3s ease;
    }
    .sc-card:hover .sc-card-img {
        transform: scale(1.03);
    }

    /* High-Contrast Frosted Distance Pill (Visible on both photos & white fallback logo) */
    .sc-distance-badge {
        position: absolute;
        bottom: 10px;
        left: 10px;
        z-index: 10;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 11px;
        border-radius: 10px;
        background: rgba(15, 23, 42, 0.86);
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
        border: 1px solid rgba(255, 255, 255, 0.18);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.24);
        line-height: 1.2;
    }
    .sc-distance-icon {
        width: 14px;
        height: 14px;
        color: #34d399;
        flex-shrink: 0;
    }
    .sc-distance-val {
        font-size: 13px;
        font-weight: 700;
        color: #ffffff;
        letter-spacing: -0.01em;
    }
    .sc-distance-sub {
        font-size: 11px;
        font-weight: 500;
        color: #cbd5e1;
    }

    .sc-card-body {
        box-sizing: border-box;
        display: flex;
        flex: 1;
        flex-direction: column;
        padding: 14px 15px 15px 15px;
    }

    .sc-bpjs-badge {
        margin-top: 10px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        align-self: flex-start;
        padding: 3px 10px;
        border-radius: 9999px;
        background-color: #ecfdf5;
        border: 1px solid #a7f3d0;
        font-size: 11.5px;
        font-weight: 600;
        color: #047857;
    }
    .sc-bpjs-dot {
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        background-color: #10b981;
        flex-shrink: 0;
    }

    .sc-clamp-2 {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    /* Balanced & Full-Fill Action Buttons */
    .sc-card-actions {
        margin-top: auto;
        padding-top: 14px;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
        width: 100%;
    }

    .sc-btn-detail,
    .sc-btn-directions {
        box-sizing: border-box;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        width: 100%;
        height: 36px;
        padding: 0 10px;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        white-space: nowrap;
        transition: all 0.15s ease;
    }

    .sc-btn-detail {
        color: #ffffff;
        border: 1px solid transparent;
    }
    .sc-btn-detail:hover {
        opacity: 0.92;
    }

    .sc-btn-directions {
        background-color: #eef2ff;
        border: 1px solid #c7d2fe;
        color: #1e298b;
    }
    .sc-btn-directions:hover {
        background-color: #1e298b;
        border-color: #1e298b;
        color: #ffffff;
    }
</style>

<main class="sc-page-wrap">
    {{-- Header Halaman --}}
    <div class="mx-auto mb-5 max-w-3xl text-center">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Temukan Rumah Sakit di Sumatera Utara</h1>
        <p class="mt-1.5 text-xs text-slate-500 sm:text-sm">Cari rumah sakit sesuai layanan, jadwal dokter, pembayaran, dan jarak dari lokasimu.</p>
    </div>

    {{-- SMART HOSPITAL FINDER: Aesthetic Compact Console --}}
    <section aria-label="Filter Pencarian Rumah Sakit">
        <form id="smart-hospital-filter" action="{{ route('rumah-sakit.index') }}" method="GET" class="sc-search-shell">
            {{-- Tier 1: Primary Search + Kota + CTA --}}
            <div class="sc-primary-row">
                <div>
                    <label for="q" class="sc-label">Nama RS atau Kata Kunci</label>
                    <div class="sc-input-wrap">
                        <svg class="sc-input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/>
                        </svg>
                        <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Contoh: Siloam, jantung, IGD..." class="sc-primary-control">
                    </div>
                </div>

                <div>
                    <label for="lokasi" class="sc-label">Kabupaten / Kota</label>
                    <div class="sc-input-wrap">
                        <svg class="sc-input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-5.5 7-12a7 7 0 10-14 0c0 6.5 7 12 7 12z"/>
                            <circle cx="12" cy="9" r="2"/>
                        </svg>
                        <select id="lokasi" name="lokasi" class="sc-primary-control">
                            <option value="">Seluruh Sumatera Utara</option>
                            @foreach (($opsi['lokasi'] ?? []) as $lokasi)
                                <option value="{{ $lokasi }}" @selected(request('lokasi') === $lokasi)>{{ $lokasi }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="sc-primary-actions">
                    <button id="filter-submit" type="submit" class="sc-btn-search bg-brand flex-1 md:flex-initial">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/>
                        </svg>
                        <span>Cari Rumah Sakit</span>
                    </button>
                    <a href="{{ route('rumah-sakit.index') }}" class="sc-btn-reset">Reset</a>
                </div>
            </div>

            {{-- Tier 2: Refined Filters --}}
            <div class="sc-secondary-row">
                <div>
                    <label for="layanan" class="sc-sub-label">Layanan Kesehatan</label>
                    <select id="layanan" name="layanan" class="sc-sub-control">
                        <option value="">Semua layanan</option>
                        @foreach (($opsi['layanan'] ?? []) as $layanan)
                            <option value="{{ $layanan }}" @selected(request('layanan') === $layanan)>{{ $layanan }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="spesialis" class="sc-sub-label">Spesialis Dokter</label>
                    <input id="spesialis" name="spesialis" type="text" value="{{ request('spesialis') }}"
                           placeholder="Contoh: Jantung" title="Cocokkan dengan spesialisasi dokter di data RDF." class="sc-sub-control">
                </div>

                <div>
                    <label for="hari" class="sc-sub-label">Hari Praktik Dokter</label>
                    <select id="hari" name="hari" class="sc-sub-control">
                        <option value="">Semua hari</option>
                        @foreach (['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'] as $hari)
                            <option value="{{ $hari }}" @selected(request('hari') === $hari)>{{ $hari }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="jenis" class="sc-sub-label">Jenis Rumah Sakit</label>
                    <select id="jenis" name="jenis" class="sc-sub-control">
                        <option value="">Semua jenis</option>
                        @foreach (($opsi['jenis'] ?? []) as $jenis)
                            <option value="{{ $jenis }}" @selected(request('jenis') === $jenis)>{{ $jenis }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="asuransi" class="sc-sub-label">Asuransi Rekanan</label>
                    <select id="asuransi" name="asuransi" title="Jika dipilih bersama BPJS, RS harus memenuhi keduanya." class="sc-sub-control">
                        <option value="">Semua asuransi</option>
                        @foreach (($opsi['asuransi'] ?? []) as $asuransi)
                            <option value="{{ $asuransi }}" @selected(request('asuransi') === $asuransi)>{{ $asuransi }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Tier 3: Interactive Pill Toggles & Hint --}}
            <div class="sc-footer-row">
                <div class="sc-chip-group">
                    <label class="sc-chip">
                        <input type="checkbox" name="bpjs" value="1" @checked(request()->boolean('bpjs'))>
                        <span>Menerima BPJS Kesehatan</span>
                    </label>

                    <label class="sc-chip" title="Memerlukan izin lokasi. Jarak berupa garis lurus, bukan jarak berkendara.">
                        <input id="urut-terdekat" type="checkbox" @checked(request()->filled('lat') && request()->filled('lon'))>
                        <span>Urutkan Terdekat (GPS)</span>
                    </label>
                </div>

                <span class="sc-micro-note">Spesialis dicocokkan dengan data RDF &bull; BPJS &amp; asuransi berlaku bersamaan jika keduanya dipilih.</span>
            </div>

            <p id="gps-status" role="status" aria-live="polite" class="mt-2 text-xs text-slate-500 empty:hidden"></p>
            <input type="hidden" name="lat" id="filter-lat" value="{{ request('lat') }}" disabled>
            <input type="hidden" name="lon" id="filter-lon" value="{{ request('lon') }}" disabled>
        </form>
    </section>

    {{-- DAFTAR RUMAH SAKIT --}}
    <section>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex flex-wrap items-baseline gap-2">
                <h2 class="text-lg font-bold text-slate-900">Daftar Rumah Sakit</h2>
                <span class="text-xs font-medium text-slate-500">({{ number_format($rumahSakit->total(), 0, ',', '.') }} rumah sakit ditemukan)</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($activeFiltersCount > 0)
                    <span class="sc-status-pill">
                        {{ $activeFiltersCount }} filter aktif
                    </span>
                @endif
                @if (request()->filled('lat') && request()->filled('lon'))
                    <span class="sc-status-pill sc-status-pill--gps">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-5.5 7-12a7 7 0 10-14 0c0 6.5 7 12 7 12z"/>
                            <circle cx="12" cy="9" r="2"/>
                        </svg>
                        Diurutkan dari terdekat
                    </span>
                @endif
            </div>
        </div>

        @if ($rumahSakit->isEmpty())
            <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center">
                <h3 class="font-semibold text-slate-900">Tidak ada rumah sakit yang cocok</h3>
                <p class="mt-2 text-sm text-slate-500">Coba ubah spesialisasi, hari praktik, layanan, atau metode pembayaran.</p>
                <a href="{{ route('rumah-sakit.index') }}" class="mt-4 inline-block text-sm font-semibold text-brand hover:underline">Reset pencarian</a>
            </div>
        @else
            <div class="sc-rs-grid">
                @foreach ($rumahSakit as $rs)
                    <article class="sc-card">
                        <div class="sc-card-media">
                            <img src="{{ $rs['foto'] }}" alt="{{ $rs['nama'] }}" loading="lazy"
                                 class="sc-card-img"
                                 onerror="this.onerror=null;this.src='{{ asset('images/logo.png') }}';">
                            @if (isset($rs['jarak_km']) && $rs['jarak_km'] !== null)
                                <div class="sc-distance-badge" title="Jarak garis lurus dari lokasimu">
                                    <svg class="sc-distance-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 21s7-5.5 7-12a7 7 0 10-14 0c0 6.5 7 12 7 12z"/>
                                        <circle cx="12" cy="9" r="2.2"/>
                                    </svg>
                                    <span class="sc-distance-val">{{ number_format($rs['jarak_km'], 1, ',', '.') }} km</span>
                                    <span class="sc-distance-sub">dari kamu</span>
                                </div>
                            @endif
                        </div>

                        <div class="sc-card-body">
                            @if (!empty($rs['lokasi']))
                                <p class="text-xs font-semibold text-brand">{{ $rs['lokasi'] }}</p>
                            @endif

                            <h3 class="sc-clamp-2 mt-1 text-[15px] font-bold leading-snug text-slate-900">{{ $rs['nama'] }}</h3>

                            <p class="sc-clamp-2 mt-1 text-xs leading-relaxed text-slate-500">{{ $rs['alamat'] ?? 'Alamat belum tersedia' }}</p>

                            @if (($rs['menerimaBPJS'] ?? null) === true)
                                <span class="sc-bpjs-badge">
                                    <span class="sc-bpjs-dot"></span>
                                    Menerima BPJS
                                </span>
                            @endif

                            <div class="sc-card-actions">
                                <a href="{{ route('rumah-sakit.show', $rs['id']) }}" class="sc-btn-detail bg-brand">
                                    Lihat Detail
                                </a>
                                @php
                                    // Nama tempat lebih sesuai daripada koordinat yang bisa
                                    // diterjemahkan Google Maps menjadi alamat jalan.
                                    $tujuanMaps = implode(', ', array_filter([
                                        trim((string) ($rs['nama'] ?? '')),
                                        trim((string) ($rs['lokasi'] ?? '')),
                                        'Sumatera Utara, Indonesia',
                                    ]));
                                    $paramsDirections = [
                                        'api' => '1',
                                        'destination' => $tujuanMaps,
                                    ];
                                    // Gunakan Place ID jika sudah tersedia pada data RS.
                                    $placeId = trim((string) ($rs['place_id'] ?? $rs['google_place_id'] ?? $rs['googlePlaceId'] ?? ''));
                                    if ($placeId !== '') {
                                        $paramsDirections['destination_place_id'] = $placeId;
                                    }
                                    $directionsUrl = 'https://www.google.com/maps/dir/?' . http_build_query($paramsDirections);
                                @endphp
                                <a href="{{ $directionsUrl }}"
                                   target="_blank" rel="noopener noreferrer"
                                   class="sc-btn-directions">
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
                                    </svg>
                                    <span>Directions</span>
                                </a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="mt-8">{{ $rumahSakit->links() }}</div>
        @endif
    </section>
</main>

<script>
(function () {
    const form = document.getElementById('smart-hospital-filter');
    if (!form) return;
    const nearest = document.getElementById('urut-terdekat');
    const lat = document.getElementById('filter-lat');
    const lon = document.getElementById('filter-lon');
    const status = document.getElementById('gps-status');
    const submit = document.getElementById('filter-submit');
    let submitting = false;

    form.addEventListener('submit', function (event) {
        if (submitting) return;
        lat.disabled = true;
        lon.disabled = true;
        if (!nearest.checked) return;
        event.preventDefault();
        if (!navigator.geolocation) {
            status.textContent = 'Browser tidak mendukung GPS. Hasil ditampilkan berdasarkan nama.';
            submitting = true;
            form.submit();
            return;
        }
        submit.disabled = true;
        submit.textContent = 'Mencari lokasi...';
        status.textContent = 'Meminta izin lokasi perangkat...';
        navigator.geolocation.getCurrentPosition(function (position) {
            lat.value = position.coords.latitude;
            lon.value = position.coords.longitude;
            lat.disabled = false;
            lon.disabled = false;
            submitting = true;
            form.submit();
        }, function () {
            status.textContent = 'Lokasi tidak tersedia. Pencarian tetap dilanjutkan tanpa urutan jarak.';
            submitting = true;
            form.submit();
        }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 });
    });
})();
</script>
@endsection