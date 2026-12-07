<?php

namespace Tests\Feature;

use App\Libraries\SearchEngine;
use App\Libraries\BibleWordIndex;
use App\Libraries\SearchQuery;
use App\Libraries\SemanticSearch;
use App\Libraries\SemanticSearchException;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Events\Events;
use CodeIgniter\Database\Query;
use CodeIgniter\Cache\CacheInterface;
use Config\Database;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\SearchFixture;

final class SearchTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mockCache();
        SearchFixture::load(Database::connect('tests'));
    }

    /** @return list<array{string, bool, bool, list<int>}> */
    public static function sensitivityCases(): array
    {
        return [
            ['and', false, false, [100, 101, 102, 103]],
            ['and', false, true, [100, 101]],
            ['and', true, false, [101, 103]],
            ['and', true, true, [101]],
            ['literal', false, false, [100, 101, 102, 103]],
            ['literal', false, true, [100, 101]],
            ['literal', true, true, [101]],
        ];
    }

    #[DataProvider('sensitivityCases')]
    public function testExactCaseAndAccentCombinations(string $mode, bool $cs, bool $as, array $expected): void
    {
        $engine = new SearchEngine(Database::connect('tests'));
        $result = $engine->search(new SearchQuery('école', $mode, $cs, $as, 1));
        $this->assertSame($expected, array_map(static fn (array $row): int => (int) $row['bible_verse_id'], $result['results']));
        $this->assertSame(count($expected), $result['count']);
        $this->assertSame(count($expected), array_sum(array_column($result['bookCounts'], 'count')));
        $songs = $engine->search(new SearchQuery('école', $mode, $cs, $as, 1), 'Recueil fictif');
        $this->assertSame(count($expected), $songs['count']);
    }

    public function testWordBoundariesOrderAndNewlines(): void
    {
        $result = (new SearchEngine())->search(new SearchQuery('nuit, sentinelle!', 'and', false, true, 1));
        $this->assertSame([104, 106], array_map(static fn (array $row): int => (int) $row['bible_verse_id'], $result['results']));
        $body = SearchEngine::highlight($result['results'][0]['text'], $result['pattern']);
        $this->assertStringContainsString('<mark>nuit</mark>', $body);
        $this->assertStringContainsString('<mark>sentinelle</mark>', $body);
    }

    public function testQuotedExpressionsMatchContiguouslyWithoutChangingLiteralSearch(): void
    {
        $db = Database::connect('tests');
        foreach ([100 => 'amour vie éternelle', 101 => 'vie éternelle et amour',
            102 => 'amour vie vraiment éternelle', 103 => 'amour éternelle vie'] as $id => $text) {
            $db->table('bible_edition_verses')->where('edition_id', 'darby')->where('bible_verse_id', $id)->update(['text' => $text]);
        }
        $engine = new SearchEngine($db);
        $query = new SearchQuery('amour "vie éternelle"', 'and', false, false, 1);
        $result = $engine->search($query);
        $this->assertSame([100, 101], array_map('intval', array_column($result['results'], 'bible_verse_id')));
        $this->assertSame('<mark>amour</mark> <mark>vie éternelle</mark>',
            SearchEngine::highlight($result['results'][0]['text'], $result['pattern']));
        $this->assertSame(0, $engine->search(new SearchQuery($query->text, 'literal', false, false, 1))['count']);
        $overlap = $engine->search(new SearchQuery('vie "vie éternelle"', 'and', false, false, 1));
        $this->assertSame('amour <mark>vie éternelle</mark>',
            SearchEngine::highlight('amour vie éternelle', $overlap['pattern']));
    }

    public function testRelevanceReordersButDoesNotChangeMatchesOrHistogram(): void
    {
        $db = Database::connect('tests');
        foreach ([100 => 'longue introduction vie éternelle', 101 => 'vie éternelle',
            102 => 'éternelle vie', 103 => 'vie vraiment éternelle'] as $id => $text) {
            $db->table('bible_edition_verses')->where('edition_id', 'darby')->where('bible_verse_id', $id)->update(['text' => $text]);
        }
        $engine = new SearchEngine($db);
        $canonical = $engine->search(new SearchQuery('vie éternelle', 'and', false, false, 1));
        $ranked = $engine->search(new SearchQuery('vie éternelle', 'and', false, false, 1, '', 'relevance'));
        $this->assertSame([100, 101, 102, 103], array_map('intval', array_column($canonical['results'], 'bible_verse_id')));
        $this->assertSame([101, 100, 102, 103], array_map('intval', array_column($ranked['results'], 'bible_verse_id')));
        $this->assertSame($canonical['count'], $ranked['count']);
        $this->assertSame($canonical['bookCounts'], $ranked['bookCounts']);
    }

    public function testIndexedSearchPreservesSqlResultsIncludingStrictOptionsAndReimportedIds(): void
    {
        $db = Database::connect('tests');
        $db->table('bible_edition_verses')->where('edition_id', 'darby')->where('bible_verse_id', 113)
            ->update(['text' => "l'amour du bien-aimé e\u{0301}cole 123_code"]);
        $root = WRITEPATH . 'lexical-test-' . bin2hex(random_bytes(8));
        $index = new BibleWordIndex($root);
        $source = str_repeat('a', 64);
        try {
            foreach (['darby', 'darby-revisee'] as $edition) {
                $index->build($edition, $source, $db->table('bible_edition_verses')
                    ->where('edition_id', $edition)->get()->getResultArray());
            }
            $db->table('bible_edition_verses')->where('edition_id', 'darby')->where('bible_verse_id', 100)
                ->update(['bible_verse_id' => 9100]);
            $plain = new SearchEngine($db);
            $indexed = new SearchEngine($db, null, $index);
            foreach (['darby', 'darby-revisee'] as $edition) {
                foreach (['école', "e\u{0301}cole", 'nuit sentinelle', 'nuit "sentinelle fictive"',
                    "l'amour", 'bien-aimé', '123_code', 'absentfictif', 'paginationfictive'] as $text) {
                    foreach ([[false, false], [false, true], [true, false], [true, true]] as [$cs, $as]) {
                        $query = new SearchQuery($text, 'and', $cs, $as, 1);
                        $this->assertSame($plain->search($query, null, $edition, $source),
                            $indexed->search($query, null, $edition, $source), $edition . ': ' . $text);
                    }
                }
            }
            $query = new SearchQuery('paginationfictive', 'and', false, false, 2, 'genese', 'relevance');
            $this->assertSame($plain->search($query, null, 'darby', $source), $indexed->search($query, null, 'darby', $source));
            $this->assertSame($plain->search($query, null, 'darby', $source), $indexed->search($query, null, 'darby', 'changed-source'));
        } finally {
            foreach (['darby', 'darby-revisee'] as $edition) {
                if (! is_dir($root . '/' . $edition)) continue;
                foreach (new \DirectoryIterator($root . '/' . $edition) as $file) {
                    if ($file->isFile()) unlink($file->getPathname());
                }
                rmdir($root . '/' . $edition);
            }
            if (is_dir($root)) rmdir($root);
        }
    }

    public function testOrdinaryWordSearchMatchesLegacySqlReference(): void
    {
        $db = Database::connect('tests');
        $expected = $db->query(
            "SELECT bible_verse_id FROM bible_verses_v
             WHERE LOWER(text_strict) REGEXP CONCAT('^.*([[:<:]]', ?, '[[:>:]].*$)')
             ORDER BY global_book_id, chapter, verse",
            ['école'],
        )->getResultArray();
        $actual = (new SearchEngine($db))->search(new SearchQuery('école', 'and', false, true, 1));
        $this->assertSame(array_column($expected, 'bible_verse_id'), array_column($actual['results'], 'bible_verse_id'));
    }

    public function testLiteralSubstringTreatsWildcardsAndRegexAsText(): void
    {
        $engine = new SearchEngine();
        foreach (['100%_', '[test]+', 'a.b'] as $text) {
            $result = $engine->search(new SearchQuery($text, 'literal', false, true, 1));
            $this->assertSame(1, $result['count']);
            $this->assertSame(113, (int) $result['results'][0]['bible_verse_id']);
        }
        $this->assertSame(4, $engine->search(new SearchQuery('ÉCOLE', 'literal', false, false, 1))['count']);
        $this->assertSame(2, $engine->search(new SearchQuery('ecol', 'literal', false, true, 1))['count']);
    }

    public function testVerbInfinitiveFlexionsBoundariesAndCase(): void
    {
        $engine = new SearchEngine();
        $result = $engine->search(new SearchQuery('chanter', 'verb', false, false, 1));
        $this->assertSame([107, 108, 109, 110], array_map(static fn (array $row): int => (int) $row['bible_verse_id'], $result['results']));
        $this->assertContains('chanté', $result['forms']);
        $this->assertSame(3, $engine->search(new SearchQuery('chanter', 'verb', true, true, 1))['count']);
        $body = SearchEngine::highlight('chanté et enchante.', $result['pattern']);
        $this->assertSame('<mark>chanté</mark> et enchante.', $body);
    }

    public function testVerbFlexionsRemainAccentSensitiveEvenWhenOptionIsDisabled(): void
    {
        $db = Database::connect('tests');
        $db->table('verbs_infinitive')->insert([
            'verb_infinitive_id' => 2, 'verb' => 'tester', 'stem' => 'test',
            'model_verb_id' => 2, 'language_id' => 1,
        ]);
        $db->table('verbs_flections')->insert([
            'verb_flection_id' => 4, 'verb_infinitive_id' => 2,
            'verb_tense_id' => 1, 'person' => 1, 'ending' => 'é',
        ]);
        foreach (['testé fictif', 'teste fictif'] as $index => $text) {
            $db->table('bible_edition_verses')->insert([
                'bible_verse_id' => 400 + $index, 'bible_book_id' => 1, 'chapter' => 2,
                'edition_id' => 'darby', 'verse' => 60 + $index, 'text' => $text,
            ]);
        }
        $result = (new SearchEngine())->search(new SearchQuery('tester', 'verb', false, false, 1));
        $this->assertSame(1, $result['count']);
        $this->assertSame(400, (int) $result['results'][0]['bible_verse_id']);
    }

    public function testUnicodeNormalizationAndCaseSensitiveLiteralUppercase(): void
    {
        $engine = new SearchEngine();
        $result = $engine->search(new SearchQuery("e\u{0301}cole", 'and', false, true, 1));
        $this->assertSame(2, $result['count']);
        $result = $engine->search(new SearchQuery('École', 'literal', true, true, 1));
        $this->assertSame(1, $result['count']);
        $this->assertSame(100, (int) $result['results'][0]['bible_verse_id']);
        $this->assertSame('<mark>École</mark> et <mark>ecole</mark>.',
            SearchEngine::highlight('École et ecole.',
                $engine->search(new SearchQuery('école', 'and', false, false, 1))['pattern']));
    }

    public function testSongSearchIncludesRefrainsAndExcludesOtherLanguages(): void
    {
        $engine = new SearchEngine();
        $this->assertSame(1, $engine->search(new SearchQuery('refrain', 'and', false, true, 1), 'Recueil fictif')['count']);
        $this->assertSame(0, $engine->search(new SearchQuery('English', 'and', false, true, 1), 'Recueil fictif')['count']);
    }

    public function testPaginationCountsSizesAndStableOrderingAcrossCorpora(): void
    {
        $engine = new SearchEngine();
        $first = $engine->search(new SearchQuery('paginationfictive', 'and', false, false, 1));
        $second = $engine->search(new SearchQuery('paginationfictive', 'and', false, false, 2));
        $this->assertSame(26, $first['count']);
        $this->assertCount(25, $first['results']);
        $this->assertCount(1, $second['results']);
        $this->assertSame(226, (int) $second['results'][0]['bible_verse_id']);
        $song = $engine->search(new SearchQuery('paginationfictive', 'and', false, false, 3), 'Recueil fictif');
        $this->assertSame(26, $song['count']);
        $this->assertCount(6, $song['results']);
        $this->assertSame(21, (int) $song['results'][0]['verse']);
        $this->assertSame(1, $engine->search(new SearchQuery('paginationfictive', 'and', false, false, 1), 'Enfants fictif')['count']);
    }

    /** @return list<array{string, string, int}> */
    public static function histogramCases(): array
    {
        return [
            ['paginationfictive', 'and', 26],
            ['paginationfictive', 'literal', 26],
            ['chanter', 'verb', 4],
        ];
    }

    #[DataProvider('histogramCases')]
    public function testHistogramCountsAllPagesByBookInBiblicalOrderAndSelectedEdition(
        string $text, string $mode, int $genesisCount,
    ): void {
        $db = Database::connect('tests');
        foreach ([19 => 'paginationfictive chante', 65 => 'paginationfictive chanté'] as $book => $verseText) {
            $db->table('bible_edition_verses')->where('edition_id', 'darby')
                ->where('bible_book_id', $book)->where('chapter', 1)->where('verse', 1)
                ->update(['text' => $verseText]);
        }
        $engine = new SearchEngine($db);
        $expected = [
            ['identifier' => 'genese', 'name' => 'Genèse', 'count' => $genesisCount],
            ['identifier' => 'psaumes', 'name' => 'Psaumes', 'count' => 1],
            ['identifier' => 'jude', 'name' => 'Jude', 'count' => 1],
        ];
        $first = $engine->search(new SearchQuery($text, $mode, false, true, 1));
        $this->assertSame($expected, $first['bookCounts']);
        $this->assertSame($first['count'], array_sum(array_column($first['bookCounts'], 'count')));
        if ($first['count'] > $first['perPage']) {
            $second = $engine->search(new SearchQuery($text, $mode, false, true, 2));
            $this->assertSame($expected, $second['bookCounts']);
            $this->assertCount(3, $second['results']);
        }
        $revised = $engine->search(new SearchQuery($text, $mode, false, true, 1), null, 'darby-revisee');
        $this->assertSame([['identifier' => 'genese', 'name' => 'Genèse', 'count' => $genesisCount]], $revised['bookCounts']);
        $filtered = $engine->search(new SearchQuery($text, $mode, false, true, 1, 'psaumes'));
        $this->assertSame(1, $filtered['count']);
        $this->assertSame($expected, $filtered['bookCounts']);
        $this->assertSame('psaumes', $filtered['results'][0]['book_identifier']);
        $this->assertSame(0, $engine->search(new SearchQuery($text, $mode, false, true, 1, 'psaumes'), null, 'darby-revisee')['count']);
        $page = $first['count'] > $first['perPage'] ? 2 : 1;
        $response = $this->get('/bible/search?' . http_build_query([
            'query' => $text, 'mode' => $mode, 'as' => 'on', 'page' => $page,
        ]));
        $response->assertStatus(200);
        $response->assertSee('Histogramme des résultats par livre', 'summary');
        $html = $response->response()->getBody();
        $histogramUrl = site_url('bible/search') . '?' . http_build_query([
            'query' => $text, 'mode' => $mode, 'cs' => '', 'as' => 'on', 'page' => 1,
            'book' => 'psaumes', 'version' => 'darby',
        ]);
        $this->assertStringContainsString('href="' . esc($histogramUrl, 'attr') . '"', $html);
        $this->assertStringContainsString('>Psaumes</a></th>', $html);
        $this->assertStringContainsString('>Jude</a></th>', $html);
    }

    public function testImportedBibleTextIsSearchedAndDisplayTextIsEscaped(): void
    {
        $engine = new SearchEngine();
        $this->assertSame(1, $engine->search(new SearchQuery('marqueur', 'and', false, true, 1))['count']);
        $body = $this->get('/bible/search?query=affiché&mode=and')->response()->getBody();
        $this->assertStringContainsString('&lt;script&gt;fictif&lt;/script&gt;', $body);
        $this->assertStringContainsString('<mark>affiché</mark>', $body);
        $this->assertStringNotContainsString('<script>fictif</script>', $body);
    }

    public function testBibleHeaderResultLinksToChapterRatherThanInvalidVerseZero(): void
    {
        $body = $this->get('/bible/search?query=En-tête&mode=literal')->response()->getBody();
        $this->assertStringContainsString(esc(site_url('bible/read/genese/1'), 'attr'), $body);
        $this->assertStringNotContainsString(esc(site_url('bible/read/genese/1/0'), 'attr'), $body);
        $this->assertStringContainsString('(en-tête)', $body);
    }

    public function testInitialSearchPagesAndEmptyResult(): void
    {
        foreach (['/bible/search', '/songs/search/hymnes-et-cantiques', '/bible/search?query='] as $path) {
            $result = $this->get($path);
            $result->assertStatus(200);
            $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $result->assertSee('Modes de recherche', 'h2');
            $this->assertStringNotContainsString('search-histogram', $result->response()->getBody());
            if (str_starts_with($path, '/bible/')) {
                $this->assertMatchesRegularExpression('/<details class="search-options"\s*>/', $result->response()->getBody());
                $result->assertSeeElement('.search-examples');
                $result->assertSeeElement('input#search-query');
                $result->assertSeeElement('ul#search-suggestions');
                $this->assertStringContainsString('data-autocomplete-sources=', $result->response()->getBody());
                $this->assertStringContainsString('search-autocomplete.js', $result->response()->getBody());
            } else {
                $this->assertStringNotContainsString('data-autocomplete-root', $result->response()->getBody());
                $this->assertStringNotContainsString('search-autocomplete.js', $result->response()->getBody());
            }
        }
        $empty = $this->get('/bible/search?query=absentfictif');
        $empty->assertSee('Aucun résultat avec ces options.');
        $this->assertStringNotContainsString('search-histogram', $empty->response()->getBody());
        $song = $this->get('/songs/search/hymnes-et-cantiques?query=école');
        $this->assertStringNotContainsString('search-histogram', $song->response()->getBody());
    }

    public function testNonDefaultOptionsRemainVisibleEvenBeforeSearching(): void
    {
        foreach (['mode=literal', 'cs=on', 'as=on', 'book=jude', 'version=darby-revisee'] as $params) {
            $response = $this->get('/bible/search?' . $params);
            $response->assertStatus(200);
            $this->assertStringContainsString('<details class="search-options" open>', $response->response()->getBody());
            $response->assertSee('Options avancées — actives', 'summary');
        }
        $songs = $this->get('/songs/search/hymnes-et-cantiques')->response()->getBody();
        $this->assertStringNotContainsString('class="search-options"', $songs);
        $examples = $this->get('/bible/search?mode=semantic&cs=on&book=jude&version=darby-revisee')->response()->getBody();
        $exampleUrl = site_url('bible/search') . '?' . http_build_query([
            'query' => 'amour prochain', 'mode' => 'and', 'cs' => 'on', 'as' => '', 'page' => 1,
            'book' => 'jude', 'version' => 'darby-revisee',
        ]);
        $this->assertStringContainsString('href="' . esc($exampleUrl, 'attr') . '"', $examples);
    }

    public function testEmptyResultsOfferExplicitRelaxationWithoutLosingEditionOrBook(): void
    {
        foreach (['and', 'literal'] as $mode) {
            $params = ['query' => 'éCOLE', 'mode' => $mode, 'cs' => 'on', 'as' => 'on',
                'page' => 1, 'book' => 'genese', 'version' => 'darby-revisee'];
            $response = $this->get('/bible/search?' . http_build_query($params));
            $response->assertStatus(200);
            $response->assertSee('Aucun résultat avec ces options.');
            $response->assertSee('Rechercher sans distinction de casse ni d’accents');
            $relaxed = array_replace($params, ['cs' => '', 'as' => '']);
            $url = site_url('bible/search') . '?' . http_build_query($relaxed);
            $this->assertStringContainsString('href="' . esc($url, 'attr') . '"', $response->response()->getBody());
            $this->get('/bible/search?' . http_build_query($relaxed))->assertSee('4 correspondance(s) textuelle(s)');
        }
        $verb = $this->get('/bible/search?query=chanter&mode=verb&cs=on&as=on&book=jude');
        $verb->assertStatus(200);
        $verb->assertSee('Rechercher sans distinction de majuscules/minuscules');
        $this->assertStringNotContainsString('Rechercher sans distinction de casse ni d’accents</a>', $verb->response()->getBody());
    }

    public function testCountCacheReusesPaginationAndFiltersButSeparatesQueryOptionsAndSource(): void
    {
        $aggregates = 0;
        $listener = static function (Query $sql) use (&$aggregates): void {
            if (str_starts_with($sql->getOriginalQuery(), 'SELECT book_identifier, book_name, COUNT(*)')) {
                $aggregates++;
            }
        };
        Events::on('DBQuery', $listener);
        try {
            $engine = new SearchEngine(Database::connect('tests'), cache());
            $source = str_repeat('a', 64);
            $first = $engine->search(new SearchQuery('paginationfictive', 'and', false, false, 1), null, 'darby', $source);
            $second = $engine->search(new SearchQuery('paginationfictive', 'and', false, false, 2), null, 'darby', $source);
            $filtered = $engine->search(new SearchQuery('paginationfictive', 'and', false, false, 1, 'psaumes'), null, 'darby', $source);
            $this->assertSame(1, $aggregates);
            $this->assertSame(26, $first['count']);
            $this->assertSame($first['bookCounts'], $second['bookCounts']);
            $this->assertCount(1, $second['results']);
            $this->assertSame(0, $filtered['count']);
            $this->assertSame($first['bookCounts'], $filtered['bookCounts']);

            $plain = $engine->search(new SearchQuery('École', 'and', false, false, 1), null, 'darby', $source);
            $strict = $engine->search(new SearchQuery('École', 'and', true, true, 1), null, 'darby', $source);
            $this->assertSame(3, $aggregates);
            $this->assertSame(4, $plain['count']);
            $this->assertSame(1, $strict['count']);
            $engine->search(new SearchQuery('École', 'and', true, true, 1), null, 'darby', str_repeat('b', 64));
            $engine->search(new SearchQuery('École', 'and', true, true, 1), null, 'darby-revisee', str_repeat('b', 64));
            $this->assertSame(5, $aggregates);
            $engine->search(new SearchQuery('paginationfictive', 'and', false, false, 1), null, 'darby', $source);
            $this->assertSame(6, $aggregates);
            $missing = new SearchQuery('absentfictif', 'and', false, false, 1);
            $engine->search($missing, null, 'darby', $source);
            $this->assertSame(0, $engine->search($missing, null, 'darby', $source)['count']);
            $this->assertSame(7, $aggregates);
        } finally {
            Events::removeListener('DBQuery', $listener);
        }
    }

    public function testSemanticModeIsOnlyOfferedForBibleAndUnavailableServiceIsExplicit(): void
    {
        $bible = $this->get('/bible/search')->response()->getBody();
        $songs = $this->get('/songs/search/hymnes-et-cantiques')->response()->getBody();
        $this->assertStringContainsString('Par sens (langage naturel)', $bible);
        $this->assertStringNotContainsString('Par sens (langage naturel)', $songs);
        $this->get('/songs/search/hymnes-et-cantiques?query=thème&mode=semantic')->assertStatus(422);
        $previous = $_ENV['semantic.url'] ?? null;
        $_ENV['semantic.url'] = 'invalid';
        try {
            $result = $this->get('/bible/search?query=christ&mode=semantic');
            $result->assertStatus(503);
            $this->assertStringContainsString('temporairement indisponible', $result->response()->getBody());
        } finally {
            if ($previous === null) {
                unset($_ENV['semantic.url']);
            } else {
                $_ENV['semantic.url'] = $previous;
            }
        }
    }

    public function testLexicalSearchIsDefaultAndOffersSemanticExtensionAfterResults(): void
    {
        foreach ([
            ['query' => 'paginationfictive', 'page' => '2'],
            ['query' => 'Révision', 'mode' => 'literal', 'cs' => 'on', 'as' => 'on'],
            ['query' => 'chanter', 'mode' => 'verb'],
        ] as $params) {
            $params['version'] = 'darby-revisee';
            $response = $this->get('/bible/search?' . http_build_query($params));
            $response->assertStatus(200);
            $body = $response->response()->getBody();
            $this->assertStringContainsString('search-results--textual', $body);
            $response->assertSee('Recherche textuelle', '.search-result-label');
            $this->assertStringContainsString('correspondance(s) textuelle(s)', $body);
            $this->assertStringNotContainsString('Suggestions par sens pour', $body);
            $extensionUrl = site_url('bible/search') . '?' . http_build_query([
                'query' => $params['query'], 'mode' => 'semantic', 'version' => 'darby-revisee',
            ]);
            $this->assertStringContainsString('href="' . esc($extensionUrl, 'attr') . '"', $body);
            $this->assertGreaterThan(strpos($body, '</ol>'), strpos($body, 'Étendre la recherche par sens'));
            if (! isset($params['mode'])) {
                $this->assertStringContainsString('<option value="and" selected>', $body);
            }
        }
    }

    public function testSemanticExtensionIsAvailableForEmptyLexicalResultsButNotBeforeSearchOrForSongs(): void
    {
        $empty = $this->get('/bible/search?query=absentfictif');
        $empty->assertStatus(200);
        $empty->assertSee('Étendre la recherche par sens');
        foreach (['/bible/search', '/bible/search?query=', '/bible/search?query=x&mode=bad',
            '/songs/search/hymnes-et-cantiques?query=école'] as $path) {
            $this->assertStringNotContainsString('Étendre la recherche par sens',
                $this->get($path)->response()->getBody());
        }
    }

    public function testSemanticResultsKeepRankingEditionAndPagination(): void
    {
        $references = [];
        for ($verse = 20; $verse >= 1; $verse--) {
            $references[] = [1, 2, $verse];
        }
        $transport = function (string $text, string $edition, string $source, int $page) use ($references): string {
            $this->assertSame('christ glorifié', $text);
            $this->assertSame('darby-revisee', $edition);
            $this->assertSame(str_repeat('0', 64), $source);
            $start = $page === 1 ? 0 : 6 + ($page - 2) * 5;
            $selected = array_slice($references, $start, $page === 1 ? 6 : 5);
            return json_encode(['references' => $selected, 'scores' => array_fill(0, count($selected), 0.9),
                'start' => $start, 'has_more' => true], JSON_THROW_ON_ERROR);
        };
        $engine = new SemanticSearch(Database::connect('tests'), $transport);
        $result = $engine->search(new SearchQuery('christ glorifié', 'semantic', false, false, 1),
            'darby-revisee', str_repeat('0', 64));
        $this->assertSame(6, $result['count']);
        $this->assertSame(20, (int) $result['results'][0]['verse']);
        $this->assertStringStartsWith('Révision fictive', $result['results'][0]['text']);
        $second = $engine->search(new SearchQuery('christ glorifié', 'semantic', false, false, 2),
            'darby-revisee', str_repeat('0', 64));
        $this->assertCount(5, $second['results']);
        $this->assertSame(14, (int) $second['results'][0]['verse']);
        $this->assertSame(6, $second['start']);
        $this->assertTrue($second['hasMore']);
    }

    public function testSemanticResultsRejectDuplicateReferences(): void
    {
        $engine = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[1,2,1],[1,2,1]],"scores":[0.9,0.9],"has_more":true,"start":0}');
        $this->expectException(SemanticSearchException::class);
        $engine->search(new SearchQuery('thème', 'semantic', false, false, 1), 'darby', str_repeat('0', 64));
    }

    public function testSemanticResultsRejectReferencesMissingFromEdition(): void
    {
        $engine = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[66,999,1]],"scores":[0.9],"has_more":true,"start":0}');
        $this->expectException(SemanticSearchException::class);
        $engine->search(new SearchQuery('thème', 'semantic', false, false, 1), 'darby', str_repeat('0', 64));
    }

    public function testSemanticViewOffersOnlyProgressiveContinuationAfterResults(): void
    {
        $engine = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[1,2,3],[1,2,2]],"scores":[0.9,0.89],"has_more":true,"start":0}');
        $filtered = $engine->search(new SearchQuery('thème', 'semantic', false, false, 1),
            'darby', str_repeat('0', 64));
        $this->assertSame(2, $filtered['count']);
        $this->assertSame([3, 2], array_map('intval', array_column($filtered['results'], 'verse')));
        $html = view('search/index', [
            'book' => null, 'query' => new SearchQuery('thème', 'semantic', false, false, 1),
            'result' => $filtered, 'error' => null, 'edition' => 'darby',
            'editions' => [], 'editionInfo' => Database::connect('tests')->table('bible_editions')
                ->where('edition_id', 'darby')->get()->getRowArray(), 'path' => 'bible/search',
        ]);
        $this->assertStringContainsString('Afficher quelques versets supplémentaires', $html);
        $this->assertStringContainsString('search-results--semantic', $html);
        $this->assertStringContainsString('Suggestions par sens pour', $html);
        $this->assertStringContainsString('pas des correspondances textuelles garanties', $html);
        $this->assertStringNotContainsString('Étendre la recherche par sens', $html);
        $this->assertStringNotContainsString('search-histogram', $html);
        $this->assertStringNotContainsString('name="more"', $html);
        $this->assertStringNotContainsString('100', $html);
        $this->assertGreaterThan(strpos($html, '</ol>'), strpos($html, 'data-semantic-more'));
        $moreUrl = site_url('bible/search') . '?' . http_build_query([
            'query' => 'thème', 'mode' => 'semantic', 'cs' => '', 'as' => '',
            'page' => 2, 'version' => 'darby',
        ]);
        $this->assertStringContainsString(esc($moreUrl, 'attr'), $html);
    }

    public function testSemanticEmptySelectionStillOffersContinuation(): void
    {
        $engine = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[],"scores":[],"has_more":true,"start":0}');
        $filtered = $engine->search(new SearchQuery('thème', 'semantic', false, false, 1),
            'darby', str_repeat('0', 64));
        $this->assertSame([], $filtered['results']);
        $this->assertSame(0, $filtered['count']);
        $this->assertTrue($filtered['hasMore']);
        $finished = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[1,2,1]],"scores":[0.8],"has_more":false,"start":10}');
        $last = $finished->search(new SearchQuery('thème', 'semantic', false, false, 3),
            'darby', str_repeat('0', 64));
        $this->assertFalse($last['hasMore']);
    }

    public function testSemanticScoresMustBeNumericAndDescending(): void
    {
        $engine = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[1,2,1],[1,2,2]],"scores":[0.8,0.9],"has_more":true,"start":0}');
        $this->expectException(SemanticSearchException::class);
        $engine->search(new SearchQuery('thème', 'semantic', false, false, 1), 'darby', str_repeat('0', 64));
    }

    public function testSearchIsScopedToEditionAndPaginationAndResultsKeepIt(): void
    {
        $engine = new SearchEngine();
        $query = new SearchQuery('Révision', 'and', false, true, 1);
        $this->assertSame(0, $engine->search($query, null, 'darby')['count']);
        $this->assertGreaterThan(25, $engine->search($query, null, 'darby-revisee')['count']);
        $body = $this->get('/bible/search?query=Révision&as=on&version=darby-revisee')->response()->getBody();
        $next = site_url('bible/search') . '?' . http_build_query(
            $query->parameters(2) + ['version' => 'darby-revisee'],
        );
        $this->assertStringContainsString(esc($next, 'attr'), $body);
        $this->assertStringContainsString(esc(\App\Models\BibleRepository::url('bible/read/genese/1/1', 'darby-revisee'), 'attr'), $body);
    }

    public function testPaginationLinksRetainAllOptionsAndReachTargets(): void
    {
        $result = $this->get('/bible/search?query=paginationfictive&mode=and&cs=on&as=on');
        $result->assertStatus(200);
        $body = $result->response()->getBody();
        $url = site_url('bible/search') . '?' . http_build_query([
            'query' => 'paginationfictive', 'mode' => 'and', 'cs' => 'on', 'as' => 'on', 'page' => 2,
            'version' => 'darby',
        ]);
        $this->assertStringContainsString('rel="next" href="' . esc($url, 'attr') . '"', $body);
        $this->get('/bible/search?query=paginationfictive&mode=and&cs=on&as=on&page=2')->assertSee('Page 2 sur 2');
        $songBody = $this->get('/songs/search/hymnes-et-cantiques?query=école')->response()->getBody();
        $this->assertStringContainsString(esc(site_url('songs/read/hymnes-et-cantiques/1/10'), 'attr'), $songBody);
    }

    public function testRelevancePaginationKeepsEditionBookAndOptions(): void
    {
        $query = new SearchQuery('paginationfictive', 'and', true, true, 1, 'genese', 'relevance');
        $params = $query->parameters(1) + ['version' => 'darby-revisee'];
        $response = $this->get('/bible/search?' . http_build_query($params));
        $response->assertStatus(200);
        $html = $response->response()->getBody();
        $next = site_url('bible/search') . '?' . http_build_query($query->parameters(2) + ['version' => 'darby-revisee']);
        $this->assertStringContainsString('rel="next" href="' . esc($next, 'attr') . '"', $html);
        $this->assertStringContainsString('<option value="relevance" selected>', $html);
        $this->assertStringContainsString('<details class="search-options" open>', $html);
        $this->get('/songs/search/hymnes-et-cantiques?query=école&sort=relevance')->assertStatus(422);
    }

    public function testCopyControlsAndSpellingHelpAreLimitedToAppropriateBibleResults(): void
    {
        Database::connect('tests')->table('bible_edition_verses')->where('edition_id', 'darby')
            ->where('bible_book_id', 1)->where('chapter', 1)->where('verse', 0)
            ->update(['text' => 'école en-tête']);
        $body = $this->get('/bible/search?query=école')->response()->getBody();
        $this->assertSame(4, substr_count($body, 'data-copy-verse'));
        $this->assertStringContainsString('5 correspondance(s) textuelle(s)', $body);
        $this->assertStringContainsString('data-copy-edition=', $body);
        $this->assertStringNotContainsString('data-spelling-query=', $body);
        $empty = $this->get('/bible/search?query=absentfictif&sort=relevance&book=genese&version=darby-revisee')->response()->getBody();
        $this->assertStringContainsString('data-spelling-query="absentfictif"', $empty);
        $url = site_url('bible/search') . '?' . http_build_query([
            'query' => 'absentfictif', 'mode' => 'and', 'cs' => '', 'as' => '', 'page' => 1,
            'book' => 'genese', 'sort' => 'relevance', 'version' => 'darby-revisee',
        ]);
        $this->assertStringContainsString('data-spelling-url="' . esc($url, 'attr') . '"', $empty);
        $songs = $this->get('/songs/search/hymnes-et-cantiques?query=école')->response()->getBody();
        $this->assertStringNotContainsString('data-copy-verse', $songs);
        $this->assertStringNotContainsString('data-spelling-query=', $songs);
        $literal = $this->get('/bible/search?query=absentfictif&mode=literal')->response()->getBody();
        $this->assertStringNotContainsString('data-spelling-query=', $literal);
    }

    public function testNumericSongQueryRedirectsOnlyToExistingSong(): void
    {
        $result = $this->get('/songs/search/hymnes-et-cantiques?query=3');
        $result->assertRedirectTo(site_url('songs/read/hymnes-et-cantiques/3'));
        $this->get('/songs/search/hymnes-et-cantiques?query=2')->assertStatus(422);
        $this->get('/songs/search/hymnes-et-cantiques?query=0')->assertStatus(422);
    }

    public function testBibleReferencesOpenExistingPassagesInSelectedEdition(): void
    {
        foreach (['Genèse 1:2', 'Gn 1.2', 'GEN. 1,2', "Gene\u{0300}se 1:2"] as $reference) {
            $this->get('/bible/search?' . http_build_query([
                'query' => $reference, 'version' => 'darby-revisee', 'book' => 'jude',
            ]))->assertRedirectTo(site_url('bible/read/genese/1/2') . '?version=darby-revisee');
        }
        $this->get('/bible/search?query=Ps+1')->assertRedirectTo(site_url('bible/read/psaumes/1'));
        foreach (['Gn 0', 'Gn 4', 'Gn 1:3', 'Gn 1:0', 'Gn 1:256', 'Gn 999999999999999999'] as $reference) {
            $this->get('/bible/search?' . http_build_query(['query' => $reference]))->assertStatus(422);
        }
    }

    public function testBookFilterPreservesEditionOptionsPaginationAndSemanticExtension(): void
    {
        $response = $this->get('/bible/search?' . http_build_query([
            'query' => 'paginationfictive', 'book' => 'genese', 'version' => 'darby-revisee',
            'as' => 'on', 'cs' => 'on', 'page' => 2,
        ]));
        $response->assertStatus(200);
        $response->assertSee('Page 2 sur 2');
        $response->assertSee('Recherche limitée au livre');
        $html = $response->response()->getBody();
        $this->assertStringContainsString('<option value="genese" selected>', $html);
        $extension = site_url('bible/search') . '?' . http_build_query([
            'query' => 'paginationfictive', 'mode' => 'semantic', 'version' => 'darby-revisee', 'book' => 'genese',
        ]);
        $this->assertStringContainsString('href="' . esc($extension, 'attr') . '"', $html);
        $previous = site_url('bible/search') . '?' . http_build_query([
            'query' => 'paginationfictive', 'mode' => 'and', 'cs' => 'on', 'as' => 'on',
            'page' => 1, 'book' => 'genese', 'version' => 'darby-revisee',
        ]);
        $this->assertStringContainsString('href="' . esc($previous, 'attr') . '"', $html);
        $this->get('/songs/search/hymnes-et-cantiques?query=mot&book=genese')->assertStatus(422);
    }

    public function testSemanticBookFilterRejectsOutOfScopeReferencesAndKeepsContinuation(): void
    {
        $query = new SearchQuery('thème', 'semantic', false, false, 1, 'genese');
        $engine = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[1,2,1]],"scores":[0.9],"has_more":true,"start":0}');
        $result = $engine->search($query, 'darby-revisee', str_repeat('0', 64));
        $html = view('search/index', [
            'book' => null, 'query' => $query, 'result' => $result, 'error' => null,
            'edition' => 'darby-revisee', 'editions' => [], 'path' => 'bible/search',
            'editionInfo' => Database::connect('tests')->table('bible_editions')->where('edition_id', 'darby-revisee')->get()->getRowArray(),
        ]);
        $this->assertStringContainsString(esc(site_url('bible/search') . '?' . http_build_query(
            $query->parameters(2) + ['version' => 'darby-revisee']), 'attr'), $html);
        $this->assertStringContainsString(esc(site_url('bible/context/genese/2/1') . '?version=darby-revisee', 'attr'), $html);
        $outside = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[19,1,1]],"scores":[0.9],"has_more":false,"start":0}');
        $this->expectException(SemanticSearchException::class);
        $outside->search($query, 'darby', str_repeat('0', 64));
    }

    public function testUnknownCollectionIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('/songs/search/inconnu');
    }

    /** @return list<array{string}> */
    public static function invalidRequests(): array
    {
        return array_map(static fn (string $query): array => [$query], [
            'query[]=x', 'mode[]=and', 'page[]=1', 'cs[]=on', 'as=bad', 'more[]=on', 'more=bad',
            'sort[]=relevance', 'query=mot&sort=unknown', 'query=' . urlencode('amour "vie'),
            'book[]=genese', 'query=mot&book=inconnu', 'query=mot&book=../genese',
            'query=x&mode=bad', 'query=x&page=0', 'query=x&page=-1', 'query=x&page=1000001',
            'query=x&page=1.5', 'query=x&page=99999999999999999',
            'query=...&mode=and', 'query=chanter+nuit&mode=verb', 'query=inconnu&mode=verb',
            'query=école&mode=literal&cs=on', 'query=absentfictif&page=2',
            'query=paginationfictive&page=3', 'query=' . str_repeat('a', 501),
            'query=' . urlencode(implode(' ', array_fill(0, 33, 'mot'))),
        ]);
    }

    #[DataProvider('invalidRequests')]
    public function testInvalidRequestsReturnExplicitError(string $params): void
    {
        $result = $this->get('/bible/search?' . $params);
        $result->assertStatus(422);
        $this->assertStringContainsString('role="alert"', $result->response()->getBody());
        $this->assertStringContainsString('<details class="search-options" open>', $result->response()->getBody());
    }

    public function testCountCacheWriteFailureIsLoggedWithoutBreakingSearch(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('get')->willReturn(null);
        $cache->expects($this->once())->method('save')->willReturn(false);
        $result = (new SearchEngine(Database::connect('tests'), $cache))
            ->search(new SearchQuery('école', 'and', false, false, 1), null, 'darby', str_repeat('a', 64));
        $this->assertSame(4, $result['count']);
        $this->assertCount(4, $result['results']);
        $this->assertLogged('warning', 'Bible search count cache could not be saved for edition darby.');
    }

    public function testInputLimitIsInclusiveAndUnicodeLengthIsMeasuredInCharacters(): void
    {
        $this->assertSame(500, mb_strlen((new SearchQuery(str_repeat('é', 500), 'literal', false, true, 1))->text));
        $this->expectException(InvalidArgumentException::class);
        new SearchQuery("\xff", 'and', false, false, 1);
    }

    public function testQueryAndHighlightedTextCannotInjectHtmlOrRegex(): void
    {
        $body = $this->get('/bible/search?query=' . urlencode('<script>alert(1)</script>') . '&mode=literal')->response()->getBody();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $body);
        $result = (new SearchEngine())->search(new SearchQuery('.*', 'literal', false, true, 1));
        $this->assertSame(0, $result['count']);
        $this->assertSame('&lt;script&gt;<mark>texte</mark>&lt;/script&gt;',
            SearchEngine::highlight('<script>texte</script>', '~texte~u'));
    }
}
