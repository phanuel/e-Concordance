<label><?= empty($hideLabel) ? 'Version de la Bible' : '<span class="visually-hidden">Version de la Bible</span>' ?>
    <select name="version">
        <?php foreach ($editions as $item): ?>
            <option value="<?= esc($item['edition_id'], 'attr') ?>" <?= $item['edition_id'] === $edition ? 'selected' : '' ?>>
                <?= esc($item['name']) ?>
            </option>
        <?php endforeach ?>
    </select>
</label>
