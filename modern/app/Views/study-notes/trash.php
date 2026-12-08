<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p><a href="<?= esc(site_url('notes'), 'attr') ?>">← Mon carnet</a></p>
<h1>Corbeille</h1>
<p>Les notes et surlignages retirés du texte peuvent être restaurés ici.</p>
<?php $flashMessage = session()->getFlashdata('message') ?>
<?php if (is_string($flashMessage) && $flashMessage !== ''): ?><p role="status"><?= esc($flashMessage) ?></p><?php endif ?>
<?php if ($notes === []): ?>
    <p>La corbeille est vide.</p>
<?php else: ?>
    <ul class="study-index">
    <?php foreach ($notes as $note): ?>
        <li>
            <strong><?= $note['kind'] === 'highlight' ? 'Surlignage · ' : '' ?><?= esc(study_label($note)) ?></strong>
            <span class="study-count"><?= $note['deleted_at'] ? 'Supprimée le ' . esc($note['deleted_at']) : '' ?></span>
            <form method="post" action="<?= esc(site_url('notes/' . $note['note_uuid'] . '/restore'), 'attr') ?>">
                <?= csrf_field() ?>
                <button type="submit">Restaurer</button>
            </form>
        </li>
    <?php endforeach ?>
    </ul>
    <?php if (count($notes) === 100): ?><p>La liste est limitée aux 100 derniers éléments supprimés.</p><?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
