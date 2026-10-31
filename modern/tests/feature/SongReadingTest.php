<?php

namespace Tests\Feature;

use App\Models\SongRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\SongReadingFixture;

final class SongReadingTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        SongReadingFixture::load(Database::connect('tests'));
    }

    public function testDefaultAliasesAndRefrainOrder(): void
    {
        foreach (['/songs/read/hymnes-et-cantiques', '/songs/read/hymnes-et-cantiques/1'] as $uri) {
            $result = $this->get($uri);
            $result->assertStatus(200);
            $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $body = $result->response()->getBody();
            $this->assertMatchesRegularExpression('/id="verse1".*id="verse0".*id="verse2"/s', $body);
            $this->assertStringContainsString('refrain :</a>', $body);
            $this->assertStringNotContainsString('English excluded', $body);
            $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('songs/read/hymnes-et-cantiques'), 'attr') . '"', $body);
            $this->assertStringContainsString('<title>Première ligne fictive &lt;script&gt;test&lt;/script&gt;. ...', $body);
        }
    }

    public function testDynamicNavigationHandlesGapsAndDifferentCollections(): void
    {
        $body = $this->get('/songs/read/hymnes-et-cantiques/1')->response()->getBody();
        $this->assertStringContainsString('rel="next" href="' . esc(site_url('songs/read/hymnes-et-cantiques/3'), 'attr') . '"', $body);
        $this->assertStringNotContainsString('rel="prev"', $body);
        $last = $this->get('/songs/read/hymnes-et-cantiques/3')->response()->getBody();
        $this->assertStringNotContainsString('rel="next"', $last);
        $this->assertStringContainsString('rel="prev"', $last);
        $child = $this->get('/songs/read/cantiques-pour-les-enfants')->response()->getBody();
        $this->assertStringContainsString('Texte enfants fictif.', $child);
        $this->assertStringNotContainsString('rel="next"', $child);
        $this->assertStringNotContainsString('Refrain fictif.', $child);
    }

    public function testMetadataEscapingAndNewlines(): void
    {
        $body = $this->get('/songs/read/hymnes-et-cantiques')->response()->getBody();
        foreach (['Auteur &lt;Test&gt;', 'Second Auteur', '(1800 - ?)', '(? - 1900)', '8.8.8.8',
            'Mélodie fictive', 'Autre mélodie', 'Note musicale.', "Remarque fictive.\nSuite.",
            "Deuxième strophe fictive.\nSuite.", 'fichier à transférer'] as $expected) {
            $this->assertStringContainsString($expected, $body);
        }
        $this->assertStringNotContainsString('<script>test</script>', $body);
    }

    public function testRefrainCanBeTargeted(): void
    {
        $body = $this->get('/songs/read/hymnes-et-cantiques/1/0')->response()->getBody();
        $this->assertStringContainsString('id="verse0" class="verse selected"', $body);
        $this->assertStringContainsString(esc(base_url('js/song-reading.js'), 'attr'), $body);
    }

    public function testPartitionLinkAppearsOnlyAfterTransfer(): void
    {
        $directory = FCPATH . 'pdf';
        $created = ! is_dir($directory);
        if ($created) {
            $this->assertTrue(mkdir($directory));
        }
        $filename = 'test-' . bin2hex(random_bytes(8)) . '.pdf';
        $path = $directory . '/' . $filename;
        try {
            Database::connect('tests')->table('songs')->where('song_id', 1)->update(['pdf_file' => $filename]);
            $missing = $this->get('/songs/read/hymnes-et-cantiques')->response()->getBody();
            $this->assertStringContainsString('fichier à transférer', $missing);
            $this->assertStringNotContainsString('Partition (PDF)', $missing);
            $this->assertNotFalse(file_put_contents($path, "%PDF-1.4\n"));
            config(\Config\App::class)->baseURL = 'https://preproduction.example.test/e-concordance/';
            $available = $this->get('/songs/read/hymnes-et-cantiques')->response()->getBody();
            $this->assertStringContainsString(
                '<a href="' . esc(base_url('pdf/' . $filename), 'attr') . '">Partition (PDF)</a>',
                $available,
            );
            $this->assertStringNotContainsString('fichier à transférer', $available);
            unlink($path);
            clearstatcache();
            $removed = $this->get('/songs/read/hymnes-et-cantiques')->response()->getBody();
            $this->assertStringContainsString('fichier à transférer', $removed);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
            if ($created) {
                rmdir($directory);
            }
        }

    }

    public function testInvalidPartitionReferenceHasNoLink(): void
    {
        Database::connect('tests')->table('songs')->where('song_id', 1)->update(['pdf_file' => '../outside.pdf']);
        $body = $this->get('/songs/read/hymnes-et-cantiques')->response()->getBody();
        $this->assertStringContainsString('fichier à transférer', $body);
        $this->assertStringNotContainsString('outside.pdf', $body);
        $this->assertStringNotContainsString('Partition (PDF)', $body);
    }

    public function testNoPartitionReferenceHasNoTransferNotice(): void
    {
        Database::connect('tests')->table('songs')->where('song_id', 1)->update(['pdf_file' => null]);
        $body = $this->get('/songs/read/hymnes-et-cantiques')->response()->getBody();
        $this->assertStringNotContainsString('fichier à transférer', $body);
        $this->assertStringNotContainsString('Partition (PDF)', $body);
    }

    public function testWholeBookAliasesAndUniqueAnchors(): void
    {
        foreach (['readall', 'readAll'] as $path) {
            $result = $this->get('/songs/' . $path . '/hymnes-et-cantiques/3/1');
            $result->assertStatus(200);
            $body = $result->response()->getBody();
            $this->assertStringContainsString('id="song1-verse1"', $body);
            $this->assertStringContainsString('id="song3-verse1" class="verse selected"', $body);
            $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('songs/readall/hymnes-et-cantiques'), 'attr') . '"', $body);
            $this->assertSame(1, substr_count($body, 'id="song1-verse1"'));
        }
        $this->assertStringContainsString('id="song3" class="selected"', $this->get('/songs/readall/hymnes-et-cantiques/3')->response()->getBody());
        $this->get('/songs/readall/hymnes-et-cantiques')->assertStatus(200);
    }

    public function testRepositoryUsesRealViewAndFrenchFilter(): void
    {
        $repository = new SongRepository(Database::connect('tests'));
        $this->assertSame([1, 3], $repository->numbers(1));
        $verses = $repository->verses('Recueil fictif', 1);
        $this->assertSame([1, 0, 2], array_map(static fn (array $row): int => (int) $row['verse'], $verses));
    }

    /** @return list<array{string}> */
    public static function invalidPaths(): array
    {
        return array_map(static fn (string $path): array => [$path], [
            '/songs/read/inconnu', '/songs/read/hymnes-et-cantiques/0',
            '/songs/read/hymnes-et-cantiques/2', '/songs/read/hymnes-et-cantiques/65536',
            '/songs/read/hymnes-et-cantiques/abc', '/songs/read/hymnes-et-cantiques/1/3',
            '/songs/read/hymnes-et-cantiques/1/256', '/songs/readall/hymnes-et-cantiques/2',
            '/songs/readall/hymnes-et-cantiques/3/0',
        ]);
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidTargetsReturnNotFound(string $path): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get($path);
    }

    public function testEmptyCollectionAndMissingFrenchTextAreUnavailable(): void
    {
        $this->get('/songs/readall/vide')->assertStatus(503);
        Database::connect('tests')->table('song_verses')->where('song_id', 2)->delete();
        $this->get('/songs/read/hymnes-et-cantiques/3')->assertStatus(503);
        $this->get('/songs/readall/hymnes-et-cantiques')->assertStatus(503);
    }
}
