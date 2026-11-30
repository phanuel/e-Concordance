<?= $this->extend('layouts/main') ?>
<?php $this->setData(['title' => $book['name'] . ' - ' . $label]); ?>
<?= $this->section('content') ?>
<h1><?= esc($book['name'] . ' - ' . $label) ?></h1>
<?= $this->include('songs/indexes-menu') ?>
<?php if ($selection !== null): ?>
    <nav aria-label="<?= $kind === 'index_meters' ? 'Nombre de chiffres' : 'Alphabet' ?>">
        <?php foreach ($kind === 'index_meters' ? array_unique(array_merge($digits, [(int) $selection])) : range('a', 'z') as $value): ?>
            <a href="<?= esc(site_url('songs/' . $kind . '/' . $book['identifier'] . '/' . $value), 'attr') ?>"
               <?= (string) $value === $selection ? 'aria-current="page"' : '' ?>><?= esc(strtoupper((string) $value)) ?></a>
        <?php endforeach ?>
    </nav>
<?php endif ?>
<?php if ($rows === []): ?>
    <p>Aucune entrée pour cette sélection.</p>
<?php else: ?>
    <table>
        <thead><tr>
            <th><?= $kind === 'index' ? 'Titre ou début de strophe' : esc($label) ?></th>
            <th><?= $kind === 'index' ? 'Cantique / strophe' : 'Complément' ?></th>
            <?php if ($kind !== 'index'): ?><th>Cantiques</th><?php endif ?>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <?php if ($kind === 'index'): ?>
                <?php $url = 'songs/read/' . $book['identifier'] . '/' . (int) $row['song_number']
                    . ((int) $row['verse'] === 1 ? '' : '/' . (int) $row['verse']); ?>
                <tr>
                    <td><a href="<?= esc(site_url($url), 'attr') ?>"><?= esc($row['text']) ?><?= (int) $row['metadata_only'] === 1 ? '' : ' ...' ?></a></td>
                    <td><?= (int) $row['song_number'] ?> / <?= (int) $row['metadata_only'] === 1 ? 'référence' : (int) $row['verse'] ?></td>
                </tr>
            <?php else: ?>
                <?php $prefix = $kind === 'index_meters' ? 'meter' : ($kind === 'index_melodies' ? 'melody' : 'author'); ?>
                <tr id="<?= $prefix . (int) $row['id'] ?>" class="<?= $row['id'] === $targetId ? 'selected' : '' ?>">
                    <td><?= esc($row['label']) ?></td>
                    <td><?= esc($row['secondary']) ?></td>
                    <td>
                        <?php foreach ($row['songs'] as $number): ?>
                            <a href="<?= esc(site_url('songs/read/' . $book['identifier'] . '/' . $number), 'attr') ?>"><?= $number ?></a>
                        <?php endforeach ?>
                    </td>
                </tr>
            <?php endif ?>
        <?php endforeach ?>
        </tbody>
    </table>
<?php endif ?>
<?php if ($targetId !== null): ?>
    <script src="<?= esc(base_url('js/song-reading.js'), 'attr') ?>" defer></script>
<?php endif ?>
<?= $this->endSection() ?>
