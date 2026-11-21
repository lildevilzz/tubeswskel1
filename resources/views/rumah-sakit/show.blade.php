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
<main class="mx-auto max-w-7xl px-10 py-10"
      vocab="https://schema.org/"
      prefix="rs: https://XtraHealth.id/rs-sumut/ontology#"
      typeof="Hospital" resource="{{ $rs['uri'] }}">

    <a href="{{ route('rumah-sakit.index') }}" class="text-sm font-semibold text-brand hover:underline">
        &larr; Kembali ke daftar rumah sakit
    </a>

    <div class="mt-6 grid gap-10 lg:grid-cols-[1fr_1.2fr]">

        {{-- foto --}}
        <img property="image" src="{{ $rs['foto'] }}" 
             alt="{{ $rs['nama'] }}"
             referrerpolicy="no-referrer"
             onerror="this.onerror=null;this.src='{{ asset('images/logo.png') }}';this.className='h-96 w-full rounded-2xl bg-gray-100 object-contain p-20'"
             class="h-96 w-full rounded-2xl bg-gray-100 object-cover lg:h-[28rem]">

        {{-- info --}}
        <section>
            <h1 property="name" class="text-4xl font-bold leading-tight">{{ $rs['nama'] }}</h1>

            <p class="mt-5 text-justify leading-relaxed text-gray-500">
                {{ $rs['deskripsi'] ?? 'Deskripsi rumah sakit belum tersedia.' }}
            </p>

            <h2 class="mt-8 text-lg font-bold">Informasi dan Kontak</h2>
            
            <ul class="mt-4 space-y-3">
                <li class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a7 7 0 0 0-7 7c0 5 7 13 7 13s7-8 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.500a2.500 2.500 0 0 1 0 5z"/></svg>
                    <span @if(!empty($rs['alamat'])) property="address" @endif>
                        {{ $rs['alamat'] ?? 'Alamat belum tersedia' }}
                    </span>
                </li>
                <li class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="currentColor"><path d="M6.600 10.800a15 15 0 0 0 6.600 6.600l2.200-2.200a1 1 0 0 1 1-.25 11 11 0 0 0 3.500.56 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.500a1 1 0 0 1 1 1c0 1.200.2 2.400.56 3.500a1 1 0 0 1-.25 1z"/></svg>
                    <span @if(!empty($rs['telepon'])) property="telephone" @endif>
                        {{ $rs['telepon'] ?? 'Telepon belum tersedia' }}
                    </span>
                </li>
                <li class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="currentColor"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm8 7 8-5H4l8 5zm0 2L4 8v10h16V8l-8 5z"/></svg>
                    <span @if(!empty($rs['email'])) property="email" @endif>
                        {{ $rs['email'] ?? 'Email belum tersedia' }}
                    </span>
                </li>
                <li class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
                    @if(!empty($rs['website']))
                        @php
                            $websiteUrl = preg_match('~^https?://~i', $rs['website']) 
                                ? $rs['website'] 
                                : 'https://' . $rs['website'];
                        @endphp
                        <a property="url" href="{{ $websiteUrl }}" target="_blank" rel="noopener noreferrer" class="font-medium text-brand hover:underline">
                            Kunjungi Website RS &nearr;
                        </a>
                    @else
                        <span class="text-gray-500">Website belum tersedia</span>
                    @endif
                </li>
            </ul>

            
            @php
                $pesanShare = "Haloow! Aku mau berbagi informasi rumah sakit yang mungkin berguna buat kamu.\n\n"
                    . "🏥 " . $rs['nama'] . "\n"
                    . "📍 " . ($rs['alamat'] ?? 'Alamat belum tersedia') . "\n\n"
                    . "Kamu bisa melihat informasi lengkap rumah sakit ini melalui XtraHealth:\n"
                    . url()->current() . "\n\n"
                    . "Semoga informasinya membantu!";
            @endphp

            <div class="mt-8 flex flex-wrap gap-4">

                {{-- Tombol Cek Lokasi --}}
                <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($rs['nama'].' Sumatera Utara') }}"
                target="_blank"
                rel="noopener"
                class="rounded-lg bg-brand px-6 py-3 font-semibold text-white hover:opacity-90">
                    Cek Lokasi
                </a>

                {{-- Tombol Bagikan WhatsApp --}}
                <a href="https://wa.me/?text={{ urlencode($pesanShare) }}"
                target="_blank"
                rel="noopener noreferrer"
                style="background-color: #16a34a; color: white;"
                class="inline-flex items-center justify-center gap-2 rounded-lg px-6 py-3 font-semibold hover:opacity-90 transition">

                    <svg xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="currentColor"
                        class="h-5 w-5">
                        <path d="M20.52 3.48A11.8 11.8 0 0 0 12.12 0C5.57 0 .23 5.34.23 11.89c0 2.1.55 4.15 1.6 5.96L.12 24l6.3-1.65a11.9 11.9 0 0 0 5.7 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.17-1.23-6.15-3.5-8.43ZM12.13 21.8a9.9 9.9 0 0 1-5.05-1.39l-.36-.21-3.74.98 1-3.65-.24-.37a9.85 9.85 0 1 1 8.39 4.64Zm5.42-7.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.47-.89-.8-1.49-1.78-1.66-2.08-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.87 1.22 3.07c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.5 1.69.64.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.42.25-.7.25-1.3.17-1.42-.08-.12-.27-.2-.57-.35Z"/>
                    </svg>

                    Bagikan Informasi RS
                </a>

            </div>

        </section>
    </div>

    {{-- KETERSEDIAAN TEMPAT TIDUR --}}
    <section class="mt-14 mb-0">

        <div class="flex flex-wrap items-center justify-between gap-3 mt-5">
            <h2 class="text-2xl font-bold">
                Ketersediaan Tempat Tidur
            </h2>
        </div>

        @if($errorKamar)

            <div class="mt-5 rounded-xl bg-yellow-50 p-5 text-yellow-800">
                {{ $errorKamar }}
            </div>

        @elseif(count($kamar) > 0)

            @php
                $totalBed = collect($kamar)->sum('total');
                $totalKosong = collect($kamar)->sum('kosong');
                $totalTerisi = collect($kamar)->sum('terisi');
            @endphp

            {{-- Ringkasan --}}
            <div style="display: flex; flex-direction: row; margin: 30px; justify-content: space-between;">

                <div class="rounded-xl bg-blue-50 p-5">
                    <p class="text-sm text-blue-700">Total Tempat Tidur</p>
                    <p class="mt-2 text-3xl font-bold text-blue-800">
                        {{ $totalBed }}
                    </p>
                </div>

                <div class="rounded-xl bg-green-50 p-5">
                    <p class="text-sm text-green-700">Tempat Tidur Kosong</p>
                    <p class="mt-2 text-3xl font-bold text-green-700">
                        {{ $totalKosong }}
                    </p>
                </div>

                <div class="rounded-xl bg-red-50 p-5">
                    <p class="text-sm text-red-700">Tempat Tidur Terisi</p>
                    <p class="mt-2 text-3xl font-bold text-red-700">
                        {{ $totalTerisi }}
                    </p>
                </div>

            </div>

            {{-- Detail kategori kamar --}}
            <div class="mt-7 overflow-x-auto rounded-xl border border-gray-200">

                <table class="w-full text-left text-sm">

                    <thead class="bg-gray-50 text-gray-600">
                        <tr>
                            <th class="px-5 py-4">Jenis Kamar</th>
                            <th class="px-5 py-4 text-center">Total</th>
                            <th class="px-5 py-4 text-center">Terisi</th>
                            <th class="px-5 py-4 text-center">Kosong</th>
                            <th class="px-5 py-4">Update</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">

                        @foreach($kamar as $item)

                            <tr>
                                <td class="px-5 py-4 font-semibold">
                                    {{ $item['kategori'] }}
                                </td>

                                <td class="px-5 py-4 text-center">
                                    {{ $item['total'] }}
                                </td>

                                <td class="px-5 py-4 text-center">
                                    {{ $item['terisi'] }}
                                </td>

                                <td class="px-5 py-4 text-center">
                                    <span class="font-bold
                                        {{ $item['kosong'] > 0
                                            ? 'text-green-600'
                                            : 'text-red-600' }}">
                                        {{ $item['kosong'] }}
                                    </span>
                                </td>

                                <td class="px-5 py-4 text-gray-500">
                                    {{ $item['update'] ?? '-' }}
                                </td>
                            </tr>

                        @endforeach

                    </tbody>
                </table>
            </div>

        @else

            <div class="mt-5 rounded-xl bg-gray-50 p-6 text-center text-gray-500">
                Data ketersediaan tempat tidur belum tersedia.
            </div>

        @endif

    </section>

    @if(!empty($infoKota))
        <section class="mt-8 rounded-xl border border-gray-200 bg-gray-50 p-5"
                 property="containedInPlace" typeof="Place" resource="{{ $infoKota['uri'] }}">
            <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                <div class="min-w-0 md:max-w-xl">
                    <h2 class="text-base font-bold text-gray-800">
                        Layanan Kesehatan di <span class="text-brand" property="name">{{ $rs['lokasi'] }}</span>
                    </h2>
                    @if($infoKota['abstrak'])
                        <p class="mt-1 line-clamp-2 text-xs text-gray-400">
                            {{ $infoKota['abstrak'] }}
                        </p>
                    @endif
                </div>

                <div class="flex flex-1 items-center justify-evenly divide-x divide-gray-200 rounded-lg border border-gray-200 bg-white">
                    <div class="flex-1 px-4 py-2 text-center">
                        <p class="text-xs text-gray-500">RS Terdata</p>
                        <p class="text-base font-bold text-brand">{{ $jumlahRsWilayah }}</p>
                    </div>

                    @if($infoKota['populasi'])
                        <div class="flex-1 px-4 py-2 text-center">
                            <p class="text-xs text-gray-500">Populasi</p>
                            <p class="text-base font-bold text-brand">{{ number_format($infoKota['populasi'], 0, ',', '.') }}</p>
                        </div>

                        @if($jumlahRsWilayah > 0)
                            <div class="flex-1 px-4 py-2 text-center">
                                <p class="text-xs text-gray-500">Penduduk Per Rumah Sakit</p>
                                <p class="text-base font-bold text-brand">{{ number_format(round($infoKota['populasi'] / $jumlahRsWilayah), 0, ',', '.') }}</p>
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            <p class="mt-3 text-xs text-gray-400">
                Populasi &amp; info dari
                <a href="{{ $infoKota['uri'] }}" target="_blank" rel="noopener" class="underline hover:text-gray-600">Wikidata</a>.
            </p>
        </section>
    @endif

</main>
@endsection