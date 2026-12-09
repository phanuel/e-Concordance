import { renderCitations } from './study-citations.js';

// The rail is outside the scripture DOM: selecting or copying verses never includes a personal note.
export function createStudyMargin(rail) {
    const shell = rail.closest('#reader-shell');
    const panel = rail.querySelector('#study-panel');
    let chapter, entries = [], target = {}, frame = 0, reveal = false;
    const verseOf = (anchor) => Number(anchor?.closest('[data-verse]')?.dataset.verse
        ?? (anchor?.matches('.verse-number') ? anchor.textContent : NaN));

    const layout = () => {
        frame = 0;
        if (!chapter || (!entries.length && panel.hidden)) return;
        const origin = rail.getBoundingClientRect().top;
        const inlinePanel = !panel.hidden && getComputedStyle(panel).position !== 'fixed';
        const match = entries.find((entry) => entry.uuid === panel.dataset.activeNote &&
            (entry.anchor === target.anchor || entry.verse === target.verse || !target.anchor));
        const rows = entries.map((entry) => {
            entry.element.hidden = inlinePanel && entry === match;
            return entry.element.hidden ? { anchor: entry.anchor, element: panel } : entry;
        });
        if (inlinePanel && !match) {
            const anchor = chapter.contains(target.anchor) ? target.anchor : chapter;
            const next = rows.findIndex((entry) => anchor === entry.anchor ||
                (anchor.compareDocumentPosition(entry.anchor) & Node.DOCUMENT_POSITION_FOLLOWING));
            rows.splice(next < 0 ? rows.length : next, 0, { anchor, element: panel });
        }
        const metrics = rows.map(({ anchor, element }) => ({
            element, top: anchor.getBoundingClientRect().top - origin, height: element.getBoundingClientRect().height,
        }));
        let bottom = 0;
        metrics.forEach(({ element, top, height }, i) => {
            const space = Math.max(i ? 8 : 0, top - bottom);
            element.style.order = String(i);
            element.style.marginBlockStart = `${space}px`;
            bottom += space + height;
        });
        if (!inlinePanel) panel.style.removeProperty('margin-block-start');
        if (reveal && inlinePanel) {
            const rect = panel.getBoundingClientRect();
            if (rect.top >= innerHeight || rect.bottom <= shell.querySelector('.reader-toolbar').getBoundingClientRect().bottom) {
                panel.scrollIntoView({ block: 'start' });
            }
        }
        reveal = false;
    };
    const schedule = () => { if (!frame) frame = requestAnimationFrame(layout); };
    const observer = new ResizeObserver(schedule);
    shell.addEventListener('study:position', ({ detail }) => {
        let anchor = detail.anchor;
        // A subject opened from the toolbar belongs beside the current reading position.
        if (!anchor && chapter) {
            const top = shell.querySelector('.reader-toolbar').getBoundingClientRect().bottom;
            anchor = [...chapter.querySelectorAll('.verse-number')].find((v) => v.getBoundingClientRect().bottom >= top);
        }
        target = { anchor, verse: verseOf(anchor) };
        reveal = true;
        schedule();
    });
    window.addEventListener('resize', schedule);
    document.fonts.ready.then(schedule);

    return {
        setPassages(nextChapter, anchors) {
            const changedChapter = nextChapter !== chapter;
            chapter = nextChapter;
            if (changedChapter) {
                const anchor = chapter.querySelector('.verse.selected');
                target = { anchor, verse: verseOf(anchor) };
                chapter.addEventListener('study:active', schedule);
            }
            observer.disconnect();
            for (const { element } of entries) element.remove();
            entries = [];
            const seen = new Set();
            const fragment = document.createDocumentFragment();
            for (const [note, { anchor, verse }] of anchors) {
                const key = `${note.note_uuid}:${verse}`;
                if (seen.has(key)) continue;
                seen.add(key);
                const element = document.createElement('div');
                element.className = 'margin-note';
                element.setAttribute('role', 'note');
                const ref = document.createElement('small');
                ref.textContent = `v. ${verse}${note.kind === 'topic' ? ' · Sujet' : ''}`;
                const title = document.createElement('button');
                title.type = 'button';
                title.className = 'margin-title';
                title.textContent = note.title || 'Lire la note';
                title.setAttribute('aria-label', `Lire : ${note.label}, verset ${verse}`);
                const body = document.createElement('p');
                renderCitations(body, note.preview, note.citations, chapter.dataset.edition, 240);
                body.addEventListener('click', (event) => {
                    if (panel.hidden && event.target.closest('a') && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
                        document.dispatchEvent(new CustomEvent('study:open', { detail: { uuid: note.note_uuid, anchor, trigger: title } }));
                    }
                });
                const edit = document.createElement('button');
                edit.type = 'button';
                edit.className = 'margin-edit';
                edit.append(panel.querySelector('#edit-study-note svg').cloneNode(true));
                edit.title = 'Modifier';
                edit.setAttribute('aria-label', `Modifier : ${note.label}, verset ${verse}`);
                for (const button of [title, edit]) {
                    button.setAttribute('aria-controls', 'study-panel');
                    button.addEventListener('click', () => document.dispatchEvent(new CustomEvent('study:open', {
                        detail: { uuid: note.note_uuid, anchor, trigger: button, editing: button === edit }, cancelable: true,
                    })));
                }
                element.append(ref, title, edit, body);
                fragment.append(element);
                entries.push({ element, anchor, verse, uuid: note.note_uuid });
                observer.observe(element);
            }
            rail.append(fragment);
            observer.observe(panel);
            observer.observe(chapter);
            schedule();
        },
    };
}
