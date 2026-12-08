<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1>Choisir un nouveau mot de passe</h1>
<?php if ($errors !== []): ?>
    <div role="alert"><ul><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<form method="post" action="<?= esc(site_url('account/reset/' . $token), 'attr') ?>">
    <?= csrf_field() ?>
    <p><label>Nouveau mot de passe
        <input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required>
    </label></p>
    <p><label>Confirmer le mot de passe
        <input type="password" name="password_confirm" minlength="12" maxlength="72" autocomplete="new-password" required>
    </label></p>
    <p>Le mot de passe doit comporter de 12 à 72 octets.</p>
    <button type="submit">Modifier le mot de passe</button>
</form>
<?= $this->endSection() ?>
