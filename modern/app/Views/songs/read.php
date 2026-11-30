<?= $this->extend('layouts/main') ?>
<?php
$title = $book['name'];
if (! $all) {
    $title = $song['title'] ?? $title;
    foreach ($groups[$songNumber] as $row) {
        if ((int) $row['verse'] !== 0) {
            $title = preg_split('/\r\n|\r|\n/', $row['text'])[0] . ' ...';
            break;
        }
    }
}
$this->setData(['title' => $title]);
$pager = [
    'pagerLabel' => 'Navigation entre les cantiques',
    'position' => 'Cantique ' . $songNumber,
    'previousUrl' => $previous !== null ? site_url('songs/read/' . $book['identifier'] . '/' . $previous) : null,
    'nextUrl' => $next !== null ? site_url('songs/read/' . $book['identifier'] . '/' . $next) : null,
];
?>
<?= $this->section('content') ?>
<h1><?= esc($book['name']) ?><?= $all ? '' : ' - n°' . $songNumber ?></h1>
<?= $this->include('songs/indexes-menu') ?>
<?php if (! $all): ?>
    <?= view('layouts/pager', $pager) ?>
<?php endif ?>
<details class="number-picker">
    <summary>Choisir un cantique</summary>
    <nav class="number-nav" aria-label="Numéros des cantiques">
    <?php foreach ($numbers as $number): ?>
        <a href="<?= esc($all ? '#song' . $number : site_url('songs/read/' . $book['identifier'] . '/' . $number), 'attr') ?>"
           aria-label="Cantique <?= $number ?>" <?= $number === $songNumber ? 'aria-current="page"' : '' ?>><?= $number ?></a>
    <?php endforeach ?>
    </nav>
</details>
<?php foreach ($groups as $number => $rows): ?>
    <?php $detail = $details[$number]; ?>
    <section id="song<?= $number ?>" class="<?= $all && $number === $songNumber && $targetVerse === null ? 'selected' : '' ?>">
        <?php if ($all): ?>
            <h2>Cantique <?= $number ?></h2>
            <a href="<?= esc(site_url('songs/read/' . $book['identifier'] . '/' . $number), 'attr') ?>">Détails</a>
        <?php endif ?>
        <?php if ($detail['lyrics_status'] === 'reference'): ?>
            <?= view('songs/reference', ['detail' => $detail]) ?>
        <?php endif ?>
        <?php foreach ($rows as $row): ?>
            <?php
            $verseNumber = (int) $row['verse'];
            $anchor = $all ? 'song' . $number . '-verse' . $verseNumber : 'verse' . $verseNumber;
            $label = $verseNumber === 0 ? 'refrain' : (string) $verseNumber;
            ?>
            <p id="<?= esc($anchor, 'attr') ?>" class="verse<?= $number === $songNumber && $verseNumber === $targetVerse ? ' selected' : '' ?>">
                <a class="verse-number" href="<?= esc(site_url('songs/read/' . $book['identifier'] . '/' . $number . '/' . $verseNumber), 'attr') ?>"><?= esc($label) ?> :</a>
                <span><?= esc($row['text']) ?></span>
            </p>
        <?php endforeach ?>
        <?php if ($detail['lyrics_status'] !== 'reference' && $detail['lyrics_licence'] !== null): ?>
            <p><?= esc($detail['lyrics_credit']) ?> — <?= esc($detail['lyrics_licence']) ?>
                · <a href="<?= esc($detail['rights_evidence_url'], 'attr') ?>">Droits des paroles</a></p>
        <?php endif ?>
        <?= view('songs/resources', ['detail' => $detail]) ?>
        <?php if (! $all): ?>
            <?= view('layouts/pager', $pager) ?>
        <?php endif ?>
    </section>
<?php endforeach ?>
<?php if ($song !== null): ?>
    <aside>
        <h2>Détails</h2>
        <?php foreach (['lyrics_author' => 'Paroles', 'lyrics_author2' => 'Autres paroles', 'melody_author' => 'Musique'] as $prefix => $label): ?>
            <?php if ($song[$prefix . '_id'] !== null): ?>
                <p><?= esc($label) ?> :
                    <?= esc(trim(($song[$prefix . '_first_name'] ?? '') . ' ' . ($song[$prefix . '_last_name'] ?? ''))) ?>
                    <?php if ($song[$prefix . '_birth_year'] !== null || $song[$prefix . '_death_year'] !== null): ?>
                        (<?= esc($song[$prefix . '_birth_year'] ?? '?') ?> - <?= esc($song[$prefix . '_death_year'] ?? '?') ?>)
                    <?php endif ?>
                </p>
            <?php endif ?>
        <?php endforeach ?>
        <?php foreach (['meter' => 'Mètre', 'song_melody_name1' => 'Mélodie', 'song_melody_name2' => 'Autre nom de la mélodie', 'remarks' => 'Remarques', 'melody_remarks' => 'Remarques musicales'] as $field => $label): ?>
            <?php if ($song[$field] !== null && $song[$field] !== ''): ?>
                <p class="metadata"><?= esc($label) ?> : <?= esc($song[$field]) ?></p>
            <?php endif ?>
        <?php endforeach ?>
        <?php if ($song['pdf_file'] !== null && $song['pdf_file'] !== ''): ?>
            <?php if ($partitionAvailable): ?>
                <p><a href="<?= esc(base_url('pdf/' . $song['pdf_file']), 'attr') ?>">Partition (PDF)</a></p>
                <?php if ($song['score_licence'] !== null): ?>
                    <p><?= esc($song['score_credit']) ?> — <?= esc($song['score_licence']) ?>
                        · <a href="<?= esc($song['score_evidence_url'], 'attr') ?>">Droits de la partition</a></p>
                <?php endif ?>
            <?php else: ?>
                <p>Partition : fichier à transférer avant la mise en ligne.</p>
            <?php endif ?>
        <?php endif ?>
        <?php foreach (['lyrics_author_id' => 'index_authors_lyrics', 'lyrics_author2_id' => 'index_authors_lyrics', 'melody_author_id' => 'index_authors_melodies'] as $field => $path): ?>
            <?php if ($song[$field] !== null): ?>
                <a href="<?= esc(site_url('songs/' . $path . '/' . $book['identifier'] . '/' . (int) $song[$field]), 'attr') ?>">Index de cet auteur</a>
            <?php endif ?>
        <?php endforeach ?>
        <?php if ($song['song_meter_id'] !== null && (int) $song['song_meter_id'] > 0): ?>
            <a href="<?= esc(site_url('songs/index_meters/' . $book['identifier'] . '/' . (int) $song['song_meter_digits'] . '/' . (int) $song['song_meter_id']), 'attr') ?>">Index de ce mètre</a>
        <?php endif ?>
        <?php if ($song['song_melody_id'] !== null && $melodyLetter !== null): ?>
            <a href="<?= esc(site_url('songs/index_melodies/' . $book['identifier'] . '/' . $melodyLetter . '/' . (int) $song['song_melody_id']), 'attr') ?>">Index de cette mélodie</a>
        <?php endif ?>
    </aside>
<?php endif ?>
<?php if ($songNumber !== null && ($all || $targetVerse !== null)): ?>
    <script src="<?= esc(base_url('js/song-reading.js'), 'attr') ?>" defer></script>
<?php endif ?>
<?= $this->endSection() ?>
