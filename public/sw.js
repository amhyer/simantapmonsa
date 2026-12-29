/*
 * SIMANTAP Service Worker ringan untuk dukungan PWA & halaman offline.
 *
 * Prinsip keamanan ketat:
 * - TIDAK PERNAH men-cache respons HTML terautentikasi, API, CSRF token, atau jalur CBT/Tryout.
 * - Hanya menyimpan aset ikon statis & halaman /offline sebagai fallback saat koneksi internet putus.
 */
const CACHE_NAME = 'simantap-pwa-v1';
const OFFLINE_URL = '/offline';
const PRECACHE_ASSETS = [
    OFFLINE_URL,
    '/manifest.webmanifest',
    '/favicon.ico',
    '/favicon.png',
    '/apple-touch-icon.png',
    '/images/logo-128.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_ASSETS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') {
        return;
    }

    // Navigasi halaman: selalu jaringan terlebih dulu, fallback ke /offline bila gagal jaringan.
    if (req.mode === 'navigate') {
        event.respondWith(
            fetch(req).catch(() => caches.match(OFFLINE_URL))
        );
        return;
    }

    // Hanya aset pra-cache statis (ikon & manifest) yang dilayani dengan fallback cache.
    const url = new URL(req.url);
    if (url.origin === self.location.origin && PRECACHE_ASSETS.includes(url.pathname)) {
        event.respondWith(
            caches.match(req).then((cached) => cached || fetch(req))
        );
    }
});
