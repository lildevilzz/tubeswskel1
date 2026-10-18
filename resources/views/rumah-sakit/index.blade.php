@extends('layouts.app')

@section('title', 'Daftar Rumah Sakit - SUMUTCARE')

@section('content')
<main class="mx-auto max-w-7xl px-10 py-10">
    <h1 class="text-3xl font-bold">Temukan Rumah Sakit di Sumatera Utara</h1>

    <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_20rem]">

        {{-- daftar kartu --}}
        <section>
            @if ($rumahSakit->isEmpty())
                <p class="rounded-xl border border-gray-200 p-8 text-gray-500">
                    Tidak ada rumah sakit yang cocok dengan pencarian "{{ $q }}".
                </p>
            @else
                <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($rumahSakit as $rs)
                        <article class="flex flex-col rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                            <img src="{{ $rs['foto'] }}" alt="{{ $rs['nama'] }}"
                                 loading="lazy" referrerpolicy="no-referrer"
                                 onerror="this.onerror=null;this.src='{{ asset('images/logo.png') }}';this.className='h-44 w-full rounded-lg bg-gray-100 object-contain p-10'"
                                 class="h-44 w-full rounded-lg bg-gray-100 object-cover">

                            <h2 class="mt-4 text-lg font-bold leading-snug">{{ $rs['nama'] }}</h2>

                            {{-- tampil otomatis kalau temanmu nambah data ini --}}
                            @isset($rs['lokasi'])
                                <p class="mt-1 text-sm font-semibold">{{ $rs['lokasi'] }}</p>
                            @endisset
                            @isset($rs['alamat'])
                                <p class="mt-1 text-sm text-gray-500">{{ $rs['alamat'] }}</p>
                            @endisset

                            <div class="mt-auto flex gap-3 pt-5">
                                <a href="{{ url('/rumah-sakit/'.$rs['id']) }}"
                                   class="flex-1 rounded-lg bg-brand px-3 py-2 text-center text-sm font-semibold text-white hover:opacity-90">
                                    Lihat Detail
                                </a>
                                <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($rs['nama'].' Sumatera Utara') }}"
                                   target="_blank" rel="noopener"
                                   class="flex-1 rounded-lg border border-brand px-3 py-2 text-center text-sm font-semibold text-brand hover:bg-brand/5">
                                    Cek Lokasi
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="mt-8">
                    {{ $rumahSakit->links() }}
                </div>
            @endif
        </section>

        {{-- sidebar: pencarian + filter --}}
        <aside class="space-y-6 self-start lg:sticky lg:top-6">
            <form action="{{ route('rumah-sakit.index') }}" method="GET"
                  class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3">
                <svg class="h-5 w-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari rumah sakit atau fasilitas kesehatan"
                       class="w-full bg-transparent text-sm outline-none placeholder:text-gray-400">
            </form>

            <div class="rounded-xl border border-gray-200 bg-white p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold">Filter</h2>
                    <a href="{{ route('rumah-sakit.index') }}" class="text-sm text-gray-400 hover:text-brand">Reset</a>
                </div>

                <label class="mt-5 block text-sm text-gray-500">Lokasi</label>
                <select disabled class="mt-1 w-full border-b border-gray-200 bg-transparent py-2 text-gray-400">
                    <option>Semua Lokasi (segera hadir)</option>
                </select>

                <label class="mt-5 block text-sm text-gray-500">Spesialisasi</label>
                <select disabled class="mt-1 w-full border-b border-gray-200 bg-transparent py-2 text-gray-400">
                    <option>Semua Spesialisasi (segera hadir)</option>
                </select>
            </div>
        </aside>
    </div>
</main>
@endsection