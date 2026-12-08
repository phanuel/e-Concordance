<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$readerUrl = static function (array $note): string {
    foreach ($note['passages'] as $passage) {
        if ($passage['reader_url'] !== null) {
            return $passage['reader_url'] . '#study-' . $note['note_uuid'];
        }
    }
    return site_url('bible/read') . '#study-' . $note['note_uuid'];
};
?>
<h1>Mon carnet d’étude</h1>
<nav class="section-nav" aria-label="Actions du carnet">
    <a href="<?= esc(site_url('notes/new?kind=topic'), 'attr') ?>" data-reader-url="<?= esc(site_url('bible/read') . '#study-new-topic', 'attr') ?>">Créer un sujet</a>
    <a href="<?= esc(site_url('notes/trash'), 'attr') ?>">Corbeille</a>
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
<?php $flashError = session()->getFlashdata('error') ?>
<?php if (is_string($flashError) && $flashError !== ''): ?><p role="alert"><?= esc($flashError) ?></p><?php endif ?>
<form class="study-search" method="get" action="<?= esc(site_url('notes'), 'attr') ?>">
    <label for="notes-query">Rechercher dans mes titres, notes et extraits</label>
    <div><input id="notes-query" type="search" name="q" maxlength="100" value="<?= esc($searchQuery, 'attr') ?>">
        <button type="submit">Rechercher</button>
        <?php if ($searchQuery !== ''): ?><a href="<?= esc(site_url('notes'), 'attr') ?>">Effacer</a><?php endif ?>
    </div>
</form>
<p class="study-count"><?= (int) $total ?> résultat(s)<?= $total > 50 ? ' · page ' . (int) $page . ' sur ' . (int) $pages : '' ?></p>
<section aria-labelledby="topics-heading">
    <h2 id="topics-heading">Index des sujets</h2>
    <?php $topics = array_values(array_filter($notes, static fn (array $note): bool => $note['kind'] === 'topic')); ?>
    <?php if ($topics === []): ?>
        <p><?= $searchQuery === '' ? 'Vos sujets bibliques apparaîtront ici.' : 'Aucun sujet trouvé pour cette recherche.' ?></p>
    <?php else: ?>
        <ul class="study-index">
        <?php foreach ($topics as $note): ?>
            <li><a href="<?= esc(site_url('notes/' . $note['note_uuid']), 'attr') ?>" data-reader-url="<?= esc($readerUrl($note), 'attr') ?>"><?= esc(study_label($note)) ?></a>
                <span class="study-count"><?= count($note['passages']) ?> passage(s)</span></li>
        <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
<section aria-labelledby="passage-notes-heading">
    <h2 id="passage-notes-heading">Notes de passage</h2>
    <?php $passageNotes = array_values(array_filter($notes, static fn (array $note): bool => $note['kind'] === 'passage')); ?>
    <?php if ($passageNotes === []): ?>
        <p><?= $searchQuery === '' ? 'Vos notes liées à un passage apparaîtront ici.' : 'Aucune note de passage trouvée pour cette recherche.' ?></p>
    <?php else: ?>
        <ul class="study-index">
        <?php foreach ($passageNotes as $note): ?>
            <li><a href="<?= esc(site_url('notes/' . $note['note_uuid']), 'attr') ?>" data-reader-url="<?= esc($readerUrl($note), 'attr') ?>"><?= esc(study_label($note)) ?></a>
                <?php if (isset($note['passages'][0])): ?>
                    <?php $passage = $note['passages'][0]; $endChapter = (int) ($passage['end_chapter'] ?? $passage['chapter']) ?>
                    <span class="study-count"><?= esc($note['passages'][0]['book_name'] ?? $note['passages'][0]['book_identifier']) ?>
                        <?= (int) $passage['chapter'] ?>:<?= (int) $passage['start_verse'] ?>–<?= $endChapter === (int) $passage['chapter'] ? '' : $endChapter . ':' ?><?= (int) $passage['end_verse'] ?></span>
                <?php endif ?>
            </li>
        <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
<?php $highlights = array_filter($notes, static fn (array $note): bool => $note['kind'] === 'highlight'); ?>
<?php if ($highlights !== []): ?>
    <section aria-labelledby="highlights-heading">
        <h2 id="highlights-heading">Passages au stabilo</h2>
        <ul class="study-index">
        <?php foreach ($highlights as $entry): ?>
            <?php $p = $entry['passages'][0] ?>
            <li><a href="<?= esc($p['reader_url'] ?? site_url('notes/' . $entry['note_uuid']), 'attr') ?>"><?= esc($p['book_name']) ?>
                <?= (int) $p['chapter'] ?>:<?= (int) $p['start_verse'] ?> · <?= esc(study_label($entry)) ?></a>
                <form class="nav-logout" method="post" action="<?= esc(site_url('notes/' . $entry['note_uuid'] . '/delete'), 'attr') ?>">
                    <?= csrf_field() ?><button type="submit">Retirer le stabilo</button>
                </form>
            </li>
        <?php endforeach ?>
        </ul>
    </section>
<?php endif ?>
<?php if ($pages > 1): ?>
    <nav class="section-nav" aria-label="Pages du carnet">
        <?php if ($page > 1): ?>
            <a href="<?= esc(site_url('notes') . '?' . http_build_query(['q' => $searchQuery, 'page' => $page - 1]), 'attr') ?>">Page précédente</a>
        <?php endif ?>
        <?php if ($page < $pages): ?>
            <a href="<?= esc(site_url('notes') . '?' . http_build_query(['q' => $searchQuery, 'page' => $page + 1]), 'attr') ?>">Page suivante</a>
        <?php endif ?>
    </nav>
<?php endif ?>
<section aria-labelledby="import-heading">
    <h2 id="import-heading">Importer un carnet</h2>
    <p>Un aperçu vous permet de vérifier les ajouts, les doublons, les conflits et les éditions qui ne sont pas disponibles.</p>
    <form method="post" enctype="multipart/form-data" action="<?= esc(site_url('notes/import'), 'attr') ?>">
        <?= csrf_field() ?>
        <label>Fichier JSON (5 Mo maximum)
            <input type="file" name="file" accept="application/json,.json" required>
        </label>
        <button type="submit">Vérifier et importer</button>
    </form>
</section>
<script src="<?= esc(base_url('js/bible-reading.js'), 'attr') ?>" defer></script>
<?= $this->endSection() ?>
