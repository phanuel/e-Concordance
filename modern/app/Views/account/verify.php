<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1>Confirmer mon adresse e-mail</h1>
<p>Confirmez votre adresse pour activer votre compte de carnet d’étude.</p>
<form method="post" action="<?= esc(site_url('account/verify/' . $token), 'attr') ?>">
    <?= csrf_field() ?>
    <button type="submit">Confirmer mon adresse</button>
</form>
<?= $this->endSection() ?>
