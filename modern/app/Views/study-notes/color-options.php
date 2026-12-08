<?php foreach (\App\Models\StudyNoteRepository::HIGHLIGHT_COLORS as $value => $label): ?>
    <option value="<?= esc($value, 'attr') ?>" <?= $value === \App\Models\StudyNoteRepository::DEFAULT_COLOR ? 'selected' : '' ?>><?= esc($label) ?></option>
<?php endforeach ?>
