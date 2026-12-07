<?php

namespace Tests\Unit;

use App\Libraries\BibleWordIndex;
use CodeIgniter\Test\CIUnitTestCase;
use DirectoryIterator;

final class BibleWordIndexTest extends CIUnitTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = WRITEPATH . 'lexical-test-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root . '/darby')) {
            foreach (new DirectoryIterator($this->root . '/darby') as $file) {
                if ($file->isFile()) unlink($file->getPathname());
            }
            rmdir($this->root . '/darby');
        }
        if (is_dir($this->root)) rmdir($this->root);
        parent::tearDown();
    }

    public function testCandidatesIncludeHeadersAccentsDecomposedTextAndCompoundWords(): void
    {
        $index = new BibleWordIndex($this->root);
        $rows = [];
        foreach (['ÉCOLE', "L'amour du bien-aimé : e\u{0301}cole 123_code", 'École bien séparé aimé'] as $verse => $text) {
            $rows[] = ['bible_book_id' => 1, 'chapter' => 1, 'verse' => $verse, 'text' => $text];
        }
        $index->build('darby', 'source', $rows, 2);
        $this->assertSame([65792, 65793, 65794], $index->candidates('darby', 'source', ['école']));
        $this->assertSame([65793], $index->candidates('darby', 'source', ["l'amour", '123_code']));
        $this->assertSame([65793, 65794], $index->candidates('darby', 'source', ['bien-aimé']));
        $this->assertSame([], $index->candidates('darby', 'source', ['absentfictif']));
        $this->assertNull($index->candidates('darby', 'new-source', ['école']));
    }

    public function testIncompleteOrCorruptedIndexFallsBackWithWarning(): void
    {
        $index = new BibleWordIndex($this->root);
        $this->assertNull($index->candidates('darby', 'source', ['amour']));
        $index->build('darby', 'source', [
            ['bible_book_id' => 1, 'chapter' => 1, 'verse' => 1, 'text' => 'amour'],
        ], 1);
        $path = $this->root . '/darby/' . substr(hash('sha256', 'amour'), 0, 2) . '.json';
        $shard = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        file_put_contents($path, json_encode(array_replace($shard, ['generation' => 'other']), JSON_THROW_ON_ERROR));
        $this->assertNull($index->candidates('darby', 'source', ['amour']));
        $this->assertLogged('warning', 'Lexical index incomplete for edition darby; using SQL search.');
        file_put_contents($path, '{');
        $this->assertNull($index->candidates('darby', 'source', ['amour']));
        $this->assertLogged('warning', 'Invalid lexical index JSON in ' . $path . ': Syntax error.');
        file_put_contents($path, json_encode($shard, JSON_THROW_ON_ERROR));
        $this->assertSame([65793], $index->candidates('darby', 'source', ['amour']));
    }

    public function testOverlyCommonTermsDoNotProduceUnboundedSqlCandidateLists(): void
    {
        $index = new BibleWordIndex($this->root);
        $rows = [];
        for ($i = 0; $i < 2001; $i++) {
            $rows[] = ['bible_book_id' => 1, 'chapter' => intdiv($i, 255) + 1,
                'verse' => $i % 255 + 1, 'text' => $i === 0 ? 'commun rare' : 'commun'];
        }
        $index->build('darby', 'source', $rows, 2001);
        $this->assertNull($index->candidates('darby', 'source', ['commun']));
        $this->assertSame([65793], $index->candidates('darby', 'source', ['commun', 'rare']));
    }
}
