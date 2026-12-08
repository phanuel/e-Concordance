<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p><a href="<?= esc(site_url('notes'), 'attr') ?>">← Mon carnet</a></p>
<h1><?= esc($note['note_uuid'] !== '' || $note['title'] !== '' ? study_label($note)
    : match ($note['kind']) { 'topic' => 'Nouveau sujet', 'highlight' => 'Passage surligné', default => 'Nouvelle note' }) ?></h1>
<?php if ($errors !== []): ?>
    <div role="alert"><ul><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<?php if ($note['kind'] !== 'highlight'): ?>
<form method="post" action="<?= esc($note['note_uuid'] === '' ? site_url('notes/create') : site_url('notes/' . $note['note_uuid'] . '/save'), 'attr') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="kind" value="<?= esc($note['kind'], 'attr') ?>">
    <?php if ($note['note_uuid'] !== ''): ?>
        <input type="hidden" name="passages" value="<?= esc(json_encode(array_map(static fn (array $p): array => [
            'edition_id' => $p['edition_id'], 'book_identifier' => $p['book_identifier'],
            'chapter' => (int) $p['chapter'], 'end_chapter' => (int) ($p['end_chapter'] ?? $p['chapter']),
            'start_verse' => (int) $p['start_verse'], 'end_verse' => (int) $p['end_verse'],
            'start_offset' => (int) $p['start_offset'], 'end_offset' => (int) $p['end_offset'], 'excerpt' => $p['excerpt'],
        ], $note['passages']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'attr') ?>">
    <?php else: ?>
        <?php $passageDraft = $note['passages'][0] ?? null ?>
        <?php foreach ([
            'edition' => 'edition', 'book' => 'book', 'chapter' => 'chapter', 'end_chapter' => 'end_chapter',
            'start_verse' => 'start_verse', 'end_verse' => 'end_verse',
            'start_offset' => 'start_offset', 'end_offset' => 'end_offset', 'excerpt' => 'excerpt',
        ] as $field => $queryKey): ?>
            <?php $draftKey = match ($field) {
                'edition' => 'edition_id', 'book' => 'book_identifier', default => $field,
            } ?>
            <?php if (is_array($passageDraft) && isset($passageDraft[$draftKey])): ?>
                <input type="hidden" name="<?= esc($field, 'attr') ?>" value="<?= esc((string) $passageDraft[$draftKey], 'attr') ?>">
            <?php elseif (isset($query[$queryKey]) && is_string($query[$queryKey])): ?>
                <input type="hidden" name="<?= esc($field, 'attr') ?>" value="<?= esc($query[$queryKey], 'attr') ?>">
            <?php endif ?>
        <?php endforeach ?>
    <?php endif ?>
    <p><label>Titre (facultatif)
        <input type="text" name="title" maxlength="200" value="<?= esc($note['title'], 'attr') ?>">
    </label></p>
    <p><label><?= $note['kind'] === 'topic' ? 'Vos idées et observations' : 'Ma note' ?>
        <textarea name="body" rows="12" maxlength="50000"><?= esc($note['body']) ?></textarea>
    </label></p>
    <button type="submit">Enregistrer</button>
</form>
<?php endif ?>
<?php if ($errors === [] && ! empty($note['citations'])): ?>
    <?php $edition = $note['passages'][0]['edition_id'] ?? config(\Config\BibleEditions::class)->defaultEdition ?>
    <nav aria-label="Références citées">
        <strong>Références citées :</strong>
        <?php foreach ($note['citations'] as $citation): ?>
            <?php if ($citation['edition'] === $edition): ?>
                <a href="<?= esc($citation['url'], 'attr') ?>"><?= esc(mb_substr($note['body'], $citation['start'], $citation['end'] - $citation['start'])) ?></a>
            <?php endif ?>
        <?php endforeach ?>
    </nav>
<?php endif ?>
<?php if ($note['passages'] !== []): ?>
    <section aria-labelledby="references-heading">
        <h2 id="references-heading">Passages associés</h2>
        <ol class="study-references">
        <?php foreach ($note['passages'] as $passage): ?>
            <li>
                <a href="<?= esc(\App\Models\BibleRepository::url(
                    'bible/read/' . $passage['book_identifier'] . '/' . $passage['chapter'] . '/' . $passage['start_verse'],
                    $passage['edition_id'],
                ), 'attr') ?>">
                    <?php $endChapter = (int) ($passage['end_chapter'] ?? $passage['chapter']) ?>
                    <?= esc($passage['book_name'] ?? $passage['book_identifier']) ?>
                    <?= (int) $passage['chapter'] ?>:<?= (int) $passage['start_verse'] ?>–<?= $endChapter === (int) $passage['chapter'] ? '' : $endChapter . ':' ?><?= (int) $passage['end_verse'] ?>
                </a>
                <?php if ($passage['excerpt'] !== ''): ?><blockquote><?= esc($passage['excerpt']) ?></blockquote><?php endif ?>
            </li>
        <?php endforeach ?>
        </ol>
    </section>
<?php endif ?>
<?php if ($note['note_uuid'] !== ''): ?>
    <form method="post" action="<?= esc(site_url('notes/' . $note['note_uuid'] . '/delete'), 'attr') ?>"
          onsubmit="return confirm('Déplacer cet élément dans la corbeille ?')">
        <?= csrf_field() ?>
        <button type="submit" class="button-danger">Mettre à la corbeille</button>
    </form>
<?php endif ?>
<?= $this->endSection() ?>
