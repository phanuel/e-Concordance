<?= $this->extend('layouts/main') ?>
<?php $this->setData(['title' => 'Recueils et éditions']); ?>
<?= $this->section('content') ?>
<h1>Recueils et éditions</h1>
<?php if ($books === []): ?>
    <p>Aucun recueil importé.</p>
<?php else: ?>
    <?php foreach ($books as $book): ?>
        <section>
            <h2><?= esc($book['name']) ?></h2>
            <?php if ($book['edition_label'] !== null): ?><p><?= esc($book['edition_label']) ?></p><?php endif ?>
            <?php if ($book['catalogue_note'] !== null): ?><p><?= esc($book['catalogue_note']) ?></p><?php endif ?>
            <nav class="section-nav" aria-label="<?= esc($book['name'], 'attr') ?>">
                <a href="<?= esc(site_url('songs/index/' . $book['identifier']), 'attr') ?>">Index</a>
                <a href="<?= esc(site_url('songs/readall/' . $book['identifier']), 'attr') ?>">Lecture et références</a>
                <a href="<?= esc(site_url('songs/search/' . $book['identifier']), 'attr') ?>">Recherche</a>
            </nav>
        </section>
    <?php endforeach ?>
<?php endif ?>
<?= $this->endSection() ?>
