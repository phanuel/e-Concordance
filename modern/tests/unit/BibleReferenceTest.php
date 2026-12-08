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

    public function testCitationsInProseKeepTheirExactSpellingAndBoundaries(): void
    {
        $books = [];
        foreach (['Matt' => 'Matthieu', 'John' => 'Jean', '1John' => '1 Jean', 'Isa' => 'Ésaïe'] as $id => $name) {
            $books[] = ['name' => $name, 'identifier' => $name, 'abbreviation' => $id, 'osis_id' => $id, 'chapters' => 28];
        }
        $body = "🙂 Lire «Mat 18:20;23», Jean 1:1-10 ; 1 Jn. 2,3. Relire Mt18.20 et ESAIE 5 : 2–4 : réfléchir.\n"
            . 'Ignorer format 18:20, Jean 29:1, Jean 1:10-2, Jean 1:1-2:3 et Mat 18:0.';
        $result = [];
        foreach ((new BibleReference($books))->citations($body) as $citation) {
            $label = mb_substr($body, $citation['start_offset'], $citation['end_offset'] - $citation['start_offset']);
            $result[$label] = [$citation['book']['osis_id'], $citation['verses']];
        }
        $this->assertSame([
            'Mat 18:20;23' => ['Matt', [20, 23]], 'Jean 1:1-10' => ['John', range(1, 10)],
            '1 Jn. 2,3' => ['1John', [3]], 'Mt18.20' => ['Matt', [20]], 'ESAIE 5 : 2–4' => ['Isa', [2, 3, 4]],
        ], $result);
    }
}
