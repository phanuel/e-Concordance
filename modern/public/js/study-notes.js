import { createStudyMargin } from './study-margin.js';
import { appendPassage, samePassage, studyRequest } from './study-request.js';

(() => {
    const margin = createStudyMargin(document.querySelector('#study-margin'));
    const key = 'study-note-extended-range';
    const notify = (type, detail) => document.dispatchEvent(new CustomEvent(type, { detail, cancelable: true }));
    let rememberSelection;
    const init = () => {
        const page = document.querySelector('#reader-page');
        const chapter = page?.querySelector('.chapter');
        const data = page?.querySelector('#study-annotations');
        if (!chapter || !data) return;
        const status = page.querySelector('#study-selection-status');
        const menu = page.querySelector('.reader-options');
        const topics = page.querySelector('#reader-topic');
        const finish = page.querySelector('#finish-extended-selection');
        const stabilo = page.querySelector('#highlight-selection');
        const finishHighlight = page.querySelector('#highlight-extended-selection');
        const cancel = page.querySelector('#cancel-extended-selection');
        const edition = chapter.dataset.edition;
        const book = chapter.dataset.book;
        const number = Number(chapter.dataset.chapter);
        let annotations = JSON.parse(data.textContent);
        const spans = new Map();
        for (const span of chapter.querySelectorAll('[data-verse]')) {
            const verse = Number(span.dataset.verse);
            if (!spans.has(verse)) spans.set(verse, []);
            spans.get(verse).push(span);
        }
        const offset = (verse, node, pos) => {
            let total = 0;
            for (const span of spans.get(verse)) {
                if (span.contains(node)) {
                    const range = document.createRange();
                    range.selectNodeContents(span);
                    range.setEnd(node, pos);
                    return total + range.toString().length;
                }
                total += span.textContent.length;
            }
            return null;
        };
        const read = () => {
            const sel = getSelection();
            if (!sel?.rangeCount || sel.isCollapsed) return null;
            const range = sel.getRangeAt(0);
            const verseOf = (node) => (node.nodeType === Node.ELEMENT_NODE ? node : node.parentElement)?.closest('[data-verse]');
            const a = verseOf(range.startContainer), b = verseOf(range.endContainer);
            if (!a || !b || !chapter.contains(a) || !chapter.contains(b)) return null;
            const start = Number(a.dataset.verse), end = Number(b.dataset.verse);
            const excerpt = sel.toString().trim();
            if (!excerpt || excerpt.length > 20000) return null;
            const url = new URL(page.dataset.offlineUrl);
            url.pathname += '/' + start;
            return {
                edition_id: edition, book_identifier: book, book_name: chapter.dataset.bookName,
                chapter: number, end_chapter: number, start_verse: start, end_verse: end,
                start_offset: offset(start, range.startContainer, range.startOffset),
                end_offset: offset(end, range.endContainer, range.endOffset), excerpt, reader_url: url.href,
            };
        };
        let last = null;
        rememberSelection = () => {
            const passage = read();
            if (passage) last = passage;
        };
        chapter.addEventListener('pointerdown', () => { last = null; });
        const selected = () => read() ?? last;
        page.querySelector('.reader-toolbar').addEventListener('pointerdown', rememberSelection);
        const open = (options) => {
            menu.open = false;
            return notify('study:open', options);
        };
        page.querySelector('#annotate-selection').addEventListener('click', () => {
            const passage = selected();
            if (passage) open({ passage, anchor: spans.get(passage.start_verse)[0] });
            else status.textContent = 'Sélectionnez le texte à annoter dans ce chapitre.';
        });
        const highlight = async (passage) => {
            if (!passage) {
                status.textContent = 'Sélectionnez le texte à passer au stabilo.';
                return false;
            }
            if (annotations.some((a) => a.kind === 'highlight' && samePassage(a, passage))) {
                status.textContent = 'Ce passage est déjà surligné.';
                return false;
            }
            const form = new FormData();
            form.set('kind', 'highlight');
            appendPassage(form, passage);
            stabilo.disabled = finishHighlight.disabled = true;
            status.textContent = 'Enregistrement du surlignage…';
            try {
                const { note } = await studyRequest(`${chapter.dataset.notesUrl}/create`, form);
                document.querySelector('.chapter').dispatchEvent(new CustomEvent('study:saved', { detail: note }));
                document.querySelector('#study-selection-status').textContent = 'Passage surligné.';
                return true;
            } catch (error) {
                document.querySelector('#study-selection-status').textContent = error.message;
                return false;
            } finally { stabilo.disabled = finishHighlight.disabled = false; }
        };
        stabilo.addEventListener('click', () => highlight(selected()));
        page.querySelector('#new-study-topic').addEventListener('click', () => open({ topic: true }));
        topics.addEventListener('change', () => {
            if (topics.value) open({ uuid: topics.value });
            topics.value = '';
        });
        chapter.addEventListener('study:attach', () => notify('study:append', selected()));

        let pending = null;
        try {
            const stored = JSON.parse(sessionStorage.getItem(key));
            if (stored?.owner === page.dataset.owner && stored.passage) pending = stored.passage;
        } catch { status.textContent = 'Le début du passage étendu ne peut pas être récupéré.'; }
        const displayRange = () => {
            cancel.hidden = !pending;
            finish.hidden = finishHighlight.hidden = !pending || pending.edition_id !== edition || pending.book_identifier !== book || number < pending.chapter;
            if (pending) status.textContent = `Début : ${pending.book_name} ${pending.chapter}:${pending.start_verse}. Sélectionnez la fin, puis Notes → Terminer.`;
        };
        displayRange();
        const clearRange = (message = '') => {
            try { sessionStorage.removeItem(key); }
            catch { status.textContent = 'Impossible d’effacer le début enregistré dans cet onglet.'; return; }
            pending = null;
            displayRange();
            status.textContent = message;
        };
        page.querySelector('#start-extended-selection').addEventListener('click', () => {
            const passage = selected();
            if (!passage) { status.textContent = 'Sélectionnez d’abord le début du passage.'; return; }
            try { sessionStorage.setItem(key, JSON.stringify({ owner: page.dataset.owner, passage })); }
            catch { status.textContent = 'Le navigateur ne permet pas de conserver le début du passage.'; return; }
            pending = passage;
            menu.open = false;
            displayRange();
        });
        const finishRange = async (asHighlight) => {
            const end = selected();
            if (!end || !pending || (number === pending.chapter && (end.end_verse < pending.start_verse
                || (end.end_verse === pending.start_verse && end.end_offset <= pending.start_offset)))) {
                status.textContent = 'Sélectionnez une fin située après le début du passage.'; return;
            }
            const passage = { ...pending, end_chapter: number, end_verse: end.end_verse, end_offset: end.end_offset,
                excerpt: Array.from(`${pending.excerpt} … ${end.excerpt}`).slice(0, 20000).join('') };
            menu.open = false;
            if (asHighlight) {
                if (await highlight(passage)) clearRange('Passage surligné.');
            } else if (open({ passage })) clearRange();
        };
        finish.addEventListener('click', () => finishRange(false));
        finishHighlight.addEventListener('click', () => finishRange(true));
        cancel.addEventListener('click', () => clearRange());
        const markActive = () => {
            const active = document.querySelector('#study-panel').dataset.activeNote;
            for (const mark of chapter.querySelectorAll('[data-note-ids]')) {
                if (active && mark.dataset.noteIds.split(',').includes(active)) mark.setAttribute('aria-current', 'true');
                else mark.removeAttribute('aria-current');
            }
        };
        chapter.addEventListener('study:active', markActive);
        const render = () => {
            const anchors = new Map();
            const byVerse = new Map();
            for (const item of annotations) {
                if (item.edition_id !== edition || item.book_identifier !== book
                    || number < Number(item.chapter) || number > Number(item.end_chapter)) continue;
                for (const [verse, parts] of spans) {
                    const firstChapter = number === Number(item.chapter), lastChapter = number === Number(item.end_chapter);
                    if ((firstChapter && verse < Number(item.start_verse)) || (lastChapter && verse > Number(item.end_verse))) continue;
                    const length = parts.reduce((sum, span) => sum + span.textContent.length, 0);
                    const start = firstChapter && verse === Number(item.start_verse) ? Number(item.start_offset) : 0;
                    const end = lastChapter && verse === Number(item.end_verse) ? Number(item.end_offset) : length;
                    if (start >= end || end > length) continue;
                    if (!byVerse.has(verse)) byVerse.set(verse, []);
                    byVerse.get(verse).push({ start, end, item });
                }
            }
            for (const [verse, parts] of spans) {
                const ranges = byVerse.get(verse) ?? [];
                let position = 0;
                for (const span of parts) {
                    const text = span.textContent;
                    const base = position;
                    position += text.length;
                    if (!ranges.length && !span.querySelector('.study-annotation, .study-highlight')) continue;
                    const boundaries = new Set([0, text.length]);
                    for (const r of ranges) for (const value of [r.start, r.end]) {
                        if (base < value && value < position) boundaries.add(value - base);
                    }
                    const points = [...boundaries].sort((a, b) => a - b);
                    const fragment = document.createDocumentFragment();
                    for (let i = 1; i < points.length; i++) {
                        const from = points[i - 1], to = points[i];
                        const active = ranges.filter((r) => r.start < base + to && r.end > base + from);
                        const content = text.slice(from, to);
                        if (!active.length) { fragment.append(content); continue; }
                        const notes = active.filter(({ item }) => item.kind !== 'highlight');
                        const ids = [...new Set(notes.map(({ item }) => item.note_uuid))];
                        const mark = document.createElement(!ids.length ? 'mark' : ids.length === 1 ? 'a' : 'button');
                        if (notes.length !== active.length) mark.classList.add('study-highlight');
                        if (ids.length) {
                            mark.classList.add('study-annotation');
                            if (ids.length === 1) mark.href = `${chapter.dataset.notesUrl}/${ids[0]}`;
                            else { mark.type = 'button'; mark.classList.add('study-annotation-overlap'); }
                            mark.setAttribute('aria-controls', 'study-panel');
                            mark.dataset.noteIds = ids.join(',');
                            mark.title = ids.length === 1 ? `Ouvrir : ${notes[0].item.label}` : `Choisir parmi ${ids.length} annotations`;
                        }
                        mark.textContent = content;
                        fragment.append(mark);
                        for (const { item } of notes) {
                            if (!anchors.has(item)) anchors.set(item, { anchor: mark, verse });
                        }
                    }
                    span.replaceChildren(fragment);
                }
            }
            margin.setPassages(chapter, anchors);
            markActive();
        };
        render();
        chapter.addEventListener('click', (event) => {
            const mark = event.target.closest('[data-note-ids]');
            if (!mark || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (read()) return;
            const ids = mark.dataset.noteIds.split(',');
            if (ids.length === 1) open({ uuid: ids[0], anchor: mark, toggle: true });
            else open({ choices: ids.map((uuid) => ({ uuid, title: annotations.find((a) => a.note_uuid === uuid).label })), anchor: mark, toggle: true });
        });
        chapter.addEventListener('study:saved', ({ detail: note }) => {
            const preview = Array.from(note.body).slice(0, 241).join('');
            annotations = annotations.filter((a) => a.note_uuid !== note.uuid)
                .concat(note.passages.map((p) => ({ ...p, note_uuid: note.uuid, kind: note.kind, title: note.title, label: note.label, preview })));
            if (note.kind === 'topic') {
                const option = [...topics.options].find((o) => o.value === note.uuid);
                if (option) option.textContent = note.label;
                else topics.add(new Option(note.label, note.uuid), 1);
            }
            render();
        });
        chapter.addEventListener('study:removed', ({ detail: uuid }) => {
            annotations = annotations.filter((a) => a.note_uuid !== uuid);
            [...topics.options].find((o) => o.value === uuid)?.remove();
            render();
        });
    };
    document.addEventListener('selectionchange', () => rememberSelection?.());
    document.addEventListener('reader:chapter', init);
    init();
})();
