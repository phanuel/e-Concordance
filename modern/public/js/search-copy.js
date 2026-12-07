'use strict';

document.documentElement.classList.add('can-copy-verses');

document.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy-verse]');
    if (!button) return;
    const result = button.closest('[data-copy-result]');
    const reference = result.querySelector('[data-result-reference]').textContent;
    const edition = result.closest('[data-copy-edition]').dataset.copyEdition;
    const text = `${result.querySelector('p.metadata').textContent}\n— ${reference} (${edition})`;
    const status = result.querySelector('[data-copy-status]');
    const manual = result.querySelector('[data-copy-manual]');
    try {
        if (!navigator.clipboard?.writeText) throw new Error('Clipboard API unavailable');
        await navigator.clipboard.writeText(text);
        manual.hidden = true;
        status.textContent = 'Verset, référence et édition copiés.';
    } catch (error) {
        console.warn('Automatic verse copy unavailable:', error);
        manual.value = text;
        manual.hidden = false;
        manual.focus();
        manual.select();
        status.textContent = 'Copie automatique indisponible. Copiez le texte sélectionné avec Ctrl+C ou le menu de votre appareil.';
    }
});
