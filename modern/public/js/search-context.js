'use strict';

async function loadSearchContext(details) {
    if (details.dataset.contextLoaded || details.dataset.contextLoading) return;
    details.dataset.contextLoading = 'true';
    const status = details.querySelector('[data-context-status]');
    const retry = details.querySelector('[data-context-retry]');
    retry.hidden = true;
    status.textContent = 'Chargement du contexte…';
    try {
        const response = await fetch(details.dataset.contextUrl, {headers: {'Accept': 'text/html'}});
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
        const context = fragment.querySelector('[data-bible-context]');
        const verses = context?.querySelectorAll('li');
        if (!verses || verses.length < 1 || verses.length > 5
            || context.querySelectorAll('[aria-current="true"]').length !== 1) {
            throw new Error('Invalid Bible context');
        }
        details.querySelector('[data-context-content]').replaceChildren(...context.children);
        details.dataset.contextLoaded = 'true';
        status.textContent = '';
    } catch (error) {
        console.error('Unable to load Bible context:', error);
        status.textContent = 'Impossible de charger le contexte. Réessayez ou ouvrez le chapitre.';
        retry.hidden = false;
    } finally {
        delete details.dataset.contextLoading;
    }
}

document.addEventListener('toggle', event => {
    const details = event.target;
    if (details.matches?.('[data-search-context]') && details.open) loadSearchContext(details);
}, true);

document.addEventListener('click', event => {
    const retry = event.target.closest('[data-context-retry]');
    if (retry) loadSearchContext(retry.closest('[data-search-context]'));
});
