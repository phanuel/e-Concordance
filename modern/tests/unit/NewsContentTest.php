<?php

use App\Libraries\NewsContent;
use CodeIgniter\Test\CIUnitTestCase;

final class NewsContentTest extends CIUnitTestCase
{
    public function testHistoricalListsAndLinksRemainReadable(): void
    {
        $html = NewsContent::render('<ul><li>Été &amp; texte <a href="/bible/search">Recherche</a></li></ul>');
        $this->assertStringContainsString('<ul><li>Été &amp; texte', $html);
        $this->assertStringContainsString('<a href="' . esc('/bible/search', 'attr') . '">Recherche</a>', $html);
    }

    public function testScriptsEventsAndUnsafeUrlsAreRemoved(): void
    {
        foreach (['javascript:alert(1)', '//example.test', "java\nscript:alert(1)", 'data:text/html,test'] as $url) {
            $html = NewsContent::render('<li onclick="test()">Texte<script>bad()</script><a href="' . $url . '">Lien</a></li>');
            $this->assertSame('<li>TexteLien</li>', $html);
        }
        $this->assertSame('Texte', NewsContent::render('<img src="x" onerror="bad()">Texte'));
    }

    public function testHttpsLinkRetainsOnlyItsSafeHref(): void
    {
        $html = NewsContent::render('<a href="https://example.test/?a=1&amp;b=2" onclick="bad()" target="_blank">Lien</a>');
        $this->assertSame('<a href="' . esc('https://example.test/?a=1&b=2', 'attr') . '">Lien</a>', $html);
    }

    public function testEmptyContentAndMalformedListAreHandled(): void
    {
        $this->assertSame('', NewsContent::render(''));
        $this->assertSame('<ul><li>Texte</li></ul>', NewsContent::render('<ul><li>Texte'));
    }
}
