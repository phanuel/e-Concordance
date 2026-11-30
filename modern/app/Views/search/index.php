<?= $this->extend('layouts/main') ?>
<?php
use App\Libraries\SearchEngine;
use App\Models\BibleRepository;
$title = $book === null ? 'Rechercher dans la Bible' : 'Rechercher dans ' . $book['name'];
$this->setData(['title' => $title]);
?>
<?= $this->section('content') ?>
<h1><?= esc($title) ?></h1>
<?php if ($book !== null): ?>
    <?= $this->include('songs/indexes-menu') ?>
<?php else: ?>
    <a href="<?= esc(BibleRepository::url('bible', $edition), 'attr') ?>">Index des livres</a>
    <?= view('bible/credit', ['editionInfo' => $editionInfo]) ?>
<?php endif ?>
<form method="get" action="<?= esc(site_url($path), 'attr') ?>">
    <?php if ($book === null): ?>
        <?= view('bible/edition-select', compact('edition', 'editions')) ?>
    <?php endif ?>
    <label>Texte à rechercher
        <input name="query" type="text" maxlength="500" value="<?= esc($query?->text ?? '', 'attr') ?>">
    </label>
    <label>Mode
        <select name="mode">
            <?php
            $modes = ['and' => 'Par mots (ordre indifférent)', 'literal' => 'Chaîne de caractères', 'verb' => 'Formes conjuguées du verbe'];
            if ($book === null) {
                $modes['semantic'] = 'Par sens (langage naturel)';
            }
            foreach ($modes as $value => $label):
            ?>
                <option value="<?= $value ?>" <?= ($query?->mode ?? 'and') === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <label><input type="checkbox" name="cs" value="on" <?= $query?->caseSensitive ? 'checked' : '' ?>> Sensible à la casse</label>
    <label><input type="checkbox" name="as" value="on" <?= $query?->accentsSensitive ? 'checked' : '' ?>> Sensible aux accents</label>
    <button type="submit">Rechercher</button>
</form>
<?php if ($error !== null): ?>
    <p role="alert"><?= esc($error) ?></p>
<?php endif ?>
<?php if ($result !== null): ?>
    <h2><?= $result['count'] ?> <?= $query->mode === 'semantic' ? 'suggestion(s) les plus proches' : 'résultat(s)' ?> pour <?= esc($query->text) ?></h2>
    <?php if ($query->mode === 'semantic'): ?>
        <p>Résultats classés par proximité de sens, à vérifier dans leur contexte. Les options de casse et d’accents ne s’appliquent pas.</p>
    <?php endif ?>
    <?php if ($query->mode === 'verb'): ?>
        <p>Les homographes peuvent produire des résultats inattendus.
            Les formes conjuguées gardent leurs accents.</p>
        <p>Formes recherchées : <?= esc(implode(', ', $result['forms'])) ?></p>
    <?php endif ?>
    <?php if ($result['count'] === 0): ?>
        <p>Aucun résultat avec ces options.</p>
    <?php else: ?>
        <ol>
            <?php foreach ($result['results'] as $row): ?>
                <?php
                $url = $book === null
                    ? 'bible/read/' . $row['book_identifier'] . '/' . (int) $row['chapter']
                        . ((int) $row['verse'] === 0 ? '' : '/' . (int) $row['verse'])
                    : 'songs/read/' . $book['identifier'] . '/' . (int) $row['song_number']
                        . ((int) $row['metadata_only'] === 1 ? '' : '/' . (int) $row['verse']);
                $reference = $book === null
                    ? $row['book_abbreviation'] . ' ' . $row['chapter']
                        . ((int) $row['verse'] === 0 ? ' (en-tête)' : ' v.' . $row['verse'])
                    : 'Cantique ' . $row['song_number'] . ', ' . ((int) $row['metadata_only'] === 1
                        ? 'référence uniquement' : ((int) $row['verse'] === 0 ? 'refrain' : 'strophe ' . $row['verse']));
                ?>
                <li>
                    <a href="<?= esc($book === null ? BibleRepository::url($url, $edition) : site_url($url), 'attr') ?>"><?= esc($reference) ?></a>
                    <p class="metadata"><?= $query->mode === 'semantic'
                        ? esc($row['text']) : SearchEngine::highlight($row['text'], $result['pattern']) ?></p>
                </li>
            <?php endforeach ?>
        </ol>
        <?php $pages = (int) ceil($result['count'] / $result['perPage']); ?>
        <?= view('layouts/pager', [
            'pagerLabel' => 'Pages de résultats',
            'position' => 'Page ' . $query->page . ' sur ' . $pages,
            'previousUrl' => $query->page > 1 ? site_url($path) . '?' . http_build_query($query->parameters($query->page - 1) + ($book === null ? ['version' => $edition] : [])) : null,
            'nextUrl' => $query->page < $pages ? site_url($path) . '?' . http_build_query($query->parameters($query->page + 1) + ($book === null ? ['version' => $edition] : [])) : null,
        ]) ?>
    <?php endif ?>
<?php endif ?>
<section>
    <h2>Modes de recherche</h2>
    <p>Par mots : tous les mots entiers doivent se trouver dans le même verset ou la même strophe, dans un ordre quelconque.
        La ponctuation courante est ignorée. Maximum : 32 termes.</p>
    <p>Chaîne de caractères : recherche une portion de texte contiguë. Les caractères %, _ et les opérateurs de
        regex sont traités comme du texte, pas comme des jokers.</p>
    <p>Verbe : saisir un seul infinitif avec ses accents. Les flexions proviennent du dictionnaire existant.</p>
    <?php if ($book === null): ?>
        <p>Par sens : décrivez un thème ou posez une question en français. Jusqu’à 100 versets de l’édition choisie
            sont proposés par proximité, sans garantie de pertinence. Les en-têtes et les notes ne sont pas recherchés.</p>
    <?php endif ?>
    <p>La combinaison casse sensible et accents insensibles reste indisponible en mode chaîne de caractères.</p>
    <?php if ($book !== null): ?>
        <p>Un numéro de cantique permet d’accéder directement à sa lecture.</p>
        <p>Pour les références sans autorisation de republication, seuls le titre et les métadonnées disponibles
            sont recherchés. Les paroles ne sont ni stockées ni indexées. Les autres résultats portent sur les strophes autorisées.</p>
    <?php endif ?>
</section>
<?= $this->endSection() ?>
