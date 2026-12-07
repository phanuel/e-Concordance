'use strict';

function spellingFold(word) {
    return word.toLocaleLowerCase('fr').normalize('NFD').replace(/\p{M}/gu, '');
}

function spellingDistance(left, right, limit) {
    const a = [...left], b = [...right];
    if (Math.abs(a.length - b.length) > limit) return limit + 1;
    let previous = Array.from({length: b.length + 1}, (_, index) => index);
    let beforePrevious;
    for (let i = 1; i <= a.length; i++) {
        const current = Array(b.length + 1).fill(limit + 1);
        current[0] = i;
        for (let j = Math.max(1, i - limit); j <= Math.min(b.length, i + limit); j++) {
            current[j] = Math.min(previous[j] + 1, current[j - 1] + 1, previous[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
            if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) {
                current[j] = Math.min(current[j], beforePrevious[j - 2] + 1);
            }
        }
        if (Math.min(...current) > limit) return limit + 1;
        beforePrevious = previous;
        previous = current;
    }
    return previous[b.length];
}

async function suggestSpelling(container) {
    const status = container.querySelector('[data-spelling-status]');
    try {
        const input = document.querySelector('[data-autocomplete-root]');
        const words = await loadBibleVocabulary(input, container.dataset.spellingVersion);
        const vocabulary = words.map(word => ({word, key: spellingFold(word)}));
        const known = new Set(vocabulary.map(entry => entry.key));
        const query = container.dataset.spellingQuery;
        let attempted = 0;
        for (const match of query.matchAll(/\p{L}[\p{L}\p{M}]*/gu)) {
            const key = spellingFold(match[0]);
            if (known.has(key) || key.length < 3 || key.length > 24) continue;
            if (++attempted > 3) break;
            const limit = key.length < 6 ? 1 : 2;
            const candidates = [];
            for (let i = 0; i < vocabulary.length; i++) {
                const entry = vocabulary[i];
                const distance = spellingDistance(key, entry.key, limit);
                if (distance <= limit) candidates.push({...entry, distance, frequency: i});
                if (i % 4000 === 3999) await new Promise(resolve => setTimeout(resolve, 0));
            }
            candidates.sort((a, b) => a.distance - b.distance || a.frequency - b.frequency);
            const seen = new Set();
            const list = document.createElement('ul');
            for (const candidate of candidates) {
                if (seen.has(candidate.key)) continue;
                seen.add(candidate.key);
                const corrected = query.slice(0, match.index) + candidate.word + query.slice(match.index + match[0].length);
                if ([...corrected].length > 500) continue;
                const url = new URL(container.dataset.spellingUrl);
                url.searchParams.set('query', corrected);
                const link = document.createElement('a');
                link.href = url.href;
                link.textContent = corrected;
                const item = document.createElement('li');
                item.append(link);
                list.append(item);
                if (list.children.length === 3) break;
            }
            if (list.children.length) {
                status.textContent = 'Vouliez-vous dire… ?';
                container.append(list);
                break;
            }
        }
    } catch (error) {
        console.error('Unable to suggest spelling corrections:', error);
        status.textContent = 'Les suggestions orthographiques sont indisponibles. Vous pouvez modifier votre recherche manuellement.';
    }
}

document.querySelectorAll('[data-spelling]').forEach(suggestSpelling);
