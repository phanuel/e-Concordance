let posting = false;

export async function studyRequest(url, data) {
    const csrf = document.querySelector('#study-editor input[type="hidden"]');
    const token = csrf.value;
    if (data) {
        if (posting) throw new Error('Un enregistrement est en cours. Réessayez dans un instant.');
        data.set(csrf.name, token);
        posting = true;
    }
    try {
        let response;
        try {
            response = await fetch(url, {
                method: data ? 'POST' : 'GET', body: data, credentials: 'same-origin', cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Study-Owner': document.querySelector('#reader-page').dataset.owner,
                    Accept: 'application/json' },
            });
        } catch { throw new Error('Connexion impossible. Vérifiez la connexion puis réessayez.'); }
        if (response.redirected || response.status === 401) throw new Error('Session expirée. Reconnectez-vous dans un autre onglet avant de réessayer.');
        if (response.status === 403) throw new Error('La demande a expiré. Gardez une copie de votre saisie avant de recharger.');
        if (response.status === 409) throw new Error('Le compte connecté a changé. Revenez au compte initial avant de réessayer.');
        if (response.status === 404) throw new Error('Cet élément n’est plus disponible dans votre carnet.');
        if (!response.headers.get('Content-Type')?.includes('application/json')) throw new Error('Le serveur n’a pas pu traiter la demande.');
        const result = await response.json();
        if (result.csrf && (data || csrf.value === token)) csrf.value = result.csrf;
        if (!response.ok) throw new Error(result.errors?.join(' ') || 'La demande a échoué.');
        return result;
    } finally { if (data) posting = false; }
}

export function appendPassage(data, p) {
    data.set('edition', p.edition_id);
    data.set('book', p.book_identifier);
    for (const key of ['chapter', 'end_chapter', 'start_verse', 'end_verse', 'start_offset', 'end_offset', 'excerpt']) data.set(key, p[key]);
}

export function samePassage(a, b) {
    return ['edition_id', 'book_identifier', 'chapter', 'end_chapter', 'start_verse', 'end_verse', 'start_offset', 'end_offset']
        .every((key) => String(a[key]) === String(b[key]));
}
