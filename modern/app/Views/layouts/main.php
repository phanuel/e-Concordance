<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#243b5a">
    <meta name="robots" content="noindex, nofollow">
    <title><?= esc($title) ?> — e-Concordance</title>
    <?php if (isset($canonical)): ?>
        <link rel="canonical" href="<?= esc(site_url($canonical), 'attr') ?>">
    <?php endif ?>
    <link rel="manifest" href="<?= esc(base_url('manifest.webmanifest'), 'attr') ?>">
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
                <?php foreach ([
                    '' => 'Accueil',
                    'bible' => 'Bible',
                    'songs' => 'Cantiques',
                    'index/news' => 'Nouveautés',
                    'index/contact' => 'Contact',
                    'notes' => 'Mon carnet',
                ] as $path => $label): ?>
                    <?php
                    $current = uri_string();
                    $active = match ($path) {
                        '' => in_array($current, ['', 'index', 'index/index'], true),
                        'bible' => $current === 'bible' || str_starts_with($current, 'bible/'),
                        'songs' => $current === 'songs' || str_starts_with($current, 'songs/'),
                        'notes' => $current === 'notes' || str_starts_with($current, 'notes/'),
                        default => $current === $path,
                    };
                    ?>
                    <a href="<?= esc($path === 'bible' && isset($edition)
                        ? \App\Models\BibleRepository::url($path, $edition) : site_url($path), 'attr') ?>" <?= $active ? 'aria-current="location"' : '' ?>><?= esc($label) ?></a>
                <?php endforeach ?>
            </nav>
        </div>
    </header>
    <main id="contenu">
        <?= $this->renderSection('content') ?>
    </main>
    <footer class="site-footer">
        <p>e-Concordance <span aria-hidden="true">·</span> Version de préproduction — migration en cours</p>
        <a href="#contenu">Retour en haut</a>
    </footer>
    <script src="<?= esc(base_url('js/pwa.js'), 'attr') ?>" defer></script>
</body>
</html>
