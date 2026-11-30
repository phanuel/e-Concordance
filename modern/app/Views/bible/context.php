<div data-bible-context>
    <p><?= esc($reference) ?> — contexte dans le même chapitre :</p>
    <ol class="search-context-verses">
        <?php foreach ($verses as $verse): ?>
            <li value="<?= (int) $verse['verse'] ?>" <?= (int) $verse['verse'] === $targetVerse ? 'class="search-context-current" aria-current="true"' : '' ?>>
                <?= esc($verse['text']) ?>
            </li>
        <?php endforeach ?>
    </ol>
</div>
