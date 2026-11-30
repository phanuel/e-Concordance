<nav class="section-nav" aria-label="Index du recueil">
    <?php foreach ([
        'index' => 'Paroles', 'index_authors_lyrics' => 'Auteurs des paroles',
        'index_authors_melodies' => 'Auteurs des mélodies',
        'index_melodies' => 'Mélodies', 'index_meters' => 'Mètres',
        'readall' => 'Lecture complète', 'search' => 'Recherche', 'index_csv' => 'Export CSV',
    ] as $path => $text): ?>
        <?php $destination = 'songs/' . $path . '/' . $book['identifier']; ?>
        <a href="<?= esc(site_url($destination), 'attr') ?>"
           <?= uri_string() === $destination || str_starts_with(uri_string(), $destination . '/') ? 'aria-current="page"' : '' ?>><?= esc($text) ?></a>
    <?php endforeach ?>
</nav>
<nav class="collection-nav" aria-label="Changer de recueil">
    <?php foreach (['hymnes-et-cantiques' => 'Hymnes et Cantiques', 'cantiques-pour-les-enfants' => 'Cantiques pour les enfants'] as $identifier => $name): ?>
        <a href="<?= esc(site_url('songs/index/' . $identifier), 'attr') ?>"
           <?= $book['identifier'] === $identifier ? 'aria-current="location"' : '' ?>><?= esc($name) ?></a>
    <?php endforeach ?>
</nav>
