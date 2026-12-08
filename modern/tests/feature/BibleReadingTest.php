<?php

namespace Tests\Feature;

use App\Models\BibleRepository;
use App\Models\StudyNoteRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\BibleReadingFixture;
use App\Libraries\BibleImporter;
use App\Libraries\SearchEngine;
use App\Libraries\SearchQuery;
use RuntimeException;

final class BibleReadingTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        BibleReadingFixture::load(Database::connect('tests'));
    }

    public function testIndexAndAliasGroupAndOrderBooks(): void
    {
        foreach (['/bible', '/bible/index'] as $uri) {
            $result = $this->get($uri);
            $result->assertStatus(200);
            $result->assertSee('Ancien Testament', 'h2');
            $result->assertSee('Nouveau Testament', 'h2');
            $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');

            $body = $result->response()->getBody();
            $this->assertStringContainsString(esc(site_url('bible/read/genese'), 'attr'), $body);
            $this->assertMatchesRegularExpression('/Genèse.*Psaumes.*Nouveau Testament.*Matthieu.*Jude/s', $body);
        }
    }

    public function testDefaultChapterAndAliasesHaveSameVersesAndCanonical(): void
    {
        foreach (['/bible/read', '/bible/read/genese', '/bible/read/genese/1'] as $uri) {
            $result = $this->get($uri);
            $result->assertStatus(200);
            $result->assertSee('Genèse 1', 'h1');
            $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $result->assertHeader('X-Offline-Cacheable', 'public');
            $body = $result->response()->getBody();
            $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('bible/read'), 'attr') . '"', $body);
            $this->assertStringContainsString('rel="next" href="' . esc(site_url('bible/read/genese/2'), 'attr') . '"', $body);
            $this->assertStringNotContainsString('rel="prev"', $body);
            $this->assertMatchesRegularExpression('/En-tête fictif.*id="verse1".*id="verse2"/s', $body);
            $this->assertStringNotContainsString('id="verse0"', $body);
        }
    }

    public function testRepositoryMatchesOrderedViewRows(): void
    {
        $db = Database::connect('tests');
        $expected = $db->query(
            'SELECT * FROM bible_edition_verses WHERE edition_id = ? AND bible_book_id = ? AND chapter = ? ORDER BY verse, bible_verse_id',
            ['darby', 1, 1],
        )->getResultArray();

        $this->assertSame($expected, (new BibleRepository($db))->chapter(1, 1));
        $this->assertCount(3, $expected);
    }

    public function testTargetVerseHasStableAnchorAndChapterCanonical(): void
    {
        $result = $this->get('/bible/read/genese/1/2');
        $result->assertStatus(200);
        $body = $result->response()->getBody();
        $this->assertStringContainsString('id="verse2" class="verse selected verse-number"', $body);
        $this->assertStringNotContainsString('id="verse1" class="verse selected verse-number"', $body);
        $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('bible/read'), 'attr') . '"', $body);
        $this->assertStringContainsString(esc(base_url('js/bible-reading.js'), 'attr'), $body);
        $this->assertStringContainsString('rel="manifest"', $body);
        $this->assertStringContainsString('id="save-offline-chapter"', $body);
    }

    public function testOpeningAnAnnotatedNoteShowsOnlyItsOwnersPassage(): void
    {
        $db = Database::connect('tests');
        $repository = new StudyNoteRepository($db);
        $uuid = '00000000-0000-4000-8000-000000000001';
        $now = date('Y-m-d H:i:s');
        $db->transBegin();
        try {
            foreach (['autre', 'lecteur'] as $name) {
                $db->table('study_users')->insert([
                    'email' => $name . '@example.test', 'password_hash' => 'unused',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $userId = (int) $db->insertID();
                $repository->save($userId, $uuid, 'passage', 'Note ' . $name, 'Observation ' . $name, [[
                    'edition_id' => 'darby', 'book_identifier' => 'genese', 'chapter' => 1,
                    'start_verse' => 1, 'end_verse' => 1, 'start_offset' => 0, 'end_offset' => 5,
                    'excerpt' => 'Extrait ' . $name,
                ]]);
            }

            $this->withSession(['study_user_id' => $userId]);
            $this->get('/notes')->assertSeeLink('Note lecteur', '[href=' . site_url('notes/' . $uuid) . ']');
            $note = $this->get('/notes/' . $uuid);
            $note->assertStatus(200);
            $note->assertSee('Note lecteur', 'h1');
            $note->assertSee('Observation lecteur', 'textarea');
            $note->assertSee('Extrait lecteur', 'blockquote');
            $note->assertDontSee('Extrait autre');
        } finally {
            $db->transRollback();
        }
    }

    public function testTextAndHeadingsAreEscapedWithoutLosingCharacters(): void
    {
        $body = $this->get('/bible/read')->response()->getBody();
        $this->assertStringContainsString('&lt;script&gt;', $body);
        $this->assertStringContainsString('&amp; [note].', $body);
        $this->assertStringContainsString('&lt;b&gt;En-tête fictif&lt;/b&gt;', $body);
        $this->assertStringNotContainsString('<script>alert(', $body);
        $this->assertStringNotContainsString('<b>En-tête', $body);
    }

    public function testOtherChapterPreservesAccentsAndNewlines(): void
    {
        $result = $this->get('/bible/read/genese/2/1');
        $result->assertStatus(200);
        $body = $result->response()->getBody();
        $this->assertStringContainsString("été.\nSuite fictive.", $body);
        $this->assertStringContainsString('rel="prev" href="' . esc(site_url('bible/read/genese/1'), 'attr') . '"', $body);
        $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('bible/read/genese/2'), 'attr') . '"', $body);
        $this->assertStringContainsString('aria-current="page">2</a>', $body);
    }

    public function testInlineContextIsBoundedToFiveVersesOfSameChapterAndEdition(): void
    {
        $db = Database::connect('tests');
        for ($verse = 2; $verse <= 7; $verse++) {
            $db->table('bible_edition_verses')->insert([
                'edition_id' => 'darby', 'bible_book_id' => 1, 'chapter' => 2,
                'verse' => $verse, 'text' => 'Contexte fictif ' . $verse,
            ]);
        }
        foreach ([1 => [1, 2, 3], 4 => [2, 3, 4, 5, 6], 7 => [5, 6, 7]] as $target => $expected) {
            $response = $this->get('/bible/context/genese/2/' . $target);
            $response->assertStatus(200);
            $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $html = $response->response()->getBody();
            preg_match_all('/<li value="(\d+)"/', $html, $matches);
            $this->assertSame($expected, array_map('intval', $matches[1]));
            $this->assertStringContainsString('value="' . $target . '" class="search-context-current" aria-current="true"', $html);
        }
        $revised = $this->get('/bible/context/genese/1/1?version=darby-revisee');
        $revised->assertStatus(200);
        $html = $revised->response()->getBody();
        $this->assertStringContainsString('Révision fictive', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('En-tête', $html);
    }

    public function testInlineContextRejectsMissingVerse(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('/bible/context/genese/1/3');
    }

    public function testSingleChapterBookAndPsalmTitles(): void
    {
        $this->get('/bible/read/jude')->assertSee('Jude', 'h1');
        $this->assertStringNotContainsString('rel="next"', $this->get('/bible/read/jude')->getBody());
        $this->get('/bible/read/psaumes')->assertSee('Psaume 1', 'h1');
    }

    /** @return list<array{string}> */
    public static function invalidPaths(): array
    {
        return [
            ['/bible/read/inconnu'],
            ['/bible/read/genese/0'],
            ['/bible/read/genese/4'],
            ['/bible/read/genese/999999999999999999999'],
            ['/bible/read/genese/-1'],
            ['/bible/read/genese/abc'],
            ['/bible/read/genese/1/0'],
            ['/bible/read/genese/1/3'],
            ['/bible/read/genese/1/256'],
            ['/bible/read/genese/1/1/extra'],
        ];
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidReadingRequestsAreNotFound(string $uri): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->get($uri);
    }

    public function testMissingDataForExistingChapterIsUnavailable(): void
    {
        $result = $this->get('/bible/read/genese/3');
        $result->assertStatus(503);
        $result->assertSee('Contenu indisponible', 'h1');
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function testEmptyIndexIsUnavailable(): void
    {
        Database::connect('tests')->table('bible_editions')->where('edition_id', 'darby')->delete();

        $result = $this->get('/bible');
        $result->assertStatus(503);
        $result->assertSee('Contenu indisponible', 'h1');
    }

    public function testEditionSelectionIsPreservedByReadingNavigationAndCanonical(): void
    {
        $body = $this->get('/bible/read/genese/1/2?version=darby-revisee')->response()->getBody();
        $this->assertStringContainsString('Révision fictive', $body);
        foreach (['bible', 'bible/search', 'bible/read/genese/2', 'bible/read/genese/1/1'] as $path) {
            $this->assertStringContainsString(esc(BibleRepository::url($path, 'darby-revisee'), 'attr'), $body);
        }
        $this->assertStringContainsString(
            'data-offline-url="' . esc(BibleRepository::url('bible/read/genese/1', 'darby-revisee'), 'attr') . '"',
            $body,
        );
        $this->assertStringContainsString('rel="canonical" href="' . esc(BibleRepository::url('bible/read', 'darby-revisee'), 'attr') . '"', $body);
        $index = $this->get('/bible?version=darby-revisee')->response()->getBody();
        $this->assertStringContainsString(esc(BibleRepository::url('bible/read/genese', 'darby-revisee'), 'attr'), $index);
    }

    public function testUnknownEditionIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('/bible/read?version=inconnue');
    }

    public function testMissingEditionDoesNotFallBackToAnotherText(): void
    {
        Database::connect('tests')->table('bible_editions')->where('edition_id', 'darby-revisee')->delete();
        $this->get('/bible/read?version=darby-revisee')->assertStatus(503);
        $this->get('/bible/search?query=Texte&version=darby-revisee')->assertStatus(503);
    }

    public function testOsisImportIsRepeatableIsolatedAndRejectsIncompleteReplacement(): void
    {
        $xml = '<osis xmlns="http://www.bibletechnologies.net/2003/OSIS/namespace"><osisText osisIDWork="Fixture">'
            . '<header><work osisWork="Fixture"><rights>Éditeur fictif</rights></work></header>'
            . '<div type="bookGroup"><div type="book" osisID="Gen"><title type="main">Genèse fictive</title>'
            . '<chapter osisID="Gen.1"><p><verse sID="Gen.1.1" osisID="Gen.1.1" n="1"/>'
            . 'nouveautefictive<note n="a">noteseulefictive</note>.'
            . '<verse eID="Gen.1.1"/> <verse sID="Gen.1.2" osisID="Gen.1.2" n="2"/>'
            . 'Suite fictive.<verse eID="Gen.1.2"/></p></chapter></div></div></osisText></osis>';
        $metadata = config(\Config\BibleEditions::class)->sources['darby'];
        $metadata = array_replace($metadata, ['work' => 'Fixture', 'books' => 1, 'chapters' => 1, 'verses' => 2]);
        $db = Database::connect('tests');
        $other = (new BibleRepository($db, 'darby-revisee'))->chapter(1, 1);
        $importer = new BibleImporter($db);
        $expected = ['books' => 1, 'chapters' => 1, 'verses' => 2];
        $this->assertSame($expected, $importer->import('darby', $xml, $metadata));
        $this->assertSame($expected, $importer->import('darby', $xml, $metadata));
        $this->assertSame($other, (new BibleRepository($db, 'darby-revisee'))->chapter(1, 1));
        $engine = new SearchEngine($db);
        $this->assertSame(1, $engine->search(new SearchQuery('nouveautefictive', 'and', false, true, 1))['count']);
        $this->assertSame(0, $engine->search(new SearchQuery('noteseulefictive', 'and', false, true, 1))['count']);
        $body = $this->get('/bible/read')->response()->getBody();
        $this->assertStringContainsString('noteseulefictive', $body);
        $this->assertStringContainsString('id="note1"', $body);
        $before = (new BibleRepository($db))->chapter(1, 1);
        try {
            $importer->import('darby', $xml, array_replace($metadata, ['verses' => 3]));
            $this->fail('An incomplete import must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('count mismatch', $exception->getMessage());
        }
        $this->assertSame($before, (new BibleRepository($db))->chapter(1, 1));
    }
}
