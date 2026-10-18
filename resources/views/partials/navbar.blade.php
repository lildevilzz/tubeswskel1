<header class="flex h-16 items-center justify-between bg-white px-10">
    <a href="/" class="flex items-center gap-3">
        <img src="{{ asset('images/logo.png') }}" alt="SUMUTCARE" class="h-9">
        <span class="font-display text-2xl text-brand">SUMUTCARE</span>
    </a>

    <nav class="flex items-center gap-10 text-lg">
        <button class="flex items-center gap-2">
            Dokter
            <svg class="h-3.5 w-3.5 text-brand" viewBox="0 0 20 20" fill="currentColor"><path d="M5 7l5 6 5-6z"/></svg>
        </button>
        <button class="flex items-center gap-2">
            Rumah Sakit
            <svg class="h-3.5 w-3.5 text-brand" viewBox="0 0 20 20" fill="currentColor"><path d="M5 7l5 6 5-6z"/></svg>
        </button>
        <button aria-label="Cari">
            <svg class="h-7 w-7 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
        </button>
    </nav>
</header>