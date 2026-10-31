<?= $this->extend('layouts/main') ?>
<?php $this->setData(['title' => 'Contact']); ?>
<?= $this->section('content') ?>
<h1>Contact</h1>
<?php if ($errors !== []): ?>
    <div role="alert"><ul>
        <?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach ?>
    </ul></div>
<?php endif ?>
<?php if ($success): ?>
    <p role="status">Merci. Votre message a été envoyé avec succès.</p>
<?php else: ?>
    <p>Pour toute question ou remarque, écrivez-nous via ce formulaire.</p>
    <form method="post" action="<?= esc(site_url('index/contact'), 'attr') ?>">
        <?= csrf_field() ?>
        <div hidden aria-hidden="true">
            <label>Surnom <input name="nickname" value="" tabindex="-1" autocomplete="off"></label>
        </div>
        <?php foreach (['firstname' => 'Nom', 'lastname' => 'Prénom', 'email' => 'E-mail*', 'email2' => 'Confirmation de l’e-mail*'] as $field => $label): ?>
            <p><label><?= esc($label) ?>
                <input name="<?= $field ?>" type="<?= str_starts_with($field, 'email') ? 'email' : 'text' ?>"
                       maxlength="<?= str_starts_with($field, 'email') ? 254 : 100 ?>"
                       value="<?= esc($values[$field], 'attr') ?>" <?= str_starts_with($field, 'email') ? 'required' : '' ?>>
            </label></p>
        <?php endforeach ?>
        <p><label>Message*
            <textarea name="message" rows="8" maxlength="10000" required><?= esc($values['message']) ?></textarea>
        </label></p>
        <p>Les champs marqués d’une astérisque sont obligatoires.</p>
        <button type="submit">Envoyer</button>
    </form>
<?php endif ?>
<?= $this->endSection() ?>
