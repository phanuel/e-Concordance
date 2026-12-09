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
<div id="reader-shell"<?= $notesVisible ? ' class="notes-on"' : '' ?> data-read-base="<?= esc(site_url('bible/read'), 'attr') ?>">
<article id="reader-page" aria-label="Lecture biblique" data-offline-url="<?= esc($offlineUrl, 'attr') ?>"
         data-owner="<?= $isLoggedIn ? (int) session()->get('study_user_id') : '' ?>">
    <div class="reader-toolbar">
        <form id="reader-jump" aria-label="Rejoindre un passage" autocomplete="off" hidden>
            <label><span class="visually-hidden">Livre</span>
                <select name="book">
                <?php foreach ($books as $item): ?>
                    <option value="<?= esc(BibleRepository::url('bible/read/' . $item['identifier'], $edition), 'attr') ?>"
                            data-count="<?= (int) $item['chapters'] ?>" <?= $item['identifier'] === $book['identifier'] ? 'selected' : '' ?>><?= esc($item['name']) ?></option>
                <?php endforeach ?>
                </select>
            </label>
            <label><span class="visually-hidden">Chapitre</span>
                <select name="chapter">
                <?php for ($n = 1; $n <= (int) $book['chapters']; $n++): ?>
                    <option value="<?= $n ?>" <?= $n === $chapter ? 'selected' : '' ?>><?= $n ?></option>
                <?php endfor ?>
                </select>
            </label>
        </form>
        <?php if ($pager['previousUrl'] !== null): ?><a href="<?= esc($pager['previousUrl'], 'attr') ?>" aria-label="Chapitre précédent">←</a><?php endif ?>
        <?php if ($pager['nextUrl'] !== null): ?><a href="<?= esc($pager['nextUrl'], 'attr') ?>" aria-label="Chapitre suivant">→</a><?php endif ?>
        <?php if ($isLoggedIn): ?>
            <button type="button" id="annotate-selection">Annoter</button>
            <div class="highlight-tools" role="group" aria-label="Surlignage">
                <button type="button" id="highlight-selection" title="Surligner la sélection sans écrire de note">Surligner</button>
                <label><span class="visually-hidden">Couleur du nouveau surlignage</span>
                    <select id="highlight-color"><?= view('study-notes/color-options') ?></select>
                </label>
            </div>
        <?php endif ?>
        <details class="reader-options"<?= $isLoggedIn ? '' : ' hidden' ?>>
            <summary><span class="reader-options-desktop">Carnet</span><span class="reader-options-mobile">Options</span></summary>
            <div>
                <?php if ($isLoggedIn): ?>
                    <button type="button" id="new-study-topic">Créer un sujet</button>
                    <label>Sujets récents
                        <select id="reader-topic"><option value="">Ouvrir un sujet…</option>
                        <?php foreach ($topics as $topic): ?>
                            <option value="<?= esc($topic['note_uuid'], 'attr') ?>"><?= esc(study_label($topic)) ?></option>
                        <?php endforeach ?>
                        </select>
                    </label>
                    <button type="button" id="start-extended-selection">Marquer le début d’un passage étendu</button>
                    <button type="button" id="finish-extended-selection" hidden>Terminer la sélection ici</button>
                    <button type="button" id="highlight-extended-selection" hidden>Surligner jusqu’ici</button>
                    <button type="button" id="cancel-extended-selection" hidden>Annuler le passage étendu</button>
                    <a href="<?= esc(site_url('notes'), 'attr') ?>">Index du carnet</a>
                <?php endif ?>
            </div>
        </details>
        <div class="reader-display">
        <?php if ($isLoggedIn): ?>
            <button type="button" id="toggle-notes" role="switch" aria-checked="<?= $notesVisible ? 'true' : 'false' ?>"
                    title="Afficher ou masquer les notes en marge et les passages annotés">Notes</button>
        <?php endif ?>
        <form method="get" action="<?= esc(current_url(), 'attr') ?>" class="edition-picker" aria-label="Version de la Bible" autocomplete="off">
            <?php if (isset($verseSpec)): ?><input type="hidden" name="verses" value="<?= esc($verseSpec, 'attr') ?>"><?php endif ?>
            <?= view('bible/edition-select', ['editions' => $editions, 'edition' => $edition, 'hideLabel' => true]) ?>
            <noscript><button type="submit">Afficher</button></noscript>
        </form>
        </div>
        <p id="reader-status" role="status"></p>
        <?php if ($isLoggedIn): ?><p id="study-selection-status" role="status"></p><?php endif ?>
    </div>
    <div class="reader-column">
    <h1 tabindex="-1"><?= esc($title) ?></h1>
    <?php if ($chapter === 1): ?><p class="chapter-heading"><?= esc($book['complete_name']) ?></p><?php endif ?>
    <?php if ($isLoggedIn): ?>
        <?php foreach (['message' => 'status', 'error' => 'alert'] as $key => $role): ?>
            <?php if (is_string($flash = session()->getFlashdata($key)) && $flash !== ''): ?><p role="<?= $role ?>"><?= esc($flash) ?></p><?php endif ?>
        <?php endforeach ?>
    <?php endif ?>
    <div class="chapter-spread">
        <div class="chapter" data-notes-url="<?= esc(site_url('notes'), 'attr') ?>"
             data-book="<?= esc($book['identifier'], 'attr') ?>" data-book-name="<?= esc($book['name'], 'attr') ?>"
             data-edition="<?= esc($edition, 'attr') ?>" data-chapter="<?= (int) $chapter ?>">
            <?= $chapterHtml ?>
        </div>
        <?php if ($isLoggedIn): ?>
            <aside id="study-margin" aria-label="Mes notes en marge">
                <?= view('study-notes/panel') ?>
            </aside>
        <?php endif ?>
    </div>
    <?php if ($isLoggedIn): ?>
        <script type="application/json" id="study-annotations"><?= json_encode($annotations, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
        <script type="application/json" id="study-citations"><?= json_encode($citations, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <?php endif ?>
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
    <nav class="section-nav" aria-label="Accès à la Bible">
        <a href="<?= esc(BibleRepository::url('bible', $edition), 'attr') ?>">Index des livres</a>
        <a href="<?= esc(BibleRepository::url('bible/search', $edition), 'attr') ?>">Rechercher dans la Bible</a>
    </nav>
    <?= view('bible/credit', ['editionInfo' => $editionInfo]) ?>
    </div>
</article>
</div>
<section class="offline-tools" aria-label="Lecture hors ligne">
    <button type="button" id="save-offline-chapter" data-offline-url="<?= esc($offlineUrl, 'attr') ?>" hidden>
        Enregistrer ce chapitre hors ligne
    </button>
    <button type="button" id="clear-offline-chapters" hidden>Effacer mes chapitres hors ligne</button>
    <p>Les chapitres enregistrés sont conservés sur cet appareil sans vos annotations personnelles.</p>
    <p id="offline-status" role="status" aria-live="polite"></p>
</section>
<script src="<?= esc(base_url('js/bible-reading.js'), 'attr') ?>" defer></script>
<?php if ($isLoggedIn): ?>
    <script type="module" src="<?= esc(base_url('js/study-panel.js'), 'attr') ?>"></script>
    <script type="module" src="<?= esc(base_url('js/study-notes.js'), 'attr') ?>"></script>
<?php endif ?>
<?= $this->endSection() ?>
