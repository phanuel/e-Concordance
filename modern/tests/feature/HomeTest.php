<?php

namespace Tests\Feature;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Paths;

final class HomeTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testLocalWritableDirectoryIsUsed(): void
    {
        $expected = realpath(ROOTPATH . 'writable');
        $this->assertNotFalse($expected);
        $this->assertSame($expected, realpath((new Paths())->writableDirectory));
    }

    public function testHomeAndLegacyAliasesWithoutDatabase(): void
    {
        foreach (['/', '/index', '/index/index'] as $uri) {
            $result = $this->get($uri);

            $result->assertStatus(200);
            $result->assertSee('e-Concordance', 'h1');
            $result->assertSee('Hymnes et Cantiques');
            $result->assertSee('Cantiques pour les enfants');
            $result->assertSee('Psaume 119 v.162');
            $result->assertSee('Version de préproduction');
            $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('<html lang="fr">', $result->getBody());
            foreach ([
                'bible/search',
                'songs/readall/hymnes-et-cantiques',
                'songs/search/hymnes-et-cantiques',
                'songs/index/hymnes-et-cantiques',
                'songs/readall/cantiques-pour-les-enfants',
                'songs/search/cantiques-pour-les-enfants',
                'songs/index/cantiques-pour-les-enfants',
            ] as $path) {
                $this->assertStringContainsString(site_url($path), $result->getBody());
            }
        }
    }

    public function testUnknownPageReturnsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage("Can't find a route for 'GET: page-inconnue'.");

        $this->get('/page-inconnue');
    }

    public function testAutomaticControllerRouteIsDisabled(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage("Can't find a route for 'GET: home/index'.");

        $this->get('/home/index');
    }

    public function testUnmigratedFeatureDoesNotPretendToWork(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage("Can't find a route for 'GET: index/non-migre'.");

        $this->get('/index/non-migre');
    }
}
