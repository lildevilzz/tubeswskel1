@extends('layouts.app')

@section('title', 'XtraHealth')

@section('content')

<style>
    .xh-hero-content {
        width: 100%;
        max-width: 740px;
        padding: 42px 30px 32px 70px;
    }

    .xh-hero-title {
        font-size: clamp(2.25rem, 4vw, 4.5rem);
        line-height: 1.12;
    }

    .xh-list-button {
        display: flex;
        align-items: center;
        justify-content: space-between;
        align-self: center;
        gap: 24px;
        width: 460px;
        max-width: 100%;
        min-height: 90px;
        margin-top: 36px;
        padding: 18px 26px;
        border: 1px solid rgba(255, 255, 255, 0.15);
        border-radius: 12px;
        background: rgba(255, 255, 255, 0.20);
        backdrop-filter: blur(10px);
        color: white;
        font-size: 16px;
        line-height: 1.6;
        text-align: center;
        transition: background 0.2s, transform 0.2s;
    }

    .xh-list-button:hover {
        background: rgba(255, 255, 255, 0.30);
        transform: translateY(-3px);
    }

    .xh-list-button span {
        flex: 1;
    }

    .xh-list-button svg {
        width: 36px;
        height: 36px;
        flex-shrink: 0;
    }

    @media (max-width: 768px) {
        .xh-hero-content {
            padding: 36px 24px 28px;
        }

        .xh-hero-title {
            font-size: clamp(2rem, 6vw, 3rem);
        }

        .xh-list-button {
            min-height: 78px;
            padding: 14px 18px;
            font-size: 14px;
            margin-top: 28px;
        }
    }
</style>

<section class="relative h-[calc(100vh-4rem)] min-h-[34rem] overflow-hidden bg-[#102b4d]">

    {{-- Background utama --}}
    <img
        src="{{ asset('images/background.png') }}"
        alt=""
        class="absolute inset-0 h-full w-full object-cover"
        style="object-position: center 20%;"
    >

    {{-- Gradasi background --}}
    <div
        class="absolute inset-0"
        style="background: linear-gradient(
            90deg,
            rgba(10, 30, 58, 0.98) 0%,
            rgba(10, 30, 58, 0.94) 20%,
            rgba(10, 30, 58, 0.78) 35%,
            rgba(10, 30, 58, 0.30) 50%,
            rgba(10, 30, 58, 0) 68%
        );"
    ></div>

    {{-- Isi landing page --}}
    <div class="xh-hero-content relative z-10 flex h-full flex-col">

        <h1 class="xh-hero-title font-display text-white">
            Temukan layanan<br>
            kesehatan terbaik dari<br>
            XTRAHEALTH
        </h1>

        <p class="mt-4 text-base font-bold text-white">
            Temukan rumah sakit terdaftar di seluruh Sumatera Utara
        </p>

        {{-- Pencarian rumah sakit --}}
        <form
            action="{{ route('rumah-sakit.index') }}"
            method="GET"
            data-hf-form
            class="mt-5"
        >

            <div class="flex items-center rounded-full bg-white py-1.5 pl-8 pr-1.5">

                <input
                    type="text"
                    name="q"
                    placeholder="Cari rumah sakit, layanan, atau asuransi"
                    class="w-full bg-transparent text-base text-gray-700 outline-none placeholder:text-gray-400"
                >

                <button
                    type="submit"
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-sky"
                    aria-label="Cari"
                >
                    <svg
                        class="h-6 w-6"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <circle cx="11" cy="11" r="7"/>
                        <path d="M20 20l-4-4"/>
                    </svg>
                </button>

            </div>

        </form>

        {{-- Tombol daftar rumah sakit --}}
        <a
            href="{{ route('rumah-sakit.index') }}"
            class="xh-list-button"
        >

            <span>
                Atau, <strong>Lihat Semua Daftar Rumah Sakit<br>
                dan Fasilitas Kesehatan</strong>
            </span>

            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <path d="M4 12h16M14 6l6 6-6 6"/>
            </svg>

        </a>

    </div>

</section>

<script>
(function () {

    const form = document.querySelector('[data-hf-form]');

    if (!form) return;

    // Jangan kirim parameter pencarian yang kosong
    form.addEventListener('submit', function () {
        form.querySelectorAll('input[name]').forEach(function (el) {
            if (el.value.trim() === '') {
                el.disabled = true;
            }
        });
    });

    // Aktifkan kembali input saat kembali ke halaman
    window.addEventListener('pageshow', function () {
        form.querySelectorAll('input[name]').forEach(function (el) {
            el.disabled = false;
        });
    });

})();
</script>

@endsection
