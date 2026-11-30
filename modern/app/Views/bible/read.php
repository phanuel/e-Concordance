<?= $this->extend('layouts/main') ?>
<?php
$name = $book['name'] === 'Psaumes' ? 'Psaume' : $book['name'];
$title = (int) $book['chapters'] === 1 ? $name : $name . ' ' . $chapter;
$this->setData(['title' => $title]);
$pager = [
    'pagerLabel' => 'Navigation entre les chapitres',
    'position' => 'Chapitre ' . $chapter . ' sur ' . $book['chapters'],
    'previousUrl' => $chapter > 1 ? site_url('bible/read/' . $book['identifier'] . '/' . ($chapter - 1)) : null,
    'nextUrl' => $chapter < (int) $book['chapters'] ? site_url('bible/read/' . $book['identifier'] . '/' . ($chapter + 1)) : null,
];
?>
<?= $this->section('content') ?>
<h1><?= esc($title) ?></h1>
<nav class="section-nav" aria-label="Accès à la Bible">
    <a href="<?= esc(site_url('bible'), 'attr') ?>">Index des livres</a>
    <a href="<?= esc(site_url('bible/search'), 'attr') ?>">Rechercher dans la Bible</a>
</nav>
<?= view('layouts/pager', $pager) ?>
<details class="number-picker">
    <summary>Choisir un chapitre</summary>
    <nav class="number-nav" aria-label="Chapitres">
    <?php for ($number = 1; $number <= (int) $book['chapters']; $number++): ?>
        <a href="<?= esc(site_url('bible/read/' . $book['identifier'] . '/' . $number), 'attr') ?>"
           aria-label="Chapitre <?= $number ?>" <?= $number === $chapter ? 'aria-current="page"' : '' ?>><?= $number ?></a>
    <?php endfor ?>
    </nav>
</details>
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
<?= view('layouts/pager', $pager) ?>
<?php if ($targetVerse !== null): ?>
    <script src="<?= esc(base_url('js/bible-reading.js'), 'attr') ?>" defer></script>
<?php endif ?>
<?= $this->endSection() ?>
