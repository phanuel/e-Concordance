(() => {
    for (const link of document.querySelectorAll('a[data-reader-url]')) link.href = link.dataset.readerUrl;
    const scrollToVerse = () => document.querySelector('.verse.selected')?.scrollIntoView({ block: 'center' });
    document.addEventListener('DOMContentLoaded', scrollToVerse, { once: true });
    const shell = document.querySelector('#reader-shell');
    if (!shell) return;
    const panel = document.querySelector('#study-panel');
    let page = shell.querySelector('#reader-page');
    let displayed = new URL(location.href);
    let load;
    const init = () => { page.querySelector('#reader-jump').hidden = false; };
    init();

    const go = async (url, back = false) => {
        if (!back && (!panel || panel.hidden)) {
            location.assign(url);
            return;
        }
        load?.abort();
        const request = new AbortController();
        load = request;
        const status = page.querySelector('#reader-status');
        status.textContent = 'Chargement du passage…';
        try {
            const response = await fetch(url, { signal: request.signal, cache: 'no-store' });
            if (!response.ok) throw new Error('Ce passage n’est pas disponible.');
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('#reader-page');
            if (!next || next.dataset.owner !== page.dataset.owner) {
                throw new Error('Session modifiée. Rechargez la page pour continuer.');
            }
            if (request.signal.aborted) return;
            if (!back) history.pushState(null, '', url);
            displayed = new URL(url);
            page.replaceWith(next);
            if (panel) next.querySelector('#study-margin').replaceWith(panel.closest('#study-margin'));
            page = next;
            document.title = html.title;
            document.querySelector('link[rel="canonical"]').href = html.querySelector('link[rel="canonical"]').href;
            const offline = document.querySelector('#save-offline-chapter');
            if (offline) offline.dataset.offlineUrl = page.dataset.offlineUrl;
            init();
            document.dispatchEvent(new Event('reader:chapter'));
            page.querySelector('h1').focus({ preventScroll: true });
            if (page.querySelector('.verse.selected')) scrollToVerse();
            else page.scrollIntoView({ block: 'start' });
        } catch (error) {
            if (request.signal.aborted) return;
            if (back) history.replaceState(null, '', displayed);
            status.textContent = error instanceof TypeError ? 'Passage non chargé. Vérifiez la connexion puis réessayez.' : error.message;
        }
    };

    shell.addEventListener('change', (event) => {
        const form = event.target.closest('#reader-jump');
        if (!form) return;
        if (event.target.name === 'book') {
            const count = Number(event.target.selectedOptions[0].dataset.count);
            form.elements.chapter.replaceChildren(...Array.from({ length: count }, (_, i) => new Option(i + 1, i + 1)));
            if (count === 1) form.requestSubmit();
            else form.elements.chapter.focus();
        } else if (event.target.name === 'chapter') form.requestSubmit();
    });
    shell.addEventListener('submit', (event) => {
        const form = event.target;
        if (form.id === 'reader-jump') {
            event.preventDefault();
            const url = new URL(form.elements.book.value);
            url.pathname += '/' + form.elements.chapter.value;
            go(url);
        } else if (form.matches('.edition-picker') && panel && !panel.hidden) {
            event.preventDefault();
            const url = new URL(form.action);
            url.search = new URLSearchParams(new FormData(form));
            go(url);
        }
    });
    const base = new URL(shell.dataset.readBase);
    shell.addEventListener('click', (event) => {
        if (!panel || panel.hidden || event.defaultPrevented || event.button !== 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.getAttribute('href').startsWith('#')) return;
        const url = new URL(link.href);
        if (url.origin !== base.origin || !(url.pathname === base.pathname || url.pathname.startsWith(base.pathname + '/'))) return;
        event.preventDefault();
        go(url);
    });
    window.addEventListener('popstate', () => {
        load?.abort();
        const url = new URL(location.href);
        if (url.pathname !== displayed.pathname || url.search !== displayed.search) go(url, true);
        else page.querySelector('#reader-status').textContent = '';
    });
})();
