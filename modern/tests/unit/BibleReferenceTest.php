<?php

namespace Tests\Unit;

use App\Libraries\BibleReference;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class BibleReferenceTest extends CIUnitTestCase
{
    public static function referenceCases(): array
    {
        return [
            ['Jean 3:16', 'John', 3, 16],
            ['Jn 3.16', 'John', 3, 16],
            ['jn3,16', 'John', 3, 16],
            ['1 Jn 2:3', '1John', 2, 3],
            ['1 Jean 2.3', '1John', 2, 3],
            ['Ps 23', 'Ps', 23, null],
        ];
    }

    #[DataProvider('referenceCases')]
    public function testNamesAbbreviationsAndNumberedBooks(string $text, string $osis, int $chapter, ?int $verse): void
    {
        $books = [];
        foreach (['John' => 'Jean', '1John' => '1 Jean', 'Ps' => 'Psaumes'] as $id => $name) {
            $books[] = ['name' => $name, 'identifier' => strtolower($id), 'abbreviation' => $id,
                'osis_id' => $id, 'chapters' => 150];
        }
        $reference = BibleReference::parse($text, $books);
        $this->assertNotNull($reference);
        $this->assertSame([$osis, $chapter, $verse],
            [$reference['book']['osis_id'], $reference['chapter'], $reference['verse']]);
        $this->assertNull(BibleReference::parse('les promesses de Dieu', $books));
    }
}
