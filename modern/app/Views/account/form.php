<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1><?= $mode === 'register' ? 'Créer mon compte' : 'Connexion' ?></h1>
<?php if (is_string($message) && $message !== ''): ?><p role="status"><?= esc($message) ?></p><?php endif ?>
<?php if ($errors !== []): ?>
    <div role="alert"><ul><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<form method="post" action="<?= esc(site_url('account/' . ($mode === 'register' ? 'register' : 'login')), 'attr') ?>">
    <?= csrf_field() ?>
    <p><label>Adresse e-mail
        <input type="email" name="email" maxlength="254" autocomplete="email" required value="<?= esc($email, 'attr') ?>">
    </label></p>
    <p><label>Mot de passe
        <input type="password" name="password" minlength="<?= $mode === 'register' ? '12' : '1' ?>"
               maxlength="72" autocomplete="<?= $mode === 'register' ? 'new-password' : 'current-password' ?>" required>
    </label></p>
    <?php if ($mode === 'register'): ?>
        <p><label>Confirmer le mot de passe
            <input type="password" name="password_confirm" minlength="12" maxlength="72" autocomplete="new-password" required>
        </label></p>
        <p>Le mot de passe doit comporter de 12 à 72 octets.</p>
    <?php endif ?>
    <div class="honeypot" aria-hidden="true">
        <label>Site web<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    </div>
    <button type="submit"><?= $mode === 'register' ? 'Créer mon compte' : 'Se connecter' ?></button>
</form>
<p><?php if ($mode === 'register'): ?>
    Déjà inscrit ? <a href="<?= esc(site_url('account/login'), 'attr') ?>">Se connecter</a>
<?php else: ?>
    Nouveau carnet ? <a href="<?= esc(site_url('account/register'), 'attr') ?>">Créer un compte</a>
    <span aria-hidden="true">·</span>
    <a href="<?= esc(site_url('account/forgot'), 'attr') ?>">Mot de passe oublié ?</a>
    <span aria-hidden="true">·</span>
    <a href="<?= esc(site_url('account/resend-verification'), 'attr') ?>">Renvoyer le lien de confirmation</a>
<?php endif ?></p>
<?= $this->endSection() ?>
