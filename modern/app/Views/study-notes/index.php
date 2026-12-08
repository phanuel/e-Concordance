<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1>Mon carnet d’étude</h1>
<nav class="section-nav" aria-label="Actions du carnet">
    <a href="<?= esc(site_url('notes/new?kind=topic'), 'attr') ?>">Créer un sujet</a>
    <a href="<?= esc(site_url('notes/export'), 'attr') ?>">Exporter mon carnet (JSON)</a>
    <a href="<?= esc(site_url('notes/export/markdown'), 'attr') ?>">Exporter en Markdown</a>
    <form class="nav-logout" method="post" action="<?= esc(site_url('account/logout'), 'attr') ?>">
        <?= csrf_field() ?><button type="submit">Déconnexion</button>
    </form>
</nav>
<?php $flashMessage = session()->getFlashdata('message') ?>
<?php if (is_string($flashMessage) && $flashMessage !== ''): ?>
    <p role="status"><?= esc($flashMessage) ?></p>
<?php endif ?>
<?php if (isset($errors) && $errors !== []): ?>
    <div role="alert"><ul><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<section aria-labelledby="topics-heading">
    <h2 id="topics-heading">Index des sujets</h2>
    <?php $topics = array_values(array_filter($notes, static fn (array $note): bool => $note['kind'] === 'topic')); ?>
    <?php if ($topics === []): ?>
        <p>Vos sujets bibliques apparaîtront ici.</p>
    <?php else: ?>
        <ul class="study-index">
        <?php foreach ($topics as $note): ?>
            <li><a href="<?= esc(site_url('notes/' . $note['note_uuid']), 'attr') ?>"><?= esc($note['title']) ?></a>
                <span class="study-count"><?= count($note['passages']) ?> passage(s)</span></li>
        <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
<section aria-labelledby="passage-notes-heading">
    <h2 id="passage-notes-heading">Notes de passage</h2>
    <?php $passageNotes = array_values(array_filter($notes, static fn (array $note): bool => $note['kind'] === 'passage')); ?>
    <?php if ($passageNotes === []): ?>
        <p>Vos notes liées à un passage apparaîtront ici.</p>
    <?php else: ?>
        <ul class="study-index">
        <?php foreach ($passageNotes as $note): ?>
            <li><a href="<?= esc(site_url('notes/' . $note['note_uuid']), 'attr') ?>"><?= esc($note['title']) ?></a>
                <?php if (isset($note['passages'][0])): ?>
                    <span class="study-count"><?= esc($note['passages'][0]['book_name'] ?? $note['passages'][0]['book_identifier']) ?>
                        <?= (int) $note['passages'][0]['chapter'] ?>:<?= (int) $note['passages'][0]['start_verse'] ?>–<?= (int) $note['passages'][0]['end_verse'] ?></span>
                <?php endif ?>
            </li>
        <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
<section aria-labelledby="import-heading">
    <h2 id="import-heading">Importer un carnet</h2>
    <p>Les notes déjà présentes portant le même identifiant sont ignorées ; le même fichier peut être importé plusieurs fois sans créer de doublons.</p>
    <form method="post" enctype="multipart/form-data" action="<?= esc(site_url('notes/import'), 'attr') ?>">
        <?= csrf_field() ?>
        <label>Fichier JSON (5 Mo maximum)
            <input type="file" name="file" accept="application/json,.json" required>
        </label>
        <button type="submit">Vérifier et importer</button>
    </form>
</section>
<?= $this->endSection() ?>
