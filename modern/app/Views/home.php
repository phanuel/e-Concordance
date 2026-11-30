<?= $this->extend('layouts/main') ?>
<?php $this->setData(['title' => 'Accueil']); ?>
<?= $this->section('content') ?>
<section class="home-intro" aria-labelledby="home-title">
    <div class="home-identity">
        <h1 id="home-title" class="visually-hidden">e-Concordance</h1>
        <img src="<?= esc(base_url('images/e-concordance_804x400.jpg'), 'attr') ?>"
             alt="" width="804" height="400">
    </div>
    <div class="intro-message">
        <p class="intro-label">La Bible et les cantiques</p>
        <blockquote class="home-verse">
            <p>J'ai de la joie en ta parole, comme un homme qui trouve un grand butin.</p>
            <footer>Psaume 119 v.162</footer>
        </blockquote>
    </div>
</section>

<div class="home-categories">
    <div class="categories-heading">
        <h2>Explorez les textes</h2>
        <p>Lire, rechercher ou consulter les index.</p>
    </div>
    <section class="home-category" aria-labelledby="bible-title">
        <a class="category-logo" href="<?= esc(site_url('bible'), 'attr') ?>" aria-label="Lire la Bible">
            <img src="<?= esc(base_url('images/logo_bible.png'), 'attr') ?>" alt="" width="94" height="80">
        </a>
        <div class="category-content">
            <h2 id="bible-title">La Bible</h2>
            <p>La Bible, version J.N. Darby.</p>
            <nav class="category-links" aria-label="Accès à la Bible">
                <a href="<?= esc(site_url('bible/search'), 'attr') ?>">Moteur de recherche</a>
                <a href="<?= esc(site_url('bible'), 'attr') ?>">Lecture</a>
            </nav>
        </div>
    </section>

    <section class="home-category" aria-labelledby="hymns-title">
        <a class="category-logo" href="<?= esc(site_url('songs/readall/hymnes-et-cantiques'), 'attr') ?>" aria-label="Lire Hymnes et Cantiques">
            <img src="<?= esc(base_url('images/logo_hetc.png'), 'attr') ?>" alt="" width="112" height="73">
        </a>
        <div class="category-content">
            <h2 id="hymns-title">Hymnes et Cantiques</h2>
            <p>Recueil de cantiques.</p>
            <nav class="category-links" aria-label="Accès à Hymnes et Cantiques">
                <a href="<?= esc(site_url('songs/search/hymnes-et-cantiques'), 'attr') ?>">Moteur de recherche</a>
                <a href="<?= esc(site_url('songs/readall/hymnes-et-cantiques'), 'attr') ?>">Lecture</a>
                <a href="<?= esc(site_url('songs/index/hymnes-et-cantiques'), 'attr') ?>">Index</a>
            </nav>
        </div>
    </section>

    <section class="home-category" aria-labelledby="children-title">
        <a class="category-logo" href="<?= esc(site_url('songs/readall/cantiques-pour-les-enfants'), 'attr') ?>" aria-label="Lire Cantiques pour les enfants">
            <img src="<?= esc(base_url('images/logo_cpe.png'), 'attr') ?>" alt="" width="190" height="38">
        </a>
        <div class="category-content">
            <h2 id="children-title">Cantiques pour les enfants</h2>
            <p>Recueil de cantiques pour les enfants.</p>
            <nav class="category-links" aria-label="Accès aux Cantiques pour les enfants">
                <a href="<?= esc(site_url('songs/search/cantiques-pour-les-enfants'), 'attr') ?>">Moteur de recherche</a>
                <a href="<?= esc(site_url('songs/readall/cantiques-pour-les-enfants'), 'attr') ?>">Lecture</a>
                <a href="<?= esc(site_url('songs/index/cantiques-pour-les-enfants'), 'attr') ?>">Index</a>
            </nav>
        </div>
    </section>
</div>

<aside class="notice" aria-label="Information">
    <p><strong>Version de préproduction</strong> — Le site est en cours de migration.
        La validation des données réelles n'est pas encore terminée et l'application existante reste disponible.</p>
</aside>
<?= $this->endSection() ?>
