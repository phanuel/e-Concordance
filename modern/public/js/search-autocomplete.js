'use strict';

const autocompleteInput = document.querySelector('[data-autocomplete-root]');

if (autocompleteInput) {
    const form = autocompleteInput.form;
    const list = form.querySelector('#search-suggestions');
    const status = form.querySelector('#search-suggestions-status');
    const edition = form.elements.namedItem('version');
    const sources = JSON.parse(autocompleteInput.dataset.autocompleteSources);
    const vocabularies = new Map();
    let active = -1;
    let suggestions = [];
    let generation = 0;
    let composing = false;

    autocompleteInput.setAttribute('role', 'combobox');
    autocompleteInput.setAttribute('aria-autocomplete', 'list');
    autocompleteInput.setAttribute('aria-controls', list.id);
    autocompleteInput.setAttribute('aria-expanded', 'false');
    autocompleteInput.setAttribute('aria-describedby', status.id);
    autocompleteInput.autocomplete = 'off';

    function close() {
        generation++;
        active = -1;
        suggestions = [];
        list.replaceChildren();
        list.hidden = true;
        autocompleteInput.setAttribute('aria-expanded', 'false');
        autocompleteInput.removeAttribute('aria-activedescendant');
        status.textContent = '';
        status.classList.add('visually-hidden');
    }

    function currentWord() {
        const start = autocompleteInput.selectionStart;
        if (start !== autocompleteInput.selectionEnd) return null;
        const before = autocompleteInput.value.slice(0, start);
        const match = before.match(/[\p{L}\p{M}]+$/u);
        if (!match || [...match[0].normalize('NFC')].length < 2) return null;
        const after = autocompleteInput.value.slice(start).match(/^[\p{L}\p{M}]*/u)[0];
        return {prefix: match[0], start: start - match[0].length, end: start + after.length};
    }

    function normalize(word) {
        word = word.normalize('NFC');
        if (!form.elements.namedItem('cs').checked) word = word.toLocaleLowerCase('fr');
        if (!form.elements.namedItem('as').checked) word = word.normalize('NFD').replace(/\p{M}/gu, '');
        return word;
    }

    async function vocabulary(value) {
        if (!vocabularies.has(value)) {
            const url = new URL(`${value}.json`, autocompleteInput.dataset.autocompleteRoot);
            url.searchParams.set('v', sources[value]);
            const loading = fetch(url).then(async response => {
                if (!response.ok) throw new Error(`HTTP ${response.status}`);
                const data = await response.json();
                if (data.source !== sources[value] || !Array.isArray(data.words)
                    || !data.words.every(word => typeof word === 'string' && /^[\p{L}\p{M}]{2,80}$/u.test(word))) {
                    throw new Error('Invalid or outdated Bible vocabulary');
                }
                return data.words;
            }).catch(error => {
                vocabularies.delete(value);
                throw error;
            });
            vocabularies.set(value, loading);
        }
        return vocabularies.get(value);
    }

    function choose(index) {
        const word = currentWord();
        const suggestion = suggestions[index];
        if (!word || !suggestion) return;
        autocompleteInput.setRangeText(suggestion, word.start, word.end, 'end');
        close();
        autocompleteInput.focus();
    }

    async function update() {
        close();
        const word = currentWord();
        if (composing || !word || document.activeElement !== autocompleteInput) return;
        const request = generation;
        const version = edition.value;
        status.textContent = 'Chargement des suggestions…';
        try {
            const words = await vocabulary(version);
            if (request !== generation || document.activeElement !== autocompleteInput) return;
            const prefix = normalize(word.prefix);
            const seen = new Set();
            for (const candidate of words) {
                const key = normalize(candidate);
                if (!key.startsWith(prefix) || key === prefix || seen.has(key)) continue;
                if (autocompleteInput.value.length - (word.end - word.start) + candidate.length > autocompleteInput.maxLength) continue;
                seen.add(key);
                suggestions.push(candidate);
                if (suggestions.length === 8) break;
            }
            suggestions.forEach((suggestion, index) => {
                const option = document.createElement('li');
                option.id = `search-suggestion-${index}`;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.textContent = suggestion;
                option.addEventListener('pointerdown', event => event.preventDefault());
                option.addEventListener('click', () => choose(index));
                list.append(option);
            });
            list.hidden = suggestions.length === 0;
            autocompleteInput.setAttribute('aria-expanded', String(suggestions.length > 0));
            status.textContent = suggestions.length
                ? `${suggestions.length} suggestion(s). Flèches pour choisir, Entrée pour compléter, Échap pour fermer.`
                : 'Aucun mot suggéré.';
        } catch (error) {
            console.error('Unable to load Bible autocomplete:', error);
            if (request === generation) {
                status.classList.remove('visually-hidden');
                status.textContent = 'Autocomplétion indisponible. Vous pouvez continuer à saisir votre recherche.';
            }
        }
    }

    autocompleteInput.addEventListener('input', update);
    autocompleteInput.addEventListener('click', update);
    autocompleteInput.addEventListener('focus', update);
    autocompleteInput.addEventListener('blur', close);
    autocompleteInput.addEventListener('compositionstart', () => { composing = true; close(); });
    autocompleteInput.addEventListener('compositionend', () => { composing = false; update(); });
    form.addEventListener('change', close);
    form.addEventListener('submit', close);
    autocompleteInput.addEventListener('keydown', event => {
        if (event.isComposing || composing) return;
        if (event.key === 'Escape') {
            if (!list.hidden) event.preventDefault();
            close();
        } else if (!list.hidden && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            active = event.key === 'ArrowDown'
                ? (active + 1) % suggestions.length
                : (active <= 0 ? suggestions.length - 1 : active - 1);
            [...list.children].forEach((option, index) => option.setAttribute('aria-selected', String(index === active)));
            autocompleteInput.setAttribute('aria-activedescendant', list.children[active].id);
            list.children[active].scrollIntoView({block: 'nearest'});
        } else if (event.key === 'Enter' && active >= 0 && !list.hidden) {
            event.preventDefault();
            choose(active);
        } else if (['ArrowLeft', 'ArrowRight', 'Home', 'End', 'Tab'].includes(event.key)) {
            close();
        }
    });
}
