'use strict';

const semanticResults = document.querySelector('[data-semantic-results]');
const semanticMore = semanticResults?.querySelector('[data-semantic-more]');

if (semanticMore) {
    let loading = false;
    semanticMore.addEventListener('click', async (event) => {
        event.preventDefault();
        if (loading) return;
        loading = true;
        semanticMore.setAttribute('aria-disabled', 'true');
        const status = semanticResults.querySelector('[data-semantic-status]');
        const error = semanticResults.querySelector('[data-semantic-error]');
        status.textContent = 'Chargement des versets supplémentaires…';
        error.hidden = true;
        try {
            const response = await fetch(semanticMore.href, {headers: {'Accept': 'text/html'}});
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const nextPage = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextResults = nextPage.querySelector('[data-semantic-results]');
            const nextList = nextResults?.querySelector('[data-semantic-list]');
            if (!nextList || nextList.children.length === 0 || nextList.children.length > 5) {
                throw new Error('Invalid semantic results');
            }
            const count = nextList.children.length;
            semanticResults.querySelector('[data-semantic-list]').append(...nextList.children);
            semanticResults.querySelector('[data-semantic-empty]')?.remove();
            const next = nextResults.querySelector('[data-semantic-more]');
            if (next) semanticMore.href = next.href;
            else semanticMore.remove();
            status.textContent = `${count} verset(s) supplémentaire(s) affiché(s), de proximité moindre.`;
        } catch (failure) {
            console.error('Unable to load additional semantic results:', failure);
            status.textContent = '';
            error.textContent = 'Impossible de charger les versets supplémentaires. Réessayez.';
            error.hidden = false;
        } finally {
            loading = false;
            semanticMore.removeAttribute('aria-disabled');
        }
    });
}
