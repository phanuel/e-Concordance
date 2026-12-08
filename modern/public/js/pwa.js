(() => {
    if (!('serviceWorker' in navigator)) return;

    const script = document.currentScript;
    if (!script) return;
    const workerUrl = new URL('../service-worker.js', script.src);
    const chapterButton = document.querySelector('#save-offline-chapter');
    const clearButton = document.querySelector('#clear-offline-chapters');
    const status = document.querySelector('#offline-status');
    let chapterUrl = null;
    let serviceWorker = null;

    const send = (message) => {
        if (!serviceWorker) return false;
        serviceWorker.postMessage(message);
        return true;
    };
    const checkChapter = () => {
        chapterUrl = new URL(chapterButton.dataset.offlineUrl, window.location.origin).href;
        chapterButton.textContent = 'Enregistrer ce chapitre hors ligne';
        chapterButton.disabled = false;
        status.textContent = '';
        send({ type: 'CHECK_BIBLE_CHAPTER', url: chapterUrl });
    };

    navigator.serviceWorker.register(workerUrl.href)
        .then(async (registration) => {
            await navigator.serviceWorker.ready;
            serviceWorker = registration.active || navigator.serviceWorker.controller;
            if (!serviceWorker) return;

            if (chapterButton && status) {
                chapterButton.hidden = false;
                checkChapter();
                document.addEventListener('reader:chapter', checkChapter);
                chapterButton.addEventListener('click', () => {
                    if (!status || !chapterUrl) return;
                    chapterButton.disabled = true;
                    status.textContent = 'Enregistrement du chapitre pour la lecture hors ligne…';
                    send({ type: 'SAVE_BIBLE_CHAPTER', url: chapterUrl });
                });
            }

            if (clearButton) {
                clearButton.hidden = false;
                clearButton.addEventListener('click', () => {
                    if (!window.confirm('Effacer tous les chapitres enregistrés pour la lecture hors ligne sur cet appareil ?')) return;
                    if (status) status.textContent = 'Suppression des chapitres hors ligne…';
                    clearButton.disabled = true;
                    send({ type: 'CLEAR_BIBLE_CHAPTERS' });
                });
            }
        })
        .catch(() => {
            if (status) status.textContent = 'La lecture hors ligne n’est pas disponible dans ce navigateur ou sur cette connexion.';
        });

    navigator.serviceWorker.addEventListener('message', (event) => {
        const result = event.data;
        if (!result || result.type !== 'OFFLINE_RESULT') return;

        if (result.action === 'check' && result.url === chapterUrl && result.available) {
            chapterButton.textContent = 'Chapitre disponible hors ligne';
            chapterButton.disabled = true;
            status.textContent = 'Copie hors ligne sans annotations privées.';
        } else if (result.action === 'save' && result.url === chapterUrl) {
            chapterButton.disabled = false;
            status.textContent = result.ok
                ? 'Chapitre enregistré sur cet appareil, sans annotations privées.'
                : result.message;
        } else if (result.action === 'clear') {
            if (clearButton) clearButton.disabled = false;
            if (chapterButton) {
                chapterButton.disabled = false;
                chapterButton.textContent = 'Enregistrer ce chapitre hors ligne';
            }
            if (status) status.textContent = 'Les chapitres hors ligne ont été supprimés de cet appareil.';
        }
    });
})();
