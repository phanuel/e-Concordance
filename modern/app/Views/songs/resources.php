<?php if ($detail['resources'] !== []): ?>
    <ul class="song-resources">
        <?php foreach ($detail['resources'] as $resource): ?>
            <li><a href="<?= esc($resource['url'], 'attr') ?>" rel="noreferrer">
                <?= esc(match ($resource['kind']) {
                    'score' => 'Partition externe — ',
                    'audio' => 'Audio externe — ',
                    default => 'Source externe — ',
                } . $resource['label']) ?>
            </a></li>
        <?php endforeach ?>
    </ul>
    <p>Ressources hébergées par un site tiers ; aucune copie locale. Leur disponibilité et leurs droits restent à vérifier auprès de la source.</p>
<?php endif ?>
