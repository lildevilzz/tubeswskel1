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
                    @isset($rs['website'])
                        <a property="url" href="{{ $rs['website'] }}" target="_blank" rel="noopener" class="text-brand hover:underline">{{ $rs['website'] }}</a>
                    @else
                        <span>Website belum tersedia</span>
                    @endisset
                </li>
            </ul>


            <div class="mt-8 flex flex-wrap gap-4">
                <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($rs['nama'].' Sumatera Utara') }}"
                   target="_blank" rel="noopener"
                   class="rounded-lg bg-brand px-6 py-3 font-semibold text-white hover:opacity-90">
                    Cek Lokasi
                </a>

                @isset($rs['telepon'])
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $rs['telepon']) }}"
                       class="rounded-lg border border-brand px-6 py-3 font-semibold text-brand hover:bg-brand/5">
                        Informasi Pendaftaran
                    </a>
                @endisset
            </div>
        </section>
    </div>

    {{-- KETERSEDIAAN TEMPAT TIDUR --}}
    <section class="mt-14">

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
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">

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
        <section class="mt-10 rounded-2xl bg-gray-50 p-6"
                property="containedInPlace" typeof="Place" resource="{{ $infoKota['uri'] }}">
            <h2 class="text-lg font-bold">Layanan Kesehatan di <span property="name">{{ $rs['lokasi'] }}</span></h2>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-xl bg-white p-4">
                    <p class="text-xs text-gray-500">Rumah sakit terdata di wilayah ini</p>
                    <p class="mt-1 text-2xl font-bold">{{ $jumlahRsWilayah }}</p>
                </div>

                @if($infoKota['populasi'])
                    <div class="rounded-xl bg-white p-4">
                        <p class="text-xs text-gray-500">Populasi wilayah</p>
                        <p class="mt-1 text-2xl font-bold">{{ number_format($infoKota['populasi'], 0, ',', '.') }}</p>
                    </div>

                    @if($jumlahRsWilayah > 0)
                        <div class="rounded-xl bg-white p-4">
                            <p class="text-xs text-gray-500">Rata-rata penduduk per rumah sakit</p>
                            <p class="mt-1 text-2xl font-bold">{{ number_format(round($infoKota['populasi'] / $jumlahRsWilayah), 0, ',', '.') }}</p>
                        </div>
                    @endif
                @endif
            </div>

            @if($infoKota['abstrak'])
                <p class="mt-4 text-sm text-gray-600">{{ $infoKota['abstrak'] }}</p>
            @endif

            <p class="mt-3 text-xs text-gray-400">
                Jumlah RS dari data SUMUTCARE (Fuseki). Populasi dan deskripsi dari
                <a href="{{ $infoKota['uri'] }}" target="_blank" rel="noopener" class="underline">Wikidata</a>.
            </p>
        </section>
    @endif

</main>
@endsection