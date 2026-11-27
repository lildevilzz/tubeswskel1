@if (request()->routeIs('home', 'rumah-sakit.index'))

<style>
    #chatbot-widget {
        --xb-primary: #30349d;
        --xb-blue: #49b3f9;
        --xb-text: #24324c;
        --xb-border: #e1e7f2;

        position: fixed;
        right: 28px;
        bottom: 25px;
        z-index: 9999;
        font-family: inherit;
        color: var(--xb-text);
        line-height: 1.5;
    }

    #chatbot-widget *,
    #chatbot-widget *::before,
    #chatbot-widget *::after {
        box-sizing: border-box;
    }

    #chatbot-widget button {
        font-family: inherit;
        cursor: pointer;
    }

    @keyframes xb-float {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-6px); }
    }

    @keyframes xb-open {
        from {
            opacity: 0;
            transform: translateY(12px) scale(.98);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    @keyframes xb-typing {
        0%, 60%, 100% { transform: translateY(0); }
        30% { transform: translateY(-5px); }
    }

    #chatbot-trigger {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 0;
        border: 0;
        background: transparent;
        margin-left: auto;
    }

    #chatbot-face {
        width: 82px;
        height: 82px;
        object-fit: contain;
        filter: drop-shadow(0 5px 10px #0002);
        animation: xb-float 3s ease-in-out infinite;
        transition: opacity .2s;
    }

    .xb-trigger-label {
        background: white;
        color: var(--xb-primary);
        border-radius: 30px;
        padding: 10px 17px;
        font-size: 13px;
        font-weight: 700;
        box-shadow: 0 3px 16px #0002;
    }

    #chatbot-panel {
        position: absolute;
        bottom: 98px;
        right: 0;
        width: 400px;
        max-width: calc(100vw - 32px);
        height: 580px;
        max-height: calc(100dvh - 155px);
        display: none;
        flex-direction: column;
        background: #f4f7fc;
        border: 1px solid var(--xb-border);
        border-radius: 23px;
        overflow: hidden;
        box-shadow: 0 14px 50px rgba(22, 32, 80, .20);
    }

    #chatbot-panel.xb-open {
        display: flex;
        animation: xb-open .2s ease-out;
    }

    .xb-header {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 16px;
        flex-shrink: 0;
        background: linear-gradient(
            120deg, #292b91, #4657bc
        );
        color: white;
    }

    .xb-header-avatar {
        width: 46px;
        height: 46px;
        object-fit: contain;
        padding: 3px;
        border-radius: 50%;
        background: white;
    }

    .xb-header-info {
        flex: 1;
    }

    .xb-header-info h3 {
        color: white;
        font-size: 17px;
        font-weight: 800;
        margin: 0;
    }

    .xb-header-info p {
        color: #e3e8ff;
        font-size: 11px;
        margin: 4px 0 0;
    }

    .xb-dot {
        display: inline-block;
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #6ee7b7;
        margin-right: 4px;
    }

    .xb-close {
        width: 34px;
        height: 34px;
        border: 0;
        border-radius: 50%;
        background: #ffffff24;
        color: white;
        font-size: 22px;
    }

    #chatbot-messages {
        flex: 1;
        min-height: 0;
        overflow-y: auto;
        overflow-x: hidden;
        overscroll-behavior: contain;
        display: flex;
        flex-direction: column;
        gap: 14px;
        padding: 16px 13px;
        scrollbar-width: thin;
        scrollbar-color: #b6c1d6 transparent;
    }

    .xb-row {
        display: flex;
        align-items: flex-end;
        gap: 8px;
        flex-shrink: 0;
        min-width: 0;
    }

    .xb-row.user {
        justify-content: flex-end;
    }

    .xb-mini-avatar {
        width: 28px;
        height: 28px;
        object-fit: contain;
        flex-shrink: 0;
        background: white;
        border-radius: 50%;
    }

    .xb-bubble {
        background: white;
        max-width: 85%;
        border-radius: 16px 16px 16px 4px;
        padding: 12px 14px;
        font-size: 13px;
        line-height: 1.65;
        color: var(--xb-text);
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        box-shadow: 0 2px 7px #00000007;
    }

    .xb-row.user .xb-bubble {
        background: var(--xb-primary);
        color: white;
        border-radius: 16px 16px 4px 16px;
    }

    .xb-quick {
        display: flex;
        flex-wrap: wrap;
        gap: 7px;
        margin-left: 36px;
    }

    .xb-quick button {
        border: 1px solid #d6def5;
        background: white;
        color: var(--xb-primary);
        padding: 7px 11px;
        border-radius: 16px;
        font-size: 11px;
        line-height: 1.5;
    }

    .xb-quick button:hover {
        background: #eff2ff;
    }

    .xb-results {
        display: flex;
        flex-direction: column;
        gap: 12px;
        width: 100%;
        min-width: 0;
    }

    .xb-result-count {
        font-size: 11px;
        font-weight: 700;
        color: #677590;
        padding: 1px 4px;
    }

    .xb-card {
        background: white;
        border: 1px solid var(--xb-border);
        border-radius: 15px;
        padding: 13px;
        overflow: hidden;
        box-shadow: 0 2px 9px #192c6408;
    }

    .xb-card-header {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        margin-bottom: 10px;
    }

    .xb-card-icon {
        width: 34px;
        height: 34px;
        flex-shrink: 0;
        border-radius: 10px;
        background: #eef0ff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 17px;
    }

    .xb-card-title {
        flex: 1;
        min-width: 0;
    }

    .xb-card-title h4 {
        font-size: 14px;
        font-weight: 800;
        line-height: 1.45;
        color: #202c58;
        margin: 0 0 3px;
        overflow-wrap: anywhere;
    }

    .xb-card-title p {
        font-size: 11px;
        color: #718099;
        margin: 0;
    }

    .xb-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        margin: 8px 0 10px;
    }

    .xb-tag {
        padding: 3px 8px;
        border-radius: 20px;
        font-size: 10px;
        font-weight: 600;
        background: #eef0fc;
        color: #49449a;
    }

    .xb-tag.green {
        background: #e6f8ef;
        color: #078354;
    }

    .xb-tag.gray {
        background: #f0f2f5;
        color: #667085;
    }

    .xb-field {
        margin: 8px 0;
        font-size: 12px;
        line-height: 1.55;
        overflow-wrap: anywhere;
    }

    .xb-field-label {
        display: block;
        color: #748199;
        font-size: 10px;
        font-weight: 600;
        margin-bottom: 2px;
    }

    .xb-field-value {
        color: #25334e;
    }

    .xb-schedule {
        margin: 10px 0;
        padding: 10px;
        background: #f5f7fb;
        border-radius: 10px;
        font-size: 11px;
    }

    .xb-schedule-title {
        font-size: 12px;
        font-weight: 700;
        margin-bottom: 5px;
        color: var(--xb-primary);
    }

    .xb-schedule-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 4px 8px;
        padding: 5px 0;
        border-bottom: 1px solid #e6eaf2;
    }

    .xb-schedule-row:last-child {
        border-bottom: 0;
    }

    .xb-details {
        margin-top: 10px;
        border-top: 1px solid #eaf0f6;
        padding-top: 9px;
        font-size: 11px;
    }

    .xb-details summary {
        font-weight: 700;
        color: var(--xb-primary);
        cursor: pointer;
    }

    .xb-detail-list {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        padding-top: 9px;
    }

    .xb-detail-list span {
        background: #f4f6fa;
        border: 1px solid #e7edf5;
        padding: 4px 7px;
        border-radius: 6px;
        font-size: 10px;
        line-height: 1.5;
    }

    .xb-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 7px;
        margin-top: 12px;
    }

    .xb-action {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        padding: 8px 11px;
        border-radius: 8px;
        border: 1px solid transparent;
        background: var(--xb-primary);
        color: white !important;
        font-size: 11px;
        font-weight: 600;
        text-decoration: none !important;
        line-height: 1.5;
    }

    .xb-action.secondary {
        background: #f0f2ff;
        color: var(--xb-primary) !important;
        border-color: #dce2ff;
    }

    .xb-action:hover {
        opacity: .88;
    }

    .xb-map {
        margin-top: 12px;
        border: 1px solid var(--xb-border);
        border-radius: 10px;
        overflow: hidden;
        background: #f1f4f8;
    }

    .xb-map iframe {
        display: block;
        width: 100%;
        height: 160px;
        border: 0;
    }

    .xb-map-credit {
        display: block;
        background: white;
        padding: 5px;
        font-size: 9px;
        text-align: center;
        color: #64748b;
    }

    .xb-note {
        font-size: 10px;
        line-height: 1.5;
        color: #748199;
        margin: 10px 0 0;
    }

    .xb-typing {
        display: flex;
        gap: 4px;
        padding: 15px;
        background: white;
        border-radius: 14px;
    }

    .xb-typing span {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #7b87c5;
        animation: xb-typing 1s infinite;
    }

    .xb-typing span:nth-child(2) {
        animation-delay: .15s;
    }

    .xb-typing span:nth-child(3) {
        animation-delay: .3s;
    }

    .xb-footer {
        flex-shrink: 0;
        background: white;
        border-top: 1px solid #e9edf5;
        padding: 12px;
    }

    .xb-input-wrap {
        display: flex;
        align-items: flex-end;
        gap: 8px;
        border: 1px solid #bbc9e6;
        border-radius: 25px;
        padding: 5px 6px 5px 14px;
        background: white;
    }

    .xb-input-wrap:focus-within {
        border-color: var(--xb-blue);
        box-shadow: 0 0 0 3px #49b3f919;
    }

    #chatbot-input {
        flex: 1;
        min-width: 0;
        width: 100%;
        max-height: 90px;
        resize: none;
        border: 0;
        outline: none;
        background: transparent;
        padding: 10px 0;
        font-size: 13px;
        line-height: 1.5;
        color: var(--xb-text);
        font-family: inherit;
        box-shadow: none;
    }

    #chatbot-input::placeholder {
        color: #98a3b7;
    }

    #chatbot-send {
        width: 42px;
        height: 42px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 0;
        border-radius: 50%;
        background: var(--xb-blue);
        color: #16375c;
    }

    #chatbot-send:disabled {
        opacity: .5;
        cursor: not-allowed;
    }

    .xb-disclaimer {
        font-size: 9px;
        color: #8290a9;
        margin: 9px 0 0;
        text-align: center;
        line-height: 1.6;
    }

    @media (max-width: 480px) {
        #chatbot-widget {
            right: 15px;
            bottom: 15px;
        }

        #chatbot-face {
            width: 70px;
            height: 70px;
        }

        #chatbot-panel {
            position: fixed;
            right: 10px;
            left: 10px;
            bottom: 95px;
            width: auto;
            max-width: none;
            height: min(580px, calc(100dvh - 110px));
            max-height: none;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        #chatbot-face,
        #chatbot-panel,
        .xb-typing span {
            animation: none !important;
        }
    }
</style>

<div id="chatbot-widget">

    <section
        id="chatbot-panel"
        aria-label="Percakapan XtraBot"
    >
        <header class="xb-header">

            <img
                src="{{ asset('images/chatbot/Snowyblobbu_Icon.webp') }}"
                class="xb-header-avatar"
                alt="XtraBot"
            >

            <div class="xb-header-info">
                <h3>XtraBot</h3>
                <p>
                    <span class="xb-dot"></span>
                    Asisten virtual XtraHealth
                </p>
            </div>

            <button
                id="chatbot-close"
                class="xb-close"
                type="button"
                aria-label="Tutup chatbot"
            >×</button>

        </header>

        <div
            id="chatbot-messages"
            role="log"
            aria-live="polite"
        >

            <div class="xb-row">

                <img
                    class="xb-mini-avatar"
                    src="{{ asset('images/chatbot/Snowyblobbu_Icon.webp') }}"
                    alt=""
                >

                <div class="xb-bubble">Halo! Aku XtraBot. 💙

Aku siap membantu kamu menemukan rumah sakit, dokter, jadwal praktik, dan layanan kesehatan di Sumatera Utara.

Mau mencari apa hari ini?</div>

            </div>

            <div class="xb-quick" id="chatbot-quick">
                <button type="button"
                    data-message="Rumah sakit di Medan yang menerima BPJS">
                    Cari rumah sakit
                </button>

                <button type="button"
                    data-message="Dokter spesialis jantung di Medan">
                    Cari dokter
                </button>

                <button type="button"
                    data-message="Berapa jumlah rumah sakit di Sumatera Utara?">
                    Jumlah rumah sakit
                </button>
            </div>

        </div>

        <footer class="xb-footer">

            <form id="chatbot-form">

                <div class="xb-input-wrap">

                    <textarea
                        id="chatbot-input"
                        rows="1"
                        maxlength="1000"
                        placeholder="Tanya sesuatu kepada XtraBot..."
                        aria-label="Pesan untuk XtraBot"
                        required
                    ></textarea>

                    <button
                        id="chatbot-send"
                        type="submit"
                        aria-label="Kirim pesan"
                    >
                        <svg width="21" height="21"
                             viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linejoin="round"
                             stroke-linecap="round">
                            <path d="m22 2-7 20-4-9-9-4Z"/>
                            <path d="M22 2 11 13"/>
                        </svg>
                    </button>

                </div>

            </form>

            <p class="xb-disclaimer">
                Berdasarkan data XtraHealth.
                Bukan pengganti konsultasi medis.
            </p>

        </footer>

    </section>

    <button
        type="button"
        id="chatbot-trigger"
        aria-label="Buka XtraBot"
        aria-controls="chatbot-panel"
        aria-expanded="false"
    >

        <span class="xb-trigger-label">
            Tanya XtraBot
        </span>

        <img
            id="chatbot-face"
            src="{{ asset('images/chatbot/Snowyblobbu_Icon.webp') }}"
            alt="XtraBot"
        >

    </button>

</div>

<script>
(function () {

    const widget = document.getElementById('chatbot-widget');
    const trigger = document.getElementById('chatbot-trigger');
    const panel = document.getElementById('chatbot-panel');
    const close = document.getElementById('chatbot-close');
    const face = document.getElementById('chatbot-face');
    const form = document.getElementById('chatbot-form');
    const input = document.getElementById('chatbot-input');
    const send = document.getElementById('chatbot-send');
    const messages = document.getElementById('chatbot-messages');

    if (!widget || !panel || !form) return;

    const base = @json(asset('images/chatbot')) + '/';
    const endpoint = @json(route('chatbot.send'));
    const csrfToken = @json(csrf_token());

    let busy = false;
    let currentFace = 0;

    const faces = [
        'Snowyblobbu_Icon.webp',
        'Snowyblobbu_Happy_Icon.webp',
        'Snowyblobbu_Shocked_Icon.webp',
        'Snowyblobbu_Angry_Icon.webp'
    ];

    faces.forEach(file => {
        const img = new Image();
        img.src = base + file;
    });

    function element(tag, className = '', text = '') {
        const node = document.createElement(tag);

        if (className) node.className = className;
        if (text !== '') node.textContent = text;

        return node;
    }

    function avatar() {
        const img = element('img', 'xb-mini-avatar');

        img.src = base + faces[0];
        img.alt = '';

        return img;
    }

    function scrollBottom() {
        messages.scrollTop = messages.scrollHeight;
    }

    function gantiEkspresi() {
        let next;

        do {
            next = Math.floor(Math.random() * faces.length);
        } while (next === currentFace);

        currentFace = next;
        face.style.opacity = '0';

        setTimeout(() => {
            face.src = base + faces[currentFace];
            face.style.opacity = '1';
        }, 200);
    }

    if (!window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches) {
        setInterval(gantiEkspresi, 5000);
    }

    function bukaChat() {
        panel.classList.add('xb-open');
        trigger.setAttribute('aria-expanded', 'true');

        input.focus();
        scrollBottom();
    }

    function tutupChat() {
        panel.classList.remove('xb-open');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.focus();
    }

    trigger.addEventListener('click', () => {
        panel.classList.contains('xb-open')
            ? tutupChat()
            : bukaChat();
    });

    close.addEventListener('click', tutupChat);

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape'
            && panel.classList.contains('xb-open')) {
            tutupChat();
        }
    });

    function bersihkanTeks(value) {
        return String(value || '')
            .replace(/\*\*(.*?)\*\*/gs, '$1')
            .replace(/__(.*?)__/gs, '$1')
            .replace(/^\s*#{1,6}\s+/gm, '')
            .replace(/\*\*/g, '')
            .replace(/`/g, '')
            .trim();
    }

    function tambahPesan(text, sender) {
        const row = element('div', 'xb-row ' + sender);

        if (sender === 'bot') {
            row.appendChild(avatar());
        }

        const value = sender === 'bot'
            ? bersihkanTeks(text)
            : text;

        row.appendChild(
            element('div', 'xb-bubble', value)
        );

        messages.appendChild(row);
        scrollBottom();

        return row;
    }

    function typing() {
        const row = element('div', 'xb-row');
        row.id = 'xb-typing-row';

        const dots = element('div', 'xb-typing');
        dots.setAttribute(
            'aria-label',
            'XtraBot sedang mencari informasi'
        );

        for (let i = 0; i < 3; i++) {
            dots.appendChild(element('span'));
        }

        row.append(avatar(), dots);
        messages.appendChild(row);

        scrollBottom();
    }

    function hapusTyping() {
        document.getElementById('xb-typing-row')?.remove();
    }

    function field(card, label, value) {
        if (value === null
            || value === undefined
            || value === ''
            || value === '-') {
            return;
        }

        const row = element('div', 'xb-field');

        row.append(
            element('span', 'xb-field-label', label),
            element('div', 'xb-field-value', String(value))
        );

        card.appendChild(row);
    }

    function tag(text, type = '') {
        return element(
            'span',
            'xb-tag ' + type,
            text
        );
    }

    function safeUrl(value) {
        if (!value) return null;

        try {
            const url = new URL(value, window.location.origin);

            return ['http:', 'https:'].includes(url.protocol)
                ? url.href
                : null;

        } catch (e) {
            return null;
        }
    }

    function action(label, href, secondary = false) {
        const url = safeUrl(href);

        if (!url) return null;

        const a = element(
            'a',
            'xb-action' + (secondary ? ' secondary' : ''),
            label
        );

        a.href = url;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';

        return a;
    }

    function appendAction(parent, node) {
        if (node) parent.appendChild(node);
    }

    function cardHeader(card, item, dokter) {
        const header = element('div', 'xb-card-header');

        const icon = element(
            'div',
            'xb-card-icon',
            dokter ? '🩺' : '🏥'
        );

        const title = element('div', 'xb-card-title');

        title.append(
            element(
                'h4',
                '',
                item.nama || 'Nama belum tersedia'
            ),
            element(
                'p',
                '',
                dokter
                    ? (item.spesialisasi || 'Informasi dokter')
                    : (item.jenisRS || 'Rumah sakit')
            )
        );

        header.append(icon, title);
        card.appendChild(header);

        const tags = element('div', 'xb-tags');

        if (item.tipeRS) {
            tags.appendChild(tag(item.tipeRS));
        }

        if (item.lokasi) {
            tags.appendChild(tag(item.lokasi));
        }

        if (item.menerimaBPJS === true) {
            tags.appendChild(
                tag('✓ Menerima BPJS', 'green')
            );
        } else if (item.menerimaBPJS === false) {
            tags.appendChild(
                tag('Tidak menerima BPJS', 'gray')
            );
        } else {
            tags.appendChild(
                tag('BPJS belum diketahui', 'gray')
            );
        }

        card.appendChild(tags);
    }

    function daftar(card, label, values) {
        if (!Array.isArray(values) || !values.length) {
            return;
        }

        const details = element('details', 'xb-details');

        details.appendChild(
            element(
                'summary',
                '',
                label + ' (' + values.length + ')'
            )
        );

        const list = element('div', 'xb-detail-list');

        values.forEach(value => {
            list.appendChild(
                element('span', '', String(value))
            );
        });

        details.appendChild(list);
        card.appendChild(details);
    }

    function koordinat(item) {
        if (
            item.lat === null ||
            item.lon === null ||
            item.lat === undefined ||
            item.lon === undefined ||
            item.lat === '' ||
            item.lon === ''
        ) {
            return null;
        }

        const lat = Number(item.lat);
        const lon = Number(item.lon);

        if (!Number.isFinite(lat)
            || !Number.isFinite(lon)
            || Math.abs(lat) > 90
            || Math.abs(lon) > 180
            || (lat === 0 && lon === 0)) {
            return null;
        }

        return { lat, lon };
    }

    function mapPreview(card, item) {
        const coords = koordinat(item);

        if (!coords) return;

        const box = element('div', 'xb-map');

        const button = element(
            'button',
            'xb-action secondary',
            'Tampilkan peta lokasi'
        );

        button.type = 'button';
        button.style.width = '100%';

        box.appendChild(button);

        button.addEventListener('click', () => {
            const { lat, lon } = coords;
            const delta = 0.005;

            const bbox = [
                lon - delta,
                lat - delta,
                lon + delta,
                lat + delta
            ].join(',');

            const frame = document.createElement('iframe');

            frame.title = 'Peta lokasi fasilitas kesehatan';
            frame.loading = 'lazy';

            frame.src =
                'https://www.openstreetmap.org/export/embed.html'
                + '?bbox=' + encodeURIComponent(bbox)
                + '&layer=mapnik'
                + '&marker=' + encodeURIComponent(
                    lat + ',' + lon
                );

            const credit = element(
                'a',
                'xb-map-credit',
                '© OpenStreetMap contributors'
            );

            credit.href =
                'https://www.openstreetmap.org/copyright';

            credit.target = '_blank';
            credit.rel = 'noopener noreferrer';

            box.replaceChildren(frame, credit);
        }, { once: true });

        card.appendChild(box);
    }

    function directions(item) {
        const coords = koordinat(item);

        let destination;

        if (coords) {
            destination = coords.lat + ',' + coords.lon;
        } else if (item.alamat) {
            destination =
                (item.rumahSakit || item.nama || '')
                + ' ' + item.alamat;
        }

        if (!destination) return null;

        return 'https://www.google.com/maps/dir/'
            + '?api=1&destination='
            + encodeURIComponent(destination);
    }

    function jadwal(card, value) {
        const schedule = element('div', 'xb-schedule');

        schedule.appendChild(
            element(
                'div',
                'xb-schedule-title',
                'Jadwal praktik'
            )
        );

        if (!value) {
            schedule.appendChild(
                element(
                    'div',
                    '',
                    'Jadwal belum tercantum dalam database.'
                )
            );
        } else {
            String(value)
                .split(/[|\n;]+/)
                .map(s => s.trim())
                .filter(Boolean)
                .forEach(segment => {
                    const row = element(
                        'div',
                        'xb-schedule-row'
                    );

                    const colon = segment.indexOf(':');

                    if (colon > 0) {
                        row.append(
                            element(
                                'strong',
                                '',
                                segment.slice(0, colon)
                            ),
                            element(
                                'span',
                                '',
                                segment.slice(colon + 1).trim()
                            )
                        );
                    } else {
                        row.textContent = segment;
                    }

                    schedule.appendChild(row);
                });
        }

        card.appendChild(schedule);
    }

    function kartuDokter(item) {
        const card = element('article', 'xb-card');

        cardHeader(card, item, true);

        field(
            card,
            'Tempat praktik',
            item.rumahSakit || 'Belum tercantum'
        );

        field(card, 'Alamat rumah sakit', item.alamat);

        jadwal(card, item.jadwal);
        mapPreview(card, item);

        const actions = element('div', 'xb-actions');

        appendAction(
            actions,
            action('Detail dokter', item.detailUrl)
        );

        appendAction(
            actions,
            action('Detail RS', item.rsUrl, true)
        );

        appendAction(
            actions,
            action('Petunjuk arah', directions(item), true)
        );

        appendAction(
            actions,
            action('Sumber data', item.sumberUrl, true)
        );

        card.appendChild(actions);

        card.appendChild(
            element(
                'p',
                'xb-note',
                'Konfirmasi kembali jadwal dan ketentuan '
                + 'BPJS kepada rumah sakit sebelum berkunjung.'
            )
        );

        return card;
    }

    function kartuRS(item) {
        const card = element('article', 'xb-card');

        cardHeader(card, item, false);

        field(card, 'Alamat', item.alamat);
        field(card, 'Telepon', item.telepon);
        field(card, 'Email', item.email);

        if (Array.isArray(item.layananCocok)
            && item.layananCocok.length) {
            field(
                card,
                'Layanan yang kamu cari',
                item.layananCocok.join(', ')
            );
        }

        mapPreview(card, item);

        daftar(card, 'Layanan kesehatan', item.layanan);
        daftar(card, 'Asuransi rekanan', item.asuransi);

        const actions = element('div', 'xb-actions');

        appendAction(
            actions,
            action('Lihat detail RS', item.detailUrl)
        );

        appendAction(
            actions,
            action('Petunjuk arah', directions(item), true)
        );

        appendAction(
            actions,
            action('Website RS', item.website, true)
        );

        card.appendChild(actions);

        return card;
    }

    function tampilkanHasil(result) {
        if (!Array.isArray(result.results)
            || !result.results.length) {
            return;
        }

        const wrapper = element('div', 'xb-results');

        const jumlah = result.results.length;

        const unit = result.result_type === 'dokter'
            ? 'dokter'
            : 'rumah sakit';

        wrapper.appendChild(
            element(
                'div',
                'xb-result-count',
                result.total + ' ' + unit + ' ditemukan'
                + ' · ' + jumlah + ' kartu ditampilkan'
            )
        );

        result.results.forEach(item => {
            wrapper.appendChild(
                result.result_type === 'dokter'
                    ? kartuDokter(item)
                    : kartuRS(item)
            );
        });

        messages.appendChild(wrapper);
    }

    async function kirimPesan(text) {
        const pesan = String(text || '').trim();

        if (busy || pesan.length < 2) return;

        busy = true;
        send.disabled = true;

        document.getElementById('chatbot-quick')?.remove();

        tambahPesan(pesan, 'user');

        input.value = '';
        input.style.height = 'auto';

        typing();

        const controller = new AbortController();

        const timeout = setTimeout(
            () => controller.abort(),
            60000
        );

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                signal: controller.signal,

                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },

                body: JSON.stringify({
                    message: pesan
                })
            });

            const result = await response.json()
                .catch(() => null);

            hapusTyping();

            if (!response.ok || !result?.success) {
                throw new Error(
                    result?.message
                    || 'XtraBot sedang mengalami kendala. '
                    + 'Silakan coba kembali.'
                );
            }

            const firstRow = tambahPesan(
                result.answer,
                'bot'
            );

            tampilkanHasil(result);

            requestAnimationFrame(() => {
                messages.scrollTop =
                    firstRow.offsetTop
                    - messages.offsetTop
                    - 10;
            });

        } catch (error) {
            hapusTyping();

            tambahPesan(
                error.name === 'AbortError'
                    ? 'Pencarian membutuhkan waktu terlalu lama. '
                        + 'Silakan coba kembali.'
                    : error.message,
                'bot'
            );

        } finally {
            clearTimeout(timeout);
            busy = false;
            send.disabled = false;

            if (panel.classList.contains('xb-open')) {
                input.focus();
            }
        }
    }

    form.addEventListener('submit', e => {
        e.preventDefault();
        kirimPesan(input.value);
    });

    widget.querySelectorAll('[data-message]')
        .forEach(button => {
            button.addEventListener('click', () => {
                kirimPesan(button.dataset.message);
            });
        });

    input.addEventListener('keydown', e => {
        if (e.key === 'Enter'
            && !e.shiftKey
            && !e.isComposing) {
            e.preventDefault();
            form.requestSubmit();
        }
    });

    input.addEventListener('input', function () {
        this.style.height = 'auto';

        this.style.height =
            Math.min(this.scrollHeight, 90) + 'px';
    });

})();
</script>

@endif
