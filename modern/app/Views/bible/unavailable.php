<?= $this->extend('layouts/main') ?>
<?php $this->setData(['title' => 'Contenu indisponible']); ?>
<?= $this->section('content') ?>
<h1>Contenu indisponible</h1>
<p>Les données de ce contenu ne sont pas disponibles. Merci de réessayer plus tard.</p>
<a href="<?= esc(site_url(), 'attr') ?>">Retour à l'accueil</a>
<?= $this->endSection() ?>
