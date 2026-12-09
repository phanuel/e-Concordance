<section id="study-panel" aria-label="Élément du carnet" hidden>
    <div class="panel-top"><strong>Mon carnet</strong>
        <button type="button" id="close-study-note" class="icon-button" aria-label="Refermer le volet" title="Refermer le volet"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button>
    </div>
    <p id="panel-status" role="status"></p>
    <h2 id="panel-heading" tabindex="-1"></h2>
    <ul id="study-choices" hidden></ul>
    <div id="study-preview" hidden>
        <p id="study-body"></p>
        <div class="dialog-actions">
            <button type="button" id="edit-study-note" class="icon-button" aria-label="Modifier" title="Modifier"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l4-.8L19 8.2 15.8 5 4.8 16zM14 6.8l3.2 3.2"/></svg></button>
            <button type="button" class="button-danger icon-button" id="trash-study-note" aria-label="Mettre à la corbeille" title="Mettre à la corbeille"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 10v7m4-7v7"/></svg></button>
        </div>
    </div>
    <form id="study-editor" action="<?= esc(site_url('notes/create'), 'attr') ?>" method="post" hidden>
        <?= csrf_field() ?>
        <fieldset>
            <label>Type <select name="kind"><option value="passage">Note de passage</option><option value="topic">Sujet biblique</option><option value="highlight" hidden>Surlignage</option></select></label>
            <label>Titre (facultatif) <input type="text" name="title" maxlength="200"></label>
            <label>Ma note <textarea name="body" rows="6" maxlength="50000"></textarea></label>
            <label hidden>Couleur du surlignage <select name="color" disabled><?= view('study-notes/color-options') ?></select></label>
            <p id="highlight-help" hidden>Pour agrandir ou réduire le passage, sélectionnez le nouveau texte dans la Bible puis utilisez la sélection.</p>
            <div class="dialog-actions">
                <button type="submit" class="icon-button" aria-label="Enregistrer" title="Enregistrer"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h13l3 3v13H4zM7 4v6h9V4M7 20v-7h10v7"/></svg></button>
                <button type="button" id="cancel-note-edit" class="icon-button" aria-label="Annuler" title="Annuler"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button>
                <button type="button" id="add-topic-passage" class="icon-button" aria-label="Ajouter la sélection à ce sujet" title="Ajouter la sélection à ce sujet" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button>
                <button type="button" id="remove-highlight" class="button-danger icon-button" aria-label="Retirer le surlignage" title="Retirer le surlignage" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 10v7m4-7v7"/></svg></button>
            </div>
        </fieldset>
    </form>
    <section id="panel-references" hidden>
        <h3>Passages associés</h3>
        <ol class="study-references"></ol>
    </section>
</section>
