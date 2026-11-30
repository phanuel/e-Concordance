<?php

use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class NavigationTest extends CIUnitTestCase
{
    public static function boundaries(): array
    {
        return [
            [null, 'http://example.com/bible/read/genese/2', 1],
            ['http://example.com/bible/read/genese/1', 'http://example.com/bible/read/genese/3', 0],
            ['http://example.com/bible/read/genese/49', null, 1],
            [null, null, 2],
        ];
    }

    #[DataProvider('boundaries')]
    public function testPagerOnlyLinksToAvailablePages(?string $previous, ?string $next, int $disabled): void
    {
        $html = view('layouts/pager', [
            'pagerLabel' => 'Navigation entre les chapitres',
            'position' => 'Chapitre 2 sur 50',
            'previousUrl' => $previous,
            'nextUrl' => $next,
        ]);
        $this->assertSame($disabled, substr_count($html, 'aria-disabled="true"'));
        $this->assertSame($previous === null ? 0 : 1, substr_count($html, 'rel="prev"'));
        $this->assertSame($next === null ? 0 : 1, substr_count($html, 'rel="next"'));
        foreach (array_filter([$previous, $next]) as $url) {
            $this->assertStringContainsString('href="' . esc($url, 'attr') . '"', $html);
        }
    }

    public function testPagerPreservesSearchParameters(): void
    {
        $url = 'http://example.com/bible/search?query=amour&mode=literal&cs=on&page=2';
        $html = view('layouts/pager', [
            'pagerLabel' => 'Pages de résultats',
            'position' => 'Page 1 sur 3',
            'previousUrl' => null,
            'nextUrl' => $url,
        ]);
        $this->assertStringContainsString('href="' . esc($url, 'attr') . '"', $html);
        $this->assertStringContainsString('Page 1 sur 3', $html);
    }
}
