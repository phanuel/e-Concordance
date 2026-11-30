<p class="bible-credit">
    <?= esc($editionInfo['name']) ?> — <?= esc($editionInfo['revision']) ?><br>
    <?= esc($editionInfo['credit']) ?><br>
    <a href="<?= esc($editionInfo['licence_url'], 'attr') ?>"><?= esc($editionInfo['licence']) ?></a>
    · <a href="<?= esc($editionInfo['source_url'], 'attr') ?>">Source OSIS</a>
</p>
