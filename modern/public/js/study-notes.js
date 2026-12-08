(() => {
    const chapter = document.querySelector('.chapter');
    const dialog = document.querySelector('#study-note-dialog');
    const startButton = document.querySelector('#annotate-selection');
    const extendedStartButton = document.querySelector('#start-extended-selection');
    const extendedFinishButton = document.querySelector('#finish-extended-selection');
    const extendedCancelButton = document.querySelector('#cancel-extended-selection');
    const selectionStatus = document.querySelector('#study-selection-status');
    const noteKind = document.querySelector('#study-note-kind');
    const excerptPreview = document.querySelector('#study-excerpt-preview');
    if (!chapter || !dialog || !startButton || !selectionStatus || !noteKind) return;

    const rangeStorageKey = 'study-note-extended-range';
    const chapterNumber = Number(chapter.dataset.chapter);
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
        return {
            chapter: chapterNumber,
            start_verse: startVerse,
            end_verse: endVerse,
            start_offset: startOffset,
            end_offset: endOffset,
            excerpt,
        };
    };

    const setPassageFields = (passage) => {
        document.querySelectorAll('[data-passage-field]').forEach((input) => {
            input.value = passage[input.dataset.passageField] ?? '';
        });
    };

    const clearStoredRange = () => {
        try {
            sessionStorage.removeItem(rangeStorageKey);
            return true;
        } catch {
            return false;
        }
    };

    const displayRangeState = (range) => {
        if (!extendedFinishButton || !extendedCancelButton) return;
        const sameLocation = range
            && range.edition === chapter.dataset.edition
            && range.book === chapter.dataset.book;
        extendedCancelButton.hidden = !range;
        extendedFinishButton.hidden = !sameLocation || chapterNumber < range.chapter;
        if (range && !sameLocation) {
            selectionStatus.textContent = 'Le passage a commencé dans une autre édition ou un autre livre. Revenez-y ou annulez-le.';
        } else if (range) {
            selectionStatus.textContent = `Début enregistré à partir du chapitre ${range.chapter}. Sélectionnez la fin du passage dans un chapitre ultérieur.`;
        }
    };

    const readPendingRange = () => {
        try {
            const raw = sessionStorage.getItem(rangeStorageKey);
            if (raw === null) return null;
            const range = JSON.parse(raw);
            if (typeof range.edition !== 'string' || typeof range.book !== 'string'
                || !Number.isInteger(range.chapter) || !Number.isInteger(range.start_verse)
                || !Number.isInteger(range.start_offset) || typeof range.excerpt !== 'string') {
                clearStoredRange();
                return null;
            }
            return range;
        } catch {
            clearStoredRange();
            return null;
        }
    };

    let extendedRange = readPendingRange();
    let pendingSelection = null;
    let pendingExtendedSelection = null;
    displayRangeState(extendedRange);

    const openNoteDialog = (passage) => {
        setPassageFields(passage);
        selectionStatus.textContent = `Passage sélectionné : ${passage.chapter}:${passage.start_verse}–${passage.end_chapter}:${passage.end_verse}.`;
        excerptPreview.textContent = passage.excerpt;
        dialog.showModal();
        dialog.querySelector('[name="title"]').focus();
    };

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
        openNoteDialog({ ...passage, end_chapter: chapterNumber });
    });

    extendedStartButton?.addEventListener('pointerdown', () => {
        pendingExtendedSelection = readSelection();
    });
    extendedStartButton?.addEventListener('click', () => {
        const selection = readSelection() ?? pendingExtendedSelection;
        pendingExtendedSelection = null;
        if (!selection) {
            selectionStatus.textContent = 'Sélectionnez le début du passage dans ce chapitre.';
            return;
        }
        extendedRange = {
            edition: chapter.dataset.edition,
            book: chapter.dataset.book,
            chapter: chapterNumber,
            start_verse: selection.start_verse,
            start_offset: selection.start_offset,
            excerpt: selection.excerpt,
        };
        try {
            sessionStorage.setItem(rangeStorageKey, JSON.stringify(extendedRange));
        } catch {
            extendedRange = null;
            selectionStatus.textContent = 'Le navigateur ne permet pas de conserver le début du passage. Utilisez une sélection dans un seul chapitre.';
            return;
        }
        displayRangeState(extendedRange);
    });

    extendedFinishButton?.addEventListener('pointerdown', () => {
        pendingExtendedSelection = readSelection();
    });
    extendedFinishButton?.addEventListener('click', () => {
        const range = readPendingRange();
        const selection = readSelection() ?? pendingExtendedSelection;
        pendingExtendedSelection = null;
        if (!range || !selection || range.edition !== chapter.dataset.edition
            || range.book !== chapter.dataset.book || chapterNumber < range.chapter) {
            selectionStatus.textContent = 'Sélectionnez la fin du passage dans le même livre et la même édition.';
            return;
        }
        const passage = {
            chapter: range.chapter,
            end_chapter: chapterNumber,
            start_verse: range.start_verse,
            end_verse: selection.end_verse,
            start_offset: range.start_offset,
            end_offset: selection.end_offset,
            excerpt: Array.from(`${range.excerpt} … ${selection.excerpt}`).slice(0, 20000).join(''),
        };
        if (chapterNumber === range.chapter
            && (passage.end_verse < passage.start_verse
                || (passage.end_verse === passage.start_verse && passage.end_offset <= passage.start_offset))) {
            selectionStatus.textContent = 'La fin doit se trouver après le début du passage.';
            return;
        }
        clearStoredRange();
        extendedRange = null;
        displayRangeState(null);
        openNoteDialog(passage);
    });

    extendedCancelButton?.addEventListener('click', () => {
        clearStoredRange();
        extendedRange = null;
        extendedFinishButton.hidden = true;
        extendedCancelButton.hidden = true;
        selectionStatus.textContent = 'Sélection du passage étendu annulée.';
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
    const currentVerses = [...new Set([...chapter.querySelectorAll('[data-verse]')]
        .map((element) => Number(element.dataset.verse)))].sort((a, b) => a - b);
    const firstChapterVerse = currentVerses[0];
    const lastChapterVerse = currentVerses[currentVerses.length - 1];
    const currentChapter = chapterNumber;
    for (const annotation of annotations) {
        const startChapter = Number(annotation.chapter);
        const endChapter = Number(annotation.end_chapter ?? annotation.chapter);
        if (currentChapter < startChapter || currentChapter > endChapter) continue;
        const first = currentChapter === startChapter ? Number(annotation.start_verse) : firstChapterVerse;
        const last = currentChapter === endChapter ? Number(annotation.end_verse) : lastChapterVerse;
        for (let verse = first; verse <= last; verse++) {
            const spans = verseSpans(verse);
            const length = spans.reduce((sum, span) => sum + span.textContent.length, 0);
            const startsHere = currentChapter === startChapter && verse === Number(annotation.start_verse);
            const endsHere = currentChapter === endChapter && verse === Number(annotation.end_verse);
            const start = startsHere ? Number(annotation.start_offset) : 0;
            const end = endsHere ? Number(annotation.end_offset) : length;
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
