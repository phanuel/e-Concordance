<?php

use App\Libraries\SearchEngine;
use App\Libraries\SearchQuery;
use App\Models\BibleRepository;
use App\Models\SongRepository;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

final class RealDataTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $db = Database::connect('tests');
        $this->assertSame('econcordance_acceptance', $db->database, 'Use only an isolated acceptance copy.');
        $this->assertSame('', $db->DBPrefix);
    }

    public function testEveryBibleChapterContainsOrderedText(): void
    {
        $repository = new BibleRepository();
        $books = $repository->books();
        $this->assertCount(66, $books);
        foreach ($books as $book) {
            for ($chapter = 1; $chapter <= (int) $book['chapters']; $chapter++) {
                $rows = $repository->chapter((int) $book['bible_book_id'], $chapter);
                $this->assertNotEmpty($rows, $book['identifier'] . '/' . $chapter);
                $numbers = array_map(static fn (array $row): int => (int) $row['verse'], $rows);
                $ordered = $numbers;
                sort($ordered, SORT_NUMERIC);
                $this->assertSame($ordered, $numbers);
            }
            $this->get('/bible/read/' . $book['identifier'])->assertStatus(200);
        }
    }

    public function testEveryCantiqueAndWholeCollectionsRender(): void
    {
        $repository = new SongRepository();
        foreach (Database::connect('tests')->table('hymn_books')->get()->getResultArray() as $book) {
            $numbers = $repository->numbers((int) $book['hymn_book_id']);
            $this->assertNotEmpty($numbers);
            foreach ($numbers as $number) {
                $result = $this->get('/songs/read/' . $book['identifier'] . '/' . $number);
                $result->assertStatus(200);
                $this->assertStringNotContainsString('<script>', $result->response()->getBody());
            }
            $this->get('/songs/readall/' . $book['identifier'])->assertStatus(200);
            foreach (['index', 'index_authors_lyrics', 'index_authors_melodies', 'index_meters', 'index_csv'] as $path) {
                $this->get('/songs/' . $path . '/' . $book['identifier'])->assertStatus(200);
            }
        }
    }

    public function testOrdinarySearchParityWithLegacySqlOnActualTexts(): void
    {
        $db = Database::connect('tests');
        $engine = new SearchEngine($db);
        foreach (['sentinelle', 'nuit', 'jaillir', 'continuel', 'Dieu'] as $word) {
            $expected = (int) $db->query(
                "SELECT COUNT(*) AS count FROM bible_verses_v
                 WHERE LOWER(text_strict) REGEXP CONCAT('^.*([[:<:]]', ?, '[[:>:]].*$)')",
                [mb_strtolower($word, 'UTF-8')],
            )->getRowArray()['count'];
            $actual = $engine->search(new SearchQuery($word, 'and', false, true, 1));
            $this->assertSame($expected, $actual['count'], $word);
        }
        $verbs = $engine->search(new SearchQuery('jaillir', 'verb', false, false, 1));
        $this->assertGreaterThan(0, $verbs['count']);
        $terms = array_merge(['jaillir'], $verbs['forms']);
        $conditions = array_fill(0, count($terms),
            "LOWER(text_strict) REGEXP CONCAT('^.*([[:<:]]', ?, '[[:>:]].*$)')");
        $legacyVerbCount = (int) $db->query(
            'SELECT COUNT(*) AS count FROM bible_verses_v WHERE ' . implode(' OR ', $conditions),
            $terms,
        )->getRowArray()['count'];
        $this->assertSame($legacyVerbCount, $verbs['count']);
        $this->get('/index/news')->assertStatus(200);
    }
}
