// The server supplies code-point offsets into the original plain text; only recognized spans become links.
export function renderCitations(element, text, citations, edition, limit = Infinity) {
    const chars = Array.from(text);
    const end = Math.min(chars.length, limit);
    const fragment = document.createDocumentFragment();
    let pos = 0;
    for (const citation of citations) {
        if (citation.edition !== edition || citation.end > end) continue;
        fragment.append(chars.slice(pos, citation.start).join(''));
        const link = document.createElement('a');
        link.className = 'study-citation';
        link.href = citation.url;
        link.textContent = chars.slice(citation.start, citation.end).join('');
        fragment.append(link);
        pos = citation.end;
    }
    fragment.append(chars.slice(pos, end).join('') + (chars.length > limit ? '…' : ''));
    element.replaceChildren(fragment);
}

export function renderCitedVerses(chapter, citations, open) {
    for (const old of chapter.querySelectorAll('.citation-marker')) old.remove();
    const byVerse = new Map();
    for (const { uuid, title, verses } of citations) {
        for (const verse of verses) {
            if (!byVerse.has(verse)) byVerse.set(verse, new Map());
            byVerse.get(verse).set(uuid, { uuid, title });
        }
    }
    for (const [verse, notes] of byVerse) {
        const marker = document.createElement('button');
        marker.type = 'button';
        marker.className = 'citation-marker';
        marker.title = `Verset ${verse} cité dans ${notes.size === 1 ? 'une note' : `${notes.size} notes`} du carnet`;
        marker.setAttribute('aria-label', marker.title);
        marker.setAttribute('aria-controls', 'study-panel');
        const choices = [...notes.values()];
        marker.addEventListener('click', () => open({
            ...(choices.length === 1 ? { uuid: choices[0].uuid } : { choices, heading: 'Notes qui citent ce verset' }),
            anchor: marker, toggle: true,
        }));
        chapter.querySelector(`#verse${verse}`).after(marker);
    }
}
