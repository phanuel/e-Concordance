'use strict';

const bibleVocabularyLoads = new Map();

async function loadBibleVocabulary(input, edition) {
    const sources = JSON.parse(input.dataset.autocompleteSources);
    const url = new URL(`${edition}.json`, input.dataset.autocompleteRoot);
    url.searchParams.set('v', sources[edition]);
    const key = url.href;
    if (!bibleVocabularyLoads.has(key)) {
        const loading = fetch(url).then(async response => {
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();
            if (data.source !== sources[edition] || !Array.isArray(data.words)
                || !data.words.every(word => typeof word === 'string' && /^[\p{L}\p{M}]{2,80}$/u.test(word))) {
                throw new Error('Invalid or outdated Bible vocabulary');
            }
            return data.words;
        }).catch(error => {
            bibleVocabularyLoads.delete(key);
            throw error;
        });
        bibleVocabularyLoads.set(key, loading);
    }
    return bibleVocabularyLoads.get(key);
}
