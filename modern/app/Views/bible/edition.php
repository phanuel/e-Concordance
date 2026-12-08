<form method="get" action="<?= esc(current_url(), 'attr') ?>" class="edition-picker">
    <?php if (isset($verseSpec)): ?><input type="hidden" name="verses" value="<?= esc($verseSpec, 'attr') ?>"><?php endif ?>
    <?= view('bible/edition-select', ['editions' => $editions, 'edition' => $edition]) ?>
    <button type="submit">Afficher cette version</button>
</form>
<?= view('bible/credit', ['editionInfo' => $editionInfo]) ?>
