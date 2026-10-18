@extends('layouts.app')

@section('title', 'SUMUTCARE')

@section('content')
<section class="relative h-[calc(100vh-4rem)] min-h-[34rem] bg-[#2a2f9e]">
    {{-- foto background --}}
    <img src="{{ asset('images/background.jpg') }}" alt="" class="absolute inset-0 h-full w-full object-cover object-[center_20%]">

    {{-- lapisan gradien cuma di sisi kiri --}}
     <div class="absolute inset-0"
      style="background: linear-gradient(90deg, #0f2f5c 0%, rgba(15,47,92,0.92) 28%, rgba(15,47,92,0.45) 45%, rgba(15,47,92,0) 62%);"></div>

    {{-- isi hero --}}
    <div class="relative z-10 flex h-full max-w-[46rem] flex-col px-10 pb-8 pt-8">
        <h1 class="font-display text-[clamp(2.25rem,min(5vw,8.5vh),6rem)] leading-[1.05] text-white">
            Temukan layanan<br>kesehatan terbaik dari<br>SUMUTCARE
        </h1>
        <p class="mt-3 text-base font-bold text-white">
            Temukan dokter dari puluhan rumah sakit terdaftar di seluruh Sumatera Utara
        </p>

        {{-- tiga filter --}}
@php
    $filters = [
        ['label' => 'Lokasi', 'items' => config('sumutcare.kabkota')],
        ['label' => 'Rumah Sakit', 'items' => config('sumutcare.rumah_sakit')],
        ['label' => 'Spesialisasi', 'items' => config('sumutcare.spesialis')],
    ];
@endphp

<div class="mt-4 flex gap-5">
    @foreach ($filters as $filter)
        <div class="relative" data-filter>
            <button type="button" data-filter-toggle aria-expanded="false"
                    class="group flex w-56 items-center justify-between rounded-full bg-white px-5 py-2.5 text-left">
                <span>
                    <span class="block font-serif text-base font-bold leading-tight">{{ $filter['label'] }}</span>
                    <span data-filter-value class="block max-w-36 truncate text-xs">semua</span>
                </span>
                <svg class="h-3.5 w-3.5 text-brand transition group-aria-expanded:rotate-180" viewBox="0 0 20 20" fill="currentColor"><path d="M5 7l5 6 5-6z"/></svg>
            </button>

            <div data-filter-panel
                 class="hidden absolute left-0 top-full z-30 mt-2 max-h-56 w-72 overflow-y-auto rounded-2xl bg-white p-2 shadow-2xl">
                <button type="button" data-filter-option="semua"
                        class="block w-full rounded-md px-3 py-2 text-left text-sm font-bold hover:bg-sky/10">Semua</button>

                @forelse ($filter['items'] as $item)
                    <button type="button" data-filter-option="{{ $item }}"
                            class="block w-full rounded-md px-3 py-2 text-left text-sm font-bold hover:bg-sky/10">{{ $item }}</button>
                @empty
                    <p class="px-3 py-2 text-sm text-gray-500">Data belum tersedia</p>
                @endforelse
            </div>
        </div>
    @endforeach
</div>

        {{-- search bar --}}
        <div class="mt-4 flex items-center rounded-full bg-white py-1.5 pl-8 pr-1.5">
            <input type="text" placeholder="Cari Dokter, Rumah Sakit, atau Tenaga Medis"
                   class="w-full bg-transparent text-base text-gray-700 outline-none placeholder:text-gray-400">
            <button class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-sky" aria-label="Cari">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
            </button>
        </div>

        {{-- kotak transparan menuju daftar rumah sakit, nempel di bawah --}}
        <a href="/rumah-sakit"
           class="mt-auto flex w-fit items-center gap-8 rounded-lg bg-white/20 px-6 py-3 text-center text-sm text-white backdrop-blur-sm">
            <span>Atau, <strong>Lihat Semua Daftar Rumah Sakit<br>dan Fasilitas Kesehatan</strong></span>
            <svg class="h-9 w-9 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 12h16M14 6l6 6-6 6"/></svg>
        </a>
    </div>
</section>
@endsection