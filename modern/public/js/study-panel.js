(() => {
    const panel = document.querySelector('#study-panel');
    if (!panel) return;
    const shell = panel.closest('#reader-shell');
    const base = shell.querySelector('.chapter').dataset.notesUrl;
    const form = panel.querySelector('#study-editor');
    const fields = form.querySelector('fieldset');
    const csrf = form.querySelector('input[type="hidden"]');
    const heading = panel.querySelector('#panel-heading');
    const preview = panel.querySelector('#study-preview');
    const choices = panel.querySelector('#study-choices');
    const refs = panel.querySelector('#panel-references');
    const status = panel.querySelector('#panel-status');
    const edit = panel.querySelector('#edit-study-note');
    const trash = panel.querySelector('#trash-study-note');
    const addPassage = panel.querySelector('#add-topic-passage');
    let note = null, passages = [], opener = null, sequence = 0;
    let dirty = false, saving = false;
    const beforeUnload = (event) => { event.preventDefault(); event.returnValue = ''; };
    const setDirty = (value) => {
        dirty = value;
        if (value) window.addEventListener('beforeunload', beforeUnload);
        else window.removeEventListener('beforeunload', beforeUnload);
    };
    const canSwitch = () => !saving && (!dirty || window.confirm('Abandonner les modifications non enregistrées de cette note ?'));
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
    const close = () => {
        if (!canSwitch()) return;
        sequence++;
        setDirty(false);
        panel.hidden = true;
        shell.classList.remove('with-note');
        form.hidden = preview.hidden = refs.hidden = choices.hidden = true;
        heading.textContent = status.textContent = '';
        note = null;
        passages = [];
        markActive('');
        requestAnimationFrame(() => (opener?.isConnected ? opener : document.querySelector('#annotate-selection'))?.focus({ preventScroll: true }));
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
    const showNote = (item, editing) => {
        note = item;
        markActive(item.uuid);
        passages = [...item.passages];
        setDirty(false);
        choices.hidden = true;
        fields.disabled = false;
        edit.disabled = trash.disabled = false;
        form.hidden = !editing;
        preview.hidden = editing;
        heading.textContent = item.uuid ? item.title : item.kind === 'topic' ? 'Nouveau sujet' : 'Nouvelle note';
        form.elements.title.value = item.title;
        form.elements.body.value = item.body;
        form.elements.kind.value = item.kind;
        form.elements.kind.closest('label').hidden = Boolean(item.uuid) || !passages.length;
        addPassage.hidden = !item.uuid || item.kind !== 'topic';
        panel.querySelector('#study-body').textContent = item.body || 'Cette note ne contient pas encore de texte.';
        status.textContent = '';
        showRefs();
        panel.scrollTop = 0;
        (editing ? (item.uuid ? form.elements.body : form.elements.title) : heading).focus({ preventScroll: true });
    };
    const request = async (url, options = {}) => {
        let response;
        try {
            response = await fetch(url, { ...options, credentials: 'same-origin', cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Study-Owner': shell.querySelector('#reader-page').dataset.owner,
                    Accept: 'application/json' } });
        } catch { throw new Error('Connexion impossible. Votre saisie reste dans le volet.'); }
        if (response.redirected || response.status === 401) throw new Error('Session expirée. Reconnectez-vous dans un autre onglet avant de réessayer.');
        if (response.status === 403) throw new Error('La demande a expiré. Gardez une copie de votre saisie avant de recharger.');
        if (response.status === 409) throw new Error('Le compte connecté a changé. Revenez au compte initial avant de réessayer.');
        if (response.status === 404) throw new Error('Cette note n’est plus disponible dans votre carnet.');
        if (!response.headers.get('Content-Type')?.includes('application/json')) throw new Error('Le serveur n’a pas pu traiter la demande.');
        const result = await response.json();
        if (result.csrf) csrf.value = result.csrf;
        if (!response.ok) throw new Error(result.errors?.join(' ') || 'La demande a échoué.');
        return result;
    };
    const open = async ({ uuid, choices: matches, passage, anchor, trigger, editing = false }) => {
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
                const { note: item } = await request(`${base}/${encodeURIComponent(uuid)}`);
                if (id === sequence) showNote(item, editing);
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
            heading.textContent = 'Annotations sur ce passage';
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
        if (!canSwitch()) { event.preventDefault(); return; }
        open(event.detail);
    });
    edit.addEventListener('click', () => showNote(note, true));
    trash.addEventListener('click', async () => {
        if (saving || !window.confirm('Déplacer cette note dans la corbeille ?')) return;
        const data = new FormData();
        data.set(csrf.name, csrf.value);
        saving = edit.disabled = trash.disabled = true;
        try {
            const result = await request(`${base}/${note.uuid}/delete`, { method: 'POST', body: data });
            if (!result.deleted) throw new Error('La note n’a pas été déplacée.');
            document.querySelector('.chapter').dispatchEvent(new CustomEvent('study:removed', { detail: note.uuid }));
            saving = false;
            close();
            document.querySelector('#study-selection-status').textContent = 'Note déplacée dans la corbeille.';
        } catch (error) { status.textContent = error.message; }
        finally { saving = edit.disabled = trash.disabled = false; }
    });
    panel.querySelector('#close-study-note').addEventListener('click', close);
    panel.querySelector('#cancel-note-edit').addEventListener('click', () => {
        if (!note.uuid) close();
        else if (canSwitch()) showNote(note, false);
    });
    form.addEventListener('input', () => { setDirty(true); status.textContent = 'Modifications non enregistrées.'; });
    addPassage.addEventListener('click', () => document.querySelector('.chapter').dispatchEvent(new Event('study:attach')));
    document.addEventListener('study:append', ({ detail: p }) => {
        if (!p) { status.textContent = 'Sélectionnez le passage dans le texte, puis cliquez sur Ajouter.'; return; }
        const keys = ['edition_id', 'book_identifier', 'chapter', 'end_chapter', 'start_verse', 'end_verse', 'start_offset', 'end_offset'];
        if (passages.some((old) => keys.every((key) => old[key] === p[key]))) {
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
        else if (passages.length) {
            const p = passages[0];
            data.set('edition', p.edition_id);
            data.set('book', p.book_identifier);
            for (const key of ['chapter', 'end_chapter', 'start_verse', 'end_verse', 'start_offset', 'end_offset', 'excerpt']) data.set(key, p[key]);
        }
        fields.disabled = saving = true;
        status.textContent = 'Enregistrement…';
        try {
            const { note: saved } = await request(note.uuid ? `${base}/${note.uuid}/save` : form.action, { method: 'POST', body: data });
            showNote(saved, false);
            document.querySelector('.chapter').dispatchEvent(new CustomEvent('study:saved', { detail: saved }));
            status.textContent = 'Enregistré.';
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
