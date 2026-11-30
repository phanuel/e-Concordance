<?php

namespace Tests\Feature;

use App\Libraries\SearchEngine;
use App\Libraries\SearchQuery;
use App\Libraries\SemanticSearch;
use App\Libraries\SemanticSearchException;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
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
        }
        $this->get('/bible/search?query=absentfictif')->assertSee('Aucun résultat avec ces options.');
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

    public function testSemanticResultsKeepRankingEditionAndPagination(): void
    {
        $references = [];
        for ($verse = 26; $verse >= 1; $verse--) {
            $references[] = [1, 2, $verse];
        }
        $transport = function (string $text, string $edition, string $source) use ($references): string {
            $this->assertSame('christ glorifié', $text);
            $this->assertSame('darby-revisee', $edition);
            $this->assertSame(str_repeat('0', 64), $source);
            return json_encode(['references' => $references], JSON_THROW_ON_ERROR);
        };
        $engine = new SemanticSearch(Database::connect('tests'), $transport);
        $result = $engine->search(new SearchQuery('christ glorifié', 'semantic', false, false, 1),
            'darby-revisee', str_repeat('0', 64));
        $this->assertSame(26, $result['count']);
        $this->assertSame(26, (int) $result['results'][0]['verse']);
        $this->assertStringStartsWith('Révision fictive', $result['results'][0]['text']);
        $second = $engine->search(new SearchQuery('christ glorifié', 'semantic', false, false, 2),
            'darby-revisee', str_repeat('0', 64));
        $this->assertCount(1, $second['results']);
        $this->assertSame(1, (int) $second['results'][0]['verse']);
    }

    public function testSemanticResultsRejectDuplicateReferences(): void
    {
        $engine = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[1,2,1],[1,2,1]]}');
        $this->expectException(SemanticSearchException::class);
        $engine->search(new SearchQuery('thème', 'semantic', false, false, 1), 'darby', str_repeat('0', 64));
    }

    public function testSemanticResultsRejectReferencesMissingFromEdition(): void
    {
        $engine = new SemanticSearch(Database::connect('tests'),
            static fn (): string => '{"references":[[66,999,1]]}');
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

    public function testNumericSongQueryRedirectsOnlyToExistingSong(): void
    {
        $result = $this->get('/songs/search/hymnes-et-cantiques?query=3');
        $result->assertRedirectTo(site_url('songs/read/hymnes-et-cantiques/3'));
        $this->get('/songs/search/hymnes-et-cantiques?query=2')->assertStatus(422);
        $this->get('/songs/search/hymnes-et-cantiques?query=0')->assertStatus(422);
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
            'query[]=x', 'mode[]=and', 'page[]=1', 'cs[]=on', 'as=bad',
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
