<nav aria-label="Index du recueil">
    <?php foreach ([
        'index' => 'Paroles', 'index_authors_lyrics' => 'Auteurs des paroles',
        'index_authors_melodies' => 'Auteurs des mélodies',
        'index_melodies' => 'Mélodies', 'index_meters' => 'Mètres',
        'readall' => 'Lecture complète', 'search' => 'Recherche', 'index_csv' => 'Export CSV',
    ] as $path => $text): ?>
        <a href="<?= esc(site_url('songs/' . $path . '/' . $book['identifier']), 'attr') ?>"><?= esc($text) ?></a>
    <?php endforeach ?>
</nav>
