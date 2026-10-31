<?= $this->extend('layouts/main') ?>
<?php
use App\Libraries\NewsContent;
$this->setData(['title' => 'Nouveautés']);
?>
<?= $this->section('content') ?>
<h1>Nouveautés</h1>
<?php if ($news === []): ?>
    <p>Aucune actualité pour le moment.</p>
<?php endif ?>
<?php foreach ($news as $item): ?>
    <article>
        <h2><time datetime="<?= esc($item['date'], 'attr') ?>"><?= esc($item['date_fr']) ?></time></h2>
        <?php if ($item['version'] !== null): ?><p>Version <?= esc($item['version']) ?></p><?php endif ?>
        <div class="metadata"><?= NewsContent::render($item['content']) ?></div>
    </article>
<?php endforeach ?>
<?= $this->endSection() ?>
