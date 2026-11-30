<?= $this->extend('layouts/main') ?>
<?php
use App\Models\BibleRepository;
$name = $book['name'] === 'Psaumes' ? 'Psaume' : $book['name'];
$title = (int) $book['chapters'] === 1 ? $name : $name . ' ' . $chapter;
$this->setData(['title' => $title]);
$pager = [
    'pagerLabel' => 'Navigation entre les chapitres',
    'position' => 'Chapitre ' . $chapter . ' sur ' . $book['chapters'],
    'previousUrl' => $chapter > 1 ? BibleRepository::url('bible/read/' . $book['identifier'] . '/' . ($chapter - 1), $edition) : null,
    'nextUrl' => $chapter < (int) $book['chapters'] ? BibleRepository::url('bible/read/' . $book['identifier'] . '/' . ($chapter + 1), $edition) : null,
];
?>
<?= $this->section('content') ?>
<h1><?= esc($title) ?></h1>
<?php if ($chapter === 1): ?>
    <p class="chapter-heading"><?= esc($book['complete_name']) ?></p>
<?php endif ?>
<?= view('bible/edition', compact('edition', 'editions', 'editionInfo')) ?>
<nav class="section-nav" aria-label="Accès à la Bible">
    <a href="<?= esc(BibleRepository::url('bible', $edition), 'attr') ?>">Index des livres</a>
    <a href="<?= esc(BibleRepository::url('bible/search', $edition), 'attr') ?>">Rechercher dans la Bible</a>
</nav>
<?= view('layouts/pager', $pager) ?>
<details class="number-picker">
    <summary>Choisir un chapitre</summary>
    <nav class="number-nav" aria-label="Chapitres">
    <?php for ($number = 1; $number <= (int) $book['chapters']; $number++): ?>
        <a href="<?= esc(BibleRepository::url('bible/read/' . $book['identifier'] . '/' . $number, $edition), 'attr') ?>"
           aria-label="Chapitre <?= $number ?>" <?= $number === $chapter ? 'aria-current="page"' : '' ?>><?= $number ?></a>
    <?php endfor ?>
    </nav>
</details>
<div class="chapter">
    <?= $chapterHtml ?>
</div>
<?= view('layouts/pager', $pager) ?>
<?php if ($targetVerse !== null): ?>
    <script src="<?= esc(base_url('js/bible-reading.js'), 'attr') ?>" defer></script>
<?php endif ?>
<?= $this->endSection() ?>
