@extends('layouts.app')

@section('title', $rs['nama'].' - XtraHealth')

@section('og')
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="XtraHealth">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="{{ $rs['nama'] }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit($rs['alamat'] ?? 'Rumah sakit di Sumatera Utara', 150) }}">
    <meta property="og:image" content="{{ $rs['foto'] }}">
    <meta property="og:url" content="{{ url()->current() }}">
@endsection

@section('content')
@php
    $nama = $rs['nama'] ?? 'Rumah Sakit';
    $alamat = $rs['alamat'] ?? '';
    $lokasi = $rs['lokasi'] ?? '';
    $kecamatan = $kecamatan ?? ($rs['kecamatan'] ?? ($rs['namaKecamatan'] ?? ($rs['kec'] ?? null)));
    $kelurahan = $kelurahan ?? ($rs['kelurahan'] ?? ($rs['desa'] ?? ($rs['namaKelurahan'] ?? ($rs['kel'] ?? null))));
    $lat = $rs['lat'] ?? $rs['latitude'] ?? null;
    $lon = $rs['lon'] ?? $rs['long'] ?? $rs['longitude'] ?? null;
    $koordinatValid = is_numeric($lat) && is_numeric($lon)
        && (float)$lat >= -90 && (float)$lat <= 90
        && (float)$lon >= -180 && (float)$lon <= 180;
    $jenis = $rs['jenis'] ?? $rs['jenisRS'] ?? null;
    $tipe = $rs['tipe'] ?? $rs['tipeRS'] ?? null;
    $kepemilikan = $rs['kepemilikan'] ?? null;
    $bpjs = $rs['bpjs'] ?? null;
    $telepon = $rs['telepon'] ?? null;
    $email = $rs['email'] ?? null;
    $website = $rs['website'] ?? null;
    $websiteUrl = $website ? (preg_match('~^https?://~i', $website) ? $website : 'https://'.$website) : null;
    $telHref = $telepon ? preg_replace('/[^\d+]/', '', $telepon) : null;
    $desc = $rs['deskripsi'] ?? null;

    $wilayahSingkat = collect([$kelurahan, $kecamatan, $lokasi])
        ->map(fn($v) => is_string($v) ? trim($v) : '')
        ->filter()
        ->implode(', ');

    $mapsQuery = trim($nama.', '.($wilayahSingkat ?: $lokasi).', '.$alamat, ', ');
    $mapsUrl = 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($mapsQuery);
    $pesanShare = "Haloow! Aku mau berbagi informasi rumah sakit yang mungkin berguna buat kamu.\n\n"
        ."🏥 ".$nama."\n📍 ".($alamat ?: 'Alamat belum tersedia')."\n\n"
        ."Kamu bisa melihat informasi lengkap rumah sakit ini melalui XtraHealth:\n"
        .url()->current()."\n\nSemoga informasinya membantu ya!";
    $waUrl = 'https://wa.me/?text='.rawurlencode($pesanShare);
    $bedRows = collect($kamar ?? []);
    $bedTotal = $bedRows->sum(fn($item) => (int)($item['total'] ?? 0));
    $bedKosong = $bedRows->sum(fn($item) => (int)($item['kosong'] ?? 0));
    $bedTerisi = $bedRows->sum(fn($item) => (int)($item['terisi'] ?? 0));

    $rawAsuransi = $asuransi ?? ($rs['asuransi'] ?? []);
    if (is_string($rawAsuransi)) {
        $asuransiList = collect(explode(',', $rawAsuransi))
            ->map(fn($item) => trim($item))
            ->filter()
            ->values();
    } else {
        $asuransiList = collect($rawAsuransi ?? [])
            ->map(fn($item) => is_array($item) ? ($item['nama'] ?? $item['label'] ?? '') : (string)$item)
            ->map(fn($item) => trim($item))
            ->filter()
            ->values();
    }

    $bpjsAktif = is_bool($bpjs)
        ? $bpjs
        : in_array(strtolower(trim((string)$bpjs)), ['1', 'true', 'ya', 'yes', 'aktif', 'tersedia'], true);

    $rawLayanan = $layanan ?? ($rs['layanan'] ?? []);
    if (is_string($rawLayanan)) {
        $layananList = collect(explode(',', $rawLayanan))
            ->map(fn($item) => trim($item))
            ->filter()
            ->values();
    } else {
        $layananList = collect($rawLayanan ?? [])
            ->map(fn($item) => is_array($item) ? ($item['nama'] ?? $item['label'] ?? '') : (string)$item)
            ->map(fn($item) => trim($item))
            ->filter()
            ->values();
    }
@endphp

<main class="sc-page" vocab="https://schema.org/"
      prefix="rs: https://XtraHealth.id/rs-sumut/ontology#"
      typeof="Hospital" resource="{{ $rs['uri'] ?? url()->current() }}">
<div class="sc-container">
    <a class="sc-back" href="{{ route('rumah-sakit.index') }}">← Kembali ke daftar rumah sakit</a>

    <section class="sc-card sc-hero" aria-labelledby="sc-hospital-name">
        <div>
            <img class="sc-photo" src="{{ $rs['foto'] ?? asset('images/logo.png') }}"
                alt="Foto {{ $nama }}" property="image" referrerpolicy="no-referrer"
                onerror="this.onerror=null;this.src='{{ asset('images/logo.png') }}'">
        </div>
        <div>
            @if($jenis)<span class="sc-kicker">{{ $jenis }}</span>@endif
            <h1 class="sc-title" id="sc-hospital-name" property="name">{{ $nama }}</h1>
            <div class="sc-location">📍 <span>{{ $wilayahSingkat ?: ($alamat ?: 'Sumatera Utara') }}</span></div>
            <p class="sc-description">{{ $desc ?: 'Informasi rumah sakit, lokasi, kontak, dan ketersediaan tempat tidur dapat dilihat pada halaman ini.' }}</p>
            <div class="sc-contacts">
                <a class="sc-contact sc-whatsapp" href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer">◉ Chat  WhatsApp</a>
                @if($telHref)<a class="sc-contact" href="tel:{{ $telHref }}" property="telephone">☎ {{ $telepon }}</a>@endif
                @if($email)<a class="sc-contact" href="mailto:{{ $email }}" property="email">✉ {{ $email }}</a>@endif
                @if($websiteUrl)<a class="sc-contact" href="{{ $websiteUrl }}" target="_blank" rel="noopener noreferrer" property="url">↗ Website RS</a>@endif
            </div>
        </div>
    </section>

    <nav class="sc-tabs" aria-label="Navigasi informasi rumah sakit">
        <a class="sc-tab" href="#sc-panel-lokasi">⌖ Lokasi &amp; Jarak</a>
        <a class="sc-tab" href="#sc-panel-bed">▤ Ketersediaan Tempat Tidur
            @if($bedRows->isNotEmpty())<span class="sc-count">{{ number_format($bedKosong,0,',','.') }} kosong</span>@endif
        </a>
        <a class="sc-tab" href="#sc-panel-layanan-asuransi">✦ Dokter, Layanan &amp; Asuransi</a>
        <a class="sc-tab" href="#sc-panel-tentang">ⓘ Tentang Rumah Sakit</a>
    </nav>

    <section class="sc-panel" id="sc-panel-lokasi">
        <h2 class="sc-section-heading">Lokasi &amp; Jarak</h2>
        <div class="sc-map-grid">
            <div class="sc-card sc-map-shell">
                <div id="sc-hospital-map" class="sc-map" aria-label="Peta lokasi {{ $nama }}">
                    <div class="sc-map-fallback">{{ $koordinatValid ? 'Memuat peta rumah sakit…' : 'Koordinat rumah sakit belum tersedia.' }}</div>
                </div>
            </div>
            <aside class="sc-card sc-distance">
                <h2>⌖ Jarak dari lokasi Anda</h2>
                <div class="sc-distance-value" id="sc-distance-value" aria-live="polite">— km</div>
                <p class="sc-note">Jarak perjalanan mengikuti jalan raya menuju rumah sakit.</p>
                <div class="sc-travel-time" id="sc-travel-time" aria-live="polite"></div>
                <a class="sc-btn" id="sc-directions-link" href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer">↗ Tunjukkan Arah (Google Maps)</a>
                <button class="sc-btn sc-btn-outline" id="sc-distance-button" type="button" @disabled(!$koordinatValid)>⌖ Hitung Jarak dari Lokasi Saya</button>
                <p class="sc-note sc-location-status" id="sc-location-status" role="status">{{ $koordinatValid ? '' : 'Koordinat RS belum tersedia.' }}</p>
            </aside>
        </div>
    </section>

    <section class="sc-panel sc-bed-section" id="sc-panel-bed">
        <div class="sc-section-head">
            <div>
                <h2 class="sc-section-heading">Ketersediaan Tempat Tidur</h2>
                <p class="sc-note">Data SIRANAP Kementerian Kesehatan RI. Ketersediaan dapat berubah.</p>
            </div>
            @if($bedRows->isNotEmpty())<span class="sc-availability-badge">{{ number_format($bedKosong,0,',','.') }} tempat tidur kosong</span>@endif
        </div>
        @if(!empty($errorKamar))
            <div class="sc-card sc-empty">{{ $errorKamar }}</div>
        @elseif($bedRows->isNotEmpty())
            <div class="sc-bed-summary sc-card">
                <div>
                    <span class="sc-stat-label">Tempat tidur kosong</span>
                    <strong class="sc-summary-number sc-green">{{ number_format($bedKosong,0,',','.') }}</strong>
                </div>
                <div>
                    <span class="sc-stat-label">Total kapasitas terdata</span>
                    <strong class="sc-summary-number">{{ number_format($bedTotal,0,',','.') }}</strong>
                </div>
                <div>
                    <span class="sc-stat-label">Tempat tidur terisi</span>
                    <strong class="sc-summary-number">{{ number_format($bedTerisi,0,',','.') }}</strong>
                </div>
                <p class="sc-note">Data terakhir dari SIRANAP, bukan jaminan tempat tidur tersedia saat tiba.</p>
            </div>

            <div class="sc-bed-grid">
            @foreach($bedRows as $item)
                @php
                    $kapasitas = max(0,(int)($item['total'] ?? 0));
                    $kosong = max(0,(int)($item['kosong'] ?? 0));
                    $persen = $kapasitas > 0 ? min(100,$kosong/$kapasitas*100) : 0;
                    $status = $kosong === 0 ? 'Penuh' : ($kosong <= 3 ? 'Terbatas' : 'Tersedia');
                @endphp

                <article class="sc-card sc-bed-card">
                    <div class="sc-bed-top">
                        <h3>{{ $item['kategori'] ?? 'Jenis kamar' }}</h3>
                        <span class="sc-bed-status {{ $kosong === 0 ? 'is-full' : ($kosong <= 3 ? 'is-low' : 'is-available') }}">{{ $status }}</span>
                    </div>
                    <div class="sc-bed-amount">
                        <span>Tempat tidur kosong</span>
                        <strong>{{ $kosong }} <small>/ {{ $kapasitas }}</small></strong>
                    </div>
                    <div class="sc-bed-track">
                        <div style="width:{{ $persen }}%;background:{{ $kosong === 0 ? '#cbd5e1' : ($kosong <= 3 ? '#f59e0b' : '#10b981') }}"></div>
                    </div>
                    @if(!empty($item['update']))
                        <p class="sc-note sc-bed-updated">Pembaruan: {{ $item['update'] }}</p>
                    @endif
                </article>
            @endforeach
            </div>

        @else
            <div class="sc-card sc-empty">Data ketersediaan tempat tidur belum tersedia untuk rumah sakit ini.</div>
        @endif
    </section>

    <section class="sc-panel" id="sc-panel-layanan-asuransi">
        <div class="sc-section-head">
            <div>
                <h2 class="sc-section-heading">Dokter, Layanan &amp; Asuransi</h2>
                <p class="sc-note">Informasi Dokter, layanan medis dan mitra asuransi yang didukung oleh {{ $nama }}.</p>
            </div>
        </div>

        <div class="sc-extra-grid">
            {{-- Kolom Kiri: Daftar Dokter di atas, Asuransi Rekanan di bawah --}}
            <div class="sc-extra-stack">
                {{-- Card 1: Daftar Dokter --}}
                <div class="sc-card sc-extra-card">
                    <div class="sc-extra-head">
                        <h3>Daftar Dokter</h3>
                        <span class="sc-extra-badge">{{ count($dokterList ?? []) }} dokter</span>
                    </div>

                    @if(!empty($dokterList))
                        <div class="sc-tag-list sc-tag-list--scroll">
                            @foreach(collect($dokterList)->sortBy('nama') as $d)
                                <a class="sc-tag-item sc-tag-item--link"
                                href="{{ route('dokter.show', $d['id']) }}"
                                title="{{ $d['spesialisasi'] ?? '' }}">
                                    <span class="sc-tag-title">{{ $d['nama'] }}</span>
                                    @if(!empty($d['spesialisasi']))
                                        <small class="sc-tag-sub">{{ $d['spesialisasi'] }}</small>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="sc-note">Data dokter belum tersedia untuk rumah sakit ini.</p>
                    @endif
                </div>

                {{-- Card 2: Asuransi Rekanan --}}
                <div class="sc-card sc-extra-card">
                    <div class="sc-extra-head">
                        <h3>Asuransi Rekanan</h3>
                        <span class="sc-extra-badge">{{ $asuransiList->count() }} mitra</span>
                    </div>

                    @if($asuransiList->isNotEmpty())
                        <div class="sc-tag-list">
                            @foreach($asuransiList as $itemAsuransi)
                                <span class="sc-tag-item {{ stripos($itemAsuransi, 'bpjs kesehatan') !== false ? 'sc-tag-item--accent' : '' }}">
                                    {{ $itemAsuransi }}
                                </span>
                            @endforeach
                        </div>
                    @else
                        <p class="sc-note">Informasi asuransi yang bekerja sama belum tersedia untuk rumah sakit ini.</p>
                    @endif
                </div>
            </div>

            {{-- Kolom Kanan: Layanan Tersedia --}}
            <div class="sc-card sc-extra-card sc-extra-card--full">
                <div class="sc-extra-head">
                    <h3>Layanan Tersedia</h3>
                    <span class="sc-extra-badge">{{ $layananList->count() }} layanan</span>
                </div>

                @if($layananList->isNotEmpty())
                    <div class="sc-tag-list sc-tag-list--scroll-lg">
                        @foreach($layananList as $itemLayanan)
                            <span class="sc-tag-item">{{ $itemLayanan }}</span>
                        @endforeach
                    </div>
                @else
                    <p class="sc-note">Informasi daftar layanan belum tersedia untuk rumah sakit ini.</p>
                @endif
            </div>
        </div>
    </section>

    <section class="sc-panel" id="sc-panel-tentang">
        <div class="sc-card sc-detail">
            <h2>Tentang {{ $nama }}</h2>
            <div class="sc-facts">
                @if($jenis)<div class="sc-fact"><small>Jenis rumah sakit</small><strong>{{ $jenis }}</strong></div>@endif
                @if($tipe)<div class="sc-fact"><small>Tipe rumah sakit</small><strong>{{ $tipe }}</strong></div>@endif
                @if($kepemilikan)<div class="sc-fact"><small>Kepemilikan</small><strong>{{ $kepemilikan }}</strong></div>@endif
                @if($bpjs !== null && $bpjs !== '')<div class="sc-fact"><small>BPJS</small><strong>{{ is_bool($bpjs) ? ($bpjs ? 'Ya' : 'Tidak') : $bpjs }}</strong></div>@endif
                @if($kelurahan)<div class="sc-fact"><small>Kelurahan / Desa</small><strong>{{ $kelurahan }}</strong></div>@endif
                @if($kecamatan)<div class="sc-fact"><small>Kecamatan</small><strong>{{ $kecamatan }}</strong></div>@endif
                @if($lokasi)<div class="sc-fact"><small>Kota / Kabupaten</small><strong>{{ $lokasi }}</strong></div>@endif
                @if($alamat)<div class="sc-fact"><small>Alamat</small><strong>{{ $alamat }}</strong></div>@endif
            </div>

            @if(!empty($infoKota))

            <section class="mt-8 rounded-xl border border-gray-200 bg-gray-50 p-5"
                 property="containedInPlace"
                 typeof="Place"
                 resource="{{ $infoKota['uri'] }}">

                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div class="min-w-0 md:max-w-xl">
                        <h2 class="text-base font-bold text-gray-800">
                            Layanan Kesehatan di
                            <span class="text-brand" property="name">
                                {{ $rs['lokasi'] }}
                            </span>
                        </h2>
                        @if(!empty($infoKota['abstrak']))
                            <p class="mt-1 line-clamp-2 text-xs text-gray-400">
                                {{ $infoKota['abstrak'] }}
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-1 flex-wrap items-center justify-evenly divide-x divide-gray-200 rounded-lg border border-gray-200 bg-white">
                        <div class="flex-1 px-4 py-2 text-center">
                            <p class="text-xs text-gray-500">RS Terdata</p>
                            <p class="text-base font-bold text-brand">
                                {{ $jumlahRsWilayah }}
                            </p>
                        </div>

                        @if(!empty($infoKota['populasi']))
                            <div class="flex-1 px-4 py-2 text-center">
                                <p class="text-xs text-gray-500">Populasi</p>
                                <p class="text-base font-bold text-brand">
                                    {{ number_format($infoKota['populasi'], 0, ',', '.') }}
                                </p>
                            </div>

                            @if($jumlahRsWilayah > 0)
                                <div class="flex-1 px-4 py-2 text-center">
                                    <p class="text-xs text-gray-500">
                                        Penduduk Per Rumah Sakit
                                    </p>
                                    <p class="text-base font-bold text-brand">
                                        {{ number_format(round($infoKota['populasi'] / $jumlahRsWilayah), 0, ',', '.') }}
                                    </p>
                                </div>
                            @endif
                        @endif
                    </div>
                </div>

                <p class="mt-3 text-xs text-gray-400">
                    Populasi &amp; info dari
                    <a href="{{ $infoKota['uri'] }}" target="_blank" rel="noopener" class="underline hover:text-gray-600">
                        Wikidata
                    </a>.
                </p>
            </section>

            @endif

        </div>
    </section>
</div>
</main>
@if($koordinatValid)

<script>
window.initHospitalMap = function () {
    const mapElement = document.getElementById('sc-hospital-map');
    const button = document.getElementById('sc-distance-button');
    const status = document.getElementById('sc-location-status');
    const distance = document.getElementById('sc-distance-value');
    const travelTime = document.getElementById('sc-travel-time');
    const directionsLink = document.getElementById('sc-directions-link');
    const destination = {
        lat: Number(@json((float) $lat)),
        lng: Number(@json((float) $lon))
    };

    const map = new google.maps.Map(mapElement, {
        center: destination,
        zoom: 14,
        mapTypeControl: false,
        streetViewControl: false,
        fullscreenControl: true
    });

    new google.maps.Marker({
        map,
        position: destination,
        title: @json($nama)
    });

    let originMarker = null;
    let routeLine = null;

    button.addEventListener('click', function () {
        if (!navigator.geolocation) {
            status.textContent = 'Browser tidak mendukung GPS.';
            return;
        }

        button.disabled = true;
        distance.textContent = '— km';
        travelTime.textContent = '';
        status.textContent = 'Membaca lokasi Anda…';

        navigator.geolocation.getCurrentPosition(async function (position) {
            const origin = {
                lat: position.coords.latitude,
                lng: position.coords.longitude
            };

            if (originMarker) originMarker.setMap(null);
            if (routeLine) {
                routeLine.setMap(null);
                routeLine = null;
            }

            originMarker = new google.maps.Marker({
                map,
                position: origin,
                title: 'Lokasi Anda',
                icon: {
                    path: google.maps.SymbolPath.CIRCLE,
                    scale: 8,
                    fillColor: '#2563eb',
                    fillOpacity: 1,
                    strokeColor: '#ffffff',
                    strokeWeight: 3
                }
            });

            directionsLink.href = 'https://www.google.com/maps/dir/?api=1'
                + '&origin=' + encodeURIComponent(origin.lat + ',' + origin.lng)
                + '&destination=' + encodeURIComponent(@json($mapsQuery))
                + '&travelmode=driving';

            status.textContent = 'Menghitung rute jalan raya…';
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 15000);

            try {
                const coordinates = [
                    origin.lng + ',' + origin.lat,
                    destination.lng + ',' + destination.lat
                ].join(';');
                const url = 'https://router.project-osrm.org/route/v1/driving/'
                    + coordinates + '?overview=full&geometries=geojson&steps=false';
                const response = await fetch(url, {
                    signal: controller.signal,
                    headers: { Accept: 'application/json' }
                });

                if (!response.ok) throw new Error('HTTP ' + response.status);
                const data = await response.json();
                const route = data.routes && data.routes[0];

                if (data.code !== 'Ok' || !route || !route.geometry || !Array.isArray(route.geometry.coordinates)) {
                    throw new Error(data.code || 'Rute tidak tersedia');
                }

                const path = route.geometry.coordinates.map(function (point) {
                    return { lat: point[1], lng: point[0] };
                });

                if (path.length < 2) throw new Error('Geometri rute tidak tersedia');

                routeLine = new google.maps.Polyline({
                    map,
                    path,
                    strokeColor: '#5b21b6',
                    strokeOpacity: 0.95,
                    strokeWeight: 5
                });

                const bounds = new google.maps.LatLngBounds();
                path.forEach(point => bounds.extend(point));
                map.fitBounds(bounds, 48);

                distance.textContent = new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: 1,
                    maximumFractionDigits: 1
                }).format(route.distance / 1000) + ' km';

                const minutes = Math.max(1, Math.ceil(route.duration / 60));
                const hours = Math.floor(minutes / 60);
                const remainingMinutes = minutes % 60;
                travelTime.textContent = 'Estimasi berkendara: '
                    + (hours ? hours + ' jam ' : '')
                    + (remainingMinutes ? remainingMinutes + ' menit' : '');
                status.textContent = '';
            } catch (error) {
                distance.textContent = '— km';
                travelTime.textContent = '';
                const bounds = new google.maps.LatLngBounds();
                bounds.extend(origin);
                bounds.extend(destination);
                map.fitBounds(bounds, 48);
                status.textContent = 'Rute jalan belum dapat dimuat. Gunakan Tunjukkan Arah untuk melihat navigasi di Google Maps.';
            } finally {
                clearTimeout(timeout);
                button.disabled = false;
            }
        }, function (error) {
            const messages = {
                1: 'Izin lokasi ditolak. Aktifkan izin lokasi browser.',
                2: 'Lokasi tidak tersedia.',
                3: 'Pencarian lokasi terlalu lama.'
            };
            status.textContent = messages[error.code] || 'Gagal membaca lokasi.';
            button.disabled = false;
        }, {
            enableHighAccuracy: true,
            timeout: 15000,
            maximumAge: 30000
        });
    });
};
</script>
<script async src="https://maps.googleapis.com/maps/api/js?key={{ urlencode(config('services.google_maps.key')) }}&callback=initHospitalMap&v=weekly"></script>
@endif
@endsection