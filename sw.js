// Service worker panel SMM.
// Strategi:
// - Navigasi (buka halaman): network-first -> fallback ke halaman offline kalau tidak ada koneksi.
//   (Sengaja tidak menyimpan cache halaman HTML karena berisi CSRF token & data saldo/order
//   yang harus selalu fresh dari server.)
// - Aset statis (icon, gambar, font, vendor JS): cache-first, diperbarui di background.
// - Request API/POST/admin: selalu lewat jaringan, tidak pernah di-cache.

const CACHE_VERSION = 'smmpanel-v1';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const OFFLINE_URL = '/offline.html';

const PRECACHE_ASSETS = [
    OFFLINE_URL,
    '/assets/icons/icon-192.png',
    '/assets/icons/icon-512.png',
    '/assets/icons.svg',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE_ASSETS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key.startsWith('smmpanel-') && key !== STATIC_CACHE)
                    .map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

function isStaticAsset(url) {
    return /\.(?:png|jpg|jpeg|gif|webp|svg|ico|woff2?|ttf)$/i.test(url.pathname)
        || url.pathname.startsWith('/assets/');
}

function isExcluded(url) {
    // Jangan pernah cache endpoint yang stateful / sensitif.
    return url.pathname.startsWith('/api/')
        || url.pathname.startsWith('/callbacks/')
        || url.pathname.startsWith('/admin/')
        || url.pathname.startsWith('/auth/')
        || url.pathname === '/manifest.php'
        || url.pathname === '/manifest';
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') {
        return; // biarkan POST/PUT/DELETE lewat jaringan seperti biasa
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin && !isStaticAsset(url)) {
        return; // font/cdn lintas origin: biarkan browser yang urus
    }

    // Navigasi halaman (klik link, refresh, buka app dari home screen)
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
        return;
    }

    if (isExcluded(url)) {
        return;
    }

    if (isStaticAsset(url)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then(async (cache) => {
                const cached = await cache.match(request);
                const networkFetch = fetch(request)
                    .then((response) => {
                        if (response && response.ok) {
                            cache.put(request, response.clone());
                        }
                        return response;
                    })
                    .catch(() => cached);
                return cached || networkFetch;
            })
        );
    }
});
