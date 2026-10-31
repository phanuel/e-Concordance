<?php

namespace Tests\Feature;

use App\Models\SongIndexRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\SongReadingFixture;

final class SongIndexesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $db = Database::connect('tests');
        SongReadingFixture::load($db);
        $db->table('song_verses')->insertBatch([
            ['song_verse_id' => 7, 'song_id' => 1, 'verse' => 3, 'text' => "Été fictif.\r\nSuite exclue.", 'language_id' => 1],
            ['song_verse_id' => 8, 'song_id' => 2, 'verse' => 2, 'text' => '"Écho fictif"; cité.', 'language_id' => 1],
            ['song_verse_id' => 9, 'song_id' => 3, 'verse' => 2, 'text' => 'Étranger au recueil.', 'language_id' => 1],
        ]);
        $db->table('song_melodies')->insert([
            'song_melody_id' => 2, 'name1' => 'Écho musical', 'name2' => 'Alias',
            'author_person_id' => 2, 'remarks' => null,
        ]);
        $db->table('songs')->where('song_id', 2)->update(['song_melody_id' => 2]);
    }

    public function testAlphabeticalIndexUsesAccentsQuotesAndOnlyFirstLine(): void
    {
        $result = $this->get('/songs/index/hymnes-et-cantiques/e');
        $result->assertStatus(200);
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $body = $result->response()->getBody();
        $this->assertStringContainsString('Été fictif.', $body);
        $this->assertStringContainsString(esc('"Écho fictif"; cité.'), $body);
        $this->assertStringNotContainsString('Suite exclue', $body);
        $this->assertStringNotContainsString('Étranger au recueil', $body);
        $this->assertStringContainsString(esc(site_url('songs/read/hymnes-et-cantiques/1/3'), 'attr'), $body);
        $rows = (new SongIndexRepository(Database::connect('tests')))->incipits('Recueil fictif', 'e');
        $this->assertSame([3, 1], array_map(static fn (array $row): int => (int) $row['song_number'], $rows));
    }

    public function testDefaultAlphabetAndLegitimateEmptySelection(): void
    {
        foreach (['/songs/index/hymnes-et-cantiques', '/songs/index/hymnes-et-cantiques/a',
            '/songs/index/hymnes-et-cantiques/z'] as $path) {
            $result = $this->get($path);
            $result->assertStatus(200);
            $result->assertSee('Aucune entrée pour cette sélection.');
        }
        $body = $this->get('/songs/index/hymnes-et-cantiques/p')->response()->getBody();
        $this->assertStringContainsString('Première ligne fictive &lt;script&gt;test&lt;/script&gt;.', $body);
        $this->assertStringNotContainsString('Refrain fictif', $body);
    }

    public function testAuthorsGroupBothLyricsAuthorsAndMultipleMelodiesWithoutDuplicates(): void
    {
        $repo = new SongIndexRepository(Database::connect('tests'));
        $lyrics = $repo->authors(1, false);
        $this->assertCount(2, $lyrics);
        foreach ($lyrics as $row) {
            $this->assertSame([1, 3], $row['songs']);
        }
        $music = $repo->authors(1, true);
        $this->assertCount(1, $music);
        $this->assertSame([1, 3], $music[0]['songs']);
        $body = $this->get('/songs/index_authors_lyrics/hymnes-et-cantiques/1')->response()->getBody();
        $this->assertStringContainsString('id="author1" class="selected"', $body);
        $this->assertStringContainsString('&lt;Test&gt;', $body);
        $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('songs/index_authors_lyrics/hymnes-et-cantiques'), 'attr') . '"', $body);
        $this->get('/songs/index_authors_melodies/hymnes-et-cantiques/2')->assertStatus(200);
    }

    public function testMelodyLetterAndTargetWithAlternateName(): void
    {
        $body = $this->get('/songs/index_melodies/hymnes-et-cantiques/e/2')->response()->getBody();
        $this->assertStringContainsString('Écho musical', $body);
        $this->assertStringContainsString('Alias', $body);
        $this->assertStringContainsString('id="melody2" class="selected"', $body);
        $this->assertStringContainsString(esc(site_url('songs/read/hymnes-et-cantiques/3'), 'attr'), $body);
        $this->assertStringNotContainsString('Mélodie fictive', $body);
        $this->get('/songs/index_melodies/hymnes-et-cantiques')->assertStatus(200);
    }

    public function testMeterDefaultAndTargetAndCollectionIsolation(): void
    {
        foreach (['', '/4', '/4/1'] as $suffix) {
            $result = $this->get('/songs/index_meters/hymnes-et-cantiques' . $suffix);
            $result->assertStatus(200);
            $this->assertStringContainsString('8.8.8.8', $result->response()->getBody());
        }
        $repo = new SongIndexRepository(Database::connect('tests'));
        $this->assertSame([1, 3], $repo->meters(1, 4)[0]['songs']);
        $this->assertSame([1], $repo->meters(2, 4)[0]['songs']);
        $this->assertSame([4], $repo->meterDigits(1));
        $this->get('/songs/index_meters/hymnes-et-cantiques/3')->assertSee('Aucune entrée pour cette sélection.');
    }

    public function testCsvExactShapeQuotesEncodingAndExclusions(): void
    {
        $result = $this->get('/songs/index_csv/hymnes-et-cantiques');
        $result->assertStatus(200);
        $result->assertHeader('Content-Disposition', 'attachment; filename="hymnes-et-cantiques_index.csv"');
        $body = $result->response()->getBody();
        $this->assertStringContainsString('"Été fictif....";1;3' . "\n", $body);
        $this->assertStringContainsString('"""Écho fictif""; cité....";3;2' . "\n", $body);
        $this->assertStringNotContainsString('Refrain fictif', $body);
        $this->assertStringNotContainsString('English excluded', $body);
        $this->assertStringNotContainsString('Étranger au recueil', $body);
        foreach (explode("\n", rtrim($body, "\n")) as $line) {
            $this->assertCount(3, str_getcsv($line, ';', '"', ''));
        }
    }

    public function testReadingLinksReachIndexTargets(): void
    {
        $body = $this->get('/songs/read/hymnes-et-cantiques')->response()->getBody();
        foreach (['index_authors_lyrics/hymnes-et-cantiques/1',
            'index_authors_lyrics/hymnes-et-cantiques/2',
            'index_authors_melodies/hymnes-et-cantiques/2',
            'index_meters/hymnes-et-cantiques/4/1',
            'index_melodies/hymnes-et-cantiques/m/1'] as $path) {
            $this->assertStringContainsString(esc(site_url('songs/' . $path), 'attr'), $body);
            $this->get('/songs/' . $path)->assertStatus(200);
        }
    }

    /** @return list<array{string}> */
    public static function invalidPaths(): array
    {
        return array_map(static fn (string $path): array => [$path], [
            '/songs/index/inconnu', '/songs/index/hymnes-et-cantiques/ab',
            '/songs/index/hymnes-et-cantiques/%25', '/songs/index_authors_lyrics/hymnes-et-cantiques/999',
            '/songs/index_authors_melodies/hymnes-et-cantiques/1',
            '/songs/index_melodies/hymnes-et-cantiques/a/2',
            '/songs/index_meters/hymnes-et-cantiques/0',
            '/songs/index_meters/hymnes-et-cantiques/256',
            '/songs/index_meters/hymnes-et-cantiques/4/999',
            '/songs/index_csv/inconnu',
        ]);
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidSelectionsOrTargetsReturnNotFound(string $path): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get($path);
    }
}
