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
    let keyed = null;
    let pending = null;
    const pickers = '#reader-jump, .edition-picker';
    const compact = matchMedia('(max-width: 48rem)');
    const layoutToolbar = () => {
        const menu = page.querySelector('.reader-options');
        if (!menu) return; // Previously saved offline chapters have the old toolbar markup.
        const display = page.querySelector('.reader-display');
        const studyTools = page.querySelectorAll('#annotate-selection, .highlight-tools');
        menu.parentElement.classList.toggle('reader-toolbar-compact', compact.matches);
        menu.open = false;
        menu.hidden = !compact.matches && !studyTools.length;
        if (compact.matches) {
            menu.querySelector('div').prepend(display, ...studyTools);
        } else {
            menu.before(...studyTools);
            menu.after(display);
        }
    };
    const fillChapters = (form, selected = 1) => {
        const count = Number(form.elements.book.selectedOptions[0].dataset.count);
        form.elements.chapter.replaceChildren(...Array.from({ length: count },
            (_, i) => new Option(i + 1, i + 1, i + 1 === selected, i + 1 === selected)));
    };
    const restore = () => {
        pending = null;
        for (const form of page.querySelectorAll(pickers)) form.reset();
        const jump = page.querySelector('#reader-jump');
        fillChapters(jump, Number(page.querySelector('.chapter').dataset.chapter));
    };
    const init = () => {
        pending = null;
        page.querySelector('#reader-jump').hidden = false;
        layoutToolbar();
    };
    init();
    compact.addEventListener('change', layoutToolbar);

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
            restore();
            status.textContent = error instanceof TypeError ? 'Passage non chargé. Vérifiez la connexion puis réessayez.' : error.message;
        }
    };

    const commit = (form) => {
        pending = null;
        form.requestSubmit();
    };
    // Arrow keys and type-ahead change a closed select at each keystroke: wait for Enter or leaving the picker.
    shell.addEventListener('keydown', (event) => {
        const select = event.target;
        if (!(select instanceof HTMLSelectElement) || !select.closest(pickers)) return;
        if (event.key === 'Enter') {
            if (pending === select.form) {
                event.preventDefault();
                commit(pending);
            }
        } else if (!event.altKey && !event.ctrlKey && !event.metaKey && (event.key.length === 1 || /^(Arrow|Page|Home|End)/.test(event.key))) {
            keyed = select;
            setTimeout(() => { if (keyed === select) keyed = null; }, 100);
        }
    });
    shell.addEventListener('change', (event) => {
        const select = event.target;
        const form = select.closest(pickers);
        if (!form || !(select instanceof HTMLSelectElement)) return;
        if (select.name === 'book') fillChapters(form);
        if (keyed === select) pending = form;
        else commit(form);
    });
    shell.addEventListener('focusout', (event) => {
        if (pending?.contains(event.target) && !pending.contains(event.relatedTarget) && document.hasFocus()) commit(pending);
    });
    window.addEventListener('pageshow', (event) => { if (event.persisted) restore(); });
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
