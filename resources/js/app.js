

// Ikon dibundel via Vite (self-host) agar tidak bergantung CDN pihak ketiga.
import '@fortawesome/fontawesome-free/css/all.min.css';
import './presensi-qr.js';
import './presensi-pegawai.js';

import Alpine from 'alpinejs';
import autoAnimate from '@formkit/auto-animate';

window.Alpine = Alpine;

// AutoAnimate sebagai Alpine directive: x-auto-animate
// Kompatibel TALL stack. Opsi default; override via modifier atau :params.
// Contoh: <div x-data x-auto-animate>...</div>
//         <tbody x-data x-auto-animate="{ duration: 250 }">
Alpine.directive('auto-animate', (el, { expression }, { evaluateLater, cleanup }) => {
    const getOptions = expression ? evaluateLater(expression) : null;
    const apply = (options = {}) => autoAnimate(el, options);
    if (getOptions) {
        getOptions((options) => {
            const animation = apply(options || {});
            cleanup(() => animation.disable());
        });
    } else {
        const animation = apply();
        cleanup(() => animation.disable());
    }
});

Alpine.start();

// ============================================================
// SIMANTAP interactive UI enhancer (global, semua halaman)
// Murni progresif: tanpa sentuhan Blade, tanpa ubah logika.
// - Reveal-on-scroll berjenjang untuk kartu & judul
// - Angka statistik mencacah naik (mendukung format 78,5 & %)
// - Bilah progres navigasi + tombol kembali-ke-atas
// - Auto-animate untuk tbody & toast yang berubah via JS
// Kelompok `motion` nonaktif otomatis bila pengguna memilih reduced-motion,
// sementara kelompok `behavior` (pencarian tabel, akordeon sidebar,
// kembali-ke-atas, progres navigasi) selalu aktif.
// ============================================================
(function initSimantapUI() {
    const prefersReducedMotion = Boolean(
        window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    );

    const onReady = (fn) => {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
        else fn();
    };
    onReady(() => {
        // Kelompok behavior: selalu aktif termasuk pada prefers-reduced-motion.
        initPageProgress();
        initBackToTop(prefersReducedMotion);
        initTableSearch();
        initSidebarAccordion();
        initSidebarScroll();
        initImpersonateOffset();
        initCustomModalEscape();

        // Kelompok motion: animasi dekoratif saja, lewati saat reduced-motion.
        if (!prefersReducedMotion) {
            initReveal();
            initCountUp();
            initBars();
            initLiveAnimate();
        }
    });

    function observeOnce(elements, callback, options) {
        if (!('IntersectionObserver' in window)) {
            elements.forEach((el) => callback(el));
            return;
        }
        const io = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    io.unobserve(entry.target);
                    callback(entry.target);
                }
            });
        }, options || { threshold: 0, rootMargin: '0px 0px -10px 0px' });
        elements.forEach((el) => io.observe(el));
    }

    // --- Muncul berjenjang saat di-scroll ---
    function initReveal() {
        const els = [...document.querySelectorAll('.page-title, .card, .stat-card, .stat, .note')];
        if (!els.length) return;
        const viewportH = window.innerHeight || document.documentElement.clientHeight || 800;
        const belowFold = [];
        const groups = new Map();
        els.forEach((el) => {
            const rect = el.getBoundingClientRect();
            if (rect.top < viewportH * 1.05) {
                // Elemen yang sudah terlihat saat muat awal langsung tampil penuh agar tidak tampak kosong/pudar
                el.classList.add('in');
                return;
            }
            const parent = el.parentElement;
            if (!groups.has(parent)) groups.set(parent, []);
            groups.get(parent).push(el);
            belowFold.push(el);
        });
        if (!belowFold.length) return;
        groups.forEach((list) =>
            list.forEach((el, i) => {
                el.classList.add('reveal');
                el.style.transitionDelay = Math.min(i * 45, 180) + 'ms';
            }),
        );
        observeOnce(belowFold, (el) => el.classList.add('in'));
    }

    // --- Angka mencacah naik (hanya untuk angka biasa, abaikan tahun/kode/tanda baca) ---
    function parseNumber(raw) {
        const text = String(raw).trim();
        // Jangan format jika berupa format tahun/semester (cth "2026/2027"), rentang, atau UUID/hash
        if (text.includes('/') || text.includes('-') || /[a-fA-F]/.test(text) || text.length > 12) {
            return null;
        }
        const m = text.match(/^([^0-9.,-]*)([0-9][0-9.,]*)(.*)$/s);
        if (!m) return null;
        const [, prefix, digits, suffix] = m;
        // Jika angka murni tanpa desimal dan berpotensi tahun (misal 2024..2099), jangan dianimasi atau dipecah koma
        const cleanDigits = digits.replace(/[.,]/g, '');
        if (/^(19|20)\d{2}$/.test(cleanDigits)) {
            return null;
        }

        const commaDecimal = digits.includes(',');
        const normalized = commaDecimal
            ? digits.replace(/\./g, '').replace(',', '.')
            : digits.replace(/,/g, '');
        const value = parseFloat(normalized);
        if (!Number.isFinite(value)) return null;
        const decimals = (normalized.split('.')[1] || '').length;
        return { prefix, suffix, value, decimals, commaDecimal };
    }

    function formatNumber(value, decimals, commaDecimal) {
        const [int, dec] = value.toFixed(decimals).split('.');
        // Penulisan angka biasa tanpa tanda koma atau tanda titik ribuan
        return dec !== undefined && decimals > 0 ? int + (commaDecimal ? ',' : '.') + dec : int;
    }

    function initCountUp() {
        const els = [...document.querySelectorAll('.stat-value, .stat .value')]
            .filter((el) => !el.dataset.counted && el.textContent.trim().length < 24);
        observeOnce(els, (el) => {
            const parsed = parseNumber(el.textContent);
            if (!parsed || parsed.value <= 0) return;
            el.dataset.counted = '1';
            const startedAt = performance.now();
            const duration = 350;
            const tick = (now) => {
                const t = Math.max(0, Math.min((now - startedAt) / duration, 1));
                const eased = 1 - Math.pow(1 - t, 3);
                el.textContent = parsed.prefix
                    + formatNumber(parsed.value * eased, parsed.decimals, parsed.commaDecimal)
                    + parsed.suffix;
                if (t < 1) requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        }, { threshold: 0 });
    }

    // --- Bilah .bar mengisi animasi saat terlihat ---
    function initBars() {
        const fills = [...document.querySelectorAll('.bar .fill')].filter((f) => f.style.width);
        observeOnce(fills, (fill) => {
            const target = fill.style.width;
            fill.style.width = '0%';
            requestAnimationFrame(() => requestAnimationFrame(() => { fill.style.width = target; }));
        });
    }

    // --- Progress bar tiap pindah halaman / submit ---
    function initPageProgress() {
        const bar = document.createElement('div');
        bar.id = 'pageProgress';
        bar.setAttribute('aria-hidden', 'true');
        document.body.appendChild(bar);
        const start = () => {
            bar.style.opacity = '1';
            bar.style.width = '0';
            requestAnimationFrame(() => requestAnimationFrame(() => { bar.style.width = '82%'; }));
        };
        const finish = () => {
            bar.style.width = '100%';
            setTimeout(() => { bar.style.opacity = '0'; bar.style.width = '0'; }, 300);
        };
        document.addEventListener('click', (e) => {
            const link = e.target.closest('a[href]');
            if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || link.target === '_blank') return;
            try {
                if (new URL(href, location.href).origin !== location.origin) return;
            } catch { return; }
            start();
        });
        document.addEventListener('submit', start, true);
        window.addEventListener('pageshow', finish);
    }

    // --- Tombol kembali ke atas ---
    function initBackToTop(reducedMotion) {
        const btn = document.createElement('button');
        btn.id = 'toTop';
        btn.type = 'button';
        btn.setAttribute('aria-label', 'Kembali ke atas');
        btn.innerHTML = '<i class="fas fa-arrow-up" aria-hidden="true"></i>';
        document.body.appendChild(btn);
        window.addEventListener('scroll', () => {
            btn.classList.toggle('show', window.scrollY > 400);
        }, { passive: true });
        btn.addEventListener('click', () =>
            window.scrollTo({ top: 0, behavior: reducedMotion ? 'auto' : 'smooth' }),
        );
    }

    // --- Animasikan perubahan DOM real-time (filter JS, toast) ---
    function initLiveAnimate() {
        try {
            document.querySelectorAll('tbody').forEach((el) => {
                if (el.children.length <= 80) autoAnimate(el, { duration: 220 });
            });
            const toasts = document.getElementById('toastContainer');
            if (toasts) autoAnimate(toasts, { duration: 250 });
        } catch { /* abaikan: browser lama tanpa dukungan WAAPI */ }
    }

    // --- Sidebar akordeon: klik induk membuka submenunya sekaligus
    // menutup induk lain yang sedang terbuka. Berbasis <details> asli
    // sehingga tanpa JS pun submenu tetap bisa dibuka-tutup manual.
    function initSidebarAccordion() {
        document.querySelectorAll('.sidebar-nav').forEach((nav) => {
            nav.querySelectorAll('details.nav-submenu').forEach((details) => {
                const summary = details.querySelector(':scope > summary');
                if (!summary) return;
                summary.addEventListener('click', () => {
                    // 'click' jalan SEBELUM status open berubah.
                    if (!details.open) {
                        nav.querySelectorAll('details.nav-submenu[open]').forEach((el) => {
                            if (el !== details) el.open = false;
                        });
                    }
                });
            });
        });
    }
    function initSidebarScroll() {
        const sidebar = document.getElementById('sidebar');
        if (!sidebar) return;
        const key = 'simantap:sidebar-scroll';
        try {
            const saved = sessionStorage.getItem(key);
            if (saved !== null) {
                const pos = parseInt(saved, 10);
                if (Number.isFinite(pos) && pos > 0) sidebar.scrollTop = pos;
            }
            const activeItem = sidebar.querySelector('.nav-item.active');
            if (activeItem && saved === null) {
                activeItem.scrollIntoView({ block: 'nearest' });
            }
            sidebar.addEventListener('scroll', () => {
                try { sessionStorage.setItem(key, String(sidebar.scrollTop)); } catch { /* ignore */ }
            }, { passive: true });
        } catch { /* abaikan mode privasi tanpa sessionStorage */ }
    }

    function initImpersonateOffset() {
        const banner = document.querySelector('.impersonate-banner');
        const main = document.querySelector('.main-content.has-impersonate-banner');
        if (!banner || !main) return;
        const sync = () => {
            const h = Math.ceil(banner.getBoundingClientRect().height);
            if (h > 0) main.style.setProperty('--impersonate-offset', `${h}px`);
        };
        sync();
        window.addEventListener('resize', sync, { passive: true });
    }

    function initCustomModalEscape() {
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape' || document.querySelector('dialog[open]')) return;
            const confirmBackdrop = document.getElementById('simantapConfirmModal');
            if (confirmBackdrop && !confirmBackdrop.hidden) return;
            const cp = document.getElementById('commandPaletteModal');
            if (cp && cp.style.display === 'flex') return;
            const overlays = [...document.querySelectorAll('[id^="modal"], .modal-backdrop, .modal-overlay')];
            for (let i = overlays.length - 1; i >= 0; i--) {
                const el = overlays[i];
                if (el.id === 'simantapConfirmModal' || el.id === 'commandPaletteModal') continue;
                const style = window.getComputedStyle(el);
                if (style.position === 'fixed' && style.display !== 'none' && !el.hidden) {
                    el.style.display = 'none';
                    el.classList.remove('show', 'open', 'active');
                    break;
                }
            }
        });
    }

    // --- Pencarian instan otomatis di setiap tabel data besar ---
    // Menyuntikkan kotak "Cari" ke card-header (atau atas tabel) TANPA
    // mengubah Blade. Melewati tabel kecil (<5 baris), tabel yang sudah
    // punya pencarian sendiri, dan tabel dengan [data-no-search].
    // Aman untuk tabel berisi input/form: baris hanya disembunyikan
    // (hidden), tidak dipindah, sehingga urutan DOM & state input utuh.
    function initTableSearch() {
        const tables = [...document.querySelectorAll('.page-content table')]
            .filter((t) => !t.closest('[data-no-search]'));
        tables.forEach((table) => {
            if (!table.querySelector('thead')) return;
            const bodies = [...table.querySelectorAll('tbody')];
            if (!bodies.length) return;
            const rows = bodies.flatMap((b) =>
                [...b.querySelectorAll('tr')].filter((tr) => !tr.classList.contains('table-empty')),
            );
            if (rows.length < 5) return;
            const card = table.closest('.card');
            const scope = card || table.parentElement;
            if (hasOwnSearch(scope, table)) return;
            buildTableSearch(table, bodies, rows, scope, card);
        });

        // Shortcut "/": fokus ke kotak cari pertama
        document.addEventListener('keydown', (e) => {
            if (e.key !== '/' || e.metaKey || e.ctrlKey || e.altKey) return;
            if (e.target.matches('input, textarea, select, [contenteditable]')) return;
            const first = document.querySelector('.table-search input');
            if (first) { e.preventDefault(); first.focus(); }
        });
    }

    // Deteksi halaman yang sudah punya pencarian sendiri (mis. admin/users).
    // Hanya input di LUAR tabel yang dihitung; input di dalam baris = data.
    function hasOwnSearch(scope, table) {
        const inputs = [...scope.querySelectorAll('input, select')]
            .filter((el) => !table.contains(el));
        return inputs.some((el) => {
            if (el.type === 'search') return true;
            const hay = ((el.id || '') + ' ' + (el.name || '') + ' ' + (el.placeholder || '') + ' '
                + (el.getAttribute('oninput') || '') + ' ' + (el.getAttribute('onkeyup') || '')).toLowerCase();
            return /search|cari|filter|keyword|kata kunci/.test(hay);
        });
    }

    function buildTableSearch(table, bodies, rows, scope, card) {
        const total = rows.length;
        const paged = !!scope.querySelector('.pagination, .simantap-pagination, nav[aria-label*="Halaman"], nav[aria-label*="Pagination"]');

        const bar = document.createElement('div');
        bar.className = 'table-search';
        bar.setAttribute('data-table-search', '');

        const icon = document.createElement('i');
        icon.className = 'fas fa-search';
        icon.setAttribute('aria-hidden', 'true');

        const input = document.createElement('input');
        input.type = 'search';
        input.placeholder = 'Cari data... ( / )';
        input.setAttribute('aria-label', 'Cari pada tabel');
        input.setAttribute('autocomplete', 'off');
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') e.preventDefault();
        });

        const count = document.createElement('span');
        count.className = 'table-count';
        count.setAttribute('role', 'status');

        const renderCount = (shown, q) => {
            const pageNote = paged ? ' · halaman ini' : '';
            count.textContent = q
                ? shown + ' dari ' + total + ' data' + pageNote
                : total + ' data' + pageNote;
        };

        bar.append(icon, input, count);
        const header = card ? card.querySelector('.card-header') : null;
        if (header) header.appendChild(bar);
        else table.parentElement.insertBefore(bar, table);

        // Baris kosong saat tidak ada hasil
        const cols = rows[0] ? rows[0].children.length : 1;
        const empty = document.createElement('tr');
        empty.className = 'table-empty';
        empty.hidden = true;
        const td = document.createElement('td');
        td.colSpan = cols;
        td.innerHTML = '<div style="padding:8px">'
            + '<span style="font-size:22px">🔍</span><br><b>Tidak ada data yang cocok.</b>'
            + '<br><span style="font-size:12px">Coba kata kunci lain atau kosongkan pencarian.</span></div>';
        empty.appendChild(td);
        bodies[0].appendChild(empty);

        // Indeks hanya memuat teks sel dan nilai kontrol yang sedang dipilih.
        function rowText(row) {
            const content = row.cloneNode(true);
            content.querySelectorAll('select, input, textarea, script, style').forEach(el => el.remove());
            const values = [...row.querySelectorAll('input:not([type="hidden"], [type="password"]), select, textarea')]
                .flatMap(el => el instanceof HTMLSelectElement
                    ? [...el.selectedOptions].map(option => option.text)
                    : [el.value]);
            return [content.textContent, ...values].join(' ').toLowerCase();
        }
        const haystacks = new Map(rows.map(row => [row, rowText(row)]));
        renderCount(total, '');
        function filterRows() {
            const q = input.value.trim().toLowerCase();
            table.classList.toggle('filtering', !!q);
            let shown = 0;
            rows.forEach(tr => {
                const hit = !q || haystacks.get(tr).includes(q);
                tr.hidden = !hit;
                if (hit) shown++;
            });
            empty.hidden = shown > 0;
            renderCount(shown, q);
        }
        function refreshRow(event) {
            const row = event.target.closest('tr');
            if (!haystacks.has(row)) return;
            haystacks.set(row, rowText(row));
            if (input.value.trim()) filterRows();
        }
        table.addEventListener('input', refreshRow);
        table.addEventListener('change', refreshRow);
        input.addEventListener('input', filterRows);
    }
})();

/*
 * Tombol tutup peringatan ala Bootstrap (`data-bs-dismiss="alert"`).
 *
 * JavaScript Bootstrap tidak diimpor ke bundle aplikasi — hanya CSS-nya
 * yang dipakai satu halaman publik. Tanpa penangan ini, 14 peringatan
 * bertipe `alert alert-dismissible` di halaman tryout/TKA/CBT menampilkan
 * tombol silang yang tidak melakukan apa-apa saat diklik.
 */
document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-bs-dismiss="alert"], [data-dismiss="alert"]');

    if (!tombol) {
        return;
    }

    const peringatan = tombol.closest('.alert');

    if (!peringatan) {
        return;
    }

    peringatan.classList.remove('show');
    peringatan.style.opacity = '0';

    window.setTimeout(() => peringatan.remove(), 160);
});

/*
 * Tab ala Bootstrap (`data-bs-toggle="tab"`).
 *
 * Sama seperti tombol tutup di atas: tanpa penangan ini, tab mata pelajaran
 * pada halaman mengerjakan tryout tidak berpindah saat diklik, karena
 * JavaScript Bootstrap tidak pernah dimuat.
 */
document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-bs-toggle="tab"]');

    if (!tombol) {
        return;
    }

    event.preventDefault();

    const target = document.querySelector(tombol.dataset.bsTarget || tombol.getAttribute('href') || '');

    if (!target) {
        return;
    }

    const panel = target.parentElement;
    const daftar = tombol.closest('.nav-tabs, .nav-pills') || document;

    daftar.querySelectorAll('.nav-link.active').forEach((el) => el.classList.remove('active'));

    if (panel) {
        panel.querySelectorAll('.tab-pane.active, .tab-pane.show')
            .forEach((el) => el.classList.remove('active', 'show'));
    }

    tombol.classList.add('active');
    target.classList.add('show', 'active');
});

/*
 * Konfirmasi bertingkat untuk aksi hapus massal (temuan T10).
 *
 * `confirm()` saja mudah terlewat bila tombolnya berdekatan dengan tombol
 * lain. Pembantu ini meminta pengguna mengetik frasa persis, lalu
 * menyisipkannya sebagai kolom tersembunyi `konfirmasi` agar sisi server
 * ikut memvalidasinya (pola yang sama dengan `admin.backup.wipe`).
 */
window.konfirmasiKetik = function (form, frasa, keterangan) {
    if (!form) {
        return false;
    }

    const jawab = window.prompt(
        'Tindakan ini TIDAK dapat dibatalkan.\n\n' + (keterangan || '') + '\n\nKetik persis: ' + frasa
    );

    if (jawab === null) {
        return false;
    }

    if (String(jawab).trim().toUpperCase() !== frasa) {
        if (typeof window.showToast === 'function') {
            window.showToast('Teks konfirmasi tidak cocok. Tidak ada data yang dihapus.', 'warning');
        } else {
            window.alert('Teks konfirmasi tidak cocok. Tidak ada data yang dihapus.');
        }
        return false;
    }

    let kolom = form.querySelector('input[name="konfirmasi"]');

    if (!kolom) {
        kolom = document.createElement('input');
        kolom.type = 'hidden';
        kolom.name = 'konfirmasi';
        form.appendChild(kolom);
    }

    kolom.value = frasa;

    return true;
};

/*
 * Peningkatan progresif modal konfirmasi seragam:
 * Mengubah semua form `onsubmit="return confirm('...')"` atau `data-confirm="..."`
 * agar menggunakan dialog modal aksesibel SIMANTAP alih-alih `confirm()` bawaan browser.
 */
(function initSimantapConfirmForms() {
    // Ruang ujian siswa (CBT & Tryout) memakai alur layar penuh & dialog native sendiri.
    const path = window.location.pathname || '';
    if (path.startsWith('/cbt/student') || path.startsWith('/tryout/student')) {
        return;
    }

    const upgradeForms = () => {
        const confirmPattern = /^return\s+confirm\(\s*(['"])([\s\S]*)\1\s*\)\s*;?$/;
        document.querySelectorAll('form[onsubmit]').forEach((form) => {
            const raw = (form.getAttribute('onsubmit') || '').trim();
            const match = raw.match(confirmPattern);
            if (!match) return;
            const msg = match[2].replace(/\\n/g, '\n').replace(/\\'/g, "'").replace(/\\"/g, '"');
            form.dataset.confirm = msg;
            form.removeAttribute('onsubmit');
        });
        document.querySelectorAll('form button[onclick], form input[type="submit"][onclick]').forEach((btn) => {
            const raw = (btn.getAttribute('onclick') || '').trim();
            const match = raw.match(confirmPattern);
            if (!match) return;
            const msg = match[2].replace(/\\n/g, '\n').replace(/\\'/g, "'").replace(/\\"/g, '"');
            btn.dataset.confirm = msg;
            btn.removeAttribute('onclick');
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', upgradeForms);
    } else {
        upgradeForms();
    }

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.confirmAccepted === '1') {
            return;
        }
        const submitter = event.submitter;
        const confirmMsg = (submitter && submitter.dataset && submitter.dataset.confirm) || form.dataset.confirm;
        if (!confirmMsg) {
            return;
        }
        if (typeof window.simantapConfirm !== 'function') {
            return;
        }
        event.preventDefault();
        window.simantapConfirm(confirmMsg).then((ok) => {
            if (!ok) return;
            form.dataset.confirmAccepted = '1';
            try {
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter && form.contains(submitter) ? submitter : undefined);
                } else {
                    form.submit();
                }
            } finally {
                window.setTimeout(() => {
                    delete form.dataset.confirmAccepted;
                }, 0);
            }
        });
    });

    // Tema Gelap / Terang aplikasi (sinkron dengan landing via 'simantap-theme')
    function syncAppThemeIcon(theme) {
        const btn = document.getElementById('appThemeToggle');
        if (!btn) return;
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
        }
        btn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
    }

    function initAppTheme() {
        let saved = 'light';
        try {
            if (window.localStorage.getItem('simantap-theme') === 'dark') {
                saved = 'dark';
            }
        } catch {
            // abaikan bila localStorage tidak tersedia
        }
        if (saved === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
        syncAppThemeIcon(saved);
    }

    window.toggleAppTheme = function () {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const next = isDark ? 'light' : 'dark';
        if (next === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
        try {
            window.localStorage.setItem('simantap-theme', next);
        } catch {
            // abaikan
        }
        syncAppThemeIcon(next);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAppTheme);
    } else {
        initAppTheme();
    }

    // Daftarkan Service Worker ringan untuk dukungan PWA & halaman offline
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch(() => {
                // abaikan bila tidak didukung pada konteks non-HTTPS lokal
            });
        });
    }
})();
