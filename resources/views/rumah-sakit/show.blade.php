@extends('layouts.app')

@section('title', $rs['nama'].' - SUMUTCARE')

@section('og')
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="SUMUTCARE">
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
    $mapsQuery = trim($nama.', '.$lokasi.', '.$alamat, ', ');
    $mapsUrl = 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($mapsQuery);
    $pesanShare = "Haloow! Aku mau berbagi informasi rumah sakit yang mungkin berguna buat kamu.\n\n"
        ."🏥 ".$nama."\n📍 ".($alamat ?: 'Alamat belum tersedia')."\n\n"
        ."Kamu bisa melihat informasi lengkap rumah sakit ini melalui SUMUTCARE:\n"
        .url()->current()."\n\nSemoga informasinya membantu!";
    $waUrl = 'https://wa.me/?text='.rawurlencode($pesanShare);
    $bedRows = collect($kamar ?? []);
    $bedTotal = $bedRows->sum(fn($item) => (int)($item['total'] ?? 0));
    $bedKosong = $bedRows->sum(fn($item) => (int)($item['kosong'] ?? 0));
    $bedTerisi = $bedRows->sum(fn($item) => (int)($item['terisi'] ?? 0));
@endphp
<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap');
.sc-page {
    font-family:Inter,system-ui,sans-serif;
    background:#f8fafc;
    color:#0f172a;
    min-height:75vh
}
.sc-page h1,.sc-page h2,.sc-page h3 {
    font-family:'Plus Jakarta Sans',Inter,sans-serif
}
.sc-container {
    max-width:1320px;
    margin:auto;
    padding:36px 28px 80px
}
.sc-back {
    display:inline-flex;
    align-items:center;
    gap:8px;
    color:#5b21b6;
    font-weight:600;
    font-size:13px;
    text-decoration:none;
    margin-bottom:20px
}
.sc-card {
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:20px;
    box-shadow:0 8px 24px -8px rgba(15,23,42,.06)
}
.sc-hero {
    display:grid;
    grid-template-columns:minmax(0,1.02fr) minmax(0,1.2fr);
    gap:28px;
    padding:24px
}
.sc-photo {
    width:100%;
    height:350px;
    object-fit:cover;
    border-radius:14px;
    background:#f1f5f9
}
.sc-kicker {
    display:inline-block;
    padding:7px 12px;
    background:#f5f3ff;
    color:#5b21b6;
    border-radius:999px;
    font-size:12px;
    font-weight:700
}
.sc-title {
    font-size:clamp(28px,3vw,39px);
    line-height:1.16;
    letter-spacing:-.035em;
    margin:14px 0 12px;
    font-weight:800
}
.sc-muted {
    color:#64748b
}
.sc-location {
    display:flex;
    align-items:center;
    gap:8px;
    font-size:14px;
    font-weight:600;
    color:#475569
}
.sc-description {
    font-size:14px;
    line-height:1.8;
    color:#475569;
    margin:18px 0
}
.sc-contacts {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-top:22px
}
.sc-contact {
    display:inline-flex;
    align-items:center;
    gap:9px;
    padding:11px 13px;
    border:1px solid #e2e8f0;
    border-radius:12px;
    font-size:13px;
    font-weight:600;
    color:#1e293b;
    text-decoration:none;
    overflow-wrap:anywhere;
    background:white
}
.sc-contact:hover {
    border-color:#c4b5fd;
    background:#faf8ff
}
.sc-contact svg,.sc-tab svg,.sc-btn svg {
    width:18px;
    height:18px;
    flex-shrink:0
}
.sc-btn {
    display:inline-flex;
    justify-content:center;
    align-items:center;
    gap:9px;
    padding:13px 18px;
    border-radius:12px;
    background:#5b21b6;
    color:white;
    font-weight:700;
    font-size:13px;
    text-decoration:none;
    border:1px solid #5b21b6;
    cursor:pointer;
    transition:background .18s,transform .18s
}
.sc-btn:hover {
    background:#4c1d95;
    transform:translateY(-1px)
}
.sc-btn:disabled {
    opacity:.6;
    cursor:wait
}
.sc-btn-outline {
    background:white;
    color:#5b21b6;
    border-color:#ddd6fe
}
.sc-btn-outline:hover {
    background:#f5f3ff
}
.sc-tabs {
    display:flex;
    justify-content:center;
    gap:24px;
    border-bottom:1px solid #e2e8f0;
    margin-top:30px;
    overflow-x:auto
}
.sc-tab {
    display:flex;
    align-items:center;
    gap:9px;
    border:0;
    border-bottom:3px solid transparent;
    padding:17px 12px;
    background:transparent;
    color:#64748b;
    white-space:nowrap;
    font-size:14px;
    font-weight:700;
    cursor:pointer
}
.sc-tab[aria-selected=true] {
    border-bottom-color:#6d28d9;
    color:#5b21b6
}
.sc-panel {
    padding-top:24px;
    animation:sc-fade .22s ease-out
}
.sc-panel[hidden] {
    display:none!important
}
@keyframes sc-fade {
    from {
        opacity:.35;
        transform:translateY(5px)
    }
    to {
        opacity:1;
        transform:translateY(0)
    }
}
.sc-map-grid {
    display:grid;
    grid-template-columns:minmax(0,1.75fr) minmax(275px,.85fr);
    gap:18px
}
.sc-map-shell {
    padding:12px
}
.sc-map {
    height:390px;
    border-radius:13px;
    background:#e9eff5;
    overflow:hidden
}
.sc-distance {
    padding:30px;
    display:flex;
    flex-direction:column;
    justify-content:center;
    gap:18px
}
.sc-distance h2 {
    font-size:15px;
    font-weight:700
}
.sc-distance-value {
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:clamp(30px,3.5vw,44px);
    font-weight:800;
    letter-spacing:-.04em;
    color:#20165d
}
.sc-note {
    font-size:12px;
    line-height:1.65;
    color:#64748b
}
.sc-info-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:14px
}
.sc-stat {
    padding:20px
}
.sc-stat-label {
    font-size:12px;
    color:#64748b;
    margin-bottom:9px
}
.sc-stat-value {
    font-size:23px;
    font-weight:800
}
.sc-table {
    width:100%;
    border-collapse:collapse;
    font-size:13px
}
.sc-table th,.sc-table td {
    padding:14px;
    text-align:left;
    border-bottom:1px solid #e2e8f0
}
.sc-table th {
    color:#64748b;
    background:#f8fafc;
    font-weight:600
}
.sc-detail {
    padding:26px
}
.sc-detail h2 {
    font-size:20px;
    font-weight:800;
    margin-bottom:16px
}
.sc-facts {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px
}
.sc-fact {
    border:1px solid #e2e8f0;
    border-radius:12px;
    padding:14px
}
.sc-fact small {
    display:block;
    color:#64748b;
    font-size:12px;
    margin-bottom:7px
}
.sc-fact strong {
    font-size:14px
}
.sc-foot {
    margin-top:22px;
    font-size:12px;
    color:#64748b
}
.sc-map-fallback {
    height:100%;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:22px;
    text-align:center;
    color:#64748b;
    font-size:14px
}
.sc-location-status {
    margin:0;
    min-height:0
}
.sc-location-status:empty {
    display:none
}
.sc-page a:focus-visible,.sc-page button:focus-visible {
    outline:3px solid #c4b5fd;
    outline-offset:3px
}
@media(max-width:850px) {
    .sc-hero,.sc-map-grid {
        grid-template-columns:1fr
    }
    .sc-photo {
        height:280px
    }
    .sc-map {
        height:360px
    }
    .sc-tabs {
        gap:6px
    }
}
@media(max-width:560px) {
    .sc-tabs {
        justify-content:flex-start
    }
    .sc-container {
        padding:20px 14px 56px
    }
    .sc-hero {
        padding:14px;
        gap:16px
    }
    .sc-photo {
        height:230px
    }
    .sc-contacts {
        display:grid;
        grid-template-columns:1fr 1fr
    }
    .sc-contact {
        min-width:0
    }
    .sc-contact:last-child {
        grid-column:1/-1
    }
    .sc-tabs {
        gap:0
    }
    .sc-tab {
        font-size:12px;
        padding:15px 10px
    }
    .sc-tab svg {
        width:15px;
        height:15px
    }
    .sc-facts {
        grid-template-columns:1fr
    }
    .sc-map {
        height:310px
    }
}
@media(prefers-reduced-motion:reduce) {
    .sc-panel {
        animation:none
    }
    .sc-btn {
        transition:none
    }
}
.sc-page {
    font-size:15px
}
.sc-hero {
    gap:34px;
    padding:30px;
    grid-template-columns:minmax(0,1fr) minmax(0,1.32fr)
}
.sc-description {
    font-size:15px
}
.sc-contact {
    font-size:13px;
    padding:12px 15px
}
.sc-whatsapp,.sc-whatsapp:hover {
    background:#079b61!important;
    border-color:#079b61!important;
    color:#fff!important;
    box-shadow:0 5px 12px rgba(7,155,97,.12)
}
.sc-whatsapp:hover {
    background:#078451!important
}
.sc-whatsapp span {
    font-size:10px
}
.sc-tabs {
    gap:20px
}
.sc-tab {
    font-size:14px;
    text-decoration:none;
    transition:color .18s
}
.sc-tab:hover {
    color:#5b21b6
}
.sc-count {
    background:#ecfdf5;
    border:1px solid #a7f3d0;
    border-radius:999px;
    padding:4px 9px;
    color:#047857;
    font-size:11px
}
.sc-section-heading {
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:21px;
    font-weight:800;
    letter-spacing:-.025em;
    margin:0 0 16px
}
.sc-panel {
    scroll-margin-top:90px;
    padding-top:28px
}
.sc-bed-section {
    margin-top:22px
}
.sc-section-head {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:16px;
    margin-bottom:20px
}
.sc-section-head .sc-section-heading {
    margin-bottom:5px
}
.sc-availability-badge {
    background:#ecfdf5;
    border:1px solid #a7f3d0;
    border-radius:999px;
    padding:10px 13px;
    font-size:12px;
    color:#047857;
    font-weight:700;
    white-space:nowrap
}
.sc-bed-summary {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:20px;
    padding:24px 28px;
    margin-bottom:20px
}
.sc-bed-summary>div {
    border-right:1px solid #e2e8f0
}
.sc-bed-summary>div:nth-child(3) {
    border:0
}
.sc-bed-summary .sc-note {
    grid-column:1/-1
}
.sc-stat-label {
    display:block;
    font-size:12px
}
.sc-summary-number {
    display:block;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:31px;
    margin-top:7px;
    line-height:1.2;
    color:#172033
}
.sc-green {
    color:#059669
}
.sc-bed-grid {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:18px
}
.sc-bed-card {
    padding:22px;
    min-width:0;
    transition:box-shadow .2s,transform .2s
}
.sc-bed-card:hover {
    transform:translateY(-2px);
    box-shadow:0 12px 28px -14px rgba(15,23,42,.2)
}
.sc-bed-top {
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    gap:10px;
    min-height:52px
}
.sc-bed-top h3 {
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:15px;
    font-weight:700;
    line-height:1.5
}
.sc-bed-status {
    font-size:11px;
    font-weight:700;
    border-radius:999px;
    padding:6px 9px;
    white-space:nowrap
}
.is-available {
    background:#ecfdf5;
    color:#047857;
    border:1px solid #a7f3d0
}
.is-low {
    background:#fffbeb;
    color:#b45309;
    border:1px solid #fde68a
}
.is-full {
    background:#f1f5f9;
    color:#64748b;
    border:1px solid #e2e8f0
}
.sc-bed-amount {
    display:flex;
    justify-content:space-between;
    gap:8px;
    align-items:end;
    margin-top:16px;
    font-size:12px;
    color:#64748b
}
.sc-bed-amount strong {
    font-size:17px;
    color:#0f172a;
    white-space:nowrap
}
.sc-bed-amount small {
    font-size:12px;
    color:#64748b
}
.sc-bed-track {
    height:8px;
    border-radius:999px;
    background:#eef2f7;
    overflow:hidden;
    margin-top:12px
}
.sc-bed-track>div {
    height:100%;
    border-radius:999px;
    transition:width .4s
}
.sc-bed-updated {
    margin-top:12px
}
.sc-empty {
    padding:30px;
    color:#64748b
}
.sc-detail {
    margin-top:12px
}
.sc-map {
    height:430px
}
@media(max-width:1000px) {
    .sc-bed-grid {
        grid-template-columns:repeat(2,minmax(0,1fr))
    }
    .sc-hero {
        grid-template-columns:1fr 1fr
    }
}
@media(max-width:850px) {
    .sc-hero,.sc-map-grid {
        grid-template-columns:1fr
    }
    .sc-container {
        padding:26px 20px 60px
    }
    .sc-photo {
        height:300px
    }
}
@media(max-width:600px) {
    .sc-container {
        padding:20px 14px 48px
    }
    .sc-hero {
        padding:16px
    }
    .sc-bed-grid {
        grid-template-columns:1fr
    }
    .sc-bed-summary {
        gap:12px;
        padding:18px
    }
    .sc-summary-number {
        font-size:24px
    }
    .sc-bed-summary .sc-stat-label {
        font-size:11px
    }
    .sc-section-head {
        align-items:flex-start;
        flex-direction:column
    }
    .sc-tabs {
        gap:8px
    }
    .sc-tab {
        font-size:12px;
        padding:12px 8px
    }
    .sc-count {
        display:none
    }
    .sc-contacts {
        grid-template-columns:1fr
    }
    .sc-contact:last-child {
        grid-column:auto
    }
    .sc-map {
        height:320px
    }
}
.sc-page .sc-contacts {
    display:flex;
    flex-wrap:nowrap;
    align-items:stretch;
    gap:8px;
    margin-top:22px;
    width:100%
}
.sc-page .sc-contacts .sc-contact {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    min-width:0;
    max-width:100%;
    white-space:nowrap;
    overflow-wrap:normal;
    font-size:clamp(10px,.83vw,12px);
    padding:11px 10px;
    line-height:1.3;
    text-align:center;
    flex:0 1 auto
}
.sc-page .sc-contacts .sc-whatsapp {
    flex:0 0 auto;
    background:#079b61!important;
    color:#fff!important;
    border-color:#079b61!important;
    font-weight:700
}
.sc-page .sc-contacts .sc-whatsapp:hover {
    background:#078451!important
}
@media(max-width:1100px) {
    .sc-page .sc-contacts {
        flex-wrap:wrap
    }
    .sc-page .sc-contacts .sc-contact {
        font-size:12px
    }
}
@media(max-width:600px) {
    .sc-page .sc-contacts {
        display:flex;
        flex-wrap:wrap
    }
    .sc-page .sc-contacts .sc-contact {
        white-space:normal;
        flex:1 1 calc(50% - 8px)
    }
    .sc-page .sc-contacts .sc-whatsapp {
        flex:1 1 100%
    }
}
@media(prefers-reduced-motion:reduce) {
    .sc-bed-card,.sc-bed-track>div {
        transition:none
    }
}
.sc-page .sc-contacts {
    display:flex;
    flex-wrap:wrap;
    gap:9px;
    align-items:stretch
}
.sc-page .sc-contacts .sc-contact {
    font-size:12px;
    white-space:normal;
    overflow-wrap:anywhere
}
.sc-page .sc-contacts .sc-whatsapp {
    background:#079b61!important;
    color:white!important;
    border-color:#079b61!important
}
.sc-page .sc-contacts .sc-whatsapp:hover {
    background:#078451!important
}
.sc-page .sc-contact {
    transition:background .18s,border-color .18s
}
.sc-page .sc-bed-section {
    display:block
}
.sc-travel-time {
    font-size:13px;
    font-weight:700;
    color:#5b21b6;
    min-height:18px
}
</style>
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
    <div class="sc-location">📍 <span>{{ $lokasi ?: ($alamat ?: 'Sumatera Utara') }}</span></div>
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
    <div><h2 class="sc-section-heading">Ketersediaan Tempat Tidur</h2><p class="sc-note">Data SIRANAP Kementerian Kesehatan RI. Ketersediaan dapat berubah.</p></div>
    @if($bedRows->isNotEmpty())<span class="sc-availability-badge">{{ number_format($bedKosong,0,',','.') }} tempat tidur kosong</span>@endif
   </div>
   @if(!empty($errorKamar))
    <div class="sc-card sc-empty">{{ $errorKamar }}</div>
   @elseif($bedRows->isNotEmpty())
    <div class="sc-bed-summary sc-card">
     <div><span class="sc-stat-label">Tempat tidur kosong</span><strong class="sc-summary-number sc-green">{{ number_format($bedKosong,0,',','.') }}</strong></div>
     <div><span class="sc-stat-label">Total kapasitas terdata</span><strong class="sc-summary-number">{{ number_format($bedTotal,0,',','.') }}</strong></div>
     <div><span class="sc-stat-label">Tempat tidur terisi</span><strong class="sc-summary-number">{{ number_format($bedTerisi,0,',','.') }}</strong></div>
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
       <div class="sc-bed-top"><h3>{{ $item['kategori'] ?? 'Jenis kamar' }}</h3>
        <span class="sc-bed-status {{ $kosong === 0 ? 'is-full' : ($kosong <= 3 ? 'is-low' : 'is-available') }}">{{ $status }}</span>
       </div>
       <div class="sc-bed-amount"><span>Tempat tidur kosong</span><strong>{{ $kosong }} <small>/ {{ $kapasitas }}</small></strong></div>
       <div class="sc-bed-track"><div style="width:{{ $persen }}%;background:{{ $kosong === 0 ? '#cbd5e1' : ($kosong <= 3 ? '#f59e0b' : '#10b981') }}"></div></div>
       @if(!empty($item['update']))<p class="sc-note sc-bed-updated">Pembaruan: {{ $item['update'] }}</p>@endif
      </article>
     @endforeach
    </div>
    <div class="sc-card" style="overflow-x:auto;margin-top:20px">
     <table class="sc-table">
      <thead><tr><th>Jenis Kamar</th><th>Total</th><th>Terisi</th><th>Kosong</th><th>Update</th></tr></thead>
      <tbody>
       @foreach($bedRows as $item)
        <tr><td>{{ $item['kategori'] ?? '-' }}</td><td>{{ $item['total'] ?? '-' }}</td><td>{{ $item['terisi'] ?? '-' }}</td><td>{{ $item['kosong'] ?? '-' }}</td><td>{{ $item['update'] ?? '-' }}</td></tr>
       @endforeach
      </tbody>
     </table>
    </div>
   @else
    <div class="sc-card sc-empty">Data ketersediaan tempat tidur belum tersedia untuk rumah sakit ini.</div>
   @endif
  </section>
  <section class="sc-panel" id="sc-panel-tentang">
   <div class="sc-card sc-detail">
    <h2>Tentang {{ $nama }}</h2>
    <p class="sc-description">{{ $desc ?: 'Deskripsi rumah sakit belum tersedia.' }}</p>
    <div class="sc-facts">
     @if($jenis)<div class="sc-fact"><small>Jenis rumah sakit</small><strong>{{ $jenis }}</strong></div>@endif
     @if($tipe)<div class="sc-fact"><small>Tipe rumah sakit</small><strong>{{ $tipe }}</strong></div>@endif
     @if($kepemilikan)<div class="sc-fact"><small>Kepemilikan</small><strong>{{ $kepemilikan }}</strong></div>@endif
     @if($bpjs !== null && $bpjs !== '')<div class="sc-fact"><small>BPJS</small><strong>{{ is_bool($bpjs) ? ($bpjs ? 'Ya' : 'Tidak') : $bpjs }}</strong></div>@endif
     @if($alamat)<div class="sc-fact"><small>Alamat</small><strong>{{ $alamat }}</strong></div>@endif
     @if(!empty($rs['kodeSarana']))<div class="sc-fact"><small>Kode sarana</small><strong>{{ $rs['kodeSarana'] }}</strong></div>@endif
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

                <div class="flex flex-1 items-center justify-evenly divide-x divide-gray-200 rounded-lg border border-gray-200 bg-white">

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
                <a href="{{ $infoKota['uri'] }}"
                   target="_blank"
                   rel="noopener"
                   class="underline hover:text-gray-600">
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
