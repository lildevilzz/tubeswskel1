@extends('layouts.app')

@section('title', $dokter['nama'] . ' - XtraHealth')

@section('og')
    <meta property="og:type" content="profile">
    <meta property="og:site_name" content="XtraHealth">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="{{ $dokter['nama'] }}">
    <meta property="og:description" content="{{ $dokter['spesialisasi'] }}{{ !empty($dokter['rsNama']) ? ' - Praktik di ' . $dokter['rsNama'] : '' }}">
    <meta property="og:url" content="{{ url()->current() }}">
@endsection

@section('content')
<main class="mx-auto max-w-5xl px-10 py-10"
      vocab="https://schema.org/"
      prefix="rs: https://XtraHealth.id/rs-sumut/ontology#"
      typeof="Physician"
      resource="{{ $dokter['uri'] ?? url()->current() }}">
    <a href="{{ route('dokter.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-brand hover:underline">
        &larr; Kembali ke Daftar Dokter
    </a>

    <div class="mt-6 rounded-2xl border border-gray-200 bg-white p-8 shadow-sm">
        <div class="flex flex-wrap items-center gap-3">
            <span property="medicalSpecialty" class="rounded-full bg-brand/10 px-3.5 py-1 text-sm font-semibold text-brand">
                {{ $dokter['spesialisasi'] }}
            </span>
            @if (!empty($dokter['subspesialisasi']))
                <span property="medicalSpecialty" class="rounded-full bg-gray-100 px-3 py-1 text-sm text-gray-700">
                    {{ $dokter['subspesialisasi'] }}
                </span>
            @endif
        </div>

        <h1 property="name" class="mt-4 text-3xl font-bold text-gray-900">{{ $dokter['nama'] }}</h1>

        {{-- Informasi Rumah Sakit --}}
        @if (!empty($dokter['rsNama']))
            <div property="worksFor" typeof="Hospital"
                 @if (!empty($dokter['rsUri']) || !empty($dokter['rsId']))
                     resource="{{ $dokter['rsUri'] ?? route('rumah-sakit.show', $dokter['rsId']) }}"
                 @endif
                 class="mt-6 rounded-xl border border-gray-100 bg-gray-50 p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Tempat Praktik</p>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 property="name" class="text-lg font-bold text-gray-900">{{ $dokter['rsNama'] }}</h2>
                        @if (!empty($dokter['lokasi']))
                            <p property="areaServed" class="text-sm font-medium text-gray-700">{{ $dokter['lokasi'] }}</p>
                        @endif
                        @if (!empty($dokter['alamat']))
                            <p property="address" class="mt-1 text-sm text-gray-500">{{ $dokter['alamat'] }}</p>
                        @endif
                    </div>

                    @if (!empty($dokter['rsId']))
                        <a property="url" href="{{ route('rumah-sakit.show', $dokter['rsId']) }}"
                           class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:opacity-90">
                            Lihat Detail Rumah Sakit
                        </a>
                    @endif
                </div>
            </div>
        @endif

        {{-- Tabel Jadwal Praktik --}}
        <div class="mt-8">
            <h2 class="text-xl font-bold text-gray-900">Jadwal Praktik</h2>

            @if (!empty($dokter['jadwalList']))
                <div class="mt-4 overflow-hidden rounded-xl border border-gray-200">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-gray-600">
                            <tr>
                                <th class="px-5 py-3 font-semibold">Hari</th>
                                <th class="px-5 py-3 font-semibold">Jam Praktik</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($dokter['jadwalList'] as $jadwal)
                                <tr property="availableService" typeof="MedicalProcedure">
                                    <td property="disambiguatingDescription" class="px-5 py-3 font-semibold text-gray-900">{{ $jadwal['hari'] }}</td>
                                    <td property="description" class="px-5 py-3 text-gray-700">{{ $jadwal['jam'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif (!empty($dokter['jadwalText']))
                <p property="openingHours" class="mt-3 rounded-xl bg-gray-50 p-4 text-sm text-gray-700">{{ $dokter['jadwalText'] }}</p>
            @else
                <p class="mt-3 text-sm text-gray-500">Jadwal praktik belum tersedia.</p>
            @endif
        </div>
    </div>
</main>
@endsection