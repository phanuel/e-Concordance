<section id="study-panel" aria-label="Élément du carnet" hidden>
    <div class="panel-top"><strong>Mon carnet</strong>
        <button type="button" id="close-study-note" aria-label="Refermer le volet">Fermer</button>
    </div>
    <p id="panel-status" role="status"></p>
    <h2 id="panel-heading" tabindex="-1"></h2>
    <ul id="study-choices" hidden></ul>
    <div id="study-preview" hidden>
        <p id="study-body"></p>
        <button type="button" id="edit-study-note">Modifier</button>
        <button type="button" class="button-danger" id="trash-study-note">Mettre à la corbeille</button>
    </div>
    <form id="study-editor" action="<?= esc(site_url('notes/create'), 'attr') ?>" method="post" hidden>
        <?= csrf_field() ?>
        <fieldset>
            <label>Type <select name="kind"><option value="passage">Note de passage</option><option value="topic">Sujet biblique</option><option value="highlight" hidden>Surlignage</option></select></label>
            <label>Titre (facultatif) <input type="text" name="title" maxlength="200"></label>
            <label>Ma note <textarea name="body" rows="6" maxlength="50000"></textarea></label>
            <label hidden>Couleur du surlignage <select name="color" disabled><?= view('study-notes/color-options') ?></select></label>
            <p id="highlight-help" hidden>Pour agrandir ou réduire le passage, sélectionnez le nouveau texte dans la Bible puis utilisez la sélection.</p>
            <button type="button" id="add-topic-passage" hidden>Ajouter la sélection à ce sujet</button>
            <div class="dialog-actions">
                <button type="submit">Enregistrer</button>
                <button type="button" id="cancel-note-edit">Annuler</button>
                <button type="button" id="remove-highlight" class="button-danger" hidden>Retirer le surlignage</button>
            </div>
        </fieldset>
    </form>
    <section id="panel-references" hidden>
        <h3>Passages associés</h3>
        <ol class="study-references"></ol>
    </section>
</section>
