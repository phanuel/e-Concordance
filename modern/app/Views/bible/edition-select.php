<label>Version de la Bible
    <select name="version">
        <?php foreach ($editions as $item): ?>
            <option value="<?= esc($item['edition_id'], 'attr') ?>" <?= $item['edition_id'] === $edition ? 'selected' : '' ?>>
                <?= esc($item['name']) ?>
            </option>
        <?php endforeach ?>
    </select>
</label>
