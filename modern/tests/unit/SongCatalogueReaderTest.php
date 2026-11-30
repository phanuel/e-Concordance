<?php

namespace Tests\Unit;

use App\Libraries\SongCatalogueReader;
use CodeIgniter\Test\CIUnitTestCase;
use RuntimeException;

final class SongCatalogueReaderTest extends CIUnitTestCase
{
    public function testDuplicateMelodyMergesResourcesWithoutImportingLyrics(): void
    {
        $html = '<table><tr><td>200</td><td>Titre &amp; test</td><td>'
            . '<a href="Textes.htm">Paroles</a><a href="scores/200.pdf">PDF</a></td></tr>'
            . '<tr><td>200</td><td>Titre (mélodie bis)</td><td><a href="/bis.mp3">MP3</a></td></tr></table>';
        $edition = (new SongCatalogueReader())->read($html, 'test', $this->source());
        $this->assertCount(1, $edition['songs']);
        $song = $edition['songs'][0];
        $this->assertSame('Titre & test', $song['title']);
        $this->assertSame([], $song['verses']);
        $this->assertSame('reference', $song['lyrics_status']);
        $this->assertSame([
            ['label' => 'PDF', 'url' => 'https://example.test/catalogues/scores/200.pdf', 'kind' => 'score'],
            ['label' => 'MP3 — mélodie bis', 'url' => 'https://example.test/bis.mp3', 'kind' => 'audio'],
        ], $song['resources']);
    }

    public function testIncompleteCataloguesFailRatherThanSilentlyDroppingSongs(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('expected 1 distinct numbers, found 0');
        (new SongCatalogueReader())->read('<table><tr><td>Invalid</table>', 'test', $this->source());
    }

    public function testNonHttpsResourcesAreRejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new SongCatalogueReader())->read(
            '<table><tr><td>1</td><td>Titre</td><td><a href="http://example.test/file.pdf">PDF</a></td></tr></table>',
            'test', $this->source(),
        );
    }

    private function source(): array
    {
        return [
            'source_url' => 'https://example.test/catalogues/test.htm', 'expected_count' => 1,
            'name' => 'Test', 'collection_identifier' => 'test', 'edition_label' => 'Test', 'catalogue_note' => 'Test',
        ];
    }
}
