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
    @php
        $hariPraktik = [];
        if (!empty($d['jadwalText'])) {
            foreach (explode('|', $d['jadwalText']) as $slot) {
                $hari = trim(explode(':', $slot)[0]);
                if ($hari !== '') {
                    $hariPraktik[] = $hari;
                }
            }
        }
        $jumlahHari = count($hariPraktik);
        $ringkasanHari = $jumlahHari > 0
            ? implode(', ', array_slice($hariPraktik, 0, 3)) . ($jumlahHari > 3 ? ' +' . ($jumlahHari - 3) . ' hari' : '')
            : 'Cek detail jadwal';
    @endphp

    {{-- Nama Dokter & Badge Spesialisasi --}}
    <div>
        <h2 class="line-clamp-2 text-base font-bold leading-snug text-gray-900">
            {{ $d['nama'] }}
        </h2>

        <div class="mt-2 flex flex-wrap items-center gap-1.5">
            <span class="inline-block rounded-md bg-gray-100 px-2.5 py-1 text-xs font-semibold text-brand">
                {{ $d['spesialisasi'] }}
            </span>
            @if (!empty($d['subspesialisasi']))
                <span class="text-xs text-gray-500">&bull; {{ $d['subspesialisasi'] }}</span>
            @endif
        </div>
    </div>

    {{-- Info Rumah Sakit & Lokasi --}}
    @if (!empty($d['rsNama']) || !empty($d['lokasi']))
        <div class="mt-4 space-y-1.5 border-t border-gray-100 pt-3.5 text-sm">
            @if (!empty($d['rsNama']))
                <div class="flex items-start gap-2">
                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
                    </svg>
                    @if (!empty($d['rsId']))
                        <a href="{{ route('rumah-sakit.show', $d['rsId']) }}"
                           class="line-clamp-1 font-semibold text-sky hover:underline">
                            {{ $d['rsNama'] }}
                        </a>
                    @else
                        <p class="line-clamp-1 font-semibold text-gray-700">{{ $d['rsNama'] }}</p>
                    @endif
                </div>
            @endif

            @if (!empty($d['lokasi']))
                <div class="flex items-center gap-2 text-xs text-gray-500">
                    <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                    </svg>
                    <span>{{ $d['lokasi'] }}</span>
                </div>
            @endif
        </div>
    @endif

    {{-- Metadata Pills & Ringkasan Hari --}}
    <div class="mt-3.5 space-y-2">
        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700">
                <svg class="h-3.5 w-3.5 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                </svg>
                {{ $jumlahHari > 0 ? $jumlahHari . ' Hari Praktik' : 'Jadwal Tersedia' }}
            </span>


        </div>

        <div class="flex items-center gap-2 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600">
            <svg class="h-4 w-4 shrink-0 text-brand" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span class="truncate">{{ $ringkasanHari }}</span>
        </div>
    </div>

    {{-- Tombol Aksi --}}
    <div class="mt-auto flex gap-2.5 pt-5">
        <a href="{{ route('dokter.show', $d['id']) }}"
           class="flex flex-1 items-center justify-center gap-1.5 rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-white transition hover:opacity-90">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
            </svg>
            Lihat Jadwal
        </a>
        @if (!empty($d['rsId']))
            <a href="{{ route('rumah-sakit.show', $d['rsId']) }}"
               class="flex flex-1 items-center justify-center rounded-lg border border-brand px-3 py-2 text-center text-sm font-semibold text-brand transition hover:bg-brand/5">
                Profil RS
            </a>
        @endif
    </div>
</article>
                    @endforeach
                </div>

                {{-- Pagination: simpel, flat, warna ngikutin palet situs (brand + gray) --}}
                <nav aria-label="Navigasi halaman daftar dokter"
                     class="mt-8 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-gray-500">
                        Menampilkan
                        <span class="font-semibold text-gray-700">{{ $dokter->firstItem() }}</span>
                        –
                        <span class="font-semibold text-gray-700">{{ $dokter->lastItem() }}</span>
                        dari {{ number_format($dokter->total(), 0, ',', '.') }} dokter
                    </p>

                    <div class="flex items-center gap-1.5">
                        @php
                            $halAktif = $dokter->currentPage();
                            $halAkhir = $dokter->lastPage();
                            $mulai = max(1, $halAktif - 1);
                            $akhir = min($halAkhir, $halAktif + 1);
                        @endphp

                        {{-- Tombol sebelumnya --}}
                        @if ($dokter->onFirstPage())
                            <span class="inline-flex h-9 items-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-400">‹ Sebelumnya</span>
                        @else
                            <a href="{{ $dokter->previousPageUrl() }}" rel="prev"
                               class="inline-flex h-9 items-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-600 transition hover:border-brand hover:text-brand">‹ Sebelumnya</a>
                        @endif

                        {{-- Halaman pertama + ellipsis kiri --}}
                        @if ($mulai > 1)
                            <a href="{{ $dokter->url(1) }}"
                               class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-xs font-semibold text-gray-600 transition hover:border-brand hover:text-brand">1</a>
                            @if ($mulai > 2)
                                <span class="px-1 text-xs text-gray-400">…</span>
                            @endif
                        @endif

                        {{-- Nomor halaman --}}
                        @for ($halaman = $mulai; $halaman <= $akhir; $halaman++)
                            @if ($halaman === $halAktif)
                                <span aria-current="page"
                                      class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-brand bg-brand text-xs font-semibold text-white">{{ $halaman }}</span>
                            @else
                                <a href="{{ $dokter->url($halaman) }}"
                                   class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-xs font-semibold text-gray-600 transition hover:border-brand hover:text-brand">{{ $halaman }}</a>
                            @endif
                        @endfor

                        {{-- Halaman terakhir + ellipsis kanan --}}
                        @if ($akhir < $halAkhir)
                            @if ($akhir < $halAkhir - 1)
                                <span class="px-1 text-xs text-gray-400">…</span>
                            @endif
                            <a href="{{ $dokter->url($halAkhir) }}"
                               class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-xs font-semibold text-gray-600 transition hover:border-brand hover:text-brand">{{ $halAkhir }}</a>
                        @endif

                        {{-- Tombol berikutnya --}}
                        @if ($dokter->hasMorePages())
                            <a href="{{ $dokter->nextPageUrl() }}" rel="next"
                               class="inline-flex h-9 items-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-600 transition hover:border-brand hover:text-brand">Berikutnya ›</a>
                        @else
                            <span class="inline-flex h-9 items-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-400">Berikutnya ›</span>
                        @endif
                    </div>
                </nav>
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
