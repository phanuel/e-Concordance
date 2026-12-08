(() => {
    const chapter = document.querySelector('.chapter');
    const dialog = document.querySelector('#study-note-dialog');
    const startButton = document.querySelector('#annotate-selection');
    const selectionStatus = document.querySelector('#study-selection-status');
    const noteKind = document.querySelector('#study-note-kind');
    const excerptPreview = document.querySelector('#study-excerpt-preview');
    if (!chapter || !dialog || !startButton || !selectionStatus || !noteKind) return;

    const verseSpans = (verse) => [...chapter.querySelectorAll('[data-verse]')]
        .filter((element) => Number(element.dataset.verse) === verse);

    const verseOffset = (verse, node, offset) => {
        let total = 0;
        for (const span of verseSpans(verse)) {
            if (span.contains(node)) {
                const range = document.createRange();
                range.selectNodeContents(span);
                range.setEnd(node, offset);
                return total + range.toString().length;
            }
            total += span.textContent.length;
        }
        return null;
    };

    const readSelection = () => {
        const selection = window.getSelection();
        if (!selection || selection.rangeCount === 0 || selection.isCollapsed) return null;
        const range = selection.getRangeAt(0);
        const startSpan = range.startContainer.parentElement?.closest('[data-verse]');
        const endSpan = range.endContainer.parentElement?.closest('[data-verse]');
        if (!startSpan || !endSpan || !chapter.contains(startSpan) || !chapter.contains(endSpan)) return null;
        const startVerse = Number(startSpan.dataset.verse);
        const endVerse = Number(endSpan.dataset.verse);
        const startOffset = verseOffset(startVerse, range.startContainer, range.startOffset);
        const endOffset = verseOffset(endVerse, range.endContainer, range.endOffset);
        const excerpt = selection.toString().trim();
        if (startOffset === null || endOffset === null || excerpt === '' || excerpt.length > 20000) return null;
        return { start_verse: startVerse, end_verse: endVerse, start_offset: startOffset, end_offset: endOffset, excerpt };
    };

    const setPassageFields = (passage) => {
        document.querySelectorAll('[data-passage-field]').forEach((input) => {
            input.value = passage[input.dataset.passageField] ?? '';
        });
    };

    let pendingSelection = null;
    startButton.addEventListener('pointerdown', () => {
        pendingSelection = readSelection();
    });
    startButton.addEventListener('click', () => {
        const passage = readSelection() ?? pendingSelection;
        pendingSelection = null;
        if (!passage) {
            selectionStatus.textContent = 'Sélectionnez un passage dans ce chapitre, puis réessayez.';
            return;
        }
        setPassageFields(passage);
        selectionStatus.textContent = `Passage sélectionné : versets ${passage.start_verse} à ${passage.end_verse}.`;
        excerptPreview.textContent = passage.excerpt;
        dialog.showModal();
        dialog.querySelector('[name="title"]').focus();
    });

    document.querySelector('#close-study-note')?.addEventListener('click', () => dialog.close());
    noteKind.addEventListener('change', () => {
        document.querySelector('#study-note-heading').textContent =
            noteKind.value === 'topic' ? 'Créer un sujet à partir de ce passage' : 'Annoter le passage';
    });

    const topicForm = document.querySelector('#link-topic-form');
    topicForm?.querySelector('button[type="submit"]')?.addEventListener('pointerdown', () => {
        pendingSelection = readSelection();
    });
    topicForm?.addEventListener('submit', (event) => {
        const passage = readSelection() ?? pendingSelection;
        pendingSelection = null;
        const uuid = topicForm.querySelector('[name="note_uuid"]').value;
        if (!passage || !uuid) {
            event.preventDefault();
            selectionStatus.textContent = passage
                ? 'Choisissez un sujet avant de le relier.'
                : 'Sélectionnez un passage dans ce chapitre avant de le relier.';
            return;
        }
        setPassageFields(passage);
        topicForm.action = `${topicForm.dataset.attachBase}/${encodeURIComponent(uuid)}`;
    });

    const dataElement = document.querySelector('#study-annotations');
    if (!dataElement) return;
    const annotations = JSON.parse(dataElement.textContent);
    const overlapDialog = document.querySelector('#study-overlap-dialog');
    const overlapList = document.querySelector('#study-overlap-list');
    const annotationById = new Map(annotations.map((item) => [item.note_uuid, item]));
    chapter.addEventListener('click', (event) => {
        const overlap = event.target.closest('[data-note-ids]');
        if (!overlap || !overlapDialog || !overlapList) return;
        event.preventDefault();
        overlapList.replaceChildren();
        overlap.dataset.noteIds.split(',').forEach((uuid) => {
            const annotation = annotationById.get(uuid);
            if (!annotation) return;
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = `${chapter.dataset.notesUrl}/${uuid}`;
            link.textContent = annotation.title;
            item.append(link);
            overlapList.append(item);
        });
        overlapDialog.showModal();
    });
    document.querySelector('#close-study-overlap')?.addEventListener('click', () => overlapDialog?.close());
    const byVerse = new Map();
    for (const annotation of annotations) {
        const first = Number(annotation.start_verse);
        const last = Number(annotation.end_verse);
        for (let verse = first; verse <= last; verse++) {
            const spans = verseSpans(verse);
            const length = spans.reduce((sum, span) => sum + span.textContent.length, 0);
            const start = verse === first ? Number(annotation.start_offset) : 0;
            const end = verse === last ? Number(annotation.end_offset) : length;
            if (start >= end || end > length) continue;
            const ranges = byVerse.get(verse) ?? [];
            ranges.push({ start, end, uuid: annotation.note_uuid, title: annotation.title });
            byVerse.set(verse, ranges);
        }
    }

    for (const [verse, ranges] of byVerse) {
        let position = 0;
        for (const span of verseSpans(verse)) {
            const text = span.textContent;
            const spanStart = position;
            const spanEnd = position + text.length;
            position = spanEnd;
            const boundaries = new Set([0, text.length]);
            for (const item of ranges) {
                if (item.start > spanStart && item.start < spanEnd) boundaries.add(item.start - spanStart);
                if (item.end > spanStart && item.end < spanEnd) boundaries.add(item.end - spanStart);
            }
            const points = [...boundaries].sort((a, b) => a - b);
            const fragment = document.createDocumentFragment();
            for (let index = 0; index < points.length - 1; index++) {
                const from = points[index];
                const to = points[index + 1];
                const active = ranges.filter((item) => item.start < spanStart + to && item.end > spanStart + from);
                const content = text.slice(from, to);
                if (active.length === 0) {
                    fragment.append(document.createTextNode(content));
                } else if (active.length === 1) {
                    const link = document.createElement('a');
                    link.className = 'study-annotation';
                    link.href = `${chapter.dataset.notesUrl}/${active[0].uuid}`;
                    link.title = `Ouvrir : ${active[0].title}`;
                    link.textContent = content;
                    fragment.append(link);
                } else {
                    const noteIds = [...new Set(active.map((item) => item.uuid))];
                    if (noteIds.length === 1) {
                        const link = document.createElement('a');
                        link.className = 'study-annotation';
                        link.href = `${chapter.dataset.notesUrl}/${noteIds[0]}`;
                        link.title = `Ouvrir : ${active[0].title}`;
                        link.textContent = content;
                        fragment.append(link);
                        continue;
                    }
                    const link = document.createElement('button');
                    link.className = 'study-annotation study-annotation-overlap';
                    link.type = 'button';
                    link.dataset.noteIds = noteIds.join(',');
                    link.title = `Choisir parmi ${noteIds.length} annotations`;
                    link.textContent = content;
                    fragment.append(link);
                }
            }
            span.replaceChildren(fragment);
        }
    }
})();
