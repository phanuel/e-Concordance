<?= $this->extend('layouts/main') ?>
<?php
$name = $book['name'] === 'Psaumes' ? 'Psaume' : $book['name'];
$title = (int) $book['chapters'] === 1 ? $name : $name . ' ' . $chapter;
$this->setData(['title' => $title]);
?>
<?= $this->section('content') ?>
<h1><?= esc($title) ?></h1>
<a href="<?= esc(site_url('bible'), 'attr') ?>">Index des livres</a>
<a href="<?= esc(site_url('bible/search'), 'attr') ?>">Rechercher dans la Bible</a>
<nav aria-label="Navigation entre les chapitres">
    <?php if ($chapter > 1): ?>
        <a rel="prev" href="<?= esc(site_url('bible/read/' . $book['identifier'] . '/' . ($chapter - 1)), 'attr') ?>">Précédent</a>
    <?php endif ?>
    <?php for ($number = 1; $number <= (int) $book['chapters']; $number++): ?>
        <a href="<?= esc(site_url('bible/read/' . $book['identifier'] . '/' . $number), 'attr') ?>"
           <?= $number === $chapter ? 'aria-current="page"' : '' ?>><?= $number ?></a>
    <?php endfor ?>
    <?php if ($chapter < (int) $book['chapters']): ?>
        <a rel="next" href="<?= esc(site_url('bible/read/' . $book['identifier'] . '/' . ($chapter + 1)), 'attr') ?>">Suivant</a>
    <?php endif ?>
</nav>
<div class="chapter">
    <?php foreach ($verses as $row): ?>
        <?php $number = (int) $row['verse']; ?>
        <?php if ($number === 0): ?>
            <p class="chapter-heading"><?= esc($row['text']) ?></p>
        <?php else: ?>
            <p id="verse<?= $number ?>" class="verse<?= $number === $targetVerse ? ' selected' : '' ?>">
                <a class="verse-number" href="<?= esc(site_url('bible/read/' . $book['identifier'] . '/' . $chapter . '/' . $number), 'attr') ?>"
                   aria-label="Verset <?= $number ?>"><?= $number ?></a>
                <span><?= esc($row['text']) ?></span>
            </p>
        <?php endif ?>
    <?php endforeach ?>
</div>
<?php if ($targetVerse !== null): ?>
    <script src="<?= esc(base_url('js/bible-reading.js'), 'attr') ?>" defer></script>
<?php endif ?>
<?= $this->endSection() ?>
