<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p><a href="<?= esc(site_url('notes'), 'attr') ?>">← Mon carnet</a></p>
<h1>Vérifier l’import</h1>
<p>Confirmez l’import dans les 15 minutes. Aucune note n’a encore été modifiée.</p>
<dl class="import-summary">
    <dt>Nouvelles notes</dt><dd><?= (int) $counts['new'] ?></dd>
    <dt>Déjà identiques</dt><dd><?= (int) $counts['identical'] ?></dd>
    <dt>En conflit ou dans la corbeille</dt><dd><?= (int) $counts['conflict'] ?></dd>
    <dt>Références sans texte disponible ici</dt><dd><?= (int) $counts['unavailable'] ?></dd>
</dl>
<?php if ($counts['unavailable'] > 0): ?>
    <p role="status">Les notes seront importées, mais certains repères ne pourront être affichés avant l’import de l’édition biblique correspondante.</p>
<?php endif ?>
<?php if ($preview !== []): ?>
    <h2>Éléments du fichier</h2>
    <ul class="study-index">
    <?php foreach (array_slice($preview, 0, 40) as $note): ?>
        <li>
            <strong><?= esc($note['title']) ?></strong>
            <span class="study-count">
                <?= match ($note['status']) {
                    'new' => 'Nouvelle note',
                    'identical' => 'Déjà présente à l’identique',
                    'trashed' => 'Dans la corbeille : restaurer uniquement en choisissant le remplacement',
                    default => 'Conflit : le carnet contient déjà une version différente',
                } ?>
                <?php if ($note['unavailable_references'] > 0): ?>
                    · <?= (int) $note['unavailable_references'] ?> référence(s) indisponible(s)
                <?php endif ?>
            </span>
        </li>
    <?php endforeach ?>
    </ul>
    <?php if (count($preview) > 40): ?><p>Les <?= count($preview) - 40 ?> autres entrées sont incluses dans le résumé.</p><?php endif ?>
<?php endif ?>
<form method="post" action="<?= esc(site_url('notes/import/confirm'), 'attr') ?>">
    <?= csrf_field() ?>
    <fieldset>
        <legend>Que faire des conflits ?</legend>
        <label><input type="radio" name="conflicts" value="keep" checked> Conserver mes notes actuelles</label>
        <label><input type="radio" name="conflicts" value="replace"> Remplacer les notes en conflit par celles du fichier</label>
    </fieldset>
    <button type="submit">Confirmer l’import</button>
    <a class="button-link" href="<?= esc(site_url('notes'), 'attr') ?>">Annuler</a>
</form>
<?= $this->endSection() ?>
