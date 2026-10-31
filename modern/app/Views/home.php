<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>e-Concordance — Préproduction</title>
</head>
<body>
    <main>
        <h1>e-Concordance</h1>
        <p>Cette version de préproduction prépare la migration vers CodeIgniter 4.</p>
        <h2>Lecture disponible</h2>
        <p><a href="<?= esc(site_url('bible'), 'attr') ?>">Index et lecture de la Bible</a>
            (nécessite une base de préproduction contenant les textes).</p>
        <h2>Informations</h2>
        <p><a href="<?= esc(site_url('index/news'), 'attr') ?>">Nouveautés</a>
            <a href="<?= esc(site_url('index/contact'), 'attr') ?>">Contact</a></p>
        <h2>Recherche disponible</h2>
        <ul>
            <li><a href="<?= esc(site_url('bible/search'), 'attr') ?>">Bible</a></li>
            <li><a href="<?= esc(site_url('songs/search/hymnes-et-cantiques'), 'attr') ?>">Hymnes et Cantiques</a></li>
            <li><a href="<?= esc(site_url('songs/search/cantiques-pour-les-enfants'), 'attr') ?>">Cantiques pour les enfants</a></li>
        </ul>
        <h2>Recueils : lecture disponible</h2>
        <ul>
            <li><a href="<?= esc(site_url('songs/readall/hymnes-et-cantiques'), 'attr') ?>">Hymnes et Cantiques</a></li>
            <li><a href="<?= esc(site_url('songs/readall/cantiques-pour-les-enfants'), 'attr') ?>">Cantiques pour les enfants</a></li>
            <li><a href="<?= esc(site_url('songs/index/hymnes-et-cantiques'), 'attr') ?>">Index Hymnes et Cantiques</a></li>
            <li><a href="<?= esc(site_url('songs/index/cantiques-pour-les-enfants'), 'attr') ?>">Index Cantiques pour les enfants</a></li>
        </ul>
        <p>La validation sur les données réelles n'est pas encore terminée.
            L'application existante reste inchangée.</p>
    </main>
</body>
</html>
