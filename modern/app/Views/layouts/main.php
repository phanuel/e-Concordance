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
    <header>
        <a href="<?= esc(site_url(), 'attr') ?>">e-Concordance</a>
        <a href="<?= esc(site_url('index/news'), 'attr') ?>">Nouveautés</a>
        <a href="<?= esc(site_url('index/contact'), 'attr') ?>">Contact</a>
        <p>Version de préproduction — migration en cours.</p>
    </header>
    <main>
        <?= $this->renderSection('content') ?>
    </main>
</body>
</html>
