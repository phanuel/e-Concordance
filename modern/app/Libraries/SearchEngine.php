<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use Normalizer;
use RuntimeException;
use Config\BibleEditions;
use CodeIgniter\Cache\CacheInterface;

final class SearchEngine
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null, private ?CacheInterface $cache = null, private ?BibleWordIndex $index = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /** @return array{results: list<array<string, mixed>>, count: int, perPage: int, pattern: string, forms: list<string>, bookCounts: list<array{identifier: string, name: string, count: int}>} */
    public function search(SearchQuery $query, ?string $bookName = null, ?string $edition = null, ?string $source = null): array
    {
        if ($query->mode === 'semantic') {
            throw new InvalidArgumentException('La recherche par sens utilise un moteur distinct.');
        }
        if ($bookName !== null && $query->bibleBook !== '') {
            throw new InvalidArgumentException('Le filtre de livre biblique est réservé à la Bible.');
        }
        $text = Normalizer::normalize($query->text, Normalizer::FORM_C);
        if ($text === false) {
            throw new RuntimeException('Unable to normalize search input.');
        }
        $words = $query->mode !== 'literal';
        $forms = [];
        $accentsSensitive = $query->accentsSensitive;
        if ($words) {
            $terms = SearchText::terms($text);
        } else {
            if (trim($text) === '') {
                throw new InvalidArgumentException('Saisissez un texte à rechercher.');
            }
            $terms = [$text];
        }
        if ($query->mode === 'verb') {
            if (count($terms) !== 1) {
                throw new InvalidArgumentException("Ce mode de recherche n'accepte qu'un seul terme à la fois.");
            }
            $infinitive = $query->caseSensitive ? $terms[0] : mb_strtolower($terms[0], 'UTF-8');
            $rows = $this->db->query(
                'SELECT DISTINCT stem, ending FROM verbs_flections_v
                 WHERE CONVERT(verb USING utf8mb4) COLLATE utf8mb4_bin = ?
                 ORDER BY LENGTH(ending) DESC, stem, ending',
                [$infinitive],
            )->getResultArray();
            if ($rows === []) {
                throw new InvalidArgumentException("Verbe inconnu. Saisissez sa forme infinitive avec ses accents.");
            }
            $forms = array_values(array_unique(array_map(
                static fn (array $row): string => $row['stem'] . $row['ending'],
                $rows,
            )));
            $terms = array_values(array_unique(array_merge([$infinitive], $forms)));
            $accentsSensitive = true;
        }

        $table = $bookName === null
            ? '(SELECT v.*, b.global_book_id, b.identifier AS book_identifier, b.abbreviation AS book_abbreviation,
                    b.name AS book_name
                FROM bible_edition_verses v JOIN bible_edition_books b
                ON b.edition_id = v.edition_id AND b.bible_book_id = v.bible_book_id) AS corpus'
            : "(SELECT v.hymn_book_name, v.song_number, v.verse, v.text, v.language_abbreviation, 0 AS metadata_only
                FROM song_verses_v v JOIN hymn_books h ON h.name = v.hymn_book_name
                JOIN songs s ON s.hymn_book_id = h.hymn_book_id AND s.song_number = v.song_number
                WHERE s.lyrics_status != 'reference'
                UNION ALL
                SELECT h.name AS hymn_book_name, s.song_number, 1 AS verse, s.metadata_text AS text,
                    'FR' AS language_abbreviation, 1 AS metadata_only
                FROM songs s JOIN hymn_books h ON h.hymn_book_id = s.hymn_book_id
                WHERE s.lyrics_status != 'legacy') AS corpus";
        $field = 'text';
        $field = $query->caseSensitive ? $field : 'LOWER(' . $field . ')';
        $field = 'CONVERT(' . $field . ' USING utf8mb4) COLLATE utf8mb4_bin';
        $clauses = [];
        $params = [];
        $patterns = [];
        $sqlPatterns = [];
        foreach ($terms as $term) {
            $patterns[] = SearchText::pattern($term, $accentsSensitive);
            $sqlTerm = $query->caseSensitive ? $term : mb_strtolower($term, 'UTF-8');
            $pattern = SearchText::pattern($sqlTerm, $accentsSensitive);
            $sqlPatterns[] = $pattern;
            $clauses[] = $field . ' REGEXP ?';
            $params[] = $words ? '[[:<:]](' . $pattern . ')[[:>:]]' : $pattern;
        }
        if ($query->mode === 'verb') {
            $clauses = [$field . ' REGEXP ?'];
            $params = ['[[:<:]](' . implode('|', $sqlPatterns) . ')[[:>:]]'];
        }
        $where = '(' . implode($query->mode === 'verb' ? ' OR ' : ' AND ', $clauses) . ')';
        if ($bookName === null && $query->mode === 'and' && $source !== null && $this->index !== null) {
            $candidates = $this->index->candidates($edition ?? config(BibleEditions::class)->defaultEdition, $source, $terms);
            if ($candidates !== null) {
                $where = $candidates === [] ? '0 = 1' : 'CASE WHEN ((bible_book_id * 256 + chapter) * 256 + verse) IN ('
                    . implode(',', array_fill(0, count($candidates), '?')) . ') THEN ' . $where . ' ELSE 0 END';
                $params = $candidates === [] ? [] : array_merge($candidates, $params);
            }
        }
        if ($bookName !== null) {
            $where .= " AND hymn_book_name = ? AND language_abbreviation = 'FR'";
            $params[] = $bookName;
        } else {
            $where .= ' AND edition_id = ?';
            $params[] = $edition ?? config(BibleEditions::class)->defaultEdition;
        }
        $bookCounts = [];
        if ($bookName === null) {
            $cacheKey = 'bible-search-counts-' . ENVIRONMENT . '-' . ($edition ?? config(BibleEditions::class)->defaultEdition);
            $fingerprint = $this->cache !== null && $source !== null
                ? hash('sha256', json_encode([$source, $query->mode, $where, $params], JSON_THROW_ON_ERROR)) : null;
            $cached = $fingerprint === null ? null : $this->cache->get($cacheKey);
            if (is_array($cached) && ($cached['fingerprint'] ?? null) === $fingerprint && is_array($cached['groups'] ?? null)) {
                $groups = $cached['groups'];
            } else {
                $groups = $this->db->query(
                    'SELECT book_identifier, book_name, COUNT(*) AS count FROM ' . $table . ' WHERE ' . $where
                    . ' GROUP BY global_book_id, bible_book_id, book_identifier, book_name ORDER BY global_book_id, bible_book_id',
                    $params,
                )->getResultArray();
                if ($fingerprint !== null && ! $this->cache->save($cacheKey,
                    ['fingerprint' => $fingerprint, 'groups' => $groups], 300)) {
                    log_message('warning', 'Bible search count cache could not be saved for edition {edition}.', ['edition' => $edition]);
                }
            }
            foreach ($groups as $group) {
                $bookCounts[] = ['identifier' => $group['book_identifier'], 'name' => $group['book_name'], 'count' => (int) $group['count']];
            }
            $count = array_sum(array_column(array_filter($bookCounts,
                static fn (array $row): bool => $query->bibleBook === '' || $row['identifier'] === $query->bibleBook), 'count'));
            if ($query->bibleBook !== '') {
                $where .= ' AND book_identifier = ?';
                $params[] = $query->bibleBook;
            }
        } else {
            $count = (int) $this->db->query('SELECT COUNT(*) AS count FROM ' . $table . ' WHERE ' . $where, $params)
                ->getRowArray()['count'];
        }
        $perPage = $bookName === null ? 25 : 10;
        if ($query->page > max(1, (int) ceil($count / $perPage))) {
            throw new InvalidArgumentException('Cette page de résultats n’existe pas.');
        }
        $order = $bookName === null ? 'global_book_id, chapter, verse, bible_verse_id' : 'song_number, verse, metadata_only';
        $orderParams = [];
        if ($bookName === null && $query->sort === 'relevance') {
            $phrase = $query->mode === 'verb' ? $query->text : implode(' ', $terms);
            $phrase = $query->caseSensitive ? $phrase : mb_strtolower($phrase);
            $order = '(' . $field . ' REGEXP ?) DESC, CHAR_LENGTH(text), ' . $order;
            $orderParams[] = $words ? '[[:<:]](' . SearchText::pattern($phrase, $accentsSensitive) . ')[[:>:]]'
                : SearchText::pattern($phrase, $accentsSensitive);
        }
        $results = $this->db->query(
            'SELECT * FROM ' . $table . ' WHERE ' . $where . ' ORDER BY ' . $order
            . ' LIMIT ' . $perPage . ' OFFSET ' . (($query->page - 1) * $perPage),
            array_merge($params, $orderParams),
        )->getResultArray();
        usort($patterns, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $pattern = '(' . implode('|', $patterns) . ')';
        if ($words) {
            $pattern = '(?<![\p{L}\p{N}_])' . $pattern . '(?![\p{L}\p{N}_])';
        }

        return [
            'results' => $results, 'count' => $count, 'perPage' => $perPage,
            'pattern' => '~' . $pattern . '~u' . ($query->caseSensitive ? '' : 'i'), 'forms' => $forms,
            'bookCounts' => $bookCounts,
        ];
    }

    public static function highlight(string $text, string $pattern): string
    {
        $matched = preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
        if ($matched === false) {
            throw new RuntimeException('Unable to highlight search results: ' . preg_last_error_msg());
        }
        $html = '';
        $offset = 0;
        foreach ($matches[0] as [$match, $position]) {
            $html .= esc(substr($text, $offset, $position - $offset)) . '<mark>' . esc($match) . '</mark>';
            $offset = $position + strlen($match);
        }

        return $html . esc(substr($text, $offset));
    }
}
