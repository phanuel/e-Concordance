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
    <div class="search-query">
        <label for="search-query">Texte à rechercher</label>
        <input id="search-query" name="query" type="text" maxlength="500" value="<?= esc($query?->text ?? '', 'attr') ?>"
            <?php if ($book === null): ?>
                data-autocomplete-root="<?= esc(base_url('bible-vocabulary/'), 'attr') ?>"
                data-autocomplete-sources="<?= esc(json_encode(array_column($editions, 'source_sha256', 'edition_id'), JSON_THROW_ON_ERROR), 'attr') ?>"
            <?php endif ?>>
        <?php if ($book === null): ?>
            <ul id="search-suggestions" class="search-suggestions" role="listbox" aria-label="Mots suggérés" hidden></ul>
            <p id="search-suggestions-status" class="search-suggestions-status visually-hidden" role="status" aria-live="polite"></p>
        <?php endif ?>
    </div>
    <?php if ($book === null): ?>
        <?php $advancedOptions = $error !== null || $edition !== config(\Config\BibleEditions::class)->defaultEdition
            || ($query !== null && ($query->mode !== 'and' || $query->caseSensitive || $query->accentsSensitive || $query->bibleBook !== '' || $query->sort !== 'bible')); ?>
        <details class="search-options" <?= $advancedOptions ? 'open' : '' ?>>
            <summary>Options avancées<?= $advancedOptions ? ' — actives' : '' ?></summary>
            <div class="search-options-fields">
                <?= view('bible/edition-select', compact('edition', 'editions')) ?>
                <label>Livre biblique
                    <select name="book">
                        <option value="">Toute la Bible</option>
                        <?php foreach ($bibleBooks ?? [] as $bibleBook): ?>
                            <option value="<?= esc($bibleBook['identifier'], 'attr') ?>" <?= ($query?->bibleBook ?? '') === $bibleBook['identifier'] ? 'selected' : '' ?>><?= esc($bibleBook['name']) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
    <?php endif ?>
    <label>Mode de recherche
        <select name="mode">
            <optgroup label="Recherche textuelle">
                <?php foreach (['and' => 'Par mots (ordre indifférent)', 'literal' => 'Chaîne de caractères', 'verb' => 'Formes conjuguées du verbe'] as $value => $label): ?>
                    <option value="<?= $value ?>" <?= ($query?->mode ?? 'and') === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </optgroup>
            <?php if ($book === null): ?>
                <optgroup label="Recherche par sens">
                    <option value="semantic" <?= $query?->mode === 'semantic' ? 'selected' : '' ?>>Par sens (langage naturel)</option>
                </optgroup>
            <?php endif ?>
        </select>
    </label>
    <label><input type="checkbox" name="cs" value="on" <?= $query?->caseSensitive ? 'checked' : '' ?>> Sensible à la casse</label>
    <label><input type="checkbox" name="as" value="on" <?= $query?->accentsSensitive ? 'checked' : '' ?>> Sensible aux accents</label>
    <?php if ($book === null): ?>
                <label>Ordre des résultats textuels
                    <select name="sort">
                        <option value="bible" <?= ($query?->sort ?? 'bible') === 'bible' ? 'selected' : '' ?>>Ordre biblique</option>
                        <option value="relevance" <?= $query?->sort === 'relevance' ? 'selected' : '' ?>>Pertinence textuelle</option>
                    </select>
                </label>
            </div>
        </details>
    <?php endif ?>
    <button type="submit">Rechercher</button>
</form>
<?php if ($book === null): ?>
    <script src="<?= esc(base_url('js/bible-vocabulary.js'), 'attr') ?>" defer></script>
    <script src="<?= esc(base_url('js/search-autocomplete.js'), 'attr') ?>" defer></script>
    <script src="<?= esc(base_url('js/search-context.js'), 'attr') ?>" defer></script>
    <script src="<?= esc(base_url('js/search-spelling.js'), 'attr') ?>" defer></script>
    <script src="<?= esc(base_url('js/search-copy.js'), 'attr') ?>" defer></script>
<?php endif ?>
<?php if ($error !== null): ?>
    <p role="alert"><?= esc($error) ?></p>
<?php endif ?>
<?php if ($book === null && $error === null && trim($query?->text ?? '') === ''): ?>
    <p class="search-examples">Exemples par mots ou référence :
        <?php foreach (['amour prochain', 'Jésus pleura', 'Jean 3:16'] as $example): ?>
            <a href="<?= esc(site_url($path) . '?' . http_build_query(array_replace(
                $query?->parameters(1) ?? [], ['query' => $example, 'mode' => 'and', 'version' => $edition])), 'attr') ?>"><?= esc($example) ?></a>
        <?php endforeach ?>
    </p>
<?php endif ?>
<?php if ($result !== null): ?>
    <div class="search-results <?= $query->mode === 'semantic' ? 'search-results--semantic' : 'search-results--textual' ?>" <?= $query->mode === 'semantic' ? 'data-semantic-results' : '' ?>
        <?php if ($book === null): ?>data-copy-edition="<?= esc($editionInfo['name'] . ' — ' . $editionInfo['revision'], 'attr') ?>"<?php endif ?>>
    <header class="search-result-heading">
    <p class="search-result-label"><?= $query->mode === 'semantic' ? 'Recherche par sens' : 'Recherche textuelle' ?></p>
    <h2><?= $query->mode === 'semantic' ? 'Suggestions par sens' : $result['count'] . ' correspondance(s) textuelle(s)' ?> pour <?= esc($query->text) ?></h2>
    <?php if ($query->mode === 'semantic'): ?>
        <p>Passages proposés pour leur proximité de sens, même sans les mots recherchés.
            Ce sont des suggestions, pas des correspondances textuelles garanties : vérifiez le contexte.
            Les options de casse et d’accents ne s’appliquent pas.</p>
    <?php else: ?>
        <p>Correspondances trouvées dans le texte selon le mode et les options choisis.
            Les éléments correspondants sont surlignés.</p>
        <?php if ($book === null && $query->sort === 'relevance'): ?>
            <p>Tri par pertinence textuelle : les termes réunis dans l’ordre saisi d’abord,
                puis les versets les plus courts. Les égalités suivent l’ordre biblique.
                Ce tri ne change pas les correspondances et n’utilise pas d’IA.</p>
        <?php endif ?>
    <?php endif ?>
    </header>
    <?php if (($filteredBook ?? null) !== null): ?>
        <p>Recherche limitée au livre : <strong><?= esc($filteredBook['name']) ?></strong>.
            <a href="<?= esc(site_url($path) . '?' . http_build_query(array_replace(
                $query->parameters(1), ['book' => '', 'version' => $edition])), 'attr') ?>">Rechercher dans toute la Bible</a>
        </p>
    <?php endif ?>
    <?php if ($query->mode === 'verb'): ?>
        <p>Les homographes peuvent produire des résultats inattendus.
            Les formes conjuguées gardent leurs accents.</p>
        <p>Formes recherchées : <?= esc(implode(', ', $result['forms'])) ?></p>
    <?php endif ?>
    <?php if ($book === null && $query->mode !== 'semantic' && $result['bookCounts'] !== []): ?>
        <?php $maximumBookCount = max(array_column($result['bookCounts'], 'count')); ?>
        <details class="search-histogram" open>
            <summary>Histogramme des résultats par livre</summary>
            <p>Tous les résultats de l’édition choisie, toutes pages confondues.
                Cette répartition reste globale, même avec un filtre actif.
                Cliquez sur un livre pour limiter les résultats à celui-ci.</p>
            <table>
                <caption class="visually-hidden">Nombre de résultats par livre de la Bible</caption>
                <thead>
                    <tr><th scope="col">Livre</th><th scope="col">Répartition</th><th scope="col">Résultats</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($result['bookCounts'] as $bookCount): ?>
                        <tr>
                            <th scope="row"><a href="<?= esc(site_url($path) . '?' . http_build_query(array_replace(
                                $query->parameters(1), ['book' => $bookCount['identifier'], 'version' => $edition])), 'attr') ?>"
                                <?= $query->bibleBook === $bookCount['identifier'] ? 'aria-current="true"' : '' ?>><?= esc($bookCount['name']) ?></a></th>
                            <td><span class="search-histogram-bar" aria-hidden="true"
                                style="width: <?= round(100 * $bookCount['count'] / $maximumBookCount, 2) ?>%"></span></td>
                            <td><?= $bookCount['count'] ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </details>
    <?php endif ?>
    <?php if ($result['count'] === 0): ?>
        <p <?= $query->mode === 'semantic' ? 'data-semantic-empty' : '' ?>><?= $query->mode === 'semantic'
            ? 'Aucun verset ne dépasse le seuil de proximité. Vous pouvez élargir la recherche ci-dessous.'
            : 'Aucun résultat avec ces options.' ?></p>
        <?php if ($book === null && $query->mode !== 'semantic'): ?>
            <div class="search-empty-help">
                <?php if ($query->mode === 'and'): ?>
                    <div data-spelling data-spelling-query="<?= esc($query->text, 'attr') ?>"
                        data-spelling-version="<?= esc($edition, 'attr') ?>"
                        data-spelling-url="<?= esc(site_url($path) . '?' . http_build_query($query->parameters(1) + ['version' => $edition]), 'attr') ?>">
                        <p data-spelling-status role="status" aria-live="polite"></p>
                    </div>
                <?php endif ?>
                <p>Vérifiez l’orthographe ou essayez moins de mots.
                    En recherche par mots, tous les mots doivent se trouver dans le même verset.</p>
                <?php if ($query->caseSensitive || ($query->accentsSensitive && $query->mode !== 'verb')): ?>
                    <p><a href="<?= esc(site_url($path) . '?' . http_build_query(array_replace(
                        $query->parameters(1), ['cs' => '', 'as' => $query->mode === 'verb' && $query->accentsSensitive ? 'on' : '', 'version' => $edition])), 'attr') ?>"><?= $query->mode === 'verb'
                        ? 'Rechercher sans distinction de majuscules/minuscules'
                        : 'Rechercher sans distinction de casse ni d’accents' ?></a></p>
                <?php endif ?>
                <?php if ($query->bibleBook !== ''): ?>
                    <p>Le filtre de livre est actif. Le lien « Rechercher dans toute la Bible » ci-dessus permet de le retirer.</p>
                <?php endif ?>
                <p>Vous pouvez aussi utiliser le bouton « Étendre la recherche par sens » en fin de résultats.</p>
            </div>
        <?php endif ?>
    <?php endif ?>
    <?php if ($result['count'] > 0 || $query->mode === 'semantic'): ?>
        <ol <?= $query->mode === 'semantic' ? 'data-semantic-list start="' . ($result['start'] + 1) . '"' : '' ?>>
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
                <li <?= $book === null && (int) $row['verse'] > 0 ? 'data-copy-result' : '' ?>>
                    <a data-result-reference href="<?= esc($book === null ? BibleRepository::url($url, $edition) : site_url($url), 'attr') ?>"><?= esc($reference) ?></a>
                    <p class="metadata"><?= $query->mode === 'semantic'
                        ? esc($row['text']) : SearchEngine::highlight($row['text'], $result['pattern']) ?></p>
                    <?php if ($book === null && (int) $row['verse'] > 0): ?>
                        <button class="copy-verse" type="button" data-copy-verse aria-label="<?= esc('Copier ' . $reference, 'attr') ?>">Copier le verset</button>
                        <p data-copy-status role="status" aria-live="polite"></p>
                        <textarea class="copy-verse-manual" data-copy-manual readonly hidden aria-label="Verset à copier manuellement"></textarea>
                        <details class="search-context" data-search-context
                            data-context-url="<?= esc(BibleRepository::url('bible/context/' . $row['book_identifier']
                                . '/' . (int) $row['chapter'] . '/' . (int) $row['verse'], $edition), 'attr') ?>">
                            <summary>Voir le contexte <span class="visually-hidden">de <?= esc($reference) ?></span></summary>
                            <div data-context-content>
                                <p>Deux versets avant et après, dans le même chapitre.
                                    Sans JavaScript, utilisez le lien de lecture ci-dessous.</p>
                            </div>
                            <p data-context-status role="status" aria-live="polite"></p>
                            <button type="button" data-context-retry hidden>Réessayer</button>
                            <a href="<?= esc(BibleRepository::url($url, $edition), 'attr') ?>">Lire le chapitre</a>
                        </details>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
        <?php if ($query->mode !== 'semantic'): ?>
        <?php $pages = (int) ceil($result['count'] / $result['perPage']); ?>
        <?= view('layouts/pager', [
            'pagerLabel' => 'Pages de résultats',
            'position' => 'Page ' . $query->page . ' sur ' . $pages,
            'previousUrl' => $query->page > 1 ? site_url($path) . '?' . http_build_query($query->parameters($query->page - 1) + ($book === null ? ['version' => $edition] : [])) : null,
            'nextUrl' => $query->page < $pages ? site_url($path) . '?' . http_build_query($query->parameters($query->page + 1) + ($book === null ? ['version' => $edition] : [])) : null,
        ]) ?>
        <?php endif ?>
    <?php endif ?>
    <?php if ($query->mode === 'semantic'): ?>
        <p data-semantic-status role="status" aria-live="polite"></p>
        <p data-semantic-error role="alert" hidden></p>
        <?php if ($result['hasMore']): ?>
            <a class="nav-button" data-semantic-more href="<?= esc(site_url($path) . '?' . http_build_query(
                $query->parameters($query->page + 1) + ['version' => $edition]), 'attr') ?>">Afficher quelques versets supplémentaires</a>
        <?php endif ?>
        <script src="<?= esc(base_url('js/semantic-search.js'), 'attr') ?>" defer></script>
    <?php elseif ($book === null): ?>
        <p>
            Pour explorer aussi des passages liés au sens de votre demande :
            <a class="nav-button" href="<?= esc(site_url($path) . '?' . http_build_query([
                'query' => $query->text, 'mode' => 'semantic', 'version' => $edition,
            ] + ($query->bibleBook === '' ? [] : ['book' => $query->bibleBook])), 'attr') ?>">Étendre la recherche par sens</a>
        </p>
    <?php endif ?>
    </div>
<?php endif ?>
<section>
    <h2>Modes de recherche</h2>
    <h3>Recherche textuelle : retrouver les mots</h3>
    <p>Par mots : tous les mots entiers doivent se trouver dans le même verset ou la même strophe, dans un ordre quelconque.
        La ponctuation courante est ignorée. Maximum : 32 termes ou expressions.
        Les guillemets droits conservent une expression exacte : <code>amour "vie éternelle"</code>.
        L’expression doit être contiguë, avec les espaces et la ponctuation saisis.</p>
    <p>Chaîne de caractères : recherche une portion de texte contiguë. Les caractères %, _ et les opérateurs de
        regex sont traités comme du texte, pas comme des jokers.</p>
    <p>Verbe : saisir un seul infinitif avec ses accents. Les flexions proviennent du dictionnaire existant.</p>
    <p>La combinaison casse sensible et accents insensibles reste indisponible en mode chaîne de caractères.</p>
    <?php if ($book === null): ?>
        <p>Une référence telle que « Jean 3:16 », « Jn 3.16 » ou « Ps 23 » ouvre directement
            le passage dans l’édition choisie, indépendamment du filtre de livre.
            Le filtre « Livre biblique » s’applique aux recherches textuelles et par sens.</p>
        <p>Dans le champ de recherche, des mots sont suggérés dès deux lettres.
            Utilisez les flèches puis Entrée, ou cliquez sur un mot. Échap ferme les suggestions.</p>
        <h3>Recherche par sens : explorer une idée</h3>
        <p>Décrivez un thème ou posez une question en français. Une courte sélection de l’édition choisie
            est proposée d’abord. Le bouton en fin de résultats ajoute cinq versets à chaque clic, par proximité
            décroissante. Les suggestions ne nécessitent pas les mêmes mots et peuvent être moins pertinentes.
            Les en-têtes et les notes ne sont pas recherchés.</p>
    <?php endif ?>
    <?php if ($book !== null): ?>
        <p>Un numéro de cantique permet d’accéder directement à sa lecture.</p>
        <p>Pour les références sans autorisation de republication, seuls le titre et les métadonnées disponibles
            sont recherchés. Les paroles ne sont ni stockées ni indexées. Les autres résultats portent sur les strophes autorisées.</p>
    <?php endif ?>
</section>
<?= $this->endSection() ?>
