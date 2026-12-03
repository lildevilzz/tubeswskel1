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

            {{-- Pagination: simpel, flat, warna ngikutin palet situs (brand + slate) --}}
            <nav aria-label="Navigasi halaman daftar rumah sakit"
                 class="mt-8 flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-slate-500">
                    Menampilkan
                    <span class="font-semibold text-slate-700">{{ $rumahSakit->firstItem() }}</span>
                    –
                    <span class="font-semibold text-slate-700">{{ $rumahSakit->lastItem() }}</span>
                    dari {{ number_format($rumahSakit->total(), 0, ',', '.') }} rumah sakit
                </p>

                <div class="flex items-center gap-1.5">
                    @php
                        $halAktif = $rumahSakit->currentPage();
                        $halAkhir = $rumahSakit->lastPage();
                        $mulai = max(1, $halAktif - 1);
                        $akhir = min($halAkhir, $halAktif + 1);
                    @endphp

                    {{-- Tombol sebelumnya --}}
                    @if ($rumahSakit->onFirstPage())
                        <span class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-400">‹ Sebelumnya</span>
                    @else
                        <a href="{{ $rumahSakit->previousPageUrl() }}" rel="prev"
                           class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-brand hover:text-brand">‹ Sebelumnya</a>
                    @endif

                    {{-- Halaman pertama + ellipsis kiri --}}
                    @if ($mulai > 1)
                        <a href="{{ $rumahSakit->url(1) }}"
                           class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-brand hover:text-brand">1</a>
                        @if ($mulai > 2)
                            <span class="px-1 text-xs text-slate-400">…</span>
                        @endif
                    @endif

                    {{-- Nomor halaman --}}
                    @for ($halaman = $mulai; $halaman <= $akhir; $halaman++)
                        @if ($halaman === $halAktif)
                            <span aria-current="page"
                                  class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-brand bg-brand text-xs font-semibold text-white">{{ $halaman }}</span>
                        @else
                            <a href="{{ $rumahSakit->url($halaman) }}"
                               class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-brand hover:text-brand">{{ $halaman }}</a>
                        @endif
                    @endfor

                    {{-- Halaman terakhir + ellipsis kanan --}}
                    @if ($akhir < $halAkhir)
                        @if ($akhir < $halAkhir - 1)
                            <span class="px-1 text-xs text-slate-400">…</span>
                        @endif
                        <a href="{{ $rumahSakit->url($halAkhir) }}"
                           class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-brand hover:text-brand">{{ $halAkhir }}</a>
                    @endif

                    {{-- Tombol berikutnya --}}
                    @if ($rumahSakit->hasMorePages())
                        <a href="{{ $rumahSakit->nextPageUrl() }}" rel="next"
                           class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-brand hover:text-brand">Berikutnya ›</a>
                    @else
                        <span class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-400">Berikutnya ›</span>
                    @endif
                </div>
            </nav>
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
