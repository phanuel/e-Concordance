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
        foreach (config(\Config\BibleEditions::class)->sources as $edition => $source) {
            $repository = new BibleRepository(null, $edition);
            $books = $repository->books();
            $this->assertCount($source['books'], $books);
            $chapters = 0;
            $verses = 0;
            foreach ($books as $book) {
                for ($chapter = 1; $chapter <= (int) $book['chapters']; $chapter++) {
                    $chapters++;
                    $rows = $repository->chapter((int) $book['bible_book_id'], $chapter);
                    $this->assertNotEmpty($rows, $edition . '/' . $book['identifier'] . '/' . $chapter);
                    $numbers = array_map(static fn (array $row): int => (int) $row['verse'], $rows);
                    $ordered = $numbers;
                    sort($ordered, SORT_NUMERIC);
                    $this->assertSame($ordered, $numbers);
                    $xml = $repository->chapterXml((int) $book['bible_book_id'], $chapter);
                    $this->assertNotNull($xml);
                    $indexed = (new \App\Libraries\OsisChapter($xml))->verses();
                    $expected = [];
                    foreach ($rows as $row) {
                        $expected[(int) $row['verse']] = $row['text'];
                        $verses += (int) $row['verse'] > 0 ? 1 : 0;
                    }
                    $this->assertSame($expected, $indexed);
                }
                $this->get('/bible/read/' . $book['identifier'] . '?version=' . $edition)->assertStatus(200);
            }
            $this->assertSame($source['chapters'], $chapters);
            $this->assertSame($source['verses'], $verses);
        }
    }

    public function testEveryCantiqueAndWholeCollectionsRender(): void
    {
        $repository = new SongRepository();
        $db = Database::connect('tests');
        $this->get('/songs')->assertStatus(200);
        foreach (Database::connect('tests')->table('hymn_books')->get()->getResultArray() as $book) {
            $numbers = $repository->numbers((int) $book['hymn_book_id']);
            $this->assertNotEmpty($numbers);
            foreach ($numbers as $number) {
                $result = $this->get('/songs/read/' . $book['identifier'] . '/' . $number);
                $result->assertStatus(200);
                $this->assertStringNotContainsString('<script>', $result->response()->getBody());
                $song = $repository->song((int) $book['hymn_book_id'], $number);
                if ($song['lyrics_status'] === 'reference') {
                    $result->assertSee('Paroles non reproduites');
                    $this->assertSame(0, $db->table('song_verses')
                        ->where('song_id', $song['song_id'])->countAllResults());
                    $query = new SearchQuery($song['title'], 'literal', false, false, 1);
                    $matches = (new SearchEngine($db))->search($query, $book['name']);
                    $this->assertGreaterThan(0, $matches['count']);
                    $this->assertSame('1', (string) $matches['results'][0]['metadata_only']);
                }
            }
            $this->get('/songs/readall/' . $book['identifier'])->assertStatus(200);
            foreach (['index', 'index_authors_lyrics', 'index_authors_melodies', 'index_meters', 'index_csv'] as $path) {
                $this->get('/songs/' . $path . '/' . $book['identifier'])->assertStatus(200);
            }
        }
    }

    public function testSearchMatchesSelectedImportedCorpusOnActualTexts(): void
    {
        $db = Database::connect('tests');
        $engine = new SearchEngine($db);
        foreach (config(\Config\BibleEditions::class)->sources as $edition => $source) {
            foreach (['sentinelle', 'nuit', 'jaillir', 'continuel', 'Dieu'] as $word) {
                $expected = (int) $db->query(
                    "SELECT COUNT(*) AS count FROM bible_edition_verses
                     WHERE edition_id = ? AND LOWER(text) REGEXP CONCAT('^.*([[:<:]]', ?, '[[:>:]].*$)')",
                    [$edition, mb_strtolower($word, 'UTF-8')],
                )->getRowArray()['count'];
                $actual = $engine->search(new SearchQuery($word, 'and', false, true, 1), null, $edition);
                $this->assertSame($expected, $actual['count'], $edition . '/' . $word);
            }
            $verbs = $engine->search(new SearchQuery('jaillir', 'verb', false, false, 1), null, $edition);
            $this->assertGreaterThan(0, $verbs['count']);
            $terms = array_merge(['jaillir'], $verbs['forms']);
            $conditions = array_fill(0, count($terms),
                "LOWER(text) REGEXP CONCAT('^.*([[:<:]]', ?, '[[:>:]].*$)')");
            $verbCount = (int) $db->query(
                'SELECT COUNT(*) AS count FROM bible_edition_verses WHERE edition_id = ? AND ('
                . implode(' OR ', $conditions) . ')',
                array_merge([$edition], $terms),
            )->getRowArray()['count'];
            $this->assertSame($verbCount, $verbs['count']);
        }
        $this->get('/index/news')->assertStatus(200);
    }
}
