@unless (request()->is('/'))
    <style>
        @keyframes chatbot-float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-6px); }
        }
        .chatbot-float { animation: chatbot-float 3s ease-in-out infinite; }
    </style>

    {{-- ganti url('/chatbot') kalau temanmu sudah punya alamat halaman chatbot --}}
    <a href="{{ url('/chatbot') }}" aria-label="Buka chatbot"
       class="group fixed bottom-6 right-6 z-40 flex items-center gap-3">
        <span class="pointer-events-none translate-x-2 rounded-full bg-white px-4 py-2 text-sm font-semibold text-brand opacity-0 shadow-lg transition group-hover:translate-x-0 group-hover:opacity-100">
            Tanya Chatbot
        </span>
        <img id="chatbot-face" src="{{ asset('images/chatbot/Snowyblobbu_Icon.webp') }}" alt="Chatbot SUMUTCARE"
             class="chatbot-float h-20 w-20 drop-shadow-xl transition duration-200 group-hover:scale-110">
    </a>

    <script>
        (function () {
            const face = document.getElementById('chatbot-face');
            if (!face) return;

            const base = "{{ asset('images/chatbot') }}/";
            const ekspresi = [
                'Snowyblobbu_Icon.webp',
                'Snowyblobbu_Happy_Icon.webp',
                'Snowyblobbu_Shocked_Icon.webp',
                'Snowyblobbu_Angry_Icon.webp',
            ];

            // muat semua gambar di awal supaya nggak kedip saat ganti
            ekspresi.forEach((file) => { new Image().src = base + file; });

            let sekarang = 0;

            function ganti() {
                let berikut;
                do {
                    berikut = Math.floor(Math.random() * ekspresi.length);
                } while (berikut === sekarang);
                sekarang = berikut;

                face.classList.add('opacity-0');
                setTimeout(() => {
                    face.src = base + ekspresi[sekarang];
                    face.classList.remove('opacity-0');
                }, 200);
            }

            // hormati pengguna yang mematikan animasi di pengaturan perangkatnya
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

            // ganti ekspresi tiap 5 detik
            let timer = setInterval(ganti, 5000);

            // ganti ekspresi juga saat halaman di-scroll cukup jauh
            let lastY = window.scrollY;
            let terakhirGanti = 0;

            window.addEventListener('scroll', () => {
                if (Math.abs(window.scrollY - lastY) < 300) return;
                lastY = window.scrollY;

                const sekarangMs = Date.now();
                if (sekarangMs - terakhirGanti < 1000) return;
                terakhirGanti = sekarangMs;

                ganti();
                clearInterval(timer);
                timer = setInterval(ganti, 5000);
            }, { passive: true });
        })();
    </script>
@endunless