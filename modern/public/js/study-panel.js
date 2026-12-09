import { appendPassage, samePassage, studyRequest } from './study-request.js';
import { renderCitations } from './study-citations.js';

(() => {
    const panel = document.querySelector('#study-panel');
    if (!panel) return;
    const shell = panel.closest('#reader-shell');
    const base = shell.querySelector('.chapter').dataset.notesUrl;
    const form = panel.querySelector('#study-editor');
    const fields = form.querySelector('fieldset');
    const heading = panel.querySelector('#panel-heading');
    const preview = panel.querySelector('#study-preview');
    const choices = panel.querySelector('#study-choices');
    const refs = panel.querySelector('#panel-references');
    const status = panel.querySelector('#panel-status');
    const edit = panel.querySelector('#edit-study-note');
    const trash = panel.querySelector('#trash-study-note');
    const addPassage = panel.querySelector('#add-topic-passage');
    const removeHighlight = panel.querySelector('#remove-highlight');
    let note = null, passages = [], opener = null, sequence = 0;
    let dirty = false, saving = false;
    const beforeUnload = (event) => { event.preventDefault(); event.returnValue = ''; };
    const setDirty = (value) => {
        dirty = value;
        if (value) window.addEventListener('beforeunload', beforeUnload);
        else window.removeEventListener('beforeunload', beforeUnload);
    };
    const canSwitch = () => !saving && (!dirty || window.confirm('Abandonner les modifications non enregistrées ?'));
    const markActive = (uuid) => {
        panel.dataset.activeNote = uuid;
        shell.querySelector('.chapter').dispatchEvent(new Event('study:active'));
    };
    const reveal = (anchor, trigger) => {
        opener = trigger ?? anchor ?? (panel.contains(document.activeElement) ? opener : document.activeElement);
        panel.hidden = false;
        shell.classList.add('with-note');
        shell.dispatchEvent(new CustomEvent('study:position', { detail: { anchor } }));
    };
    const close = (restoreFocus = true) => {
        if (!canSwitch()) return false;
        sequence++;
        setDirty(false);
        panel.hidden = true;
        shell.classList.remove('with-note');
        form.hidden = preview.hidden = refs.hidden = choices.hidden = true;
        heading.textContent = status.textContent = '';
        note = null;
        passages = [];
        markActive('');
        if (restoreFocus) requestAnimationFrame(() => (opener?.isConnected ? opener : document.querySelector('#annotate-selection'))?.focus({ preventScroll: true }));
        return true;
    };
    const showRefs = () => {
        const list = refs.querySelector('ol');
        list.replaceChildren();
        for (const p of passages) {
            const item = document.createElement('li');
            const ref = document.createElement(p.reader_url ? 'a' : 'span');
            if (p.reader_url) ref.href = p.reader_url;
            const end = p.chapter === p.end_chapter ? p.end_verse : `${p.end_chapter}:${p.end_verse}`;
            ref.textContent = `${p.book_name} ${p.chapter}:${p.start_verse}` +
                (p.chapter === p.end_chapter && p.start_verse === p.end_verse ? '' : `–${end}`);
            item.append(ref);
            if (p.excerpt) {
                const quote = document.createElement('blockquote');
                quote.textContent = p.excerpt;
                item.append(quote);
            }
            list.append(item);
        }
        refs.hidden = !passages.length;
    };
    const showBody = (item) => renderCitations(panel.querySelector('#study-body'),
        item.body || 'Cette note ne contient pas encore de texte.', item.citations ?? [], shell.querySelector('.chapter').dataset.edition);
    document.addEventListener('reader:chapter', () => { if (note && !preview.hidden) showBody(note); });
    const showNote = (item, editing) => {
        const highlight = item.kind === 'highlight';
        note = item;
        markActive(item.uuid);
        passages = [...item.passages];
        setDirty(false);
        choices.hidden = true;
        fields.disabled = false;
        edit.disabled = trash.disabled = false;
        form.hidden = !editing;
        preview.hidden = editing;
        heading.textContent = highlight ? 'Modifier le surlignage' : item.uuid ? item.label : item.kind === 'topic' ? 'Nouveau sujet' : 'Nouvelle note';
        form.elements.title.value = item.title;
        form.elements.body.value = item.body;
        form.elements.kind.value = item.kind;
        form.elements.kind.closest('label').hidden = Boolean(item.uuid) || !passages.length;
        form.elements.title.closest('label').hidden = form.elements.body.closest('label').hidden = highlight;
        form.elements.color.disabled = form.elements.color.closest('label').hidden = !highlight;
        panel.querySelector('#highlight-help').hidden = removeHighlight.hidden = !highlight;
        if (highlight) form.elements.color.value = item.color;
        addPassage.hidden = !item.uuid || (!highlight && item.kind !== 'topic');
        const passageAction = highlight ? 'Remplacer par la sélection' : 'Ajouter la sélection à ce sujet';
        addPassage.setAttribute('aria-label', passageAction);
        addPassage.title = passageAction;
        showBody(item);
        status.textContent = '';
        showRefs();
        panel.scrollTop = 0;
        (highlight ? form.elements.color : editing ? form.elements.body : heading).focus({ preventScroll: true });
    };
    const open = async ({ uuid, choices: matches, heading: choiceHeading, passage, anchor, trigger, editing = false }) => {
        const id = ++sequence;
        reveal(anchor, trigger);
        if (uuid) {
            note = null;
            setDirty(false);
            markActive(uuid);
            form.hidden = preview.hidden = refs.hidden = choices.hidden = true;
            heading.textContent = '';
            fields.disabled = true;
            edit.disabled = trash.disabled = true;
            status.textContent = 'Chargement de la note…';
            try {
                const { note: item } = await studyRequest(`${base}/${encodeURIComponent(uuid)}`);
                if (id !== sequence) return;
                showNote(item, editing || item.kind === 'highlight');
            } catch (error) {
                if (id === sequence) status.textContent = error.message;
            } finally {
                if (id === sequence) { fields.disabled = false; edit.disabled = trash.disabled = false; }
            }
        } else if (matches) {
            note = null;
            markActive('');
            setDirty(false);
            form.hidden = preview.hidden = refs.hidden = true;
            status.textContent = '';
            heading.textContent = choiceHeading ?? 'Annotations sur ce passage';
            choices.replaceChildren();
            for (const match of matches) {
                const li = document.createElement('li'), button = document.createElement('button');
                button.type = 'button';
                button.textContent = match.title;
                button.addEventListener('click', () => open({ uuid: match.uuid, anchor }));
                li.append(button);
                choices.append(li);
            }
            choices.hidden = false;
            heading.focus({ preventScroll: true });
        } else {
            showNote({ uuid: '', title: '', body: '', kind: passage ? 'passage' : 'topic', passages: passage ? [passage] : [] }, true);
        }
    };
    document.addEventListener('study:open', (event) => {
        const { toggle, uuid, choices: matches, anchor } = event.detail;
        if (toggle && !panel.hidden && ((uuid && panel.dataset.activeNote === uuid)
            || matches?.some((item) => item.uuid === panel.dataset.activeNote) || (!choices.hidden && anchor === opener))) {
            if (!close(false)) event.preventDefault();
            return;
        }
        if (!canSwitch()) { event.preventDefault(); return; }
        open(event.detail);
    });
    document.addEventListener('click', (event) => {
        const target = event.target;
        if (panel.hidden || panel.contains(target) || target.closest('.reader-toolbar-compact .reader-options > summary')
            || target.closest('[data-note-ids], .citation-marker, .study-citation, .margin-note button, #annotate-selection, #new-study-topic, #reader-topic, #finish-extended-selection, #toggle-notes')) return;
        // Selecting a reference or navigating the reader must not abandon an open editor.
        if (!form.hidden && (target.closest('#reader-jump, .edition-picker, .reader-toolbar a, .page-pager, .number-picker, .verse-number')
            || (note?.kind === 'highlight' && target.closest('.reader-options') && !target.closest('.highlight-tools'))
            || (target.closest('.chapter') && !getSelection().isCollapsed))) return;
        if (!close(false)) { event.preventDefault(); event.stopPropagation(); }
    }, true);
    edit.addEventListener('click', () => showNote(note, true));
    const remove = async () => {
        const highlight = note.kind === 'highlight';
        if (saving || !window.confirm(highlight ? 'Retirer ce surlignage du texte ?' : 'Déplacer cette note dans la corbeille ?')) return;
        const data = new FormData();
        saving = fields.disabled = edit.disabled = trash.disabled = true;
        try {
            const result = await studyRequest(`${base}/${note.uuid}/delete`, data);
            if (!result.deleted) throw new Error('Cet élément n’a pas été déplacé.');
            document.querySelector('.chapter').dispatchEvent(new CustomEvent('study:removed', { detail: note.uuid }));
            saving = false;
            setDirty(false);
            close();
            document.querySelector('#study-selection-status').textContent = highlight ? 'Surlignage retiré.' : 'Note déplacée dans la corbeille.';
        } catch (error) { status.textContent = error.message; }
        finally { fields.disabled = saving = edit.disabled = trash.disabled = false; }
    };
    trash.addEventListener('click', remove);
    removeHighlight.addEventListener('click', remove);
    panel.querySelector('#close-study-note').addEventListener('click', () => close());
    panel.querySelector('#cancel-note-edit').addEventListener('click', () => {
        if (!note.uuid || note.kind === 'highlight') close();
        else if (canSwitch()) showNote(note, false);
    });
    form.addEventListener('input', () => { setDirty(true); status.textContent = 'Modifications non enregistrées.'; });
    addPassage.addEventListener('click', () => document.querySelector('.chapter').dispatchEvent(new Event('study:attach')));
    document.addEventListener('study:append', (event) => {
        if (saving || fields.disabled) { event.preventDefault(); return; }
        const p = event.detail;
        if (!p) { status.textContent = 'Sélectionnez d’abord le passage dans le texte biblique.'; return; }
        if (note?.kind === 'highlight') {
            passages = [p];
            setDirty(true);
            showRefs();
            status.textContent = 'Nouvelle sélection prête. Enregistrez pour remplacer le passage surligné.';
            return;
        }
        if (passages.some((old) => samePassage(old, p))) {
            status.textContent = 'Ce passage est déjà lié à ce sujet.'; return;
        }
        passages.push(p);
        setDirty(true);
        showRefs();
        status.textContent = 'Passage ajouté. Enregistrez pour conserver le lien.';
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || fields.disabled) return;
        const data = new FormData(form);
        if (note.uuid) data.set('passages', JSON.stringify(passages));
        else if (passages.length) appendPassage(data, passages[0]);
        fields.disabled = saving = true;
        status.textContent = 'Enregistrement…';
        try {
            const { note: saved } = await studyRequest(note.uuid ? `${base}/${note.uuid}/save` : form.action, data);
            if (saved.kind === 'highlight') {
                setDirty(false);
                saving = false;
                close(false);
            } else showNote(saved, false);
            document.querySelector('.chapter').dispatchEvent(new CustomEvent('study:saved', { detail: saved }));
            if (saved.kind === 'highlight') document.querySelector('#study-selection-status').textContent = 'Surlignage modifié.';
            else status.textContent = 'Enregistré.';
        } catch (error) { status.textContent = error.message; }
        finally { fields.disabled = saving = false; }
    });
    panel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close();
        if ((event.ctrlKey || event.metaKey) && (event.key === 'Enter' || event.key.toLowerCase() === 's') && !form.hidden) {
            event.preventDefault();
            form.requestSubmit();
        }
    });
    const match = /^#study-([0-9a-f-]{36}|new-topic)$/.exec(location.hash);
    if (match) {
        history.replaceState(null, '', location.pathname + location.search);
        open(match[1] === 'new-topic' ? {} : { uuid: match[1], anchor: shell.querySelector('.verse.selected') });
    }
})();
