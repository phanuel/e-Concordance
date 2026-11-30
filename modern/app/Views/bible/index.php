<?= $this->extend('layouts/main') ?>
<?php $this->setData(['title' => 'La Bible']); ?>
<?= $this->section('content') ?>
<h1>La Bible</h1>
<a href="<?= esc(site_url('bible/search'), 'attr') ?>">Rechercher dans la Bible</a>
<?php foreach ([0 => 'Ancien Testament', 1 => 'Nouveau Testament'] as $testament => $label): ?>
    <section>
        <h2><?= esc($label) ?></h2>
        <ul class="bible-books">
            <?php foreach ($books as $book): ?>
                <?php if ((int) $book['is_new_testament'] === $testament): ?>
                    <li>
                        <a href="<?= esc(site_url('bible/read/' . $book['identifier']), 'attr') ?>"
                           title="<?= esc($book['complete_name'], 'attr') ?>"><?= esc($book['name']) ?></a>
                    </li>
                <?php endif ?>
            <?php endforeach ?>
        </ul>
    </section>
<?php endforeach ?>
<?= $this->endSection() ?>
