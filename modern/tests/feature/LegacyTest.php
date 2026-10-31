<?php

namespace Tests\Feature;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class LegacyTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /** @return list<array{string, string}> */
    public static function redirects(): array
    {
        return [
            ['/bible/index.php', 'bible/search'],
            ['/contact.php', 'index/contact'],
            ['/hymnes-et-cantiques', 'songs/index/hymnes-et-cantiques'],
            ['/cantiques-enfants', 'songs/index/cantiques-pour-les-enfants'],
            ['/hymnes-et-cantiques/index.php?page=hetc', 'songs/search/hymnes-et-cantiques'],
            ['/cantiques-enfants/index.php?page=cpe', 'songs/search/cantiques-pour-les-enfants'],
            ['/hymnes-et-cantiques/index.php?page=index-paroles&lettre=E', 'songs/index/hymnes-et-cantiques/e'],
            ['/cantiques-enfants/index.php?page=index-paroles', 'songs/index/cantiques-pour-les-enfants'],
            ['/hymnes-et-cantiques/index.php?page=index-melodies&lettre=M', 'songs/index_melodies/hymnes-et-cantiques/m'],
            ['/hymnes-et-cantiques/index.php?page=index-metres&chiffres=4', 'songs/index_meters/hymnes-et-cantiques/4'],
            ['/cantiques-enfants/index.php?page=cantique&no=003', 'songs/read/cantiques-pour-les-enfants/3'],
            ['/hymnes-et-cantiques/index.php?page=cantique', 'songs/read/hymnes-et-cantiques'],
            ['/hymnes-et-cantiques/index.php?page=unknown', 'songs/index/hymnes-et-cantiques'],
            ['/hymnes-et-cantiques/partitions_pdf/test.pdf', 'pdf/test.pdf'],
            ['/cantiques-enfants/index.php?partition=test.pdf', 'pdf/test.pdf'],
            ['/old_urls_redirect/bible.php', 'bible/search'],
            ['/old_urls_redirect/hetc.php?page=cantique&no=1', 'songs/read/hymnes-et-cantiques/1'],
            ['/old_urls_redirect/cpe.php', 'songs/index/cantiques-pour-les-enfants'],
        ];
    }

    #[DataProvider('redirects')]
    public function testPermanentRedirectUsesConfiguredBaseUrl(string $source, string $target): void
    {
        $result = $this->get($source);
        $result->assertStatus(301);
        $result->assertRedirectTo(site_url($target));
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $head = $this->call('HEAD', $source);
        $head->assertStatus(301);
        $head->assertRedirectTo(site_url($target));
    }

    public function testHttpsSubdirectoryIsPreservedWithoutUsingRequestHost(): void
    {
        config(\Config\App::class)->baseURL = 'https://preproduction.example.test/e-concordance/';
        $result = $this->get('/contact.php');
        $result->assertStatus(301);
        $result->assertRedirectTo('https://preproduction.example.test/e-concordance/index/contact');
    }

    /** @return list<array{string}> */
    public static function invalidPaths(): array
    {
        return array_map(static fn (string $path): array => [$path], [
            '/hymnes-et-cantiques/index.php?page[]=cantique',
            '/hymnes-et-cantiques/index.php?page=cantique&no=0',
            '/hymnes-et-cantiques/index.php?page=cantique&no=65536',
            '/hymnes-et-cantiques/index.php?page=index-paroles&lettre=ab',
            '/hymnes-et-cantiques/index.php?page=index-metres&chiffres=256',
            '/cantiques-enfants/index.php?partition=..%2F.env',
            '/cantiques-enfants/index.php?partition=https%3A%2F%2Fexample.test',
            '/hymnes-et-cantiques/partitions_pdf/test.php',
        ]);
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidRedirectInputReturnsNotFound(string $source): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get($source);
    }
}
