<?php

namespace Tests\Feature;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class HomeTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testHomeAndLegacyAliasesWithoutDatabase(): void
    {
        foreach (['/', '/index', '/index/index'] as $uri) {
            $result = $this->get($uri);

            $result->assertStatus(200);
            $result->assertSee('e-Concordance', 'h1');
            $result->assertSee("La validation sur les données réelles n'est pas encore terminée.");
            $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('<html lang="fr">', $result->getBody());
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
