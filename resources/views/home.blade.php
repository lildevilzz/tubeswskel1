@extends('layouts.app')

@section('title', 'SUMUTCARE')

@section('content')
<section class="relative h-[calc(100vh-4rem)] min-h-[34rem] bg-[#2a2f9e]">
    {{-- foto background --}}
    <img src="{{ asset('images/background.webp') }}" alt="" class="absolute inset-0 h-full w-full object-cover object-[center_20%]">

    {{-- lapisan gradien cuma di sisi kiri --}}
    <div class="absolute inset-0"
         style="background: linear-gradient(90deg, #0f2f5c 0%, rgba(15,47,92,0.92) 28%, rgba(15,47,92,0.45) 45%, rgba(15,47,92,0) 62%);"></div>

    {{-- isi hero --}}
    <div class="relative z-10 flex h-full max-w-[46rem] flex-col px-10 pb-8 pt-8">
        <h1 class="font-display text-[clamp(2.25rem,min(5vw,8.5vh),6rem)] leading-[1.05] text-white">
            Temukan layanan<br>kesehatan terbaik dari<br>SUMUTCARE
        </h1>
        <p class="mt-3 text-base font-bold text-white">
            Temukan rumah sakit terdaftar di seluruh Sumatera Utara
        </p>

        {{-- pencarian: kirim ke daftar rumah sakit --}}
        <form action="{{ route('rumah-sakit.index') }}" method="GET" data-hf-form class="mt-5">
            {{-- search bar --}}
            <div class="flex items-center rounded-full bg-white py-1.5 pl-8 pr-1.5">
                <input type="text" name="q" placeholder="Cari rumah sakit, layanan, atau asuransi"
                       class="w-full bg-transparent text-base text-gray-700 outline-none placeholder:text-gray-400">
                <button type="submit" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-sky" aria-label="Cari">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                </button>
            </div>
        </form>

        {{-- kotak transparan menuju daftar rumah sakit, nempel di bawah --}}
        <a href="{{ route('rumah-sakit.index') }}"
           class="mt-auto flex w-fit items-center gap-8 rounded-lg bg-white/20 px-6 py-3 text-center text-sm text-white backdrop-blur-sm">
            <span>Atau, <strong>Lihat Semua Daftar Rumah Sakit<br>dan Fasilitas Kesehatan</strong></span>
            <svg class="h-9 w-9 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 12h16M14 6l6 6-6 6"/></svg>
        </a>
    </div>
</section>

<script>
(function () {
    const form = document.querySelector('[data-hf-form]');

    // jangan kirim parameter kosong supaya URL hasil tetap bersih
    form.addEventListener('submit', function () {
        form.querySelectorAll('input[name]').forEach(function (el) {
            if (el.value.trim() === '') el.disabled = true;
        });
    });

    // tombol Back: aktifkan lagi input yang tadi dinonaktifkan
    window.addEventListener('pageshow', function () {
        form.querySelectorAll('input[name]').forEach(function (el) { el.disabled = false; });
    });
})();
</script>
@endsection