<nav class="section-nav" aria-label="Index du recueil">
    <?php foreach ([
        'index' => 'Titres et strophes', 'index_authors_lyrics' => 'Auteurs des paroles',
        'index_authors_melodies' => 'Auteurs des mélodies',
        'index_melodies' => 'Mélodies', 'index_meters' => 'Mètres',
        'readall' => 'Lecture et références', 'search' => 'Recherche', 'index_csv' => 'Export CSV',
    ] as $path => $text): ?>
        <?php $destination = 'songs/' . $path . '/' . $book['identifier']; ?>
        <a href="<?= esc(site_url($destination), 'attr') ?>"
           <?= uri_string() === $destination || str_starts_with(uri_string(), $destination . '/') ? 'aria-current="page"' : '' ?>><?= esc($text) ?></a>
    <?php endforeach ?>
</nav>
<nav class="collection-nav" aria-label="Changer de recueil ou d’édition">
    <?php foreach ((new \App\Models\SongRepository())->books() as $availableBook): ?>
        <a href="<?= esc(site_url('songs/index/' . $availableBook['identifier']), 'attr') ?>"
           <?= $book['identifier'] === $availableBook['identifier'] ? 'aria-current="location"' : '' ?>><?= esc($availableBook['name']) ?></a>
    <?php endforeach ?>
</nav>
<?php if ($book['edition_label'] !== null): ?>
    <p><?= esc($book['edition_label']) ?></p>
<?php endif ?>
<?php if ($book['catalogue_note'] !== null): ?>
    <p class="notice"><?= esc($book['catalogue_note']) ?></p>
<?php endif ?>
<?php if ($book['source_url'] !== null): ?>
    <p><a href="<?= esc($book['source_url'], 'attr') ?>">Catalogue source de cette édition</a></p>
<?php endif ?>
