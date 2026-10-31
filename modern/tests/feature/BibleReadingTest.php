<?php

namespace Tests\Feature;

use App\Models\BibleRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\BibleReadingFixture;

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
            'SELECT * FROM bible_verses_v WHERE bible_book_id = ? AND chapter = ? ORDER BY verse, bible_verse_id',
            [1, 1],
        )->getResultArray();

        $this->assertSame($expected, (new BibleRepository($db))->chapter(1, 1));
        $this->assertCount(3, $expected);
    }

    public function testTargetVerseHasStableAnchorAndChapterCanonical(): void
    {
        $result = $this->get('/bible/read/genese/1/2');
        $result->assertStatus(200);
        $body = $result->response()->getBody();
        $this->assertStringContainsString('id="verse2" class="verse selected"', $body);
        $this->assertStringNotContainsString('id="verse1" class="verse selected"', $body);
        $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('bible/read'), 'attr') . '"', $body);
        $this->assertStringContainsString(esc(base_url('js/bible-reading.js'), 'attr'), $body);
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
        Database::connect('tests')->table('bible_books')->emptyTable();

        $result = $this->get('/bible');
        $result->assertStatus(503);
        $result->assertSee('Contenu indisponible', 'h1');
    }
}
