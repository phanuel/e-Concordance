<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= esc($title) ?> — e-Concordance</title>
    <?php if (isset($canonical)): ?>
        <link rel="canonical" href="<?= esc(site_url($canonical), 'attr') ?>">
    <?php endif ?>
    <link rel="stylesheet" href="<?= esc(base_url('css/reading.css'), 'attr') ?>">
</head>
<body>
    <a class="skip-link" href="#contenu">Aller au contenu</a>
    <header class="site-header">
        <div class="header-inner">
            <a class="brand" href="<?= esc(site_url(), 'attr') ?>">
                <img src="<?= esc(base_url('images/e-concordance_min_634x75.png'), 'attr') ?>"
                     alt="e-Concordance" width="211" height="25">
            </a>
            <nav class="site-nav" aria-label="Navigation principale">
                <a href="<?= esc(site_url(), 'attr') ?>">Accueil</a>
                <a href="<?= esc(site_url('bible'), 'attr') ?>">Bible</a>
                <a href="<?= esc(site_url('songs/search/hymnes-et-cantiques'), 'attr') ?>">Cantiques</a>
                <a href="<?= esc(site_url('index/news'), 'attr') ?>">Nouveautés</a>
                <a href="<?= esc(site_url('index/contact'), 'attr') ?>">Contact</a>
            </nav>
        </div>
    </header>
    <main id="contenu">
        <?= $this->renderSection('content') ?>
    </main>
    <footer class="site-footer">
        <p>e-Concordance <span aria-hidden="true">·</span> Version de préproduction — migration en cours</p>
    </footer>
</body>
</html>
