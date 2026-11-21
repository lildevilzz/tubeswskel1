// Dropdown navbar (Dokter & Rumah Sakit)
const triggers = document.querySelectorAll('[data-menu]');
const panels = document.querySelectorAll('[data-menu-panel]');

function closeAll() {
    panels.forEach((panel) => panel.classList.add('hidden'));
    triggers.forEach((trigger) => trigger.setAttribute('aria-expanded', 'false'));
}

triggers.forEach((trigger) => {
    trigger.addEventListener('click', (event) => {
        event.stopPropagation();
        const panel = document.getElementById(trigger.dataset.menu);
        const sedangTertutup = panel.classList.contains('hidden');

        closeAll();

        if (sedangTertutup) {
            panel.classList.remove('hidden');
            trigger.setAttribute('aria-expanded', 'true');
        }
    });
});

// klik di luar panel = tutup
document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-menu-panel]')) closeAll();
});

// tekan Esc = tutup
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeAll();
});


// Dropdown filter di hero (Lokasi, Rumah Sakit, Spesialisasi)
const filters = document.querySelectorAll('[data-filter]');

function closeFilters() {
    filters.forEach((filter) => {
        filter.querySelector('[data-filter-panel]').classList.add('hidden');
        filter.querySelector('[data-filter-toggle]').setAttribute('aria-expanded', 'false');
    });
}

filters.forEach((filter) => {
    const toggle = filter.querySelector('[data-filter-toggle]');
    const panel = filter.querySelector('[data-filter-panel]');
    const value = filter.querySelector('[data-filter-value]');

    toggle.addEventListener('click', (event) => {
        event.stopPropagation();
        const sedangTertutup = panel.classList.contains('hidden');

        closeFilters();

        if (sedangTertutup) {
            panel.classList.remove('hidden');
            toggle.setAttribute('aria-expanded', 'true');
        }
    });

    filter.querySelectorAll('[data-filter-option]').forEach((option) => {
        option.addEventListener('click', () => {
            value.textContent = option.dataset.filterOption;
            closeFilters();
        });
    });
});

// klik di luar filter = tutup
document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-filter]')) closeFilters();
});

// tekan Esc = tutup
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeFilters();
});