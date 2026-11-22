@extends('layouts.app')

@section('title', 'Daftar Dokter - SUMUTCARE')

@section('content')
<main class="mx-auto max-w-7xl px-10 py-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold">Temukan Dokter di Sumatera Utara</h1>
            <p class="mt-1 text-sm text-gray-500">
                Menampilkan {{ number_format($dokter->total()) }} dokter terdaftar beserta jadwal praktik dan rumah sakit rekanan
            </p>
        </div>
    </div>

    <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_20rem]">

        {{-- Daftar Kartu Dokter --}}
        <section>
            @if ($dokter->isEmpty())
                <div class="rounded-xl border border-gray-200 bg-white p-8 text-gray-500">
                    <p>Tidak ada dokter yang cocok dengan kriteria pencarian Anda.</p>
                    <a href="{{ route('dokter.index') }}" class="mt-3 inline-block text-sm font-semibold text-brand hover:underline">
                        Reset semua filter
                    </a>
                </div>
            @else
                <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($dokter as $d)
                        <article class="flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:shadow-md">
                            {{-- Nama Dokter di Paling Atas --}}
                            <h2 class="text-lg font-bold leading-snug text-gray-900">
                                {{ $d['nama'] }}
                            </h2>

                            {{-- Spesialisasi (Tulisan Kecil di Bawah Nama) --}}
                            <p class="mt-0.5 text-xs font-medium text-gray-500">
                                {{ $d['spesialisasi'] }}
                                @if (!empty($d['subspesialisasi']))
                                    &bull; {{ $d['subspesialisasi'] }}
                                @endif
                            </p>

                            {{-- Rumah Sakit Tempat Praktik --}}
                            @if (!empty($d['rsNama']))
                                <div class="mt-3 text-sm">
                                    @if (!empty($d['rsId']))
                                        <a href="{{ route('rumah-sakit.show', $d['rsId']) }}"
                                           class="font-semibold text-sky hover:underline">
                                            {{ $d['rsNama'] }}
                                        </a>
                                    @else
                                        <p class="font-semibold text-gray-700">{{ $d['rsNama'] }}</p>
                                    @endif

                                    @if (!empty($d['lokasi']))
                                        <p class="text-xs text-gray-500">{{ $d['lokasi'] }}</p>
                                    @endif
                                </div>
                            @endif

                            {{-- Ringkasan Jadwal --}}
                            @if (!empty($d['jadwalText']))
                                <div class="mt-3 rounded-lg bg-gray-50 p-3 text-xs text-gray-600">
                                    <p class="font-semibold text-gray-700">Jadwal Praktik:</p>
                                    <p class="mt-1 leading-relaxed">{{ $d['jadwalText'] }}</p>
                                </div>
                            @endif

                            <div class="mt-auto flex gap-3 pt-5">
                                <a href="{{ route('dokter.show', $d['id']) }}"
                                   class="flex-1 rounded-lg bg-brand px-3 py-2 text-center text-sm font-semibold text-white hover:opacity-90">
                                    Lihat Jadwal
                                </a>
                                @if (!empty($d['rsId']))
                                    <a href="{{ route('rumah-sakit.show', $d['rsId']) }}"
                                       class="flex-1 rounded-lg border border-brand px-3 py-2 text-center text-sm font-semibold text-brand hover:bg-brand/5">
                                        Profil RS
                                    </a>
                                @endif
                            </div>
                        </article>
                    @endforeach 
                </div>

                <div class="mt-8">
                    {{ $dokter->links() }}
                </div>
            @endif
        </section>

        {{-- Sidebar: Pencarian + Filter Aktif --}}
        <aside class="space-y-6 self-start lg:sticky lg:top-6">
            <form action="{{ route('dokter.index') }}" method="GET" class="space-y-5">
                {{-- Kotak Pencarian --}}
                <div class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3">
                    <svg class="h-5 w-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>
                    </svg>
                    <input type="text" name="q" value="{{ $q }}"
                           placeholder="Cari nama dokter, spesialis, atau RS"
                           class="w-full bg-transparent text-sm outline-none placeholder:text-gray-400">
                </div>

                {{-- Panel Filter --}}
                <div class="rounded-xl border border-gray-200 bg-white p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-bold">Filter</h2>
                        <a href="{{ route('dokter.index') }}" class="text-sm text-gray-400 hover:text-brand">Reset</a>
                    </div>

                    <label class="mt-5 block text-sm font-medium text-gray-600">Spesialisasi</label>
                    <select name="spesialisasi"
                            class="mt-1 w-full border-b border-gray-300 bg-transparent py-2 text-sm text-gray-800 outline-none focus:border-brand">
                        <option value="">Semua Spesialisasi</option>
                        @foreach ($opsi['spesialisasi'] as $sp)
                            <option value="{{ $sp }}" @selected($filter['spesialisasi'] === $sp)>{{ $sp }}</option>
                        @endforeach
                    </select>

                    <label class="mt-5 block text-sm font-medium text-gray-600">Kabupaten / Kota</label>
                    <select name="lokasi"
                            class="mt-1 w-full border-b border-gray-300 bg-transparent py-2 text-sm text-gray-800 outline-none focus:border-brand">
                        <option value="">Semua Lokasi</option>
                        @foreach ($opsi['lokasi'] as $lok)
                            <option value="{{ $lok }}" @selected($filter['lokasi'] === $lok)>{{ $lok }}</option>
                        @endforeach
                    </select>

                    <label class="mt-5 block text-sm font-medium text-gray-600">Hari Praktik</label>
                    <select name="hari"
                            class="mt-1 w-full border-b border-gray-300 bg-transparent py-2 text-sm text-gray-800 outline-none focus:border-brand">
                        <option value="">Semua Hari</option>
                        @foreach ($hariList as $hari)
                            <option value="{{ $hari }}" @selected($filter['hari'] === $hari)>{{ $hari }}</option>
                        @endforeach
                    </select>

                    <button type="submit"
                            class="mt-6 w-full rounded-lg bg-brand py-2.5 text-sm font-semibold text-white hover:opacity-90">
                        Terapkan Filter
                    </button>
                </div>
            </form>
        </aside>
    </div>
</main>
@endsection