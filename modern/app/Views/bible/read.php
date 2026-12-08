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
<?php if ($isLoggedIn): ?>
    <section class="study-tools" aria-label="Mes annotations">
        <?php $studyMessage = session()->getFlashdata('message'); $studyError = session()->getFlashdata('error') ?>
        <?php if (is_string($studyMessage) && $studyMessage !== ''): ?><p role="status"><?= esc($studyMessage) ?></p><?php endif ?>
        <?php if (is_string($studyError) && $studyError !== ''): ?><p role="alert"><?= esc($studyError) ?></p><?php endif ?>
        <button type="button" id="annotate-selection">Annoter la sélection</button>
        <button type="button" id="start-extended-selection">Commencer un passage sur plusieurs chapitres</button>
        <button type="button" id="finish-extended-selection" hidden>Terminer la sélection ici</button>
        <button type="button" id="cancel-extended-selection" hidden>Annuler le passage étendu</button>
        <p>Sélectionnez le début, démarrez le passage étendu, puis naviguez vers son chapitre de fin.</p>
        <a href="<?= esc(site_url('notes/new?kind=topic'), 'attr') ?>">Créer un sujet</a>
        <?php if ($topics !== []): ?>
            <form id="link-topic-form" method="post" action="<?= esc(site_url('notes'), 'attr') ?>"
                  data-attach-base="<?= esc(site_url('notes/attach'), 'attr') ?>">
                <?= csrf_field() ?>
                <label for="topic-choice">Relier la sélection à un sujet récent</label>
                <select id="topic-choice" name="note_uuid" required>
                    <option value="">Choisir un sujet</option>
                    <?php foreach ($topics as $topic): ?>
                        <option value="<?= esc($topic['note_uuid'], 'attr') ?>"><?= esc($topic['title']) ?></option>
                    <?php endforeach ?>
                </select>
                <button type="submit">Relier</button>
                <a href="<?= esc(site_url('notes'), 'attr') ?>">Tous les sujets</a>
                <?php foreach ([
                    'edition' => $edition, 'book' => $book['identifier'], 'chapter' => $chapter,
                ] as $key => $value): ?>
                    <input type="hidden" name="<?= esc($key, 'attr') ?>" value="<?= esc((string) $value, 'attr') ?>"
                           <?= $key === 'chapter' ? 'data-passage-field="chapter"' : '' ?>>
                <?php endforeach ?>
                <input type="hidden" name="end_chapter" data-passage-field="end_chapter">
                <?php foreach (['start_verse', 'end_verse', 'start_offset', 'end_offset', 'excerpt'] as $key): ?>
                    <input type="hidden" name="<?= $key ?>" data-passage-field="<?= $key ?>">
                <?php endforeach ?>
            </form>
        <?php endif ?>
        <p id="study-selection-status" role="status" aria-live="polite"></p>
    </section>
    <dialog id="study-note-dialog" aria-labelledby="study-note-heading">
        <form method="post" action="<?= esc(site_url('notes/create'), 'attr') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="edition" value="<?= esc($edition, 'attr') ?>">
            <input type="hidden" name="book" value="<?= esc($book['identifier'], 'attr') ?>">
            <input type="hidden" name="chapter" value="<?= esc((string) $chapter, 'attr') ?>" data-passage-field="chapter">
            <input type="hidden" name="end_chapter" data-passage-field="end_chapter">
            <?php foreach (['start_verse', 'end_verse', 'start_offset', 'end_offset', 'excerpt'] as $key): ?>
                <input type="hidden" name="<?= $key ?>" data-passage-field="<?= $key ?>">
            <?php endforeach ?>
            <h2 id="study-note-heading">Annoter le passage</h2>
            <blockquote id="study-excerpt-preview" class="study-excerpt-preview"></blockquote>
            <p><label>Type
                <select name="kind" id="study-note-kind">
                    <option value="passage">Note de passage</option>
                    <option value="topic">Sujet biblique</option>
                </select>
            </label></p>
            <p><label>Titre
                <input name="title" maxlength="200" required>
            </label></p>
            <p><label>Ma note
                <textarea name="body" rows="6" maxlength="50000"></textarea>
            </label></p>
            <div class="dialog-actions">
                <button type="submit">Enregistrer</button>
                <button type="button" id="close-study-note">Annuler</button>
            </div>
        </form>
    </dialog>
    <dialog id="study-overlap-dialog" aria-labelledby="study-overlap-heading">
        <h2 id="study-overlap-heading">Annotations sur ce passage</h2>
        <ul id="study-overlap-list"></ul>
        <button type="button" id="close-study-overlap">Fermer</button>
    </dialog>
<?php endif ?>
<div class="chapter" data-notes-url="<?= esc(site_url('notes'), 'attr') ?>"
     data-book="<?= esc($book['identifier'], 'attr') ?>" data-edition="<?= esc($edition, 'attr') ?>"
     data-chapter="<?= (int) $chapter ?>">
    <?= $chapterHtml ?>
</div>
<?php if ($isLoggedIn): ?>
    <script type="application/json" id="study-annotations"><?= esc(json_encode($annotations, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), 'raw') ?></script>
    <script src="<?= esc(base_url('js/study-notes.js'), 'attr') ?>" defer></script>
<?php endif ?>
<?= view('layouts/pager', $pager) ?>
<?php if ($targetVerse !== null): ?>
    <script src="<?= esc(base_url('js/bible-reading.js'), 'attr') ?>" defer></script>
<?php endif ?>
<section class="offline-tools" aria-label="Lecture hors ligne">
    <button type="button" id="save-offline-chapter" data-offline-url="<?= esc($offlineUrl, 'attr') ?>" hidden>
        Enregistrer ce chapitre hors ligne
    </button>
    <button type="button" id="clear-offline-chapters" hidden>Effacer mes chapitres hors ligne</button>
    <p>Les chapitres enregistrés sont conservés sur cet appareil sans vos annotations personnelles.</p>
    <p id="offline-status" role="status" aria-live="polite"></p>
</section>
<?= $this->endSection() ?>
