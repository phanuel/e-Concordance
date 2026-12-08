const CACHE_VERSION = 'v1';
const STATIC_CACHE = `e-concordance-static-${CACHE_VERSION}`;
const BIBLE_CACHE = `e-concordance-bible-${CACHE_VERSION}`;
const MAX_SAVED_CHAPTERS = 200;
const STATIC_ASSETS = [
    'css/reading.css',
    'js/bible-reading.js',
    'js/pwa.js',
    'images/logo_bible.png',
    'images/e-concordance_min_634x75.png',
    'images/app-icon.svg',
    'favicon.ico',
    'offline.html',
];

const isBibleChapter = (url) =>
    /(?:^|\/)bible\/read(?:\/[a-z0-9-]+(?:\/\d+(?:\/\d+)?)?)?$/i.test(url.pathname);

const chapterCacheUrl = (url) => {
    const match = url.pathname.match(/^(.*\/bible\/read)(?:\/([a-z0-9-]+)(?:\/(\d+)(?:\/\d+)?)?)?$/i);
    if (!match) return null;
    const canonical = new URL(url.href);
    canonical.pathname = `${match[1]}/${match[2] || 'genese'}/${match[3] || '1'}`;
    return canonical;
};

const withinScope = (url) => {
    const scope = new URL(self.registration.scope);
    return url.origin === scope.origin && url.pathname.startsWith(scope.pathname);
};

const reply = (client, action, values = {}) => {
    client?.postMessage({ type: 'OFFLINE_RESULT', action, ...values });
};

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(STATIC_CACHE);
        const assets = STATIC_ASSETS.map((asset) => new URL(asset, self.registration.scope).href);
        await cache.addAll(assets);
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names
            .filter((name) => name.startsWith('e-concordance-')
                && name !== STATIC_CACHE && name !== BIBLE_CACHE)
            .map((name) => caches.delete(name)));
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    const message = event.data;
    if (!message || typeof message.type !== 'string') return;

    if (message.type === 'CLEAR_BIBLE_CHAPTERS') {
        event.waitUntil(caches.delete(BIBLE_CACHE).then(() => reply(event.source, 'clear')));
        return;
    }

    if (!['CHECK_BIBLE_CHAPTER', 'SAVE_BIBLE_CHAPTER'].includes(message.type)
        || typeof message.url !== 'string') return;

    event.waitUntil((async () => {
        let target;
        try {
            target = new URL(message.url);
        } catch {
            reply(event.source, 'save', { ok: false, message: 'Adresse de chapitre invalide.' });
            return;
        }
        if (!withinScope(target) || !isBibleChapter(target)) {
            reply(event.source, message.type === 'CHECK_BIBLE_CHAPTER' ? 'check' : 'save', {
                url: target.href,
                ok: false,
                available: false,
                message: 'Seuls les chapitres bibliques peuvent être enregistrés.',
            });
            return;
        }

        const chapterUrl = chapterCacheUrl(target);
        const cache = await caches.open(BIBLE_CACHE);
        if (message.type === 'CHECK_BIBLE_CHAPTER') {
            const available = Boolean(chapterUrl && await cache.match(chapterUrl.href));
            reply(event.source, 'check', { url: chapterUrl?.href ?? target.href, available });
            return;
        }

        try {
            const request = new Request(chapterUrl.href, {
                method: 'GET',
                credentials: 'omit',
                cache: 'no-store',
                headers: { Accept: 'text/html', 'X-Offline-Request': 'public' },
            });
            const response = await fetch(request);
            if (!response.ok || response.headers.get('X-Offline-Cacheable') !== 'public') {
                reply(event.source, 'save', {
                    url: chapterUrl.href,
                    ok: false,
                    message: 'Le serveur n’a pas fourni une copie publique enregistrable.',
                });
                return;
            }
            const keys = await cache.keys();
            if (!await cache.match(chapterUrl.href) && keys.length >= MAX_SAVED_CHAPTERS) {
                reply(event.source, 'save', {
                    url: chapterUrl.href,
                    ok: false,
                    message: 'La limite de 200 chapitres est atteinte. Effacez des chapitres hors ligne avant d’en enregistrer d’autres.',
                });
                return;
            }
            await cache.put(chapterUrl.href, response);
            reply(event.source, 'save', { url: chapterUrl.href, ok: true });
        } catch {
            reply(event.source, 'save', {
                url: chapterUrl.href,
                ok: false,
                message: 'Impossible d’enregistrer le chapitre. Vérifiez votre connexion puis réessayez.',
            });
        }
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin || request.method !== 'GET') return;

    if (request.mode === 'navigate' && isBibleChapter(url)) {
        event.respondWith((async () => {
            try {
                const response = await fetch(request);
                return response;
            } catch {
                const chapterUrl = chapterCacheUrl(url);
                const saved = chapterUrl
                    ? await caches.match(chapterUrl.href, { cacheName: BIBLE_CACHE })
                    : null;
                if (saved) return saved;
                const fallback = await caches.match(new URL('offline.html', self.registration.scope));
                if (fallback) return fallback;
                return new Response('Vous êtes hors ligne.', {
                    status: 503,
                    headers: { 'Content-Type': 'text/plain; charset=utf-8' },
                });
            }
        })());
        return;
    }

    const staticPath = STATIC_ASSETS.some((asset) => url.pathname.endsWith('/' + asset));
    if (staticPath) {
        event.respondWith((async () => {
            const saved = await caches.match(request, { cacheName: STATIC_CACHE });
            if (saved) return saved;
            const response = await fetch(request);
            if (response.ok) {
                const cache = await caches.open(STATIC_CACHE);
                await cache.put(request, response.clone());
            }
            return response;
        })());
    }
});
