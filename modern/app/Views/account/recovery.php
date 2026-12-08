<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1><?= $mode === 'forgot' ? 'Mot de passe oublié' : 'Renvoyer le lien de confirmation' ?></h1>
<?php if (is_string($message) && $message !== ''): ?><p role="status"><?= esc($message) ?></p><?php endif ?>
<?php if ($errors !== []): ?>
    <div role="alert"><ul><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<p>
    <?php if ($mode === 'forgot'): ?>
        Saisissez l’adresse de votre compte confirmé. Si elle correspond à un compte, nous enverrons un lien à usage unique.
    <?php else: ?>
        Saisissez l’adresse utilisée lors de l’inscription. Si un compte attend sa confirmation, nous renverrons le lien.
    <?php endif ?>
</p>
<form method="post" action="<?= esc(site_url('account/' . ($mode === 'forgot' ? 'forgot' : 'resend-verification')), 'attr') ?>">
    <?= csrf_field() ?>
    <p><label>Adresse e-mail
        <input type="email" name="email" maxlength="254" autocomplete="email" required value="<?= esc($email, 'attr') ?>">
    </label></p>
    <button type="submit"><?= $mode === 'forgot' ? 'Envoyer le lien' : 'Renvoyer le lien' ?></button>
</form>
<p><a href="<?= esc(site_url('account/login'), 'attr') ?>">Retour à la connexion</a></p>
<?= $this->endSection() ?>
