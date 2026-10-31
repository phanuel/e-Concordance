<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use LogicException;

final class NewsTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $db = Database::connect('tests');
        if ($db->database !== 'econcordance_read_tests' || $db->DBPrefix !== '') {
            throw new LogicException('News tests require the dedicated econcordance_read_tests database.');
        }
        $db->table('news')->emptyTable();
    }

    public function testNewsOrderedWithFrenchDateVersionAndEscapedContent(): void
    {
        Database::connect('tests')->table('news')->insertBatch([
            ['news_id' => 1, 'date' => '2025-01-01', 'version' => null, 'content' => 'Ancienne actualité fictive.'],
            ['news_id' => 2, 'date' => '2026-02-02', 'version' => '3.0', 'content' => "Récente <script>test</script>.\nSuite fictive."],
        ]);
        $result = $this->get('/index/news');
        $result->assertStatus(200);
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $body = $result->response()->getBody();
        $this->assertStringContainsString('02 février 2026', $body);
        $this->assertStringContainsString('Version 3.0', $body);
        $this->assertMatchesRegularExpression('/Récente.*Ancienne/s', $body);
        $this->assertStringContainsString(".\nSuite fictive.", $body);
        $this->assertStringNotContainsString('<script>test</script>', $body);
    }

    public function testEmptyNewsHasExplicitEmptyState(): void
    {
        $result = $this->get('/index/news');
        $result->assertStatus(200);
        $result->assertSee('Aucune actualité pour le moment.');
    }
}
